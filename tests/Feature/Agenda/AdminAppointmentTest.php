<?php

use App\Domain\Tenant\Enums\MembershipRole;
use App\Models\Appointment;
use App\Models\Barber;
use App\Models\Customer;
use App\Models\Service;
use Carbon\CarbonImmutable;

describe('agendamentos pelo painel', function () {
    it('cria um agendamento e o cliente pelo telefone', function () {
        [$tenant, $admin] = tenantWithUser(MembershipRole::Admin);
        $date = CarbonImmutable::now(config('app.timezone'))->addDays(3)->toDateString();

        actingInTenant($tenant);
        $barber = Barber::factory()->create(['tenant_id' => $tenant->getKey()]);
        $service = Service::factory()->create([
            'tenant_id' => $tenant->getKey(),
            'duration_minutes' => 30,
        ]);
        actingWithoutTenant();

        $this->withSession(['current_tenant_id' => (string) $tenant->getKey()])
            ->actingAs($admin)
            ->post(route('app.agenda.appointments.store'), [
                'barber_id' => $barber->getKey(),
                'service_id' => $service->getKey(),
                'customer_name' => 'Cliente Balcão',
                'customer_phone' => '(11) 98888-7777',
                'date' => $date,
                'time' => '10:00',
            ])
            ->assertRedirect();

        actingInTenant($tenant);
        $appointment = Appointment::query()->firstOrFail();

        expect($appointment->customer->name)->toBe('Cliente Balcão')
            ->and($appointment->customer->phone)->toBe('11988887777')
            ->and($appointment->starts_at->format('Y-m-d H:i'))->toBe($date.' 10:00')
            ->and($appointment->ends_at->format('H:i'))->toBe('10:30')
            ->and($appointment->status->value)->toBe('confirmed');
    });

    it('reagenda um agendamento existente', function () {
        [$tenant, $admin] = tenantWithUser(MembershipRole::Admin);
        $date = CarbonImmutable::now(config('app.timezone'))->addDays(3);

        actingInTenant($tenant);
        $barber = Barber::factory()->create(['tenant_id' => $tenant->getKey()]);
        $service = Service::factory()->create([
            'tenant_id' => $tenant->getKey(),
            'duration_minutes' => 45,
        ]);
        $customer = Customer::factory()->create([
            'tenant_id' => $tenant->getKey(),
            'name' => 'Cliente Remarcado',
            'phone' => '11977776666',
        ]);
        $appointment = Appointment::query()->create([
            'customer_id' => $customer->getKey(),
            'barber_id' => $barber->getKey(),
            'service_id' => $service->getKey(),
            'starts_at' => $date->setTime(10, 0),
            'ends_at' => $date->setTime(10, 45),
            'status' => 'confirmed',
        ]);
        actingWithoutTenant();

        $this->withSession(['current_tenant_id' => (string) $tenant->getKey()])
            ->actingAs($admin)
            ->put(route('app.agenda.appointments.update', $appointment), [
                'barber_id' => $barber->getKey(),
                'service_id' => $service->getKey(),
                'customer_name' => 'Cliente Remarcado',
                'customer_phone' => '(11) 97777-6666',
                'date' => $date->toDateString(),
                'time' => '14:30',
            ])
            ->assertRedirect();

        actingInTenant($tenant);
        $appointment->refresh();

        expect($appointment->starts_at->format('H:i'))->toBe('14:30')
            ->and($appointment->ends_at->format('H:i'))->toBe('15:15');
    });

    it('recusa sobreposição com outro agendamento do mesmo barbeiro', function () {
        [$tenant, $admin] = tenantWithUser(MembershipRole::Admin);
        $date = CarbonImmutable::now(config('app.timezone'))->addDays(3);

        actingInTenant($tenant);
        $barber = Barber::factory()->create(['tenant_id' => $tenant->getKey()]);
        $service = Service::factory()->create([
            'tenant_id' => $tenant->getKey(),
            'duration_minutes' => 30,
        ]);
        $customer = Customer::factory()->create([
            'tenant_id' => $tenant->getKey(),
            'phone' => '11966665555',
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
            ->post(route('app.agenda.appointments.store'), [
                'barber_id' => $barber->getKey(),
                'service_id' => $service->getKey(),
                'customer_name' => 'Cliente Conflito',
                'customer_phone' => '(11) 95555-4444',
                'date' => $date->toDateString(),
                'time' => '10:15',
            ])
            ->assertSessionHasErrors('time');

        actingInTenant($tenant);

        expect(Appointment::query()->count())->toBe(1);
    });
});
