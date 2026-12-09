<?php

namespace App\Support;

use Illuminate\Cache\DatabaseStore;
use PDOException;

class RetryableDatabaseCache extends DatabaseStore
{
    protected function incrementOrDecrement($key, $value, \Closure $callback)
    {
        if ($this->connection->getDriverName() !== 'sqlite') {
            return parent::incrementOrDecrement($key, $value, $callback);
        }

        // A deferred SQLite transaction can fail immediately when upgrading a read to a write.
        return retry(
            7,
            fn () => parent::incrementOrDecrement($key, $value, $callback),
            fn (int $attempt): int => 15 * 2 ** ($attempt - 1) + random_int(0, 20),
            fn (\Throwable $error): bool => $error instanceof PDOException
                && in_array(((int) ($error->errorInfo[1] ?? 0)) & 255, [5, 6], true),
        );
    }
}
