<?php

declare(strict_types=1);

namespace Formcentric\Connect\Preview;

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
        $form = $this->service->getFormByIdCached($settings, $formId);
        if ($form === null) {
            return '<p><strong>' . htmlspecialchars($storedName) . '</strong></p>'
                . '<p class="text-body-secondary">' . htmlspecialchars($this->translate('preview.unavailable')) . '</p>';
        }

        $presented = $this->presenter->present($form, $settings);
        $badgeClass = $presented['published'] ? 'badge-success' : 'badge-warning';
        $noEmbed = $presented['embedId'] === ''
            ? '<p class="text-warning">' . htmlspecialchars($this->translate('preview.noEmbed')) . '</p>'
            : '';
        $embed = $form->resolveEmbed($storedEmbedId);
        $designLabel = $embed?->designLabel($this->getLanguageService()->getLocale()->getName()) ?? '';
        if ($embed !== null && !$embed->designAssigned) {
            $default = $this->translate('selector.defaultDesign');
            $designLabel = $designLabel !== '' ? $designLabel . ' (' . $default . ')' : $default;
        }
        $design = $designLabel !== ''
            ? '<p>' . htmlspecialchars($this->translate('label.design')) . ': ' . htmlspecialchars($designLabel) . '</p>'
            : '';
        return '<p><strong>' . htmlspecialchars($presented['name']) . '</strong> '
            . '<span class="badge ' . $badgeClass . '">' . htmlspecialchars($presented['stateLabel']) . '</span></p>'
            . $noEmbed
            . $design
            . '<p><a href="' . htmlspecialchars($presented['editorUrl']) . '" target="_blank" rel="noopener noreferrer">'
            . htmlspecialchars($this->translate('selector.openInFormcentric')) . '</a></p>';
    }

    private function translate(string $key): string
    {
        return $this->getLanguageService()->sL(FormPresenter::LLL . $key);
    }
}
