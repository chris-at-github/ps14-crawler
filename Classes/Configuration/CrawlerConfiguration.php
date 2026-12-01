<?php

declare(strict_types=1);

namespace Ps14\Crawler\Configuration;

use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;

/**
 * Typed access to the extension configuration (ext_conf_template.txt).
 */
final readonly class CrawlerConfiguration
{
    public int $maxAge;
    public int $concurrency;
    public int $delay;
    public int $timeout;
    public int $maxAttempts;
    public string $userAgent;
    public bool $triggerCacheWarmup;
    public bool $triggerCacheFlush;
    public bool $triggerBackend;

    public function __construct(ExtensionConfiguration $extensionConfiguration)
    {
        $configuration = $extensionConfiguration->get('ps14_crawler');
        $configuration = is_array($configuration) ? $configuration : [];

        $this->maxAge = max(1, (int)($configuration['maxAge'] ?? 24));
        $this->concurrency = max(1, (int)($configuration['concurrency'] ?? 2));
        $this->delay = max(0, (int)($configuration['delay'] ?? 250));
        $this->timeout = max(1, (int)($configuration['timeout'] ?? 30));
        $this->maxAttempts = max(1, (int)($configuration['maxAttempts'] ?? 3));
        $this->userAgent = trim((string)($configuration['userAgent'] ?? '')) ?: 'ps14_crawler';
        $this->triggerCacheWarmup = (bool)($configuration['triggerCacheWarmup'] ?? true);
        $this->triggerCacheFlush = (bool)($configuration['triggerCacheFlush'] ?? false);
        $this->triggerBackend = (bool)($configuration['triggerBackend'] ?? true);
    }
}
