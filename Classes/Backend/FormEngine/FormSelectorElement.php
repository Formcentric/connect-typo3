<?php

declare(strict_types=1);

namespace Formcentric\Connect\Backend\FormEngine;

use Formcentric\Connect\Backend\FormPresenter;
use Formcentric\Connect\Service\FormcentricConnectService;
use TYPO3\CMS\Backend\Form\Element\AbstractFormElement;
use TYPO3\CMS\Core\Page\JavaScriptModuleInstruction;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\StringUtility;

/**
 * FormEngine element that lets editors search and pick a Formcentric form.
 * The UI itself is rendered by the JavaScript module; this element provides the inputs and labels.
 */
final class FormSelectorElement extends AbstractFormElement
{
    private const FIELD_FORM_ID = 'tx_formcentricconnect_form_id';
    private const FIELD_EMBED_ID = 'tx_formcentricconnect_embed_id';
    private const FIELD_FORM_NAME = 'tx_formcentricconnect_form_name';

    private const LABEL_KEYS = [
        'selector.search', 'selector.allFolders', 'selector.publishedOnly', 'selector.unpublishedOnly',
        'selector.allForms', 'selector.sortChanged', 'selector.sortNameAsc', 'selector.sortNameDesc',
        'selector.select', 'selector.remove', 'selector.openInFormcentric', 'selector.browseAll',
        'selector.noForms', 'selector.loadMore', 'selector.error', 'selector.notFound',
        'selector.noneSelected', 'selector.resultCount', 'selector.noEmbedShort', 'selector.noEmbed',
        'selector.defaultDesign', 'selector.embedFallback',
        'label.status', 'label.formLanguage', 'label.created', 'label.lastChange',
        'label.lastEditor', 'label.folder', 'label.design', 'label.embedId',
    ];

    public function __construct(
        private readonly FormcentricConnectService $service,
    ) {}

    public function render(): array
    {
        $resultArray = $this->initializeResultArray();
        $parameterArray = $this->data['parameterArray'];
        $row = $this->data['databaseRow'];

        $fieldName = (string)$parameterArray['itemFormElName'];
        $formId = (string)($parameterArray['itemFormElValue'] ?? '');
        $embedId = (string)($row[self::FIELD_EMBED_ID] ?? '');
        $formName = (string)($row[self::FIELD_FORM_NAME] ?? '');
        $pageId = (int)($this->data['effectivePid'] ?? 0);
        $settings = $this->service->settingsForPage($pageId);
        $fieldId = StringUtility::getUniqueId('formengine-formcentric-');

        $attributes = [
            'class' => 'formcentric-connect-selector',
            'data-page-id' => (string)$pageId,
            'data-editor-url' => $settings->editorUri(),
            'data-labels' => json_encode($this->labels(), JSON_THROW_ON_ERROR),
        ];

        $html = [];
        $html[] = $this->renderLabel($fieldId);
        $html[] = '<div class="formengine-field-item t3js-formengine-field-item">';
        $html[] =   '<div ' . GeneralUtility::implodeAttributes($attributes, true) . '>';
        $html[] =     $this->hiddenInput($fieldName, $formId, 't3js-formcentric-form-id', $fieldId);
        $html[] =     $this->hiddenInput($this->companionFieldName($fieldName, self::FIELD_EMBED_ID), $embedId, 't3js-formcentric-embed-id');
        $html[] =     $this->hiddenInput($this->companionFieldName($fieldName, self::FIELD_FORM_NAME), $formName, 't3js-formcentric-form-name');
        if ($settings->isConfigured()) {
            $html[] = '<div class="formcentric-connect-selector__selected t3js-formcentric-selected">'
                . ($formName !== '' ? '<strong>' . htmlspecialchars($formName) . '</strong>' : '')
                . '</div>';
            $html[] = '<div class="formcentric-connect-selector__browser t3js-formcentric-browser"></div>';
        } else {
            $html[] = '<div class="alert alert-warning">' . htmlspecialchars($this->translate('selector.notConfigured')) . '</div>';
        }
        $html[] =   '</div>';
        $html[] = '</div>';

        $resultArray['html'] = implode(LF, $html);
        $resultArray['javaScriptModules'][] = JavaScriptModuleInstruction::create('@formcentric/connect/form-selector.js');
        $resultArray['stylesheetFiles'][] = 'EXT:formcentric_connect/Resources/Public/Css/form-selector.css';

        return $resultArray;
    }

    private function hiddenInput(string $name, string $value, string $class, string $id = ''): string
    {
        $attributes = ['type' => 'hidden', 'name' => $name, 'value' => $value, 'class' => $class];
        if ($id !== '') {
            $attributes['id'] = $id;
            $attributes['data-formengine-input-name'] = $name;
        }
        return '<input ' . GeneralUtility::implodeAttributes($attributes, true) . '>';
    }

    private function companionFieldName(string $fieldName, string $column): string
    {
        return preg_replace('/\[' . self::FIELD_FORM_ID . '\]$/', '[' . $column . ']', $fieldName) ?? $fieldName;
    }

    /**
     * @return array<string, string>
     */
    private function labels(): array
    {
        $labels = [];
        foreach (self::LABEL_KEYS as $key) {
            $labels[$key] = $this->translate($key);
        }
        foreach (['state.published', 'state.unpublished.changes', 'state.checked.out', 'state.draft', 'state.trashed', 'state.archived', 'state.unknown'] as $key) {
            $labels[$key] = $this->translate($key);
        }
        return $labels;
    }

    private function translate(string $key): string
    {
        return $this->getLanguageService()->sL(FormPresenter::LLL . $key);
    }
}
