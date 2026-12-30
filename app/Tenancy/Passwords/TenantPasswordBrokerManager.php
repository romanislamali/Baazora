<?php

namespace App\Tenancy\Passwords;

use Illuminate\Auth\Passwords\PasswordBrokerManager;

class TenantPasswordBrokerManager extends PasswordBrokerManager
{
    protected function createTokenRepository(array $config): TenantTokenRepository
    {
        return new TenantTokenRepository(
            $this->app['db']->connection($config['connection'] ?? null),
            $this->app['hash'],
            $config['table'],
            $this->app['config']['app.key'],
            $config['expire'] * 60,
            $config['throttle'],
        );
    }
}
