<?php

declare(strict_types=1);

namespace Formcentric\Connect\Tests\Unit\Service;

use Formcentric\Connect\Api\ApiException;
use Formcentric\Connect\Api\ApiSettings;
use Formcentric\Connect\Api\FormcentricCmsApiClient;
use Formcentric\Connect\Api\Model\Form;
use Formcentric\Connect\Api\NotFoundException;
use Formcentric\Connect\Configuration\SettingsResolver;
use Formcentric\Connect\Service\FormcentricConnectService;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use TYPO3\CMS\Core\Cache\Backend\TransientMemoryBackend;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Cache\Frontend\VariableFrontend;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class FormcentricConnectServiceTest extends UnitTestCase
{
    protected bool $resetSingletonInstances = true;

    private ApiSettings $settings;
    private FormcentricCmsApiClient&MockObject $client;
    private VariableFrontend $cache;
    private FormcentricConnectService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->settings = ApiSettings::create('client.formcentric.dev', 'secret');
        $this->client = $this->createMock(FormcentricCmsApiClient::class);
        $this->cache = new VariableFrontend('formcentric_connect', new TransientMemoryBackend('Testing'));
        $cacheManager = $this->createMock(CacheManager::class);
        $cacheManager->method('getCache')->willReturn($this->cache);
        $this->service = new FormcentricConnectService($this->client, $this->createMock(SettingsResolver::class), $cacheManager);
    }

    #[Test]
    public function successfulLookupIsCached(): void
    {
        $form = Form::fromArray(['formId' => 'f1', 'name' => 'Contact']);
        $this->client->expects(self::once())->method('getFormById')->willReturn($form);

        self::assertSame('Contact', $this->service->getFormByIdCached($this->settings, 'f1')?->name);
        self::assertSame('Contact', $this->service->getFormByIdCached($this->settings, 'f1')?->name);
    }

    #[Test]
    public function failedLookupIsCachedAndReturnsNull(): void
    {
        $this->client->expects(self::once())->method('getFormById')->willThrowException(new ApiException('down'));

        self::assertNull($this->service->getFormByIdCached($this->settings, 'f1'));
        self::assertNull($this->service->getFormByIdCached($this->settings, 'f1'));
    }

    #[Test]
    public function missingFormIsCachedAndReturnsNull(): void
    {
        $this->client->expects(self::once())->method('getFormById')->willThrowException(new NotFoundException('missing'));

        self::assertNull($this->service->getFormByIdCached($this->settings, 'f1'));
        self::assertNull($this->service->getFormByIdCached($this->settings, 'f1'));
    }

    #[Test]
    public function cachedFailureExpiresSeparatelyPerForm(): void
    {
        $this->client->method('getFormById')->willReturnCallback(
            static fn(ApiSettings $settings, string $formId): Form => $formId === 'ok'
                ? Form::fromArray(['formId' => 'ok'])
                : throw new ApiException('down')
        );

        self::assertNull($this->service->getFormByIdCached($this->settings, 'broken'));
        self::assertSame('ok', $this->service->getFormByIdCached($this->settings, 'ok')?->formId);
    }

    #[Test]
    public function unconfiguredSettingsDoNotCallTheApi(): void
    {
        $this->client->expects(self::never())->method('getFormById');

        self::assertNull($this->service->getFormByIdCached(ApiSettings::create('', ''), 'f1'));
        self::assertNull($this->service->getFormByIdCached($this->settings, ''));
    }
}
