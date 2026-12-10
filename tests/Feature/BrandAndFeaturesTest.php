<?php

namespace Tests\Feature;

use App\Livewire\Roles\Form as RoleForm;
use App\Livewire\Settings\Modules as ModulesScreen;
use App\Models\PaymentMethod;
use App\Models\Store;
use App\Models\StoreFiscalSetting;
use App\Models\User;
use App\Services\NfceService;
use App\Support\Brand;
use App\Support\Features;
use App\Support\Help;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BrandAndFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private const ALL_OPTIONAL = 'crediario,condicional,comissoes,lojas,garantia,fiscal';

    private function manager(): User
    {
        return User::factory()->create()->assignRole('Gerente');
    }

    public function test_default_brand_is_devzero1_with_store_name_under_the_logo(): void
    {
        config(['loja.brand' => 'devzero1', 'loja.store.name' => 'Loja Teste']);

        $this->get(route('login'))->assertOk()
            ->assertSee('images/marcas/devzero1/logo.png', false)
            ->assertSee('images/marcas/devzero1/favicon.png', false);

        $this->actingAs($this->admin())->get('/')->assertOk()
            ->assertSee('images/marcas/devzero1/logo-compacta.png', false)
            ->assertSee('app-brand-tag', false)
            ->assertSee('Loja Teste');
    }

    public function test_lelekids_brand_uses_its_logos_and_hides_the_store_tag(): void
    {
        config(['loja.brand' => 'lelekids']);

        $this->get(route('login'))->assertOk()
            ->assertSee('images/marcas/lelekids/logo.png', false)
            ->assertSee('images/marcas/lelekids/favicon.svg', false)
            ->assertSee('Lelé Kids - Moda infanto juvenil')
            ->assertDontSee('images/marcas/devzero1', false);

        $this->actingAs($this->admin())->get('/')->assertOk()
            ->assertSee('images/marcas/lelekids/logo-compacta.png', false)
            ->assertDontSee('app-brand-tag', false);
    }

    public function test_unknown_brand_falls_back_to_devzero1(): void
    {
        config(['loja.brand' => 'inexistente']);

        $this->assertSame('devzero1', Brand::key());
        $this->assertSame('resources/scss/devzero1.scss', Brand::get('css'));
    }

    public function test_every_brand_has_its_assets(): void
    {
        foreach (config('loja.brands') as $key => $brand) {
            foreach (['favicon', 'logo', 'logo_compact'] as $item) {
                $this->assertFileExists(public_path($brand[$item]), "Marca {$key}: falta {$item}");
            }
            $this->assertFileExists(base_path($brand['css']), "Marca {$key}: falta a folha de estilo");
        }
    }

    public function test_all_modules_are_enabled_by_default(): void
    {
        config(['loja.disabled_features' => '']);
        $manager = $this->manager();

        $this->assertSame([], Features::disabled());
        $this->assertTrue($manager->can('crediario.vender'));
        $this->assertTrue($this->admin()->can('fiscal.configurar'));

        $this->actingAs($manager)->get('/')->assertOk()
            ->assertSee(route('crediario.index'), false)
            ->assertSee(route('consignments.index'), false)
            ->assertSee(route('reports.commissions'), false);
    }

    public function test_disabled_modules_are_denied_even_to_the_administrator(): void
    {
        config(['loja.disabled_features' => ' Crediario , lojas,fiscal ']);
        $admin = $this->admin();
        $manager = $this->manager();

        $this->assertSame(['crediario', 'lojas', 'fiscal'], Features::disabled());

        foreach ([$admin, $manager] as $user) {
            $this->assertFalse($user->can('crediario.vender'));
            $this->assertFalse($user->can('crediario.gerir'));
            $this->assertFalse($user->can('lojas.gerir'));
            $this->assertFalse($user->can('estoque.transferir'));
            $this->assertFalse($user->can('fiscal.ver'));
            // Módulos ligados continuam valendo.
            $this->assertTrue($user->can('condicional.criar'));
            $this->assertTrue($user->can('pdv.vender'));
            $this->assertTrue($user->can('estoque.ver'));
        }
    }

    public function test_disabled_modules_vanish_from_menu_routes_and_help(): void
    {
        config(['loja.disabled_features' => self::ALL_OPTIONAL]);
        $admin = $this->admin();

        $this->actingAs($admin)->get('/')->assertOk()
            ->assertDontSee(route('crediario.index'), false)
            ->assertDontSee(route('consignments.index'), false)
            ->assertDontSee(route('warranty.index'), false)
            ->assertDontSee(route('reports.commissions'), false)
            ->assertDontSee(route('stores.index'), false)
            ->assertDontSee(route('fiscal.index'), false)
            ->assertSee(route('pos'), false)
            ->assertSee(route('products.index'), false);

        foreach (['crediario.index', 'consignments.index', 'consignments.create', 'warranty.index', 'reports.commissions',
            'stores.index', 'stock.transfers', 'fiscal.index', 'fiscal.documents'] as $route) {
            $this->get(route($route))->assertForbidden();
        }

        $this->assertNull(Help::find('condicionais', $admin));
        $this->assertNull(Help::find('garantias', $admin));
    }

    public function test_role_screen_hides_permissions_of_disabled_modules_and_keeps_them_in_the_database(): void
    {
        config(['loja.disabled_features' => 'crediario,comissoes']);

        $visible = PermissionCatalog::visibleModules();
        $this->assertArrayNotHasKey('crediario', $visible);
        $this->assertArrayNotHasKey('comissoes', $visible);
        $this->assertArrayHasKey('estoque', $visible);
        $this->assertContains('crediario.vender', PermissionCatalog::names());

        Livewire::actingAs($this->admin())->test(RoleForm::class)
            ->assertDontSee('Crediário')
            ->assertSee('Estoque');

        // Religar o módulo devolve o acesso que o perfil já tinha.
        $manager = $this->manager();
        $this->assertFalse($manager->can('crediario.vender'));
        config(['loja.disabled_features' => '']);
        $this->assertTrue($manager->can('crediario.vender'));
    }

    public function test_disabled_crediario_is_not_offered_as_payment(): void
    {
        $crediario = PaymentMethod::create(['name' => 'Crediário', 'type' => PaymentMethod::CREDIARIO, 'is_active' => true, 'position' => 1]);
        $cash = PaymentMethod::create(['name' => 'Dinheiro', 'type' => PaymentMethod::CASH, 'is_active' => true, 'position' => 2]);

        $this->assertTrue(PaymentMethod::selectable()->get()->contains($crediario));

        config(['loja.disabled_features' => 'crediario']);
        $methods = PaymentMethod::selectable()->get();
        $this->assertFalse($methods->contains($crediario));
        $this->assertTrue($methods->contains($cash));
        $this->assertFalse(PaymentMethod::available()->get()->contains($crediario));
    }

    public function test_disabled_fiscal_module_never_emits_nfce(): void
    {
        $store = Store::query()->firstOrFail();
        StoreFiscalSetting::unguarded(fn () => StoreFiscalSetting::updateOrCreate(['store_id' => $store->id], ['nfce_enabled' => true]));

        $this->assertTrue(app(NfceService::class)->enabledFor($store->id));

        config(['loja.disabled_features' => 'fiscal']);
        $this->assertFalse(app(NfceService::class)->enabledFor($store->id));
    }

    public function test_administrator_turns_modules_off_and_on_in_the_screen(): void
    {
        config(['loja.disabled_features' => '']);
        $admin = $this->admin();
        $manager = $this->manager();

        $this->actingAs($admin)->get('/')->assertOk()->assertSee(route('settings.modules'), false);

        Livewire::actingAs($admin)->test(ModulesScreen::class)
            ->assertSee('Crediário')
            ->call('toggle', 'crediario')
            ->assertSee('Crediário desligado.');

        $this->assertDatabaseHas('feature_settings', ['feature' => 'crediario', 'enabled' => false, 'updated_by' => $admin->id]);
        $this->assertDatabaseHas('activity_logs', ['event' => 'feature.disabled']);
        $this->assertFalse(Features::enabled('crediario'));
        $this->assertFalse($admin->can('crediario.gerir'));
        $this->assertFalse($manager->can('crediario.vender'));
        $this->actingAs($admin)->get(route('crediario.index'))->assertForbidden();

        Livewire::actingAs($admin)->test(ModulesScreen::class)
            ->call('toggle', 'crediario')
            ->assertSee('Crediário ligado.');

        $this->assertTrue(Features::enabled('crediario'));
        $this->assertTrue($manager->can('crediario.vender'));
    }

    public function test_only_who_has_the_permission_opens_the_modules_screen(): void
    {
        $this->actingAs($this->manager())->get(route('settings.modules'))->assertForbidden();
        $this->actingAs($this->userWith(['sistema.modulos']))->get(route('settings.modules'))->assertOk();
    }

    public function test_modules_outside_the_plan_or_segment_cannot_be_turned_on(): void
    {
        config(['loja.disabled_features' => 'fiscal', 'loja.segment' => 'mercearia']);
        $admin = $this->admin();

        Livewire::actingAs($admin)->test(ModulesScreen::class)
            ->assertSee('Não incluído no plano')
            ->assertSee('Não se aplica ao segmento da loja')
            ->call('toggle', 'fiscal')
            ->assertSee('não faz parte do plano contratado')
            ->call('toggle', 'condicional')
            ->assertSee('não se aplica ao segmento');

        $this->assertDatabaseCount('feature_settings', 0);
        $this->assertFalse(Features::enabled('fiscal'));
    }

    public function test_module_with_pending_records_cannot_be_turned_off(): void
    {
        Store::create(['name' => 'Filial Centro', 'code' => 'CEN', 'is_active' => true]);
        $admin = $this->admin();

        Livewire::actingAs($admin)->test(ModulesScreen::class)
            ->call('toggle', 'lojas')
            ->assertSee('Há mais de uma loja ativa');

        $this->assertTrue(Features::enabled('lojas'));
        $this->assertDatabaseCount('feature_settings', 0);
    }

    public function test_grocery_segment_blocks_consignment_and_warranty_permissions(): void
    {
        config(['loja.segment' => 'mercearia', 'loja.disabled_features' => '']);

        $this->assertFalse($this->admin()->can('condicional.criar'));
        $this->assertFalse($this->manager()->can('vendas.garantia'));
        $this->assertTrue($this->manager()->can('crediario.vender'));
    }
}
