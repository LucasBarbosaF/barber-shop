<?php

namespace App\Application\Portal\Services;

use App\Application\Agenda\Actions\ListAvailableSlots;
use App\Domain\Tenant\Models\Tenant;
use App\Models\Barber;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

/**
 * Disponibilidade vista pelo portal.
 *
 * Não recalcula horários: delega ao `ListAvailableSlots`, que já considera
 * expediente, pausas, bloqueios, agendamentos existentes e duração do serviço.
 * O que esta classe adiciona é o que é específico do portal:
 *
 *  - antecedência mínima configurada pela barbearia;
 *  - "qualquer profissional", agregando os slots de todos os barbeiros que
 *    realizam o serviço.
 *
 * `barber_id` nulo significa "qualquer profissional". Quando a barbearia
 * desliga a escolha livre, todo pedido é tratado como "qualquer".
 */
final class AppointmentAvailabilityService
{
    public function __construct(private readonly ListAvailableSlots $listAvailableSlots) {}

    /**
     * @param  array{tenant: Tenant, service_id: int, date: string, barber_id?: int|null, exclude_appointment_id?: int|null}  $input
     * @return array{slots: array<int, array{time: string, barber_ids: array<int, int>}>}
     */
    public function handle(array $input): array
    {
        $tenant = $input['tenant'];
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $input['date'], config('app.timezone'));
        $today = CarbonImmutable::now(config('app.timezone'))->startOfDay();

        if (! $date || $date->format('Y-m-d') !== $input['date'] || $date->lessThan($today)) {
            return ['slots' => []];
        }

        $service = Service::query()
            ->whereKey($input['service_id'])
            ->where('is_active', true)
            ->first();

        if ($service === null) {
            throw ValidationException::withMessages([
                'service_id' => 'Escolha um serviço ativo para continuar.',
            ]);
        }

        $barberId = $input['barber_id'] ?? null;
        $allowChoice = $tenant->portalAllowsBarberChoice();

        if ($barberId !== null && ! $allowChoice) {
            $barberId = null;
        }

        if ($barberId !== null) {
            $barbers = collect([
                Barber::query()
                    ->whereKey($barberId)
                    ->where('is_active', true)
                    ->whereNotNull('user_id')
                    ->whereHas('services', fn ($query) => $query->whereKey($service->getKey()))
                    ->firstOrFail(),
            ]);
        } else {
            $barbers = Barber::query()
                ->where('is_active', true)
                ->whereNotNull('user_id')
                ->whereHas('services', fn ($query) => $query->whereKey($service->getKey()))
                ->orderBy('name')
                ->get();
        }

        $byTime = [];

        foreach ($barbers as $barber) {
            try {
                $slots = $this->listAvailableSlots->execute([
                    'barber_id' => (int) $barber->getKey(),
                    'service_id' => (int) $service->getKey(),
                    'date' => $date->format('Y-m-d'),
                    'exclude_appointment_id' => $input['exclude_appointment_id'] ?? null,
                    'min_advance_minutes' => $tenant->portalMinAdvanceMinutes(),
                ])['slots'];
            } catch (ModelNotFoundException) {
                continue;
            }

            foreach ($slots as $time) {
                $byTime[$time] ??= [];
                $byTime[$time][] = (int) $barber->getKey();
            }
        }

        ksort($byTime);

        $slots = [];
        foreach ($byTime as $time => $barberIds) {
            $slots[] = [
                'time' => $time,
                'barber_ids' => array_values(array_unique($barberIds)),
            ];
        }

        return ['slots' => $slots];
    }
}
