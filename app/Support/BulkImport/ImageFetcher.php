<?php

namespace App\Support\BulkImport;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Downloads a product image from a URL a seller typed in a file. The URL is untrusted, so: http(s) only on the default
 * ports, the host must resolve to public addresses only (no loopback, private, link-local or reserved ranges, which
 * keeps the server's own network out of reach), the connection is pinned to the address that was checked, every
 * redirect is checked again, and the body is capped and must really be an image.
 */
class ImageFetcher
{
    public const MAX_BYTES = 2097152;

    private const MIMES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];

    private const MAX_REDIRECTS = 3;

    /** @param (callable(string): list<string>)|null $resolver host => IP addresses; replaced in tests */
    public function __construct(private $resolver = null)
    {
    }

    /** @return array{0: string, 1: string} image bytes and file extension */
    public function fetch(string $url, array $extensions = ['jpg', 'png', 'webp', 'gif']): array
    {
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            [$host, $port, $ip] = $this->check($url);

            try {
                $response = Http::timeout(10)->connectTimeout(5)->withoutRedirecting()
                    ->withOptions(['stream' => true, 'curl' => [CURLOPT_RESOLVE => ["$host:$port:$ip"]]])
                    ->withHeaders(['Accept' => 'image/*', 'User-Agent' => 'RemartImporter/1.0'])
                    ->get($url);
            } catch (Throwable) {
                throw new ImageFetchException('the server did not answer in time');
            }

            if ($response->redirect()) {
                $next = $response->header('Location');
                if ($next === '' || $hop === self::MAX_REDIRECTS) {
                    throw new ImageFetchException('too many redirects');
                }
                $url = $this->absolute($url, $next);
                continue;
            }
            if (! $response->successful()) {
                throw new ImageFetchException('the server answered '.$response->status());
            }

            return $this->image($response, $extensions);
        }

        throw new ImageFetchException('too many redirects');
    }

    /** @return array{0: string, 1: int, 2: string} host, port and the public address to connect to */
    private function check(string $url): array
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = $parts['host'] ?? '';
        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            throw new ImageFetchException('only plain http(s) links are allowed');
        }
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        if (! in_array($port, [80, 443], true)) {
            throw new ImageFetchException('only the standard web ports are allowed');
        }

        $host = trim($host, '[]');
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $this->resolve($host);
        if (! $ips) {
            throw new ImageFetchException('the address could not be found');
        }
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new ImageFetchException('that address is not a public website');
            }
        }

        return [$host, $port, $ips[0]];
    }

    /** @return list<string> */
    private function resolve(string $host): array
    {
        if ($this->resolver) {
            return ($this->resolver)($host);
        }
        $ips = [];
        foreach (@dns_get_record($host, DNS_A | DNS_AAAA) ?: [] as $record) {
            $ips[] = $record['ip'] ?? $record['ipv6'] ?? null;
        }

        return array_values(array_filter($ips));
    }

    private function absolute(string $base, string $location): string
    {
        if (preg_match('#^https?://#i', $location)) {
            return $location;
        }
        $p = parse_url($base);
        $origin = $p['scheme'].'://'.$p['host'].(isset($p['port']) ? ':'.$p['port'] : '');

        return str_starts_with($location, '/') ? $origin.$location : $origin.rtrim(dirname($p['path'] ?? '/'), '/').'/'.$location;
    }

    /** @return array{0: string, 1: string} */
    private function image($response, array $extensions): array
    {
        $length = (int) $response->header('Content-Length');
        if ($length > self::MAX_BYTES) {
            throw new ImageFetchException('the image is larger than '.(self::MAX_BYTES / 1048576).' MB');
        }

        $body = $response->toPsrResponse()->getBody();
        $data = '';
        while (! $body->eof()) {
            $data .= $body->read(8192);
            if (strlen($data) > self::MAX_BYTES) {
                throw new ImageFetchException('the image is larger than '.(self::MAX_BYTES / 1048576).' MB');
            }
        }

        $info = @getimagesizefromstring($data);
        $mime = $info['mime'] ?? null;
        if (! $mime || ! isset(self::MIMES[$mime]) || ! in_array(self::MIMES[$mime], $extensions, true)) {
            throw new ImageFetchException('the link is not a '.strtoupper(implode(', ', $extensions)).' image');
        }

        return [$data, self::MIMES[$mime]];
    }
}
