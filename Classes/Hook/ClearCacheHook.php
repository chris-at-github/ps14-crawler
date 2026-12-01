<?php

declare(strict_types=1);

namespace Ps14\Crawler\Hook;

use Ps14\Crawler\Configuration\CrawlerConfiguration;
use Ps14\Crawler\Domain\Source;
use Ps14\Crawler\Service\TriggerService;
use TYPO3\CMS\Core\Utility\MathUtility;

/**
 * DataHandler hook clearCachePostProc — TYPO3 v14 has no PSR-14 event for
 * cache clearing in the backend (approved exception, see Readme).
 *
 * Called in two places:
 * - after saving a record: tags `pageId_<uid>` and TSconfig clearCacheCmd,
 * - clear_cacheCmd() (toolbar, page module): `all`, `pages`, a page uid or
 *   `cachetag:<tag>`.
 */
final readonly class ClearCacheHook
{
    public function __construct(
        private CrawlerConfiguration $configuration,
        private TriggerService $triggerService,
    ) {}

    /**
     * @param array<string, mixed> $params
     */
    public function clearCachePostProc(array $params): void
    {
        if (!$this->configuration->triggerBackend) {
            return;
        }

        $commands = [];
        $tags = [];

        if (array_key_exists('table', $params)) {
            // Record saved: tags are the array keys
            $tags = array_keys(is_array($params['tags'] ?? null) ? $params['tags'] : []);
            $commands = is_array($params['clearCacheCommands'] ?? null) ? $params['clearCacheCommands'] : [];
        } else {
            $tags = is_array($params['tags'] ?? null) ? $params['tags'] : [];
            $commands = [(string)($params['cacheCmd'] ?? '')];
        }

        $pageUids = [];

        foreach ($commands as $command) {
            $command = strtolower(trim((string)$command));

            if ($command === 'all' || $command === 'pages') {
                $this->triggerService->all(Source::Flush, false);

                return;
            }

            if (MathUtility::canBeInterpretedAsInteger($command)) {
                $pageUids[] = (int)$command;
            }
        }

        foreach ($tags as $tag) {
            if (preg_match('/^pageId_(\d+)$/', (string)$tag, $matches) === 1) {
                $pageUids[] = (int)$matches[1];
            }
        }

        $this->triggerService->pages($pageUids);
    }
}
