<?php

declare(strict_types=1);

namespace Formcentric\Connect\Api\Model;

/**
 * An embed as listed by the CMS API endpoint /cms/embeds.
 */
final class Embed
{
    /**
     * @param string $label The editorial label, the names of all language variants of the form where none is set.
     * @param string $parentId The ID shared by all language variants of the embed's form.
     * @param array<string, string> $designLabels Labels of the effective design keyed by language, '*' is the fallback.
     * @param array<string, bool> $translations The languages of all variants of the form, each mapped to whether
     *                                          that variant is published.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $label,
        public readonly string $parentId,
        public readonly string $created,
        public readonly string $designId,
        public readonly array $designLabels,
        public readonly array $translations,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $labels = [];
        foreach (is_array($data['designLabels'] ?? null) ? $data['designLabels'] : [] as $language => $label) {
            if (is_string($label) && $label !== '') {
                $labels[(string)$language] = $label;
            }
        }
        $translations = [];
        foreach (is_array($data['translations'] ?? null) ? $data['translations'] : [] as $language => $published) {
            $translations[(string)$language] = (bool)$published;
        }
        return new self(
            (string)($data['id'] ?? ''),
            (string)($data['label'] ?? ''),
            (string)($data['parentId'] ?? ''),
            (string)($data['created'] ?? ''),
            (string)($data['designId'] ?? ''),
            $labels,
            $translations,
        );
    }

    /**
     * Whether any language variant of the form is published.
     */
    public function published(): bool
    {
        return in_array(true, $this->translations, true);
    }
}
