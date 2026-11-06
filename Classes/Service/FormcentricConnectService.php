<?php

declare(strict_types=1);

namespace Formcentric\Connect\Service;

use Formcentric\Connect\Api\ApiException;
use Formcentric\Connect\Api\ApiSettings;
use Formcentric\Connect\Api\FormcentricCmsApiClient;
use Formcentric\Connect\Api\Model\Folder;
use Formcentric\Connect\Api\Model\Form;
use Formcentric\Connect\Api\Model\PagedResult;
use Formcentric\Connect\Configuration\SettingsResolver;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Site\Entity\SiteInterface;

/**
 * Entry point for all Formcentric Cloud access within the extension.
 */
class FormcentricConnectService
{
    public const CACHE_IDENTIFIER = 'formcentric_connect';
    private const FORM_CACHE_LIFETIME = 300;
    private const FAILURE_CACHE_LIFETIME = 60;
    private const FAILURE_MARKER = 'unavailable';
    private const PAGE_SIZE = 30;

    public function __construct(
        private readonly FormcentricCmsApiClient $client,
        private readonly SettingsResolver $settingsResolver,
        private readonly CacheManager $cacheManager,
    ) {}

    public function settingsForSite(?SiteInterface $site): ApiSettings
    {
        return $this->settingsResolver->forSite($site);
    }

    public function settingsForPage(int $pageId): ApiSettings
    {
        return $this->settingsResolver->forPageId($pageId);
    }

    /**
     * @return PagedResult<Form>
     */
    public function getForms(ApiSettings $settings, string $search, string $folder, int $page, string $sort, ?bool $published): PagedResult
    {
        return $this->client->getForms($settings, $search, $folder, $page, self::PAGE_SIZE, $sort, $published);
    }

    /**
     * @return PagedResult<Folder>
     */
    public function getFolders(ApiSettings $settings, string $search = ''): PagedResult
    {
        return $this->client->getFolders($settings, $search);
    }

    public function getFormById(ApiSettings $settings, string $formId): Form
    {
        return $this->client->getFormById($settings, $formId);
    }

    /**
     * Cached lookup for rendering. Returns null when the form cannot be loaded; such failures are
     * cached briefly so that an unreachable API does not delay every rendering.
     */
    public function getFormByIdCached(ApiSettings $settings, string $formId): ?Form
    {
        if ($formId === '' || !$settings->isConfigured()) {
            return null;
        }
        $cache = $this->cacheManager->getCache(self::CACHE_IDENTIFIER);
        $cacheIdentifier = 'form_' . $settings->cacheKey() . '_' . md5($formId);
        $cached = $cache->get($cacheIdentifier);
        if ($cached instanceof Form) {
            return $cached;
        }
        if ($cached === self::FAILURE_MARKER) {
            return null;
        }
        try {
            $form = $this->client->getFormById($settings, $formId);
        } catch (ApiException) {
            $cache->set($cacheIdentifier, self::FAILURE_MARKER, [], self::FAILURE_CACHE_LIFETIME);
            return null;
        }
        $cache->set($cacheIdentifier, $form, [], self::FORM_CACHE_LIFETIME);
        return $form;
    }
}
