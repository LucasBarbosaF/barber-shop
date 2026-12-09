<?php

namespace App\Application\Agenda\Actions;

use App\Application\Shared\Actions\Action;
use App\Domain\Agenda\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Barber;
use App\Models\BlockedPeriod;
use App\Models\Customer;
use App\Models\Service;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cria ou reagenda um agendamento pelo painel.
 *
 * A agenda interna não usa a mesma validação do agendamento público: o
 * operador pode encaixar clientes fora da grade de horários (encaixe, retorno,
 * remarcação feita pelo balcão). O que permanece obrigatório é não sobrepor
 * outro atendimento ativo nem uma indisponibilidade do barbeiro.
 */
final class SaveAppointment extends Action
{
    /**
     * @param  array{
     *     appointment?: Appointment,
     *     barber_id: int,
     *     service_id: int,
     *     customer_name: string,
     *     customer_phone: string,
     *     date: string,
     *     time: string,
     * }  $input
     * @return array{appointment: Appointment}
     */
    protected function handle(array $input): array
    {
        return DB::transaction(function () use ($input): array {
            $barber = Barber::query()
                ->whereKey($input['barber_id'])
                ->where('is_active', true)
                ->lockForUpdate()
                ->firstOrFail();
            $service = Service::query()
                ->whereKey($input['service_id'])
                ->where('is_active', true)
                ->firstOrFail();

            $startsAt = Carbon::createFromFormat(
                '!Y-m-d H:i',
                $input['date'].' '.$input['time'],
                config('app.timezone'),
            );

            if (! $startsAt) {
                throw ValidationException::withMessages(['time' => 'Selecione um horário válido.']);
            }

            $endsAt = $startsAt->copy()->addMinutes($service->duration_minutes);
            $appointment = $input['appointment'] ?? new Appointment;
            $isUpdate = $appointment->exists;

            if ($isUpdate && $appointment->attendance()->exists()) {
                throw ValidationException::withMessages([
                    'time' => 'Este agendamento já possui atendimento e não pode ser remarcado.',
                ]);
            }

            $phone = preg_replace('/\D+/', '', $input['customer_phone']);

            if ($phone === null || ! in_array(strlen($phone), [10, 11], true)) {
                throw ValidationException::withMessages([
                    'customer_phone' => 'Informe um telefone com DDD válido.',
                ]);
            }

            $this->ensureNoConflicts($barber, $startsAt, $endsAt, $appointment);

            $customer = Customer::query()->firstOrCreate(
                ['phone' => $phone],
                ['name' => trim($input['customer_name'])],
            );

            $attributes = [
                'customer_id' => $customer->getKey(),
                'barber_id' => $barber->getKey(),
                'service_id' => $service->getKey(),
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
            ];

            if ($isUpdate) {
                $appointment->update($attributes);
            } else {
                $appointment = Appointment::query()->create([
                    ...$attributes,
                    'status' => AppointmentStatus::Confirmed,
                ]);
            }

            return ['appointment' => $appointment->refresh()->load(['barber', 'service', 'customer'])];
        });
    }

    private function ensureNoConflicts(
        Barber $barber,
        Carbon $startsAt,
        Carbon $endsAt,
        Appointment $appointment,
    ): void {
        $conflict = Appointment::query()
            ->where('barber_id', $barber->getKey())
            ->whereIn('status', AppointmentStatus::blockingValues())
            ->when(
                $appointment->exists,
                fn ($query) => $query->whereKeyNot($appointment->getKey()),
            )
            ->where('starts_at', '<', $endsAt)
            ->where('ends_at', '>', $startsAt)
            ->exists();

        if ($conflict) {
            throw ValidationException::withMessages([
                'time' => 'Já existe um agendamento nesse horário para este barbeiro.',
            ]);
        }

        $blocked = BlockedPeriod::query()
            ->where('barber_id', $barber->getKey())
            ->where('starts_at', '<', $endsAt)
            ->where('ends_at', '>', $startsAt)
            ->exists();

        if ($blocked) {
            throw ValidationException::withMessages([
                'time' => 'O barbeiro está com uma indisponibilidade nesse horário.',
            ]);
        }
    }
}
