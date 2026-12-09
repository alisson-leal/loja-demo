<div>
    <x-flash />

    <p><a href="{{ route('fiscal.index') }}"><i class="bi bi-arrow-left" aria-hidden="true"></i> Voltar à situação fiscal</a></p>

    @if (config('loja.demo.enabled'))
        <div class="alert alert-info small">Demonstração: os acessos são compartilhados, por isso o envio de certificado digital e de CSC está bloqueado. Não informe dados reais da sua empresa aqui.</div>
    @endif

    <div class="card mb-3" id="nfce-switch">
        <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div style="min-width: 0">
                <h2 class="h6 mb-1">Emissão de NFC-e nas vendas
                    @if ($settings->nfce_enabled) <span class="badge text-bg-success">Ligada</span> @else <span class="badge text-bg-secondary">Desligada</span> @endif
                </h2>
                <p class="small text-body-secondary mb-0">Emissor: {{ $driverLabel }} · {{ $settings->environmentLabel() }}. Ligada, cada venda finalizada no caixa desta loja sai com NFC-e; se a nota não for autorizada, a venda continua valendo e a nota pode ser emitida de novo.</p>
            </div>
            <button type="button" @class(['btn', 'btn-outline-danger' => $settings->nfce_enabled, 'btn-primary' => ! $settings->nfce_enabled]) wire:click="toggleNfce" wire:loading.attr="disabled"
                @if ($settings->nfce_enabled) wire:confirm="Desligar a NFC-e nas vendas desta loja?" @endif>
                {{ $settings->nfce_enabled ? 'Desligar' : 'Ligar NFC-e' }}
            </button>
        </div>
    </div>

    <form wire:submit="saveCompany" class="card mb-3" novalidate>
        <div class="card-body">
            <h2 class="h6 mb-3">Empresa</h2>
            <div class="row g-3">
                <div class="col-12 col-lg-6"><x-text-field name="legalName" label="Razão social" required maxlength="150" /></div>
                <div class="col-12 col-sm-6 col-lg-3"><x-text-field name="cnpj" label="CNPJ" required maxlength="18" inputmode="text" autocomplete="off" hint="Numérico ou alfanumérico." /></div>
                <div class="col-6 col-lg-3"><x-text-field name="stateRegistration" label="Inscrição estadual" required maxlength="20" /></div>
                <div class="col-6 col-lg-3"><x-text-field name="municipalRegistration" label="Inscrição municipal" maxlength="20" hint="Opcional." /></div>
                <div class="col-12 col-lg-5">
                    <label for="taxRegime" class="form-label">Regime tributário</label>
                    <select id="taxRegime" wire:model="taxRegime" class="form-select @error('taxRegime') is-invalid @enderror" aria-describedby="taxRegimeHelp">
                        <option value="">Selecione</option>
                        @foreach ($regimes as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('taxRegime') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    <div id="taxRegimeHelp" class="form-text">No Simples Nacional o ICMS vai por CSOSN; no regime normal, por CST.</div>
                </div>
            </div>

            <h2 class="h6 mt-4 mb-3">Endereço fiscal</h2>
            <div class="row g-3">
                <div class="col-6 col-md-3"><x-text-field name="zip" label="CEP" required maxlength="9" inputmode="numeric" /></div>
                <div class="col-12 col-md-6"><x-text-field name="street" label="Logradouro" required maxlength="100" /></div>
                <div class="col-6 col-md-3"><x-text-field name="number" label="Número" required maxlength="20" hint="Sem número: S/N." /></div>
                <div class="col-12 col-md-4"><x-text-field name="complement" label="Complemento" maxlength="60" /></div>
                <div class="col-12 col-md-4"><x-text-field name="district" label="Bairro" required maxlength="60" /></div>
                <div class="col-4 col-md-2">
                    <label for="state" class="form-label">UF</label>
                    <select id="state" wire:model="state" class="form-select @error('state') is-invalid @enderror">
                        <option value="">-</option>
                        @foreach ($states as $uf)
                            <option value="{{ $uf }}">{{ $uf }}</option>
                        @endforeach
                    </select>
                    @error('state') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-8 col-md-2"><x-text-field name="cityCode" label="Código IBGE" required maxlength="7" inputmode="numeric" /></div>
                <div class="col-12 col-md-6"><x-text-field name="cityName" label="Município" required maxlength="60" /></div>
                <div class="col-12 col-md-6 d-flex align-items-end">
                    <p class="small text-body-secondary mb-0">O código do município (7 números) está no site do IBGE, em cidades.ibge.gov.br. Teresina, por exemplo, é 2211001.</p>
                </div>
            </div>

            <h2 class="h6 mt-4 mb-3">Numeração da NFC-e</h2>
            <div class="row g-3">
                <div class="col-6 col-md-2"><x-text-field name="nfceSeries" label="Série" type="number" required min="1" max="999" /></div>
                <div class="col-6 col-md-3"><x-text-field name="nfceNextNumber" label="Próximo número" type="number" required min="1" max="999999999" /></div>
                <div class="col-12 col-md-7 d-flex align-items-end">
                    <p class="small text-body-secondary mb-0">Ambiente: <strong id="fiscal-environment">{{ $settings->environmentLabel() }}</strong>. Se a loja já emitia NFC-e em outro sistema, use a série e o número seguinte ao da última nota.</p>
                </div>
            </div>

            <div class="d-flex gap-2 mt-3">
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">Salvar dados fiscais</button>
            </div>
        </div>
    </form>

    <div class="row g-3">
        <div class="col-12 col-lg-6">
            <form wire:submit="saveCsc" class="card h-100" novalidate>
                <div class="card-body">
                    <h2 class="h6">CSC (código de segurança do contribuinte)</h2>
                    <p class="small text-body-secondary">Gerado no site da Secretaria da Fazenda do estado. Ele entra no QR Code da nota.</p>
                    <p class="small mb-3" id="csc-status">
                        @if ($settings->hasCsc())
                            <i class="bi bi-check-circle text-success" aria-hidden="true"></i> CSC cadastrado (identificador {{ $settings->csc_id }}). Para trocar, informe o novo.
                        @else
                            <i class="bi bi-x-circle text-danger" aria-hidden="true"></i> CSC ainda não informado.
                        @endif
                    </p>
                    <div class="row g-3">
                        <div class="col-5"><x-text-field name="cscId" label="Identificador" required maxlength="6" inputmode="numeric" autocomplete="off" /></div>
                        <div class="col-7"><x-text-field name="cscToken" label="CSC" type="password" required maxlength="36" autocomplete="off" /></div>
                    </div>
                    <button type="submit" class="btn btn-primary mt-3" wire:loading.attr="disabled">Salvar CSC</button>
                </div>
            </form>
        </div>

        <div class="col-12 col-lg-6">
            <form wire:submit="uploadCertificate" class="card h-100" novalidate>
                <div class="card-body">
                    <h2 class="h6">Certificado digital A1</h2>
                    <p class="small text-body-secondary">O arquivo .pfx (ou .p12) da empresa. Ele e a senha ficam guardados criptografados.</p>
                    <div class="mb-3" id="certificate-status">
                        @if ($settings->hasCertificate())
                            <div class="small text-break">
                                <i @class(['bi', 'bi-check-circle text-success' => ! $settings->certificateExpired(), 'bi-x-circle text-danger' => $settings->certificateExpired()]) aria-hidden="true"></i>
                                <strong>{{ $settings->certificate_name }}</strong><br>
                                CNPJ {{ \App\Support\Fiscal\Cnpj::format($settings->certificate_cnpj) }} ·
                                {{ $settings->certificateExpired() ? 'venceu em' : 'válido até' }} {{ $settings->certificate_valid_until->format('d/m/Y') }}
                                @if (! $settings->certificateExpired() && $settings->certificateDaysLeft() <= \App\Models\StoreFiscalSetting::CERTIFICATE_WARNING_DAYS)
                                    <span class="badge text-bg-warning">vence em {{ $settings->certificateDaysLeft() }} dia(s)</span>
                                @endif
                                <br><span class="text-body-secondary">Enviado em {{ $settings->certificate_uploaded_at?->format('d/m/Y H:i') }}.</span>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-danger mt-2" wire:click="removeCertificate" wire:confirm="Remover o certificado digital desta loja?">Remover certificado</button>
                        @else
                            <p class="small mb-0"><i class="bi bi-x-circle text-danger" aria-hidden="true"></i> Nenhum certificado enviado.</p>
                        @endif
                    </div>
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="certificateFile" class="form-label">{{ $settings->hasCertificate() ? 'Enviar certificado renovado' : 'Arquivo do certificado' }}</label>
                            <input id="certificateFile" type="file" accept=".pfx,.p12" wire:model="certificateFile" class="form-control @error('certificateFile') is-invalid @enderror">
                            @error('certificateFile') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-12"><x-text-field name="certificatePassword" label="Senha do certificado" type="password" required maxlength="100" autocomplete="new-password" /></div>
                    </div>
                    <button type="submit" class="btn btn-primary mt-3" wire:loading.attr="disabled" wire:target="certificateFile,uploadCertificate">Enviar certificado</button>
                </div>
            </form>
        </div>
    </div>
</div>
