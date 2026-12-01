<?php

declare(strict_types=1);

namespace Ps14\Crawler\Http;

use Ps14\Crawler\Configuration\CrawlerConfiguration;

/**
 * Guzzle options shared by all crawler requests (sitemaps and pages).
 *
 * Basic auth credentials come only from the environment (`.env`):
 * PS14_CRAWLER_AUTH_USER and PS14_CRAWLER_AUTH_PASSWORD. They are sent only
 * when both are set; unprotected paths ignore the header.
 */
final readonly class RequestOptions
{
    public const string ENV_USER = 'PS14_CRAWLER_AUTH_USER';
    public const string ENV_PASSWORD = 'PS14_CRAWLER_AUTH_PASSWORD';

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

        $user = getenv(self::ENV_USER);
        $password = getenv(self::ENV_PASSWORD);

        if (is_string($user) && $user !== '' && is_string($password) && $password !== '') {
            $options['auth'] = [$user, $password];
        }

        return $options;
    }
}
