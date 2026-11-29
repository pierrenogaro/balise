<?php

namespace App\Habit;

/** Une habitude du catalogue de suggestions, avec POURQUOI elle aide et un EXEMPLE concret. */
final readonly class CatalogHabit
{
    public function __construct(
        public string $key,
        public string $name,
        public string $category,
        public string $why,
        public string $example,
    ) {
    }
}
