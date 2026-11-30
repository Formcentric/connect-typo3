<?php

declare(strict_types=1);

namespace Formcentric\Connect\Backend;

use Formcentric\Connect\Api\ApiSettings;
use Formcentric\Connect\Api\Model\Form;
use Formcentric\Connect\Api\Model\FormEmbed;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Localization\LanguageService;

/**
 * Turns a form into the localized, display-ready array used by the backend UI.
 */
class FormPresenter
{
    public const LLL = 'LLL:EXT:formcentric_connect/Resources/Private/Language/locallang.xlf:';

    /**
     * @return array<string, mixed>
     */
    public function present(Form $form, ApiSettings $settings): array
    {
        $uiLocale = $this->getLanguageService()->getLocale()->getName();
        return [
            'formId' => $form->formId,
            'parentId' => $form->parentId,
            'name' => $form->name,
            'state' => $form->state,
            'stateLabel' => $this->stateLabel($form->state),
            'language' => $form->language,
            'languageLabel' => $form->language !== '' ? \Locale::getDisplayLanguage($form->language, $uiLocale) : '',
            'created' => $this->formatDateTime($form->created),
            'changed' => $this->formatDateTime($form->changed),
            'editorName' => $form->editorName(),
            'folderName' => $form->folderName,
            'published' => $form->published,
            'embedId' => $form->embedId,
            'embeds' => array_map(static fn(FormEmbed $embed): array => [
                'embedId' => $embed->embedId,
                'defaultEmbed' => $embed->defaultEmbed,
                'label' => $embed->label,
                'designId' => $embed->designId,
                'designLabel' => $embed->designLabel($uiLocale),
                'designAssigned' => $embed->designAssigned,
            ], $form->embeds),
            'editorUrl' => $settings->formEditUri($form->formId),
        ];
    }

    private function stateLabel(string $state): string
    {
        $label = $state !== '' ? $this->getLanguageService()->sL(self::LLL . $state) : '';
        return $label !== '' ? $label : $this->getLanguageService()->sL(self::LLL . 'state.unknown');
    }

    private function formatDateTime(string $isoDateTime): string
    {
        $timestamp = strtotime($isoDateTime);
        return $timestamp !== false ? BackendUtility::datetime($timestamp) : '';
    }

    private function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }
}
