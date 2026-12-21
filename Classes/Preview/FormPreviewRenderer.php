<?php

declare(strict_types=1);

namespace Formcentric\Connect\Preview;

use Formcentric\Connect\Api\NotFoundException;
use Formcentric\Connect\Backend\FormPresenter;
use Formcentric\Connect\Service\FormcentricConnectService;
use TYPO3\CMS\Backend\Preview\StandardContentPreviewRenderer;
use TYPO3\CMS\Backend\View\BackendLayout\Grid\GridColumnItem;

/**
 * Page module preview of the Formcentric form content element.
 */
final class FormPreviewRenderer extends StandardContentPreviewRenderer
{
    public function __construct(
        private readonly FormcentricConnectService $service,
        private readonly FormPresenter $presenter,
    ) {}

    public function renderPageModulePreviewContent(GridColumnItem $item): string
    {
        // TYPO3 14 returns a Record object from getRecord() and exposes the raw row via getRow().
        $record = method_exists($item, 'getRow') ? $item->getRow() : $item->getRecord();
        $formId = (string)($record['tx_formcentricconnect_form_id'] ?? '');
        $storedEmbedId = (string)($record['tx_formcentricconnect_embed_id'] ?? '');
        $storedName = (string)($record['tx_formcentricconnect_form_name'] ?? '');
        if ($formId === '') {
            return '<p class="text-body-secondary">' . htmlspecialchars($this->translate('preview.noForm')) . '</p>';
        }

        $settings = $this->service->settingsForPage((int)($record['pid'] ?? 0));
        try {
            $form = $this->service->getFormByIdCached($settings, $formId, $storedEmbedId);
        } catch (NotFoundException) {
            return '<p><strong>' . htmlspecialchars($storedName) . '</strong></p>'
                . '<p class="text-warning">' . htmlspecialchars($this->translate('selector.notFound')) . '</p>';
        }
        if ($form === null) {
            return '<p><strong>' . htmlspecialchars($storedName) . '</strong></p>'
                . '<p class="text-body-secondary">' . htmlspecialchars($this->translate('preview.unavailable')) . '</p>';
        }

        $presented = $this->presenter->present($form, $settings);
        $badgeClass = $presented['published'] ? 'badge-success' : 'badge-warning';
        $noEmbed = $presented['embedId'] === ''
            ? '<p class="text-warning">' . htmlspecialchars($this->translate('preview.noEmbed')) . '</p>'
            : '';
        $embed = $this->presentedEmbed($presented, $form->resolveEmbed($storedEmbedId)?->embedId);

        $title = $embed !== null && $embed['label'] !== '' ? $embed['label'] : $presented['name'];
        $title = mb_strlen($title) <= 60 ? $title : rtrim(mb_substr($title, 0, 59)) . "\u{2026}";

        $rows = '';
        $languages = $this->languages($embed['languages'] ?? []);
        if ($languages !== '') {
            $rows .= '<p>' . htmlspecialchars($this->translate('label.formLanguage')) . ': ' . $languages . '</p>';
        }
        if ($embed !== null && $embed['designLabel'] !== '') {
            $rows .= '<p>' . htmlspecialchars($this->translate('label.design')) . ': '
                . htmlspecialchars($embed['designLabel']) . '</p>';
        }
        if ($embed !== null) {
            $rows .= '<p>' . htmlspecialchars($this->translate('label.embedId')) . ': '
                . htmlspecialchars($embed['embedId']) . '</p>';
        }
        if ($embed !== null && $embed['created'] !== '') {
            $rows .= '<p>' . htmlspecialchars($this->translate('label.created')) . ': '
                . htmlspecialchars($embed['created']) . '</p>';
        }

        return '<p><strong>' . htmlspecialchars($title) . '</strong>'
            . '<span class="badge ' . $badgeClass . '" style="margin-left: 0.75em; vertical-align: baseline;">'
            . htmlspecialchars($presented['stateLabel']) . '</span></p>'
            . $noEmbed
            . $rows
            . '<p><a href="' . htmlspecialchars($presented['editorUrl']) . '" target="_blank" rel="noopener noreferrer">'
            . htmlspecialchars($this->translate('selector.openInFormcentric')) . '</a></p>';
    }

    /**
     * The presented data of the embed shown by the content element.
     *
     * @param array<string, mixed> $presented
     * @return array<string, mixed>|null
     */
    private function presentedEmbed(array $presented, ?string $embedId): ?array
    {
        foreach ($presented['embeds'] as $embed) {
            if ($embedId !== null && $embed['embedId'] === $embedId) {
                return $embed;
            }
        }
        return null;
    }

    /**
     * The comma separated languages of the embed's form, unpublished variants grayed out.
     *
     * @param list<array{label: string, published: bool}> $languages
     */
    private function languages(array $languages): string
    {
        return implode(', ', array_map(static fn(array $language): string => $language['published']
            ? htmlspecialchars($language['label'])
            : '<span class="text-body-secondary">' . htmlspecialchars($language['label']) . '</span>', $languages));
    }

    private function translate(string $key): string
    {
        return $this->getLanguageService()->sL(FormPresenter::LLL . $key);
    }
}
