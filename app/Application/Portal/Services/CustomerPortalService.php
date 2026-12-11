<?php

namespace App\Application\Portal\Services;

use App\Application\Shared\Tenancy\TenantContext;
use App\Application\WhatsApp\Support\WhatsAppPhone;
use App\Domain\Agenda\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Customer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Sessão e leituras do Portal do Cliente.
 *
 * O portal não usa o guard `web`: clientes não são `User` e não têm senha. A
 * identidade vive numa chave de sessão própria, sempre amarrada ao tenant que
 * resolveu a rota. Isso é o que impede um cookie de uma barbearia de abrir o
 * painel de outra — o id do cliente, sozinho, não vale nada fora do tenant.
 */
final class CustomerPortalService
{
    public const SESSION_KEY = 'customer_portal';

    public function __construct(private readonly TenantContext $tenantContext) {}

    public function authenticate(Customer $customer, string $tenantId): void
    {
        session()->regenerate();

        session([self::SESSION_KEY => [
            'tenant_id' => (string) $tenantId,
            'customer_id' => (int) $customer->getKey(),
            'authenticated_at' => now()->toIso8601String(),
        ]]);
    }

    public function logout(): void
    {
        session()->forget(self::SESSION_KEY);
        session()->regenerate();
    }

    public function isAuthenticated(): bool
    {
        $session = $this->session();

        return $session !== null
            && $this->tenantContext->id() !== null
            && $session['tenant_id'] === $this->tenantContext->id();
    }

    public function customer(): ?Customer
    {
        if (! $this->isAuthenticated()) {
            return null;
        }

        $session = $this->session();

        return Customer::query()
            ->whereKey($session['customer_id'])
            ->first();
    }

    /**
     * @return array{tenant_id: string, customer_id: int, authenticated_at: string}|null
     */
    private function session(): ?array
    {
        $session = session(self::SESSION_KEY);

        if (! is_array($session)
            || ! isset($session['tenant_id'], $session['customer_id'], $session['authenticated_at'])) {
            return null;
        }

        return [
            'tenant_id' => (string) $session['tenant_id'],
            'customer_id' => (int) $session['customer_id'],
            'authenticated_at' => (string) $session['authenticated_at'],
        ];
    }

    /**
     * Normaliza para o formato nacional guardado em `customers.phone`.
     *
     * Aceita "(11) 99210-8613", "11992108613" e "5511992108613" e devolve
     * "11992108613". Números fora do formato brasileiro de 10/11 dígitos
     * retornam null — não são uma identidade válida.
     */
    public function normalizePhone(string $raw): ?string
    {
        return WhatsAppPhone::national($raw);
    }

    public function findCustomerByPhone(string $phone): ?Customer
    {
        return Customer::query()
            ->where('phone', $phone)
            ->first();
    }

    /**
     * Agregados da tela inicial do cliente.
     *
     * "Futuro" é o que ainda não terminou e continua reservando a agenda
     * (pending/confirmed/arrived/in_service). "Histórico" é o que já terminou
     * ou foi encerrado, independentemente de a data ser passada: um
     * cancelamento feito hoje para semana que vem também é histórico.
     *
     * @return array{
     *     upcoming: Collection<int, Appointment>,
     *     history: Collection<int, Appointment>,
     *     next: Appointment|null,
     *     upcoming_count: int
     * }
     */
    public function dashboard(Customer $customer): array
    {
        $now = CarbonImmutable::now(config('app.timezone'));

        $appointments = Appointment::query()
            ->with(['barber', 'service'])
            ->where('customer_id', $customer->getKey())
            ->orderBy('starts_at')
            ->get();

        $upcoming = $appointments
            ->filter(fn (Appointment $appointment): bool => in_array($appointment->status->value, AppointmentStatus::blockingValues(), true)
                && $appointment->ends_at->greaterThanOrEqualTo($now))
            ->values();

        $history = $appointments
            ->reject(fn (Appointment $appointment): bool => $upcoming->contains('id', $appointment->getKey()))
            ->sortByDesc('starts_at')
            ->values();

        return [
            'upcoming' => $upcoming,
            'history' => $history,
            'next' => $upcoming->first(),
            'upcoming_count' => $upcoming->count(),
        ];
    }

    /**
     * @return Collection<int, Appointment>
     */
    public function appointments(Customer $customer): Collection
    {
        return Appointment::query()
            ->with(['barber', 'service'])
            ->where('customer_id', $customer->getKey())
            ->orderByDesc('starts_at')
            ->get();
    }
}
