<?php

namespace App\Application\Portal\Services;

use App\Domain\Agenda\Enums\AppointmentStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\Customer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cancelamento de agendamento pelo cliente.
 *
 * O horário é liberado automaticamente porque `canceled` não entra em
 * `AppointmentStatus::blockingValues()`. A transação com `lockForUpdate` evita
 * que o mesmo agendamento seja cancelado duas vezes em requisições simultâneas
 * e que o status mude embaixo de uma remarcação em andamento.
 */
final class AppointmentCancellationService
{
    public function __construct(private readonly CustomerNotificationService $notifications) {}

    /**
     * @param  array{tenant: Tenant, customer: Customer, appointment_id: int, reason?: string|null, origin?: string}  $input
     * @return array{appointment: Appointment}
     */
    public function cancel(array $input): array
    {
        return DB::transaction(function () use ($input): array {
            $tenant = $input['tenant'];
            $customer = $input['customer'];

            $appointment = Appointment::query()
                ->whereKey($input['appointment_id'])
                ->where('customer_id', $customer->getKey())
                ->lockForUpdate()
                ->first();

            if ($appointment === null) {
                throw ValidationException::withMessages([
                    'appointment' => 'Agendamento não encontrado.',
                ]);
            }

            if (! in_array($appointment->status->value, [
                AppointmentStatus::Pending->value,
                AppointmentStatus::Confirmed->value,
            ], true)) {
                throw ValidationException::withMessages([
                    'appointment' => 'Este agendamento não pode ser cancelado.',
                ]);
            }

            $startsAt = $appointment->starts_at->setTimezone(config('app.timezone'));
            $now = CarbonImmutable::now(config('app.timezone'));

            if ($startsAt->lessThanOrEqualTo($now)) {
                throw ValidationException::withMessages([
                    'appointment' => 'Este agendamento já aconteceu e não pode ser cancelado.',
                ]);
            }

            $deadline = $now->addHours($tenant->portalMinCancelHours());

            if ($startsAt->lessThan($deadline)) {
                throw ValidationException::withMessages([
                    'appointment' => sprintf(
                        'Cancelamentos precisam ser feitos com pelo menos %d hora(s) de antecedência.',
                        $tenant->portalMinCancelHours(),
                    ),
                ]);
            }

            $fromStatus = $appointment->status->value;
            $reason = isset($input['reason']) && is_string($input['reason'])
                ? trim($input['reason'])
                : null;

            $appointment->update(['status' => AppointmentStatus::Canceled]);

            AppointmentEvent::query()->create([
                'appointment_id' => $appointment->getKey(),
                'type' => AppointmentEvent::TYPE_CANCELED,
                'origin' => $input['origin'] ?? AppointmentEvent::ORIGIN_PORTAL,
                'from_status' => $fromStatus,
                'to_status' => AppointmentStatus::Canceled->value,
                'reason' => $reason !== '' ? $reason : null,
                'metadata' => [
                    'starts_at' => $startsAt->toIso8601String(),
                    'barber_id' => (int) $appointment->barber_id,
                    'service_id' => (int) $appointment->service_id,
                    'canceled_at' => $now->toIso8601String(),
                ],
            ]);

            $appointment = $appointment->refresh()->load(['barber', 'service']);
            $this->notifications->sendBookingCanceled($tenant, $customer, $appointment);

            return ['appointment' => $appointment];
        });
    }
}
