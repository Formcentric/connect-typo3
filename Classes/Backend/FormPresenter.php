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
            'embeds' => array_map(fn(FormEmbed $embed): array => [
                'embedId' => $embed->embedId,
                'defaultEmbed' => $embed->defaultEmbed,
                'label' => $embed->label,
                'designId' => $embed->designId,
                'designLabel' => $embed->designLabel($uiLocale),
                'designAssigned' => $embed->designAssigned,
                'languages' => $this->languages($embed, $form, $uiLocale),
                'created' => $embed->created !== '' ? $this->formatDate($embed->created) : '',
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

    private function formatDate(string $isoDateTime): string
    {
        $timestamp = strtotime($isoDateTime);
        return $timestamp !== false ? BackendUtility::date($timestamp) : '';
    }

    /**
     * The languages of all variants of the embed's form with their published state: the form's own
     * language first, the rest sorted by display name.
     *
     * @return list<array{label: string, published: bool}>
     */
    private function languages(FormEmbed $embed, Form $form, string $uiLocale): array
    {
        $byLabel = [];
        if ($form->language !== '') {
            $own = \Locale::getDisplayLanguage($form->language, $uiLocale);
            $byLabel[$own] = $embed->translations[$form->language] ?? $form->published;
        }
        $rest = [];
        foreach ($embed->translations as $language => $published) {
            $label = \Locale::getDisplayLanguage((string)$language, $uiLocale);
            $rest[$label] = ($rest[$label] ?? false) || $published;
        }
        ksort($rest);
        foreach ($rest as $label => $published) {
            $byLabel[$label] = ($byLabel[$label] ?? false) || $published;
        }
        return array_map(
            static fn(string $label, bool $published): array => ['label' => $label, 'published' => $published],
            array_keys($byLabel),
            array_values($byLabel),
        );
    }

    private function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }
}
