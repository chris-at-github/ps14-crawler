<?php

declare(strict_types=1);

namespace Ps14\Crawler\Crawler;

use GuzzleHttp\Exception\ResponseException;
use GuzzleHttp\Pool;
use GuzzleHttp\TransferStats;
use Ps14\Crawler\Domain\CrawlResult;
use Ps14\Crawler\Domain\CrawlUrl;
use Ps14\Crawler\Event\AfterUrlCrawledEvent;
use Ps14\Crawler\Event\BeforeUrlCrawledEvent;
use Ps14\Crawler\Http\RequestOptions;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Http\Client\GuzzleClientFactory;

/**
 * Fetches URLs in parallel (Guzzle pool) with a fixed concurrency and a
 * pause before each request. Only used on the CLI (crawler:run), never
 * inside a web request.
 */
final readonly class Crawler
{
    public function __construct(
        private GuzzleClientFactory $clientFactory,
        private RequestOptions $requestOptions,
        private EventDispatcherInterface $eventDispatcher,
    ) {}

    /**
     * @param list<CrawlUrl> $urls
     * @param callable(CrawlResult): void $onResult
     */
    public function crawl(array $urls, int $concurrency, int $delayMs, callable $onResult): void
    {
        $client = $this->clientFactory->getClient();
        $durations = [];
        $baseOptions = $this->requestOptions->get();
        $baseOptions['delay'] = $delayMs;
        $requests = [];

        foreach ($urls as $index => $url) {
            $event = $this->eventDispatcher->dispatch(new BeforeUrlCrawledEvent($url, $baseOptions));

            if ($event->isSkipped()) {
                $onResult(new CrawlResult($url, 0, 0, 'skipped by listener', true));
                continue;
            }

            $options = $event->getOptions();
            $options['on_stats'] = static function (TransferStats $stats) use (&$durations, $index): void {
                $durations[$index] = (int)round(($stats->getTransferTime() ?? 0.0) * 1000);
            };
            $requests[$index] = static fn() => $client->requestAsync('GET', $url->url, $options);
        }

        if ($requests === []) {
            return;
        }

        $finish = function (int $index, ?ResponseInterface $response, ?string $error) use ($urls, &$durations, $onResult): void {
            $result = new CrawlResult($urls[$index], $response?->getStatusCode() ?? 0, $durations[$index] ?? 0, $error);
            $this->eventDispatcher->dispatch(new AfterUrlCrawledEvent($result, $response));
            $onResult($result);
        };

        $pool = new Pool($client, $requests, [
            'concurrency' => $concurrency,
            'fulfilled' => static function (ResponseInterface $response, int $index) use ($finish): void {
                $finish($index, $response, null);
            },
            'rejected' => static function (\Throwable $reason, int $index) use ($finish): void {
                $response = $reason instanceof ResponseException ? $reason->getResponse() : null;
                $finish($index, $response, $reason->getMessage());
            },
        ]);

        $pool->promise()->wait();
    }
}
