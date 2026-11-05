<?php

declare(strict_types=1);

namespace Formcentric\Connect\Tests\Unit\Api;

use Formcentric\Connect\Api\ApiSettings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ApiSettingsTest extends UnitTestCase
{
    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function hostDerivationProvider(): iterable
    {
        yield 'dev suffix' => ['client.formcentric.dev', '', 'formcentric.dev'];
        yield 'show suffix' => ['client.formcentric.show', '', 'formcentric.show'];
        yield 'com suffix' => ['client.formcentric.com', '', 'formcentric.com'];
        yield 'no suffix falls back to com' => ['client', '', 'formcentric.com'];
        yield 'explicit host wins' => ['client.formcentric.dev', 'formcentric.show', 'formcentric.show'];
        yield 'whitespace is trimmed' => ['  client.formcentric.dev  ', '', 'formcentric.dev'];
    }

    #[Test]
    #[DataProvider('hostDerivationProvider')]
    public function hostIsDerivedFromClientId(string $clientId, string $host, string $expected): void
    {
        self::assertSame($expected, ApiSettings::create($clientId, 'secret', $host)->host);
    }

    #[Test]
    public function urisAreBuiltFromHost(): void
    {
        $settings = ApiSettings::create('client.formcentric.dev', 'secret');

        self::assertSame('https://api.formcentric.dev/cms', $settings->apiUri());
        self::assertSame('https://login.formcentric.dev/realms/formcentric/protocol/openid-connect/token', $settings->authUri());
        self::assertSame('https://form.formcentric.dev/form/formcentric.js', $settings->scriptUri());
        self::assertSame('https://editor.formcentric.dev/forms/all/a%2Fb/create', $settings->formEditUri('a/b'));
    }

    #[Test]
    public function isConfiguredRequiresClientIdAndSecret(): void
    {
        self::assertTrue(ApiSettings::create('client', 'secret')->isConfigured());
        self::assertFalse(ApiSettings::create('', 'secret')->isConfigured());
        self::assertFalse(ApiSettings::create('client', '')->isConfigured());
    }
}
