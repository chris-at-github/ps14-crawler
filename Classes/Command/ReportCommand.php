<?php

declare(strict_types=1);

namespace Ps14\Crawler\Command;

use Ps14\Crawler\Configuration\CrawlerConfiguration;
use Ps14\Crawler\Domain\RunRepository;
use Ps14\Crawler\Domain\UrlRepository;
use Ps14\Crawler\Report\ReportService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Shows the overall crawler state and the report of a run (default: the
 * latest completed run).
 */
#[AsCommand(name: 'crawler:report', description: 'Shows the crawler state and the report of a run')]
final class ReportCommand extends Command
{
    public function __construct(
        private readonly CrawlerConfiguration $configuration,
        private readonly RunRepository $runRepository,
        private readonly UrlRepository $urlRepository,
        private readonly ReportService $reportService,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this
            ->addOption('run', null, InputOption::VALUE_REQUIRED, 'Run id (default: latest completed run)')
            ->addOption('failing', null, InputOption::VALUE_NONE, 'List all URLs whose last answer was not 2xx');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $statistics = $this->urlRepository->getStatistics($this->configuration->maxAge);

        $io->section('State');
        $io->definitionList(
            ['URLs' => $statistics['total']],
            ['Due' => $statistics['due']],
            ['Never crawled' => $statistics['never']],
            ['Last answer not 2xx' => $statistics['failing']],
        );

        if ($input->getOption('failing')) {
            $io->section('URLs whose last answer was not 2xx');
            $io->table(['Status', 'URL', 'Error'], array_map(
                static fn(array $row): array => [$row['last_status_code'], $row['url'], (string)$row['last_error']],
                $this->urlRepository->findFailing(1000),
            ));
        }

        $runId = $input->getOption('run');
        $run = $this->runRepository->find(is_string($runId) ? $runId : null);

        if ($run === null) {
            $io->note(is_string($runId) ? sprintf('Run "%s" not found', $runId) : 'No completed run yet');

            return is_string($runId) ? Command::FAILURE : Command::SUCCESS;
        }

        $report = $this->reportService->build($run);
        $io->section(sprintf('Run %s', $report->runId));
        $io->definitionList(
            ['Source' => $report->source . ($report->site !== '' ? ' (' . $report->site . ')' : '')],
            ['Started' => date('Y-m-d H:i:s', $report->startedAt)],
            ['Completed' => $report->completedAt > 0 ? date('Y-m-d H:i:s', $report->completedAt) : 'not yet'],
            ['URLs due at start' => $report->urlCount],
            ['URLs crawled' => $report->crawledCount],
            ['Average' => $report->averageDuration . ' ms'],
            ['Not 2xx' => count($report->failedUrls)],
            ['Errors in sys_log' => $report->sysLogErrorCount],
            ['Warnings/errors in log files' => $report->logFileErrorCount],
        );

        if ($report->failedUrls !== []) {
            $io->table(['Status', 'URL', 'Error'], array_map(
                static fn(array $row): array => [$row['status'], $row['url'], $row['error']],
                $report->failedUrls,
            ));
        }

        if ($report->slowestUrls !== []) {
            $io->table(['Slowest (ms)', 'URL'], array_map(
                static fn(array $row): array => [$row['duration'], $row['url']],
                $report->slowestUrls,
            ));
        }

        if ($report->sysLogErrors !== []) {
            $io->table(['Count', 'sys_log error (grouped)'], array_map(
                static fn(array $row): array => [$row['count'], $row['message']],
                $report->sysLogErrors,
            ));
        }

        if ($report->logFileErrors !== []) {
            $io->table(['Count', 'Log file warning/error (grouped)'], array_map(
                static fn(array $row): array => [$row['count'], $row['message']],
                $report->logFileErrors,
            ));
        }

        return Command::SUCCESS;
    }
}
