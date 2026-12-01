<?php

declare(strict_types=1);

namespace Ps14\Crawler\Domain;

/**
 * Outcome of one request. A status code of 0 means no response (network
 * error, timeout); skipped URLs were left out by a listener.
 */
final readonly class CrawlResult
{
    public function __construct(
        public CrawlUrl $url,
        public int $statusCode,
        public int $durationMs,
        public ?string $error = null,
        public bool $skipped = false,
    ) {}

    public function isSuccessful(): bool
    {
        return $this->statusCode >= 200 && $this->statusCode < 300;
    }

    /**
     * Network errors, 5xx and 429 may be temporary and are retried with
     * backoff; any other answer (and a skipped URL) is final until the URL
     * is due again.
     */
    public function isRetryable(): bool
    {
        if ($this->skipped) {
            return false;
        }

        return $this->statusCode === 0 || $this->statusCode === 429 || $this->statusCode >= 500;
    }
}
