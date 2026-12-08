<?php

namespace App\Application\Payments;

use App\Application\Shared\DatabaseLock;
use App\Application\Shared\Tenancy\TenantContext;

final class IdempotencyKeyLock
{
    public static function acquire(string $operation, string $key): string
    {
        $tenantId = app(TenantContext::class)->id() ?? '0';

        return DatabaseLock::acquire('idempotency:'.$tenantId.':'.$operation.':'.$key);
    }

    public static function release(string $lockKey): void
    {
        DatabaseLock::release($lockKey);
    }
}
