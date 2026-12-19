<?php

declare(strict_types=1);

namespace Formcentric\Connect\Service;

use Formcentric\Connect\Api\ApiException;
use Formcentric\Connect\Api\ApiSettings;
use Formcentric\Connect\Api\FormcentricCmsApiClient;
use Formcentric\Connect\Api\Model\Embed;
use Formcentric\Connect\Api\Model\Folder;
use Formcentric\Connect\Api\Model\Form;
use Formcentric\Connect\Api\Model\FormEmbed;
use Formcentric\Connect\Api\Model\PagedResult;
use Formcentric\Connect\Api\NotFoundException;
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
    private const EMBEDS_PAGE_SIZE = 100;
    private const EMBEDS_CACHE_LIFETIME = 60;
    private const EMBEDS_MAX_PAGES = 100;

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
     * The forms for the selector. Forms without embed ID cannot be embedded and are left out.
     *
     * @return PagedResult<Form>
     */
    public function getForms(ApiSettings $settings, string $search, string $folder, int $page, string $sort, ?bool $published): PagedResult
    {
        $result = $this->client->getForms($settings, $search, $folder, $page, self::PAGE_SIZE, $sort, $published);
        $embeddable = array_values(array_filter($result->content, static fn(Form $form): bool => $form->embedId !== ''));
        $embedsById = $this->getEmbedsById($settings);
        $content = array_map(fn(Form $form): Form => $this->withEmbeds($form, $embedsById), $embeddable);
        $total = $result->totalElements - (count($result->content) - count($embeddable));
        return new PagedResult($content, $total, $result->totalPages, $result->number, $result->size);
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
        return $this->withEmbeds($this->client->getFormById($settings, $formId), $this->getEmbedsById($settings));
    }

    /**
     * Cached lookup for rendering. The form carries its default embed and the given embed while that
     * belongs to the same form. Returns null when the form cannot be loaded; such failures are
     * cached briefly so that an unreachable API does not delay every rendering.
     */
    public function getFormByIdCached(ApiSettings $settings, string $formId, string $embedId = ''): ?Form
    {
        if ($formId === '' || !$settings->isConfigured()) {
            return null;
        }
        $cache = $this->cacheManager->getCache(self::CACHE_IDENTIFIER);
        $cacheIdentifier = 'form_' . $settings->cacheKey() . '_' . md5($formId . '|' . $embedId);
        $cached = $cache->get($cacheIdentifier);
        if ($cached instanceof Form) {
            return $cached;
        }
        if ($cached === self::FAILURE_MARKER) {
            return null;
        }
        try {
            $form = $this->withStoredEmbed($settings, $this->client->getFormById($settings, $formId), $embedId);
        } catch (ApiException) {
            $cache->set($cacheIdentifier, self::FAILURE_MARKER, [], self::FAILURE_CACHE_LIFETIME);
            return null;
        }
        $cache->set($cacheIdentifier, $form, [], self::FORM_CACHE_LIFETIME);
        return $form;
    }

    /**
     * All embeds of the tenant keyed by their ID, loaded page by page and cached briefly.
     * An API without the embeds endpoint yields an empty list.
     *
     * @return array<string, Embed>
     */
    private function getEmbedsById(ApiSettings $settings): array
    {
        $cache = $this->cacheManager->getCache(self::CACHE_IDENTIFIER);
        $cacheIdentifier = 'embeds_' . $settings->cacheKey();
        $cached = $cache->get($cacheIdentifier);
        if (is_array($cached)) {
            return $cached;
        }
        $embeds = [];
        $page = 0;
        try {
            do {
                $result = $this->client->getEmbeds($settings, page: $page, size: self::EMBEDS_PAGE_SIZE);
                foreach ($result->content as $embed) {
                    $embeds[$embed->id] = $embed;
                }
                $page++;
            } while ($result->content !== [] && $page < $result->totalPages && $page < self::EMBEDS_MAX_PAGES);
        } catch (NotFoundException) {
            $embeds = [];
        }
        $cache->set($cacheIdentifier, $embeds, [], self::EMBEDS_CACHE_LIFETIME);
        return $embeds;
    }

    /**
     * The form with its default embed and the given embed attached, each loaded on its own. The given
     * embed is left out when it belongs to another form. Without a default embed the form is unchanged.
     */
    private function withStoredEmbed(ApiSettings $settings, Form $form, string $embedId): Form
    {
        $defaultEmbed = $this->findEmbed($settings, $form->embedId);
        if ($defaultEmbed === null) {
            return $form;
        }
        $embeds = [FormEmbed::fromEmbed($defaultEmbed, true)];
        if ($embedId !== '' && $embedId !== $defaultEmbed->id) {
            $storedEmbed = $this->findEmbed($settings, $embedId);
            if ($storedEmbed !== null && $storedEmbed->parentId === $defaultEmbed->parentId) {
                $embeds[] = FormEmbed::fromEmbed($storedEmbed, false);
            }
        }
        return $form->withEmbeds($defaultEmbed->parentId, $embeds);
    }

    private function findEmbed(ApiSettings $settings, string $embedId): ?Embed
    {
        if ($embedId === '') {
            return null;
        }
        try {
            return $this->client->getEmbedById($settings, $embedId);
        } catch (ApiException) {
            return null;
        }
    }

    /**
     * The form with the embeds of its parent attached, matched via the form's default embed ID.
     * Without a match the form keeps the embed derived from its embed ID.
     *
     * @param array<string, Embed> $embedsById
     */
    private function withEmbeds(Form $form, array $embedsById): Form
    {
        $defaultEmbed = $form->embedId !== '' ? ($embedsById[$form->embedId] ?? null) : null;
        if ($defaultEmbed === null) {
            return $form;
        }
        $embeds = [];
        foreach ($embedsById as $embed) {
            if ($embed->parentId === $defaultEmbed->parentId) {
                $embeds[] = FormEmbed::fromEmbed($embed, $embed->id === $form->embedId);
            }
        }
        usort($embeds, static fn(FormEmbed $a, FormEmbed $b): int => (int)$b->defaultEmbed <=> (int)$a->defaultEmbed);
        return $form->withEmbeds($defaultEmbed->parentId, $embeds);
    }
}
