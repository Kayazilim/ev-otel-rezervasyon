<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Repository\MySql\MySqlDatabase;

/**
 * Depo sınıflarının gerçekte çalıştırdığı SQL'i ve parametrelerini kaydeden bağlantı (EXPLAIN testleri için tek kaynak).
 * Sorgular olduğu gibi çalışır; yalnızca select/one/execute çağrıları $log'a eklenir.
 */
final class RecordingMySqlDatabase extends MySqlDatabase
{
    /** @var list<array{sql: string, params: array<int|string, mixed>}> */
    public array $log = [];

    public function select(string $sql, array $params = []): array
    {
        $this->log[] = ['sql' => $sql, 'params' => $params];

        return parent::select($sql, $params);
    }

    public function one(string $sql, array $params = []): ?array
    {
        $this->log[] = ['sql' => $sql, 'params' => $params];

        return parent::one($sql, $params);
    }

    public function execute(string $sql, array $params = []): int
    {
        $this->log[] = ['sql' => $sql, 'params' => $params];

        return parent::execute($sql, $params);
    }

    public function clearLog(): void
    {
        $this->log = [];
    }
}
