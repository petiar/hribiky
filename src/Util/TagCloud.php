<?php

namespace App\Util;

/**
 * Tag cloud – čím viac, tým väčšie písmo. Váha je logaritmická, aby pár veľkých
 * položiek nezatienilo ostatné; položky sú zoradené abecedne (podľa jazyka).
 */
final class TagCloud
{
    public const LEVELS = 6;

    /**
     * @template T of array
     * @param list<T>             $items
     * @param callable(T): string $label
     * @param callable(T): int    $count
     * @return list<T&array{label: string, weight: int}> weight 1..LEVELS
     */
    public static function build(array $items, callable $label, callable $count, string $locale): array
    {
        if ($items === []) {
            return [];
        }

        $logs = array_map(fn ($i) => log(max(1, $count($i))), $items);
        $min = min($logs);
        $span = max($logs) - $min;

        $cloud = [];
        foreach ($items as $k => $item) {
            $weight = $span > 0
                ? 1 + (int) round(($logs[$k] - $min) / $span * (self::LEVELS - 1))
                : (int) ceil(self::LEVELS / 2);
            $cloud[] = $item + ['label' => $label($item), 'weight' => $weight];
        }

        $collator = new \Collator($locale);
        usort($cloud, fn ($a, $b) => $collator->compare($a['label'], $b['label']));

        return $cloud;
    }
}
