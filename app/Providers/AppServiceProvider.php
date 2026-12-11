<?php

namespace App\Providers;

use App\Application\Barbers\Contracts\BarberRepository;
use App\Application\Contracts\WhatsAppGateway;
use App\Application\Customers\Contracts\CustomerRepository;
use App\Application\Recurrence\Contracts\RecurrencePlanRepository;
use App\Application\Recurrence\Contracts\RecurrenceSubscriptionRepository;
use App\Application\Services\Contracts\ServiceRepository;
use App\Application\Shared\Tenancy\TenantContext;
use App\Domain\Tenant\Models\Membership;
use App\Domain\Tenant\Models\Tenant;
use App\Http\Responses\LoginResponse;
use App\Infrastructure\Barbers\Persistence\EloquentBarberRepository;
use App\Infrastructure\Customers\Persistence\EloquentCustomerRepository;
use App\Infrastructure\Recurrence\Persistence\EloquentRecurrencePlanRepository;
use App\Infrastructure\Recurrence\Persistence\EloquentSubscriptionRepository;
use App\Infrastructure\Services\Persistence\EloquentServiceRepository;
use App\Infrastructure\Shared\Persistence\TenantScope;
use App\Infrastructure\Shared\Tenancy\SessionTenantContext;
use App\Infrastructure\WhatsApp\MetaCloudApiGateway;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(TenantContext::class, SessionTenantContext::class);
        $this->app->bind(BarberRepository::class, EloquentBarberRepository::class);
        $this->app->bind(CustomerRepository::class, EloquentCustomerRepository::class);
        $this->app->bind(ServiceRepository::class, EloquentServiceRepository::class);
        $this->app->bind(RecurrencePlanRepository::class, EloquentRecurrencePlanRepository::class);
        $this->app->bind(RecurrenceSubscriptionRepository::class, EloquentSubscriptionRepository::class);
        $this->app->bind(WhatsAppGateway::class, MetaCloudApiGateway::class);

        // Usuários com senha provisória vão direto para a troca obrigatória.
        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        /*
         * `Membership` vive em `App\Domain` e não pode estender `TenantScopedModel`
         * (a regra do `BoundariesTest` proíbe `App\Domain` de depender de
         * `App\Infrastructure`). No PostgreSQL quem escondia o vínculo de outra
         * barbearia era o RLS; no MySQL não há RLS, então o route model binding
         * precisa aplicar o mesmo filtro explicitamente.
         *
         * `ResolveTenant` roda antes de `SubstituteBindings` (ver `bootstrap/app.php`),
         * então o `TenantContext` já está preenchido quando este bind consulta o
         * banco. `firstOrFail()` preserva o contrato: id de outra barbearia
         * responde 404, igual a um id inexistente.
         */
        Route::bind('membership', function (string $value): Membership {
            return TenantScope::for(Membership::query())->whereKey($value)->firstOrFail();
        });

        if (env('APP_ENV', 'local') === 'production'
        || env('APP_ENV', 'local') === 'develop') {
            URL::forceScheme('https');
        }
        // O painel é AdminLTE/Bootstrap; a paginação padrão do Laravel renderiza
        // classes Tailwind e sairia fora do card em que os links são exibidos.
        Paginator::useBootstrapFive();

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        /*
         * O login do portal não tem senha: o telefone é a chave pública. Sem
         * limite, um script varre números e descobre quais têm cadastro. O
         * limite é duplo — por IP (a origem) e por telefone (o alvo) — porque
         * só o primeiro é contornado com proxies e só o segundo não protege
         * contra varredura de vários números no mesmo IP.
         */
        RateLimiter::for('portal-auth', function (Request $request) {
            $phone = preg_replace('/\D+/', '', (string) $request->input('phone')) ?? '';

            return [
                Limit::perMinute(10)->by('ip:'.$request->ip()),
                Limit::perMinute(5)->by('phone:'.$phone),
            ];
        });

        View::composer('*', function ($view): void {
            $request = request();
            if (! $request->attributes->has('current_barbershop_branding')) {
                $publicTenant = $request->attributes->get('public_booking_tenant');
                $tenantId = app(TenantContext::class)->id();
                $tenant = $publicTenant instanceof Tenant
                    ? $publicTenant
                    : ($tenantId === null ? null : Tenant::query()->find($tenantId));
                $request->attributes->set('current_barbershop_branding', $tenant);
            }

            $view->with('currentBarbershop', $request->attributes->get('current_barbershop_branding'));
        });
    }
}
