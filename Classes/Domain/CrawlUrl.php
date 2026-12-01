<?php

declare(strict_types=1);

namespace Ps14\Crawler\Domain;

/**
 * A due URL as handed to the crawler and its events.
 */
final readonly class CrawlUrl
{
    public function __construct(
        public int $uid,
        public string $url,
        public string $site,
        public int $language,
        public int $pageUid,
        public int $attempts,
        public bool $priority,
        public string $runId,
        public string $source,
    ) {}

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            (int)$row['uid'],
            (string)$row['url'],
            (string)$row['site'],
            (int)$row['language'],
            (int)$row['page_uid'],
            (int)$row['attempts'],
            (bool)$row['priority'],
            (string)$row['run_id'],
            (string)$row['source'],
        );
    }
}
