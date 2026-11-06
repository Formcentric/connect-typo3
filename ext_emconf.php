<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'Formcentric Connect',
    'description' => 'Integrates Formcentric Cloud forms into TYPO3.',
    'category' => 'fe',
    'author' => 'Formcentric GmbH',
    'state' => 'stable',
    'version' => '1.0.0',
    'constraints' => [
        'depends' => [
            'typo3' => '13.4.0-14.4.99',
            'fluid_styled_content' => '13.4.0-14.4.99',
        ],
    ],
];
