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
     */
    public function __construct(
        public readonly string $embedId,
        public readonly bool $defaultEmbed,
        public readonly string $designId,
        public readonly array $designLabels,
        public readonly bool $designAssigned = true,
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
        return new self(
            (string)($data['embedId'] ?? ''),
            (bool)($data['defaultEmbed'] ?? false),
            (string)($data['designId'] ?? ''),
            $labels,
            (bool)($data['designAssigned'] ?? true),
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
