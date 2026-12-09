@php
    use App\Services\Fiscal\NfceBuilder;
    use App\Support\Fiscal\Masks;
    $money = fn (int $cents) => number_format($cents / 100, 2, ',', '.');
    $issuer = $payload['emitente'];
    $address = $issuer['endereco'];
    $recipient = $payload['destinatario'];
    $recipientDoc = $recipient['CPF'] ?? $recipient['CNPJ'] ?? null;
    $simulated = $document->driver === \App\Services\Fiscal\SimulatedGateway::NAME;
@endphp
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>NFC-e {{ $document->formattedNumber() }}</title>
    <style>
        @page { size: 80mm auto; margin: 3mm; }
        * { box-sizing: border-box; }
        body { margin: 0; padding: 12px; background: #fff; color: #000; font: 12px/1.35 "Courier New", monospace; }
        .danfe { width: 100%; max-width: 76mm; margin: 0 auto; }
        .center { text-align: center; }
        .bold { font-weight: 700; }
        .small { font-size: 10.5px; }
        hr { border: 0; border-top: 1px dashed #000; margin: 6px 0; }
        table { width: 100%; border-collapse: collapse; }
        td, th { padding: 1px 0; vertical-align: top; text-align: left; font-weight: 400; }
        .num { text-align: right; white-space: nowrap; }
        .row { display: flex; justify-content: space-between; gap: 8px; }
        .item { padding: 2px 0; overflow-wrap: anywhere; }
        .key { word-spacing: 2px; overflow-wrap: anywhere; }
        .stamp { border: 2px solid #000; padding: 4px; margin: 6px 0; text-align: center; font-weight: 700; }
        .qr { display: flex; justify-content: center; margin: 6px 0; }
        .qr svg { width: 40mm; height: 40mm; }
        .actions { text-align: center; margin: 0 0 12px; font-family: system-ui, sans-serif; }
        .actions button { padding: 10px 20px; font-size: 15px; cursor: pointer; }
        @media print { .actions { display: none; } body { padding: 0; } }
    </style>
</head>
<body>
    <div class="actions"><button type="button" onclick="window.print()">Imprimir</button></div>

    <div class="danfe">
        <div class="center">
            <div class="bold">{{ $issuer['xNome'] }}</div>
            <div class="small">CNPJ {{ Masks::document($issuer['CNPJ']) }} · IE {{ $issuer['IE'] }}</div>
            <div class="small">{{ $address['xLgr'] }}, {{ $address['nro'] }}@if ($address['xCpl']) - {{ $address['xCpl'] }}@endif - {{ $address['xBairro'] }} - {{ $address['xMun'] }}/{{ $address['UF'] }}</div>
        </div>
        <hr>
        <div class="center small bold">Documento Auxiliar da Nota Fiscal de Consumidor Eletrônica</div>

        @if ($document->isHomologation())
            <div class="stamp">EMITIDA EM AMBIENTE DE HOMOLOGAÇÃO - SEM VALOR FISCAL{{ $simulated ? ' (SIMULAÇÃO)' : '' }}</div>
        @endif
        @if ($document->status === \App\Models\FiscalDocument::CANCELLED)
            <div class="stamp">NFC-e CANCELADA</div>
        @endif
        <hr>

        <div class="row small bold"><span>Item · Código · Descrição</span></div>
        <div class="row small bold"><span>Qtde · Un · Vl unit.</span><span>Vl total</span></div>
        @foreach ($payload['itens'] as $item)
            <div class="item small">
                <div>{{ str_pad((string) $item['nItem'], 3, '0', STR_PAD_LEFT) }} {{ $item['cProd'] }} {{ $item['xProd'] }}</div>
                <div class="row">
                    <span>{{ str_replace('.', ',', $item['qCom']) }} {{ $item['uCom'] }} x {{ number_format((float) $item['vUnCom'], 2, ',', '.') }}</span>
                    <span>{{ $money($item['vProd_cents']) }}</span>
                </div>
            </div>
        @endforeach
        <hr>

        <div class="row"><span>Qtde. total de itens</span><span>{{ count($payload['itens']) }}</span></div>
        <div class="row"><span>Valor total R$</span><span>{{ $money($payload['totais']['vProd_cents']) }}</span></div>
        @if ($payload['totais']['vDesc_cents'] > 0)
            <div class="row"><span>Descontos R$</span><span>{{ $money($payload['totais']['vDesc_cents']) }}</span></div>
        @endif
        <div class="row bold"><span>Valor a pagar R$</span><span>{{ $money($payload['totais']['vNF_cents']) }}</span></div>
        <div class="row small"><span>Forma de pagamento</span><span>Valor pago R$</span></div>
        @foreach ($payload['pagamentos'] as $payment)
            <div class="row"><span>{{ $payment['xPag'] ?: (NfceBuilder::PAYMENT_LABELS[$payment['tPag']] ?? $payment['tPag']) }}</span><span>{{ $money($payment['vPag_cents']) }}</span></div>
        @endforeach
        @if ($payload['vTroco_cents'] > 0)
            <div class="row"><span>Troco R$</span><span>{{ $money($payload['vTroco_cents']) }}</span></div>
        @endif
        <hr>

        <div class="center small">
            Consulte pela chave de acesso em<br>{{ $document->consult_url }}
            <div class="key bold">{{ $document->formattedKey() }}</div>
        </div>
        <hr>
        <div class="center small">
            @if ($recipientDoc)
                CONSUMIDOR {{ isset($recipient['CPF']) ? 'CPF' : 'CNPJ' }} {{ Masks::document($recipientDoc, false) }}
            @else
                CONSUMIDOR NÃO IDENTIFICADO
            @endif
        </div>
        <hr>
        <div class="center small">
            <div class="bold">NFC-e nº {{ str_pad((string) $document->number, 9, '0', STR_PAD_LEFT) }} Série {{ str_pad((string) $document->series, 3, '0', STR_PAD_LEFT) }} {{ $document->issued_at?->format('d/m/Y H:i:s') }}</div>
            Protocolo de autorização: {{ $document->protocol }}<br>
            Data de autorização: {{ $document->authorized_at?->format('d/m/Y H:i:s') }}
        </div>

        @if ($qrCode)
            <div class="qr">{!! $qrCode !!}</div>
        @endif

        @if ($payload['infCpl'] ?? null)
            <div class="center small">{{ $payload['infCpl'] }}</div>
        @endif
    </div>
</body>
</html>
