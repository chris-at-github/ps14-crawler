<?php

declare(strict_types=1);

namespace Ps14\Crawler\Command;

use Ps14\Crawler\Service\SyncService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;

/**
 * Synchronizes the URL table with the XML sitemaps: adds new URLs (due
 * immediately) and removes URLs that are no longer listed. Run it nightly.
 */
#[AsCommand(name: 'crawler:sync', description: 'Synchronizes the crawler URLs with the XML sitemaps')]
final class SyncCommand extends Command
{
    public function __construct(
        private readonly SyncService $syncService,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this
            ->addOption('site', null, InputOption::VALUE_REQUIRED, 'Site identifier (default: all sites)')
            ->addOption('language', null, InputOption::VALUE_REQUIRED, 'Language id (default: all languages)');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $site = $input->getOption('site');
        $language = $input->getOption('language');
        try {
            $results = $this->syncService->sync(
                is_string($site) ? $site : null,
                is_numeric($language) ? (int)$language : null,
            );
        } catch (SiteNotFoundException $exception) {
            $io->error($exception->getMessage());

            return Command::INVALID;
        }

        $rows = [];
        $failed = false;

        foreach ($results as $result) {
            $failed = $failed || !$result->isSuccessful();
            $rows[] = [
                $result->site,
                $result->language,
                $result->sitemapUrl,
                $result->isSuccessful() ? $result->added : '-',
                $result->isSuccessful() ? $result->removed : '-',
                $result->isSuccessful() ? $result->total : '-',
                $result->isSuccessful() ? $result->unresolved : '-',
                $result->error ?? 'OK',
            ];
        }

        $io->table(['Site', 'Language', 'Sitemap', 'Added', 'Removed', 'Total', 'No page', 'Result'], $rows);

        if ($failed) {
            $io->error('At least one sitemap failed, its URLs were kept unchanged');

            return Command::FAILURE;
        }

        $io->success(sprintf('%d site language(s) synchronized', count($results)));

        return Command::SUCCESS;
    }
}
