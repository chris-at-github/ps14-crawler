<?php

declare(strict_types=1);

namespace Ps14\Crawler\Report;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\SysLog\Type;

/**
 * Reads errors from and writes the run summary to sys_log (backend module
 * "Log"). Written directly, because the core LogEntryRepository is
 * internal and needs a backend user context.
 */
final readonly class SysLogRepository
{
    public const string CHANNEL = 'ps14_crawler';
    private const string TABLE = 'sys_log';

    public function __construct(
        private ConnectionPool $connectionPool,
    ) {}

    public function countErrorsSince(int $timestamp, ?int $until = null): int
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $queryBuilder->getRestrictions()->removeAll();
        $this->whereErrorsSince($queryBuilder, $timestamp, $until);

        return (int)$queryBuilder->count('uid')->from(self::TABLE)->executeQuery()->fetchOne();
    }

    /**
     * @return list<array{message: string, count: int}>
     */
    public function findErrorsSince(int $timestamp, int $limit = 10, ?int $until = null): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $queryBuilder->getRestrictions()->removeAll();
        $this->whereErrorsSince($queryBuilder, $timestamp, $until);
        $rows = $queryBuilder
            ->select('details', 'message')
            ->from(self::TABLE)
            ->orderBy('uid', 'DESC')
            ->setMaxResults(1000)
            ->executeQuery()
            ->fetchAllAssociative();

        $grouped = [];

        foreach ($rows as $row) {
            $message = trim((string)($row['details'] ?: $row['message']));
            $message = mb_substr(preg_replace('/\s+/', ' ', $message) ?? $message, 0, 300);
            $grouped[$message] = ($grouped[$message] ?? 0) + 1;
        }

        arsort($grouped);
        $result = [];

        foreach (array_slice($grouped, 0, $limit, true) as $message => $count) {
            $result[] = ['message' => (string)$message, 'count' => $count];
        }

        return $result;
    }

    /**
     * The details must not contain "%" (belog formats them with sprintf).
     *
     * @param array<string, mixed> $data
     */
    public function write(string $details, array $data, bool $isWarning): void
    {
        $this->connectionPool->getConnectionForTable(self::TABLE)->insert(
            self::TABLE,
            [
                'userid' => 0,
                'type' => Type::EXTENSION,
                'channel' => self::CHANNEL,
                'level' => $isWarning ? 'warning' : 'info',
                'action' => 0,
                'error' => $isWarning ? 1 : 0,
                'details' => $details,
                'log_data' => json_encode($data) ?: '',
                'tstamp' => time(),
                'event_pid' => -1,
            ],
            [
                Connection::PARAM_INT,
                Connection::PARAM_INT,
                Connection::PARAM_STR,
                Connection::PARAM_STR,
                Connection::PARAM_INT,
                Connection::PARAM_INT,
                Connection::PARAM_STR,
                Connection::PARAM_STR,
                Connection::PARAM_INT,
                Connection::PARAM_INT,
            ],
        );
    }

    private function whereErrorsSince(QueryBuilder $queryBuilder, int $timestamp, ?int $until): void
    {
        $queryBuilder->where(
            $queryBuilder->expr()->gte('tstamp', $queryBuilder->createNamedParameter($timestamp, Connection::PARAM_INT)),
            $queryBuilder->expr()->neq('channel', $queryBuilder->createNamedParameter(self::CHANNEL)),
            $queryBuilder->expr()->or(
                $queryBuilder->expr()->gt('error', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                $queryBuilder->expr()->in(
                    'level',
                    $queryBuilder->createNamedParameter(['error', 'critical', 'alert', 'emergency'], Connection::PARAM_STR_ARRAY),
                ),
            ),
        );

        if ($until !== null) {
            $queryBuilder->andWhere($queryBuilder->expr()->lte('tstamp', $queryBuilder->createNamedParameter($until, Connection::PARAM_INT)));
        }
    }
}
