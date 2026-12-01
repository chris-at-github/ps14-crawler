<?php

declare(strict_types=1);

namespace Ps14\Crawler\Event;

use Ps14\Crawler\Domain\CrawlUrl;

/**
 * Dispatched before a URL is fetched. Listeners may change the Guzzle
 * request options (headers, auth, timeout) or skip the URL.
 */
final class BeforeUrlCrawledEvent
{
    private bool $skipped = false;

    /**
     * @param array<string, mixed> $options
     */
    public function __construct(
        private readonly CrawlUrl $url,
        private array $options,
    ) {}

    public function getUrl(): CrawlUrl
    {
        return $this->url;
    }

    /**
     * @return array<string, mixed>
     */
    public function getOptions(): array
    {
        return $this->options;
    }

    /**
     * @param array<string, mixed> $options
     */
    public function setOptions(array $options): void
    {
        $this->options = $options;
    }

    public function skip(): void
    {
        $this->skipped = true;
    }

    public function isSkipped(): bool
    {
        return $this->skipped;
    }
}
