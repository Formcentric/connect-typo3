<?php

declare(strict_types=1);

namespace Formcentric\Connect\Tests\Unit;

use TYPO3\CMS\Core\Cache\Backend\TransientMemoryBackend;
use TYPO3\CMS\Core\Cache\Frontend\VariableFrontend;

/**
 * In-memory cache for unit tests. TYPO3 13 expects the context as first constructor argument of
 * the backend, TYPO3 14 only takes the options.
 */
trait MemoryCacheTrait
{
    private static function memoryCache(string $identifier = 'formcentric_connect'): VariableFrontend
    {
        $parameters = (new \ReflectionClass(TransientMemoryBackend::class))->getConstructor()?->getNumberOfParameters() ?? 1;
        $backend = $parameters > 1 ? new TransientMemoryBackend('Testing') : new TransientMemoryBackend();
        return new VariableFrontend($identifier, $backend);
    }
}
