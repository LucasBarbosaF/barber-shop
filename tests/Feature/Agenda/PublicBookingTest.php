<?php

use App\Application\Agenda\Actions\ListAvailableSlots;
use App\Domain\Tenant\Enums\MembershipRole;
use App\Domain\Tenant\Models\Tenant;
use App\Models\Appointment;
use App\Models\Barber;
use App\Models\BlockedPeriod;
use App\Models\BusinessHour;
use App\Models\Customer;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;

function createBookableBarberAndService(
    Tenant $tenant,
    ?User $barberUser = null,
    int $duration = 30,
): array {
    actingInTenant($tenant);
    if ($barberUser === null) {
        [$barberUser] = addMemberTo($tenant, MembershipRole::Barber);
        actingInTenant($tenant);
    }

    $barber = Barber::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'name' => 'Barbeiro Agenda',
        'user_id' => $barberUser?->getKey(),
    ]);
    $service = Service::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'duration_minutes' => $duration,
    ]);
    $barber->services()->attach($service->getKey(), ['tenant_id' => $tenant->getKey()]);
    $date = CarbonImmutable::now(config('app.timezone'))->addDay();
    BusinessHour::query()->create([
        'tenant_id' => $tenant->getKey(),
        'barber_id' => $barber->getKey(),
        'weekday' => $date->dayOfWeek,
        'opens_at' => '09:00',
        'closes_at' => '12:00',
    ]);
    actingWithoutTenant();

    return [$barber, $service, $date];
}

describe('agendamento público', function () {
    it('leva o link antigo de agendamento para o portal e lista os horários disponíveis', function () {
        [$tenant] = tenantWithUser(MembershipRole::Admin);
        [$barber, $service, $date] = createBookableBarberAndService($tenant);

        $this->get(route('booking.show', $tenant->slug))
            ->assertRedirect(route('portal.show', $tenant->slug));

        $this->post('/agendar/'.$tenant->slug)->assertStatus(405);

        $this->get(route('booking.availability', $tenant->slug).'?'.http_build_query([
            'barber_id' => $barber->getKey(),
            'service_id' => $service->getKey(),
            'date' => $date->toDateString(),
        ]))
            ->assertOk()
            ->assertJsonPath('data.0', '09:00')
            ->assertJsonPath('data.1', '09:15');
    });

    it('filtra a agenda por intervalo de dias e agrupa os atendimentos por data', function () {
        [$tenant, $admin] = tenantWithUser(MembershipRole::Admin);
        [$barber, $service, $date] = createBookableBarberAndService($tenant);

        actingInTenant($tenant);
        foreach ([
            [$date, 'Cliente Primeiro Dia'],
            [$date->addDay(), 'Cliente Segundo Dia'],
            [$date->addDays(2), 'Cliente Fora do Período'],
        ] as [$appointmentDate, $customerName]) {
            $customer = Customer::factory()->create([
                'tenant_id' => $tenant->getKey(),
                'name' => $customerName,
            ]);
            Appointment::query()->create([
                'customer_id' => $customer->getKey(),
                'barber_id' => $barber->getKey(),
                'service_id' => $service->getKey(),
                'starts_at' => $appointmentDate->setTime(10, 0),
                'ends_at' => $appointmentDate->setTime(10, 30),
                'status' => 'confirmed',
            ]);
        }
        actingWithoutTenant();

        $this->withSession(['current_tenant_id' => (string) $tenant->getKey()])
            ->actingAs($admin)
            ->get(route('app.agenda.index', [
                'start_date' => $date->toDateString(),
                'end_date' => $date->addDay()->toDateString(),
            ]))
            ->assertOk()
            ->assertSee('Cliente Primeiro Dia')
            ->assertSee('Cliente Segundo Dia')
            ->assertDontSee('Cliente Fora do Período')
            ->assertSee('Agendamentos');
    });

    it('valida que a data final da agenda não seja anterior à inicial', function () {
        [$tenant, $admin] = tenantWithUser(MembershipRole::Admin);
        $today = CarbonImmutable::now(config('app.timezone'))->toDateString();

        $this->withSession(['current_tenant_id' => (string) $tenant->getKey()])
            ->actingAs($admin)
            ->get(route('app.agenda.index', [
                'start_date' => CarbonImmutable::parse($today)->addDay()->toDateString(),
                'end_date' => $today,
            ]))
            ->assertSessionHasErrors('end_date');
    });

    it('combina filtros de serviço, status e busca por nome ou telefone do cliente', function () {
        [$tenant, $admin] = tenantWithUser(MembershipRole::Admin);
        [$barber, $service, $date] = createBookableBarberAndService($tenant);

        actingInTenant($tenant);
        $matchingCustomer = Customer::factory()->create([
            'tenant_id' => $tenant->getKey(),
            'name' => 'Mariana Filtro',
            'phone' => '11987654321',
        ]);
        $otherCustomer = Customer::factory()->create([
            'tenant_id' => $tenant->getKey(),
            'name' => 'Cliente Outro',
            'phone' => '11981234567',
        ]);

        foreach ([
            [$matchingCustomer, 'confirmed'],
            [$otherCustomer, 'pending'],
        ] as [$customer, $status]) {
            Appointment::query()->create([
                'customer_id' => $customer->getKey(),
                'barber_id' => $barber->getKey(),
                'service_id' => $service->getKey(),
                'starts_at' => $date->setTime($status === 'confirmed' ? 10 : 11, 0),
                'ends_at' => $date->setTime($status === 'confirmed' ? 10 : 11, 30),
                'status' => $status,
            ]);
        }
        actingWithoutTenant();

        $this->withSession(['current_tenant_id' => (string) $tenant->getKey()])
            ->actingAs($admin)
            ->get(route('app.agenda.index', [
                'start_date' => $date->toDateString(),
                'end_date' => $date->toDateString(),
                'service_id' => $service->getKey(),
                'status' => 'confirmed',
                'search' => '(11) 9876',
            ]))
            ->assertOk()
            ->assertSee('Mariana Filtro')
            ->assertDontSee('Cliente Outro')
            ->assertSee('Mais filtros')
            ->assertSee('<details class="agenda-extra-filters mt-3"  open >', escape: false)
            ->assertSee('name="service_id"', escape: false)
            ->assertSee('name="status"', escape: false)
            ->assertSee('value="(11) 9876"', escape: false);
    });

    it('não oferece slots já ocupados nem bloqueados', function () {
        [$tenant] = tenantWithUser(MembershipRole::Admin);
        [$barber, $service, $date] = createBookableBarberAndService($tenant);
        actingInTenant($tenant);
        $customer = Customer::factory()->create([
            'tenant_id' => $tenant->getKey(),
            'phone' => '11998887766',
        ]);
        Appointment::query()->create([
            'customer_id' => $customer->getKey(),
            'barber_id' => $barber->getKey(),
            'service_id' => $service->getKey(),
            'starts_at' => $date->setTime(9, 0),
            'ends_at' => $date->setTime(9, 30),
            'status' => 'confirmed',
        ]);
        BlockedPeriod::query()->create([
            'tenant_id' => $tenant->getKey(),
            'barber_id' => $barber->getKey(),
            'starts_at' => $date->setTime(10, 0),
            'ends_at' => $date->setTime(10, 30),
            'reason' => 'Pausa',
        ]);
        expect(Appointment::query()->count())->toBe(1)
            ->and(Appointment::query()->firstOrFail()->starts_at->getTimestamp())
            ->toBe($date->setTime(9, 0)->getTimestamp());
        expect(app(ListAvailableSlots::class)->execute([
            'barber_id' => (int) $barber->getKey(),
            'service_id' => (int) $service->getKey(),
            'date' => $date->toDateString(),
        ])['slots'])->not->toContain('09:00');
        actingWithoutTenant();

        $availabilityUrl = route('booking.availability', $tenant->slug).'?'.http_build_query([
            'barber_id' => $barber->getKey(),
            'service_id' => $service->getKey(),
            'date' => $date->toDateString(),
        ]);
        $availability = $this->getJson($availabilityUrl)->assertOk();
        expect($availability->json('data'))->not->toContain('09:00');
        expect($availability->json('data'))->not->toContain('10:00')
            ->and($availability->json('data'))->toContain('10:30');
    });

    it('não permite consultar barbeiro de outro tenant pelo slug público', function () {
        [$tenantA] = tenantWithUser(MembershipRole::Admin);
        [$tenantB] = tenantWithUser(MembershipRole::Admin);
        [$barberB, $serviceB, $dateB] = createBookableBarberAndService($tenantB);

        $this->getJson(route('booking.availability', $tenantA->slug).'?'.http_build_query([
            'barber_id' => $barberB->getKey(),
            'service_id' => $serviceB->getKey(),
            'date' => $dateB->toDateString(),
        ]))->assertNotFound();
    });

    it('aceita na consulta de horários apenas serviços vinculados ao barbeiro', function () {
        [$tenant] = tenantWithUser(MembershipRole::Admin);
        [$barber, $service, $date] = createBookableBarberAndService($tenant);
        actingInTenant($tenant);
        $unlinkedService = Service::factory()->create([
            'tenant_id' => $tenant->getKey(),
            'name' => 'Barba não realizada',
        ]);
        $customer = Customer::factory()->create([
            'tenant_id' => $tenant->getKey(),
            'phone' => '11992108613',
        ]);
        actingWithoutTenant();

        $this->withSession(['customer_portal' => [
            'tenant_id' => (string) $tenant->getKey(),
            'customer_id' => (int) $customer->getKey(),
            'authenticated_at' => now()->toIso8601String(),
        ]])
            ->get(route('portal.appointments.create', $tenant->slug))
            ->assertOk()
            ->assertSee('data-service-ids="'.$service->getKey().'"', escape: false)
            ->assertSee($service->name)
            ->assertDontSee($unlinkedService->name);

        $this->getJson(route('booking.availability', $tenant->slug).'?'.http_build_query([
            'barber_id' => $barber->getKey(),
            'service_id' => $unlinkedService->getKey(),
            'date' => $date->toDateString(),
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('service_id');
    });
});
