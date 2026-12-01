<?php

declare(strict_types=1);

namespace Ps14\Crawler\Http;

use Ps14\Crawler\Configuration\CrawlerConfiguration;

/**
 * Guzzle options shared by all crawler requests (sitemaps and pages).
 *
 * Basic auth credentials come only from the environment (`.env`):
 * PS14_CRAWLER_AUTH as "user:password" (split at the first colon, the
 * password may contain colons). Sent only when user and password are set;
 * unprotected paths ignore the header.
 */
final readonly class RequestOptions
{
    public const string ENV_AUTH = 'PS14_CRAWLER_AUTH';

    public function __construct(
        private CrawlerConfiguration $configuration,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function get(): array
    {
        $options = [
            'http_errors' => false,
            'allow_redirects' => false,
            'timeout' => $this->configuration->timeout,
            'connect_timeout' => min(10, $this->configuration->timeout),
            'headers' => [
                'User-Agent' => $this->configuration->userAgent,
            ],
        ];

        $auth = getenv(self::ENV_AUTH);
        [$user, $password] = is_string($auth) ? array_pad(explode(':', $auth, 2), 2, '') : ['', ''];

        if ($user !== '' && $password !== '') {
            $options['auth'] = [$user, $password];
        }

        return $options;
    }
}
