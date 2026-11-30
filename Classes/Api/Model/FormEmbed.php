<?php

declare(strict_types=1);

namespace Formcentric\Connect\Api\Model;

/**
 * An embed of a form with the design it is delivered with.
 */
final class FormEmbed
{
    /**
     * @param bool $designAssigned False when the embed uses the tenant's default design, which is then described.
     * @param array<string, string> $designLabels Labels keyed by language, '*' is the fallback.
     * @param string $label The label as delivered by the API, the editorial label or the variant names.
     * @param array<string, bool> $translations The languages of all variants, mapped to their published state.
     */
    public function __construct(
        public readonly string $embedId,
        public readonly bool $defaultEmbed,
        public readonly string $designId,
        public readonly array $designLabels,
        public readonly bool $designAssigned = true,
        public readonly string $label = '',
        public readonly array $translations = [],
        public readonly string $created = '',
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
            (string)($data['embedId'] ?? ''),
            (bool)($data['defaultEmbed'] ?? false),
            (string)($data['designId'] ?? ''),
            $labels,
            (bool)($data['designAssigned'] ?? true),
            (string)($data['label'] ?? ''),
            $translations,
            (string)($data['created'] ?? ''),
        );
    }

    public static function fromEmbed(Embed $embed, bool $defaultEmbed): self
    {
        return new self(
            $embed->id,
            $defaultEmbed,
            $embed->designId,
            $embed->designLabels,
            true,
            $embed->label,
            $embed->translations,
            $embed->created,
        );
    }

    /**
     * Label for a locale such as "de-DE", falling back to the language, '*' and any label.
     */
    public function designLabel(string $locale): string
    {
        $language = strtolower(explode('-', str_replace('_', '-', $locale))[0]);
        foreach ([$locale, $language, '*'] as $key) {
            if (isset($this->designLabels[$key])) {
                return $this->designLabels[$key];
            }
        }
        return $this->designLabels !== [] ? (string)reset($this->designLabels) : '';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
