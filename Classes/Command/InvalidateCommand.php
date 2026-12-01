<?php

declare(strict_types=1);

namespace Ps14\Crawler\Command;

use Ps14\Crawler\Domain\Source;
use Ps14\Crawler\Service\InvalidationService;
use Ps14\Crawler\Service\SyncService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Makes URLs due again, e.g. after a deploy or by hand. Fetching is left to
 * crawler:run.
 */
#[AsCommand(name: 'crawler:invalidate', description: 'Makes crawler URLs due again')]
final class InvalidateCommand extends Command
{
    public function __construct(
        private readonly InvalidationService $invalidationService,
        private readonly SyncService $syncService,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this
            ->addOption('site', null, InputOption::VALUE_REQUIRED, 'Site identifier (default: all sites)')
            ->addOption('language', null, InputOption::VALUE_REQUIRED, 'Language id (default: all languages)')
            ->addOption('page', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Page uid (repeatable)')
            ->addOption('source', null, InputOption::VALUE_REQUIRED, 'Trigger: ' . implode(', ', array_column(Source::cases(), 'value')), Source::Manual->value)
            ->addOption('priority', null, InputOption::VALUE_NONE, 'Crawl these URLs before all others')
            ->addOption('sync', null, InputOption::VALUE_NONE, 'Synchronize with the sitemaps first');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $site = $input->getOption('site');
        $site = is_string($site) ? $site : null;
        $language = $input->getOption('language');
        $language = is_numeric($language) ? (int)$language : null;
        $source = Source::tryFrom((string)$input->getOption('source'));

        if ($site !== null && !in_array($site, array_map(static fn(Site $existing): string => $existing->getIdentifier(), $this->syncService->getSites()), true)) {
            $io->error(sprintf('Unknown site "%s"', $site));

            return Command::INVALID;
        }

        if ($source === null) {
            $io->error('Unknown source');

            return Command::INVALID;
        }

        $pageUids = array_values(array_filter(
            array_map(intval(...), (array)$input->getOption('page')),
            static fn(int $pageUid): bool => $pageUid > 0,
        ));

        if ($input->getOption('sync')) {
            foreach ($this->syncService->sync($site, $language) as $result) {
                if (!$result->isSuccessful()) {
                    $io->warning(sprintf('%s/%d: %s', $result->site, $result->language, $result->error));
                }
            }
        }

        $result = $this->invalidationService->invalidate($source, $site, $language, $pageUids, (bool)$input->getOption('priority'));
        $io->success(sprintf('%d URL(s) due (run %s)', $result['count'], $result['runId']));

        return Command::SUCCESS;
    }
}
