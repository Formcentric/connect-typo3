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
    public function fromArrayMapsEmbedsWithTheirDesigns(): void
    {
        $form = Form::fromArray([
            'formId' => 'form-1',
            'embedId' => 'embed-default',
            'embeds' => [
                ['embedId' => 'embed-default', 'defaultEmbed' => true, 'designAssigned' => false, 'designId' => 'design-1', 'designLabels' => ['*' => 'Oslo', 'de' => 'Oslo']],
                ['embedId' => 'embed-dark', 'defaultEmbed' => false, 'designId' => 'design-2', 'designLabels' => ['*' => 'Gotham', 'de' => 'Gotham dunkel']],
                ['embedId' => ''],
            ],
        ]);

        self::assertCount(2, $form->embeds);
        self::assertSame('embed-default', $form->defaultEmbed()?->embedId);
        self::assertSame('Gotham dunkel', $form->findEmbed('embed-dark')?->designLabel('de-DE'));
        self::assertSame('Gotham', $form->findEmbed('embed-dark')?->designLabel('en'));
        self::assertSame('design-2', $form->toArray()['embeds'][1]['designId']);
        self::assertFalse($form->embeds[0]->designAssigned);
        self::assertTrue($form->embeds[1]->designAssigned);
    }

    #[Test]
    public function fromArrayDerivesTheDefaultEmbedFromTheEmbedIdOfOlderApis(): void
    {
        $form = Form::fromArray(['formId' => 'form-1', 'embedId' => 'embed-1']);

        self::assertCount(1, $form->embeds);
        self::assertTrue($form->embeds[0]->defaultEmbed);
        self::assertTrue($form->embeds[0]->designAssigned);
        self::assertSame('embed-1', $form->resolveEmbed('')?->embedId);
        self::assertSame('', $form->embeds[0]->designLabel('de'));
    }

    #[Test]
    public function resolveEmbedPrefersTheStoredEmbedAndFallsBackToTheDefault(): void
    {
        $form = Form::fromArray([
            'formId' => 'form-1',
            'embedId' => 'embed-default',
            'embeds' => [
                ['embedId' => 'embed-dark', 'defaultEmbed' => false],
                ['embedId' => 'embed-default', 'defaultEmbed' => true],
            ],
        ]);

        self::assertSame('embed-dark', $form->resolveEmbed('embed-dark')?->embedId);
        self::assertSame('embed-default', $form->resolveEmbed('')?->embedId);
        self::assertSame('embed-default', $form->resolveEmbed('embed-deleted')?->embedId);
        self::assertNull(Form::fromArray(['formId' => 'form-2'])->resolveEmbed('embed-dark'));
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
