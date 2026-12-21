<?php

declare(strict_types=1);

namespace Formcentric\Connect\Frontend\DataProcessing;

use Formcentric\Connect\Api\NotFoundException;
use Formcentric\Connect\Service\FormcentricConnectService;
use TYPO3\CMS\Core\Cache\CacheDataCollectorInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Page\AssetCollector;
use TYPO3\CMS\Core\Site\Entity\SiteInterface;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use TYPO3\CMS\Frontend\ContentObject\DataProcessorInterface;

/**
 * Resolves the selected form for the content element and registers the Formcentric embed script.
 */
final class FormcentricFormProcessor implements DataProcessorInterface
{
    private const UNPUBLISHED_CACHE_LIFETIME = 300;

    public function __construct(
        private readonly FormcentricConnectService $service,
        private readonly AssetCollector $assetCollector,
        private readonly Context $context,
    ) {}

    public function process(
        ContentObjectRenderer $cObj,
        array $contentObjectConfiguration,
        array $processorConfiguration,
        array $processedData
    ): array {
        $record = $processedData['data'] ?? [];
        $formId = (string)($record['tx_formcentricconnect_form_id'] ?? '');
        $storedEmbedId = (string)($record['tx_formcentricconnect_embed_id'] ?? '');
        $storedName = (string)($record['tx_formcentricconnect_form_name'] ?? '');

        $request = $cObj->getRequest();
        $site = $request->getAttribute('site');
        $settings = $this->service->settingsForSite($site instanceof SiteInterface ? $site : null);

        $form = null;
        $deleted = false;
        try {
            $form = $formId !== '' ? $this->service->getFormByIdCached($settings, $formId, $storedEmbedId) : null;
        } catch (NotFoundException) {
            $deleted = true;
        }
        // Without a reachable API the stored embed ID is used as is.
        $embedId = $deleted ? '' : ($form !== null ? ($form->resolveEmbed($storedEmbedId)?->embedId ?? '') : $storedEmbedId);
        $published = !$deleted && ($form?->published ?? ($storedEmbedId !== ''));
        $reason = $deleted ? 'not_found' : ($published ? 'no_embed' : 'unpublished');

        $processedData['form'] = [
            'formId' => $formId,
            'name' => $form?->name ?? $storedName,
            'embedId' => $embedId,
            'published' => $published,
            'reason' => $reason,
            'available' => $form !== null,
            'preview' => (bool)$this->context->getPropertyFromAspect('backend.user', 'isLoggedIn', false),
            'editorUrl' => $formId !== '' ? $settings->formEditUri($formId) : '',
            'scriptUrl' => $settings->scriptUri(),
        ];

        if ($embedId !== '' && $published) {
            $this->assetCollector->addJavaScript('formcentric-connect', $settings->scriptUri(), ['defer' => 'defer'], ['priority' => false]);
        } elseif ($formId !== '') {
            $cacheCollector = $request->getAttribute('frontend.cache.collector');
            if ($cacheCollector instanceof CacheDataCollectorInterface) {
                $cacheCollector->restrictMaximumLifetime(self::UNPUBLISHED_CACHE_LIFETIME);
            }
            if ($processedData['form']['preview']) {
                $this->assetCollector->addStyleSheet('formcentric-connect-notice', 'EXT:formcentric_connect/Resources/Public/Css/notice.css');
            }
        }

        return $processedData;
    }
}
