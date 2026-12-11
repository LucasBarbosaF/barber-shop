<?php

use App\Application\Recurrence\Actions\ActivateSubscription;
use App\Domain\Recurrence\Enums\SubscriptionStatus;
use App\Domain\Tenant\Enums\MembershipRole;
use App\Domain\Tenant\Models\Tenant;
use App\Models\Barber;
use App\Models\BusinessHour;
use App\Models\Customer;
use App\Models\RecurrencePlan;
use App\Models\RecurrenceSubscription;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

beforeEach(function () {
    Http::fake([
        '*/paymentLinks' => Http::response(['url' => 'https://asaas.test/link', 'id' => 'pay_link_test'], 200),
    ]);
});

/**
 * @return array{barber: Barber, service: Service, plan: RecurrencePlan, date: CarbonImmutable}
 */
function portalRecurrenceFixture(Tenant $tenant, array $planAttributes = [], string $suffix = ''): array
{
    actingInTenant($tenant);

    $user = User::factory()->create();
    $barber = Barber::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'name' => 'Barbeiro Recorrente'.$suffix,
        'user_id' => $user->getKey(),
    ]);
    $service = Service::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'name' => 'Corte Recorrente'.$suffix,
        'duration_minutes' => 30,
        'price' => '50.00',
    ]);
    $barber->services()->attach($service->getKey(), ['tenant_id' => $tenant->getKey()]);

    $date = CarbonImmutable::now(config('app.timezone'))->addDay()->startOfDay();

    foreach ([0, 1, 2, 3, 4, 5, 6] as $weekday) {
        BusinessHour::query()->create([
            'tenant_id' => $tenant->getKey(),
            'barber_id' => $barber->getKey(),
            'weekday' => $weekday,
            'opens_at' => '09:00',
            'closes_at' => '12:00',
        ]);
    }

    $plan = RecurrencePlan::factory()->create(array_merge([
        'tenant_id' => $tenant->getKey(),
        'service_id' => $service->getKey(),
        'name' => 'Clube do Portal'.$suffix,
        'duration_months' => 6,
        'sessions_per_month' => 2,
        'max_sessions_per_week' => 2,
        'price' => '180.00',
    ], $planAttributes));

    actingWithoutTenant();

    return compact('barber', 'service', 'plan', 'date');
}

function portalRecurrenceCustomer(Tenant $tenant, string $name = 'Cliente Recorrente'): Customer
{
    actingInTenant($tenant);
    $customer = Customer::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'name' => $name,
        'phone' => '1198765'.random_int(1000, 9999),
    ]);
    actingWithoutTenant();

    return $customer;
}

function portalRecurrenceSession(Tenant $tenant, Customer $customer): array
{
    return [
        'customer_portal' => [
            'tenant_id' => (string) $tenant->getKey(),
            'customer_id' => (int) $customer->getKey(),
            'authenticated_at' => now()->toIso8601String(),
        ],
    ];
}

function portalRecurrenceSubscription(
    Tenant $tenant,
    Customer $customer,
    RecurrencePlan $plan,
    Barber $barber,
    CarbonImmutable $startsAt,
): RecurrenceSubscription {
    actingInTenant($tenant);
    $subscription = RecurrenceSubscription::query()->create([
        'public_id' => (string) Str::uuid(),
        'customer_id' => $customer->getKey(),
        'plan_id' => $plan->getKey(),
        'barber_id' => $barber->getKey(),
        'service_id' => $plan->service_id,
        'plan_name' => $plan->name,
        'price' => $plan->price,
        'duration_months' => $plan->duration_months,
        'sessions_per_month' => $plan->sessions_per_month,
        'max_sessions_per_week' => $plan->max_sessions_per_week,
        'starts_at' => $startsAt->toDateString(),
        'ends_at' => $startsAt->addMonths($plan->duration_months)->toDateString(),
        'status' => SubscriptionStatus::PendingPayment,
    ]);
    actingWithoutTenant();

    return $subscription;
}

describe('recorrência no portal do cliente', function () {
    it('mostra o catálogo e assina usando o cliente logado', function () {
        [$tenant] = tenantWithUser(MembershipRole::Admin);
        $fixture = portalRecurrenceFixture($tenant);
        $customer = portalRecurrenceCustomer($tenant);
        $session = portalRecurrenceSession($tenant, $customer);

        $this->withSession($session)
            ->get(route('portal.recurrence.index', $tenant->slug))
            ->assertOk()
            ->assertSee('Clube do Portal')
            ->assertSee('Assinar plano');

        $response = $this->withSession($session)->post(
            route('portal.recurrence.plans.subscribe', [
                'tenant' => $tenant->slug,
                'plan' => $fixture['plan']->getKey(),
            ]),
            [
                'barber_id' => $fixture['barber']->getKey(),
                'date' => $fixture['date']->toDateString(),
                'time' => '09:00',
            ],
        );

        actingInTenant($tenant);
        $subscription = RecurrenceSubscription::query()->firstOrFail();
        actingWithoutTenant();

        $response->assertRedirect(route('portal.recurrence.manage', [
            'tenant' => $tenant->slug,
            'subscriptionPublicId' => $subscription->public_id,
        ]));

        expect($subscription->customer_id)->toBe($customer->getKey())
            ->and($subscription->status)->toBe(SubscriptionStatus::PendingPayment)
            ->and($subscription->appointments()->count())->toBe(1);

        $this->withSession($session)
            ->get(route('portal.recurrence.manage', [
                'tenant' => $tenant->slug,
                'subscriptionPublicId' => $subscription->public_id,
            ]))
            ->assertOk()
            ->assertSee('Aguardando pagamento')
            ->assertSee('Clube do Portal')
            ->assertDontSee('Agendar corte');

        $this->withSession($session)
            ->getJson(route('portal.recurrence.availability', [
                'tenant' => $tenant->slug,
                'subscriptionPublicId' => $subscription->public_id,
            ]).'?'.http_build_query([
                'barber_id' => $fixture['barber']->getKey(),
                'date' => $fixture['date']->toDateString(),
            ]))
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('reason', 'Aguarde a barbearia confirmar o pagamento do plano para agendar novos cortes.');
    });

    it('libera horários e agenda o próximo corte depois da ativação', function () {
        [$tenant] = tenantWithUser(MembershipRole::Admin);
        $fixture = portalRecurrenceFixture($tenant);
        $customer = portalRecurrenceCustomer($tenant);
        $subscription = portalRecurrenceSubscription($tenant, $customer, $fixture['plan'], $fixture['barber'], $fixture['date']);

        actingInTenant($tenant);
        app(ActivateSubscription::class)->execute([
            'subscription' => $subscription,
            'amount' => (string) $subscription->price,
            'method' => 'pix',
        ]);
        actingWithoutTenant();

        $session = portalRecurrenceSession($tenant, $customer);

        $this->withSession($session)
            ->getJson(route('portal.recurrence.availability', [
                'tenant' => $tenant->slug,
                'subscriptionPublicId' => $subscription->public_id,
            ]).'?'.http_build_query([
                'barber_id' => $fixture['barber']->getKey(),
                'date' => $fixture['date']->toDateString(),
            ]))
            ->assertOk()
            ->assertJsonPath('reason', null)
            ->assertJsonPath('data.0', '09:00');

        $this->withSession($session)
            ->post(route('portal.recurrence.cuts.store', [
                'tenant' => $tenant->slug,
                'subscriptionPublicId' => $subscription->public_id,
            ]), [
                'barber_id' => $fixture['barber']->getKey(),
                'date' => $fixture['date']->toDateString(),
                'time' => '10:00',
            ])
            ->assertRedirect(route('portal.recurrence.manage', [
                'tenant' => $tenant->slug,
                'subscriptionPublicId' => $subscription->public_id,
            ]));

        actingInTenant($tenant);
        expect($subscription->refresh()->appointments()->count())->toBe(1);
        actingWithoutTenant();
    });

    it('não abre assinatura de outro cliente nem pela url pública', function () {
        [$tenant] = tenantWithUser(MembershipRole::Admin);
        $fixture = portalRecurrenceFixture($tenant);
        $owner = portalRecurrenceCustomer($tenant, 'Dono do Plano');
        $intruder = portalRecurrenceCustomer($tenant, 'Outro Cliente');
        $subscription = portalRecurrenceSubscription($tenant, $owner, $fixture['plan'], $fixture['barber'], $fixture['date']);

        $session = portalRecurrenceSession($tenant, $intruder);

        $this->withSession($session)
            ->get(route('portal.recurrence.manage', [
                'tenant' => $tenant->slug,
                'subscriptionPublicId' => $subscription->public_id,
            ]))
            ->assertNotFound();

        $this->withSession($session)
            ->getJson(route('portal.recurrence.availability', [
                'tenant' => $tenant->slug,
                'subscriptionPublicId' => $subscription->public_id,
            ]).'?'.http_build_query([
                'barber_id' => $fixture['barber']->getKey(),
                'date' => $fixture['date']->toDateString(),
            ]))
            ->assertNotFound();

        $this->withSession($session)
            ->post(route('portal.recurrence.cuts.store', [
                'tenant' => $tenant->slug,
                'subscriptionPublicId' => $subscription->public_id,
            ]), [
                'barber_id' => $fixture['barber']->getKey(),
                'date' => $fixture['date']->toDateString(),
                'time' => '10:00',
            ])
            ->assertNotFound();
    });

    it('entrega o formulário de agendamento como partial quando pedido pelo modal', function () {
        [$tenant] = tenantWithUser(MembershipRole::Admin);
        $fixture = portalRecurrenceFixture($tenant);
        $customer = portalRecurrenceCustomer($tenant);
        $session = portalRecurrenceSession($tenant, $customer);

        $this->withSession($session)
            ->get(route('portal.appointments.create', $tenant->slug).'?modal=1')
            ->assertOk()
            ->assertSee('data-portal-config', false)
            ->assertSee('data-portal-services', false)
            ->assertDontSee('portal-shell', false);

        $this->withSession($session)
            ->get(route('portal.appointments.create', $tenant->slug))
            ->assertOk()
            ->assertSee('portal-shell', false)
            ->assertSee('data-portal-config', false);
    });
});
