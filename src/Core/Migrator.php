<?php

declare(strict_types=1);

namespace DropSafe\Core;

/** Runs each numbered SQL file once, in order, and remembers which ones ran. */
final class Migrator
{
    public function __construct(private readonly Database $db, private readonly string $dir)
    {
    }

    /** @return list<string> names of the files applied now */
    public function run(): array
    {
        $this->db->pdo->exec('CREATE TABLE IF NOT EXISTS migrations (name VARCHAR(80) PRIMARY KEY,
            applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)');
        $done = array_column($this->db->all('SELECT name FROM migrations'), 'name');
        $applied = [];
        foreach (glob("$this->dir/*.sql") ?: [] as $file) {
            $name = basename($file, '.sql');
            if (in_array($name, $done, true)) {
                continue;
            }
            // One statement at a time, so a mistake stops exactly where it happens.
            $sql = (string) preg_replace('/^\s*--.*$/m', '', (string) file_get_contents($file));
            foreach (array_filter(array_map(trim(...), explode(';', $sql))) as $statement) {
                $this->db->pdo->exec($statement);
            }
            $this->db->run('INSERT INTO migrations (name) VALUES (?)', [$name]);
            $applied[] = $name;
        }

        return $applied;
    }

    public function dropEverything(): void
    {
        $this->db->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($this->db->all('SHOW TABLES') as $row) {
            $this->db->pdo->exec('DROP TABLE `' . array_values($row)[0] . '`');
        }
        $this->db->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }
}
