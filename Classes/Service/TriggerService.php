<?php

declare(strict_types=1);

namespace Ps14\Crawler\Service;

use Ps14\Crawler\Domain\Source;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Log\Channel;

/**
 * Entry point for the automatic triggers (cache:warmup, cache:flush,
 * backend cache clearing). Only updates the URL table — fetching is left to
 * crawler:run. Errors are logged and never break the caller (deploy,
 * editor saving a record).
 */
final class TriggerService
{
    /**
     * Page uids already made due in this request (one save clears the cache
     * of a page once per record).
     *
     * @var array<int, true>
     */
    private array $handledPages = [];

    private bool $handledAll = false;

    public function __construct(
        private readonly SyncService $syncService,
        private readonly InvalidationService $invalidationService,
        #[Channel('ps14_crawler')]
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Synchronizes all sites with their sitemaps and makes all URLs due.
     */
    public function all(Source $source, bool $sync = true): void
    {
        if ($this->handledAll) {
            return;
        }

        $this->handledAll = true;

        try {
            if ($sync) {
                foreach ($this->syncService->sync() as $result) {
                    if (!$result->isSuccessful()) {
                        $this->logger->warning('Sitemap sync failed for {site}/{language}: {error}', [
                            'site' => $result->site,
                            'language' => $result->language,
                            'error' => $result->error,
                        ]);
                    }
                }
            }

            $result = $this->invalidationService->invalidate($source);
            $this->logger->info('{count} URL(s) due after {source} (run {runId})', [...$result, 'source' => $source->value]);
        } catch (\Throwable $exception) {
            $this->logger->error('Making all URLs due after {source} failed: {message}', [
                'source' => $source->value,
                'message' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * Makes the URLs of changed pages due, before all other URLs.
     *
     * @param list<int> $pageUids
     */
    public function pages(array $pageUids, Source $source = Source::Change): void
    {
        if ($this->handledAll) {
            return;
        }

        $pageUids = array_values(array_filter(
            array_unique($pageUids),
            fn(int $pageUid): bool => $pageUid > 0 && !isset($this->handledPages[$pageUid]),
        ));

        if ($pageUids === []) {
            return;
        }

        foreach ($pageUids as $pageUid) {
            $this->handledPages[$pageUid] = true;
        }

        try {
            $this->invalidationService->invalidate($source, pageUids: $pageUids, priority: true);
        } catch (\Throwable $exception) {
            $this->logger->error('Making pages {pages} due failed: {message}', [
                'pages' => implode(',', $pageUids),
                'message' => $exception->getMessage(),
            ]);
        }
    }
}
