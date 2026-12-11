<?php

namespace App\Http\Controllers;

use App\Application\Portal\Services\CustomerPortalService;
use App\Domain\Recurrence\Enums\SubscriptionStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Models\RecurrenceSubscription;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerPortalController extends Controller
{
    public function show(
        Request $request,
        CustomerPortalService $portal,
    ): View|RedirectResponse {
        $tenant = $this->tenant($request);

        if ($portal->isAuthenticated() && $portal->customer() !== null) {
            return redirect()->route('portal.dashboard', $tenant->slug);
        }

        return view('portal.access', [
            'tenant' => $tenant,
            'allowRegistration' => $tenant->portalAllowsNewCustomerRegistration(),
            'mode' => 'login',
        ]);
    }

    public function dashboard(
        Request $request,
        CustomerPortalService $portal,
    ): View {
        $tenant = $this->tenant($request);
        $customer = $portal->customer();
        abort_if($customer === null, 401);

        $subscriptions = RecurrenceSubscription::query()
            ->with('plan:id,name')
            ->where('customer_id', $customer->getKey())
            ->orderByDesc('created_at')
            ->get();

        return view('portal.dashboard', [
            'tenant' => $tenant,
            'customer' => $customer,
            'dashboard' => $portal->dashboard($customer),
            'recurrence' => [
                'total' => $subscriptions->count(),
                'active' => $subscriptions->filter(
                    fn (RecurrenceSubscription $subscription): bool => $subscription->status === SubscriptionStatus::Active
                )->count(),
                'pending' => $subscriptions->filter(
                    fn (RecurrenceSubscription $subscription): bool => $subscription->status === SubscriptionStatus::PendingPayment
                )->count(),
                'latest' => $subscriptions->first(),
            ],
        ]);
    }

    public function logout(
        Request $request,
        CustomerPortalService $portal,
    ): RedirectResponse {
        $portal->logout();

        return redirect()
            ->route('portal.show', $this->tenant($request)->slug)
            ->with('portal_status', 'Você saiu do portal com segurança.');
    }

    private function tenant(Request $request): Tenant
    {
        $tenant = $request->attributes->get('public_booking_tenant');
        abort_unless($tenant instanceof Tenant, 404);

        return $tenant;
    }
}
