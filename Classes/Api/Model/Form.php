<?php

declare(strict_types=1);

namespace Formcentric\Connect\Api\Model;

final class Form
{
    /**
     * @param list<FormEmbed> $embeds The embeds of the form, the default embed first.
     */
    public function __construct(
        public readonly string $formId,
        public readonly string $parentId,
        public readonly string $name,
        public readonly string $state,
        public readonly string $language,
        public readonly string $defaultLanguage,
        public readonly string $created,
        public readonly string $changed,
        public readonly string $folderId,
        public readonly string $folderName,
        public readonly string $editorFirstName,
        public readonly string $editorLastName,
        public readonly bool $published,
        public readonly string $embedId,
        public readonly array $embeds = [],
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $embedId = (string)($data['embedId'] ?? '');
        // The embeds come from the embeds endpoint, see withEmbeds(). Until they are attached,
        // the default embed is derived from the form's embed ID.
        $embeds = $embedId !== '' ? [new FormEmbed($embedId, true, '', [])] : [];
        return new self(
            (string)($data['formId'] ?? ''),
            '',
            (string)($data['name'] ?? ''),
            (string)($data['state'] ?? ''),
            (string)($data['language'] ?? ''),
            (string)($data['defaultLanguage'] ?? ''),
            (string)($data['created'] ?? ''),
            (string)($data['changed'] ?? ''),
            (string)($data['folderId'] ?? ''),
            (string)($data['folderName'] ?? ''),
            (string)($data['editorFirstName'] ?? ''),
            (string)($data['editorLastName'] ?? ''),
            (bool)($data['published'] ?? false),
            $embedId,
            $embeds,
        );
    }

    /**
     * A copy of the form with the embeds of its parent attached.
     *
     * @param list<FormEmbed> $embeds
     */
    public function withEmbeds(string $parentId, array $embeds): self
    {
        return new self(
            $this->formId,
            $parentId,
            $this->name,
            $this->state,
            $this->language,
            $this->defaultLanguage,
            $this->created,
            $this->changed,
            $this->folderId,
            $this->folderName,
            $this->editorFirstName,
            $this->editorLastName,
            $this->published,
            $this->embedId,
            $embeds,
        );
    }

    public function editorName(): string
    {
        return trim($this->editorFirstName . ' ' . $this->editorLastName);
    }

    public function defaultEmbed(): ?FormEmbed
    {
        foreach ($this->embeds as $embed) {
            if ($embed->defaultEmbed) {
                return $embed;
            }
        }
        return $this->embeds[0] ?? null;
    }

    public function findEmbed(string $embedId): ?FormEmbed
    {
        foreach ($this->embeds as $embed) {
            if ($embedId !== '' && $embed->embedId === $embedId) {
                return $embed;
            }
        }
        return null;
    }

    /**
     * The stored embed while it exists, otherwise the default embed, null without embeds.
     */
    public function resolveEmbed(string $embedId): ?FormEmbed
    {
        return $this->findEmbed($embedId) ?? $this->defaultEmbed();
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = get_object_vars($this);
        $data['embeds'] = array_map(static fn(FormEmbed $embed): array => $embed->toArray(), $this->embeds);
        return $data;
    }
}
