<?php

declare(strict_types=1);

namespace Formcentric\Connect\Api;

use Formcentric\Connect\Api\Model\Embed;
use Formcentric\Connect\Api\Model\Folder;
use Formcentric\Connect\Api\Model\Form;
use Formcentric\Connect\Api\Model\PagedResult;
use TYPO3\CMS\Core\Http\RequestFactory;

/**
 * Read access to the Formcentric Cloud CMS API.
 */
class FormcentricCmsApiClient
{
    public function __construct(
        private readonly RequestFactory $requestFactory,
        private readonly TokenProvider $tokenProvider,
    ) {}

    /**
     * @return PagedResult<Form>
     */
    public function getForms(
        ApiSettings $settings,
        string $search = '',
        string $folder = '',
        int $page = 0,
        int $size = 30,
        string $sort = '',
        ?bool $published = null,
    ): PagedResult {
        $data = $this->get($settings, 'forms', [
            'search' => $search,
            'folder' => $folder,
            'page' => (string)$page,
            'size' => (string)$size,
            'sort' => $sort,
            'published' => $published === null ? '' : ($published ? 'true' : 'false'),
        ]);
        return PagedResult::fromArray($data, Form::fromArray(...));
    }

    public function getFormById(ApiSettings $settings, string $formId): Form
    {
        return Form::fromArray($this->get($settings, 'forms/' . rawurlencode($formId)));
    }

    /**
     * @return PagedResult<Embed>
     */
    public function getEmbeds(
        ApiSettings $settings,
        string $search = '',
        string $folder = '',
        int $page = 0,
        int $size = 100,
        string $sort = '',
    ): PagedResult {
        $data = $this->get($settings, 'embeds', [
            'search' => $search,
            'folder' => $folder,
            'page' => (string)$page,
            'size' => (string)$size,
            'sort' => $sort,
        ]);
        return PagedResult::fromArray($data, Embed::fromArray(...));
    }

    public function getEmbedById(ApiSettings $settings, string $embedId): Embed
    {
        return Embed::fromArray($this->get($settings, 'embeds/' . rawurlencode($embedId)));
    }

    /**
     * @return PagedResult<Folder>
     */
    public function getFolders(ApiSettings $settings, string $search = '', int $page = 0, int $size = 100, string $sort = ''): PagedResult
    {
        $data = $this->get($settings, 'folders', [
            'search' => $search,
            'page' => (string)$page,
            'size' => (string)$size,
            'sort' => $sort,
        ]);
        return PagedResult::fromArray($data, Folder::fromArray(...));
    }

    public function getFolderById(ApiSettings $settings, string $folderId): Folder
    {
        return Folder::fromArray($this->get($settings, 'folders/' . rawurlencode($folderId)));
    }

    /**
     * @param array<string, string> $params Empty values are omitted.
     * @return array<string, mixed>
     */
    private function get(ApiSettings $settings, string $path, array $params = []): array
    {
        $query = http_build_query(array_filter($params, static fn(string $value): bool => $value !== ''));
        $url = $settings->apiUri() . '/' . $path . ($query !== '' ? '?' . $query : '');

        try {
            $response = $this->requestFactory->request($url, 'GET', [
                'headers' => [
                    'Accept' => 'application/json',
                    'Authorization' => 'Bearer ' . $this->tokenProvider->getToken($settings),
                    'User-Agent' => $settings->userAgent,
                ],
                'timeout' => $settings->timeout,
                'http_errors' => false,
            ]);
        } catch (ApiException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new ApiException('Request to Formcentric Cloud failed: ' . $e->getMessage(), 1730000004, $e);
        }

        $status = $response->getStatusCode();
        if ($status === 404) {
            throw new NotFoundException(sprintf('Formcentric Cloud has no resource at %s.', $path), 1730000005);
        }
        if ($status !== 200) {
            throw new ApiException(sprintf('Formcentric Cloud responded with status %d for %s.', $status, $path), 1730000006);
        }

        $data = json_decode((string)$response->getBody(), true);
        if (!is_array($data)) {
            throw new ApiException('Formcentric Cloud returned an invalid JSON response.', 1730000007);
        }
        return $data;
    }
}
