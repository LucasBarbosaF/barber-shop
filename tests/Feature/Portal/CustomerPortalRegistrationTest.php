<?php

use App\Application\Portal\Services\CustomerOtpService;
use App\Domain\Tenant\Enums\MembershipRole;
use App\Domain\Tenant\Models\Tenant;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentNotification;
use App\Models\Barber;
use App\Models\BusinessHour;
use App\Models\Customer;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Barbearia com um profissional atendendo, um serviço e expediente no dia
 * seguinte — o cenário mínimo para o primeiro agendamento sair do cadastro.
 *
 * @return array{barber: Barber, service: Service, date: CarbonImmutable, user: User}
 */
function registrationSetup(Tenant $tenant, string $barberName = 'Barbeiro Cadastro'): array
{
    [$user] = addMemberTo($tenant, MembershipRole::Barber);

    actingInTenant($tenant);
    $barber = Barber::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'name' => $barberName,
        'user_id' => $user->getKey(),
    ]);
    $service = Service::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'duration_minutes' => 30,
        'price' => 80,
    ]);
    $barber->services()->attach($service->getKey(), ['tenant_id' => $tenant->getKey()]);

    $date = CarbonImmutable::now(config('app.timezone'))->addDay()->startOfDay();
    BusinessHour::query()->create([
        'tenant_id' => $tenant->getKey(),
        'barber_id' => $barber->getKey(),
        'weekday' => $date->dayOfWeek,
        'opens_at' => '09:00',
        'closes_at' => '12:00',
    ]);
    actingWithoutTenant();

    return ['barber' => $barber, 'service' => $service, 'date' => $date, 'user' => $user];
}

function registrationPortalSettings(Tenant $tenant, array $settings): void
{
    actingInTenant($tenant);
    $tenant->update([
        'portal_settings' => array_merge($tenant->portalSettings(), $settings),
    ]);
    actingWithoutTenant();
}

describe('cadastro do primeiro cliente no portal', function () {
    it('abre o formulário e cria o cliente pelo nome e celular', function () {
        [$tenant] = tenantWithUser(MembershipRole::Admin);
        registrationSetup($tenant);

        $this->get(route('portal.register', $tenant->slug))
            ->assertOk()
            ->assertSee('Criar cadastro e agendar', false)
            ->assertSee('name="name"', false)
            ->assertSee('action="'.route('portal.auth.register', $tenant->slug).'"', false);

        $this->post(route('portal.auth.register', $tenant->slug), [
            'name' => 'Cliente Novato',
            'phone' => '(11) 99111-2222',
        ])->assertRedirect(route('portal.appointments.create', $tenant->slug));

        actingInTenant($tenant);
        $customer = Customer::query()->where('phone', '11991112222')->firstOrFail();
        actingWithoutTenant();

        expect($customer->name)->toBe('Cliente Novato');

        $this->get(route('portal.dashboard', $tenant->slug))
            ->assertOk()
            ->assertSee('Cliente Novato');
    });

    it('esconde o cadastro quando a barbearia desativa novos clientes', function () {
        [$tenant] = tenantWithUser(MembershipRole::Admin);

        $this->get(route('portal.register', $tenant->slug))->assertOk();

        registrationPortalSettings($tenant, ['allow_new_customer_registration' => false]);

        $this->get(route('portal.register', $tenant->slug))->assertNotFound();

        $this->postJson(route('portal.auth.register', $tenant->slug), [
            'name' => 'Cliente Bloqueado',
            'phone' => '(11) 90000-2222',
        ])->assertForbidden();

        $this->postJson(route('portal.auth.request', $tenant->slug), [
            'phone' => '(11) 90000-1111',
        ])
            ->assertOk()
            ->assertJsonPath('registration_required', false)
            ->assertJsonPath('redirect', null);
    });

    it('não duplica o cliente quando o telefone já tem cadastro', function () {
        [$tenant] = tenantWithUser(MembershipRole::Admin);
        actingInTenant($tenant);
        Customer::factory()->create([
            'tenant_id' => $tenant->getKey(),
            'name' => 'Cliente Antigo',
            'phone' => '11993334444',
        ]);
        actingWithoutTenant();

        $this->postJson(route('portal.auth.register', $tenant->slug), [
            'name' => 'Nome Que Não Deve Vencer',
            'phone' => '11993334444',
        ])
            ->assertOk()
            ->assertJsonPath('redirect', route('portal.appointments.create', $tenant->slug));

        actingInTenant($tenant);
        $customers = Customer::query()->where('phone', '11993334444')->get();
        actingWithoutTenant();

        expect($customers)->toHaveCount(1)
            ->and($customers->first()->name)->toBe('Cliente Antigo');

        $this->get(route('portal.dashboard', $tenant->slug))
            ->assertOk()
            ->assertSee('Cliente Antigo');
    });

    it('confirma o código antes de abrir o agendamento quando o OTP está ligado', function () {
        [$tenant] = tenantWithUser(MembershipRole::Admin);
        registrationPortalSettings($tenant, ['otp_enabled' => true]);

        $this->postJson(route('portal.auth.register', $tenant->slug), [
            'name' => 'Cliente Com Código',
            'phone' => '(11) 99555-6666',
        ])
            ->assertOk()
            ->assertJsonPath('otp_required', true)
            ->assertJsonPath('redirect', null);

        $this->get(route('portal.appointments.create', $tenant->slug))
            ->assertRedirect(route('portal.show', $tenant->slug));

        actingInTenant($tenant);
        $customer = Customer::query()->where('phone', '11995556666')->firstOrFail();
        actingWithoutTenant();

        $code = app(CustomerOtpService::class)->request($tenant, $customer);

        $this->postJson(route('portal.auth.verify', $tenant->slug), [
            'phone' => '(11) 99555-6666',
            'code' => $code,
        ])
            ->assertOk()
            ->assertJsonPath('redirect', route('portal.appointments.create', $tenant->slug));

        $this->get(route('portal.appointments.create', $tenant->slug))->assertOk();
    });

    it('cria o primeiro agendamento pelo portal e avisa o barbeiro', function () {
        [$tenant] = tenantWithUser(MembershipRole::Admin);
        $fixture = registrationSetup($tenant, 'Barbeiro Agenda');

        $this->post(route('portal.auth.register', $tenant->slug), [
            'name' => 'Cliente Público',
            'phone' => '(11) 99210-8613',
        ])->assertRedirect(route('portal.appointments.create', $tenant->slug));

        $this->postJson(route('portal.appointments.store', $tenant->slug), [
            'service_id' => $fixture['service']->getKey(),
            'date' => $fixture['date']->toDateString(),
            'time' => '09:00',
        ])->assertCreated();

        actingInTenant($tenant);
        $customer = Customer::query()->where('phone', '11992108613')->firstOrFail();
        $appointment = Appointment::query()
            ->where('customer_id', $customer->getKey())
            ->firstOrFail();

        expect($customer->name)->toBe('Cliente Público')
            ->and($appointment->barber_id)->toBe($fixture['barber']->getKey())
            ->and($appointment->service_id)->toBe($fixture['service']->getKey())
            ->and($appointment->starts_at->format('H:i'))->toBe('09:00')
            ->and(AppointmentEvent::query()
                ->where('appointment_id', $appointment->getKey())
                ->where('type', AppointmentEvent::TYPE_CREATED)
                ->where('origin', AppointmentEvent::ORIGIN_PORTAL)
                ->exists())->toBeTrue()
            ->and(AppointmentNotification::query()
                ->where('user_id', $fixture['user']->getKey())
                ->count())->toBe(1);
        actingWithoutTenant();

        $notifications = $this->actingAs($fixture['user'])
            ->withSession(['current_tenant_id' => (string) $tenant->getKey()])
            ->getJson(route('app.appointment-notifications.index'))
            ->assertOk()
            ->assertJsonPath('data.0.message', 'Cliente Público agendou '.$fixture['service']->name
                .' com Barbeiro Agenda às '.$fixture['date']->format('d/m').' 09:00.');

        $this->actingAs($fixture['user'])
            ->withSession(['current_tenant_id' => (string) $tenant->getKey()])
            ->patchJson(route('app.appointment-notifications.read', $notifications->json('data.0.id')))
            ->assertNoContent();

        $this->actingAs($fixture['user'])
            ->withSession(['current_tenant_id' => (string) $tenant->getKey()])
            ->get(route('app.agenda.index', ['date' => $fixture['date']->toDateString()]))
            ->assertOk()
            ->assertSee('Cliente Público')
            ->assertSee('09:00–09:30');
    });
});
