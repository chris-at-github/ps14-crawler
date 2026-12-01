<?php

declare(strict_types=1);

namespace Ps14\Crawler\Service;

/**
 * Outcome of synchronizing one site language with its sitemap.
 */
final readonly class SyncResult
{
    public function __construct(
        public string $site,
        public int $language,
        public string $sitemapUrl,
        public int $added = 0,
        public int $removed = 0,
        public int $total = 0,
        public int $unresolved = 0,
        public ?string $error = null,
    ) {}

    public function isSuccessful(): bool
    {
        return $this->error === null;
    }
}
