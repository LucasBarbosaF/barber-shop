<?php

namespace App\Http\Middleware;

use App\Domain\Tenant\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Portal desligado pela barbearia responde 404, como uma URL que não existe.
 *
 * 404 e não 403 de propósito: a existência do portal é configuração interna da
 * barbearia, e uma resposta "proibido" confirmaria que aquele slug tem um
 * portal desativado — informação que não ajuda o cliente e enumera barbearias.
 */
class EnsureCustomerPortalEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $request->attributes->get('public_booking_tenant');

        abort_unless($tenant instanceof Tenant && $tenant->portalEnabled(), 404);

        return $next($request);
    }
}
