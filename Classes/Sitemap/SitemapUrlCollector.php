<?php

declare(strict_types=1);

namespace Ps14\Crawler\Sitemap;

use Ps14\Crawler\Http\RequestOptions;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * Collects the page URLs of the XML sitemap of a site language. Sitemap
 * indexes are resolved recursively; gzip-compressed sitemaps are supported.
 * Any failing sitemap throws, so callers never act on an incomplete list.
 */
final readonly class SitemapUrlCollector
{
    private const int MAX_DEPTH = 3;

    public function __construct(
        private RequestFactory $requestFactory,
        private RequestOptions $requestOptions,
    ) {}

    public function getSitemapUrl(SiteLanguage $language): string
    {
        $base = $language->getBase();

        if ($base->getScheme() === '' || $base->getHost() === '') {
            throw new SitemapException(sprintf('Base "%s" of language %d is not absolute', $base, $language->getLanguageId()), 1764619201);
        }

        return rtrim((string)$base, '/') . '/sitemap.xml';
    }

    /**
     * @return list<string> unique page URLs in sitemap order
     */
    public function collect(string $sitemapUrl): array
    {
        $urls = [];
        $this->collectRecursive($sitemapUrl, 0, $urls);

        return array_keys($urls);
    }

    /**
     * @param array<string, true> $urls
     */
    private function collectRecursive(string $sitemapUrl, int $depth, array &$urls): void
    {
        if ($depth > self::MAX_DEPTH) {
            throw new SitemapException(sprintf('Sitemap index nested too deep at "%s"', $sitemapUrl), 1764619202);
        }

        $document = $this->load($sitemapUrl);
        $root = $document->documentElement;

        if ($root === null) {
            throw new SitemapException(sprintf('Sitemap "%s" is empty', $sitemapUrl), 1764619203);
        }

        $locations = [];

        foreach ($document->getElementsByTagNameNS('*', 'loc') as $location) {
            $value = trim($location->textContent);

            if ($value !== '') {
                $locations[] = $value;
            }
        }

        if ($root->localName === 'sitemapindex') {
            $host = parse_url($sitemapUrl, PHP_URL_HOST);

            foreach ($locations as $location) {
                if (parse_url($location, PHP_URL_HOST) !== $host) {
                    throw new SitemapException(sprintf('Sitemap index "%s" points to another host: "%s"', $sitemapUrl, $location), 1764619209);
                }

                $this->collectRecursive($location, $depth + 1, $urls);
            }

            return;
        }

        if ($root->localName !== 'urlset') {
            throw new SitemapException(sprintf('"%s" is no sitemap (root element "%s")', $sitemapUrl, $root->localName), 1764619204);
        }

        foreach ($locations as $location) {
            $urls[$location] = true;
        }
    }

    private function load(string $sitemapUrl): \DOMDocument
    {
        try {
            $response = $this->requestFactory->request($sitemapUrl, 'GET', $this->requestOptions->get());
        } catch (\Throwable $exception) {
            throw new SitemapException(sprintf('Sitemap "%s" could not be fetched: %s', $sitemapUrl, $exception->getMessage()), 1764619205, $exception);
        }

        if ($response->getStatusCode() !== 200) {
            throw new SitemapException(sprintf('Sitemap "%s" answered with HTTP %d', $sitemapUrl, $response->getStatusCode()), 1764619206);
        }

        $body = (string)$response->getBody();

        if (str_starts_with($body, "\x1f\x8b")) {
            $body = gzdecode($body);

            if ($body === false) {
                throw new SitemapException(sprintf('Sitemap "%s" could not be decompressed', $sitemapUrl), 1764619207);
            }
        }

        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($body, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (!$loaded) {
            throw new SitemapException(sprintf('Sitemap "%s" is no valid XML', $sitemapUrl), 1764619208);
        }

        return $document;
    }
}
