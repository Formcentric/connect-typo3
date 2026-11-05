<?php

declare(strict_types=1);

namespace Formcentric\Connect\Api;

use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Http\RequestFactory;

/**
 * Obtains access tokens via the Keycloak password grant and caches them until shortly before expiry.
 */
class TokenProvider
{
    private const CACHE_PREFIX = 'token_';
    private const EXPIRY_MARGIN = 30;
    private const AUTH_CLIENT_ID = 'api';

    public function __construct(
        private readonly RequestFactory $requestFactory,
        private readonly FrontendInterface $cache,
    ) {}

    public function getToken(ApiSettings $settings): string
    {
        $cacheIdentifier = self::CACHE_PREFIX . $settings->cacheKey();
        $token = $this->cache->get($cacheIdentifier);
        if (is_string($token) && $token !== '') {
            return $token;
        }

        try {
            $response = $this->requestFactory->request($settings->authUri(), 'POST', [
                'headers' => [
                    'Content-Type' => 'application/x-www-form-urlencoded',
                    'Accept' => 'application/json',
                    'User-Agent' => $settings->userAgent,
                ],
                'body' => http_build_query([
                    'grant_type' => 'password',
                    'username' => $settings->clientId,
                    'password' => $settings->clientSecret,
                    'client_id' => self::AUTH_CLIENT_ID,
                ]),
                'timeout' => $settings->timeout,
                'http_errors' => false,
            ]);
        } catch (\Throwable $e) {
            throw new ApiException('Token request to Formcentric Cloud failed: ' . $e->getMessage(), 1730000001, $e);
        }

        $data = json_decode((string)$response->getBody(), true);
        if ($response->getStatusCode() !== 200) {
            $detail = is_array($data) ? (string)($data['error_description'] ?? $data['error'] ?? '') : '';
            throw new ApiException(
                sprintf('Authentication at Formcentric Cloud failed with status %d%s', $response->getStatusCode(), $detail !== '' ? ': ' . $detail : '.'),
                1730000002
            );
        }

        $token = $data['access_token'] ?? null;
        if (!is_string($token) || $token === '') {
            throw new ApiException('Token response contains no access token.', 1730000003);
        }

        $lifetime = max(1, (int)($data['expires_in'] ?? 60) - self::EXPIRY_MARGIN);
        $this->cache->set($cacheIdentifier, $token, [], $lifetime);

        return $token;
    }
}
