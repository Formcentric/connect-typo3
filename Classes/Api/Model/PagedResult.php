<?php

declare(strict_types=1);

namespace Formcentric\Connect\Api\Model;

/**
 * One page of a paginated API response.
 *
 * @template T of object
 */
final class PagedResult
{
    /**
     * @param list<T> $content
     * @param int $excluded Items of this page left out of the content, still counted in the total.
     */
    public function __construct(
        public readonly array $content,
        public readonly int $totalElements,
        public readonly int $totalPages,
        public readonly int $number,
        public readonly int $size,
        public readonly int $excluded = 0,
    ) {}

    /**
     * @template U of object
     * @param array<string, mixed> $data
     * @param callable(array<string, mixed>): U $mapItem
     * @return self<U>
     */
    public static function fromArray(array $data, callable $mapItem): self
    {
        $content = array_values(array_map($mapItem, is_array($data['content'] ?? null) ? $data['content'] : []));
        $pageable = is_array($data['pageable'] ?? null) ? $data['pageable'] : [];
        return new self(
            $content,
            (int)($data['total'] ?? $data['totalElements'] ?? count($content)),
            (int)($data['totalPages'] ?? 1),
            (int)($data['number'] ?? $pageable['pageNumber'] ?? 0),
            (int)($data['size'] ?? count($content)),
        );
    }

    public function hasNext(): bool
    {
        return $this->number + 1 < $this->totalPages;
    }
}
