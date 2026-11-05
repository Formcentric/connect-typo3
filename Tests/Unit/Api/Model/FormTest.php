<?php

declare(strict_types=1);

namespace Formcentric\Connect\Tests\Unit\Api\Model;

use Formcentric\Connect\Api\Model\Form;
use Formcentric\Connect\Api\Model\PagedResult;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class FormTest extends UnitTestCase
{
    #[Test]
    public function fromArrayMapsAllFields(): void
    {
        $form = Form::fromArray([
            'formId' => 'form-1',
            'name' => 'Contact',
            'state' => 'state.published',
            'language' => 'de',
            'defaultLanguage' => 'de',
            'created' => '2026-01-01T10:00:00Z',
            'changed' => '2026-02-01T10:00:00Z',
            'folderId' => 'folder-1',
            'folderName' => 'Marketing',
            'editorFirstName' => 'Anja',
            'editorLastName' => 'Admin',
            'published' => true,
            'embedId' => 'embed-1',
        ]);

        self::assertSame('form-1', $form->formId);
        self::assertSame('Contact', $form->name);
        self::assertTrue($form->published);
        self::assertSame('Anja Admin', $form->editorName());
    }

    #[Test]
    public function fromArrayToleratesMissingFields(): void
    {
        $form = Form::fromArray(['formId' => 'form-1']);

        self::assertSame('', $form->name);
        self::assertFalse($form->published);
        self::assertSame('', $form->editorName());
    }

    #[Test]
    public function pagedResultMapsContentAndPagination(): void
    {
        $result = PagedResult::fromArray([
            'content' => [['formId' => 'a'], ['formId' => 'b']],
            'totalElements' => 31,
            'totalPages' => 2,
            'number' => 0,
            'size' => 30,
        ], Form::fromArray(...));

        self::assertCount(2, $result->content);
        self::assertSame('b', $result->content[1]->formId);
        self::assertSame(31, $result->totalElements);
        self::assertTrue($result->hasNext());
    }
}
