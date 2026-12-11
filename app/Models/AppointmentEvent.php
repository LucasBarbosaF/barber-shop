<?php

namespace App\Models;

use App\Infrastructure\Shared\Persistence\TenantScopedModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Registro histórico de um agendamento (criação, reagendamento, cancelamento).
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $appointment_id
 * @property string $type
 * @property string $origin
 * @property string|null $from_status
 * @property string|null $to_status
 * @property string|null $reason
 * @property array<string, mixed>|null $metadata
 */
class AppointmentEvent extends TenantScopedModel
{
    public const TYPE_CREATED = 'created';

    public const TYPE_RESCHEDULED = 'rescheduled';

    public const TYPE_CANCELED = 'canceled';

    public const ORIGIN_PORTAL = 'portal';

    public const ORIGIN_ADMIN = 'admin';

    public const ORIGIN_WHATSAPP = 'whatsapp';

    protected $table = 'appointment_events';

    protected $fillable = [
        'appointment_id',
        'type',
        'origin',
        'from_status',
        'to_status',
        'reason',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Appointment, $this>
     */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }
}
