<?php

namespace App\Services\Fiscal;

use App\Exceptions\BusinessRuleException;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\StoreFiscalSetting;
use App\Models\TaxProfile;
use App\Support\Fiscal\Cnpj;
use App\Support\Fiscal\FiscalCodes;
use App\Support\Fiscal\Gtin;
use App\Support\Money;
use App\Support\Quantity;

/**
 * Monta os dados da NFC-e a partir da venda, num formato neutro (campos com os
 * nomes do layout da nota) que cada serviço de emissão converte para a sua API.
 * Antes de montar, confere tudo o que já se sabe que a Secretaria da Fazenda
 * recusaria e lista os problemas de uma vez, sem gastar número de nota.
 */
class NfceBuilder
{
    /** Texto que a Secretaria da Fazenda exige no 1º item em homologação. */
    public const HOMOLOGATION_TEXT = 'NOTA FISCAL EMITIDA EM AMBIENTE DE HOMOLOGACAO - SEM VALOR FISCAL';

    /** Meio de pagamento (tPag) de cada forma de pagamento do sistema. */
    public const PAYMENT_CODES = [
        PaymentMethod::CASH => '01',
        PaymentMethod::CREDIT => '03',
        PaymentMethod::DEBIT => '04',
        PaymentMethod::CREDIARIO => '05',
        PaymentMethod::STORE_CREDIT => '05',
        PaymentMethod::PIX => '17',
        PaymentMethod::OTHER => '99',
    ];

    /** Descrição de cada meio de pagamento no DANFE. */
    public const PAYMENT_LABELS = [
        '01' => 'Dinheiro', '03' => 'Cartão de Crédito', '04' => 'Cartão de Débito', '05' => 'Crédito Loja',
        '17' => 'Pagamento Instantâneo (PIX)', '90' => 'Sem pagamento', '99' => 'Outros',
    ];

    /** CSOSN e CST que o sistema ainda não calcula (pedem dados que o perfil não tem). */
    private const UNSUPPORTED_ICMS = [
        '101' => 'CSOSN 101 exige o percentual de crédito do Simples',
        '20' => 'CST 20 exige o percentual de redução da base de cálculo',
    ];

    /**
     * @return array<string, mixed> Sem a identificação (número, série, data), que o NfceService acrescenta.
     *
     * @throws BusinessRuleException com todos os problemas encontrados.
     */
    public function build(Sale $sale, StoreFiscalSetting $settings, ?string $recipient): array
    {
        $sale->loadMissing(['items.variant.product.taxProfile', 'payments.method', 'store']);
        $problems = $this->settingsProblems($settings);
        $default = TaxProfile::default();
        $items = [];

        foreach ($sale->items as $index => $item) {
            $line = $this->item($item, $index + 1, $settings, $default, $problems);

            if ($line !== null) {
                $items[] = $line;
            }
        }

        if ($recipient !== null && ! (preg_match('/^\d{11}$/', $recipient) || Cnpj::isValid($recipient))) {
            $problems[] = 'CPF ou CNPJ do consumidor inválido.';
        }

        if ($problems !== []) {
            throw new BusinessRuleException('A NFC-e não pode ser emitida: '.implode(' ', array_unique($problems)));
        }

        if (! $settings->isProduction() && $items !== []) {
            $items[0]['xProd'] = self::HOMOLOGATION_TEXT;
        }

        $products = array_sum(array_column($items, 'vProd_cents'));
        $discounts = array_sum(array_column($items, 'vDesc_cents'));
        $total = $products - $discounts;

        if ($total !== Money::toCents($sale->total)) {
            throw new BusinessRuleException('A NFC-e não pode ser emitida: a soma dos itens não confere com o total da venda.');
        }

        return [
            'modelo' => 65,
            'ambiente' => $settings->isProduction() ? 1 : 2,
            'emitente' => [
                'CNPJ' => $settings->cnpj,
                'xNome' => $settings->legal_name,
                'xFant' => $sale->store?->name,
                'IE' => $settings->state_registration,
                'CRT' => $settings->tax_regime,
                'endereco' => [
                    'xLgr' => $settings->street, 'nro' => $settings->number, 'xCpl' => $settings->complement,
                    'xBairro' => $settings->district, 'cMun' => $settings->city_code, 'xMun' => $settings->city_name,
                    'UF' => $settings->state, 'CEP' => $settings->zip,
                ],
            ],
            'destinatario' => $recipient === null ? null : [
                strlen($recipient) === 11 ? 'CPF' : 'CNPJ' => $recipient,
                'xNome' => $settings->isProduction() ? null : self::HOMOLOGATION_TEXT,
            ],
            'itens' => $items,
            'totais' => [
                'vProd_cents' => $products,
                'vDesc_cents' => $discounts,
                'vBC_cents' => array_sum(array_map(fn ($line) => $line['ICMS']['vBC_cents'], $items)),
                'vICMS_cents' => array_sum(array_map(fn ($line) => $line['ICMS']['vICMS_cents'], $items)),
                'vNF_cents' => $total,
            ],
            'pagamentos' => $this->payments($sale),
            'vTroco_cents' => Money::toCents($sale->change_amount),
            'infCpl' => "Venda {$sale->number()}",
        ];
    }

    /** @return list<string> */
    private function settingsProblems(StoreFiscalSetting $settings): array
    {
        $problems = [];
        $missing = $settings->exists ? $settings->missingCompanyFields() : ['todos os dados'];

        if ($missing !== []) {
            $problems[] = 'Faltam dados fiscais da loja: '.implode(', ', $missing).'.';
        }

        if (! $settings->hasCsc()) {
            $problems[] = 'Falta o CSC da loja.';
        }

        return $problems;
    }

    /**
     * @param  list<string>  $problems
     * @return array<string, mixed>|null
     */
    private function item(SaleItem $item, int $number, StoreFiscalSetting $settings, ?TaxProfile $default, array &$problems): ?array
    {
        /** @var Product|null $product */
        $product = $item->variant?->product;
        $name = $item->description;

        if (! $product) {
            $problems[] = "O item {$name} não tem mais cadastro.";

            return null;
        }

        $profile = $product->taxProfile ?? $default;

        if (! FiscalCodes::isNcm($product->ncm)) {
            $problems[] = "{$product->name}: sem NCM.";
        }

        if (! $profile) {
            $problems[] = 'Cadastre um perfil fiscal padrão.';

            return null;
        }

        if (! $profile->is_active) {
            $problems[] = "{$product->name}: o perfil fiscal {$profile->name} está inativo.";
        }

        if (! $profile->servesRegime($settings->tax_regime)) {
            $problems[] = "O perfil fiscal {$profile->name} não tem o ".($settings->usesCsosn() ? 'CSOSN' : 'CST do ICMS').' exigido pelo regime da loja.';

            return null;
        }

        $code = $settings->usesCsosn() ? $profile->icms_csosn : $profile->icms_cst;

        if (isset(self::UNSUPPORTED_ICMS[$code])) {
            $problems[] = "Perfil fiscal {$profile->name}: ".self::UNSUPPORTED_ICMS[$code].', que o sistema ainda não calcula. Use outro código ou fale com a DevZero1.';
        }

        foreach (['PIS' => $profile->pis_cst, 'COFINS' => $profile->cofins_cst] as $tax => $cst) {
            if ($cst === '01') {
                $problems[] = "Perfil fiscal {$profile->name}: {$tax} com CST 01 exige alíquota, que o sistema ainda não calcula.";
            }
        }

        if ($code === '00' && $profile->icms_rate <= 0) {
            $problems[] = "Perfil fiscal {$profile->name}: informe a alíquota do ICMS.";
        }

        $gross = Quantity::amount(Money::toCents($item->unit_price), $item->quantity, $item->unit);
        $discount = Money::toCents($item->discount);
        $net = $gross - $discount;
        $taxed = $code === '00';
        $base = $taxed ? $net : 0;
        $scale = Quantity::scale($item->unit);

        return [
            'nItem' => $number,
            'cProd' => $item->sku ?: (string) $product->id,
            'cEAN' => Gtin::forInvoice($item->variant->barcode),
            'xProd' => mb_substr($item->description, 0, 120),
            'NCM' => $product->ncm,
            'CEST' => $product->cest,
            'CFOP' => $profile->cfop,
            'uCom' => self::unitFor($item->unit),
            'qCom' => number_format($item->quantity / $scale, $scale > 1 ? 3 : 0, '.', ''),
            'vUnCom' => number_format(Money::toCents($item->unit_price) / 100, 2, '.', ''),
            'vProd_cents' => $gross,
            'vDesc_cents' => $discount,
            'orig' => (int) $product->origin,
            'ICMS' => [
                ($settings->usesCsosn() ? 'CSOSN' : 'CST') => $code,
                'pICMS' => $taxed ? $profile->icms_rate : 0,
                'vBC_cents' => $base,
                'vICMS_cents' => $taxed ? (int) round($base * $profile->icms_rate / 10000) : 0,
            ],
            'PIS' => ['CST' => $profile->pis_cst],
            'COFINS' => ['CST' => $profile->cofins_cst],
            'IBSCBS' => $profile->ibscbs_cst ? ['CST' => $profile->ibscbs_cst, 'cClassTrib' => $profile->ibscbs_class] : null,
        ];
    }

    /** @return list<array{tPag: string, xPag: ?string, vPag_cents: int, tpIntegra: ?int}> */
    private function payments(Sale $sale): array
    {
        $rows = $sale->payments->map(function (SalePayment $payment) {
            $type = $payment->store_credit_id ? PaymentMethod::STORE_CREDIT : $payment->method->type;
            $code = self::PAYMENT_CODES[$type] ?? '99';

            return [
                'tPag' => $code,
                'xPag' => $code === '99' ? mb_substr($payment->method->name, 0, 60) : null,
                // Dinheiro vai com o valor recebido; o troco sai em vTroco.
                'vPag_cents' => Money::toCents($payment->received_amount ?? $payment->amount),
                // Cartão e Pix sem integração com a maquininha (tpIntegra 2).
                'tpIntegra' => in_array($code, ['03', '04', '17'], true) ? 2 : null,
            ];
        })->values()->all();

        return $rows === [] ? [['tPag' => '90', 'xPag' => null, 'vPag_cents' => 0, 'tpIntegra' => null]] : $rows;
    }

    private static function unitFor(?string $unit): string
    {
        return Product::FISCAL_UNITS[$unit] ?? 'UN';
    }
}
