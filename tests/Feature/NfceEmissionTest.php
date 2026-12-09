<?php

namespace Tests\Feature;

use App\Exceptions\BusinessRuleException;
use App\Livewire\Fiscal\Documents;
use App\Livewire\Fiscal\StoreSettings;
use App\Livewire\Sales\Pos;
use App\Livewire\Sales\Show;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\FiscalDocument;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\Store;
use App\Models\StoreFiscalSetting;
use App\Models\TaxProfile;
use App\Models\User;
use App\Services\CashService;
use App\Services\Fiscal\GatewayResult;
use App\Services\Fiscal\GatewayUnavailable;
use App\Services\Fiscal\NfceBuilder;
use App\Services\Fiscal\NfceGateway;
use App\Services\Fiscal\SimulatedGateway;
use App\Services\NfceService;
use App\Services\SaleService;
use App\Services\StockEntryService;
use App\Services\TaxProfileService;
use App\Support\Fiscal\AccessKey;
use App\Support\Fiscal\Gtin;
use Database\Seeders\PaymentMethodsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class NfceEmissionTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private const CPF = '52998224725';

    private User $admin;

    private User $seller;

    private Store $store;

    private PaymentMethod $pix;

    private PaymentMethod $cash;

    private ProductVariant $rice;

    private ProductVariant $cheese;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 10:00:00');

        $this->seed(PaymentMethodsSeeder::class);
        $this->pix = PaymentMethod::where('type', PaymentMethod::PIX)->sole();
        $this->cash = PaymentMethod::where('type', PaymentMethod::CASH)->sole();
        $this->admin = $this->admin();
        $this->seller = $this->userWith(['pdv.vender', 'pdv.desconto', 'pdv.desconto_livre', 'caixa.operar', 'vendas.cancelar', 'fiscal.emitir', 'estoque.entrada']);
        $this->store = Store::main();

        app(TaxProfileService::class)->save(null, [
            'name' => 'Revenda Simples', 'cfop' => '5102', 'icms_csosn' => '102', 'icms_cst' => null, 'icms_rate' => 0,
            'pis_cst' => '49', 'cofins_cst' => '49', 'ibscbs_cst' => null, 'ibscbs_class' => null, 'is_active' => true, 'notes' => null,
        ], $this->admin);

        $category = Category::create(['name' => 'Mercearia']);
        $rice = Product::create(['name' => 'Arroz 1 kg', 'category_id' => $category->id, 'sale_price' => '6.50', 'ncm' => '10063021']);
        $this->rice = ProductVariant::create(['product_id' => $rice->id, 'sku' => 'ARZ-1', 'barcode' => '4006381333931', 'sale_price' => '6.50', 'cost_price' => '4.00']);
        $cheese = Product::create(['name' => 'Queijo coalho', 'category_id' => $category->id, 'sale_price' => '49.90', 'unit' => 'kg', 'ncm' => '04069090']);
        $this->cheese = ProductVariant::create(['product_id' => $cheese->id, 'sku' => 'QJO-1', 'sale_price' => '49.90', 'cost_price' => '30.00']);

        app(StockEntryService::class)->register($this->seller, null, 'NF 1', null, [
            ['variant_id' => $this->rice->id, 'quantity' => 100, 'unit_cost' => null],
            ['variant_id' => $this->cheese->id, 'quantity' => 20000, 'unit_cost' => null],
        ]);

        app(CashService::class)->open($this->seller, 0);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Loja pronta para emitir em homologação, com o emissor simulado. */
    private function enableStore(array $overrides = []): StoreFiscalSetting
    {
        $settings = $this->store->fiscalSettings()->firstOrNew([]);
        $settings->forceFill($overrides + [
            'legal_name' => 'Mercearia Exemplo Ltda', 'cnpj' => '11222333000181', 'state_registration' => '199999999',
            'tax_regime' => 1, 'zip' => '64000000', 'street' => 'Rua A', 'number' => '10', 'district' => 'Centro',
            'city_code' => '2211001', 'city_name' => 'Teresina', 'state' => 'PI', 'nfce_series' => 1, 'nfce_next_number' => 1,
            'csc_id' => '1', 'csc_token' => 'ABCDEF1234567890ABCDEF1234567890',
        ])->save();

        app(NfceService::class)->setEnabled($this->store, true, $this->admin);

        return $settings->fresh();
    }

    private function sell(?array $lines = null, ?array $payments = null, int $orderDiscount = 0): Sale
    {
        $lines ??= [['variant_id' => $this->rice->id, 'quantity' => 2, 'discount' => 0]];
        $payments ??= [['method_id' => $this->pix->id, 'amount' => 1300]];

        return app(SaleService::class)->finalize($this->seller, $lines, $payments, null, $orderDiscount, null, (string) Str::uuid());
    }

    private function fakeGateway(array $results): FakeGateway
    {
        $fake = new FakeGateway($results);
        $this->app->instance(NfceGateway::class, $fake);
        $this->app->forgetInstance(NfceService::class);

        return $fake;
    }

    public function test_access_key_and_gtin(): void
    {
        $key = AccessKey::make('PI', Carbon::parse('2026-12-10'), '11222333000181', 65, 1, 123, 1, 12345678);

        $this->assertSame(44, strlen($key));
        $this->assertStringStartsWith('222612'.'11222333000181'.'65'.'001'.'000000123'.'1'.'12345678', $key);
        $this->assertTrue(AccessKey::isValid($key));
        $this->assertFalse(AccessKey::isValid(substr($key, 0, 43).(($key[43] + 1) % 10)));

        $alphanumeric = AccessKey::make('PI', Carbon::parse('2026-12-10'), '12ABC34501DE35', 65, 1, 1, 1, 87654321);
        $this->assertTrue(AccessKey::isValid($alphanumeric), 'A chave aceita o CNPJ alfanumérico.');
        $this->assertSame('2226 1211 2223', substr(AccessKey::format($key), 0, 14));

        $this->assertTrue(Gtin::isValid('4006381333931'));
        $this->assertTrue(Gtin::isValid('96385074'));
        $this->assertFalse(Gtin::isValid('4006381333932'));
        $this->assertFalse(Gtin::isValid('2000000000015'), 'Código interno da loja não é GTIN.');
        $this->assertSame(Gtin::NONE, Gtin::forInvoice(null));
    }

    public function test_enabling_requires_company_data_and_csc_but_not_certificate_in_simulator(): void
    {
        $service = app(NfceService::class);

        try {
            $service->setEnabled($this->store, true, $this->admin);
            $this->fail('Ligou sem dados.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('faltam dados da empresa', $exception->getMessage());
            $this->assertStringContainsString('falta o CSC', $exception->getMessage());
        }

        $settings = $this->enableStore();
        $this->assertTrue($settings->nfce_enabled);
        $this->assertFalse($settings->hasCertificate());
        $this->assertTrue(ActivityLog::where('event', 'fiscal.nfce_enabled')->exists());

        // Em produção o simulador recusa: ali a nota teria valor fiscal.
        $settings->forceFill(['environment' => StoreFiscalSetting::PRODUCTION, 'nfce_enabled' => false])->save();
        $this->expectExceptionMessage('não emite em produção');
        $service->setEnabled($this->store, true, $this->admin);
    }

    public function test_pos_sale_is_issued_with_nfce_and_prints_danfe(): void
    {
        $this->enableStore();

        Livewire::actingAs($this->seller)->test(Pos::class)
            ->set('cart', [['variant_id' => $this->rice->id, 'quantity' => '2', 'discount' => '']])
            ->set('payments', [['method_id' => $this->cash->id, 'label' => 'Dinheiro', 'is_cash' => true, 'amount' => '20', 'credit_code' => null]])
            ->set('recipientDocument', '529.982.247-25')
            ->call('finalize')
            ->assertRedirect();

        $sale = Sale::latest('id')->first();
        $document = $sale->fiscalDocument;

        $this->assertSame(FiscalDocument::AUTHORIZED, $document->status);
        $this->assertSame(1, $document->number);
        $this->assertSame(2, StoreFiscalSetting::where('store_id', $this->store->id)->value('nfce_next_number'));
        $this->assertTrue(AccessKey::isValid($document->access_key));
        $this->assertSame(15, strlen($document->protocol));
        $this->assertSame(self::CPF, $document->recipient_document);
        $this->assertSame(SimulatedGateway::NAME, $document->driver);
        $this->assertSame(1300, $document->total_cents);

        $payload = $document->payload;
        $this->assertSame(NfceBuilder::HOMOLOGATION_TEXT, $payload['itens'][0]['xProd'], 'Em homologação o 1º item leva o texto exigido.');
        $this->assertSame('4006381333931', $payload['itens'][0]['cEAN']);
        $this->assertSame('10063021', $payload['itens'][0]['NCM']);
        $this->assertSame('102', $payload['itens'][0]['ICMS']['CSOSN']);
        $this->assertSame('2', $payload['itens'][0]['qCom']);
        $this->assertEquals([['tPag' => '01', 'xPag' => null, 'vPag_cents' => 2000, 'tpIntegra' => null]], $payload['pagamentos']);
        $this->assertSame(700, $payload['vTroco_cents']);
        $this->assertSame(self::CPF, $payload['destinatario']['CPF']);

        // Na tela da venda o CPF aparece mascarado; no DANFE, completo (documento fiscal).
        $this->actingAs($this->seller)->get(route('sales.show', $sale->id))->assertOk()
            ->assertSee('***.982.247-**')->assertDontSee('529.982.247-25')->assertSee('Imprimir NFC-e');

        $this->actingAs($this->seller)->get(route('fiscal.danfe', $document->id))->assertOk()
            ->assertSee('SEM VALOR FISCAL (SIMULAÇÃO)')
            ->assertSee('CONSUMIDOR CPF 529.982.247-25')
            ->assertSee(AccessKey::format($document->access_key))
            ->assertSee('<svg', false)
            ->assertSee('Troco R$');

        // Quem não vê a venda nem o fiscal não abre o DANFE.
        $this->actingAs($this->userWith(['pdv.vender']))->get(route('fiscal.danfe', $document->id))->assertForbidden();
        $this->actingAs($this->userWith(['fiscal.ver']))->get(route('fiscal.danfe', $document->id))->assertOk();
    }

    public function test_fractional_items_discounts_and_payments_go_to_the_note(): void
    {
        $this->enableStore();

        // 1,5 kg de queijo (R$ 74,85) + 2 arroz (R$ 13,00) = R$ 87,85, com R$ 7,85 de desconto geral.
        $sale = $this->sell([
            ['variant_id' => $this->rice->id, 'quantity' => 2, 'discount' => 0],
            ['variant_id' => $this->cheese->id, 'quantity' => 1500, 'discount' => 0],
        ], [['method_id' => $this->pix->id, 'amount' => 8000]], 785);

        $document = app(NfceService::class)->emitForSale($sale, $this->seller);
        $items = $document->payload['itens'];

        $this->assertSame(FiscalDocument::AUTHORIZED, $document->status);
        $this->assertSame(['1.500', 'KG', '49.90', 7485], [$items[1]['qCom'], $items[1]['uCom'], $items[1]['vUnCom'], $items[1]['vProd_cents']]);
        $this->assertSame(Gtin::NONE, $items[1]['cEAN']);
        $this->assertSame(785, $items[0]['vDesc_cents'] + $items[1]['vDesc_cents'], 'O desconto geral é rateado entre os itens.');
        $this->assertSame(8000, $document->payload['totais']['vNF_cents']);
        $this->assertEquals([['tPag' => '17', 'xPag' => null, 'vPag_cents' => 8000, 'tpIntegra' => 2]], $document->payload['pagamentos']);
    }

    public function test_product_without_ncm_keeps_sale_and_does_not_spend_a_number(): void
    {
        $this->enableStore();
        $this->rice->product->update(['ncm' => null]);

        Livewire::actingAs($this->seller)->test(Pos::class)
            ->set('cart', [['variant_id' => $this->rice->id, 'quantity' => '2', 'discount' => '']])
            ->set('payments', [['method_id' => $this->pix->id, 'label' => 'Pix', 'is_cash' => false, 'amount' => '13', 'credit_code' => null]])
            ->call('finalize');

        $sale = Sale::latest('id')->first();
        $document = $sale->fiscalDocument;

        $this->assertTrue($sale->isCompleted(), 'A venda vale mesmo sem a nota.');
        $this->assertSame(FiscalDocument::PENDING, $document->status);
        $this->assertNull($document->number);
        $this->assertStringContainsString('Arroz 1 kg: sem NCM', $document->error_message);
        $this->assertSame(1, StoreFiscalSetting::where('store_id', $this->store->id)->value('nfce_next_number'));

        $this->rice->product->update(['ncm' => '10063021']);

        Livewire::actingAs($this->seller)->test(Show::class, ['sale' => $sale->id])
            ->assertSee('Emitir de novo')
            ->call('emitNfce')
            ->assertSee('autorizada');

        $this->assertSame([FiscalDocument::AUTHORIZED, 1], [$document->fresh()->status, $document->fresh()->number]);
    }

    public function test_rejected_note_keeps_its_number_for_the_next_attempt(): void
    {
        $this->enableStore();
        $fake = $this->fakeGateway([
            GatewayResult::rejected('539', 'Duplicidade de NF-e com diferença na chave de acesso'),
            null, // autoriza
        ]);
        $sale = $this->sell();

        $document = app(NfceService::class)->emitForSale($sale, $this->seller);
        $this->assertSame([FiscalDocument::REJECTED, 1, '539'], [$document->status, $document->number, $document->error_code]);
        $this->assertTrue(ActivityLog::where('event', 'fiscal.nfce_rejected')->exists());

        $document = app(NfceService::class)->emitForSale($sale, $this->seller);
        $this->assertSame([FiscalDocument::AUTHORIZED, 1, 2], [$document->status, $document->number, $document->attempts]);
        $this->assertSame(2, $fake->authorizeCalls);
        $this->assertSame(2, StoreFiscalSetting::where('store_id', $this->store->id)->value('nfce_next_number'));
    }

    public function test_note_without_answer_is_consulted_before_sending_again(): void
    {
        $this->enableStore();
        $fake = $this->fakeGateway([new GatewayUnavailable('Tempo esgotado', maybeReceived: true)]);
        $sale = $this->sell();

        $document = app(NfceService::class)->emitForSale($sale, $this->seller);
        $this->assertSame(FiscalDocument::PROCESSING, $document->status);

        $fake->consultResult = new GatewayResult(GatewayResult::AUTHORIZED, accessKey: str_repeat('1', 44), protocol: '322260000000001', at: now(), qrCodeUrl: 'https://example.invalid/qr');
        $document = app(NfceService::class)->emitForSale($sale, $this->seller);

        $this->assertSame(FiscalDocument::AUTHORIZED, $document->status);
        $this->assertSame(1, $fake->authorizeCalls, 'Não reenvia: a nota já tinha chegado.');
        $this->assertSame(1, $fake->consultCalls);

        // Sem conexão antes do envio: fica pendente, com o número reservado.
        $other = $this->sell();
        $fake->queue = [new GatewayUnavailable('Sem conexão')];
        $document = app(NfceService::class)->emitForSale($other, $this->seller);
        $this->assertSame([FiscalDocument::PENDING, 2], [$document->status, $document->number]);
    }

    public function test_cancelling_the_sale_cancels_the_note_within_the_deadline(): void
    {
        $this->enableStore();
        $sale = $this->sell();
        $document = app(NfceService::class)->emitForSale($sale, $this->seller);

        try {
            app(SaleService::class)->cancel($this->seller, $sale, 'Desistiu');
            $this->fail('Cancelou com motivo curto.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('15 caracteres', $exception->getMessage());
        }

        $this->assertTrue($sale->fresh()->isCompleted());
        $this->assertTrue($document->fresh()->isAuthorized());

        app(SaleService::class)->cancel($this->seller, $sale, 'Cliente desistiu da compra no caixa');

        $this->assertFalse($sale->fresh()->isCompleted());
        $document->refresh();
        $this->assertSame(FiscalDocument::CANCELLED, $document->status);
        $this->assertNotNull($document->cancel_protocol);
        $this->assertTrue(ActivityLog::where('event', 'fiscal.nfce_cancelled')->exists());

        $this->actingAs($this->seller)->get(route('fiscal.danfe', $document->id))->assertOk()->assertSee('NFC-e CANCELADA');
    }

    public function test_note_cannot_be_cancelled_after_the_deadline_and_the_sale_stays(): void
    {
        $this->enableStore();
        $sale = $this->sell();
        app(NfceService::class)->emitForSale($sale, $this->seller);

        $this->travel(31)->minutes();

        try {
            app(SaleService::class)->cancel($this->seller, $sale, 'Cliente desistiu da compra no caixa');
            $this->fail('Cancelou fora do prazo.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('mais de 30 minutos', $exception->getMessage());
        }

        $this->assertTrue($sale->fresh()->isCompleted());
        $this->assertTrue($sale->fiscalDocument->fresh()->isAuthorized());
    }

    public function test_cancelled_sale_discards_open_note_and_reserved_number_is_voided(): void
    {
        $this->enableStore();
        $this->fakeGateway([GatewayResult::rejected('225', 'Falha no Schema XML')]);
        $sale = $this->sell();
        $document = app(NfceService::class)->emitForSale($sale, $this->seller);
        $this->assertSame(FiscalDocument::REJECTED, $document->status);

        app(SaleService::class)->cancel($this->seller, $sale, 'Erro no lançamento');
        $document->refresh();
        $this->assertSame(FiscalDocument::DISCARDED, $document->status);
        $this->assertTrue($document->needsVoiding());

        // Quem só vê o fiscal não inutiliza; o administrador sim.
        Livewire::actingAs($this->userWith(['fiscal.ver']))->test(Documents::class)->call('startVoid', $document->id)->assertForbidden();

        Livewire::actingAs($this->admin)->test(Documents::class, ['status' => 'inutilizar'])
            ->assertSee('Inutilizar')
            ->call('startVoid', $document->id)
            ->set('voidReason', 'curto')
            ->call('void')
            ->assertHasErrors('voidReason')
            ->set('voidReason', 'Venda cancelada antes da emissão da nota')
            ->call('void')
            ->assertHasNoErrors();

        $document->refresh();
        $this->assertSame(FiscalDocument::VOIDED, $document->status);
        $this->assertNotNull($document->void_protocol);
        $this->assertTrue(ActivityLog::where('event', 'fiscal.nfce_voided')->exists());
    }

    public function test_numbering_skips_numbers_already_used(): void
    {
        $this->enableStore();
        app(NfceService::class)->emitForSale($this->sell(), $this->seller);

        // Alguém voltou o próximo número para 1: a nota seguinte pula o número já usado.
        StoreFiscalSetting::where('store_id', $this->store->id)->update(['nfce_next_number' => 1]);
        $document = app(NfceService::class)->emitForSale($this->sell(), $this->seller);

        $this->assertSame(2, $document->number);
        $this->assertSame(3, StoreFiscalSetting::where('store_id', $this->store->id)->value('nfce_next_number'));
    }

    public function test_store_without_nfce_sells_without_note_and_screens_respect_permissions(): void
    {
        $sale = $this->sell();
        $this->assertNull($sale->fiscalDocument);
        $this->expectsNoNote($sale);

        $this->actingAs($this->userWith(['pdv.vender']))->get(route('fiscal.documents'))->assertForbidden();
        $this->actingAs($this->userWith(['fiscal.ver']))->get(route('fiscal.documents'))->assertOk()->assertSee('Nenhuma nota encontrada');

        // Ligar e desligar fica com quem configura o fiscal.
        $this->enableStore();
        Livewire::actingAs($this->admin)->test(StoreSettings::class, ['store' => $this->store])
            ->assertSee('Ligada')
            ->call('toggleNfce')
            ->assertSee('NFC-e desligada nesta loja.');
        $this->assertFalse($this->store->fiscalSettings()->first()->nfce_enabled);

        // Sem a permissão de emitir, a tela da venda não oferece emitir.
        $this->enableStore();
        $other = $this->sell();
        Livewire::actingAs($this->userWith(['vendas.ver']))->test(Show::class, ['sale' => $other->id])
            ->assertDontSee('Emitir NFC-e')
            ->call('emitNfce')
            ->assertForbidden();
    }

    public function test_unsupported_tax_codes_are_reported_before_sending(): void
    {
        $this->enableStore(['tax_regime' => 3]);
        TaxProfile::query()->update(['icms_cst' => '20', 'icms_rate' => 1800, 'pis_cst' => '01']);

        $document = app(NfceService::class)->emitForSale($this->sell(), $this->seller);

        $this->assertSame(FiscalDocument::PENDING, $document->status);
        $this->assertNull($document->number);
        $this->assertStringContainsString('CST 20', $document->error_message);
        $this->assertStringContainsString('PIS com CST 01', $document->error_message);
    }

    private function expectsNoNote(Sale $sale): void
    {
        try {
            app(NfceService::class)->emitForSale($sale, $this->seller);
            $this->fail('Emitiu nota em loja sem NFC-e.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('não está ligada', $exception->getMessage());
        }

        $this->assertSame(0, FiscalDocument::count());
    }
}

/** Emissor de teste: devolve as respostas da fila, na ordem; null autoriza. */
class FakeGateway implements NfceGateway
{
    public int $authorizeCalls = 0;

    public int $consultCalls = 0;

    public ?GatewayResult $consultResult = null;

    public function __construct(public array $queue) {}

    public function name(): string
    {
        return 'teste';
    }

    public function label(): string
    {
        return 'Emissor de teste';
    }

    public function requiresCertificate(): bool
    {
        return false;
    }

    public function supportsProduction(): bool
    {
        return false;
    }

    public function authorize(StoreFiscalSetting $settings, array $payload): GatewayResult
    {
        $this->authorizeCalls++;
        $next = array_shift($this->queue);

        if ($next instanceof GatewayUnavailable) {
            throw $next;
        }

        return $next ?? (new SimulatedGateway)->authorize($settings, $payload);
    }

    public function consult(StoreFiscalSetting $settings, FiscalDocument $document): GatewayResult
    {
        $this->consultCalls++;

        return $this->consultResult ?? new GatewayResult(GatewayResult::NOT_FOUND);
    }

    public function cancel(StoreFiscalSetting $settings, FiscalDocument $document, string $reason): GatewayResult
    {
        return (new SimulatedGateway)->cancel($settings, $document, $reason);
    }

    public function voidNumbers(StoreFiscalSetting $settings, int $series, int $from, int $to, string $reason): GatewayResult
    {
        return (new SimulatedGateway)->voidNumbers($settings, $series, $from, $to, $reason);
    }
}
