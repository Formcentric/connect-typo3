<?php

declare(strict_types=1);

namespace Formcentric\Connect\Api\Model;

final class Form
{
    public function __construct(
        public readonly string $formId,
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
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            (string)($data['formId'] ?? ''),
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
            (string)($data['embedId'] ?? ''),
        );
    }

    public function editorName(): string
    {
        return trim($this->editorFirstName . ' ' . $this->editorLastName);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
