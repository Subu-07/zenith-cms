<?php

declare(strict_types=1);

namespace Zenith\Tests\Http;

use Zenith\Tests\TestCase;
use Zenith\Zenith;

final class SiteTest extends TestCase
{
    public function testTheHomePageLoads(): void
    {
        $response = $this->request('GET', '/');

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('text/html', $response->getHeaderLine('Content-Type'));
        self::assertStringContainsString('Your Zenith CMS site is running', (string) $response->getBody());
        self::assertStringContainsString('href="/admin"', (string) $response->getBody());
    }

    public function testResponsesHaveSecurityHeaders(): void
    {
        $response = $this->request('GET', '/');

        self::assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
        self::assertStringContainsString("default-src 'self'", $response->getHeaderLine('Content-Security-Policy'));
    }

    public function testTheHealthEndpointAnswersWithJson(): void
    {
        $response = $this->request('GET', '/api/health');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['status' => 'ok', 'version' => Zenith::VERSION], self::json($response));
    }

    public function testMissingPagesUseTheErrorTemplate(): void
    {
        $response = $this->request('GET', '/nowhere');

        self::assertSame(404, $response->getStatusCode());
        self::assertStringContainsString('<h1>Page not found</h1>', (string) $response->getBody());
    }
}
