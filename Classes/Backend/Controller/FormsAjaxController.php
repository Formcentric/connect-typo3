<?php

declare(strict_types=1);

namespace Formcentric\Connect\Backend\Controller;

use Formcentric\Connect\Api\ApiException;
use Formcentric\Connect\Api\Model\Folder;
use Formcentric\Connect\Api\Model\Form;
use Formcentric\Connect\Api\NotFoundException;
use Formcentric\Connect\Backend\FormPresenter;
use Formcentric\Connect\Service\FormcentricConnectService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use TYPO3\CMS\Core\Http\JsonResponse;

/**
 * AJAX endpoints used by the form selector in the backend.
 */
final class FormsAjaxController implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    public function __construct(
        private readonly FormcentricConnectService $service,
        private readonly FormPresenter $presenter,
    ) {}

    public function listAction(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $settings = $this->service->settingsForPage((int)($query['pageId'] ?? 0));
        if (!$settings->isConfigured()) {
            return $this->error(412, 'notConfigured');
        }

        $published = match ((string)($query['published'] ?? 'true')) {
            'true' => true,
            'false' => false,
            default => null,
        };

        try {
            $result = $this->service->getForms(
                $settings,
                (string)($query['search'] ?? ''),
                (string)($query['folder'] ?? ''),
                max(0, (int)($query['page'] ?? 0)),
                (string)($query['sort'] ?? 'changed:desc'),
                $published
            );
        } catch (ApiException $e) {
            return $this->apiError($e);
        }

        return new JsonResponse([
            'content' => array_map(fn(Form $form): array => $this->presenter->present($form, $settings), $result->content),
            'totalElements' => $result->totalElements,
            'excluded' => $result->excluded,
            'totalPages' => $result->totalPages,
            'number' => $result->number,
            'hasNext' => $result->hasNext(),
        ]);
    }

    public function showAction(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $settings = $this->service->settingsForPage((int)($query['pageId'] ?? 0));
        if (!$settings->isConfigured()) {
            return $this->error(412, 'notConfigured');
        }
        $formId = (string)($query['formId'] ?? '');
        if ($formId === '') {
            return $this->error(400, 'missingFormId');
        }

        try {
            $form = $this->service->getFormById($settings, $formId, (string)($query['embedId'] ?? ''));
        } catch (NotFoundException) {
            return $this->error(404, 'notFound');
        } catch (ApiException $e) {
            return $this->apiError($e);
        }

        return new JsonResponse($this->presenter->present($form, $settings));
    }

    public function foldersAction(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $settings = $this->service->settingsForPage((int)($query['pageId'] ?? 0));
        if (!$settings->isConfigured()) {
            return $this->error(412, 'notConfigured');
        }

        try {
            $result = $this->service->getFolders($settings, (string)($query['search'] ?? ''));
        } catch (ApiException $e) {
            return $this->apiError($e);
        }

        return new JsonResponse([
            'content' => array_map(static fn(Folder $folder): array => ['id' => $folder->id, 'name' => $folder->name], $result->content),
        ]);
    }

    private function apiError(ApiException $exception): ResponseInterface
    {
        $this->logger?->warning('Formcentric Cloud request failed: {message}', ['message' => $exception->getMessage()]);
        return $this->error(502, $exception->getMessage());
    }

    private function error(int $status, string $message): ResponseInterface
    {
        return new JsonResponse(['error' => $message], $status);
    }
}
