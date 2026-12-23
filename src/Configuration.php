<?php

declare(strict_types=1);

namespace PhpOsrm;

use PhpOsrm\Exception\ConfigurationException;

final readonly class Configuration
{
    public string $baseUrl;

    public function __construct(
        #[\SensitiveParameter] string $baseUrl,
        public ?Authentication $authentication = null,
    ) {
        $parts = parse_url($baseUrl);
        if (
            !isset($parts['host'], $parts['scheme'])
            || !in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['query']) || isset($parts['fragment'])
            || str_contains($baseUrl, '\\')
            || filter_var($baseUrl, FILTER_VALIDATE_URL) === false
            || ($parts['port'] ?? 1) === 0
        ) {
            throw new ConfigurationException('Expected an HTTP(S) base URL without credentials, query or fragment.');
        }

        $this->baseUrl = rtrim($baseUrl, '/');
    }
}
