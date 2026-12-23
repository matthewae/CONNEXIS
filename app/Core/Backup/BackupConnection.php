<?php

namespace App\Core\Backup;

use Illuminate\Database\Connection;
use Illuminate\Database\Connectors\ConnectionFactory;
use Illuminate\Support\Facades\DB;
use PDO;

/**
 * Opens a second connection for reading or restoring a backup. The time zone, the snapshot, and
 * unbuffered reading would otherwise change the connection that the rest of the application uses.
 */
final class BackupConnection
{
    /**
     * @param  ?string  $database  another database on the same server, or the one in use
     */
    public static function open(?string $database = null): Connection
    {
        $config = DB::connection()->getConfig();

        if (! self::isMySql($config['driver'])) {
            return $database === null ? DB::connection() : self::connect([...$config, 'database' => $database]);
        }

        return self::connect([
            ...$config,
            'database' => $database ?? $config['database'],
            // Timestamps are converted to the time zone of the session, so writing and reading must agree.
            'timezone' => '+00:00',
            'options' => [...$config['options'] ?? [], PDO::ATTR_STRINGIFY_FETCHES => true],
        ]);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private static function connect(array $config): Connection
    {
        return app(ConnectionFactory::class)->make($config, 'backup');
    }

    public static function isMySql(string $driver): bool
    {
        return in_array($driver, ['mysql', 'mariadb'], true);
    }
}
