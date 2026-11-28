<?php

namespace App\Tests\Util;

use App\Util\TagCloud;
use PHPUnit\Framework\TestCase;

class TagCloudTest extends TestCase
{
    private function build(array $items, string $locale = 'sk'): array
    {
        return TagCloud::build($items, fn ($i) => $i['name'], fn ($i) => $i['count'], $locale);
    }

    public function testEmpty(): void
    {
        $this->assertSame([], $this->build([]));
    }

    public function testWeightsAreLogarithmicFromMinToMax(): void
    {
        $cloud = $this->build([
            ['name' => 'A', 'count' => 1],
            ['name' => 'B', 'count' => 10],
            ['name' => 'C', 'count' => 100],
        ]);

        $this->assertSame([1, 4, 6], array_column($cloud, 'weight'));
    }

    public function testSameCountsGetMiddleWeight(): void
    {
        $cloud = $this->build([['name' => 'A', 'count' => 5], ['name' => 'B', 'count' => 5]]);

        $this->assertSame([3, 3], array_column($cloud, 'weight'));
    }

    public function testSortedAlphabeticallyWithSlovakCollation(): void
    {
        $cloud = $this->build([
            ['name' => 'Žiar', 'count' => 9],
            ['name' => 'Chočské vrchy', 'count' => 1],
            ['name' => 'Čergov', 'count' => 3],
            ['name' => 'Hájske', 'count' => 2],
            ['name' => 'Cerová vrchovina', 'count' => 4],
        ]);

        // slovenská abeceda: c < č < … < h < ch < … < ž
        $this->assertSame(
            ['Cerová vrchovina', 'Čergov', 'Hájske', 'Chočské vrchy', 'Žiar'],
            array_column($cloud, 'label'),
        );
        $this->assertSame(9, $cloud[4]['count'], 'pôvodné kľúče zostávajú');
    }
}
