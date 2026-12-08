<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

it('creates users table with expected columns', function () {
    expect(Schema::hasTable('users'))->toBeTrue();
    expect(Schema::hasColumns('users', ['id', 'name', 'email', 'password', 'created_at', 'updated_at']))->toBeTrue();
});

it('runs feature tests on the configured database driver', function () {
    /*
     * O projeto roda em MySQL. O isolamento multi-tenant é da aplicação
     * (`TenantScope`/`Policy`); o MySQL não tem Row Level Security, então as
     * migrations de RLS viram no-op nesse driver.
     */
    expect(config('database.default'))->toBe('mysql');
    expect(DB::connection()->getDriverName())->toBe('mysql');
});

it('has queue jobs table for async work', function () {
    expect(Schema::hasTable('jobs'))->toBeTrue();
});

it('has cache table for rate limiting and sessions', function () {
    expect(Schema::hasTable('cache'))->toBeTrue();
});
