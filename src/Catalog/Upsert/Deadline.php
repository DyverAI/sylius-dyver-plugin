<?php

declare(strict_types=1);

namespace Dyver\SyliusDyverPlugin\Catalog\Upsert;

/** When one upsert request must stop downloading images, so it answers well before Dyver stops waiting. */
final class Deadline
{
    private function __construct(private readonly float $at)
    {
    }

    public static function in(int $seconds): self
    {
        return new self(microtime(true) + $seconds);
    }

    public function remaining(): float
    {
        return max(0.0, $this->at - microtime(true));
    }
}
