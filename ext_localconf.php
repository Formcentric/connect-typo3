<?php

declare(strict_types=1);

use Formcentric\Connect\Backend\FormEngine\FormSelectorElement;
use TYPO3\CMS\Core\Cache\Backend\Typo3DatabaseBackend;
use TYPO3\CMS\Core\Cache\Frontend\VariableFrontend;

defined('TYPO3') or die();

$GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1730000000] = [
    'nodeName' => 'formcentricConnectFormSelector',
    'priority' => 40,
    'class' => FormSelectorElement::class,
];

$GLOBALS['TYPO3_CONF_VARS']['SYS']['caching']['cacheConfigurations']['formcentric_connect'] ??= [
    'frontend' => VariableFrontend::class,
    'backend' => Typo3DatabaseBackend::class,
    'options' => ['defaultLifetime' => 300],
    'groups' => ['system'],
];
