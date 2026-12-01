<?php

declare(strict_types=1);

namespace Ps14\Crawler\Domain;

use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;

/**
 * Table tx_ps14crawler_url: one row per sitemap URL.
 */
final readonly class UrlRepository
{
    public const string TABLE = 'tx_ps14crawler_url';
    private const int CHUNK_SIZE = 500;

    /**
     * Seconds to wait before retry 1, 2, 3, …
     */
    private const array BACKOFF = [60, 300, 900];

    public function __construct(
        private ConnectionPool $connectionPool,
        private Context $context,
    ) {}

    public static function hash(string $url): string
    {
        return sha1($url);
    }

    /**
     * Stores the URLs of a site language: adds new ones (due immediately),
     * updates the page uid of existing ones and deletes URLs that are no
     * longer listed.
     *
     * @param array<string, int> $urls url => page uid
     * @return array{added: int, removed: int, total: int}
     */
    public function synchronize(string $site, int $language, array $urls): array
    {
        $existing = $this->findPageUidsByHash($site, $language);
        $now = $this->now();
        $connection = $this->connectionPool->getConnectionForTable(self::TABLE);
        $rows = [];
        $seen = [];

        foreach ($urls as $url => $pageUid) {
            $hash = self::hash($url);
            $seen[$hash] = true;

            if (!array_key_exists($hash, $existing)) {
                $rows[] = [$url, $hash, $site, $language, $pageUid, Status::Idle->value, Source::Sync->value, $now, $now];
                continue;
            }

            if ($existing[$hash] !== $pageUid) {
                $connection->update(self::TABLE, ['page_uid' => $pageUid, 'tstamp' => $now], ['url_hash' => $hash]);
            }
        }

        foreach (array_chunk($rows, self::CHUNK_SIZE) as $chunk) {
            $connection->bulkInsert(
                self::TABLE,
                $chunk,
                ['url', 'url_hash', 'site', 'language', 'page_uid', 'status', 'source', 'crdate', 'tstamp'],
            );
        }

        $obsolete = array_keys(array_diff_key($existing, $seen));

        foreach (array_chunk($obsolete, self::CHUNK_SIZE) as $chunk) {
            $queryBuilder = $this->getQueryBuilder();
            $queryBuilder
                ->delete(self::TABLE)
                ->where($queryBuilder->expr()->in(
                    'url_hash',
                    $queryBuilder->createNamedParameter($chunk, Connection::PARAM_STR_ARRAY),
                ))
                ->executeStatement();
        }

        return ['added' => count($rows), 'removed' => count($obsolete), 'total' => count($seen)];
    }

    /**
     * Makes URLs due again: clears last_crawled_at and the retry state.
     *
     * @param list<int> $pageUids restrict to the URLs of these pages
     * @return int number of URLs made due
     */
    public function invalidate(string $runId, Source $source, ?string $site = null, ?int $language = null, array $pageUids = [], bool $priority = false): int
    {
        $queryBuilder = $this->getQueryBuilder();
        $queryBuilder
            ->update(self::TABLE)
            ->set('last_crawled_at', null, true, Connection::PARAM_NULL)
            ->set('attempts', 0, true, Connection::PARAM_INT)
            ->set('not_before', 0, true, Connection::PARAM_INT)
            ->set('run_id', $runId)
            ->set('source', $source->value)
            ->set('tstamp', $this->now(), true, Connection::PARAM_INT);

        if ($priority) {
            $queryBuilder->set('priority', 1, true, Connection::PARAM_INT);
        }

        if ($site !== null) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq('site', $queryBuilder->createNamedParameter($site)));
        }

        if ($language !== null) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq('language', $queryBuilder->createNamedParameter($language, Connection::PARAM_INT)));
        }

        if ($pageUids !== []) {
            $queryBuilder->andWhere($queryBuilder->expr()->in(
                'page_uid',
                $queryBuilder->createNamedParameter($pageUids, Connection::PARAM_INT_ARRAY),
            ));
        }

        return $queryBuilder->executeStatement();
    }

    /**
     * Due URLs in crawl order: changed pages first, then the URL crawled
     * longest ago (never crawled = NULL comes first in MySQL/MariaDB).
     *
     * @return list<CrawlUrl>
     */
    public function findDue(int $limit, int $maxAgeHours, ?string $site = null): array
    {
        $queryBuilder = $this->getQueryBuilder();
        $this->whereDue($queryBuilder, $maxAgeHours, $site);
        $rows = $queryBuilder
            ->select('*')
            ->from(self::TABLE)
            ->orderBy('priority', 'DESC')
            ->addOrderBy('last_crawled_at', 'ASC')
            ->addOrderBy('uid', 'ASC')
            ->setMaxResults($limit)
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(CrawlUrl::fromRow(...), $rows);
    }

    public function countDue(int $maxAgeHours, ?string $site = null): int
    {
        $queryBuilder = $this->getQueryBuilder();
        $this->whereDue($queryBuilder, $maxAgeHours, $site);

        return (int)$queryBuilder
            ->count('uid')
            ->from(self::TABLE)
            ->executeQuery()
            ->fetchOne();
    }

    /**
     * @param list<int> $uids
     */
    public function claim(array $uids): void
    {
        $this->setStatus($uids, Status::Running, $this->now());
    }

    /**
     * @param list<int> $uids
     */
    public function release(array $uids): void
    {
        $this->setStatus($uids, Status::Idle, 0);
    }

    /**
     * Puts URLs of an aborted worker back (status running for too long).
     */
    public function releaseStale(int $olderThanSeconds): int
    {
        $queryBuilder = $this->getQueryBuilder();

        return $queryBuilder
            ->update(self::TABLE)
            ->set('status', Status::Idle->value)
            ->set('locked_at', 0, true, Connection::PARAM_INT)
            ->where(
                $queryBuilder->expr()->eq('status', $queryBuilder->createNamedParameter(Status::Running->value)),
                $queryBuilder->expr()->lt('locked_at', $queryBuilder->createNamedParameter($this->now() - $olderThanSeconds, Connection::PARAM_INT)),
            )
            ->executeStatement();
    }

    /**
     * Stores the outcome of a request. Final answers (2xx, 3xx, 4xx) mark the
     * URL as crawled; temporary errors are retried with backoff until
     * maxAttempts, then the URL waits for the next maxAge as well.
     */
    public function saveResult(CrawlResult $result, int $maxAttempts): void
    {
        $now = $this->now();
        $data = [
            'status' => Status::Idle->value,
            'locked_at' => 0,
            'last_status_code' => $result->statusCode,
            'last_duration_ms' => $result->durationMs,
            'last_error' => $result->error ?? '',
            'tstamp' => $now,
        ];

        $attempts = $result->url->attempts + 1;

        if ($result->isRetryable() && $attempts < $maxAttempts) {
            $data['attempts'] = $attempts;
            $data['not_before'] = $now + self::BACKOFF[min($attempts, count(self::BACKOFF)) - 1];
        } else {
            $data['attempts'] = $result->isRetryable() ? $attempts : 0;
            $data['not_before'] = 0;
            $data['last_crawled_at'] = $now;
            $data['priority'] = 0;
        }

        $this->connectionPool->getConnectionForTable(self::TABLE)->update(self::TABLE, $data, ['uid' => $result->url->uid]);
    }

    public function countPendingForRun(string $runId): int
    {
        $queryBuilder = $this->getQueryBuilder();

        return (int)$queryBuilder
            ->count('uid')
            ->from(self::TABLE)
            ->where(
                $queryBuilder->expr()->eq('run_id', $queryBuilder->createNamedParameter($runId)),
                $queryBuilder->expr()->isNull('last_crawled_at'),
            )
            ->executeQuery()
            ->fetchOne();
    }

    /**
     * @return list<array<string, mixed>> crawled URLs of a run
     */
    public function findCrawledForRun(string $runId): array
    {
        $queryBuilder = $this->getQueryBuilder();

        return $queryBuilder
            ->select('url', 'last_status_code', 'last_duration_ms', 'last_error')
            ->from(self::TABLE)
            ->where(
                $queryBuilder->expr()->eq('run_id', $queryBuilder->createNamedParameter($runId)),
                $queryBuilder->expr()->isNotNull('last_crawled_at'),
            )
            ->orderBy('url')
            ->executeQuery()
            ->fetchAllAssociative();
    }

    /**
     * @return array{total: int, due: int, failing: int, never: int}
     */
    public function getStatistics(int $maxAgeHours): array
    {
        $count = function (?callable $where): int {
            $queryBuilder = $this->getQueryBuilder();
            $queryBuilder->count('uid')->from(self::TABLE);

            if ($where !== null) {
                $where($queryBuilder);
            }

            return (int)$queryBuilder->executeQuery()->fetchOne();
        };

        return [
            'total' => $count(null),
            'due' => $this->countDue($maxAgeHours),
            'failing' => $count(static fn(QueryBuilder $queryBuilder) => $queryBuilder->where(
                $queryBuilder->expr()->isNotNull('last_crawled_at'),
                $queryBuilder->expr()->or(
                    $queryBuilder->expr()->lt('last_status_code', $queryBuilder->createNamedParameter(200, Connection::PARAM_INT)),
                    $queryBuilder->expr()->gte('last_status_code', $queryBuilder->createNamedParameter(300, Connection::PARAM_INT)),
                ),
            )),
            'never' => $count(static fn(QueryBuilder $queryBuilder) => $queryBuilder->where(
                $queryBuilder->expr()->eq('last_status_code', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                $queryBuilder->expr()->isNull('last_crawled_at'),
            )),
        ];
    }

    /**
     * @return list<array<string, mixed>> URLs whose last answer was not 2xx
     */
    public function findFailing(int $limit = 50): array
    {
        $queryBuilder = $this->getQueryBuilder();

        return $queryBuilder
            ->select('url', 'last_status_code', 'last_error', 'last_crawled_at')
            ->from(self::TABLE)
            ->where(
                $queryBuilder->expr()->isNotNull('last_crawled_at'),
                $queryBuilder->expr()->or(
                    $queryBuilder->expr()->lt('last_status_code', $queryBuilder->createNamedParameter(200, Connection::PARAM_INT)),
                    $queryBuilder->expr()->gte('last_status_code', $queryBuilder->createNamedParameter(300, Connection::PARAM_INT)),
                ),
            )
            ->orderBy('url')
            ->setMaxResults($limit)
            ->executeQuery()
            ->fetchAllAssociative();
    }

    private function whereDue(QueryBuilder $queryBuilder, int $maxAgeHours, ?string $site): void
    {
        $now = $this->now();
        $queryBuilder->where(
            $queryBuilder->expr()->eq('status', $queryBuilder->createNamedParameter(Status::Idle->value)),
            $queryBuilder->expr()->lte('not_before', $queryBuilder->createNamedParameter($now, Connection::PARAM_INT)),
            $queryBuilder->expr()->or(
                $queryBuilder->expr()->isNull('last_crawled_at'),
                $queryBuilder->expr()->lt('last_crawled_at', $queryBuilder->createNamedParameter($now - $maxAgeHours * 3600, Connection::PARAM_INT)),
            ),
        );

        if ($site !== null) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq('site', $queryBuilder->createNamedParameter($site)));
        }
    }

    /**
     * @param list<int> $uids
     */
    private function setStatus(array $uids, Status $status, int $lockedAt): void
    {
        foreach (array_chunk($uids, self::CHUNK_SIZE) as $chunk) {
            $queryBuilder = $this->getQueryBuilder();
            $queryBuilder
                ->update(self::TABLE)
                ->set('status', $status->value)
                ->set('locked_at', $lockedAt, true, Connection::PARAM_INT)
                ->where($queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter($chunk, Connection::PARAM_INT_ARRAY)))
                ->executeStatement();
        }
    }

    /**
     * @return array<string, int> url hash => page uid
     */
    private function findPageUidsByHash(string $site, int $language): array
    {
        $queryBuilder = $this->getQueryBuilder();
        $rows = $queryBuilder
            ->select('url_hash', 'page_uid')
            ->from(self::TABLE)
            ->where(
                $queryBuilder->expr()->eq('site', $queryBuilder->createNamedParameter($site)),
                $queryBuilder->expr()->eq('language', $queryBuilder->createNamedParameter($language, Connection::PARAM_INT)),
            )
            ->executeQuery()
            ->fetchAllAssociative();

        $result = [];

        foreach ($rows as $row) {
            $result[(string)$row['url_hash']] = (int)$row['page_uid'];
        }

        return $result;
    }

    private function now(): int
    {
        return (int)$this->context->getPropertyFromAspect('date', 'timestamp');
    }

    private function getQueryBuilder(): QueryBuilder
    {
        return $this->connectionPool->getQueryBuilderForTable(self::TABLE);
    }
}
