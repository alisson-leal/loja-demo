<?php

namespace Tests\Feature;

use App\Exceptions\BusinessRuleException;
use App\Livewire\Products\Form as ProductForm;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockEntry;
use App\Models\User;
use App\Services\CashService;
use App\Services\ProductDeletionService;
use App\Services\SaleService;
use App\Services\StockEntryService;
use App\Support\PermissionCatalog;
use Database\Seeders\PaymentMethodsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class ProductDeletionTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private User $admin;

    private Product $product;

    private ProductVariant $single;

    private ProductVariant $size4;

    private ProductVariant $size8;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PaymentMethodsSeeder::class);

        $this->admin = User::factory()->create()->assignRole(PermissionCatalog::ADMIN_ROLE);
        $category = Category::create(['name' => 'Conjuntos']);
        $this->product = Product::create(['name' => 'Conjunto Lima', 'category_id' => $category->id, 'sale_price' => '80.00']);

        foreach (['single' => ['LK8', ''], 'size4' => ['LK8-4', '1'], 'size8' => ['LK8-8', '2']] as $property => [$sku, $key]) {
            $this->{$property} = ProductVariant::create([
                'product_id' => $this->product->id, 'sku' => $sku, 'combination_key' => $key,
                'sale_price' => '80.00', 'cost_price' => '0.00',
            ]);
        }

        // Uma entrada com as três variações (com custo) e outra só com o tamanho 8.
        $entries = app(StockEntryService::class);
        $entries->register($this->admin, null, null, 'Cadastro', [
            ['variant_id' => $this->single->id, 'quantity' => 3, 'unit_cost' => '30.00'],
            ['variant_id' => $this->size4->id, 'quantity' => 2, 'unit_cost' => '30.00'],
            ['variant_id' => $this->size8->id, 'quantity' => 1, 'unit_cost' => '30.00'],
        ]);
        $entries->register($this->admin, null, null, 'Reposição', [
            ['variant_id' => $this->size8->id, 'quantity' => 4, 'unit_cost' => null],
        ]);
    }

    private function sell(ProductVariant $variant): void
    {
        app(CashService::class)->open($this->admin, 0);
        app(SaleService::class)->finalize($this->admin, [['variant_id' => $variant->id, 'quantity' => 1, 'discount' => 0]],
            [['method_id' => PaymentMethod::where('type', 'cash')->sole()->id, 'amount' => 8000]],
            null, 0, null, (string) Str::uuid());
    }

    public function test_admin_deletes_a_test_variant_with_its_stock_history(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(ProductForm::class, ['product' => $this->product->id])
            ->assertSeeHtml('wire:click="deleteVariant('.$this->size8->id.')"')
            ->call('deleteVariant', $this->size8->id)
            ->assertRedirect(route('products.edit', ['product' => $this->product->id]));

        $this->assertModelMissing($this->size8);
        $this->assertDatabaseMissing('stock_movements', ['product_variant_id' => $this->size8->id]);
        $this->assertDatabaseMissing('variant_cost_history', ['product_variant_id' => $this->size8->id]);
        $this->assertDatabaseMissing('store_stocks', ['product_variant_id' => $this->size8->id]);

        // A entrada só do tamanho 8 some; a compartilhada continua com os outros itens.
        $this->assertSame(['Cadastro'], StockEntry::pluck('notes')->all());
        $this->assertSame(3, $this->single->fresh()->stock_on_hand);
        $this->assertSame(2, $this->size4->fresh()->stock_on_hand);

        $log = ActivityLog::where('event', 'product.variant_deleted')->sole();
        $this->assertSame(2, $log->properties['movimentacoes_apagadas']);
        $this->assertSame(5, $log->properties['variacoes'][0]['saldo']);
    }

    public function test_variant_with_a_sale_cannot_be_deleted(): void
    {
        $this->sell($this->size4);
        $this->actingAs($this->admin);

        Livewire::test(ProductForm::class, ['product' => $this->product->id])
            ->assertDontSeeHtml('wire:click="deleteVariant('.$this->size4->id.')"')
            ->assertSeeHtml('wire:click="deleteVariant('.$this->size8->id.')"')
            ->assertDontSee('Excluir produto')
            ->assertSee('Produto com venda ou outro vínculo não pode ser excluído')
            ->call('deleteVariant', $this->size4->id)
            ->assertNoRedirect();

        $this->assertModelExists($this->size4);
        $this->expectException(BusinessRuleException::class);
        app(ProductDeletionService::class)->deleteProduct($this->admin, $this->product);
    }

    public function test_only_the_administrator_deletes(): void
    {
        $manager = User::factory()->create()->assignRole('Gerente');
        $this->actingAs($manager);

        Livewire::test(ProductForm::class, ['product' => $this->product->id])
            ->assertDontSeeHtml('deleteVariant(')
            ->assertDontSee('Excluir produto')
            ->call('deleteVariant', $this->size8->id);

        $this->assertModelExists($this->size8);
        $this->expectExceptionMessage('Somente o Administrador');
        app(ProductDeletionService::class)->deleteProduct($manager, $this->product);
    }

    public function test_last_variant_is_removed_by_deleting_the_product(): void
    {
        $deletion = app(ProductDeletionService::class);
        $deletion->deleteVariant($this->admin, $this->size4);
        $deletion->deleteVariant($this->admin, $this->size8);

        try {
            $deletion->deleteVariant($this->admin, $this->single);
            $this->fail('A última variação não pode ser excluída sozinha.');
        } catch (BusinessRuleException $e) {
            $this->assertStringContainsString('exclua o produto', $e->getMessage());
        }

        $this->assertModelExists($this->single);
    }

    public function test_admin_deletes_the_whole_test_product(): void
    {
        $other = Product::create(['name' => 'Short', 'category_id' => $this->product->category_id, 'sale_price' => '30.00']);
        $kept = ProductVariant::create(['product_id' => $other->id, 'sku' => 'SH', 'sale_price' => '30.00', 'cost_price' => '0.00']);
        app(StockEntryService::class)->register($this->admin, null, null, 'Mista', [
            ['variant_id' => $this->size4->id, 'quantity' => 1, 'unit_cost' => null],
            ['variant_id' => $kept->id, 'quantity' => 5, 'unit_cost' => null],
        ]);
        $this->actingAs($this->admin);

        Livewire::test(ProductForm::class, ['product' => $this->product->id])
            ->assertSee('Excluir produto')
            ->call('deleteProduct')
            ->assertRedirect(route('products.index'));

        $this->assertModelMissing($this->product);
        $this->assertSame(0, ProductVariant::where('product_id', $this->product->id)->count());
        $this->assertSame(['Mista'], StockEntry::pluck('notes')->all());
        $this->assertSame(5, $kept->fresh()->stock_on_hand);
        $this->assertDatabaseHas('activity_logs', ['event' => 'product.deleted']);
    }
}
