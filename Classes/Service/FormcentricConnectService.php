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
    private const NOT_FOUND_MARKER = 'not_found';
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
     * The forms for the selector. Forms without embed ID cannot be embedded and are left out; the total
     * still counts them and `excluded` gives their number on this page.
     *
     * @return PagedResult<Form>
     */
    public function getForms(ApiSettings $settings, string $search, string $folder, int $page, string $sort, ?bool $published): PagedResult
    {
        $result = $this->client->getForms($settings, $search, $folder, $page, self::PAGE_SIZE, $sort, $published);
        $embeddable = array_values(array_filter($result->content, static fn(Form $form): bool => $form->embedId !== ''));
        $embedsById = $this->getEmbedsById($settings);
        $content = array_map(fn(Form $form): Form => $this->withEmbeds($form, $embedsById), $embeddable);
        return new PagedResult(
            $content,
            $result->totalElements,
            $result->totalPages,
            $result->number,
            $result->size,
            count($result->content) - count($embeddable),
        );
    }

    /**
     * @return PagedResult<Folder>
     */
    public function getFolders(ApiSettings $settings, string $search = ''): PagedResult
    {
        return $this->client->getFolders($settings, $search);
    }

    /**
     * The form with the embeds of its parent. The given embed is loaded on its own when the embeds
     * listing does not contain it, so that a newly created embed is not mistaken for a deleted one.
     *
     * @throws NotFoundException when the form does not exist
     * @throws ApiException when the form or the given embed cannot be loaded
     */
    public function getFormById(ApiSettings $settings, string $formId, string $embedId = ''): Form
    {
        $form = $this->withEmbeds($this->client->getFormById($settings, $formId), $this->getEmbedsById($settings));
        if ($embedId === '' || $form->findEmbed($embedId) !== null) {
            return $form;
        }
        $embed = $this->findEmbed($settings, $embedId);
        if ($embed === null || ($form->parentId !== '' && $embed->parentId !== $form->parentId)) {
            return $form;
        }
        return $form->withEmbeds($form->parentId, [...$form->embeds, FormEmbed::fromEmbed($embed, false)]);
    }

    /**
     * Cached lookup for rendering. The form carries its default embed and the given embed while that
     * belongs to the same form. Returns null when the form cannot be loaded; such failures are
     * cached briefly so that an unreachable API does not delay every rendering. An embed that
     * cannot be loaded keeps its ID, so that a failed request does not change the rendered design.
     *
     * @throws NotFoundException when the form no longer exists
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
        if ($cached === self::NOT_FOUND_MARKER) {
            throw new NotFoundException(sprintf('Form %s no longer exists in Formcentric.', $formId), 1766300001);
        }
        try {
            $form = $this->client->getFormById($settings, $formId);
        } catch (NotFoundException $e) {
            $cache->set($cacheIdentifier, self::NOT_FOUND_MARKER, [], self::FORM_CACHE_LIFETIME);
            throw $e;
        } catch (ApiException) {
            $cache->set($cacheIdentifier, self::FAILURE_MARKER, [], self::FAILURE_CACHE_LIFETIME);
            return null;
        }
        $complete = true;
        $form = $this->withStoredEmbed($settings, $form, $embedId, $complete);
        $cache->set($cacheIdentifier, $form, [], $complete ? self::FORM_CACHE_LIFETIME : self::FAILURE_CACHE_LIFETIME);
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
        do {
            try {
                $result = $this->client->getEmbeds($settings, page: $page, size: self::EMBEDS_PAGE_SIZE);
            } catch (NotFoundException) {
                // without the endpoint there are no embeds, past the last page the loaded ones stay
                break;
            }
            foreach ($result->content as $embed) {
                if ($embed->id !== '') {
                    $embeds[$embed->id] = $embed;
                }
            }
            $page++;
        } while ($result->content !== [] && $page < $result->totalPages && $page < self::EMBEDS_MAX_PAGES);
        $cache->set($cacheIdentifier, $embeds, [], self::EMBEDS_CACHE_LIFETIME);
        return $embeds;
    }

    /**
     * The form with its default embed and the given embed attached, each loaded on its own. The given
     * embed is left out when it belongs to another form or no longer exists. An embed that cannot be
     * loaded is kept by its ID without design details, and `$complete` turns false.
     */
    private function withStoredEmbed(ApiSettings $settings, Form $form, string $embedId, bool &$complete): Form
    {
        $defaultEmbed = $this->tryFindEmbed($settings, $form->embedId, $complete);
        $storedEmbed = null;
        $storedUnavailable = false;
        if ($embedId !== '' && $embedId !== $form->embedId) {
            $loaded = true;
            $storedEmbed = $this->tryFindEmbed($settings, $embedId, $loaded);
            $storedUnavailable = !$loaded;
            $complete = $complete && $loaded;
        }

        $embeds = $defaultEmbed !== null
            ? [FormEmbed::fromEmbed($defaultEmbed, true)]
            : $form->embeds;
        if ($storedUnavailable) {
            $embeds[] = new FormEmbed($embedId, false, '', []);
        } elseif ($storedEmbed !== null
            && ($defaultEmbed === null || ($defaultEmbed->parentId !== '' && $storedEmbed->parentId === $defaultEmbed->parentId))) {
            // without the default embed the stored embed cannot be checked and is trusted
            $embeds[] = FormEmbed::fromEmbed($storedEmbed, false);
        }
        return $form->withEmbeds($defaultEmbed?->parentId ?? $form->parentId, $embeds);
    }

    /**
     * The embed, null when it does not exist or cannot be loaded; `$loaded` turns false for the latter.
     */
    private function tryFindEmbed(ApiSettings $settings, string $embedId, bool &$loaded): ?Embed
    {
        try {
            return $this->findEmbed($settings, $embedId);
        } catch (ApiException) {
            $loaded = false;
            return null;
        }
    }

    /**
     * The embed, null when it does not exist.
     *
     * @throws ApiException when the embed cannot be loaded
     */
    private function findEmbed(ApiSettings $settings, string $embedId): ?Embed
    {
        if ($embedId === '') {
            return null;
        }
        try {
            return $this->client->getEmbedById($settings, $embedId);
        } catch (NotFoundException) {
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
        if ($defaultEmbed->parentId === '') {
            // embeds without parent cannot be matched to a form
            return $form->withEmbeds('', [FormEmbed::fromEmbed($defaultEmbed, true)]);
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
