<?php

namespace App\Http\Middleware;

use App\Application\Portal\Services\CustomerPortalService;
use App\Domain\Tenant\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exige uma sessão de cliente válida para o tenant da rota.
 *
 * O portal não autentica via guard `web`, então a checagem vem aqui: a sessão
 * precisa existir, pertencer ao mesmo tenant que o middleware anterior resolveu
 * e apontar para um cliente que ainda existe (pode ter sido removido). Sem isso
 * um id de sessão antigo continuaria lendo agendamentos.
 */
class EnsureCustomerPortalSession
{
    public function __construct(private readonly CustomerPortalService $portal) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $request->attributes->get('public_booking_tenant');
        abort_unless($tenant instanceof Tenant, 404);

        if (! $this->portal->isAuthenticated() || $this->portal->customer() === null) {
            $this->portal->logout();

            if ($request->expectsJson()) {
                abort(401, 'Sua sessão expirou. Consulte seu telefone novamente.');
            }

            return redirect()
                ->route('portal.show', $tenant->slug)
                ->with('portal_error', 'Sua sessão expirou. Informe seu telefone para consultar seus agendamentos.');
        }

        return $next($request);
    }
}
