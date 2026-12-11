<?php

namespace App\Application\Portal\Services;

use App\Domain\Tenant\Models\Tenant;
use App\Models\Customer;
use Illuminate\Support\Facades\Cache;

/**
 * Código de verificação (OTP) do portal.
 *
 * O código é de uso único, tem prazo curto e número limitado de tentativas. O
 * hash fica no cache — não na sessão nem no banco — porque o ciclo de vida é
 * curto e o valor é efêmero: um `RefreshDatabase` não precisa limpar estado e
 * uma barbearia não precisa de tabela nova para uma feature que ainda pode ser
 * desligada por configuração.
 *
 * Quando `portal_settings.otp_enabled` está desligado, o portal autentica pelo
 * telefone após o rate limit. O fluxo OTP já existe para ser ligado assim que a
 * barbearia tiver canal de WhatsApp/SMS configurado.
 */
final class CustomerOtpService
{
    private const TTL_SECONDS = 600;

    private const MAX_ATTEMPTS = 5;

    public function __construct(private readonly CustomerNotificationService $notifications) {}

    public function enabled(Tenant $tenant): bool
    {
        return $tenant->portalOtpEnabled();
    }

    /**
     * Gera e envia um código. Retorna o código em texto para logs/testes; quem
     * chama nunca deve devolvê-lo ao navegador a menos que o canal esteja
     * desligado em ambiente local (ver controller).
     */
    public function request(Tenant $tenant, Customer $customer): string
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        Cache::put($this->key($tenant, $customer->phone), [
            'hash' => $this->hash($code),
            'attempts' => 0,
            'expires_at' => now()->addSeconds(self::TTL_SECONDS)->getTimestamp(),
        ], self::TTL_SECONDS);

        $this->notifications->sendOtp($tenant, $customer->phone, $code);

        return $code;
    }

    public function verify(Tenant $tenant, string $phone, string $code): bool
    {
        $key = $this->key($tenant, $phone);
        $payload = Cache::get($key);

        if (! is_array($payload)
            || ! isset($payload['hash'], $payload['attempts'], $payload['expires_at'])
            || (int) $payload['expires_at'] < now()->getTimestamp()) {
            Cache::forget($key);

            return false;
        }

        if ((int) $payload['attempts'] >= self::MAX_ATTEMPTS) {
            Cache::forget($key);

            return false;
        }

        $payload['attempts'] = (int) $payload['attempts'] + 1;

        if (! hash_equals((string) $payload['hash'], $this->hash($code))) {
            Cache::put($key, $payload, self::TTL_SECONDS);

            return false;
        }

        Cache::forget($key);

        return true;
    }

    public function clear(Tenant $tenant, string $phone): void
    {
        Cache::forget($this->key($tenant, $phone));
    }

    private function key(Tenant $tenant, string $phone): string
    {
        return 'portal:otp:'.(string) $tenant->getKey().':'.$phone;
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
