<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockEntry;
use App\Models\StockReservation;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Exclusão definitiva de produto ou variação cadastrados por engano (ex.: testes).
 *
 * Só o Administrador exclui, e só o que nunca participou de venda, condicional,
 * transferência, inventário ou controle de número de série. O histórico de estoque
 * e de custo da variação (registros imutáveis) é apagado junto, por consulta direta;
 * a exclusão fica registrada na auditoria com o saldo e as movimentações removidas.
 */
class ProductDeletionService
{
    /** Tabela => motivo exibido quando a variação aparece nela. */
    private const BLOCKERS = [
        'sale_items' => 'tem vendas registradas',
        'consignment_items' => 'aparece em condicional',
        'stock_transfer_items' => 'aparece em transferência entre lojas',
        'inventory_items' => 'aparece em inventário',
        'serial_numbers' => 'tem números de série',
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    /** Motivos que impedem excluir a variação (vazio: pode excluir). */
    public function blockers(ProductVariant $variant): array
    {
        $reasons = [];

        foreach (self::BLOCKERS as $table => $reason) {
            if (DB::table($table)->where('product_variant_id', $variant->id)->exists()) {
                $reasons[] = $reason;
            }
        }

        if ($variant->reservations()->where('status', StockReservation::ACTIVE)->exists()) {
            $reasons[] = 'tem reserva de estoque ativa';
        }

        return $reasons;
    }

    public function canDelete(ProductVariant $variant): bool
    {
        return $this->blockers($variant) === [];
    }

    /**
     * Das variações informadas, as que podem ser excluídas (consulta em lote, para telas).
     *
     * @param  list<int>  $variantIds
     * @return list<int>
     */
    public function deletableIds(array $variantIds): array
    {
        $blocked = collect(array_keys(self::BLOCKERS))
            ->flatMap(fn (string $table) => DB::table($table)->whereIn('product_variant_id', $variantIds)->distinct()->pluck('product_variant_id'))
            ->merge(StockReservation::whereIn('product_variant_id', $variantIds)->where('status', StockReservation::ACTIVE)->pluck('product_variant_id'))
            ->map(fn ($id) => (int) $id)
            ->all();

        return array_values(array_diff(array_map('intval', $variantIds), $blocked));
    }

    /** Exclui uma variação; o produto precisa continuar com ao menos uma. */
    public function deleteVariant(User $actor, ProductVariant $variant): void
    {
        $this->assertAdministrator($actor);

        DB::transaction(function () use ($variant) {
            $product = Product::lockForUpdate()->findOrFail($variant->product_id);
            $variant = ProductVariant::lockForUpdate()->findOrFail($variant->id);

            if ($product->variants()->whereKeyNot($variant->id)->doesntExist()) {
                throw new BusinessRuleException('Esta é a única variação do produto. Para removê-la, exclua o produto.');
            }

            $summary = $this->purge(collect([$variant]));

            $this->audit->record(
                'product.variant_deleted',
                "Variação {$variant->sku} do produto {$product->name} excluída.",
                $product,
                $summary,
            );
        });
    }

    /** Exclui o produto inteiro, com todas as variações e imagens. */
    public function deleteProduct(User $actor, Product $product): void
    {
        $this->assertAdministrator($actor);

        $paths = DB::transaction(function () use ($product) {
            $product = Product::lockForUpdate()->findOrFail($product->id);
            $variants = ProductVariant::where('product_id', $product->id)->orderBy('id')->lockForUpdate()->get();

            $summary = $this->purge($variants);
            $paths = $product->images()->pluck('path')->all();

            $product->images()->delete();
            $product->delete();

            $this->audit->record(
                'product.deleted',
                "Produto {$product->name} ({$product->internal_code}) excluído.",
                null,
                ['produto_id' => $product->id] + $summary,
            );

            return $paths;
        });

        if ($paths !== []) {
            Storage::disk('public')->delete($paths);
        }
    }

    /**
     * Apaga as variações e o histórico delas. Entradas de mercadorias que ficarem
     * sem nenhum item são apagadas também.
     *
     * @param  Collection<int, ProductVariant>  $variants
     * @return array<string, mixed>
     */
    private function purge(Collection $variants): array
    {
        foreach ($variants as $variant) {
            $reasons = $this->blockers($variant);

            if ($reasons !== []) {
                throw new BusinessRuleException("A variação {$variant->sku} não pode ser excluída: ".implode(', ', $reasons).'. Desative-a.');
            }
        }

        $ids = $variants->pluck('id')->all();
        $movements = DB::table('stock_movements')->whereIn('product_variant_id', $ids);

        $entryIds = (clone $movements)
            ->where('reference_type', (new StockEntry)->getMorphClass())
            ->distinct()
            ->pluck('reference_id');

        $summary = [
            'variacoes' => $variants->map(fn (ProductVariant $v) => ['sku' => $v->sku, 'saldo' => $v->stock_on_hand])->all(),
            'movimentacoes_apagadas' => (clone $movements)->count(),
        ];

        $movements->delete();
        DB::table('stock_reservations')->whereIn('product_variant_id', $ids)->delete();
        DB::table('variant_cost_history')->whereIn('product_variant_id', $ids)->delete();
        DB::table('store_stocks')->whereIn('product_variant_id', $ids)->delete();
        DB::table('product_variant_value')->whereIn('product_variant_id', $ids)->delete();
        ProductVariant::whereIn('id', $ids)->delete();

        $emptyEntries = StockEntry::whereIn('id', $entryIds)
            ->whereNotExists(fn ($query) => $query->from('stock_movements')
                ->whereColumn('stock_movements.reference_id', 'stock_entries.id')
                ->where('stock_movements.reference_type', (new StockEntry)->getMorphClass()))
            ->pluck('id');

        DB::table('stock_entries')->whereIn('id', $emptyEntries)->delete();
        $summary['entradas_apagadas'] = $emptyEntries->count();

        return $summary;
    }

    private function assertAdministrator(User $actor): void
    {
        if (! $actor->isAdministrator()) {
            throw new BusinessRuleException('Somente o Administrador pode excluir produtos e variações.');
        }
    }
}
