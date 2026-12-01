<?php

declare(strict_types=1);

namespace Ps14\Crawler\Event;

use Ps14\Crawler\Domain\CrawlResult;
use Psr\Http\Message\ResponseInterface;

/**
 * Dispatched after a URL was fetched (or failed). The response is passed
 * to listeners only; the crawler never stores the body.
 */
final readonly class AfterUrlCrawledEvent
{
    public function __construct(
        private CrawlResult $result,
        private ?ResponseInterface $response,
    ) {}

    public function getResult(): CrawlResult
    {
        return $this->result;
    }

    /**
     * @return ResponseInterface|null null on network errors and timeouts
     */
    public function getResponse(): ?ResponseInterface
    {
        return $this->response;
    }
}
