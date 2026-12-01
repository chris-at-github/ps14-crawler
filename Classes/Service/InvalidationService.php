<?php

declare(strict_types=1);

namespace Ps14\Crawler\Service;

use Ps14\Crawler\Domain\RunRepository;
use Ps14\Crawler\Domain\Source;
use Ps14\Crawler\Domain\UrlRepository;

/**
 * Makes URLs due again and starts a run for the report. Never fetches
 * anything itself — the worker (crawler:run) does, so web requests that
 * trigger an invalidation are never blocked.
 */
final readonly class InvalidationService
{
    public function __construct(
        private UrlRepository $urlRepository,
        private RunRepository $runRepository,
    ) {}

    /**
     * @param list<int> $pageUids
     * @return array{runId: string, count: int}
     */
    public function invalidate(Source $source, ?string $site = null, ?int $language = null, array $pageUids = [], bool $priority = false): array
    {
        $runId = RunRepository::createRunId();
        $count = $this->urlRepository->invalidate($runId, $source, $site, $language, $pageUids, $priority);

        // Pages without sitemap URLs (folders, hidden pages) start no run
        if ($count > 0) {
            $this->runRepository->add($runId, $source, $site, $count);
        }

        return ['runId' => $runId, 'count' => $count];
    }
}
