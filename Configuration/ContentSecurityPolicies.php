<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Directive;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Mutation;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\MutationCollection;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\MutationMode;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Scope;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\UriValue;
use TYPO3\CMS\Core\Type\Map;

// The embed script is loaded from form.<host> and talks to the Formcentric headless server on the
// same origin, where it also loads its stylesheet, fonts and images.
$hosts = [
    new UriValue('https://*.formcentric.com'),
    new UriValue('https://*.formcentric.show'),
    new UriValue('https://*.formcentric.dev'),
];

return Map::fromEntries([
    Scope::frontend(),
    new MutationCollection(
        new Mutation(MutationMode::Extend, Directive::ScriptSrc, ...$hosts),
        new Mutation(MutationMode::Extend, Directive::StyleSrc, ...$hosts),
        new Mutation(MutationMode::Extend, Directive::ConnectSrc, ...$hosts),
        new Mutation(MutationMode::Extend, Directive::ImgSrc, ...$hosts),
        new Mutation(MutationMode::Extend, Directive::FontSrc, ...$hosts),
    ),
]);
