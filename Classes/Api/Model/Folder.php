<?php

declare(strict_types=1);

namespace Formcentric\Connect\Api\Model;

final class Folder
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $changed,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            (string)($data['id'] ?? ''),
            (string)($data['name'] ?? ''),
            (string)($data['changed'] ?? ''),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
