<?php

namespace App\Enum;

enum BadgeType: string
{
    case Vyskar = 'Vyskar';
    case Krtko = 'Krtko';
    case Cestovatel = 'Cestovatel';
    case Rozpravac = 'Rozpravac';
    case Fotograf = 'Fotograf';
    case Kronikar = 'Kronikar';
    case SezonnyZberatel = 'SezonnyZberatel';
    case Vytrvalec = 'Vytrvalec';
    // Novoročník – samostatný odznak za každý rok (hríbik alebo komentár 1. januára).
    case Novorocnik2027 = 'Novorocnik2027';
    case Novorocnik2028 = 'Novorocnik2028';
    case Novorocnik2029 = 'Novorocnik2029';
    case Novorocnik2030 = 'Novorocnik2030';
    case Novorocnik2031 = 'Novorocnik2031';
    case Novorocnik2032 = 'Novorocnik2032';
    case Novorocnik2033 = 'Novorocnik2033';
    case Novorocnik2034 = 'Novorocnik2034';
    case Novorocnik2035 = 'Novorocnik2035';
    case Novorocnik2036 = 'Novorocnik2036';
    case Novorocnik2037 = 'Novorocnik2037';
    case Novorocnik2038 = 'Novorocnik2038';
    case Novorocnik2039 = 'Novorocnik2039';
    case Novorocnik2040 = 'Novorocnik2040';
    case Novorocnik2041 = 'Novorocnik2041';
    case Novorocnik2042 = 'Novorocnik2042';
    case Novorocnik2043 = 'Novorocnik2043';
    case Novorocnik2044 = 'Novorocnik2044';
    case Novorocnik2045 = 'Novorocnik2045';
    case Novorocnik2046 = 'Novorocnik2046';

    public function label(): string
    {
        return match ($this) {
            self::Vyskar => 'Výškar',
            self::Krtko => 'Krtko',
            self::Cestovatel => 'Cestovateľ',
            self::Rozpravac => 'Rozprávač',
            self::Fotograf => 'Fotograf',
            self::Kronikar => 'Kronikár',
            self::SezonnyZberatel => 'Sezónny zberateľ',
            self::Vytrvalec => 'Vytrvalec',
            default => 'Novoročník ' . $this->newYear(),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Vyskar => 'Najvyššie položený hríbik v databáze.',
            self::Krtko => 'Najnižšie položený hríbik v databáze.',
            self::Cestovatel => 'Dva vlastné hríbiky najviac vzdialené od seba.',
            self::Rozpravac => 'Najlepšie priemerné AI hodnotenie popisov za posledný rok (aspoň 3 popisy).',
            self::Fotograf => 'Najviac nahraných fotiek k vlastným hríbikom.',
            self::Kronikar => 'Najviac komentárov a updatov k hríbikom.',
            self::SezonnyZberatel => 'Hríbik pridaný v každom zo štyroch ročných období.',
            self::Vytrvalec => 'Séria pravidelného pridávania hríbikov bez prerušenia.',
            default => sprintf('Hríbik alebo komentár pridaný na Nový rok – 1. januára %d.', $this->newYear()),
        };
    }

    /**
     * Trofej = má vždy len 1 aktuálneho držiteľa (prepisuje sa).
     * Úspech = môže mať viacero userov naraz, raz získaný sa nestráca.
     */
    public function isTrophy(): bool
    {
        return match ($this) {
            self::Vyskar, self::Krtko, self::Cestovatel, self::Rozpravac, self::Fotograf, self::Kronikar => true,
            default => false,
        };
    }

    /**
     * Názov súboru ikony v public/images/badges/{slug}.svg.
     */
    public function iconSlug(): string
    {
        return match ($this) {
            self::Vyskar => 'vyskar',
            self::Krtko => 'krtko',
            self::Cestovatel => 'cestovatel',
            self::Rozpravac => 'rozpravac',
            self::Fotograf => 'fotograf',
            self::Kronikar => 'kronikar',
            self::SezonnyZberatel => 'sezonny-zberatel',
            self::Vytrvalec => 'vytrvalec',
            default => 'novorocnik',
        };
    }

    public const NEW_YEAR_PREFIX = 'Novorocnik';

    /** Rok novoročného odznaku, pri ostatných null. */
    public function newYear(): ?int
    {
        return str_starts_with($this->value, self::NEW_YEAR_PREFIX)
            ? (int) substr($this->value, strlen(self::NEW_YEAR_PREFIX))
            : null;
    }

    /** Novoročný odznak pre daný rok, null ak taký rok nemáme. */
    public static function newYearFor(int $year): ?self
    {
        return self::tryFrom(self::NEW_YEAR_PREFIX . $year);
    }

    /**
     * Odznaky do vysvetliviek (web aj API): novoročné len do najbližšieho Nového roka,
     * nech v zozname nie je 20 rovnakých položiek dopredu.
     *
     * @return list<self>
     */
    public static function listed(\DateTimeInterface $now): array
    {
        $lastYear = (int) $now->format('Y') + 1;

        return array_values(array_filter(
            self::cases(),
            fn(self $type) => $type->newYear() === null || $type->newYear() <= $lastYear,
        ));
    }
}
