<?php

declare(strict_types=1);

namespace PhpOsrm;

use PhpOsrm\Exception\ConfigurationException;

final readonly class Authentication
{
    private function __construct(
        public string $name,
        #[\SensitiveParameter] public string $value,
        public bool $inQuery = false,
    ) {
        if (
            !preg_match('/^[a-zA-Z0-9._-]+$/D', $name)
            || trim($value) === ''
            || preg_match('/[\x00-\x1f\x7f]/', $value)
        ) {
            throw new ConfigurationException('Invalid authentication name or value.');
        }
    }

    public static function header(string $name, #[\SensitiveParameter] string $value): self
    {
        if (in_array(strtolower($name), ['host', 'content-length', 'transfer-encoding', 'connection'], true)) {
            throw new ConfigurationException('Reserved HTTP header.');
        }

        return new self($name, $value);
    }

    public static function query(string $name, #[\SensitiveParameter] string $value): self
    {
        return new self($name, $value, true);
    }

    public static function bearer(#[\SensitiveParameter] string $token): self
    {
        if (trim($token) === '') {
            throw new ConfigurationException('Missing bearer token.');
        }

        return new self('Authorization', 'Bearer ' . $token);
    }

    public static function basic(string $username, #[\SensitiveParameter] string $password): self
    {
        if ($username === '' || str_contains($username, ':')) {
            throw new ConfigurationException('Invalid basic authentication username.');
        }

        return new self('Authorization', 'Basic ' . base64_encode("$username:$password"));
    }

    /** @return array{name: string} */
    public function __debugInfo(): array
    {
        return ['name' => $this->name];
    }
}
