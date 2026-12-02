<?php

declare(strict_types=1);

namespace Ps14\Crawler\Report;

use Ps14\Crawler\Domain\RunRepository;
use Ps14\Crawler\Domain\UrlRepository;
use Ps14\Crawler\Event\AfterCrawlCompletedEvent;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Log\Channel;

/**
 * Builds run reports and completes runs whose URLs are all crawled: writes
 * the summary to sys_log (backend module "Log"), each problem to the log
 * file and dispatches AfterCrawlCompletedEvent.
 */
final readonly class ReportService
{
    private const int KEEP_RUNS_DAYS = 30;
    private const int SLOWEST_COUNT = 5;

    public function __construct(
        private RunRepository $runRepository,
        private UrlRepository $urlRepository,
        private SysLogRepository $sysLogRepository,
        private LogFileReader $logFileReader,
        private EventDispatcherInterface $eventDispatcher,
        private Context $context,
        #[Channel('ps14_crawler')]
        private LoggerInterface $logger,
    ) {}

    /**
     * @return list<RunReport> reports of the runs completed now
     */
    public function completeFinishedRuns(): array
    {
        $now = (int)$this->context->getPropertyFromAspect('date', 'timestamp');
        $reports = [];

        foreach ($this->runRepository->findOpen() as $run) {
            $runId = (string)$run['run_id'];

            if ($this->urlRepository->countPendingForRun($runId) > 0) {
                continue;
            }

            $report = $this->build([...$run, 'completed_at' => $now]);
            $this->runRepository->complete($runId, $now, count($report->failedUrls));
            $this->write($report);
            $this->eventDispatcher->dispatch(new AfterCrawlCompletedEvent($report));
            $reports[] = $report;
        }

        $this->runRepository->deleteCompletedBefore($now - self::KEEP_RUNS_DAYS * 86400);

        return $reports;
    }

    /**
     * @param array<string, mixed> $run row of tx_ps14crawler_run
     */
    public function build(array $run): RunReport
    {
        $runId = (string)$run['run_id'];
        $startedAt = (int)$run['started_at'];
        $completedAt = (int)$run['completed_at'];
        $urls = $this->urlRepository->findCrawledForRun($runId);
        $failed = [];
        $durations = [];

        foreach ($urls as $url) {
            $status = (int)$url['last_status_code'];
            $durations[(string)$url['url']] = (int)$url['last_duration_ms'];

            if ($status < 200 || $status >= 300) {
                $failed[] = ['url' => (string)$url['url'], 'status' => $status, 'error' => (string)$url['last_error']];
            }
        }

        arsort($durations);
        $slowest = [];

        foreach (array_slice($durations, 0, self::SLOWEST_COUNT, true) as $url => $duration) {
            $slowest[] = ['url' => (string)$url, 'duration' => $duration];
        }

        $until = $completedAt > 0 ? $completedAt : null;
        $sysLogErrors = $this->sysLogRepository->findErrorsSince($startedAt, until: $until);
        $logFileErrors = $this->logFileReader->findErrors($startedAt, $until);

        return new RunReport(
            $runId,
            (string)$run['source'],
            (string)$run['site'],
            $startedAt,
            $completedAt,
            (int)$run['url_count'],
            count($urls),
            $durations !== [] ? (int)round(array_sum($durations) / count($durations)) : 0,
            $failed,
            $slowest,
            $sysLogErrors,
            $this->sysLogRepository->countErrorsSince($startedAt, $until),
            $logFileErrors['errors'],
            $logFileErrors['count'],
        );
    }

    private function write(RunReport $report): void
    {
        $this->sysLogRepository->write($report->getSummary(), [
            'runId' => $report->runId,
            'failed' => count($report->failedUrls),
            'sysLogErrors' => $report->sysLogErrorCount,
            'logFileErrors' => $report->logFileErrorCount,
        ], $report->hasProblems());

        $this->logger->info($report->getSummary());

        foreach ($report->failedUrls as $failed) {
            $this->logger->warning('HTTP {status} {url} {error}', $failed);
        }

        foreach ($report->sysLogErrors as $error) {
            $this->logger->warning('sys_log ({count}x): {message}', $error);
        }

        foreach ($report->logFileErrors as $error) {
            $this->logger->warning('Log file ({count}x): {message}', $error);
        }
    }
}
