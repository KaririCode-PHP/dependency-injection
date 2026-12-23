<?php

declare(strict_types=1);

namespace Shop\Storage;

use Shop\Log\Logger;

final readonly class Database
{
    public function __construct(
        private \PDO $pdo,
        private Logger $logger,
    ) {}

    /**
     * @param array<string, scalar> $parameters
     *
     * @return list<array<string, scalar|null>>
     */
    public function rows(string $sql, array $parameters = []): array
    {
        return $this->execute($sql, $parameters)->fetchAll();
    }

    /** @param array<string, scalar> $parameters */
    public function execute(string $sql, array $parameters = []): \PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);

        return $statement;
    }

    public function inserted(): int
    {
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @return T
     */
    public function transaction(\Closure $work): mixed
    {
        $this->pdo->exec('BEGIN IMMEDIATE');

        try {
            $result = $work();
            $this->pdo->exec('COMMIT');

            return $result;
        } catch (\Throwable $failure) {
            $this->pdo->exec('ROLLBACK');
            $this->logger->log('error', $failure->getMessage());

            throw $failure;
        }
    }
}
