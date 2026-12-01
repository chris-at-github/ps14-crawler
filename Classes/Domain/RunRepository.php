<?php

declare(strict_types=1);

namespace Ps14\Crawler\Domain;

use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\StringUtility;

/**
 * Table tx_ps14crawler_run: one row per trigger that made URLs due.
 */
final readonly class RunRepository
{
    public const string TABLE = 'tx_ps14crawler_run';

    public function __construct(
        private ConnectionPool $connectionPool,
        private Context $context,
    ) {}

    public static function createRunId(): string
    {
        return StringUtility::getUniqueId('run');
    }

    public function add(string $runId, Source $source, ?string $site, int $urlCount): void
    {
        $this->connectionPool->getConnectionForTable(self::TABLE)->insert(self::TABLE, [
            'run_id' => $runId,
            'source' => $source->value,
            'site' => $site ?? '',
            'started_at' => (int)$this->context->getPropertyFromAspect('date', 'timestamp'),
            'url_count' => $urlCount,
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findOpen(): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);

        return $queryBuilder
            ->select('*')
            ->from(self::TABLE)
            ->where($queryBuilder->expr()->eq('completed_at', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)))
            ->orderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();
    }

    /**
     * @return array<string, mixed>|null the given run or, without id, the latest completed run
     */
    public function find(?string $runId = null): ?array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $queryBuilder->select('*')->from(self::TABLE)->orderBy('uid', 'DESC')->setMaxResults(1);

        if ($runId !== null) {
            $queryBuilder->where($queryBuilder->expr()->eq('run_id', $queryBuilder->createNamedParameter($runId)));
        } else {
            $queryBuilder->where($queryBuilder->expr()->gt('completed_at', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)));
        }

        $row = $queryBuilder->executeQuery()->fetchAssociative();

        return $row !== false ? $row : null;
    }

    public function complete(string $runId, int $completedAt, int $errorCount): void
    {
        $this->connectionPool->getConnectionForTable(self::TABLE)->update(
            self::TABLE,
            ['completed_at' => $completedAt, 'error_count' => $errorCount],
            ['run_id' => $runId],
        );
    }

    public function deleteCompletedBefore(int $timestamp): int
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);

        return $queryBuilder
            ->delete(self::TABLE)
            ->where(
                $queryBuilder->expr()->gt('completed_at', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                $queryBuilder->expr()->lt('completed_at', $queryBuilder->createNamedParameter($timestamp, Connection::PARAM_INT)),
            )
            ->executeStatement();
    }
}
