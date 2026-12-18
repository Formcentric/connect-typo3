<?php

declare(strict_types=1);

namespace Formcentric\Connect\Tests\Unit\Api;

use Formcentric\Connect\Api\ApiException;
use Formcentric\Connect\Api\ApiSettings;
use Formcentric\Connect\Api\FormcentricCmsApiClient;
use Formcentric\Connect\Api\NotFoundException;
use Formcentric\Connect\Api\TokenProvider;
use Formcentric\Connect\Tests\Unit\MemoryCacheTrait;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class FormcentricCmsApiClientTest extends UnitTestCase
{
    use MemoryCacheTrait;

    protected bool $resetSingletonInstances = true;

    private ApiSettings $settings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->settings = ApiSettings::create('client.formcentric.dev', 'secret');
    }

    #[Test]
    public function getFormsRequestsTokenAndFormsWithFilters(): void
    {
        $calls = [];
        $requestFactory = $this->requestFactory(function (string $url, string $method, array $options) use (&$calls): ResponseInterface {
            $calls[] = [$url, $method, $options];
            if (str_contains($url, '/openid-connect/token')) {
                return $this->jsonResponse(['access_token' => 'jwt', 'expires_in' => 300]);
            }
            return $this->jsonResponse(['content' => [['formId' => 'f1', 'name' => 'One']], 'totalElements' => 1, 'totalPages' => 1, 'number' => 0, 'size' => 30]);
        });

        $client = $this->client($requestFactory);
        $result = $client->getForms($this->settings, 'contact', 'folder-1', 2, 30, 'changed:desc', true);

        self::assertCount(2, $calls);
        [$tokenUrl, $tokenMethod, $tokenOptions] = $calls[0];
        self::assertSame('https://login.formcentric.dev/realms/formcentric/protocol/openid-connect/token', $tokenUrl);
        self::assertSame('POST', $tokenMethod);
        self::assertSame('grant_type=password&username=client.formcentric.dev&password=secret&client_id=api', $tokenOptions['body']);

        [$formsUrl, $formsMethod, $formsOptions] = $calls[1];
        self::assertSame('https://api.formcentric.dev/cms/forms?search=contact&folder=folder-1&page=2&size=30&sort=changed%3Adesc&published=true', $formsUrl);
        self::assertSame('GET', $formsMethod);
        self::assertSame('Bearer jwt', $formsOptions['headers']['Authorization']);

        self::assertSame('f1', $result->content[0]->formId);
        self::assertSame(1, $result->totalElements);
    }

    #[Test]
    public function emptyFilterValuesAreOmittedFromQuery(): void
    {
        $urls = [];
        $requestFactory = $this->requestFactory(function (string $url) use (&$urls): ResponseInterface {
            $urls[] = $url;
            return str_contains($url, '/token')
                ? $this->jsonResponse(['access_token' => 'jwt', 'expires_in' => 300])
                : $this->jsonResponse(['content' => []]);
        });

        $this->client($requestFactory)->getForms($this->settings);

        self::assertSame('https://api.formcentric.dev/cms/forms?page=0&size=30', $urls[1]);
    }

    #[Test]
    public function tokenIsReusedForSubsequentRequests(): void
    {
        $tokenRequests = 0;
        $requestFactory = $this->requestFactory(function (string $url) use (&$tokenRequests): ResponseInterface {
            if (str_contains($url, '/token')) {
                $tokenRequests++;
                return $this->jsonResponse(['access_token' => 'jwt', 'expires_in' => 300]);
            }
            return $this->jsonResponse(['formId' => 'f1']);
        });

        $client = $this->client($requestFactory);
        $client->getFormById($this->settings, 'f1');
        $client->getFormById($this->settings, 'f1');

        self::assertSame(1, $tokenRequests);
    }

    #[Test]
    public function getEmbedsRequestsTheEmbedsEndpointAndMapsTheEmbeds(): void
    {
        $urls = [];
        $requestFactory = $this->requestFactory(function (string $url) use (&$urls): ResponseInterface {
            $urls[] = $url;
            return str_contains($url, '/token')
                ? $this->jsonResponse(['access_token' => 'jwt', 'expires_in' => 300])
                : $this->jsonResponse(['content' => [[
                    'id' => 'embed-1',
                    'label' => 'Kontakt',
                    'parentId' => 'parent-1',
                    'created' => '2026-01-01T10:00:00Z',
                    'designId' => 'design-1',
                    'designLabels' => ['*' => 'Oslo'],
                    'translations' => ['de' => true, 'en' => false],
                ]], 'totalElements' => 1, 'totalPages' => 1, 'number' => 0, 'size' => 100]);
        });

        $result = $this->client($requestFactory)->getEmbeds($this->settings);

        self::assertSame('https://api.formcentric.dev/cms/embeds?page=0&size=100', $urls[1]);
        $embed = $result->content[0];
        self::assertSame('embed-1', $embed->id);
        self::assertSame('Kontakt', $embed->label);
        self::assertSame('parent-1', $embed->parentId);
        self::assertSame('design-1', $embed->designId);
        self::assertSame(['de' => true, 'en' => false], $embed->translations);
        self::assertTrue($embed->published());
    }

    #[Test]
    public function getEmbedByIdRequestsTheSingleEmbedEndpoint(): void
    {
        $urls = [];
        $requestFactory = $this->requestFactory(function (string $url) use (&$urls): ResponseInterface {
            $urls[] = $url;
            return str_contains($url, '/token')
                ? $this->jsonResponse(['access_token' => 'jwt', 'expires_in' => 300])
                : $this->jsonResponse(['id' => 'embed-1', 'label' => 'Kontakt', 'parentId' => 'parent-1', 'translations' => ['de' => true]]);
        });

        $embed = $this->client($requestFactory)->getEmbedById($this->settings, 'embed-1');

        self::assertSame('https://api.formcentric.dev/cms/embeds/embed-1', $urls[1]);
        self::assertSame('parent-1', $embed->parentId);
    }

    #[Test]
    public function pagingIsReadFromTotalAndPageable(): void
    {
        $requestFactory = $this->requestFactory(fn(string $url): ResponseInterface => str_contains($url, '/token')
            ? $this->jsonResponse(['access_token' => 'jwt', 'expires_in' => 300])
            : $this->jsonResponse([
                'content' => [['id' => 'embed-1']],
                'pageable' => ['paged' => true, 'pageNumber' => 1, 'pageSize' => 1],
                'total' => 3,
                'size' => 1,
                'totalPages' => 3,
                'numberOfElements' => 1,
            ]));

        $result = $this->client($requestFactory)->getEmbeds($this->settings, page: 1, size: 1);

        self::assertSame(3, $result->totalElements);
        self::assertSame(1, $result->number);
        self::assertTrue($result->hasNext());
    }

    #[Test]
    public function missingFormThrowsNotFoundException(): void
    {
        $requestFactory = $this->requestFactory(fn(string $url): ResponseInterface => str_contains($url, '/token')
            ? $this->jsonResponse(['access_token' => 'jwt', 'expires_in' => 300])
            : $this->jsonResponse([], 404));

        $this->expectException(NotFoundException::class);
        $this->client($requestFactory)->getFormById($this->settings, 'missing');
    }

    #[Test]
    public function failedTokenRequestThrowsApiException(): void
    {
        $requestFactory = $this->requestFactory(fn(): ResponseInterface => $this->jsonResponse(['error' => 'invalid_grant'], 401));

        $this->expectException(ApiException::class);
        $this->expectExceptionCode(1730000002);
        $this->client($requestFactory)->getFormById($this->settings, 'f1');
    }

    private function client(RequestFactory $requestFactory): FormcentricCmsApiClient
    {
        $cache = self::memoryCache();
        return new FormcentricCmsApiClient($requestFactory, new TokenProvider($requestFactory, $cache));
    }

    private function requestFactory(callable $handler): RequestFactory
    {
        $requestFactory = $this->createMock(RequestFactory::class);
        $requestFactory->method('request')->willReturnCallback($handler);
        return $requestFactory;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function jsonResponse(array $data, int $status = 200): ResponseInterface
    {
        $response = new Response(null, $status, ['Content-Type' => 'application/json']);
        $response->getBody()->write(json_encode($data, JSON_THROW_ON_ERROR));
        $response->getBody()->rewind();
        return $response;
    }
}
