<?php

declare(strict_types=1);

namespace Formcentric\Connect\Tests\Unit\Api\Model;

use Formcentric\Connect\Api\Model\Embed;
use Formcentric\Connect\Api\Model\Form;
use Formcentric\Connect\Api\Model\FormEmbed;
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
    public function withEmbedsAttachesTheEmbedsOfTheParent(): void
    {
        $form = Form::fromArray(['formId' => 'form-1', 'embedId' => 'embed-default']);
        $attached = $form->withEmbeds('parent-1', [
            FormEmbed::fromEmbed(new Embed('embed-default', 'Kontakt', 'parent-1', '2026-01-01T10:00:00Z',
                'design-1', ['*' => 'Oslo', 'de' => 'Oslo'], ['de' => true]), true),
            FormEmbed::fromEmbed(new Embed('embed-dark', 'Kontakt dunkel', 'parent-1', '2026-01-02T10:00:00Z',
                'design-2', ['*' => 'Gotham', 'de' => 'Gotham dunkel'], ['de' => true, 'en' => false]), false),
        ]);

        self::assertCount(2, $attached->embeds);
        self::assertSame('parent-1', $attached->parentId);
        self::assertSame('embed-default', $attached->defaultEmbed()?->embedId);
        self::assertSame('Kontakt dunkel', $attached->findEmbed('embed-dark')?->label);
        self::assertSame('Gotham dunkel', $attached->findEmbed('embed-dark')?->designLabel('de-DE'));
        self::assertSame('Gotham', $attached->findEmbed('embed-dark')?->designLabel('en'));
        self::assertSame(['de' => true, 'en' => false], $attached->findEmbed('embed-dark')?->translations);
        self::assertSame('design-2', $attached->toArray()['embeds'][1]['designId']);
    }

    #[Test]
    public function fromArrayDerivesTheDefaultEmbedFromTheEmbedId(): void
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
        $form = Form::fromArray(['formId' => 'form-1', 'embedId' => 'embed-default'])->withEmbeds('parent-1', [
            new FormEmbed('embed-default', true, '', []),
            new FormEmbed('embed-dark', false, '', []),
        ]);

        self::assertSame('embed-dark', $form->resolveEmbed('embed-dark')?->embedId);
        self::assertSame('embed-default', $form->resolveEmbed('')?->embedId);
        self::assertSame('embed-default', $form->resolveEmbed('embed-deleted')?->embedId);
        self::assertNull(Form::fromArray(['formId' => 'form-2'])->resolveEmbed('embed-dark'));
    }

    #[Test]
    public function embedPublishedIsDerivedFromTheTranslations(): void
    {
        self::assertTrue((new Embed('e', 'l', 'p', '', '', [], ['de' => false, 'en' => true]))->published());
        self::assertFalse((new Embed('e', 'l', 'p', '', '', [], ['de' => false]))->published());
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
