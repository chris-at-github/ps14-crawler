<?php

declare(strict_types=1);

namespace Ps14\Crawler\EventListener;

use Ps14\Crawler\Configuration\CrawlerConfiguration;
use Ps14\Crawler\Domain\Source;
use Ps14\Crawler\Service\TriggerService;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Cache\Event\CacheFlushEvent;
use TYPO3\CMS\Core\Cache\Event\CacheWarmupEvent;

/**
 * cache:warmup (deploy, bin/update-system.sh) and optionally cache:flush
 * make all URLs due. Both events are dispatched by the CLI commands only.
 */
final readonly class CacheTriggerListener
{
    public function __construct(
        private CrawlerConfiguration $configuration,
        private TriggerService $triggerService,
    ) {}

    #[AsEventListener('ps14-crawler/cache-warmup')]
    public function onCacheWarmup(CacheWarmupEvent $event): void
    {
        if ($this->configuration->triggerCacheWarmup && $event->hasGroup('pages')) {
            $this->triggerService->all(Source::Deploy);
        }
    }

    #[AsEventListener('ps14-crawler/cache-flush')]
    public function onCacheFlush(CacheFlushEvent $event): void
    {
        if ($this->configuration->triggerCacheFlush && $event->hasGroup('pages')) {
            $this->triggerService->all(Source::Flush);
        }
    }
}
