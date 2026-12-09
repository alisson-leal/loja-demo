<?php

namespace Tests\Feature;

use App\Exceptions\BusinessRuleException;
use App\Livewire\Fiscal\ProductClassification;
use App\Livewire\Fiscal\StoreSettings;
use App\Livewire\Fiscal\TaxProfiles;
use App\Livewire\Products\Form as ProductForm;
use App\Livewire\Products\Import;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\StoreFiscalSetting;
use App\Models\TaxProfile;
use App\Models\User;
use App\Services\FiscalReadiness;
use App\Services\FiscalSettingsService;
use App\Services\TaxProfileService;
use App\Support\Fiscal\Cnpj;
use App\Support\Fiscal\FiscalCodes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FiscalSetupTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    /** CNPJ da matriz usado nos testes (11.222.333/0001-81) e de uma filial da mesma empresa. */
    private const MATRIZ = '11222333000181';

    private const FILIAL = '11222333000262';

    private User $admin;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->admin();
        $this->store = Store::main();
    }

    /** Certificado A1 de teste, autoassinado, com o nome comum no formato do e-CNPJ. */
    private function pfx(string $commonName, string $password = 'senha123', int $days = 365): string
    {
        $config = sys_get_temp_dir().DIRECTORY_SEPARATOR.'lojademo-openssl-test.cnf';
        file_put_contents($config, "[req]\ndistinguished_name=dn\n[dn]\n");
        $args = ['config' => $config, 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'digest_alg' => 'sha256'];

        $key = openssl_pkey_new($args);
        $csr = openssl_csr_new(['commonName' => $commonName, 'countryName' => 'BR'], $key, $args);
        $cert = openssl_csr_sign($csr, null, $key, $days, $args);
        openssl_pkcs12_export($cert, $pfx, $key, $password);

        return $pfx;
    }

    private function company(array $overrides = []): array
    {
        return $overrides + [
            'legal_name' => 'Mercearia e Bar Exemplo Ltda', 'cnpj' => self::MATRIZ, 'state_registration' => '199999999',
            'municipal_registration' => null, 'tax_regime' => 1, 'zip' => '64000-000', 'street' => 'Rua A', 'number' => '10',
            'complement' => null, 'district' => 'Centro', 'city_code' => '2211001', 'city_name' => 'Teresina', 'state' => 'PI',
            'nfce_series' => 1, 'nfce_next_number' => 1,
        ];
    }

    private function profile(array $overrides = []): TaxProfile
    {
        return app(TaxProfileService::class)->save(null, $overrides + [
            'name' => 'Revenda Simples', 'cfop' => '5102', 'icms_csosn' => '102', 'icms_cst' => null, 'icms_rate' => 0,
            'pis_cst' => '49', 'cofins_cst' => '49', 'ibscbs_cst' => null, 'ibscbs_class' => null, 'is_active' => true, 'notes' => null,
        ], $this->admin);
    }

    private function product(string $name, ?Category $category = null, array $attributes = []): Product
    {
        $category ??= Category::firstOrCreate(['name' => 'Mercearia']);
        $product = Product::create($attributes + ['name' => $name, 'category_id' => $category->id, 'sale_price' => '10.00', 'internal_code' => strtoupper(substr(md5($name), 0, 8))]);
        ProductVariant::create(['product_id' => $product->id, 'sku' => $product->internal_code, 'sale_price' => '10.00', 'cost_price' => '5.00']);

        return $product;
    }

    private function checks(): array
    {
        return collect(app(FiscalReadiness::class)->storeChecks($this->store->fresh()))->pluck('status', 'key')->all();
    }

    public function test_cnpj_accepts_numeric_and_alphanumeric(): void
    {
        $this->assertTrue(Cnpj::isValid('11.222.333/0001-81'));
        $this->assertTrue(Cnpj::isValid(self::FILIAL));
        $this->assertTrue(Cnpj::isValid('12.ABC.345/01DE-35'), 'Exemplo de CNPJ alfanumérico da Receita Federal.');
        $this->assertTrue(Cnpj::isValid('12abc34501de35'));
        $this->assertFalse(Cnpj::isValid('12ABC34501DE36'));
        $this->assertFalse(Cnpj::isValid('11.222.333/0001-82'));
        $this->assertFalse(Cnpj::isValid('11111111111111'));
        $this->assertFalse(Cnpj::isValid('12ABC34501DEAB'), 'Os dígitos verificadores são sempre números.');
        $this->assertSame('12.ABC.345/01DE-35', Cnpj::format('12abc34501de35'));
        $this->assertSame(Cnpj::root(self::MATRIZ), Cnpj::root(self::FILIAL));

        $this->assertTrue(FiscalCodes::isNcm('6109.10.00'));
        $this->assertFalse(FiscalCodes::isNcm('6109.10.0'));
        $this->assertFalse(FiscalCodes::isNcm('00000000'));
        $this->assertTrue(FiscalCodes::isCest('28.038.00'));
        $this->assertTrue(FiscalCodes::isCfop('5405'));
        $this->assertFalse(FiscalCodes::isCfop('6102'), 'NFC-e só tem venda dentro do estado.');
        $this->assertSame('6109.10.00', FiscalCodes::formatNcm('61091000'));
    }

    public function test_company_data_is_validated_saved_and_audited(): void
    {
        $this->actingAs($this->userWith(['fiscal.ver', 'fiscal.configurar']));
        $form = Livewire::test(StoreSettings::class, ['store' => $this->store])
            ->set('legalName', 'Mercearia e Bar Exemplo Ltda')
            ->set('cnpj', '11.222.333/0001-82')
            ->set('stateRegistration', '19.999.999-9')
            ->set('taxRegime', '1')
            ->set('zip', '64000-000')->set('street', 'Rua A')->set('number', '10')->set('district', 'Centro')
            ->set('state', 'PI')->set('cityCode', '3550308')->set('cityName', 'Teresina')
            ->call('saveCompany')
            ->assertHasErrors(['cnpj']);

        $form->set('cnpj', '11.222.333/0001-81')->call('saveCompany')
            ->assertHasNoErrors()
            ->assertSee('O código do município deve ter 7 dígitos e começar com 22');
        $this->assertNull($this->store->fresh()->fiscalSettings);

        $form->set('cityCode', '2211001')->call('saveCompany')->assertSee('Dados fiscais salvos.')->assertSet('cnpj', '11.222.333/0001-81');

        $settings = $this->store->fresh()->fiscalSettings;
        $this->assertSame(self::MATRIZ, $settings->cnpj);
        $this->assertSame('199999999', $settings->state_registration);
        $this->assertSame('64000000', $settings->zip);
        $this->assertSame(StoreFiscalSetting::HOMOLOGATION, $settings->environment);
        $this->assertTrue(ActivityLog::where('event', 'fiscal.company_saved')->exists());

        // Outra loja não pode usar o mesmo CNPJ.
        $branch = Store::create(['name' => 'Filial', 'code' => 'FIL']);
        $this->expectException(BusinessRuleException::class);
        app(FiscalSettingsService::class)->saveCompany($branch, $this->company(), $this->admin);
    }

    public function test_only_who_configures_can_open_store_settings(): void
    {
        $this->actingAs($this->userWith(['fiscal.ver']))->get(route('fiscal.store', $this->store->id))->assertForbidden();
        $this->actingAs($this->userWith(['fiscal.ver']))->get(route('fiscal.index'))->assertOk()->assertSee('Situação fiscal')->assertDontSee('Configurar</a>', false);
        $this->actingAs($this->userWith(['produtos.ver']))->get(route('fiscal.index'))->assertForbidden();
        $this->actingAs($this->userWith(['fiscal.ver', 'fiscal.configurar']))->get(route('fiscal.store', $this->store->id))->assertOk()->assertSee('Certificado digital A1');
    }

    public function test_csc_is_encrypted_and_never_shown_again(): void
    {
        app(FiscalSettingsService::class)->saveCompany($this->store, $this->company(), $this->admin);
        $this->actingAs($this->admin);
        $token = 'ABCDEF1234567890ABCDEF1234567890';

        Livewire::test(StoreSettings::class, ['store' => $this->store])
            ->set('cscId', '000002')->set('cscToken', $token)
            ->call('saveCsc')
            ->assertSee('CSC salvo.')
            ->assertSet('cscToken', '')
            ->assertDontSee($token);

        $settings = $this->store->fresh()->fiscalSettings;
        $this->assertSame('2', $settings->csc_id);
        $this->assertSame($token, $settings->csc_token);
        $raw = DB::table('store_fiscal_settings')->value('csc_token');
        $this->assertStringNotContainsString($token, $raw);
        $this->assertArrayNotHasKey('csc_token', $settings->toArray());
        $this->get(route('fiscal.store', $this->store->id))->assertDontSee($token);
        $this->assertStringNotContainsString($token, (string) json_encode(ActivityLog::pluck('properties')));

        $this->expectException(BusinessRuleException::class);
        app(FiscalSettingsService::class)->saveCsc($this->store, '1', 'curto', $this->admin);
    }

    public function test_certificate_is_checked_and_stored_encrypted(): void
    {
        $service = app(FiscalSettingsService::class);
        $pfx = $this->pfx('MERCEARIA E BAR EXEMPLO LTDA:'.self::MATRIZ);

        // Sem CNPJ da empresa não dá para conferir o certificado.
        try {
            $service->uploadCertificate($this->store, $pfx, 'senha123', $this->admin);
            $this->fail('Deveria exigir os dados da empresa.');
        } catch (BusinessRuleException $e) {
            $this->assertStringContainsString('Salve primeiro os dados da empresa', $e->getMessage());
        }

        // A filial usa o certificado da matriz: mesma raiz de CNPJ.
        $service->saveCompany($this->store, $this->company(['cnpj' => self::FILIAL]), $this->admin);
        $this->actingAs($this->admin);

        Livewire::test(StoreSettings::class, ['store' => $this->store])
            ->set('certificateFile', UploadedFile::fake()->createWithContent('empresa.pfx', $pfx))
            ->set('certificatePassword', 'senha-errada')
            ->call('uploadCertificate')
            ->assertSee('Confira a senha')
            ->assertSet('certificatePassword', '')
            ->set('certificateFile', UploadedFile::fake()->createWithContent('empresa.pfx', $pfx))
            ->set('certificatePassword', 'senha123')
            ->call('uploadCertificate')
            ->assertSee('Certificado digital salvo.')
            ->assertSet('certificatePassword', '')
            ->assertSet('certificateFile', null)
            ->assertSee('MERCEARIA E BAR EXEMPLO LTDA');

        $settings = $this->store->fresh()->fiscalSettings;
        $this->assertTrue($settings->hasCertificate());
        $this->assertSame(self::MATRIZ, $settings->certificate_cnpj);
        $this->assertSame($pfx, base64_decode($settings->certificate));
        $this->assertSame('senha123', $settings->certificate_password);
        $raw = (array) DB::table('store_fiscal_settings')->first(['certificate', 'certificate_password']);
        $this->assertStringNotContainsString('senha123', $raw['certificate_password']);
        $this->assertStringNotContainsString(base64_encode($pfx), $raw['certificate']);
        $this->assertStringNotContainsString('senha123', (string) json_encode(ActivityLog::pluck('properties')));
        $this->assertTrue($settings->certificate_valid_until->isAfter(now()->addDays(360)));

        // Trocar para o CNPJ de outra empresa exige remover o certificado antes.
        try {
            $service->saveCompany($this->store, $this->company(['cnpj' => '12ABC34501DE35']), $this->admin);
            $this->fail('Deveria impedir a troca de empresa com certificado.');
        } catch (BusinessRuleException $e) {
            $this->assertStringContainsString('outra empresa', $e->getMessage());
        }

        $service->removeCertificate($this->store, $this->admin);
        $this->assertFalse($this->store->fresh()->fiscalSettings->hasCertificate());
        $this->assertNull(DB::table('store_fiscal_settings')->value('certificate'));
    }

    public function test_certificate_of_other_company_expired_or_personal_is_refused(): void
    {
        $service = app(FiscalSettingsService::class);
        $service->saveCompany($this->store, $this->company(), $this->admin);

        $expired = $this->pfx('MERCEARIA:'.self::MATRIZ, days: 1);
        $cases = [
            'outra empresa' => [$this->pfx('OUTRA EMPRESA:12ABC34501DE35'), 'de outra empresa'],
            'pessoa física' => [$this->pfx('FULANO DE TAL:12345678909'), 'não é de pessoa jurídica'],
            'vencido' => [$expired, 'venceu em'],
        ];

        foreach ($cases as $case => [$pfx, $message]) {
            if ($case === 'vencido') {
                // O certificado de teste vale um dia: três dias depois está vencido.
                $this->travel(3)->days();
            }

            try {
                $service->uploadCertificate($this->store, $pfx, 'senha123', $this->admin);
                $this->fail("Deveria recusar: {$case}.");
            } catch (BusinessRuleException $e) {
                $this->assertStringContainsString($message, $e->getMessage(), $case);
            }
        }

        $this->assertFalse($this->store->fresh()->fiscalSettings->hasCertificate());
    }

    public function test_demo_mode_blocks_real_certificate_and_csc(): void
    {
        config(['loja.demo.enabled' => true]);
        $service = app(FiscalSettingsService::class);
        $service->saveCompany($this->store, $this->company(), $this->admin);

        foreach ([
            fn () => $service->uploadCertificate($this->store, $this->pfx('EMPRESA:'.self::MATRIZ), 'senha123', $this->admin),
            fn () => $service->saveCsc($this->store, '1', 'ABCDEF1234567890ABCDEF1234567890', $this->admin),
        ] as $action) {
            try {
                $action();
                $this->fail('A demonstração deveria bloquear.');
            } catch (BusinessRuleException $e) {
                $this->assertStringContainsString('Na demonstração', $e->getMessage());
            }
        }

        $this->assertFalse($this->store->fresh()->fiscalSettings->hasCertificate());
        $this->actingAs($this->admin)->get(route('fiscal.store', $this->store->id))->assertSee('o envio de certificado digital e de CSC está bloqueado');
    }

    public function test_readiness_lists_what_is_missing_and_warns_before_certificate_expires(): void
    {
        $this->assertSame(['empresa' => 'pendente', 'certificado' => 'pendente', 'csc' => 'pendente', 'perfil' => 'pendente'], $this->checks());

        $service = app(FiscalSettingsService::class);
        $service->saveCompany($this->store, $this->company(), $this->admin);
        $service->saveCsc($this->store, '1', 'ABCDEF1234567890ABCDEF1234567890', $this->admin);
        $service->uploadCertificate($this->store, $this->pfx('EMPRESA:'.self::MATRIZ, days: 20), 'senha123', $this->admin);
        $this->profile();

        $this->assertSame(['empresa' => 'ok', 'certificado' => 'aviso', 'csc' => 'ok', 'perfil' => 'ok'], $this->checks());

        // No regime normal o perfil precisa de CST: só CSOSN não serve.
        $service->saveCompany($this->store, $this->company(['tax_regime' => 3]), $this->admin);
        $this->assertSame('pendente', $this->checks()['perfil']);

        $this->product('Arroz 5 kg');
        $this->product('Feijão 1 kg', attributes: ['ncm' => '07133399']);
        $this->product('Cerveja lata', attributes: ['ncm' => '22030000', 'tax_profile_id' => $this->profile(['name' => 'Bebidas ST', 'cfop' => '5405', 'icms_csosn' => '500', 'icms_cst' => '60'])->id]);
        $this->product('Produto inativo', attributes: ['is_active' => false]);

        $products = app(FiscalReadiness::class)->products();
        $this->assertSame(3, $products['total']);
        $this->assertSame(2, $products['classified']);
        $this->assertSame(1, $products['without_ncm']);
        $this->assertSame(1, $products['substitution_without_cest']);

        $this->actingAs($this->userWith(['fiscal.ver']))->get(route('fiscal.index'))->assertOk()
            ->assertSee('impedem a emissão')
            ->assertSee('2</strong> de <strong>3</strong> produtos ativos com NCM', false)
            ->assertSee('vence em');
    }

    public function test_tax_profiles_rules_and_default(): void
    {
        $service = app(TaxProfileService::class);
        $first = $this->profile();
        $this->assertTrue($first->is_default, 'O primeiro perfil vira o padrão.');

        foreach ([
            ['cfop' => '6102'],
            ['icms_csosn' => null, 'icms_cst' => null],
            ['icms_csosn' => null, 'icms_cst' => '00', 'icms_rate' => 0],
            ['pis_cst' => '50'],
            ['icms_csosn' => '201'],
        ] as $invalid) {
            try {
                $this->profile(['name' => 'Inválido'] + $invalid);
                $this->fail('Perfil inválido aceito: '.json_encode($invalid));
            } catch (BusinessRuleException) {
                // esperado
            }
        }

        $normal = $this->profile(['name' => 'Regime normal 18%', 'icms_csosn' => null, 'icms_cst' => '00', 'icms_rate' => 1800]);
        $this->assertFalse($normal->is_default);
        $this->assertSame('CST 00 (18,00%)', $normal->icmsSummary());

        $service->makeDefault($normal, $this->admin);
        $this->assertTrue($normal->fresh()->is_default);
        $this->assertFalse($first->fresh()->is_default);
        $this->assertSame(1, TaxProfile::where('is_default', true)->count());

        $this->expectException(BusinessRuleException::class);
        $service->save($normal->fresh(), ['is_active' => false] + $normal->only(['name', 'cfop', 'icms_csosn', 'icms_cst', 'icms_rate', 'pis_cst', 'cofins_cst', 'ibscbs_cst', 'ibscbs_class', 'notes']), $this->admin);
    }

    public function test_tax_profiles_screen_respects_permissions(): void
    {
        $viewer = $this->userWith(['fiscal.ver']);
        $this->actingAs($viewer)->get(route('fiscal.profiles'))->assertOk()->assertDontSee('Novo perfil');
        Livewire::actingAs($viewer)->test(TaxProfiles::class)->call('create')->assertForbidden();

        Livewire::actingAs($this->userWith(['fiscal.ver', 'fiscal.configurar']))->test(TaxProfiles::class)
            ->call('create')
            ->set('name', 'Revenda Simples')->set('cfop', '5102')->set('icmsCsosn', '102')->set('pisCst', '49')->set('cofinsCst', '49')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Perfil fiscal salvo.')
            ->assertSee('Padrão');

        $this->assertTrue(TaxProfile::where('name', 'Revenda Simples')->sole()->is_default);
    }

    public function test_product_form_saves_fiscal_data(): void
    {
        $profile = $this->profile();
        $inactive = $this->profile(['name' => 'Antigo']);
        $product = $this->product('Camiseta', attributes: ['tax_profile_id' => $inactive->id]);
        $inactive->forceFill(['is_active' => false])->save();
        $this->actingAs($this->admin);

        Livewire::test(ProductForm::class, ['product' => $product->id])
            ->assertSet('taxProfileId', (string) $inactive->id)
            ->set('ncm', '123')
            ->call('save')
            ->assertHasErrors(['ncm']);

        // Manter o perfil que foi desativado é permitido.
        Livewire::test(ProductForm::class, ['product' => $product->id])
            ->set('ncm', '6109.10.00')->set('origin', '2')
            ->call('save')
            ->assertHasNoErrors();

        $product->refresh();
        $this->assertSame('61091000', $product->ncm);
        $this->assertSame(2, $product->origin);
        $this->assertSame($inactive->id, $product->tax_profile_id);

        Livewire::test(ProductForm::class, ['product' => $product->id])
            ->assertSet('ncm', '6109.10.00')
            ->set('taxProfileId', (string) $profile->id)->set('cest', '28.038.00')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame($profile->id, $product->fresh()->tax_profile_id);
        $this->assertSame('2803800', $product->fresh()->cest);
        $this->assertSame('UN', $product->fiscalUnit());
    }

    public function test_classification_one_by_one_and_in_bulk(): void
    {
        $food = Category::create(['name' => 'Alimentos']);
        $grains = Category::create(['name' => 'Grãos', 'parent_id' => $food->id]);
        $rice = $this->product('Arroz', $grains);
        $beans = $this->product('Feijão', $food, ['ncm' => '07133399']);
        $old = $this->product('Fubá antigo', $food, ['is_active' => false]);
        $soap = $this->product('Sabonete', Category::create(['name' => 'Higiene']));
        $profile = $this->profile();

        $accountant = User::factory()->create()->assignRole('Contador');
        $this->actingAs($accountant)->get(route('fiscal.products'))->assertOk()->assertSee('Arroz')->assertDontSee('Feijão');
        $this->actingAs($this->userWith(['produtos.ver', 'produtos.editar']))->get(route('fiscal.products'))->assertForbidden();

        Livewire::actingAs($accountant)->test(ProductClassification::class)
            ->set('showBulk', true)
            ->set('bulkCategoryId', (string) $food->id)
            ->set('bulkNcm', '1006.30.21')
            ->set('bulkProfileId', (string) $profile->id)
            ->call('applyBulk')
            ->assertHasNoErrors()
            ->assertSee('1 produto atualizado.');

        $this->assertSame('10063021', $rice->fresh()->ncm, 'Subcategoria entra no lote.');
        $this->assertSame($profile->id, $rice->fresh()->tax_profile_id);
        $this->assertSame('07133399', $beans->fresh()->ncm, 'Quem já tinha NCM fica como estava.');
        $this->assertNull($old->fresh()->ncm, 'Inativos ficam de fora.');
        $this->assertNull($soap->fresh()->ncm);

        Livewire::actingAs($accountant)->test(ProductClassification::class)
            ->call('edit', $soap->id)
            ->set('ncm', '3401.11.90')->set('origin', '1')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Classificação salva.');

        $this->assertSame('34011190', $soap->fresh()->ncm);
        $this->assertSame(1, $soap->fresh()->origin);
        $this->assertTrue(ActivityLog::where('event', 'fiscal.bulk_classified')->exists());
        $this->assertTrue(ActivityLog::where('event', 'fiscal.product_classified')->exists());
    }

    public function test_fiscal_sheet_round_trip_for_the_accountant(): void
    {
        $profile = $this->profile(['name' => 'Bebidas ST', 'cfop' => '5405', 'icms_csosn' => '500']);
        $rice = $this->product('Arroz', attributes: ['internal_code' => 'ARZ1']);
        $beer = $this->product('=Cerveja', attributes: ['internal_code' => 'CRV1', 'ncm' => '22030000']);
        $soap = $this->product('Sabonete', attributes: ['internal_code' => 'SAB1', 'ncm' => '34011190']);
        $accountant = User::factory()->create()->assignRole('Contador');

        $csv = $this->actingAs($accountant)->get(route('fiscal.products.sheet'))->assertOk()->streamedContent();
        $this->assertStringContainsString('codigo;produto;categoria;unidade;ncm;cest;origem;perfil_fiscal', $csv);
        $this->assertStringContainsString("CRV1;'=Cerveja;", $csv, 'Fórmulas são neutralizadas.');
        $this->assertStringContainsString('SAB1;Sabonete;Mercearia;UN;3401.11.90', $csv);

        $bad = "codigo;produto;ncm;cest;origem;perfil_fiscal\nARZ1;Arroz;1006.30.21;;;\nXXX;Fantasma;1234.56.78;;;\nCRV1;Cerveja;12;;;\nSAB1;Sabonete;;;;Inexistente\n";
        Livewire::actingAs($accountant)->test(ProductClassification::class)
            ->set('showSheet', true)
            ->set('sheetFile', UploadedFile::fake()->createWithContent('fiscal.csv', $bad))
            ->call('analyzeSheet')
            ->assertSee('produto de código "XXX" não encontrado')
            ->assertSee('O NCM tem 8 números')
            ->assertSee('perfil fiscal "Inexistente" não existe')
            ->assertDontSee('Gravar alterações')
            ->call('importSheet')
            ->assertSee('Corrija os erros');
        $this->assertNull($rice->fresh()->ncm);

        $good = "\u{FEFF}codigo;produto;ncm;cest;origem;perfil_fiscal\nARZ1;Arroz;1006.30.21;;;\nCRV1;Cerveja;;03.001.00;;bebidas st\nSAB1;Sabonete;3401.11.90;;;\n";
        Livewire::actingAs($accountant)->test(ProductClassification::class)
            ->set('showSheet', true)
            ->set('sheetFile', UploadedFile::fake()->createWithContent('fiscal.csv', $good))
            ->call('analyzeSheet')
            ->assertSee('3 linha(s) lida(s); <strong>2</strong> produto(s) com alteração.', false)
            ->call('importSheet')
            ->assertSee('2 produtos atualizados pela planilha.');

        $this->assertSame('10063021', $rice->fresh()->ncm);
        $this->assertSame('22030000', $beer->fresh()->ncm, 'Célula vazia mantém o valor.');
        $this->assertSame('0300100', $beer->fresh()->cest);
        $this->assertSame($profile->id, $beer->fresh()->tax_profile_id);
        $this->assertTrue(ActivityLog::where('event', 'fiscal.sheet_imported')->exists());
    }

    public function test_product_import_accepts_fiscal_columns(): void
    {
        $profile = $this->profile(['name' => 'Bebidas ST', 'cfop' => '5405', 'icms_csosn' => '500']);
        $this->actingAs($this->userWith(['produtos.criar', 'produtos.ver']));

        Livewire::test(Import::class)
            ->set('file', UploadedFile::fake()->createWithContent('ruim.csv', "nome;categoria;preco_venda;ncm;perfil_fiscal;origem\nCerveja;Bebidas;5,90;2203;;\nRefrigerante;Bebidas;6,90;;Nao existe;\nSuco;Bebidas;4,90;;;9\n"))
            ->call('analyze')
            ->assertSee('o NCM tem 8 números')
            ->assertSee('perfil fiscal "Nao existe" não existe')
            ->assertSee('origem da mercadoria inválida');

        Livewire::test(Import::class)
            ->set('file', UploadedFile::fake()->createWithContent('bom.csv', "nome;categoria;preco_venda;ncm;cest;origem;perfil\nCerveja Lata;Bebidas;5,90;2203.00.00;03.021.00;0;Bebidas ST\nPão de forma;Padaria;8,90;;;;\n"))
            ->call('analyze')
            ->call('import')
            ->assertRedirect(route('products.index'));

        $beer = Product::where('name', 'Cerveja Lata')->sole();
        $this->assertSame('22030000', $beer->ncm);
        $this->assertSame('0302100', $beer->cest);
        $this->assertSame($profile->id, $beer->tax_profile_id);
        $this->assertNull(Product::where('name', 'Pão de forma')->sole()->ncm);
    }

    public function test_default_roles_and_menu(): void
    {
        $this->assertTrue(Role::findByName('Contador')->hasPermissionTo('fiscal.produtos'));
        $this->assertFalse(Role::findByName('Contador')->hasPermissionTo('produtos.editar'), 'O contador não mexe em preço nem estoque.');
        $this->assertTrue(Role::findByName('Gerente')->hasPermissionTo('fiscal.ver'));
        $this->assertFalse(Role::findByName('Gerente')->hasPermissionTo('fiscal.configurar'), 'Certificado e CSC ficam com o administrador.');

        $this->actingAs($this->admin)->get(route('dashboard'))->assertOk()
            ->assertSee('Situação fiscal')->assertSee('Classificação fiscal')->assertSee('Perfis fiscais');
        $this->actingAs($this->userWith(['pdv.vender']))->get(route('dashboard'))->assertOk()->assertDontSee('Situação fiscal');
        $this->actingAs($this->admin)->get(route('fiscal.products'))->assertOk()->assertSee('id="help-panel"', false)->assertSee('Classificação fiscal dos produtos');
    }
}
