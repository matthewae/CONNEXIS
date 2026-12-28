<?php

namespace App\Core\Backup;

use App\Core\Support\BusinessRuleViolation;
use Illuminate\Database\Connection;

/**
 * Replaces the whole content of a database with a file written by DatabaseDump.
 */
final class DatabaseRestore
{
    /**
     * Refuse a file that is damaged or that something else has written. Call this before run() drops anything.
     */
    public function verify(string $path): void
    {
        [$file, $separator] = $this->open($path);
        fseek($file, -strlen($separator), SEEK_END);
        $isComplete = fgets($file) === $separator;
        fclose($file);

        if (! $isComplete) {
            throw new BusinessRuleViolation('Arsip ini terpotong. Pakai arsip lain.');
        }
    }

    public function run(Connection $connection, string $path): void
    {
        [$file, $separator] = $this->open($path);
        $schema = $connection->getSchemaBuilder();
        $schema->dropAllTables();

        // Tables come in no particular order, so rows can arrive before the rows that they refer to.
        $schema->withoutForeignKeyConstraints(fn () => $this->execute($connection, $file, $separator));

        fclose($file);
    }

    /**
     * @param  resource  $file
     */
    private function execute(Connection $connection, $file, string $separator): void
    {
        $statement = '';

        while (($line = fgets($file)) !== false) {
            if ($line !== $separator) {
                $statement .= $line;

                continue;
            }

            $connection->unprepared($statement);
            $statement = '';
        }
    }

    /**
     * @param  array<string, int>  $expected  rows per table when the backup was made
     * @return list<string> tables that do not hold the expected number of rows
     */
    public function differences(Connection $connection, array $expected): array
    {
        return array_keys(array_filter(
            $expected,
            fn (int $rows, string $table): bool => $connection->table($table)->count() !== $rows,
            ARRAY_FILTER_USE_BOTH,
        ));
    }

    /**
     * @return array{resource, string} the file after its first two lines, and the line between statements
     */
    private function open(string $path): array
    {
        $file = fopen($path, 'rb');

        if ($file === false || ! str_starts_with((string) fgets($file), '-- CONNEXIS ')) {
            throw new BusinessRuleViolation('Isi arsip ini bukan cadangan CONNEXIS.');
        }

        return [$file, (string) fgets($file)];
    }
}
