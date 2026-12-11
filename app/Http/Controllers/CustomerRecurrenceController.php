<?php

namespace App\Http\Controllers;

use App\Application\Agenda\Actions\ListAvailableSlots;
use App\Application\Portal\Services\CustomerPortalService;
use App\Application\Recurrence\Actions\CreateSubscription;
use App\Application\Recurrence\Actions\ScheduleSubscriptionCut;
use App\Application\Recurrence\RecurrenceQuota;
use App\Domain\Tenant\Models\Tenant;
use App\Models\Barber;
use App\Models\Customer;
use App\Models\RecurrencePlan;
use App\Models\RecurrenceSubscription;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Recorrência dentro do Portal do Cliente.
 *
 * A diferença em relação ao site público é a identidade: aqui a assinatura é
 * resolvida por `public_id` **e** `customer_id` da sessão. O uuid sozinho não
 * vale nada fora do par — quem copiar o link de outra pessoa recebe 404, e o
 * escopo de tenant do model ainda impede atravessar barbearias.
 */
class CustomerRecurrenceController extends Controller
{
    public function __construct(private readonly RecurrenceQuota $quota) {}

    public function index(
        Request $request,
        CustomerPortalService $portal,
    ): View {
        $tenant = $this->tenant($request);
        $customer = $this->customer($portal);

        $subscriptions = RecurrenceSubscription::query()
            ->with([
                'plan:id,name',
                'service:id,name,duration_minutes,price',
                'barber:id,name',
            ])
            ->where('customer_id', $customer->getKey())
            ->orderByDesc('created_at')
            ->get();

        $plans = RecurrencePlan::query()
            ->where('is_active', true)
            ->with('service:id,name,duration_minutes,price')
            ->orderBy('price')
            ->get();

        return view('portal.recurrence.index', [
            'tenant' => $tenant,
            'customer' => $customer,
            'subscriptions' => $subscriptions,
            'plans' => $plans,
            'quota' => $this->quota,
            'today' => CarbonImmutable::now(config('app.timezone')),
        ]);
    }

    public function showPlan(
        Request $request,
        CustomerPortalService $portal,
    ): View {
        $tenant = $this->tenant($request);
        $customer = $this->customer($portal);
        $plan = $this->plan((string) $request->route('plan'));

        return view('portal.recurrence.plan', [
            'tenant' => $tenant,
            'customer' => $customer,
            'plan' => $plan,
            'barbers' => $this->bookableBarbers($plan->service_id),
        ]);
    }

    public function subscribe(
        Request $request,
        CustomerPortalService $portal,
        CreateSubscription $createSubscription,
    ): RedirectResponse {
        $tenant = $this->tenant($request);
        $customer = $this->customer($portal);
        $plan = $this->plan((string) $request->route('plan'));

        $attributes = $request->validate([
            'barber_id' => ['required', 'integer', 'min:1'],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
        ]);

        $result = $createSubscription->execute([
            'plan_id' => (int) $plan->getKey(),
            'starts_at' => $attributes['date'],
            'customer_id' => (int) $customer->getKey(),
            'barber_id' => (int) $attributes['barber_id'],
            'first_appointment_date' => $attributes['date'],
            'first_appointment_time' => $attributes['time'],
        ]);

        return redirect()
            ->route('portal.recurrence.manage', [
                'tenant' => $tenant->slug,
                'subscriptionPublicId' => $result['subscription']->public_id,
            ])
            ->with('portal_status', 'Plano criado! Assim que a barbearia confirmar seu pagamento, seu plano fica ativo.');
    }

    public function manage(
        Request $request,
        CustomerPortalService $portal,
    ): View {
        $tenant = $this->tenant($request);
        $customer = $this->customer($portal);
        $subscription = $this->subscription($customer, (string) $request->route('subscriptionPublicId'));

        $subscription->load([
            'plan:id,name',
            'service:id,name,duration_minutes,price',
            'barber:id,name',
        ]);

        $appointments = $subscription->appointments()
            ->with('barber:id,name')
            ->orderByDesc('starts_at')
            ->limit(12)
            ->get();

        $today = CarbonImmutable::now(config('app.timezone'));

        return view('portal.recurrence.manage', [
            'tenant' => $tenant,
            'customer' => $customer,
            'subscription' => $subscription,
            'appointments' => $appointments,
            'barbers' => $this->bookableBarbers($subscription->service_id),
            'contractMonths' => $subscription->contractMonths(),
            'usedInMonth' => $this->quota->usedInMonth($subscription, $today),
            'remainingInMonth' => $this->quota->remainingInMonth($subscription, $today),
            'usedInTerm' => $this->quota->usedInTerm($subscription),
            'remainingInTerm' => $this->quota->remainingInTerm($subscription),
            'monthLabel' => $today->locale('pt_BR')->isoFormat('MMMM'),
            'canSchedule' => $subscription->isSchedulable(),
        ]);
    }

    public function availability(
        Request $request,
        CustomerPortalService $portal,
        ListAvailableSlots $listAvailableSlots,
    ): JsonResponse {
        $customer = $this->customer($portal);
        $subscription = $this->subscription($customer, (string) $request->route('subscriptionPublicId'));

        $attributes = $request->validate([
            'barber_id' => ['required', 'integer', 'min:1'],
            'date' => ['required', 'date_format:Y-m-d'],
        ]);

        try {
            $date = CarbonImmutable::createFromFormat(
                '!Y-m-d',
                $attributes['date'],
                config('app.timezone'),
            );
        } catch (InvalidFormatException) {
            return response()->json(['data' => [], 'reason' => 'Selecione uma data válida.']);
        }

        try {
            $this->quota->assertCanSchedule($subscription, $date);
        } catch (ValidationException $exception) {
            return response()->json([
                'data' => [],
                'reason' => collect($exception->errors())->flatten()->first(),
            ]);
        }

        $slots = $listAvailableSlots->execute([
            'barber_id' => (int) $attributes['barber_id'],
            'service_id' => (int) $subscription->service_id,
            'date' => $attributes['date'],
        ])['slots'];

        return response()->json(['data' => $slots, 'reason' => null]);
    }

    public function storeCut(
        Request $request,
        CustomerPortalService $portal,
        ScheduleSubscriptionCut $scheduleCut,
    ): RedirectResponse {
        $tenant = $this->tenant($request);
        $customer = $this->customer($portal);
        $subscription = $this->subscription($customer, (string) $request->route('subscriptionPublicId'));

        $attributes = $request->validate([
            'barber_id' => ['required', 'integer', 'min:1'],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
        ]);

        $scheduleCut->execute([
            'subscription' => $subscription,
            'barber_id' => (int) $attributes['barber_id'],
            'date' => $attributes['date'],
            'time' => $attributes['time'],
        ]);

        return redirect()
            ->route('portal.recurrence.manage', [
                'tenant' => $tenant->slug,
                'subscriptionPublicId' => $subscription->public_id,
            ])
            ->with('portal_status', 'Corte agendado!');
    }

    private function plan(string $planId): RecurrencePlan
    {
        abort_unless(ctype_digit($planId), 404);

        $plan = RecurrencePlan::query()->findOrFail($planId);

        abort_unless($plan->is_active, 404);

        return $plan;
    }

    private function subscription(Customer $customer, string $publicId): RecurrenceSubscription
    {
        abort_unless(Str::isUuid($publicId), 404);

        return RecurrenceSubscription::query()
            ->where('public_id', $publicId)
            ->where('customer_id', $customer->getKey())
            ->firstOrFail();
    }

    /**
     * @return Collection<int, Barber>
     */
    private function bookableBarbers(int $serviceId): Collection
    {
        return Barber::query()
            ->where('is_active', true)
            ->whereNotNull('user_id')
            ->whereHas('businessHours')
            ->whereHas('services', function ($query) use ($serviceId): void {
                $query->where('services.id', $serviceId)
                    ->where('services.is_active', true);
            })
            ->orderBy('name')
            ->get(['id', 'name', 'bio']);
    }

    private function customer(CustomerPortalService $portal): Customer
    {
        $customer = $portal->customer();
        abort_if($customer === null, 401);

        return $customer;
    }

    private function tenant(Request $request): Tenant
    {
        $tenant = $request->attributes->get('public_booking_tenant');
        abort_unless($tenant instanceof Tenant, 404);

        return $tenant;
    }
}
