<?php

namespace App\Service;

use App\Enum\BadgeType;
use Doctrine\DBAL\Connection;

/**
 * Pravidlá úspechov (odznaky, ktoré môže mať viac ľudí a raz získané sa nestrácajú)
 * podľa hríbikov, komentárov a hlásení. Len vypočíta, kto si čo zaslúži —
 * udeľuje BadgeCalculatorService.
 *
 * Dátumy sa posudzujú v miestnom čase (Silvester, ráno, rok…), nie v časovej zóne servera.
 */
class AchievementRules
{
    public const LOCAL_TIMEZONE = 'Europe/Bratislava';

    private const HOROLEZEC_RANGES = 5;
    private const ZIMNY_TURISTA_COUNT = 5;
    private const OZIVOVAC_QUIET_DAYS = 365;

    /** Názvy krajov tak, ako ich ukladá reverzné geokódovanie (Nominatim). */
    private const REGIONS_SK = [
        'Bratislavský kraj', 'Trnavský kraj', 'Trenčiansky kraj', 'Nitriansky kraj',
        'Žilinský kraj', 'Banskobystrický kraj', 'Prešovský kraj', 'Košický kraj',
    ];
    /** Kraj => akceptované názvy (Praha prichádza z Nominatimu v rôznych tvaroch). */
    private const REGIONS_CZ = [
        'Praha' => ['Hlavní město Praha', 'Praha'],
        'Středočeský kraj' => ['Středočeský kraj'],
        'Jihočeský kraj' => ['Jihočeský kraj'],
        'Plzeňský kraj' => ['Plzeňský kraj'],
        'Karlovarský kraj' => ['Karlovarský kraj'],
        'Ústecký kraj' => ['Ústecký kraj'],
        'Liberecký kraj' => ['Liberecký kraj'],
        'Královéhradecký kraj' => ['Královéhradecký kraj'],
        'Pardubický kraj' => ['Pardubický kraj'],
        'Kraj Vysočina' => ['Kraj Vysočina', 'Vysočina'],
        'Jihomoravský kraj' => ['Jihomoravský kraj'],
        'Olomoucký kraj' => ['Olomoucký kraj'],
        'Zlínský kraj' => ['Zlínský kraj'],
        'Moravskoslezský kraj' => ['Moravskoslezský kraj'],
    ];

    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * @return list<array{type: BadgeType, email: string, value: ?float, mushroomId: ?int}>
     *         Pri ročnom „Hríbkar roka“ najviac jeden víťaz za rok, pri stupňoch za počet len najvyšší.
     */
    public function compute(\DateTimeImmutable $now): array
    {
        $mushrooms = $this->loadMushrooms();
        $comments = $this->loadComments();
        $byEmail = [];
        foreach ($mushrooms as $m) {
            if ($m['email'] !== null) {
                $byEmail[$m['email']][] = $m;
            }
        }

        return [
            ...$this->countTiers($byEmail),
            ...$this->horolezec($byEmail),
            ...$this->krajanAndDvojdomy($byEmail),
            ...$this->priekopnik($mushrooms),
            ...$this->zimnyTurista($byEmail),
            ...$this->ranneVtaca($byEmail),
            ...$this->byDay($mushrooms, $comments),
            ...$this->ozivovac($mushrooms, $comments),
            ...$this->strazca(),
            ...$this->hribkarRoka($byEmail, $now),
        ];
    }

    /** @param array<string, list<array<string, mixed>>> $byEmail */
    private function countTiers(array $byEmail): array
    {
        $awards = [];
        foreach ($byEmail as $email => $list) {
            foreach (BadgeType::COUNT_TIERS as $threshold => $type) {
                if (count($list) >= $threshold) {
                    $awards[] = $this->award($type, $email, null, $list[$threshold - 1]['id']);
                    break;
                }
            }
        }

        return $awards;
    }

    private function horolezec(array $byEmail): array
    {
        $awards = [];
        foreach ($byEmail as $email => $list) {
            $ranges = array_unique(array_filter(array_column($list, 'range')));
            if (count($ranges) >= self::HOROLEZEC_RANGES) {
                $awards[] = $this->award(BadgeType::Horolezec, $email, count($ranges), null);
            }
        }

        return $awards;
    }

    private function krajanAndDvojdomy(array $byEmail): array
    {
        $czByName = [];
        foreach (self::REGIONS_CZ as $region => $names) {
            foreach ($names as $name) {
                $czByName[$name] = $region;
            }
        }

        $awards = [];
        foreach ($byEmail as $email => $list) {
            $sk = [];
            $cz = [];
            foreach ($list as $m) {
                $region = (string) $m['region'];
                if (in_array($region, self::REGIONS_SK, true)) {
                    $sk[$region] = true;
                } elseif (isset($czByName[$region])) {
                    $cz[$czByName[$region]] = true;
                }
            }

            if (count($sk) === count(self::REGIONS_SK) || count($cz) === count(self::REGIONS_CZ)) {
                $awards[] = $this->award(BadgeType::Krajan, $email, null, null);
            }
            if ($sk !== [] && $cz !== []) {
                $awards[] = $this->award(BadgeType::Dvojdomy, $email, null, null);
            }
        }

        return $awards;
    }

    /** Prvý zverejnený hríbik v pohorí alebo okrese (hodnota = počet takých oblastí). */
    private function priekopnik(array $mushrooms): array
    {
        $firstIn = [];
        foreach ($mushrooms as $m) {
            foreach (['range' => $m['range'], 'district' => $m['district']] as $kind => $area) {
                if ($area !== null && $area !== '') {
                    $firstIn[$kind . ':' . $area] ??= $m;
                }
            }
        }

        $pioneered = [];
        foreach ($firstIn as $m) {
            if ($m['email'] !== null) {
                $pioneered[$m['email']][] = $m['id'];
            }
        }

        $awards = [];
        foreach ($pioneered as $email => $ids) {
            $awards[] = $this->award(BadgeType::Priekopnik, $email, count($ids), $ids[0]);
        }

        return $awards;
    }

    private function zimnyTurista(array $byEmail): array
    {
        $awards = [];
        foreach ($byEmail as $email => $list) {
            $winter = array_values(array_filter($list, fn($m) => in_array((int) $m['local']->format('n'), [1, 2], true)));
            if (count($winter) >= self::ZIMNY_TURISTA_COUNT) {
                $awards[] = $this->award(BadgeType::ZimnyTurista, $email, null, $winter[self::ZIMNY_TURISTA_COUNT - 1]['id']);
            }
        }

        return $awards;
    }

    private function ranneVtaca(array $byEmail): array
    {
        $awards = [];
        foreach ($byEmail as $email => $list) {
            foreach ($list as $m) {
                if (in_array((int) $m['local']->format('G'), [4, 5], true)) {
                    $awards[] = $this->award(BadgeType::RanneVtaca, $email, null, $m['id']);
                    break;
                }
            }
        }

        return $awards;
    }

    /** Odznaky za príspevok (hríbik alebo komentár) v konkrétny deň: Silvester, sviatky, Nový rok. */
    private function byDay(array $mushrooms, array $comments): array
    {
        $contributions = [
            ...array_map(fn($m) => ['email' => $m['email'], 'local' => $m['local'], 'at' => $m['at'], 'mushroomId' => $m['id']], $mushrooms),
            ...array_map(fn($c) => ['email' => $c['email'], 'local' => $c['local'], 'at' => $c['at'], 'mushroomId' => $c['mushroomId']], $comments),
        ];
        usort($contributions, fn($a, $b) => $a['at'] <=> $b['at']);

        $first = [];
        foreach ($contributions as $c) {
            if ($c['email'] === null) {
                continue;
            }
            foreach ($this->dayBadges($c['local']) as $type) {
                $first[$type->value . '|' . $c['email']] ??= $this->award($type, $c['email'], null, $c['mushroomId']);
            }
        }

        return array_values($first);
    }

    /** @return list<BadgeType> */
    private function dayBadges(\DateTimeImmutable $local): array
    {
        $day = $local->format('m-d');
        $year = (int) $local->format('Y');
        $types = [];

        if ($day === '12-31') {
            $types[] = BadgeType::Silvestrovsky;
        }
        $easter = $this->easterSunday($year);
        if (in_array($day, ['12-24', '12-25', '12-26', $easter->format('m-d'), $easter->modify('+1 day')->format('m-d')], true)) {
            $types[] = BadgeType::Sviatocny;
        }
        if ($day === '01-01' && ($newYear = BadgeType::yearly(BadgeType::FAMILY_NEW_YEAR, $year)) !== null) {
            $types[] = $newYear;
        }

        return $types;
    }

    /** Veľkonočná nedeľa (gregoriánsky kalendár, anonymný algoritmus — bez rozšírenia calendar). */
    private function easterSunday(int $year): \DateTimeImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return new \DateTimeImmutable(sprintf('%d-%02d-%02d', $year, $month, $day));
    }

    /** Komentár k hríbiku, pri ktorom sa (od pridania alebo posledného komentára) viac ako rok nič nedialo. */
    private function ozivovac(array $mushrooms, array $comments): array
    {
        $lastActivity = array_column(array_map(fn($m) => ['id' => $m['id'], 'at' => $m['at']], $mushrooms), 'at', 'id');

        $awards = [];
        foreach ($comments as $c) {
            $last = $lastActivity[$c['mushroomId']] ?? null;
            if ($last === null) {
                continue; // nezverejnený hríbik
            }
            if ($c['email'] !== null && !isset($awards[$c['email']])
                && $c['at'] > $last->modify('+' . self::OZIVOVAC_QUIET_DAYS . ' days')) {
                $awards[$c['email']] = $this->award(BadgeType::Ozivovac, $c['email'], null, $c['mushroomId']);
            }
            $lastActivity[$c['mushroomId']] = max($last, $c['at']);
        }

        return array_values($awards);
    }

    /** Hlásenie problému, ktoré admin označil ako vyriešené (hodnota = počet takých hlásení). */
    private function strazca(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            "SELECT email, mushroom_id FROM mushroom_report
             WHERE status = 'resolved' AND email IS NOT NULL AND email <> ''
             ORDER BY created_at ASC, id ASC"
        );

        $byEmail = [];
        foreach ($rows as $r) {
            $byEmail[$this->email($r['email'])][] = (int) $r['mushroom_id'];
        }

        $awards = [];
        foreach ($byEmail as $email => $mushroomIds) {
            $awards[] = $this->award(BadgeType::Strazca, (string) $email, count($mushroomIds), $mushroomIds[0]);
        }

        return $awards;
    }

    /**
     * Hríbkar roka = najviac hríbikov za uzavretý rok (miestneho času). Pri rovnosti vyhrá ten,
     * kto daný počet dosiahol skôr.
     */
    private function hribkarRoka(array $byEmail, \DateTimeImmutable $now): array
    {
        $currentYear = (int) $now->setTimezone(new \DateTimeZone(self::LOCAL_TIMEZONE))->format('Y');

        /** @var array<int, array<string, list<array<string, mixed>>>> $byYear */
        $byYear = [];
        foreach ($byEmail as $email => $list) {
            foreach ($list as $m) {
                $byYear[(int) $m['local']->format('Y')][$email][] = $m;
            }
        }

        $awards = [];
        foreach ($byYear as $year => $users) {
            $type = BadgeType::yearly(BadgeType::FAMILY_BADGE_OF_YEAR, $year);
            if ($type === null || $year >= $currentYear) {
                continue;
            }
            $best = null;
            foreach ($users as $email => $list) {
                $candidate = ['email' => $email, 'count' => count($list), 'reachedAt' => end($list)['at']];
                if ($best === null || $candidate['count'] > $best['count']
                    || ($candidate['count'] === $best['count'] && $candidate['reachedAt'] < $best['reachedAt'])) {
                    $best = $candidate;
                }
            }
            $awards[] = $this->award($type, $best['email'], $best['count'], null);
        }

        return $awards;
    }

    /**
     * Všetky zverejnené hríbiky (aj bez e-mailu — rátajú sa pri priekopníkovi a oživovačovi),
     * zoradené podľa pridania.
     *
     * @return list<array{id: int, email: ?string, at: \DateTimeImmutable, local: \DateTimeImmutable, region: ?string, district: ?string, range: ?string}>
     */
    private function loadMushrooms(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, email, created_at, region, district, mountain_range FROM mushroom
             WHERE published = 1 ORDER BY created_at ASC, id ASC'
        );

        return array_map(fn($r) => [
            'id' => (int) $r['id'],
            'email' => $this->email($r['email']),
            ...$this->times($r['created_at']),
            'region' => $r['region'],
            'district' => $r['district'],
            'range' => $r['mountain_range'],
        ], $rows);
    }

    /** @return list<array{email: ?string, at: \DateTimeImmutable, local: \DateTimeImmutable, mushroomId: int}> */
    private function loadComments(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT email, created_at, mushroom_id FROM mushroom_comment
             WHERE published = 1 ORDER BY created_at ASC, id ASC'
        );

        return array_map(fn($r) => [
            'email' => $this->email($r['email']),
            ...$this->times($r['created_at']),
            'mushroomId' => (int) $r['mushroom_id'],
        ], $rows);
    }

    /** created_at je v DB bez zóny, v časovej zóne servera (PHP default). */
    private function times(string $createdAt): array
    {
        $at = new \DateTimeImmutable($createdAt, new \DateTimeZone(date_default_timezone_get()));

        return ['at' => $at, 'local' => $at->setTimezone(new \DateTimeZone(self::LOCAL_TIMEZONE))];
    }

    /**
     * Ten istý človek môže mať e-mail zadaný rôzne (veľké písmená, medzery) — MySQL ich
     * pri hľadaní usera aj tak zhodí na jedného, preto ich zjednotíme už tu.
     */
    private function email(?string $email): ?string
    {
        $email = mb_strtolower(trim((string) $email));

        return $email === '' ? null : $email;
    }

    private function award(BadgeType $type, string $email, int|float|null $value, ?int $mushroomId): array
    {
        return ['type' => $type, 'email' => $email, 'value' => $value === null ? null : (float) $value, 'mushroomId' => $mushroomId];
    }
}
