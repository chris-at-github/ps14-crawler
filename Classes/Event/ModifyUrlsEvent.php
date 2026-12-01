<?php

declare(strict_types=1);

namespace Ps14\Crawler\Event;

use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * Dispatched when the URLs of a site language are synchronized with its
 * sitemap, before they are stored. Listeners may add or remove URLs.
 */
final class ModifyUrlsEvent
{
    /**
     * @param list<string> $urls
     */
    public function __construct(
        private readonly Site $site,
        private readonly SiteLanguage $language,
        private array $urls,
    ) {}

    public function getSite(): Site
    {
        return $this->site;
    }

    public function getLanguage(): SiteLanguage
    {
        return $this->language;
    }

    /**
     * @return list<string>
     */
    public function getUrls(): array
    {
        return $this->urls;
    }

    /**
     * @param list<string> $urls
     */
    public function setUrls(array $urls): void
    {
        $this->urls = array_values(array_unique($urls));
    }

    public function addUrl(string $url): void
    {
        if (!in_array($url, $this->urls, true)) {
            $this->urls[] = $url;
        }
    }

    public function removeUrl(string $url): void
    {
        $this->urls = array_values(array_filter($this->urls, static fn(string $existing): bool => $existing !== $url));
    }
}
