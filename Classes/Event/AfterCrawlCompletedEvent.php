<?php

declare(strict_types=1);

namespace Ps14\Crawler\Event;

use Ps14\Crawler\Report\RunReport;

/**
 * Dispatched once per run when none of its URLs is due anymore, after the
 * report was written to sys_log and the log file. Use it e.g. to send the
 * report by mail.
 */
final readonly class AfterCrawlCompletedEvent
{
    public function __construct(
        private RunReport $report,
    ) {}

    public function getReport(): RunReport
    {
        return $this->report;
    }
}
