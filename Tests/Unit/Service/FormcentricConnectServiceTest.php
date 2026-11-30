<?php

declare(strict_types=1);

namespace Formcentric\Connect\Tests\Unit\Service;

use Formcentric\Connect\Api\ApiException;
use Formcentric\Connect\Api\ApiSettings;
use Formcentric\Connect\Api\FormcentricCmsApiClient;
use Formcentric\Connect\Api\Model\Embed;
use Formcentric\Connect\Api\Model\Form;
use Formcentric\Connect\Api\Model\PagedResult;
use Formcentric\Connect\Api\NotFoundException;
use Formcentric\Connect\Configuration\SettingsResolver;
use Formcentric\Connect\Service\FormcentricConnectService;
use Formcentric\Connect\Tests\Unit\MemoryCacheTrait;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Cache\Frontend\VariableFrontend;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class FormcentricConnectServiceTest extends UnitTestCase
{
    use MemoryCacheTrait;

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
        $this->cache = self::memoryCache();
        $cacheManager = $this->createMock(CacheManager::class);
        $cacheManager->method('getCache')->willReturn($this->cache);
        $this->service = new FormcentricConnectService($this->client, $this->createMock(SettingsResolver::class), $cacheManager);
    }

    #[Test]
    public function successfulLookupIsCached(): void
    {
        $form = Form::fromArray(['formId' => 'f1', 'name' => 'Contact']);
        $this->client->expects(self::once())->method('getFormById')->willReturn($form);
        $this->stubEmbeds();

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

        $this->stubEmbeds();

        self::assertNull($this->service->getFormByIdCached($this->settings, 'broken'));
        self::assertSame('ok', $this->service->getFormByIdCached($this->settings, 'ok')?->formId);
    }

    #[Test]
    public function embedsOfTheFormsParentAreAttached(): void
    {
        $this->client->method('getFormById')->willReturn(Form::fromArray(['formId' => 'f1', 'embedId' => 'embed-default']));
        $this->stubEmbeds(
            new Embed('embed-default', 'Kontakt', 'parent-1', '', 'design-1', ['*' => 'Oslo'], ['de' => true]),
            new Embed('embed-dark', 'Kontakt dunkel', 'parent-1', '', 'design-2', ['*' => 'Gotham'], ['de' => true]),
            new Embed('embed-other', 'Anders', 'parent-2', '', '', [], []),
        );

        $form = $this->service->getFormByIdCached($this->settings, 'f1');

        self::assertSame('parent-1', $form?->parentId);
        self::assertCount(2, $form->embeds, 'only the embeds of the parent are attached');
        self::assertTrue($form->embeds[0]->defaultEmbed, 'the default embed is listed first');
        self::assertSame('Kontakt dunkel', $form->embeds[1]->label);
    }

    #[Test]
    public function apiWithoutEmbedsEndpointKeepsTheDerivedEmbed(): void
    {
        $this->client->method('getFormById')->willReturn(Form::fromArray(['formId' => 'f1', 'embedId' => 'embed-1']));
        $this->client->method('getEmbeds')->willThrowException(new NotFoundException('no embeds endpoint'));

        $form = $this->service->getFormByIdCached($this->settings, 'f1');

        self::assertCount(1, $form?->embeds);
        self::assertSame('embed-1', $form->embeds[0]->embedId);
    }

    #[Test]
    public function unconfiguredSettingsDoNotCallTheApi(): void
    {
        $this->client->expects(self::never())->method('getFormById');

        self::assertNull($this->service->getFormByIdCached(ApiSettings::create('', ''), 'f1'));
        self::assertNull($this->service->getFormByIdCached($this->settings, ''));
    }

    private function stubEmbeds(Embed ...$embeds): void
    {
        $this->client->method('getEmbeds')
            ->willReturn(new PagedResult(array_values($embeds), count($embeds), 1, 0, 100));
    }
}
