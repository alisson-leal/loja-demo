<?php

namespace App\Support\Fiscal;

/**
 * Tabelas e formatos usados na NFC-e (modelo 65): regime tributário, origem
 * da mercadoria, CSOSN/CST do ICMS, CST de PIS/COFINS, NCM, CEST, CFOP e UF.
 */
final class FiscalCodes
{
    /** Código de Regime Tributário (CRT). */
    public const REGIMES = [
        1 => 'Simples Nacional',
        4 => 'Simples Nacional - MEI',
        2 => 'Simples Nacional - excesso de sublimite',
        3 => 'Regime normal (Lucro Presumido ou Real)',
    ];

    /** Origem da mercadoria (tabela A do ICMS). */
    public const ORIGINS = [
        0 => '0 - Nacional',
        1 => '1 - Estrangeira, importação direta',
        2 => '2 - Estrangeira, adquirida no mercado interno',
        3 => '3 - Nacional, importação entre 40% e 70%',
        4 => '4 - Nacional, processo produtivo básico',
        5 => '5 - Nacional, importação até 40%',
        6 => '6 - Estrangeira direta, sem similar nacional',
        7 => '7 - Estrangeira no mercado interno, sem similar nacional',
        8 => '8 - Nacional, importação acima de 70%',
    ];

    /** CSOSN aceitos na NFC-e (Simples Nacional e MEI). */
    public const CSOSN = [
        '101' => '101 - Tributada com permissão de crédito',
        '102' => '102 - Tributada sem permissão de crédito',
        '103' => '103 - Isenção para faixa de receita bruta',
        '300' => '300 - Imune',
        '400' => '400 - Não tributada',
        '500' => '500 - ICMS cobrado antes por substituição tributária',
        '900' => '900 - Outros',
    ];

    /** CST do ICMS aceitos na NFC-e (regime normal e excesso de sublimite). */
    public const ICMS_CST = [
        '00' => '00 - Tributada integralmente',
        '20' => '20 - Com redução de base de cálculo',
        '40' => '40 - Isenta',
        '41' => '41 - Não tributada',
        '60' => '60 - ICMS cobrado antes por substituição tributária',
        '90' => '90 - Outras',
    ];

    /** CST de PIS e COFINS mais usados no varejo. */
    public const PIS_COFINS_CST = [
        '01' => '01 - Tributável (alíquota básica)',
        '04' => '04 - Monofásica (revenda a alíquota zero)',
        '06' => '06 - Alíquota zero',
        '07' => '07 - Isenta',
        '08' => '08 - Sem incidência',
        '09' => '09 - Com suspensão',
        '49' => '49 - Outras operações de saída',
        '99' => '99 - Outras operações',
    ];

    /** CFOP sugeridos para venda ao consumidor dentro do estado. */
    public const CFOP_SUGGESTIONS = [
        '5102' => 'Venda de mercadoria adquirida de terceiros',
        '5101' => 'Venda de produção do estabelecimento',
        '5405' => 'Venda de mercadoria com substituição tributária (substituído)',
        '5656' => 'Venda de combustível ou lubrificante ao consumidor',
    ];

    /** Códigos que indicam substituição tributária: o produto costuma precisar de CEST. */
    public const SUBSTITUTION = ['500', '60'];

    /** Código IBGE de cada UF (os dois primeiros dígitos do código do município). */
    public const STATES = [
        'AC' => '12', 'AL' => '27', 'AM' => '13', 'AP' => '16', 'BA' => '29', 'CE' => '23', 'DF' => '53',
        'ES' => '32', 'GO' => '52', 'MA' => '21', 'MG' => '31', 'MS' => '50', 'MT' => '51', 'PA' => '15',
        'PB' => '25', 'PE' => '26', 'PI' => '22', 'PR' => '41', 'RJ' => '33', 'RN' => '24', 'RO' => '11',
        'RR' => '14', 'RS' => '43', 'SC' => '42', 'SE' => '28', 'SP' => '35', 'TO' => '17',
    ];

    /** Regimes que informam o ICMS por CSOSN; os demais usam CST. */
    public static function usesCsosn(?int $regime): bool
    {
        return in_array($regime, [1, 4], true);
    }

    /** Só dígitos; vazio vira null. */
    public static function digits(?string $value): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $value);

        return $digits === '' ? null : $digits;
    }

    /** NCM: 8 dígitos (aceita 6109.10.00). */
    public static function isNcm(?string $value): bool
    {
        $ncm = self::digits($value);

        return $ncm !== null && preg_match('/^\d{8}$/', $ncm) && $ncm !== '00000000';
    }

    /** CEST: 7 dígitos (aceita 28.038.00). */
    public static function isCest(?string $value): bool
    {
        return (bool) preg_match('/^\d{7}$/', (string) self::digits($value));
    }

    /** CFOP de saída dentro do estado, o único aceito na NFC-e. */
    public static function isCfop(?string $value): bool
    {
        return (bool) preg_match('/^5\d{3}$/', (string) $value);
    }

    /** 61091000 → 6109.10.00 */
    public static function formatNcm(?string $ncm): string
    {
        return $ncm && strlen($ncm) === 8 ? substr($ncm, 0, 4).'.'.substr($ncm, 4, 2).'.'.substr($ncm, 6) : (string) $ncm;
    }

    /** 2803800 → 28.038.00 */
    public static function formatCest(?string $cest): string
    {
        return $cest && strlen($cest) === 7 ? substr($cest, 0, 2).'.'.substr($cest, 2, 3).'.'.substr($cest, 5) : (string) $cest;
    }
}
