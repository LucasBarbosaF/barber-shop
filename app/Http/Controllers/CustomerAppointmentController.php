<?php

namespace App\Http\Controllers;

use App\Application\Portal\Services\AppointmentAvailabilityService;
use App\Application\Portal\Services\AppointmentBookingService;
use App\Application\Portal\Services\AppointmentCancellationService;
use App\Application\Portal\Services\CustomerPortalService;
use App\Domain\Agenda\Enums\AppointmentStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Models\Appointment;
use App\Models\Barber;
use App\Models\Customer;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerAppointmentController extends Controller
{
    public function create(
        Request $request,
        CustomerPortalService $portal,
    ): View|RedirectResponse {
        $tenant = $this->tenant($request);
        $customer = $this->customer($portal);

        $barbers = Barber::query()
            ->where('is_active', true)
            ->whereNotNull('user_id')
            ->whereHas('businessHours')
            ->with([
                'services' => fn ($query) => $query
                    ->where('services.is_active', true)
                    ->select('services.id', 'services.name'),
                'businessHours',
            ])
            ->orderBy('name')
            ->get(['id', 'name', 'bio']);

        $serviceIds = $barbers
            ->flatMap(fn (Barber $barber) => $barber->services->pluck('id'))
            ->unique()
            ->values();

        $services = Service::query()
            ->where('is_active', true)
            ->whereIn('id', $serviceIds)
            ->orderBy('name')
            ->get(['id', 'name', 'description', 'duration_minutes', 'price']);

        $reschedule = null;
        if ($request->filled('reagendar')) {
            $reschedule = Appointment::query()
                ->with(['barber', 'service'])
                ->whereKey($request->query('reagendar'))
                ->where('customer_id', $customer->getKey())
                ->firstOrFail();

            if (! in_array($reschedule->status->value, [
                AppointmentStatus::Pending->value,
                AppointmentStatus::Confirmed->value,
            ], true) || $reschedule->starts_at->lessThanOrEqualTo(now(config('app.timezone')))) {
                return redirect()
                    ->route('portal.dashboard', $tenant->slug)
                    ->with('portal_error', 'Este agendamento não pode mais ser remarcado.');
            }
        }

        $weekdays = $barbers
            ->flatMap(fn (Barber $barber) => $barber->businessHours->pluck('weekday'))
            ->map(fn ($weekday): int => (int) $weekday)
            ->unique()
            ->values()
            ->all();

        $today = CarbonImmutable::now(config('app.timezone'))->startOfDay();

        $calendarDays = [];
        for ($offset = 0; $offset < 45; $offset++) {
            $day = $today->addDays($offset);
            $calendarDays[] = [
                'date' => $day->format('Y-m-d'),
                'weekday' => $day->dayOfWeek,
                'available' => in_array($day->dayOfWeek, $weekdays, true),
            ];
        }

        $portalData = [
            'settings' => [
                'allow_barber_choice' => $tenant->portalAllowsBarberChoice(),
                'min_advance_minutes' => $tenant->portalMinAdvanceMinutes(),
            ],
            'services' => $services->map(fn (Service $service): array => [
                'id' => (int) $service->getKey(),
                'name' => $service->name,
                'description' => $service->description,
                'duration_minutes' => (int) $service->duration_minutes,
                'price' => (float) $service->price,
                'price_label' => 'R$ '.number_format((float) $service->price, 2, ',', '.'),
            ])->values(),
            'barbers' => $barbers->map(fn (Barber $barber): array => [
                'id' => (int) $barber->getKey(),
                'name' => $barber->name,
                'bio' => $barber->bio,
                'service_ids' => $barber->services->pluck('id')->map(fn ($id): int => (int) $id)->values()->all(),
            ])->values(),
            'calendar_days' => $calendarDays,
            'urls' => [
                'availability' => route('portal.availability', $tenant->slug),
                'store' => route('portal.appointments.store', $tenant->slug),
                'dashboard' => route('portal.dashboard', $tenant->slug),
                'reschedule' => $reschedule !== null
                    ? route('portal.appointments.reschedule', [
                        'tenant' => $tenant->slug,
                        'appointment' => $reschedule->getKey(),
                    ])
                    : null,
            ],
            'reschedule' => $reschedule !== null
                ? [
                    'id' => (int) $reschedule->getKey(),
                    'service_id' => (int) $reschedule->service_id,
                    'barber_id' => $reschedule->barber_id !== null ? (int) $reschedule->barber_id : null,
                    'date' => $reschedule->starts_at->setTimezone(config('app.timezone'))->format('Y-m-d'),
                    'time' => $reschedule->starts_at->setTimezone(config('app.timezone'))->format('H:i'),
                ]
                : null,
        ];

        /*
         * Três formatos do mesmo wizard: página inteira (padrão), fragmento
         * para o modal (`modal=1`) e fragmento para o funil público de uma
         * página (`inline=1`) — este último mantém o cabeçalho da etapa, sem o
         * link de "voltar para os agendamentos", porque o voltar ali é a
         * identificação do funil.
         */
        $isModal = $request->boolean('modal');
        $isInline = $request->boolean('inline');
        $isFragment = $isModal || $isInline;

        return view($isFragment ? 'portal._book' : 'portal.book', [
            'tenant' => $tenant,
            'customer' => $customer,
            'services' => $services,
            'barbers' => $barbers,
            'reschedule' => $reschedule,
            'portalData' => $portalData,
            'isModal' => $isModal,
            'isInline' => $isInline,
        ]);
    }

    public function index(
        Request $request,
        CustomerPortalService $portal,
    ): JsonResponse {
        $customer = $this->customer($portal);

        return response()->json([
            'data' => $portal->appointments($customer)
                ->map(fn (Appointment $appointment): array => $this->appointmentPayload($appointment))
                ->values(),
        ]);
    }

    public function show(
        Request $request,
        CustomerPortalService $portal,
    ): JsonResponse {
        return response()->json([
            'data' => $this->appointmentPayload(
                $this->ownedAppointment($portal, (string) $request->route('appointment')),
            ),
        ]);
    }

    public function services(
        Request $request,
        CustomerPortalService $portal,
    ): JsonResponse {
        $this->customer($portal);

        $services = Service::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'description', 'duration_minutes', 'price']);

        return response()->json([
            'data' => $services->map(fn (Service $service): array => [
                'id' => (int) $service->getKey(),
                'name' => $service->name,
                'description' => $service->description,
                'duration_minutes' => (int) $service->duration_minutes,
                'price' => (float) $service->price,
            ])->values(),
        ]);
    }

    public function barbers(
        Request $request,
        CustomerPortalService $portal,
    ): JsonResponse {
        $this->customer($portal);

        $barbers = Barber::query()
            ->where('is_active', true)
            ->whereNotNull('user_id')
            ->with(['services' => fn ($query) => $query
                ->where('services.is_active', true)
                ->select('services.id')])
            ->orderBy('name')
            ->get(['id', 'name', 'bio']);

        return response()->json([
            'data' => $barbers->map(fn (Barber $barber): array => [
                'id' => (int) $barber->getKey(),
                'name' => $barber->name,
                'bio' => $barber->bio,
                'service_ids' => $barber->services->pluck('id')->map(fn ($id): int => (int) $id)->values()->all(),
            ])->values(),
        ]);
    }

    public function availability(
        Request $request,
        CustomerPortalService $portal,
        AppointmentAvailabilityService $availability,
    ): JsonResponse {
        $tenant = $this->tenant($request);
        $this->customer($portal);

        $attributes = $request->validate([
            'service_id' => ['required', 'integer', 'min:1'],
            'date' => ['required', 'date_format:Y-m-d'],
            'barber_id' => ['nullable', 'integer', 'min:1'],
            'exclude_appointment_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $excludeAppointmentId = null;
        if (! empty($attributes['exclude_appointment_id'])) {
            $excludeAppointmentId = (int) $this->ownedAppointment(
                $portal,
                (string) $attributes['exclude_appointment_id'],
            )->getKey();
        }

        $result = $availability->handle([
            'tenant' => $tenant,
            'service_id' => (int) $attributes['service_id'],
            'date' => $attributes['date'],
            'barber_id' => isset($attributes['barber_id']) ? (int) $attributes['barber_id'] : null,
            'exclude_appointment_id' => $excludeAppointmentId,
        ]);

        return response()->json(['data' => $result['slots']]);
    }

    public function store(
        Request $request,
        CustomerPortalService $portal,
        AppointmentBookingService $booking,
    ): JsonResponse|RedirectResponse {
        $tenant = $this->tenant($request);
        $customer = $this->customer($portal);

        $attributes = $request->validate([
            'service_id' => ['required', 'integer', 'min:1'],
            'barber_id' => ['nullable', 'integer', 'min:1'],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
        ]);

        $result = $booking->book([
            'tenant' => $tenant,
            'customer' => $customer,
            'service_id' => (int) $attributes['service_id'],
            'barber_id' => isset($attributes['barber_id']) ? (int) $attributes['barber_id'] : null,
            'date' => $attributes['date'],
            'time' => $attributes['time'],
        ]);

        $appointment = $result['appointment'];

        if ($request->expectsJson()) {
            return response()->json([
                'data' => $this->appointmentPayload($appointment),
                'message' => 'Agendamento confirmado com sucesso.',
                'redirect' => route('portal.dashboard', $tenant->slug),
            ], 201);
        }

        return redirect()
            ->route('portal.dashboard', $tenant->slug)
            ->with('portal_status', sprintf(
                'Agendamento confirmado para %s às %s.',
                $appointment->starts_at->setTimezone(config('app.timezone'))->format('d/m/Y'),
                $appointment->starts_at->setTimezone(config('app.timezone'))->format('H:i'),
            ));
    }

    public function cancel(
        Request $request,
        CustomerPortalService $portal,
        AppointmentCancellationService $cancellation,
    ): JsonResponse|RedirectResponse {
        $tenant = $this->tenant($request);
        $customer = $this->customer($portal);

        $owned = $this->ownedAppointment($portal, (string) $request->route('appointment'));

        $attributes = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $result = $cancellation->cancel([
            'tenant' => $tenant,
            'customer' => $customer,
            'appointment_id' => (int) $owned->getKey(),
            'reason' => $attributes['reason'] ?? null,
            'origin' => 'portal',
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'data' => $this->appointmentPayload($result['appointment']),
                'message' => 'Agendamento cancelado.',
            ]);
        }

        return redirect()
            ->route('portal.dashboard', $tenant->slug)
            ->with('portal_status', 'Agendamento cancelado.');
    }

    public function reschedule(
        Request $request,
        CustomerPortalService $portal,
        AppointmentBookingService $booking,
    ): JsonResponse|RedirectResponse {
        $tenant = $this->tenant($request);
        $customer = $this->customer($portal);
        $owned = $this->ownedAppointment($portal, (string) $request->route('appointment'));

        $attributes = $request->validate([
            'barber_id' => ['nullable', 'integer', 'min:1'],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
        ]);

        $input = [
            'tenant' => $tenant,
            'customer' => $customer,
            'appointment_id' => (int) $owned->getKey(),
            'date' => $attributes['date'],
            'time' => $attributes['time'],
        ];

        if (array_key_exists('barber_id', $attributes)) {
            $input['barber_id'] = isset($attributes['barber_id'])
                ? (int) $attributes['barber_id']
                : null;
        }

        $result = $booking->reschedule($input);

        if ($request->expectsJson()) {
            return response()->json([
                'data' => $this->appointmentPayload($result['appointment']),
                'message' => 'Agendamento remarcado com sucesso.',
                'redirect' => route('portal.dashboard', $tenant->slug),
            ]);
        }

        return redirect()
            ->route('portal.dashboard', $tenant->slug)
            ->with('portal_status', 'Agendamento remarcado com sucesso.');
    }

    private function ownedAppointment(CustomerPortalService $portal, string $appointmentId): Appointment
    {
        $customer = $this->customer($portal);

        return Appointment::query()
            ->with(['barber', 'service'])
            ->whereKey($appointmentId)
            ->where('customer_id', $customer->getKey())
            ->firstOrFail();
    }

    private function customer(CustomerPortalService $portal): Customer
    {
        $customer = $portal->customer();
        abort_if($customer === null, 401);

        return $customer;
    }

    /**
     * @return array<string, mixed>
     */
    private function appointmentPayload(Appointment $appointment): array
    {
        $timezone = config('app.timezone');
        $startsAt = $appointment->starts_at->setTimezone($timezone);
        $endsAt = $appointment->ends_at->setTimezone($timezone);

        return [
            'id' => (int) $appointment->getKey(),
            'service' => $appointment->service?->name,
            'service_id' => (int) $appointment->service_id,
            'barber' => $appointment->barber?->name,
            'barber_id' => (int) $appointment->barber_id,
            'date' => $startsAt->format('Y-m-d'),
            'date_label' => $startsAt->format('d/m/Y'),
            'time' => $startsAt->format('H:i'),
            'ends_at' => $endsAt->format('H:i'),
            'price' => $appointment->service !== null ? (float) $appointment->service->price : null,
            'status' => $appointment->status->value,
            'status_label' => $appointment->status->label(),
        ];
    }

    private function tenant(Request $request): Tenant
    {
        $tenant = $request->attributes->get('public_booking_tenant');
        abort_unless($tenant instanceof Tenant, 404);

        return $tenant;
    }
}
