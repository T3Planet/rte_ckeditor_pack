<?php

declare(strict_types=1);

namespace T3Planet\RteCkeditorPack\Service;

use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class TokenUrlValidator
{
    protected RequestFactory $requestFactory;

    public function __construct()
    {
        $this->requestFactory = GeneralUtility::makeInstance(RequestFactory::class);
    }

    /**
     * Check URL response status without allowing SSRF to private/metadata hosts.
     *
     * @return bool True if status 200, false otherwise
     */
    public function validateUrl(string $url): bool
    {
        if (!$this->isSafePublicHttpUrl($url)) {
            return false;
        }

        try {
            $response = $this->requestFactory->request($url, 'GET', [
                'allow_redirects' => [
                    'max' => 3,
                    'on_redirect' => function ($request, $response, $uri) {
                        if (!$this->isSafePublicHttpUrl((string)$uri)) {
                            throw new \RuntimeException('Redirect target is not allowed');
                        }
                    },
                ],
                'timeout' => 5,
            ]);
            if ($response->getStatusCode() === 200) {
                return true;
            }
        } catch (ClientException|ConnectException|RequestException|\RuntimeException) {
            return false;
        }

        return false;
    }

    public function isSafePublicHttpUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (!is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        if ($scheme !== 'https' && $scheme !== 'http') {
            return false;
        }

        $host = strtolower((string)($parts['host'] ?? ''));
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.localhost')) {
            return false;
        }

        $blockedSuffixes = [
            '.local',
            '.internal',
            '.intranet',
            '.lan',
        ];
        foreach ($blockedSuffixes as $suffix) {
            if (str_ends_with($host, $suffix)) {
                return false;
            }
        }

        if ($host === 'metadata.google.internal') {
            return false;
        }

        // Block literal private/reserved IPs.
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return $this->isPublicIp($host);
        }

        // Resolve DNS and reject if any A/AAAA is private (DNS rebinding mitigation).
        $resolved = @gethostbynamel($host);
        if (!is_array($resolved) || $resolved === []) {
            // No A record — still allow hostname for IPv6-only hosts after AAAA check below.
            $resolved = [];
        }
        foreach ($resolved as $ip) {
            if (!$this->isPublicIp($ip)) {
                return false;
            }
        }

        if (function_exists('dns_get_record')) {
            $aaaa = @dns_get_record($host, DNS_AAAA) ?: [];
            foreach ($aaaa as $record) {
                $ipv6 = (string)($record['ipv6'] ?? '');
                if ($ipv6 !== '' && !$this->isPublicIp($ipv6)) {
                    return false;
                }
            }
        }

        return true;
    }

    private function isPublicIp(string $ip): bool
    {
        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) !== false;
    }
}
