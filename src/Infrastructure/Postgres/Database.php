<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use PDO;
use PDOException;
use RuntimeException;

/** Statements on the service's database: a failure says what could not be done. */
final readonly class Database
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @param array<string, string|int|null> $values
     * @return list<Row>
     */
    public function rows(string $sql, array $values = []): array
    {
        try {
            $statement = $this->pdo->prepare($sql);
            $statement->execute($values);

            return array_map(
                static fn (mixed $row): Row => new Row(is_array($row) ? $row : []),
                array_values($statement->fetchAll(PDO::FETCH_ASSOC)),
            );
        } catch (PDOException $exception) {
            throw new RuntimeException("The database could not be read: {$exception->getMessage()}", 0, $exception);
        }
    }

    /**
     * While nobody else holds the lock of this number, in this process or another: waits until then. It is a lock of
     * the connection, not of a transaction: PostgreSQL lets go of it also when the process dies.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public function oneAtATime(int $lock, callable $work): mixed
    {
        $this->rows("SELECT pg_advisory_lock($lock)");
        try {
            return $work();
        } finally {
            $this->rows("SELECT pg_advisory_unlock($lock)");
        }
    }

    /**
     * All of them or none.
     *
     * @param list<array{string, array<string, string|int|null>}> $statements each with its values
     */
    public function change(array $statements): void
    {
        try {
            $this->pdo->beginTransaction();
            foreach ($statements as [$sql, $values]) {
                $this->pdo->prepare($sql)->execute($values);
            }
            $this->pdo->commit();
        } catch (PDOException $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw new RuntimeException("The database could not be changed: {$exception->getMessage()}", 0, $exception);
        }
    }
}
