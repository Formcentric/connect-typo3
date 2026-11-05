<?php

declare(strict_types=1);

use Formcentric\Connect\Backend\Controller\FormsAjaxController;

return [
    'formcentric_connect_forms' => [
        'path' => '/formcentric-connect/forms',
        'target' => FormsAjaxController::class . '::listAction',
    ],
    'formcentric_connect_form' => [
        'path' => '/formcentric-connect/form',
        'target' => FormsAjaxController::class . '::showAction',
    ],
    'formcentric_connect_folders' => [
        'path' => '/formcentric-connect/folders',
        'target' => FormsAjaxController::class . '::foldersAction',
    ],
];
