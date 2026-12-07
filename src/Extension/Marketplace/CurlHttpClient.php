<?php

declare(strict_types=1);

namespace Zenith\Extension\Marketplace;

use Zenith\Zenith;

/**
 * HttpClient on PHP's cURL extension. Preferred over StreamHttpClient: when a
 * host has several addresses and one cannot be reached, cURL tries the next,
 * where PHP's stream wrapper gives up. Redirects may only lead to https, and
 * TLS certificates are verified.
 */
final class CurlHttpClient implements HttpClient
{
    public function __construct(
        private readonly int $timeoutSeconds = 30,
        private readonly int $connectTimeoutSeconds = 10,
    ) {
    }

    public static function isAvailable(): bool
    {
        return extension_loaded('curl');
    }

    public function get(string $url, int $maxBytes): string
    {
        if (!str_starts_with(strtolower($url), 'https://')) {
            throw new MarketplaceException(sprintf('Refusing to download "%s": only https addresses are allowed.', $url));
        }

        $body = '';
        $tooLarge = false;
        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => $this->connectTimeoutSeconds,
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'ZenithCMS/' . Zenith::VERSION . ' (+https://github.com/Subu-07/zenith-cms)',
            CURLOPT_HTTPHEADER => ['Accept: application/json, application/zip, */*'],
            CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$body, &$tooLarge, $maxBytes): int {
                if (strlen($body) + strlen($chunk) > $maxBytes) {
                    $tooLarge = true;

                    return 0; // Stops the transfer.
                }
                $body .= $chunk;

                return strlen($chunk);
            },
        ]);

        $ok = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $error = curl_error($handle);
        curl_close($handle);

        if ($tooLarge) {
            throw new MarketplaceException(sprintf('The download from %s is larger than %d MB.', self::host($url), intdiv($maxBytes, 1024 * 1024) ?: 1));
        }
        if ($ok === false) {
            throw new MarketplaceException(sprintf('Could not reach %s (%s).', self::host($url), $error !== '' ? $error : 'unknown error'));
        }
        if ($status < 200 || $status > 299) {
            throw new MarketplaceException(sprintf('%s answered with HTTP status %d.', self::host($url), $status));
        }

        return $body;
    }

    private static function host(string $url): string
    {
        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) ? $host : $url;
    }
}
