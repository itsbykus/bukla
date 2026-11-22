<?php

namespace App\Support;

use App\Enums\Profession;

/**
 * Profession-aware wording, e.g. "Müşteri" for a berber, "Danışan" for a diyetisyen.
 */
final readonly class Terminology
{
    private function __construct(private Profession $profession) {}

    public static function for(Profession $profession): self
    {
        return new self($profession);
    }

    public function get(string $term): string
    {
        return __("terms.{$term}.{$this->profession->group()->value}");
    }
}
