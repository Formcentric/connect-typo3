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
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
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
    public function missingFormIsCachedAndReported(): void
    {
        $this->client->expects(self::once())->method('getFormById')->willThrowException(new NotFoundException('missing'));

        foreach ([1, 2] as $attempt) {
            try {
                $this->service->getFormByIdCached($this->settings, 'f1');
                self::fail('a deleted form must not look like an unreachable API, attempt ' . $attempt);
            } catch (NotFoundException) {
                // expected
            }
        }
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

        $form = $this->service->getFormById($this->settings, 'f1');

        self::assertSame('parent-1', $form->parentId);
        self::assertCount(2, $form->embeds, 'only the embeds of the parent are attached');
        self::assertTrue($form->embeds[0]->defaultEmbed, 'the default embed is listed first');
        self::assertSame('Kontakt dunkel', $form->embeds[1]->label);
    }

    #[Test]
    public function formsWithoutEmbedIdAreLeftOutOfTheList(): void
    {
        $this->client->method('getForms')->willReturn(new PagedResult([
            Form::fromArray(['formId' => 'f1', 'embedId' => 'embed-1']),
            Form::fromArray(['formId' => 'f2']),
        ], 2, 1, 0, 30));
        $this->stubEmbeds(new Embed('embed-1', 'Kontakt', 'parent-1', '', '', [], ['de' => true]));

        $result = $this->service->getForms($this->settings, '', '', 0, '', null);

        self::assertSame(['f1'], array_map(static fn(Form $form): string => $form->formId, $result->content));
        self::assertSame(2, $result->totalElements, 'the total keeps counting the forms left out');
        self::assertSame(1, $result->excluded);
    }

    #[Test]
    public function failingEmbedLookupKeepsTheLoadedFormAndTheStoredEmbed(): void
    {
        $this->client->method('getFormById')->willReturn(Form::fromArray(['formId' => 'f1', 'embedId' => 'embed-1', 'published' => false]));
        $this->client->method('getEmbedById')->willThrowException(new ApiException('bad request'));

        $form = $this->service->getFormByIdCached($this->settings, 'f1', 'embed-2');

        self::assertNotNull($form);
        self::assertFalse($form->published);
        self::assertSame('embed-2', $form->resolveEmbed('embed-2')?->embedId, 'a failed request does not change the design');
    }

    #[Test]
    public function failingStoredEmbedLookupKeepsTheStoredEmbed(): void
    {
        $this->client->method('getFormById')->willReturn(Form::fromArray(['formId' => 'f1', 'embedId' => 'embed-default']));
        $this->client->method('getEmbedById')->willReturnCallback(
            static fn(ApiSettings $settings, string $embedId): Embed => $embedId === 'embed-default'
                ? new Embed('embed-default', 'Kontakt', 'parent-1', '', 'design-1', [], ['de' => true])
                : throw new ApiException('timeout')
        );

        $form = $this->service->getFormByIdCached($this->settings, 'f1', 'embed-dark');

        self::assertSame('embed-dark', $form?->resolveEmbed('embed-dark')?->embedId);
    }

    #[Test]
    public function incompleteResultIsCachedBriefly(): void
    {
        $lifetimes = [];
        $cache = $this->createMock(FrontendInterface::class);
        $cache->method('get')->willReturn(false);
        $cache->method('set')->willReturnCallback(
            static function (string $identifier, mixed $data, array $tags = [], ?int $lifetime = null) use (&$lifetimes): void {
                $lifetimes[] = $lifetime;
            }
        );
        $cacheManager = $this->createMock(CacheManager::class);
        $cacheManager->method('getCache')->willReturn($cache);
        $service = new FormcentricConnectService($this->client, $this->createMock(SettingsResolver::class), $cacheManager);
        $this->client->method('getFormById')->willReturn(Form::fromArray(['formId' => 'f1', 'embedId' => 'embed-1']));
        $this->client->method('getEmbedById')->willReturnCallback(
            static fn(ApiSettings $settings, string $embedId): Embed => $embedId === 'embed-1'
                ? new Embed('embed-1', 'Kontakt', 'parent-1', '', '', [], [])
                : throw new ApiException('timeout')
        );

        $service->getFormByIdCached($this->settings, 'f1', 'embed-1');
        $service->getFormByIdCached($this->settings, 'f1', 'embed-2');

        self::assertSame([300, 60], $lifetimes, 'a result with an embed that could not be loaded is renewed soon');
    }

    #[Test]
    public function failingDefaultEmbedLookupKeepsTheValidStoredEmbed(): void
    {
        $this->client->method('getFormById')->willReturn(Form::fromArray(['formId' => 'f1', 'embedId' => 'embed-default']));
        $this->client->method('getEmbedById')->willReturnCallback(
            static fn(ApiSettings $settings, string $embedId): Embed => $embedId === 'embed-dark'
                ? new Embed('embed-dark', 'Kontakt dunkel', 'parent-1', '', 'design-2', [], ['de' => true])
                : throw new ApiException('timeout')
        );

        $form = $this->service->getFormByIdCached($this->settings, 'f1', 'embed-dark');

        self::assertSame('Kontakt dunkel', $form?->resolveEmbed('embed-dark')?->label);
    }

    #[Test]
    public function embedsWithoutParentAreNotAttachedToOtherForms(): void
    {
        $this->client->method('getFormById')->willReturn(Form::fromArray(['formId' => 'f1', 'embedId' => 'embed-default']));
        $this->stubEmbeds(
            new Embed('embed-default', 'Kontakt', '', '', '', [], []),
            new Embed('embed-stray', 'Fremd', '', '', '', [], []),
        );

        $form = $this->service->getFormById($this->settings, 'f1');

        self::assertCount(1, $form->embeds);
        self::assertSame('embed-default', $form->embeds[0]->embedId);
    }

    #[Test]
    public function storedEmbedWithoutParentIsNotAttached(): void
    {
        $this->client->method('getFormById')->willReturn(Form::fromArray(['formId' => 'f1', 'embedId' => 'embed-default']));
        $this->stubEmbedsById(
            new Embed('embed-default', 'Kontakt', '', '', '', [], []),
            new Embed('embed-stray', 'Fremd', '', '', '', [], []),
        );

        $form = $this->service->getFormByIdCached($this->settings, 'f1', 'embed-stray');

        self::assertSame('embed-default', $form?->resolveEmbed('embed-stray')?->embedId);
    }

    #[Test]
    public function missingPageOfEmbedsKeepsTheEmbedsLoadedBefore(): void
    {
        $this->client->method('getFormById')->willReturn(Form::fromArray(['formId' => 'f1', 'embedId' => 'embed-1']));
        $this->client->method('getEmbeds')->willReturnCallback(
            static fn(ApiSettings $settings, string $search = '', string $parentId = '', int $page = 0): PagedResult => $page === 0
                ? new PagedResult([new Embed('embed-1', 'Kontakt', 'parent-1', '', '', [], [])], 200, 2, 0, 100)
                : throw new NotFoundException('past the last page')
        );

        $form = $this->service->getFormById($this->settings, 'f1');

        self::assertSame('parent-1', $form->parentId);
    }

    #[Test]
    public function detailLoadsAStoredEmbedMissingFromTheListing(): void
    {
        $this->client->method('getFormById')->willReturn(Form::fromArray(['formId' => 'f1', 'embedId' => 'embed-default']));
        $this->stubEmbeds(new Embed('embed-default', 'Kontakt', 'parent-1', '', '', [], []));
        $this->stubEmbedsById(
            new Embed('embed-new', 'Neu', 'parent-1', '', 'design-2', [], []),
            new Embed('embed-other', 'Anders', 'parent-2', '', '', [], []),
        );

        $form = $this->service->getFormById($this->settings, 'f1', 'embed-new');
        self::assertSame('Neu', $form->findEmbed('embed-new')?->label, 'an embed newer than the cached listing is found');

        self::assertNull($this->service->getFormById($this->settings, 'f1', 'embed-other')->findEmbed('embed-other'));
        self::assertNull($this->service->getFormById($this->settings, 'f1', 'embed-gone')->findEmbed('embed-gone'));
    }

    #[Test]
    public function detailReportsAStoredEmbedThatCannotBeLoaded(): void
    {
        $this->client->method('getFormById')->willReturn(Form::fromArray(['formId' => 'f1', 'embedId' => 'embed-default']));
        $this->stubEmbeds(new Embed('embed-default', 'Kontakt', 'parent-1', '', '', [], []));
        $this->client->method('getEmbedById')->willThrowException(new ApiException('timeout'));

        $this->expectException(ApiException::class);
        $this->service->getFormById($this->settings, 'f1', 'embed-dark');
    }

    #[Test]
    public function embedsPagingStopsAtTheTotalPages(): void
    {
        $this->client->method('getFormById')->willReturn(Form::fromArray(['formId' => 'f1', 'embedId' => 'embed-1']));
        $this->client->expects(self::exactly(3))->method('getEmbeds')
            ->willReturn(new PagedResult([new Embed('embed-1', 'Kontakt', 'parent-1', '', '', [], [])], 300, 3, 0, 100));

        $form = $this->service->getFormById($this->settings, 'f1');

        self::assertSame('parent-1', $form->parentId);
    }

    #[Test]
    public function apiWithoutEmbedsEndpointKeepsTheDerivedEmbed(): void
    {
        $this->client->method('getFormById')->willReturn(Form::fromArray(['formId' => 'f1', 'embedId' => 'embed-1']));
        $this->client->method('getEmbeds')->willThrowException(new NotFoundException('no embeds endpoint'));

        $form = $this->service->getFormById($this->settings, 'f1');

        self::assertCount(1, $form->embeds);
        self::assertSame('embed-1', $form->embeds[0]->embedId);
    }

    #[Test]
    public function renderingLoadsTheDefaultAndTheStoredEmbedSingly(): void
    {
        $this->client->method('getFormById')->willReturn(Form::fromArray(['formId' => 'f1', 'embedId' => 'embed-default']));
        $this->client->expects(self::never())->method('getEmbeds');
        $this->stubEmbedsById(
            new Embed('embed-default', 'Kontakt', 'parent-1', '', 'design-1', [], ['de' => true]),
            new Embed('embed-dark', 'Kontakt dunkel', 'parent-1', '', 'design-2', [], ['de' => true]),
        );

        $form = $this->service->getFormByIdCached($this->settings, 'f1', 'embed-dark');

        self::assertSame('parent-1', $form?->parentId);
        self::assertSame('embed-dark', $form->resolveEmbed('embed-dark')?->embedId);
        self::assertSame('Kontakt dunkel', $form->resolveEmbed('embed-dark')?->label);
    }

    #[Test]
    public function storedEmbedOfAnotherFormFallsBackToTheDefaultEmbed(): void
    {
        $this->client->method('getFormById')->willReturn(Form::fromArray(['formId' => 'f1', 'embedId' => 'embed-default']));
        $this->stubEmbedsById(
            new Embed('embed-default', 'Kontakt', 'parent-1', '', '', [], []),
            new Embed('embed-other', 'Anders', 'parent-2', '', '', [], []),
        );

        $form = $this->service->getFormByIdCached($this->settings, 'f1', 'embed-other');

        self::assertSame('embed-default', $form?->resolveEmbed('embed-other')?->embedId);
    }

    #[Test]
    public function deletedStoredEmbedFallsBackToTheDefaultEmbed(): void
    {
        $this->client->method('getFormById')->willReturn(Form::fromArray(['formId' => 'f1', 'embedId' => 'embed-default']));
        $this->stubEmbedsById(new Embed('embed-default', 'Kontakt', 'parent-1', '', '', [], []));

        $form = $this->service->getFormByIdCached($this->settings, 'f1', 'embed-deleted');

        self::assertSame('embed-default', $form?->resolveEmbed('embed-deleted')?->embedId);
    }

    #[Test]
    public function missingDefaultEmbedKeepsTheDerivedEmbed(): void
    {
        $this->client->method('getFormById')->willReturn(Form::fromArray(['formId' => 'f1', 'embedId' => 'embed-1']));
        $this->stubEmbedsById();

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

    private function stubEmbedsById(Embed ...$embeds): void
    {
        $byId = [];
        foreach ($embeds as $embed) {
            $byId[$embed->id] = $embed;
        }
        $this->client->method('getEmbedById')->willReturnCallback(
            static fn(ApiSettings $settings, string $embedId): Embed => $byId[$embedId] ?? throw new NotFoundException('missing')
        );
    }

    private function stubEmbeds(Embed ...$embeds): void
    {
        $this->client->method('getEmbeds')
            ->willReturn(new PagedResult(array_values($embeds), count($embeds), 1, 0, 100));
    }
}
