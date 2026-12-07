<?php

declare(strict_types=1);

namespace Zenith\Tests\Support;

use Zenith\Extension\Marketplace\HttpClient;
use Zenith\Extension\Marketplace\MarketplaceException;

/** Answers marketplace downloads from memory and records what was asked for. */
final class FakeHttpClient implements HttpClient
{
    /** @var array<string, string|MarketplaceException> */
    public array $responses = [];

    /** @var list<string> */
    public array $requested = [];

    public function get(string $url, int $maxBytes): string
    {
        $this->requested[] = $url;
        $response = $this->responses[$url] ?? new MarketplaceException(sprintf('%s answered with HTTP status 404.', parse_url($url, PHP_URL_HOST)));
        if ($response instanceof MarketplaceException) {
            throw $response;
        }

        return $response;
    }
}
