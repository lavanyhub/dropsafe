<?php

declare(strict_types=1);

namespace DropSafe\Core;

use PDO;
use PDOException;
use PDOStatement;

final class Database
{
    public readonly PDO $pdo;

    public function __construct(string $dsn, string $user, string $pass)
    {
        $this->pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $this->pdo->exec("SET time_zone = '+00:00'");
    }

    /** @param array<int|string,mixed> $params */
    public function run(string $sql, array $params = []): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);

        return $statement;
    }

    /** @param array<int|string,mixed> $params
     *  @return array<string,mixed>|null */
    public function one(string $sql, array $params = []): ?array
    {
        return $this->run($sql, $params)->fetch() ?: null;
    }

    /** @param array<int|string,mixed> $params
     *  @return list<array<string,mixed>> */
    public function all(string $sql, array $params = []): array
    {
        return $this->run($sql, $params)->fetchAll();
    }

    /** @param array<int|string,mixed> $params */
    public function value(string $sql, array $params = []): mixed
    {
        return $this->run($sql, $params)->fetchColumn();
    }

    /**
     * Runs $work in a transaction and retries when MySQL picks us as the deadlock victim.
     *
     * @template T
     * @param callable():T $work
     * @return T
     */
    public function transaction(callable $work, int $attempts = 5): mixed
    {
        for ($try = 1;; $try++) {
            $this->pdo->beginTransaction();
            try {
                $result = $work();
                $this->pdo->commit();

                return $result;
            } catch (\Throwable $e) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                $code = $e instanceof PDOException ? ($e->errorInfo[1] ?? 0) : 0;
                if (!in_array($code, [1205, 1213], true) || $try >= $attempts) {
                    throw $e;
                }
                usleep(random_int(2, 20) * 1000 * $try);
            }
        }
    }
}
