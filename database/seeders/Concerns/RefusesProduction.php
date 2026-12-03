<?php

namespace Database\Seeders\Concerns;

use RuntimeException;

/**
 * For seeders that create dummy accounts, OAuth secrets or sample people.
 */
trait RefusesProduction
{
    protected function refuseInProduction(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException(static::class.' creates local dummy data (known passwords and client secrets) and refuses to run in production. Seed individual classes instead, e.g. db:seed --class=RolesAndPermissionsSeeder --force.');
        }
    }
}
