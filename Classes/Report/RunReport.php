<?php

declare(strict_types=1);

namespace Ps14\Crawler\Report;

/**
 * Result of a completed run: URLs that did not answer with 2xx, the
 * slowest URLs and the new errors in sys_log and in the TYPO3 log files
 * since the run started.
 */
final readonly class RunReport
{
    /**
     * @param list<array{url: string, status: int, error: string}> $failedUrls
     * @param list<array{url: string, duration: int}> $slowestUrls
     * @param list<array{message: string, count: int}> $sysLogErrors grouped by message
     * @param list<array{message: string, count: int}> $logFileErrors grouped by level, component and message
     */
    public function __construct(
        public string $runId,
        public string $source,
        public string $site,
        public int $startedAt,
        public int $completedAt,
        public int $urlCount,
        public int $crawledCount,
        public int $averageDuration,
        public array $failedUrls,
        public array $slowestUrls,
        public array $sysLogErrors,
        public int $sysLogErrorCount,
        public array $logFileErrors = [],
        public int $logFileErrorCount = 0,
    ) {}

    public function hasProblems(): bool
    {
        return $this->failedUrls !== [] || $this->sysLogErrorCount > 0 || $this->logFileErrorCount > 0;
    }

    public function getSummary(): string
    {
        return sprintf(
            'Crawler run "%s"%s: %d URL(s) crawled in %s, %d not OK, %d new error(s) in sys_log, %d in log files, average %d ms. Details: crawler:report --run=%s',
            $this->source,
            $this->site !== '' ? ' (' . $this->site . ')' : '',
            $this->crawledCount,
            $this->formatDuration($this->completedAt - $this->startedAt),
            count($this->failedUrls),
            $this->sysLogErrorCount,
            $this->logFileErrorCount,
            $this->averageDuration,
            $this->runId,
        );
    }

    private function formatDuration(int $seconds): string
    {
        return $seconds >= 60 ? sprintf('%d min %d s', intdiv($seconds, 60), $seconds % 60) : sprintf('%d s', $seconds);
    }
}
