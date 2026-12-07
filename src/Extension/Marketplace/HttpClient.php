<?php

declare(strict_types=1);

namespace Zenith\Extension\Marketplace;

/** Downloads the marketplace registry and packages. Tests replace it with a fake. */
interface HttpClient
{
    /**
     * The body of a successful (2xx) GET response.
     *
     * @throws MarketplaceException When the URL is not https, the request fails,
     *                              or the body is longer than $maxBytes.
     */
    public function get(string $url, int $maxBytes): string;
}
