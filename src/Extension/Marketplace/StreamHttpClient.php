<?php

declare(strict_types=1);

namespace Zenith\Extension\Marketplace;

use Zenith\Zenith;

/**
 * HttpClient on PHP's https stream wrapper: needs only the openssl
 * extension, no cURL. TLS certificates are verified.
 */
final class StreamHttpClient implements HttpClient
{
    public function __construct(private readonly int $timeoutSeconds = 20)
    {
    }

    public function get(string $url, int $maxBytes): string
    {
        if (!str_starts_with(strtolower($url), 'https://')) {
            throw new MarketplaceException(sprintf('Refusing to download "%s": only https addresses are allowed.', $url));
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => $this->timeoutSeconds,
                'follow_location' => 1,
                'max_redirects' => 5,
                'ignore_errors' => true,
                'header' => "Accept: application/json, application/zip, */*\r\n",
                'user_agent' => 'ZenithCMS/' . Zenith::VERSION . ' (+https://github.com/Subu-07/zenith-cms)',
            ],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);

        $handle = @fopen($url, 'rb', false, $context);
        if ($handle === false) {
            $error = error_get_last()['message'] ?? 'unknown error';
            throw new MarketplaceException(sprintf('Could not reach %s (%s).', self::host($url), $error));
        }

        try {
            $status = self::status(stream_get_meta_data($handle)['wrapper_data'] ?? []);
            if ($status < 200 || $status > 299) {
                throw new MarketplaceException(sprintf('%s answered with HTTP status %d.', self::host($url), $status));
            }

            $body = '';
            while (!feof($handle)) {
                $chunk = fread($handle, 65536);
                if ($chunk === false) {
                    throw new MarketplaceException(sprintf('The download from %s was interrupted.', self::host($url)));
                }
                $body .= $chunk;
                if (strlen($body) > $maxBytes) {
                    throw new MarketplaceException(sprintf('The download from %s is larger than %d MB.', self::host($url), intdiv($maxBytes, 1024 * 1024) ?: 1));
                }
            }

            return $body;
        } finally {
            fclose($handle);
        }
    }

    /**
     * The status of the last response: after redirects the headers of every
     * response are listed, the final one last.
     *
     * @param mixed $headers
     */
    private static function status(mixed $headers): int
    {
        $status = 0;
        foreach (is_array($headers) ? $headers : [] as $line) {
            if (is_string($line) && preg_match('~^HTTP/\S+\s+(\d{3})~', $line, $match) === 1) {
                $status = (int) $match[1];
            }
        }

        return $status;
    }

    private static function host(string $url): string
    {
        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) ? $host : $url;
    }
}
