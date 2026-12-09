<?php

use App\Domain\Tenant\Enums\MembershipRole;
use App\Models\Appointment;
use App\Models\Barber;
use App\Models\Customer;
use App\Models\Service;
use Carbon\CarbonImmutable;

describe('lista de agendamentos por barbeiro', function () {
    it('monta a visão de semana com as seções de barbeiros e o payload de eventos', function () {
        [$tenant, $admin] = tenantWithUser(MembershipRole::Admin);
        $date = CarbonImmutable::now(config('app.timezone'))->startOfWeek()->addDays(2);

        $this->withSession(['current_tenant_id' => (string) $tenant->getKey()])
            ->actingAs($admin)
            ->get(route('app.agenda.index', ['view' => 'week', 'date' => $date->toDateString()]))
            ->assertOk()
            ->assertSee('data-agenda-calendar')
            ->assertSee('data-agenda-barber-lists')
            ->assertSee('data-agenda-events')
            ->assertDontSee('data-agenda-timegrid')
            ->assertSee('Agendamentos');
    });

    it('mostra o card do agendamento dentro da seção do barbeiro', function () {
        [$tenant, $admin] = tenantWithUser(MembershipRole::Admin);
        $date = CarbonImmutable::now(config('app.timezone'))->startOfMonth()->addDay();

        actingInTenant($tenant);
        $barber = Barber::factory()->create([
            'tenant_id' => $tenant->getKey(),
            'name' => 'Barbeiro da Lista',
        ]);
        $service = Service::factory()->create([
            'tenant_id' => $tenant->getKey(),
            'name' => 'Corte na Lista',
            'duration_minutes' => 30,
            'price' => 55,
        ]);
        $customer = Customer::factory()->create([
            'tenant_id' => $tenant->getKey(),
            'name' => 'Cliente da Lista',
        ]);
        Appointment::query()->create([
            'customer_id' => $customer->getKey(),
            'barber_id' => $barber->getKey(),
            'service_id' => $service->getKey(),
            'starts_at' => $date->setTime(10, 0),
            'ends_at' => $date->setTime(10, 30),
            'status' => 'confirmed',
        ]);
        actingWithoutTenant();

        $this->withSession(['current_tenant_id' => (string) $tenant->getKey()])
            ->actingAs($admin)
            ->get(route('app.agenda.index', ['view' => 'day', 'date' => $date->toDateString()]))
            ->assertOk()
            ->assertSee('Barbeiro da Lista')
            ->assertSee('Cliente da Lista')
            ->assertSee('Corte na Lista')
            ->assertSee('10:00–10:30')
            ->assertSee('R$ 55,00')
            ->assertSee('data-agenda-barber-lists')
            ->assertDontSee('data-agenda-timegrid');
    });

    it('abre na visão de dia por padrão', function () {
        [$tenant, $admin] = tenantWithUser(MembershipRole::Admin);

        $this->withSession(['current_tenant_id' => (string) $tenant->getKey()])
            ->actingAs($admin)
            ->get(route('app.agenda.index'))
            ->assertOk()
            ->assertSee('data-view="day"', escape: false)
            ->assertSee('data-agenda-barber-lists');
    });

    it('continua abrindo no dia quando a URL aponta uma data sem visão', function () {
        [$tenant, $admin] = tenantWithUser(MembershipRole::Admin);
        $date = CarbonImmutable::now(config('app.timezone'))->startOfDay()->addDays(3);

        $this->withSession(['current_tenant_id' => (string) $tenant->getKey()])
            ->actingAs($admin)
            ->get(route('app.agenda.index', ['date' => $date->toDateString()]))
            ->assertOk()
            ->assertSee('data-view="day"', escape: false)
            ->assertSee('data-agenda-barber-lists');
    });

    it('mantém a visão atual e os filtros já aplicados ao enviar um novo filtro', function () {
        [$tenant, $admin] = tenantWithUser(MembershipRole::Admin);
        $date = CarbonImmutable::now(config('app.timezone'))->startOfMonth()->addDay();

        $this->withSession(['current_tenant_id' => (string) $tenant->getKey()])
            ->actingAs($admin)
            ->get(route('app.agenda.index', [
                'view' => 'day',
                'date' => $date->toDateString(),
                'status' => 'confirmed',
                'search' => 'Mariana',
            ]))
            ->assertOk()
            ->assertSee('name="view" value="day"', escape: false)
            ->assertSee('name="date" value="'.$date->toDateString().'"', escape: false)
            ->assertSee('name="status" value="confirmed"', escape: false)
            ->assertSee('name="search" value="Mariana"', escape: false);
    });

    it('filtra a lista de barbeiros pelo profissional selecionado', function () {
        [$tenant, $admin] = tenantWithUser(MembershipRole::Admin);

        actingInTenant($tenant);
        $first = Barber::factory()->create([
            'tenant_id' => $tenant->getKey(),
            'name' => 'Ana Barbeira',
        ]);
        $second = Barber::factory()->create([
            'tenant_id' => $tenant->getKey(),
            'name' => 'Bruno Barbeiro',
        ]);
        actingWithoutTenant();

        $this->withSession(['current_tenant_id' => (string) $tenant->getKey()])
            ->actingAs($admin)
            ->get(route('app.agenda.index', ['barber_id' => $first->getKey()]))
            ->assertOk()
            ->assertSee('name="barber_id"', escape: false)
            ->assertSee('Ana Barbeira')
            ->assertSee('Bruno Barbeiro')
            ->assertSee('id="agenda-barber-'.$first->getKey().'"', escape: false)
            ->assertDontSee('id="agenda-barber-'.$second->getKey().'"', escape: false);
    });
});
