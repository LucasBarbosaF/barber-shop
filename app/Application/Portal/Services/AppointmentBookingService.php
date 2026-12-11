<?php

namespace App\Application\Portal\Services;

use App\Application\Agenda\Actions\ListAvailableSlots;
use App\Application\Agenda\Actions\NotifyBarberOfAppointment;
use App\Domain\Agenda\Enums\AppointmentStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\Barber;
use App\Models\Customer;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Criação e reagendamento pelo Portal do Cliente.
 *
 * A regra de disponibilidade continua num lugar só (`ListAvailableSlots`); o
 * que este serviço garante é o que a agenda administrativa já fazia e que o
 * portal não pode pular:
 *
 *  - trava a linha do barbeiro (`lockForUpdate`) antes de confirmar, então duas
 *    requisições simultâneas para o mesmo horário não criam duas reservas;
 *  - valida de novo o slot dentro da transação, e não apenas no GET de
 *    disponibilidade;
 *  - grava o agendamento com o `customer_id` da sessão, nunca com um id vindo
 *    do formulário.
 */
final class AppointmentBookingService
{
    public function __construct(
        private readonly ListAvailableSlots $listAvailableSlots,
        private readonly NotifyBarberOfAppointment $notifyBarber,
        private readonly CustomerNotificationService $notifications,
    ) {}

    /**
     * @param  array{tenant: Tenant, customer: Customer, service_id: int, barber_id?: int|null, date: string, time: string}  $input
     * @return array{appointment: Appointment}
     */
    public function book(array $input): array
    {
        return DB::transaction(function () use ($input): array {
            $tenant = $input['tenant'];
            $customer = $input['customer'];

            $service = Service::query()
                ->whereKey($input['service_id'])
                ->where('is_active', true)
                ->firstOrFail();

            $barber = $this->resolveBarber(
                tenant: $tenant,
                service: $service,
                barberId: $input['barber_id'] ?? null,
                date: $input['date'],
                time: $input['time'],
            );

            $startsAt = $this->startsAt($input['date'], $input['time']);

            $appointment = Appointment::query()->create([
                'customer_id' => $customer->getKey(),
                'barber_id' => $barber->getKey(),
                'service_id' => $service->getKey(),
                'starts_at' => $startsAt,
                'ends_at' => $startsAt->addMinutes($service->duration_minutes),
                'status' => AppointmentStatus::Confirmed,
            ]);

            AppointmentEvent::query()->create([
                'appointment_id' => $appointment->getKey(),
                'type' => AppointmentEvent::TYPE_CREATED,
                'origin' => AppointmentEvent::ORIGIN_PORTAL,
                'from_status' => null,
                'to_status' => AppointmentStatus::Confirmed->value,
                'metadata' => [
                    'service_id' => (int) $service->getKey(),
                    'barber_id' => (int) $barber->getKey(),
                    'starts_at' => $startsAt->toIso8601String(),
                ],
            ]);

            $this->notifyBarber->execute([
                'appointment' => $appointment,
                'barber' => $barber,
            ]);

            $appointment = $appointment->load(['barber', 'service']);
            $this->notifications->sendBookingConfirmation($tenant, $customer, $appointment);

            return ['appointment' => $appointment];
        });
    }

    /**
     * @param  array{tenant: Tenant, customer: Customer, appointment_id: int, barber_id?: int|null, date: string, time: string}  $input
     * @return array{appointment: Appointment}
     */
    public function reschedule(array $input): array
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

            $this->ensureReschedulable($appointment);

            $service = Service::query()
                ->whereKey($appointment->service_id)
                ->where('is_active', true)
                ->firstOrFail();

            $barberId = array_key_exists('barber_id', $input)
                ? $input['barber_id']
                : (int) $appointment->barber_id;

            $barber = $this->resolveBarber(
                tenant: $tenant,
                service: $service,
                barberId: $barberId,
                date: $input['date'],
                time: $input['time'],
                excludeAppointmentId: (int) $appointment->getKey(),
            );

            $startsAt = $this->startsAt($input['date'], $input['time']);
            $previousStartsAt = $appointment->starts_at->setTimezone(config('app.timezone'));
            $previousBarberId = (int) $appointment->barber_id;

            $appointment->update([
                'barber_id' => $barber->getKey(),
                'starts_at' => $startsAt,
                'ends_at' => $startsAt->addMinutes($service->duration_minutes),
            ]);

            AppointmentEvent::query()->create([
                'appointment_id' => $appointment->getKey(),
                'type' => AppointmentEvent::TYPE_RESCHEDULED,
                'origin' => AppointmentEvent::ORIGIN_PORTAL,
                'from_status' => $appointment->status->value,
                'to_status' => $appointment->status->value,
                'metadata' => [
                    'previous_barber_id' => $previousBarberId,
                    'previous_starts_at' => $previousStartsAt->toIso8601String(),
                    'barber_id' => (int) $barber->getKey(),
                    'starts_at' => $startsAt->toIso8601String(),
                ],
            ]);

            $this->notifyBarber->execute([
                'appointment' => $appointment,
                'barber' => $barber,
            ]);

            $appointment = $appointment->refresh()->load(['barber', 'service']);
            $this->notifications->sendBookingRescheduled(
                $tenant,
                $customer,
                $appointment,
                $previousStartsAt->format('d/m/Y'),
                $previousStartsAt->format('H:i'),
            );

            return ['appointment' => $appointment];
        });
    }

    private function resolveBarber(
        Tenant $tenant,
        Service $service,
        ?int $barberId,
        string $date,
        string $time,
        ?int $excludeAppointmentId = null,
    ): Barber {
        if (! $tenant->portalAllowsBarberChoice()) {
            $barberId = null;
        }

        if ($barberId !== null) {
            $barber = Barber::query()
                ->whereKey($barberId)
                ->where('is_active', true)
                ->whereNotNull('user_id')
                ->lockForUpdate()
                ->first();

            if ($barber === null) {
                throw ValidationException::withMessages([
                    'barber_id' => 'Escolha um profissional disponível.',
                ]);
            }

            if (! $barber->services()->whereKey($service->getKey())->exists()) {
                throw ValidationException::withMessages([
                    'service_id' => 'Este profissional não realiza o serviço selecionado.',
                ]);
            }

            $this->ensureSlotAvailable($tenant, $barber, $service, $date, $time, $excludeAppointmentId);

            return $barber;
        }

        $candidates = Barber::query()
            ->where('is_active', true)
            ->whereNotNull('user_id')
            ->whereHas('services', fn ($query) => $query->whereKey($service->getKey()))
            ->orderBy('name')
            ->get(['id']);

        foreach ($candidates as $candidate) {
            try {
                $this->ensureSlotAvailable($tenant, $candidate, $service, $date, $time, $excludeAppointmentId);
            } catch (ValidationException) {
                continue;
            }

            $locked = Barber::query()
                ->whereKey($candidate->getKey())
                ->where('is_active', true)
                ->whereNotNull('user_id')
                ->lockForUpdate()
                ->first();

            if ($locked === null) {
                continue;
            }

            try {
                $this->ensureSlotAvailable($tenant, $locked, $service, $date, $time, $excludeAppointmentId);
            } catch (ValidationException) {
                continue;
            }

            return $locked;
        }

        throw ValidationException::withMessages([
            'time' => 'Este horário acabou de ficar indisponível. Escolha outro horário.',
        ]);
    }

    private function ensureSlotAvailable(
        Tenant $tenant,
        Barber $barber,
        Service $service,
        string $date,
        string $time,
        ?int $excludeAppointmentId,
    ): void {
        $slots = $this->listAvailableSlots->execute([
            'barber_id' => (int) $barber->getKey(),
            'service_id' => (int) $service->getKey(),
            'date' => $date,
            'exclude_appointment_id' => $excludeAppointmentId,
            'min_advance_minutes' => $tenant->portalMinAdvanceMinutes(),
        ])['slots'];

        if (! in_array($time, $slots, true)) {
            throw ValidationException::withMessages([
                'time' => 'Este horário acabou de ficar indisponível. Escolha outro horário.',
            ]);
        }
    }

    private function ensureReschedulable(Appointment $appointment): void
    {
        if (! in_array($appointment->status->value, [
            AppointmentStatus::Pending->value,
            AppointmentStatus::Confirmed->value,
        ], true)) {
            throw ValidationException::withMessages([
                'appointment' => 'Este agendamento não pode mais ser remarcado.',
            ]);
        }

        if ($appointment->starts_at->lessThanOrEqualTo(now(config('app.timezone')))
            || $appointment->attendance()->exists()) {
            throw ValidationException::withMessages([
                'appointment' => 'Este agendamento não pode mais ser remarcado.',
            ]);
        }
    }

    private function startsAt(string $date, string $time): CarbonImmutable
    {
        $startsAt = CarbonImmutable::createFromFormat(
            '!Y-m-d H:i',
            $date.' '.$time,
            config('app.timezone'),
        );

        if (! $startsAt) {
            throw ValidationException::withMessages([
                'time' => 'Selecione um horário válido.',
            ]);
        }

        return $startsAt;
    }
}
