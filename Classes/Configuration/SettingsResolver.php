<?php

declare(strict_types=1);

namespace Formcentric\Connect\Configuration;

use Formcentric\Connect\Api\ApiSettings;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteInterface;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

/**
 * Resolves the Formcentric credentials of a site. Site settings take precedence over the extension configuration.
 */
class SettingsResolver
{
    public const SETTING_CLIENT_ID = 'formcentric.connect.clientId';
    public const SETTING_CLIENT_SECRET = 'formcentric.connect.clientSecret';
    public const SETTING_HOST = 'formcentric.connect.host';

    public function __construct(
        private readonly ExtensionConfiguration $extensionConfiguration,
        private readonly SiteFinder $siteFinder,
    ) {}

    public function forSite(?SiteInterface $site): ApiSettings
    {
        $clientId = '';
        $clientSecret = '';
        $host = '';
        if ($site instanceof Site) {
            $settings = $site->getSettings();
            $clientId = (string)$settings->get(self::SETTING_CLIENT_ID, '');
            $clientSecret = (string)$settings->get(self::SETTING_CLIENT_SECRET, '');
            $host = (string)$settings->get(self::SETTING_HOST, '');
        }

        $extensionSettings = $this->extensionSettings();
        if ($clientId === '') {
            $clientId = (string)($extensionSettings['clientId'] ?? '');
        }
        if ($clientSecret === '') {
            $clientSecret = (string)($extensionSettings['clientSecret'] ?? '');
        }
        if ($host === '') {
            $host = (string)($extensionSettings['host'] ?? '');
        }

        return ApiSettings::create($clientId, $clientSecret, $host, $this->userAgent());
    }

    public function forPageId(int $pageId): ApiSettings
    {
        try {
            $site = $this->siteFinder->getSiteByPageId($pageId);
        } catch (SiteNotFoundException) {
            $site = null;
        }
        return $this->forSite($site);
    }

    /**
     * @return array<string, mixed>
     */
    private function extensionSettings(): array
    {
        try {
            $settings = $this->extensionConfiguration->get('formcentric_connect');
        } catch (\Throwable) {
            return [];
        }
        return is_array($settings) ? $settings : [];
    }

    private function userAgent(): string
    {
        return sprintf(
            'FormcentricConnect/%s TYPO3/%s',
            ExtensionManagementUtility::getExtensionVersion('formcentric_connect') ?: 'unknown',
            (new Typo3Version())->getVersion()
        );
    }
}
