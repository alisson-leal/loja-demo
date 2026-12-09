<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Category;
use App\Models\Product;
use App\Models\TaxProfile;
use App\Models\User;
use App\Support\Fiscal\FiscalCodes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Classificação fiscal dos produtos (NCM, CEST, origem e perfil fiscal): um a um,
 * em lote por categoria ou pela planilha fiscal, que o contador baixa, preenche e devolve.
 */
class ProductFiscalService
{
    public const SHEET_COLUMNS = ['codigo', 'produto', 'categoria', 'unidade', 'ncm', 'cest', 'origem', 'perfil_fiscal'];

    public const MAX_SHEET_ROWS = 10000;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Confere e padroniza os campos fiscais. Só trata as chaves presentes.
     *
     * @param  array{ncm?: ?string, cest?: ?string, origin?: int|string|null, tax_profile_id?: int|string|null}  $data
     * @return array<string, mixed>
     */
    public static function normalize(array $data): array
    {
        $clean = [];

        if (array_key_exists('ncm', $data)) {
            $clean['ncm'] = FiscalCodes::digits($data['ncm']);

            if ($clean['ncm'] !== null && ! FiscalCodes::isNcm($clean['ncm'])) {
                throw new BusinessRuleException('O NCM tem 8 números (ex.: 6109.10.00).');
            }
        }

        if (array_key_exists('cest', $data)) {
            $clean['cest'] = FiscalCodes::digits($data['cest']);

            if ($clean['cest'] !== null && ! FiscalCodes::isCest($clean['cest'])) {
                throw new BusinessRuleException('O CEST tem 7 números (ex.: 28.038.00).');
            }
        }

        if (array_key_exists('origin', $data)) {
            $clean['origin'] = (int) ($data['origin'] ?? 0);

            if (! array_key_exists($clean['origin'], FiscalCodes::ORIGINS)) {
                throw new BusinessRuleException('Origem da mercadoria inválida.');
            }
        }

        if (array_key_exists('tax_profile_id', $data)) {
            $clean['tax_profile_id'] = filled($data['tax_profile_id']) ? (int) $data['tax_profile_id'] : null;

            if ($clean['tax_profile_id'] && ! TaxProfile::active()->whereKey($clean['tax_profile_id'])->exists()) {
                throw new BusinessRuleException('Perfil fiscal inválido ou inativo.');
            }
        }

        return $clean;
    }

    /** @param array<string, mixed> $data */
    public function classify(Product $product, array $data, User $actor): Product
    {
        $product->fill(self::normalize($data))->save();

        if ($product->wasChanged()) {
            $this->audit->record('fiscal.product_classified', "Classificação fiscal de {$product->name} alterada.", $product, [
                'campos_alterados' => array_keys(array_diff_key($product->getChanges(), ['updated_at' => true])),
            ]);
        }

        return $product;
    }

    /**
     * Aplica os campos informados a todos os produtos ativos da categoria e das subcategorias.
     *
     * @param  array<string, mixed>  $data  Só as chaves a aplicar.
     */
    public function applyToCategory(int $categoryId, array $data, bool $onlyMissingNcm, User $actor): int
    {
        $data = self::normalize($data);

        if ($data === []) {
            throw new BusinessRuleException('Escolha ao menos um campo para aplicar.');
        }

        $category = Category::findOrFail($categoryId);

        $count = Product::whereIn('category_id', Category::idsIncludingChildren($category->id))->where('is_active', true)
            ->when($onlyMissingNcm, fn ($query) => $query->whereNull('ncm'))
            ->update($data + ['updated_at' => now()]);

        $this->audit->record('fiscal.bulk_classified', "Classificação fiscal aplicada a {$count} produto(s) da categoria {$category->name}.", $category, [
            'campos' => array_keys($data),
            'so_sem_ncm' => $onlyMissingNcm,
        ]);

        return $count;
    }

    /** Linhas da planilha fiscal, uma por produto ativo. @return \Generator<list<string>> */
    public function sheetRows(): \Generator
    {
        $profiles = TaxProfile::pluck('name', 'id');

        foreach (Product::with('category:id,name')->where('is_active', true)->orderBy('name')->lazyById(500) as $product) {
            yield [
                (string) $product->internal_code,
                $product->name,
                (string) $product->category?->name,
                $product->fiscalUnit(),
                FiscalCodes::formatNcm($product->ncm),
                FiscalCodes::formatCest($product->cest),
                (string) $product->origin,
                (string) ($profiles[$product->tax_profile_id] ?? ''),
            ];
        }
    }

    /**
     * Lê a planilha fiscal devolvida pelo contador. Célula vazia mantém o valor atual.
     *
     * @return array{changes: array<int, array<string, mixed>>, errors: list<string>, rows: int}
     */
    public function analyzeSheet(string $path): array
    {
        [$header, $lines] = $this->readCsv($path);

        if (! in_array('codigo', $header, true)) {
            return ['changes' => [], 'errors' => ['Falta a coluna "codigo" no cabeçalho. Use a planilha baixada aqui, sem mudar os títulos.'], 'rows' => 0];
        }

        if (count($lines) > self::MAX_SHEET_ROWS) {
            return ['changes' => [], 'errors' => ['A planilha tem mais de '.self::MAX_SHEET_ROWS.' linhas. Divida em arquivos menores.'], 'rows' => 0];
        }

        $products = Product::whereIn('internal_code', array_filter(array_map(fn ($cells) => trim((string) ($cells[array_search('codigo', $header, true)] ?? '')), $lines)))
            ->get()->keyBy(fn (Product $product) => Str::lower($product->internal_code));
        $profiles = TaxProfile::active()->get()->keyBy(fn (TaxProfile $profile) => Str::lower($profile->name));
        $changes = [];
        $errors = [];
        $rows = 0;

        foreach ($lines as $number => $cells) {
            $row = [];
            foreach ($header as $i => $column) {
                $row[$column] = trim((string) ($cells[$i] ?? ''));
            }

            if (implode('', $row) === '') {
                continue;
            }

            $rows++;
            $product = $products[Str::lower($row['codigo'] ?? '')] ?? null;

            if (! $product) {
                $errors[] = "Linha {$number}: produto de código \"{$row['codigo']}\" não encontrado.";

                continue;
            }

            $data = [];

            foreach (['ncm' => 'ncm', 'cest' => 'cest', 'origem' => 'origin'] as $column => $field) {
                if (($row[$column] ?? '') !== '') {
                    $data[$field] = $row[$column];
                }
            }

            if (($row['perfil_fiscal'] ?? '') !== '') {
                $profile = $profiles[Str::lower($row['perfil_fiscal'])] ?? null;

                if (! $profile) {
                    $errors[] = "Linha {$number}: perfil fiscal \"{$row['perfil_fiscal']}\" não existe ou está inativo.";

                    continue;
                }

                $data['tax_profile_id'] = $profile->id;
            }

            try {
                $data = self::normalize($data);
            } catch (BusinessRuleException $exception) {
                $errors[] = "Linha {$number} ({$product->internal_code}): {$exception->getMessage()}";

                continue;
            }

            $changed = array_filter($data, fn ($value, $field) => $product->{$field} !== $value, ARRAY_FILTER_USE_BOTH);

            if ($changed !== []) {
                $changes[$product->id] = $changed;
            }
        }

        return ['changes' => $changes, 'errors' => array_slice($errors, 0, 200), 'rows' => $rows];
    }

    /** @param array<int, array<string, mixed>> $changes resultado de analyzeSheet() */
    public function importSheet(array $changes, User $actor): int
    {
        if ($changes === []) {
            throw new BusinessRuleException('Nenhuma alteração para gravar.');
        }

        return DB::transaction(function () use ($changes) {
            foreach ($changes as $productId => $data) {
                Product::whereKey($productId)->update(self::normalize($data) + ['updated_at' => now()]);
            }

            $this->audit->record('fiscal.sheet_imported', 'Planilha fiscal importada: '.count($changes).' produto(s) alterado(s).');

            return count($changes);
        });
    }

    /** @return array{0: list<string>, 1: array<int, list<string>>} */
    private function readCsv(string $path): array
    {
        $content = (string) file_get_contents($path);
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);

        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        $firstLine = (string) strtok($content, "\n");
        $delimiter = substr_count($firstLine, ';') >= substr_count($firstLine, ',') ? ';' : ',';

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $content);
        rewind($handle);

        $header = array_map(
            fn ($h) => Str::of((string) $h)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->toString(),
            fgetcsv($handle, 0, $delimiter, '"', '') ?: [],
        );
        $header = array_map(fn ($h) => ['perfil' => 'perfil_fiscal', 'codigo_interno' => 'codigo', 'nome' => 'produto'][$h] ?? $h, $header);
        $lines = [];
        $number = 1;

        while (($cells = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            $number++;
            // Planilhas abertas no Excel podem trazer o apóstrofo que protege contra fórmulas.
            $lines[$number] = array_map(fn ($cell) => ltrim((string) $cell, "'"), $cells);
        }

        fclose($handle);

        return [$header, $lines];
    }
}
