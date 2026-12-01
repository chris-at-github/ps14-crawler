<?php

declare(strict_types=1);

namespace Ps14\Crawler\Routing;

use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Routing\SiteMatcher;
use TYPO3\CMS\Core\Routing\SiteRouteResult;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Resolves a frontend URL to the uid of the page that renders it (for
 * records such as news: the detail page). Needed to make the URLs of a page
 * due when its page cache is cleared.
 */
final readonly class PageResolver
{
    public function __construct(
        private SiteMatcher $siteMatcher,
    ) {}

    /**
     * @return int page uid, 0 if the URL cannot be resolved
     */
    public function resolve(string $url): int
    {
        try {
            $request = new ServerRequest($url, 'GET');
            parse_str($request->getUri()->getQuery(), $queryParams);
            $request = $request->withQueryParams($queryParams);
            $routeResult = $this->siteMatcher->matchRequest($request);

            if (!$routeResult instanceof SiteRouteResult || !$routeResult->getSite() instanceof Site) {
                return 0;
            }

            $pageArguments = $routeResult->getSite()->getRouter()->matchRequest($request, $routeResult);

            return $pageArguments instanceof PageArguments ? $pageArguments->getPageId() : 0;
        } catch (\Throwable) {
            return 0;
        }
    }
}
