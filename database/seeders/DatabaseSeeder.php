<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Two local stores sharing an owner email, to make isolation easy to check by hand. */
    public function run(TenantContext $context): void
    {
        foreach (['demo' => 'Demo Store', 'second' => 'Second Store'] as $subdomain => $name) {
            $tenant = Tenant::factory()->create(compact('subdomain', 'name'));

            $context->run($tenant, fn () => User::factory()->create([
                'name' => "{$name} Owner",
                'email' => 'owner@example.com',
                'role' => UserRole::Owner,
            ]));
        }
    }
}
