<?php

declare(strict_types=1);

namespace Dyver\SyliusDyverPlugin\Catalog\Upsert;

final class UpsertResult
{
    /** @param list<string> $reasons */
    public function __construct(
        public readonly string $key,
        public readonly bool $accepted,
        public readonly bool $created,
        public readonly array $reasons,
    ) {
    }

    /** @return array{key: string, accepted: bool, created: bool, reasons: list<string>} */
    public function toArray(): array
    {
        return ['key' => $this->key, 'accepted' => $this->accepted, 'created' => $this->created, 'reasons' => $this->reasons];
    }
}
