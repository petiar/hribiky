<?php

namespace App\Tests\Enum;

use App\Enum\BadgeType;
use PHPUnit\Framework\TestCase;

class BadgeTypeTest extends TestCase
{
    public function testNewYearBadges(): void
    {
        $this->assertSame(BadgeType::Novorocnik2027, BadgeType::newYearFor(2027));
        $this->assertNull(BadgeType::newYearFor(2026));
        $this->assertSame(2030, BadgeType::Novorocnik2030->newYear());
        $this->assertNull(BadgeType::Vyskar->newYear());
        $this->assertSame('Novoročník 2030', BadgeType::Novorocnik2030->label());
        $this->assertStringContainsString('1. januára 2030', BadgeType::Novorocnik2030->description());
        $this->assertFalse(BadgeType::Novorocnik2030->isTrophy());
        $this->assertSame('novorocnik', BadgeType::Novorocnik2030->iconSlug());
    }

    public function testEveryTypeFitsDbColumn(): void
    {
        foreach (BadgeType::cases() as $type) {
            $this->assertLessThanOrEqual(32, strlen($type->value));
        }
    }

    public function testListedShowsNewYearBadgesOnlyUntilNextNewYear(): void
    {
        $listed = BadgeType::listed(new \DateTimeImmutable('2026-12-26'));
        $this->assertContains(BadgeType::Novorocnik2027, $listed);
        $this->assertNotContains(BadgeType::Novorocnik2028, $listed);
        $this->assertContains(BadgeType::Vyskar, $listed);

        $listed = BadgeType::listed(new \DateTimeImmutable('2030-03-01'));
        $this->assertContains(BadgeType::Novorocnik2027, $listed);
        $this->assertContains(BadgeType::Novorocnik2031, $listed);
        $this->assertNotContains(BadgeType::Novorocnik2032, $listed);
    }
}
