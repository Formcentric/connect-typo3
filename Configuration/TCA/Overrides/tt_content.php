<?php

declare(strict_types=1);

use Formcentric\Connect\Preview\FormPreviewRenderer;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') or die();

(static function (): void {
    $cType = 'formcentric_connect_form';
    $lll = 'LLL:EXT:formcentric_connect/Resources/Private/Language/locallang_db.xlf:';

    ExtensionManagementUtility::addTcaSelectItemGroup(
        'tt_content',
        'CType',
        'forms',
        $lll . 'wizard.group.forms',
        'after:special'
    );

    ExtensionManagementUtility::addTcaSelectItem(
        'tt_content',
        'CType',
        [
            'label' => $lll . 'ctype.formcentric_connect_form',
            'description' => $lll . 'ctype.formcentric_connect_form.description',
            'value' => $cType,
            'icon' => 'formcentric-connect-form',
            'group' => 'forms',
        ]
    );

    $GLOBALS['TCA']['tt_content']['ctrl']['typeicon_classes'][$cType] = 'formcentric-connect-form';

    $GLOBALS['TCA']['tt_content']['columns']['tx_formcentricconnect_form_id'] = [
        'label' => $lll . 'tt_content.tx_formcentricconnect_form_id',
        'config' => [
            'type' => 'input',
            'renderType' => 'formcentricConnectFormSelector',
            'max' => 64,
        ],
    ];
    // Denormalized copies of the selected form, written by the selector element.
    $GLOBALS['TCA']['tt_content']['columns']['tx_formcentricconnect_embed_id'] = [
        'config' => ['type' => 'passthrough'],
    ];
    $GLOBALS['TCA']['tt_content']['columns']['tx_formcentricconnect_form_name'] = [
        'config' => ['type' => 'passthrough'],
    ];

    $GLOBALS['TCA']['tt_content']['types'][$cType] = [
        'showitem' => '
            --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:general,
                --palette--;;general,
                --palette--;;headers,
                tx_formcentricconnect_form_id,
            --div--;LLL:EXT:frontend/Resources/Private/Language/locallang_ttc.xlf:tabs.appearance,
                --palette--;;frames,
                --palette--;;appearanceLinks,
            --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:language,
                --palette--;;language,
            --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:access,
                --palette--;;hidden,
                --palette--;;access,
            --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:extended,
        ',
        'previewRenderer' => FormPreviewRenderer::class,
    ];
})();
