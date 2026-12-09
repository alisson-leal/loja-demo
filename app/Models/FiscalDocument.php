<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use App\Support\Fiscal\AccessKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * NFC-e (modelo 65) de uma venda. A situação só muda pelo NfceService.
 *
 * - pendente: ainda não enviada (ex.: produto sem NCM); pode ser emitida de novo.
 * - processando: enviada, mas sem resposta; ao emitir de novo, o sistema consulta antes.
 * - rejeitada: a Secretaria da Fazenda recusou; o número fica reservado para a nova tentativa.
 * - autorizada / cancelada: nota válida e nota cancelada dentro do prazo.
 * - descartada: a venda foi cancelada antes da autorização. Se o número já tinha sido
 *   reservado, ele precisa ser inutilizado (fica "inutilizada" depois).
 */
class FiscalDocument extends Model
{
    use BelongsToStore;

    public const PENDING = 'pendente';

    public const PROCESSING = 'processando';

    public const REJECTED = 'rejeitada';

    public const AUTHORIZED = 'autorizada';

    public const CANCELLED = 'cancelada';

    public const DISCARDED = 'descartada';

    public const VOIDED = 'inutilizada';

    public const STATUS_LABELS = [
        self::PENDING => 'Pendente',
        self::PROCESSING => 'Em processamento',
        self::REJECTED => 'Rejeitada',
        self::AUTHORIZED => 'Autorizada',
        self::CANCELLED => 'Cancelada',
        self::DISCARDED => 'Descartada',
        self::VOIDED => 'Número inutilizado',
    ];

    /** Situações em que a venda ainda espera uma nota autorizada. */
    public const OPEN = [self::PENDING, self::PROCESSING, self::REJECTED];

    protected $fillable = [
        'store_id', 'sale_id', 'user_id', 'environment', 'driver', 'status', 'series', 'recipient_document', 'total_cents',
    ];

    protected $hidden = ['payload', 'xml'];

    protected function casts(): array
    {
        return [
            'model' => 'integer',
            'series' => 'integer',
            'number' => 'integer',
            'total_cents' => 'integer',
            'attempts' => 'integer',
            'payload' => 'array',
            'issued_at' => 'datetime',
            'authorized_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isAuthorized(): bool
    {
        return $this->status === self::AUTHORIZED;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    /** Descartada com número reservado: o número precisa ser inutilizado na Secretaria da Fazenda. */
    public function needsVoiding(): bool
    {
        return $this->status === self::DISCARDED && $this->number !== null && $this->voided_at === null;
    }

    public function isHomologation(): bool
    {
        return $this->environment !== StoreFiscalSetting::PRODUCTION;
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    /** Cor do selo da situação na interface. */
    public function statusColor(): string
    {
        return match ($this->status) {
            self::AUTHORIZED => 'success',
            self::REJECTED, self::PENDING => 'danger',
            self::PROCESSING => 'warning',
            default => 'secondary',
        };
    }

    public function formattedNumber(): string
    {
        return $this->number === null ? '-' : number_format($this->number, 0, '', '.');
    }

    public function formattedKey(): string
    {
        return AccessKey::format($this->access_key);
    }

    /** Minutos que ainda restam para cancelar a nota autorizada (0 = fora do prazo). */
    public function cancelMinutesLeft(): int
    {
        if (! $this->isAuthorized() || ! $this->authorized_at) {
            return 0;
        }

        $deadline = $this->authorized_at->copy()->addMinutes((int) config('loja.fiscal.nfce_cancel_minutes'));

        return max(0, (int) ceil(now()->diffInSeconds($deadline, false) / 60));
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN);
    }
}
