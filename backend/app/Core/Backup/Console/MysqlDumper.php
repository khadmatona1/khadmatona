<?php

namespace App\Core\Backup\Console;

use Illuminate\Database\Connection;
use PDO;

/**
 * Writes a plain SQL dump (gzip) of a MySQL database, restorable with
 * `gunzip -c database.sql.gz | mysql -u root -p khadmatona`.
 * Reads everything inside one consistent-snapshot transaction.
 */
class MysqlDumper
{
    private const CHUNK = 500;

    public function __construct(private readonly Connection $db) {}

    /** @return int number of tables dumped */
    public function dump(string $gzPath): int
    {
        $pdo = $this->db->getPdo();
        $out = gzopen($gzPath, 'wb6');
        if ($out === false) {
            throw new \RuntimeException("Cannot write {$gzPath}");
        }

        $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');

        try {
            gzwrite($out, "-- Khadmatona backup ".gmdate('c')."\n");
            gzwrite($out, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET UNIQUE_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");

            $objects = $pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM);
            $tables = array_column(array_filter($objects, fn ($o) => $o[1] === 'BASE TABLE'), 0);
            $views = array_column(array_filter($objects, fn ($o) => $o[1] === 'VIEW'), 0);

            foreach ($tables as $table) {
                $this->dumpTable($pdo, $out, $table);
            }
            foreach ($views as $view) {
                $create = $pdo->query('SHOW CREATE VIEW '.$this->ident($view))->fetch(PDO::FETCH_NUM)[1];
                gzwrite($out, 'DROP VIEW IF EXISTS '.$this->ident($view).";\n".$create.";\n\n");
            }

            gzwrite($out, "SET FOREIGN_KEY_CHECKS=1;\nSET UNIQUE_CHECKS=1;\n");
        } finally {
            $pdo->exec('COMMIT');
            gzclose($out);
        }

        return count($tables);
    }

    private function dumpTable(PDO $pdo, $out, string $table): void
    {
        $id = $this->ident($table);
        $create = $pdo->query('SHOW CREATE TABLE '.$id)->fetch(PDO::FETCH_NUM)[1];
        gzwrite($out, "DROP TABLE IF EXISTS {$id};\n{$create};\n\n");

        $keys = $pdo->query("SHOW KEYS FROM {$id} WHERE Key_name = 'PRIMARY'")->fetchAll(PDO::FETCH_ASSOC);
        usort($keys, fn ($a, $b) => $a['Seq_in_index'] <=> $b['Seq_in_index']);
        $order = $keys ? ' ORDER BY '.implode(', ', array_map(fn ($k) => $this->ident($k['Column_name']), $keys)) : '';

        for ($offset = 0; ; $offset += self::CHUNK) {
            $rows = $pdo->query("SELECT * FROM {$id}{$order} LIMIT ".self::CHUNK." OFFSET {$offset}")->fetchAll(PDO::FETCH_ASSOC);
            if ($rows === []) {
                break;
            }
            $columns = implode(', ', array_map(fn ($c) => $this->ident($c), array_keys($rows[0])));
            $values = array_map(fn (array $row) => '('.implode(', ', array_map(fn ($v) => $this->value($pdo, $v), $row)).')', $rows);
            gzwrite($out, "INSERT INTO {$id} ({$columns}) VALUES\n".implode(",\n", $values).";\n");
            if (count($rows) < self::CHUNK) {
                break;
            }
        }
        gzwrite($out, "\n");
    }

    private function value(PDO $pdo, mixed $value): string
    {
        return match (true) {
            $value === null => 'NULL',
            is_int($value), is_float($value) => (string) $value,
            is_bool($value) => $value ? '1' : '0',
            // Binary-safe: anything that is not valid UTF-8 goes in as hex.
            ! mb_check_encoding((string) $value, 'UTF-8') => '0x'.bin2hex((string) $value),
            default => $pdo->quote((string) $value),
        };
    }

    private function ident(string $name): string
    {
        return '`'.str_replace('`', '``', $name).'`';
    }
}
