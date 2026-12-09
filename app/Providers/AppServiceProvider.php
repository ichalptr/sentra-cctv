<?php

namespace App\Providers;

use App\Support\RetryableDatabaseCache;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Cache::extend('database', function (Application $app, array $config) {
            $connection = $config['connection'] ?? null;
            $store = new RetryableDatabaseCache(
                $app['db']->connection($connection),
                $config['table'],
                $config['prefix'] ?? $app['config']['cache.prefix'],
                $config['lock_table'] ?? 'cache_locks',
                $config['lock_lottery'] ?? [2, 100],
                $config['lock_timeout'] ?? 86400,
                $app['config']['cache.serializable_classes'] ?? null,
            );
            $store->setLockConnection($app['db']->connection($config['lock_connection'] ?? $connection));

            return $app['cache']->repository($store, $config);
        });
    }
}
