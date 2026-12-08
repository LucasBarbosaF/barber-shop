<?php

namespace App\Application\Shared;

use Illuminate\Support\Facades\DB;

/**
 * Serialização de operações por nome, independente do banco.
 *
 * No PostgreSQL usa advisory lock de transação (`pg_advisory_xact_lock`), que
 * é liberado automaticamente no COMMIT/ROLLBACK. No MySQL usa `GET_LOCK`, que
 * precisa ser liberado explicitamente com `RELEASE_LOCK` — por isso os pontos
 * de uso guardam a chave devolvida por `acquire()` e chamam `release()` num
 * `finally`.
 */
final class DatabaseLock
{
    public static function acquire(string $name): string
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::selectOne('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$name]);

            return $name;
        }

        $lockKey = substr(sha1($name), 0, 64);
        DB::selectOne('SELECT GET_LOCK(?, 10)', [$lockKey]);

        return $lockKey;
    }

    public static function release(string $lockKey): void
    {
        if (DB::getDriverName() === 'pgsql') {
            return;
        }

        DB::selectOne('SELECT RELEASE_LOCK(?)', [$lockKey]);
    }
}
