<?php

declare(strict_types=1);

namespace Ps14\Crawler\Service;

use Ps14\Crawler\Domain\UrlRepository;
use Ps14\Crawler\Event\ModifyUrlsEvent;
use Ps14\Crawler\Routing\PageResolver;
use Ps14\Crawler\Sitemap\SitemapUrlCollector;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Synchronizes the URL table with the XML sitemaps. A site language whose
 * sitemap fails keeps its stored URLs unchanged.
 */
final readonly class SyncService
{
    public function __construct(
        private SiteFinder $siteFinder,
        private SitemapUrlCollector $collector,
        private PageResolver $pageResolver,
        private UrlRepository $urlRepository,
        private EventDispatcherInterface $eventDispatcher,
    ) {}

    /**
     * @return list<SyncResult>
     */
    public function sync(?string $siteIdentifier = null, ?int $languageId = null): array
    {
        $results = [];

        foreach ($this->getSites($siteIdentifier) as $site) {
            foreach ($site->getLanguages() as $language) {
                if ($languageId === null || $language->getLanguageId() === $languageId) {
                    $results[] = $this->syncLanguage($site, $language);
                }
            }
        }

        return $results;
    }

    /**
     * @return list<Site>
     */
    public function getSites(?string $siteIdentifier = null): array
    {
        if ($siteIdentifier !== null) {
            return [$this->siteFinder->getSiteByIdentifier($siteIdentifier)];
        }

        return array_values($this->siteFinder->getAllSites());
    }

    private function syncLanguage(Site $site, SiteLanguage $language): SyncResult
    {
        $siteIdentifier = $site->getIdentifier();
        $languageId = $language->getLanguageId();
        $sitemapUrl = '';

        try {
            $sitemapUrl = $this->collector->getSitemapUrl($language);
            $urls = $this->collector->collect($sitemapUrl);
        } catch (\Throwable $exception) {
            return new SyncResult($siteIdentifier, $languageId, $sitemapUrl, error: $exception->getMessage());
        }

        $event = $this->eventDispatcher->dispatch(new ModifyUrlsEvent($site, $language, $urls));
        $host = $language->getBase()->getHost();
        $pageUids = [];

        foreach ($event->getUrls() as $url) {
            // Never crawl foreign hosts listed in a sitemap
            if (parse_url($url, PHP_URL_HOST) === $host) {
                $pageUids[$url] = $this->pageResolver->resolve($url);
            }
        }

        $counts = $this->urlRepository->synchronize($siteIdentifier, $languageId, $pageUids);

        return new SyncResult(
            $siteIdentifier,
            $languageId,
            $sitemapUrl,
            $counts['added'],
            $counts['removed'],
            $counts['total'],
            count(array_filter($pageUids, static fn(int $pageUid): bool => $pageUid === 0)),
        );
    }
}
