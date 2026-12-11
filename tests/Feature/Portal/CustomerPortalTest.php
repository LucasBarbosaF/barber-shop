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

function portalBookableSetup(
    Tenant $tenant,
    int $duration = 30,
    string $barberName = 'Barbeiro Portal',
): array {
    actingInTenant($tenant);
    $user = User::factory()->create();
    $barber = Barber::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'name' => $barberName,
        'user_id' => $user->getKey(),
    ]);
    $service = Service::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'duration_minutes' => $duration,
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

function portalCustomer(Tenant $tenant, string $phone = '11992108613', string $name = 'Cliente Portal'): Customer
{
    actingInTenant($tenant);
    $customer = Customer::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'name' => $name,
        'phone' => $phone,
    ]);
    actingWithoutTenant();

    return $customer;
}

function portalSession(Tenant $tenant, Customer $customer): array
{
    return [
        'customer_portal' => [
            'tenant_id' => (string) $tenant->getKey(),
            'customer_id' => (int) $customer->getKey(),
            'authenticated_at' => now()->toIso8601String(),
        ],
    ];
}

function portalAppointment(
    Tenant $tenant,
    Customer $customer,
    Barber $barber,
    Service $service,
    CarbonImmutable $startsAt,
    string $status = 'confirmed',
): Appointment {
    actingInTenant($tenant);
    $appointment = Appointment::query()->create([
        'customer_id' => $customer->getKey(),
        'barber_id' => $barber->getKey(),
        'service_id' => $service->getKey(),
        'starts_at' => $startsAt,
        'ends_at' => $startsAt->addMinutes($service->duration_minutes),
        'status' => $status,
    ]);
    actingWithoutTenant();

    return $appointment;
}

function portalSetSettings(Tenant $tenant, array $settings): void
{
    actingInTenant($tenant);
    $tenant->update([
        'portal_settings' => array_merge($tenant->portalSettings(), $settings),
    ]);
    actingWithoutTenant();
}

describe('acesso ao portal', function () {
    it('mostra a página de acesso e responde 404 quando o portal está desligado', function () {
        [$tenant] = tenantWithUser(MembershipRole::Admin);

        $this->get(route('portal.show', $tenant->slug))
            ->assertOk()
            ->assertSee('PORTAL DO CLIENTE', escape: false)
            ->assertSee($tenant->name);

        portalSetSettings($tenant, ['enabled' => false]);

        $this->get(route('portal.show', $tenant->slug))->assertNotFound();
    });

    it('autentica pelo telefone e abre o painel quando o OTP está desligado', function () {
        [$tenant] = tenantWithUser(MembershipRole::Admin);
        $customer = portalCustomer($tenant);

        $this->postJson(route('portal.auth.request', $tenant->slug), [
            'phone' => '(11) 99210-8613',
        ])
            ->assertOk()
            ->assertJsonPath('otp_required', false)
            ->assertJsonPath('redirect', route('portal.dashboard', $tenant->slug));

        $this->get(route('portal.dashboard', $tenant->slug))
            ->assertOk()
            ->assertSee($customer->name);
    });

    it('não autentica um telefone sem cadastro e aponta para o registro', function () {
        [$tenant] = tenantWithUser(MembershipRole::Admin);

        $this->postJson(route('portal.auth.request', $tenant->slug), [
            'phone' => '(11) 90000-0000',
        ])
            ->assertOk()
            ->assertJsonPath('otp_required', false)
            ->assertJsonPath('registration_required', true)
            ->assertJsonPath('redirect', null);

        $this->get(route('portal.dashboard', $tenant->slug))
            ->assertRedirect(route('portal.show', $tenant->slug));
    });

    it('não encontra o cliente de outra barbearia pelo mesmo telefone', function () {
        [$tenantA] = tenantWithUser(MembershipRole::Admin);
        [$tenantB] = tenantWithUser(MembershipRole::Admin);
        portalCustomer($tenantA, '11992108613');

        $this->postJson(route('portal.auth.request', $tenantB->slug), [
            'phone' => '(11) 99210-8613',
        ])
            ->assertOk()
            ->assertJsonPath('redirect', null);
    });

    it('exige o código quando o OTP está ligado e aceita o código válido', function () {
        [$tenant] = tenantWithUser(MembershipRole::Admin);
        $customer = portalCustomer($tenant);
        portalSetSettings($tenant, ['otp_enabled' => true]);

        $this->postJson(route('portal.auth.request', $tenant->slug), [
            'phone' => '(11) 99210-8613',
        ])
            ->assertOk()
            ->assertJsonPath('otp_required', true)
            ->assertJsonPath('redirect', null);

        $this->postJson(route('portal.auth.verify', $tenant->slug), [
            'phone' => '(11) 99210-8613',
            'code' => '000000',
        ])->assertStatus(422);

        $code = app(CustomerOtpService::class)->request($tenant, $customer);

        $this->postJson(route('portal.auth.verify', $tenant->slug), [
            'phone' => '(11) 99210-8613',
            'code' => $code,
        ])
            ->assertOk()
            ->assertJsonPath('redirect', route('portal.dashboard', $tenant->slug));

        $this->get(route('portal.dashboard', $tenant->slug))
            ->assertOk()
            ->assertSee($customer->name);
    });

    it('encerra a sessão do portal no logout', function () {
        [$tenant] = tenantWithUser(MembershipRole::Admin);
        $customer = portalCustomer($tenant);

        $this->withSession(portalSession($tenant, $customer))
            ->post(route('portal.logout', $tenant->slug))
            ->assertRedirect(route('portal.show', $tenant->slug));

        $this->get(route('portal.dashboard', $tenant->slug))
            ->assertRedirect(route('portal.show', $tenant->slug));
    });
});

describe('painel do cliente', function () {
    it('mostra apenas os agendamentos do cliente da sessão', function () {
        [$tenant] = tenantWithUser(MembershipRole::Admin);
        $fixture = portalBookableSetup($tenant);
        $visible = portalCustomer($tenant, '11992108613', 'Cliente Visível');
        $hidden = portalCustomer($tenant, '11987654321', 'Cliente Oculto');

        $visibleService = $fixture['service'];
        actingInTenant($tenant);
        $visibleService->update(['name' => 'Serviço Visível']);
        actingWithoutTenant();

        $hiddenService = portalBookableSetup($tenant, 45, 'Outro Barbeiro')['service'];
        actingInTenant($tenant);
        $hiddenService->update(['name' => 'Serviço Oculto']);
        actingWithoutTenant();

        portalAppointment($tenant, $visible, $fixture['barber'], $visibleService, $fixture['date']->setTime(9, 0));
        portalAppointment($tenant, $hidden, $fixture['barber'], $hiddenService, $fixture['date']->setTime(10, 0));

        $this->withSession(portalSession($tenant, $visible))
            ->get(route('portal.dashboard', $tenant->slug))
            ->assertOk()
            ->assertSee('Cliente Visível')
            ->assertSee('Serviço Visível')
            ->assertDontSee('Serviço Oculto');
    });
});

describe('disponibilidade e agendamento pelo portal', function () {
    it('agrega os horários de todos os profissionais quando nenhum é escolhido', function () {
        [$tenant] = tenantWithUser(MembershipRole::Admin);
        $fixture = portalBookableSetup($tenant);
        $customer = portalCustomer($tenant);

        actingInTenant($tenant);
        $secondUser = User::factory()->create();
        $secondBarber = Barber::factory()->create([
            'tenant_id' => $tenant->getKey(),
            'user_id' => $secondUser->getKey(),
        ]);
        $secondBarber->services()->attach($fixture['service']->getKey(), ['tenant_id' => $tenant->getKey()]);
        BusinessHour::query()->create([
            'tenant_id' => $tenant->getKey(),
            'barber_id' => $secondBarber->getKey(),
            'weekday' => $fixture['date']->dayOfWeek,
            'opens_at' => '09:00',
            'closes_at' => '12:00',
        ]);
        actingWithoutTenant();

        $response = $this->withSession(portalSession($tenant, $customer))
            ->getJson(route('portal.availability', $tenant->slug).'?'.http_build_query([
                'service_id' => $fixture['service']->getKey(),
                'date' => $fixture['date']->toDateString(),
            ]))
            ->assertOk()
            ->assertJsonPath('data.0.time', '09:00');

        expect($response->json('data.0.barber_ids'))->toHaveCount(2);
    });

    it('respeita a antecedência mínima configurada pela barbearia', function () {
        [$tenant] = tenantWithUser(MembershipRole::Admin);
        $fixture = portalBookableSetup($tenant);
        $customer = portalCustomer($tenant);
        portalSetSettings($tenant, ['min_advance_minutes' => 10080]);

        $this->withSession(portalSession($tenant, $customer))
            ->getJson(route('portal.availability', $tenant->slug).'?'.http_build_query([
                'service_id' => $fixture['service']->getKey(),
                'date' => $fixture['date']->toDateString(),
            ]))
            ->assertOk()
            ->assertJsonCount(0, 'data');

        portalSetSettings($tenant, ['min_advance_minutes' => 0]);

        $this->withSession(portalSession($tenant, $customer))
            ->getJson(route('portal.availability', $tenant->slug).'?'.http_build_query([
                'service_id' => $fixture['service']->getKey(),
                'date' => $fixture['date']->toDateString(),
            ]))
            ->assertOk()
            ->assertJsonPath('data.0.time', '09:00');
    });

    it('cria o agendamento, grava o evento e notifica o barbeiro', function () {
        [$tenant] = tenantWithUser(MembershipRole::Admin);
        $fixture = portalBookableSetup($tenant);
        $customer = portalCustomer($tenant);
        $session = portalSession($tenant, $customer);

        $this->withSession($session)
            ->postJson(route('portal.appointments.store', $tenant->slug), [
                'service_id' => $fixture['service']->getKey(),
                'date' => $fixture['date']->toDateString(),
                'time' => '09:00',
            ])
            ->assertCreated()
            ->assertJsonPath('data.service', $fixture['service']->name)
            ->assertJsonPath('data.status', 'confirmed');

        actingInTenant($tenant);
        $appointment = Appointment::query()->where('customer_id', $customer->getKey())->firstOrFail();
        expect($appointment->barber_id)->toBe($fixture['barber']->getKey())
            ->and($appointment->starts_at->format('H:i'))->toBe('09:00')
            ->and(AppointmentEvent::query()
                ->where('appointment_id', $appointment->getKey())
                ->where('type', AppointmentEvent::TYPE_CREATED)
                ->where('origin', AppointmentEvent::ORIGIN_PORTAL)
                ->exists())->toBeTrue()
            ->and(AppointmentNotification::query()
                ->where('appointment_id', $appointment->getKey())
                ->where('user_id', $fixture['user']->getKey())
                ->count())->toBe(1);
        actingWithoutTenant();

        $this->withSession($session)
            ->postJson(route('portal.appointments.store', $tenant->slug), [
                'service_id' => $fixture['service']->getKey(),
                'date' => $fixture['date']->toDateString(),
                'time' => '09:00',
            ])
            ->assertStatus(422);
    });

    it('recusa profissional que não realiza o serviço', function () {
        [$tenant] = tenantWithUser(MembershipRole::Admin);
        $fixture = portalBookableSetup($tenant);
        $customer = portalCustomer($tenant);

        actingInTenant($tenant);
        $otherUser = User::factory()->create();
        $otherBarber = Barber::factory()->create([
            'tenant_id' => $tenant->getKey(),
            'user_id' => $otherUser->getKey(),
        ]);
        actingWithoutTenant();

        $this->withSession(portalSession($tenant, $customer))
            ->postJson(route('portal.appointments.store', $tenant->slug), [
                'service_id' => $fixture['service']->getKey(),
                'barber_id' => $otherBarber->getKey(),
                'date' => $fixture['date']->toDateString(),
                'time' => '09:00',
            ])
            ->assertStatus(422);
    });
});

describe('cancelamento pelo portal', function () {
    it('cancela um agendamento futuro, registra o evento e libera o horário', function () {
        [$tenant] = tenantWithUser(MembershipRole::Admin);
        $fixture = portalBookableSetup($tenant);
        $customer = portalCustomer($tenant);
        $appointment = portalAppointment($tenant, $customer, $fixture['barber'], $fixture['service'], $fixture['date']->setTime(9, 0));

        $this->withSession(portalSession($tenant, $customer))
            ->postJson(route('portal.appointments.cancel', [
                'tenant' => $tenant->slug,
                'appointment' => $appointment->getKey(),
            ]), ['reason' => 'Imprevisto'])
            ->assertOk()
            ->assertJsonPath('data.status', 'canceled');

        actingInTenant($tenant);
        expect($appointment->refresh()->status->value)->toBe('canceled')
            ->and(AppointmentEvent::query()
                ->where('appointment_id', $appointment->getKey())
                ->where('type', AppointmentEvent::TYPE_CANCELED)
                ->where('reason', 'Imprevisto')
                ->exists())->toBeTrue();
        actingWithoutTenant();

        $this->withSession(portalSession($tenant, $customer))
            ->getJson(route('portal.availability', $tenant->slug).'?'.http_build_query([
                'service_id' => $fixture['service']->getKey(),
                'date' => $fixture['date']->toDateString(),
            ]))
            ->assertOk()
            ->assertJsonPath('data.0.time', '09:00');
    });

    it('bloqueia o cancelamento dentro do prazo mínimo configurado', function () {
        [$tenant] = tenantWithUser(MembershipRole::Admin);
        $fixture = portalBookableSetup($tenant);
        $customer = portalCustomer($tenant);
        $appointment = portalAppointment(
            $tenant,
            $customer,
            $fixture['barber'],
            $fixture['service'],
            CarbonImmutable::now(config('app.timezone'))->addHour(),
        );

        $this->withSession(portalSession($tenant, $customer))
            ->postJson(route('portal.appointments.cancel', [
                'tenant' => $tenant->slug,
                'appointment' => $appointment->getKey(),
            ]))
            ->assertStatus(422);

        actingInTenant($tenant);
        expect($appointment->refresh()->status->value)->toBe('confirmed');
        actingWithoutTenant();
    });

    it('não deixa cancelar agendamento de outro cliente', function () {
        [$tenant] = tenantWithUser(MembershipRole::Admin);
        $fixture = portalBookableSetup($tenant);
        $owner = portalCustomer($tenant, '11992108613', 'Dono');
        $intruder = portalCustomer($tenant, '11987654321', 'Intruso');
        $appointment = portalAppointment($tenant, $owner, $fixture['barber'], $fixture['service'], $fixture['date']->setTime(9, 0));

        $this->withSession(portalSession($tenant, $intruder))
            ->postJson(route('portal.appointments.cancel', [
                'tenant' => $tenant->slug,
                'appointment' => $appointment->getKey(),
            ]))
            ->assertNotFound();
    });
});

describe('reagendamento pelo portal', function () {
    it('move o agendamento, registra o evento e libera o horário anterior', function () {
        [$tenant] = tenantWithUser(MembershipRole::Admin);
        $fixture = portalBookableSetup($tenant);
        $customer = portalCustomer($tenant);
        $appointment = portalAppointment($tenant, $customer, $fixture['barber'], $fixture['service'], $fixture['date']->setTime(9, 0));
        $newDate = $fixture['date']->addDays(7);

        $this->withSession(portalSession($tenant, $customer))
            ->putJson(route('portal.appointments.reschedule', [
                'tenant' => $tenant->slug,
                'appointment' => $appointment->getKey(),
            ]), [
                'date' => $newDate->toDateString(),
                'time' => '10:00',
            ])
            ->assertOk()
            ->assertJsonPath('data.time', '10:00')
            ->assertJsonPath('data.date', $newDate->toDateString());

        actingInTenant($tenant);
        $moved = $appointment->refresh();
        expect($moved->starts_at->format('Y-m-d H:i'))->toBe($newDate->format('Y-m-d').' 10:00')
            ->and(AppointmentEvent::query()
                ->where('appointment_id', $moved->getKey())
                ->where('type', AppointmentEvent::TYPE_RESCHEDULED)
                ->exists())->toBeTrue();
        actingWithoutTenant();

        $this->withSession(portalSession($tenant, $customer))
            ->getJson(route('portal.availability', $tenant->slug).'?'.http_build_query([
                'service_id' => $fixture['service']->getKey(),
                'date' => $fixture['date']->toDateString(),
            ]))
            ->assertOk()
            ->assertJsonPath('data.0.time', '09:00');

        $this->withSession(portalSession($tenant, $customer))
            ->getJson(route('portal.availability', $tenant->slug).'?'.http_build_query([
                'service_id' => $fixture['service']->getKey(),
                'date' => $newDate->toDateString(),
            ]))
            ->assertOk()
            ->assertJsonMissing(['time' => '10:00']);
    });

    it('recusa reagendar agendamento encerrado', function () {
        [$tenant] = tenantWithUser(MembershipRole::Admin);
        $fixture = portalBookableSetup($tenant);
        $customer = portalCustomer($tenant);
        $appointment = portalAppointment(
            $tenant,
            $customer,
            $fixture['barber'],
            $fixture['service'],
            $fixture['date']->setTime(9, 0),
            'completed',
        );

        $this->withSession(portalSession($tenant, $customer))
            ->putJson(route('portal.appointments.reschedule', [
                'tenant' => $tenant->slug,
                'appointment' => $appointment->getKey(),
            ]), [
                'date' => $fixture['date']->addDays(7)->toDateString(),
                'time' => '09:00',
            ])
            ->assertStatus(422);
    });

    it('não deixa reagendar agendamento de outro cliente', function () {
        [$tenant] = tenantWithUser(MembershipRole::Admin);
        $fixture = portalBookableSetup($tenant);
        $owner = portalCustomer($tenant, '11992108613', 'Dono');
        $intruder = portalCustomer($tenant, '11987654321', 'Intruso');
        $appointment = portalAppointment($tenant, $owner, $fixture['barber'], $fixture['service'], $fixture['date']->setTime(9, 0));

        $this->withSession(portalSession($tenant, $intruder))
            ->putJson(route('portal.appointments.reschedule', [
                'tenant' => $tenant->slug,
                'appointment' => $appointment->getKey(),
            ]), [
                'date' => $fixture['date']->addDays(7)->toDateString(),
                'time' => '09:00',
            ])
            ->assertNotFound();
    });
});

describe('funil público de agendamento', function () {
    it('apresenta a etapa de identificação com o indicador de cinco passos', function () {
        [$tenant] = tenantWithUser(MembershipRole::Admin);

        $this->get(route('portal.show', $tenant->slug))
            ->assertOk()
            ->assertSee('data-portal-flow', false)
            ->assertSee('data-portal-wizard', false)
            ->assertSee('data-booking-url="'.route('portal.appointments.create', $tenant->slug).'"', false)
            ->assertSee('Identificação')
            ->assertSee('Continuar para agendar')
            ->assertSee('Já tenho cadastro? Ver meus agendamentos')
            ->assertSee('Como funciona');
    });

    it('entrega as etapas 2 a 5 em modo inline, sem recarregar a página', function () {
        [$tenant] = tenantWithUser(MembershipRole::Admin);
        portalBookableSetup($tenant);
        $customer = portalCustomer($tenant);

        $this->withSession(portalSession($tenant, $customer))
            ->get(route('portal.appointments.create', $tenant->slug).'?inline=1')
            ->assertOk()
            ->assertSee('portal-book-header', false)
            ->assertSee('data-progress="identification"', false)
            ->assertSee('data-portal-continue="service"', false)
            ->assertSee('data-portal-steps', false)
            ->assertSee('data-portal-success', false)
            ->assertSee('Valor total')
            ->assertSee($customer->name)
            ->assertDontSee('Voltar para meus agendamentos', false)
            ->assertDontSee('portal-shell', false);
    });

    it('mantém o modal sem cabeçalho de página e com a tela de sucesso', function () {
        [$tenant] = tenantWithUser(MembershipRole::Admin);
        portalBookableSetup($tenant);
        $customer = portalCustomer($tenant);

        $this->withSession(portalSession($tenant, $customer))
            ->get(route('portal.appointments.create', $tenant->slug).'?modal=1')
            ->assertOk()
            ->assertSee('data-portal-config', false)
            ->assertSee('data-progress="identification"', false)
            ->assertSee('data-portal-success', false)
            ->assertDontSee('portal-book-header', false)
            ->assertDontSee('portal-shell', false);
    });

    it('mostra o resumo com cliente, duração e valor antes de confirmar', function () {
        [$tenant] = tenantWithUser(MembershipRole::Admin);
        portalBookableSetup($tenant, 45);
        $customer = portalCustomer($tenant, '11992108613', 'Cliente Resumo');

        $this->withSession(portalSession($tenant, $customer))
            ->get(route('portal.appointments.create', $tenant->slug))
            ->assertOk()
            ->assertSee('Cliente Resumo')
            ->assertSee('data-summary-duration', false)
            ->assertSee('data-summary-price', false)
            ->assertSee('Confirmar agendamento');
    });
});

describe('configuração do portal no painel', function () {
    it('permite ao admin consultar e salvar as preferências do portal', function () {
        [$tenant, $admin] = tenantWithUser(MembershipRole::Admin);

        $this->withSession(['current_tenant_id' => (string) $tenant->getKey()])
            ->actingAs($admin)
            ->get(route('app.settings.portal'))
            ->assertOk()
            ->assertSee('Portal do Cliente');

        $this->withSession(['current_tenant_id' => (string) $tenant->getKey()])
            ->actingAs($admin)
            ->put(route('app.settings.portal.update'), [
                'enabled' => '1',
                'otp_enabled' => '1',
                'allow_barber_choice' => '0',
                'whatsapp_notifications' => '1',
                'allow_new_customer_registration' => '0',
                'min_advance_minutes' => 90,
                'min_cancel_hours' => 6,
            ])
            ->assertRedirect(route('app.settings.portal'));

        actingInTenant($tenant);
        $settings = $tenant->refresh()->portalSettings();
        actingWithoutTenant();

        expect($settings['enabled'])->toBeTrue()
            ->and($settings['otp_enabled'])->toBeTrue()
            ->and($settings['allow_barber_choice'])->toBeFalse()
            ->and($settings['whatsapp_notifications'])->toBeTrue()
            ->and($settings['allow_new_customer_registration'])->toBeFalse()
            ->and($settings['min_advance_minutes'])->toBe(90)
            ->and($settings['min_cancel_hours'])->toBe(6);
    });
});
