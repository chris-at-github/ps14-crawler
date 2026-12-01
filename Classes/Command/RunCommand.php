<?php

declare(strict_types=1);

namespace Ps14\Crawler\Command;

use Ps14\Crawler\Configuration\CrawlerConfiguration;
use Ps14\Crawler\Crawler\Crawler;
use Ps14\Crawler\Domain\CrawlResult;
use Ps14\Crawler\Domain\UrlRepository;
use Ps14\Crawler\Report\ReportService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Locking\Exception\LockAcquireWouldBlockException;
use TYPO3\CMS\Core\Locking\LockFactory;
use TYPO3\CMS\Core\Locking\LockingStrategyInterface;

/**
 * Fetches due URLs, throttled. Run it every minute via the scheduler
 * ("Execute console commands"); a second instance exits immediately.
 */
#[AsCommand(name: 'crawler:run', description: 'Fetches due crawler URLs')]
final class RunCommand extends Command
{
    private const string LOCK_ID = 'ps14_crawler_run';

    public function __construct(
        private readonly CrawlerConfiguration $configuration,
        private readonly UrlRepository $urlRepository,
        private readonly Crawler $crawler,
        private readonly LockFactory $lockFactory,
        private readonly ReportService $reportService,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Maximum number of URLs', '100')
            ->addOption('concurrency', null, InputOption::VALUE_REQUIRED, 'Concurrent requests (default: extension configuration)')
            ->addOption('max-time', null, InputOption::VALUE_REQUIRED, 'Stop starting new requests after this many seconds', '50')
            ->addOption('site', null, InputOption::VALUE_REQUIRED, 'Site identifier (default: all sites)');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $limit = max(1, (int)$input->getOption('limit'));
        $concurrency = $input->getOption('concurrency') !== null
            ? max(1, (int)$input->getOption('concurrency'))
            : $this->configuration->concurrency;
        $deadline = microtime(true) + max(1, (int)$input->getOption('max-time'));
        $site = $input->getOption('site');
        $site = is_string($site) ? $site : null;

        $locker = $this->lockFactory->createLocker(
            self::LOCK_ID,
            LockingStrategyInterface::LOCK_CAPABILITY_EXCLUSIVE | LockingStrategyInterface::LOCK_CAPABILITY_NOBLOCK,
        );

        try {
            if (!$locker->acquire(LockingStrategyInterface::LOCK_CAPABILITY_EXCLUSIVE | LockingStrategyInterface::LOCK_CAPABILITY_NOBLOCK)) {
                $io->note('Another crawler:run is active');

                return Command::SUCCESS;
            }
        } catch (LockAcquireWouldBlockException) {
            $io->note('Another crawler:run is active');

            return Command::SUCCESS;
        }

        try {
            $released = $this->urlRepository->releaseStale(max(300, $this->configuration->timeout * 3));

            if ($released > 0) {
                $io->note(sprintf('%d URL(s) of an aborted run released', $released));
            }

            $counts = $this->crawl($limit, $concurrency, $deadline, $site);
            $reports = $this->reportService->completeFinishedRuns();
        } finally {
            $locker->release();
        }

        $io->writeln(sprintf(
            'Crawled %d URL(s): %d OK, %d other status, %d retry later, %d failed, %d skipped. Still due: %d',
            array_sum($counts),
            $counts['ok'],
            $counts['status'],
            $counts['retry'],
            $counts['failed'],
            $counts['skipped'],
            $this->urlRepository->countDue($this->configuration->maxAge, $site),
        ));

        foreach ($reports as $report) {
            $io->writeln($report->getSummary());
        }

        return Command::SUCCESS;
    }

    /**
     * @return array{ok: int, status: int, retry: int, failed: int, skipped: int}
     */
    private function crawl(int $limit, int $concurrency, float $deadline, ?string $site): array
    {
        $counts = ['ok' => 0, 'status' => 0, 'retry' => 0, 'failed' => 0, 'skipped' => 0];
        $processed = 0;
        $batchSize = $concurrency * 5;
        $maxAttempts = $this->configuration->maxAttempts;

        while ($processed < $limit && microtime(true) < $deadline) {
            $batch = $this->urlRepository->findDue(min($batchSize, $limit - $processed), $this->configuration->maxAge, $site);

            if ($batch === []) {
                break;
            }

            $uids = array_map(static fn($url): int => $url->uid, $batch);
            $this->urlRepository->claim($uids);
            $done = [];

            try {
                $this->crawler->crawl($batch, $concurrency, $this->configuration->delay, function (CrawlResult $result) use (&$counts, &$done, $maxAttempts): void {
                    $this->urlRepository->saveResult($result, $maxAttempts);
                    $done[$result->url->uid] = true;
                    $counts[match (true) {
                        $result->skipped => 'skipped',
                        $result->isSuccessful() => 'ok',
                        !$result->isRetryable() => 'status',
                        $result->url->attempts + 1 < $maxAttempts => 'retry',
                        default => 'failed',
                    }]++;
                });
            } finally {
                $this->urlRepository->release(array_values(array_diff($uids, array_keys($done))));
            }

            $processed += count($batch);
        }

        return $counts;
    }
}
