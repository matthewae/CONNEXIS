<?php

namespace App\Core\Backup;

use Illuminate\Database\Connection;
use Illuminate\Support\Str;
use PDO;
use RuntimeException;

/**
 * Writes the database to an SQL file with PHP alone, because the hosting blocks the functions that
 * would start mysqldump. phpMyAdmin can import the file as well.
 *
 * Tables only. Views and triggers are not used in this application.
 */
final class DatabaseDump
{
    /**
     * Tables that are kept empty: sessions, reset tokens, and other data that is only useful for a moment.
     */
    public const WITHOUT_ROWS = ['cache', 'cache_locks', 'failed_jobs', 'job_batches', 'jobs', 'password_reset_tokens', 'sessions'];

    private const ROWS_PER_INSERT = 200;

    private const BYTES_PER_INSERT = 512 * 1024;

    /** @var resource */
    private $file;

    /** A comment line between statements, so that a restore never has to guess where one ends. */
    private string $separator;

    /**
     * @return array<string, int> number of rows written per table
     */
    public function write(Connection $connection, string $path): array
    {
        $isMySql = BackupConnection::isMySql($connection->getDriverName());
        $this->separator = '-- '.Str::random(32);
        $this->file = fopen($path, 'xb') ?: throw new RuntimeException("Berkas {$path} tidak bisa dibuat.");
        $rows = [];

        try {
            $this->line('-- CONNEXIS '.now()->toIso8601String());
            $this->line($this->separator);

            if ($isMySql) {
                $this->statement('SET NAMES utf8mb4');
                $this->statement("SET time_zone = '+00:00'");
                $this->statement("SET sql_mode = 'STRICT_ALL_TABLES,NO_AUTO_VALUE_ON_ZERO'");
                $this->statement('SET FOREIGN_KEY_CHECKS = 0');
                $connection->unprepared('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
                $connection->unprepared('START TRANSACTION WITH CONSISTENT SNAPSHOT');
                $connection->getPdo()->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
            }

            foreach ($this->definitions($connection, $isMySql) as $table => $statements) {
                $this->statement('DROP TABLE IF EXISTS '.$this->name($table));

                foreach ($statements as $statement) {
                    $this->statement($statement);
                }

                $rows[$table] = in_array($table, self::WITHOUT_ROWS, true) ? 0 : $this->rows($connection, $table, $isMySql);
            }

            if ($isMySql) {
                $this->statement('SET FOREIGN_KEY_CHECKS = 1');
                $connection->unprepared('COMMIT');
            }
        } finally {
            fclose($this->file);

            if ($isMySql) {
                $connection->disconnect();
            }
        }

        return $rows;
    }

    /**
     * @return array<string, list<string>> statements that create each table
     */
    private function definitions(Connection $connection, bool $isMySql): array
    {
        $definitions = [];

        if (! $isMySql) {
            foreach ($connection->select("select tbl_name, sql from sqlite_master where sql is not null and name not like 'sqlite_%' order by type = 'index', rowid") as $item) {
                $definitions[$item->tbl_name][] = $item->sql;
            }

            return $definitions;
        }

        foreach ($connection->select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $item) {
            $table = (string) array_values((array) $item)[0];
            $created = (array) $connection->select('SHOW CREATE TABLE '.$this->name($table))[0];
            $definitions[$table] = [$created['Create Table']];
        }

        return $definitions;
    }

    private function rows(Connection $connection, string $table, bool $isMySql): int
    {
        [$columns, $binary] = $this->columns($connection, $table, $isMySql);
        $list = implode(', ', array_map($this->name(...), $columns));
        $pdo = $connection->getPdo();
        $result = $pdo->query("SELECT {$list} FROM {$this->name($table)}") ?: throw new RuntimeException("Tabel {$table} tidak bisa dibaca.");
        $total = 0;
        $values = [];
        $bytes = 0;

        while (is_array($row = $result->fetch(PDO::FETCH_NUM))) {
            $values[] = $value = '('.implode(',', array_map(
                fn (mixed $item, int $index): string => match (true) {
                    $item === null => 'NULL',
                    isset($binary[$index]) => $item === '' ? "''" : ($isMySql ? '0x'.bin2hex($item) : "X'".bin2hex($item)."'"),
                    default => $pdo->quote((string) $item),
                },
                $row,
                array_keys($row),
            )).')';
            $bytes += strlen($value);
            $total++;

            if (count($values) >= self::ROWS_PER_INSERT || $bytes >= self::BYTES_PER_INSERT) {
                $this->insert($table, $list, $values);
                [$values, $bytes] = [[], 0];
            }
        }

        $this->insert($table, $list, $values);

        return $total;
    }

    /**
     * @param  list<string>  $values
     */
    private function insert(string $table, string $columns, array $values): void
    {
        if ($values !== []) {
            $this->statement("INSERT INTO {$this->name($table)} ({$columns}) VALUES\n".implode(",\n", $values));
        }
    }

    /**
     * Columns that can be written back, and the positions of those with binary content.
     *
     * @return array{list<string>, array<int, true>}
     */
    private function columns(Connection $connection, string $table, bool $isMySql): array
    {
        $names = [];
        $binary = [];

        foreach ($connection->select($isMySql ? 'SHOW COLUMNS FROM '.$this->name($table) : "PRAGMA table_info({$this->name($table)})") as $column) {
            $column = array_change_key_case((array) $column);

            if (str_contains(strtoupper((string) ($column['extra'] ?? '')), 'GENERATED')) {
                continue;
            }

            if (preg_match('/blob|binary/i', (string) $column['type']) === 1) {
                $binary[count($names)] = true;
            }

            $names[] = (string) ($column['field'] ?? $column['name']);
        }

        return [$names, $binary];
    }

    private function name(string $identifier): string
    {
        return '`'.str_replace('`', '``', $identifier).'`';
    }

    private function statement(string $sql): void
    {
        $this->line("{$sql};");
        $this->line($this->separator);
    }

    /**
     * A full disk makes fwrite() return short instead of failing, which would leave a damaged backup.
     */
    private function line(string $text): void
    {
        if (fwrite($this->file, $text."\n") !== strlen($text) + 1) {
            throw new RuntimeException('Cadangan tidak bisa ditulis sampai selesai. Ruang penyimpanan mungkin penuh.');
        }
    }
}
