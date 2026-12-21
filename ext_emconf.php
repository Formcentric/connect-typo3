<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'Formcentric Connect',
    'description' => 'Integrates Formcentric Cloud forms into TYPO3, with accessible multi-page forms, conditional logic, double opt-in and PDF export, hosted in Germany, ISO 27001 certified and BSI C5 attested.',
    'category' => 'fe',
    'author' => 'Formcentric GmbH',
    'state' => 'stable',
    'version' => '1.2.1',
    'constraints' => [
        'depends' => [
            'typo3' => '13.4.0-14.4.99',
            'fluid_styled_content' => '13.4.0-14.4.99',
        ],
    ],
];
