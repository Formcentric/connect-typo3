<?php

declare(strict_types=1);

namespace Formcentric\Connect\Api;

/**
 * Connection settings of one Formcentric Cloud tenant.
 */
final class ApiSettings
{
    public const DEFAULT_HOST = 'formcentric.com';
    private const HOST_PATTERN = '/(formcentric\.(?:dev|show|com))$/';
    private const DEFAULT_USER_AGENT = 'FormcentricConnect TYPO3';

    public function __construct(
        public readonly string $clientId,
        public readonly string $clientSecret,
        public readonly string $host,
        public readonly string $userAgent = self::DEFAULT_USER_AGENT,
        public readonly int $timeout = 30,
    ) {}

    /**
     * Derives the host from the client ID suffix unless an explicit host is given.
     */
    public static function create(string $clientId, string $clientSecret, string $host = '', string $userAgent = ''): self
    {
        $clientId = trim($clientId);
        $host = trim($host);
        if ($host === '') {
            $host = preg_match(self::HOST_PATTERN, $clientId, $matches) === 1 ? $matches[1] : self::DEFAULT_HOST;
        }
        return new self($clientId, trim($clientSecret), $host, $userAgent !== '' ? $userAgent : self::DEFAULT_USER_AGENT);
    }

    public function isConfigured(): bool
    {
        return $this->clientId !== '' && $this->clientSecret !== '';
    }

    public function apiUri(): string
    {
        return sprintf('https://api.%s/cms', $this->host);
    }

    public function authUri(): string
    {
        return sprintf('https://login.%s/realms/formcentric/protocol/openid-connect/token', $this->host);
    }

    public function scriptUri(): string
    {
        return sprintf('https://form.%s/form/formcentric.js', $this->host);
    }

    public function editorUri(): string
    {
        return sprintf('https://editor.%s/', $this->host);
    }

    public function formEditUri(string $formId): string
    {
        return $this->editorUri() . 'forms/all/' . rawurlencode($formId) . '/create';
    }

    public function cacheKey(): string
    {
        return md5($this->host . '|' . $this->clientId);
    }
}
