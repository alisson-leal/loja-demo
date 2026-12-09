<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Store;
use App\Models\StoreFiscalSetting;
use App\Models\User;
use App\Support\Fiscal\Cnpj;
use App\Support\Fiscal\FiscalCodes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Dados fiscais de cada loja: empresa, endereço, numeração da NFC-e, CSC e
 * certificado digital A1. Segredos são gravados criptografados e nunca vão
 * para a auditoria.
 */
class FiscalSettingsService
{
    /** Tamanho máximo do arquivo do certificado (um A1 tem poucos KB). */
    public const MAX_CERTIFICATE_BYTES = 102400;

    public function __construct(private readonly AuditLogger $audit) {}

    public function for(Store $store): StoreFiscalSetting
    {
        return $store->fiscalSettings()->firstOrNew([]);
    }

    /**
     * @param  array{legal_name: string, cnpj: string, state_registration: string, municipal_registration: ?string,
     *     tax_regime: int, zip: string, street: string, number: string, complement: ?string, district: string,
     *     city_code: string, city_name: string, state: string, nfce_series: int, nfce_next_number: int}  $data
     */
    public function saveCompany(Store $store, array $data, User $actor): StoreFiscalSetting
    {
        $data['cnpj'] = Cnpj::normalize($data['cnpj']);
        $data['zip'] = FiscalCodes::digits($data['zip']);
        $data['city_code'] = FiscalCodes::digits($data['city_code']);
        $data['state'] = strtoupper($data['state']);
        $data['state_registration'] = strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', $data['state_registration']));

        if (! Cnpj::isValid($data['cnpj'])) {
            throw new BusinessRuleException('CNPJ inválido. Confira os números (e as letras, se for o CNPJ alfanumérico).');
        }

        if (! isset(FiscalCodes::STATES[$data['state']])) {
            throw new BusinessRuleException('UF inválida.');
        }

        if (! preg_match('/^\d{7}$/', (string) $data['city_code']) || ! str_starts_with($data['city_code'], FiscalCodes::STATES[$data['state']])) {
            throw new BusinessRuleException("O código do município deve ter 7 dígitos e começar com {$this->stateCode($data['state'])}, o código de {$data['state']} no IBGE.");
        }

        if (! array_key_exists($data['tax_regime'], FiscalCodes::REGIMES)) {
            throw new BusinessRuleException('Regime tributário inválido.');
        }

        return DB::transaction(function () use ($store, $data) {
            $settings = $this->for($store);

            if (StoreFiscalSetting::where('cnpj', $data['cnpj'])->where('store_id', '!=', $store->id)->exists()) {
                throw new BusinessRuleException('Outra loja já usa este CNPJ. Cada filial tem o seu CNPJ.');
            }

            if ($settings->hasCertificate() && Cnpj::root($settings->certificate_cnpj) !== Cnpj::root($data['cnpj'])) {
                throw new BusinessRuleException('O certificado digital enviado é de outra empresa. Remova o certificado antes de trocar o CNPJ.');
            }

            $settings->fill($data)->save();

            $this->audit->record('fiscal.company_saved', "Dados fiscais da loja {$store->name} salvos.", $store, [
                'cnpj' => Cnpj::format($settings->cnpj),
                'regime' => $settings->regimeLabel(),
            ]);

            return $settings;
        });
    }

    /** O CSC (código de segurança do contribuinte) é gerado no site da Secretaria da Fazenda. */
    public function saveCsc(Store $store, string $id, string $token, User $actor): void
    {
        $this->assertNotDemo('o CSC');
        $id = trim($id);
        $token = trim($token);

        if (! preg_match('/^\d{1,6}$/', $id)) {
            throw new BusinessRuleException('O identificador do CSC tem até 6 números.');
        }

        if (! preg_match('/^[0-9A-Za-z]{16,36}$/', $token)) {
            throw new BusinessRuleException('O CSC tem de 16 a 36 letras e números, sem espaços.');
        }

        $settings = $this->for($store);
        $settings->csc_id = ltrim($id, '0') ?: '0';
        $settings->csc_token = $token;
        $settings->save();

        $this->audit->record('fiscal.csc_saved', "CSC da NFC-e da loja {$store->name} alterado.", $store, ['id_csc' => $settings->csc_id]);
    }

    /**
     * Confere o certificado A1 (.pfx/.p12) e grava o arquivo e a senha criptografados.
     * Só aceita e-CNPJ da mesma empresa (raiz do CNPJ igual) e dentro da validade.
     */
    public function uploadCertificate(Store $store, string $contents, string $password, User $actor): StoreFiscalSetting
    {
        $this->assertNotDemo('certificado digital');
        $settings = $this->for($store);

        if (! Cnpj::isValid($settings->cnpj)) {
            throw new BusinessRuleException('Salve primeiro os dados da empresa, com o CNPJ, e depois envie o certificado.');
        }

        $info = self::readCertificate($contents, $password);

        if ($info['valid_until']->isPast()) {
            throw new BusinessRuleException('Este certificado venceu em '.$info['valid_until']->format('d/m/Y').'. Renove-o com a certificadora.');
        }

        if ($info['valid_from']->isFuture()) {
            throw new BusinessRuleException('Este certificado só passa a valer em '.$info['valid_from']->format('d/m/Y').'.');
        }

        if (Cnpj::root($info['cnpj']) !== Cnpj::root($settings->cnpj)) {
            throw new BusinessRuleException('O certificado é do CNPJ '.Cnpj::format($info['cnpj']).', de outra empresa. Envie o certificado do CNPJ '.$settings->formattedCnpj().'.');
        }

        $settings->forceFill([
            'certificate' => base64_encode($contents),
            'certificate_password' => $password,
            'certificate_name' => mb_substr($info['name'], 0, 190),
            'certificate_cnpj' => $info['cnpj'],
            'certificate_valid_until' => $info['valid_until'],
            'certificate_uploaded_at' => now(),
        ])->save();

        $this->audit->record('fiscal.certificate_uploaded', "Certificado digital da loja {$store->name} enviado.", $store, [
            'titular' => $settings->certificate_name,
            'valido_ate' => $info['valid_until']->format('d/m/Y'),
        ]);

        return $settings;
    }

    public function removeCertificate(Store $store, User $actor): void
    {
        $settings = $this->for($store);

        if (! $settings->hasCertificate()) {
            return;
        }

        $settings->forceFill([
            'certificate' => null, 'certificate_password' => null, 'certificate_name' => null,
            'certificate_cnpj' => null, 'certificate_valid_until' => null, 'certificate_uploaded_at' => null,
        ])->save();

        $this->audit->record('fiscal.certificate_removed', "Certificado digital da loja {$store->name} removido.", $store);
    }

    /**
     * Lê o arquivo .pfx com a senha.
     *
     * @return array{name: string, cnpj: string, valid_from: Carbon, valid_until: Carbon}
     */
    public static function readCertificate(string $contents, string $password): array
    {
        if ($contents === '' || strlen($contents) > self::MAX_CERTIFICATE_BYTES) {
            throw new BusinessRuleException('Arquivo de certificado inválido. Envie o arquivo .pfx ou .p12 do certificado A1.');
        }

        while (openssl_error_string() !== false) {
            // Limpa erros antigos para a mensagem abaixo ser deste arquivo.
        }

        if (! openssl_pkcs12_read($contents, $parts, $password)) {
            $error = (string) openssl_error_string();

            throw new BusinessRuleException(str_contains(strtolower($error), 'unsupported')
                ? 'Este certificado usa uma criptografia antiga que o servidor não lê. Peça à certificadora o arquivo no formato atual (AES) ou fale com a DevZero1.'
                : 'Não foi possível abrir o certificado. Confira a senha e se o arquivo é o .pfx/.p12 do certificado A1.');
        }

        $x509 = openssl_x509_parse($parts['cert'] ?? '');

        if (! is_array($x509) || empty($x509['validTo_time_t'])) {
            throw new BusinessRuleException('Não foi possível ler os dados do certificado.');
        }

        $subject = $x509['subject'] ?? [];
        $name = (string) (is_array($subject['CN'] ?? null) ? end($subject['CN']) : ($subject['CN'] ?? ''));
        $cnpj = self::cnpjFrom($name, $subject);

        if ($cnpj === null) {
            throw new BusinessRuleException('Este certificado não é de pessoa jurídica (e-CNPJ). A NFC-e exige o certificado A1 da empresa.');
        }

        return [
            'name' => $name !== '' ? $name : Cnpj::format($cnpj),
            'cnpj' => $cnpj,
            'valid_from' => Carbon::createFromTimestamp($x509['validFrom_time_t'] ?? 0),
            'valid_until' => Carbon::createFromTimestamp($x509['validTo_time_t']),
        ];
    }

    /** No e-CNPJ, o nome comum termina com ":CNPJ" (ex.: "EMPRESA LTDA:11222333000181"). */
    private static function cnpjFrom(string $name, array $subject): ?string
    {
        if (preg_match('/:([0-9A-Z]{14})\s*$/', strtoupper($name), $match) && Cnpj::isValid($match[1])) {
            return $match[1];
        }

        foreach (array_merge(...array_map(fn ($value) => (array) $value, array_values($subject))) as $value) {
            if (preg_match('/\b([0-9A-Z]{14})\b/', strtoupper((string) $value), $match) && Cnpj::isValid($match[1])) {
                return $match[1];
            }
        }

        return null;
    }

    /** A demonstração é pública: ninguém deve deixar segredos verdadeiros nela. */
    private function assertNotDemo(string $what): void
    {
        if (config('loja.demo.enabled')) {
            throw new BusinessRuleException("Na demonstração não é possível enviar {$what}: os acessos são compartilhados. Na versão contratada, ele fica guardado criptografado.");
        }
    }

    private function stateCode(string $state): string
    {
        return FiscalCodes::STATES[$state] ?? '';
    }
}
