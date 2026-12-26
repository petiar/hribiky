<?php

namespace App\Enum;

/**
 * Gamifikačné odznaky. Poradie prípadov = poradie zobrazenia (web, API, appka).
 * Ročné odznaky (Novoročník {rok}, Hríbkar roka {rok}) sú samostatné prípady pre každý rok.
 */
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
    case Desiatkar = 'Desiatkar';
    case Patdesiatkar = 'Patdesiatkar';
    case Stovkar = 'Stovkar';
    case Dvestopatdesiatkar = 'Dvestopatdesiatkar';
    case Horolezec = 'Horolezec';
    case Krajan = 'Krajan';
    case Dvojdomy = 'Dvojdomy';
    case Priekopnik = 'Priekopnik';
    case ZimnyTurista = 'ZimnyTurista';
    case RanneVtaca = 'RanneVtaca';
    case Silvestrovsky = 'Silvestrovsky';
    case Sviatocny = 'Sviatocny';
    case Strazca = 'Strazca';
    case Ozivovac = 'Ozivovac';
    // Novoročník – hríbik alebo komentár 1. januára daného roka.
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
    // Hríbkar roka – najviac hríbikov za uzavretý kalendárny rok.
    case HribkarRoka2026 = 'HribkarRoka2026';
    case HribkarRoka2027 = 'HribkarRoka2027';
    case HribkarRoka2028 = 'HribkarRoka2028';
    case HribkarRoka2029 = 'HribkarRoka2029';
    case HribkarRoka2030 = 'HribkarRoka2030';
    case HribkarRoka2031 = 'HribkarRoka2031';
    case HribkarRoka2032 = 'HribkarRoka2032';
    case HribkarRoka2033 = 'HribkarRoka2033';
    case HribkarRoka2034 = 'HribkarRoka2034';
    case HribkarRoka2035 = 'HribkarRoka2035';
    case HribkarRoka2036 = 'HribkarRoka2036';
    case HribkarRoka2037 = 'HribkarRoka2037';
    case HribkarRoka2038 = 'HribkarRoka2038';
    case HribkarRoka2039 = 'HribkarRoka2039';
    case HribkarRoka2040 = 'HribkarRoka2040';
    case HribkarRoka2041 = 'HribkarRoka2041';
    case HribkarRoka2042 = 'HribkarRoka2042';
    case HribkarRoka2043 = 'HribkarRoka2043';
    case HribkarRoka2044 = 'HribkarRoka2044';
    case HribkarRoka2045 = 'HribkarRoka2045';

    public const FAMILY_NEW_YEAR = 'Novorocnik';
    public const FAMILY_BADGE_OF_YEAR = 'HribkarRoka';

    /** Stupne za počet hríbikov (od najvyššieho). Drží sa len najvyšší dosiahnutý. */
    public const COUNT_TIERS = [250 => self::Dvestopatdesiatkar, 100 => self::Stovkar, 50 => self::Patdesiatkar, 10 => self::Desiatkar];

    public function label(): string
    {
        return match ($this->family()) {
            self::FAMILY_NEW_YEAR => 'Novoročník ' . $this->year(),
            self::FAMILY_BADGE_OF_YEAR => 'Hríbkar roka ' . $this->year(),
            default => match ($this) {
                self::Vyskar => 'Výškar',
                self::Krtko => 'Krtko',
                self::Cestovatel => 'Cestovateľ',
                self::Rozpravac => 'Rozprávač',
                self::Fotograf => 'Fotograf',
                self::Kronikar => 'Kronikár',
                self::SezonnyZberatel => 'Sezónny zberateľ',
                self::Vytrvalec => 'Vytrvalec',
                self::Desiatkar => 'Desiatkár',
                self::Patdesiatkar => 'Päťdesiatkár',
                self::Stovkar => 'Stovkár',
                self::Dvestopatdesiatkar => 'Dvestopäťdesiatkár',
                self::Horolezec => 'Horolezec',
                self::Krajan => 'Krajan',
                self::Dvojdomy => 'Dvojdomý',
                self::Priekopnik => 'Priekopník',
                self::ZimnyTurista => 'Zimný turista',
                self::RanneVtaca => 'Ranné vtáča',
                self::Silvestrovsky => 'Silvestrovský',
                self::Sviatocny => 'Sviatočný turista',
                self::Strazca => 'Strážca',
                self::Ozivovac => 'Oživovač',
            },
        };
    }

    public function description(): string
    {
        return match ($this->family()) {
            self::FAMILY_NEW_YEAR => sprintf('Hríbik alebo komentár pridaný na Nový rok – 1. januára %d.', $this->year()),
            self::FAMILY_BADGE_OF_YEAR => sprintf('Najviac pridaných hríbikov v roku %d.', $this->year()),
            default => match ($this) {
                self::Vyskar => 'Najvyššie položený hríbik v databáze.',
                self::Krtko => 'Najnižšie položený hríbik v databáze.',
                self::Cestovatel => 'Dva vlastné hríbiky najviac vzdialené od seba.',
                self::Rozpravac => 'Najlepšie priemerné AI hodnotenie popisov za posledný rok (aspoň 3 popisy).',
                self::Fotograf => 'Najviac nahraných fotiek k vlastným hríbikom.',
                self::Kronikar => 'Najviac komentárov a updatov k hríbikom.',
                self::SezonnyZberatel => 'Hríbik pridaný v každom zo štyroch ročných období.',
                self::Vytrvalec => 'Séria pravidelného pridávania hríbikov bez prerušenia.',
                self::Desiatkar => '10 pridaných hríbikov.',
                self::Patdesiatkar => '50 pridaných hríbikov.',
                self::Stovkar => '100 pridaných hríbikov.',
                self::Dvestopatdesiatkar => '250 pridaných hríbikov.',
                self::Horolezec => 'Hríbiky aspoň v 5 rôznych pohoriach.',
                self::Krajan => 'Hríbik v každom kraji Slovenska alebo Česka.',
                self::Dvojdomy => 'Hríbiky na Slovensku aj v Česku.',
                self::Priekopnik => 'Prvý hríbik v pohorí alebo okrese, kde dovtedy žiadny nebol.',
                self::ZimnyTurista => 'Aspoň 5 hríbikov pridaných v januári alebo februári.',
                self::RanneVtaca => 'Hríbik pridaný medzi 4. a 6. hodinou ráno.',
                self::Silvestrovsky => 'Hríbik alebo komentár pridaný na Silvestra (31. decembra).',
                self::Sviatocny => 'Hríbik alebo komentár pridaný cez Vianoce (24. – 26. decembra) alebo na Veľkú noc.',
                self::Strazca => 'Nahlásený problém s hríbikom, ktorý sa potvrdil a vyriešil.',
                self::Ozivovac => 'Komentár k hríbiku, pri ktorom sa viac ako rok nič nedialo.',
            },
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
        return match ($this->family()) {
            self::FAMILY_NEW_YEAR => 'novorocnik',
            self::FAMILY_BADGE_OF_YEAR => 'hribkar-roka',
            default => match ($this) {
                self::Vyskar => 'vyskar',
                self::Krtko => 'krtko',
                self::Cestovatel => 'cestovatel',
                self::Rozpravac => 'rozpravac',
                self::Fotograf => 'fotograf',
                self::Kronikar => 'kronikar',
                self::SezonnyZberatel => 'sezonny-zberatel',
                self::Vytrvalec => 'vytrvalec',
                self::Desiatkar => 'desiatkar',
                self::Patdesiatkar => 'patdesiatkar',
                self::Stovkar => 'stovkar',
                self::Dvestopatdesiatkar => 'dvestopatdesiatkar',
                self::Horolezec => 'horolezec',
                self::Krajan => 'krajan',
                self::Dvojdomy => 'dvojdomy',
                self::Priekopnik => 'priekopnik',
                self::ZimnyTurista => 'zimny-turista',
                self::RanneVtaca => 'ranne-vtaca',
                self::Silvestrovsky => 'silvestrovsky',
                self::Sviatocny => 'sviatocny',
                self::Strazca => 'strazca',
                self::Ozivovac => 'ozivovac',
            },
        };
    }

    /** Rodina ročného odznaku (FAMILY_*), pri ostatných null. */
    public function family(): ?string
    {
        foreach ([self::FAMILY_NEW_YEAR, self::FAMILY_BADGE_OF_YEAR] as $family) {
            if (preg_match('/^' . $family . '\d{4}$/', $this->value)) {
                return $family;
            }
        }

        return null;
    }

    /** Rok ročného odznaku, pri ostatných null. */
    public function year(): ?int
    {
        $family = $this->family();

        return $family === null ? null : (int) substr($this->value, strlen($family));
    }

    /** Ročný odznak danej rodiny pre daný rok, null ak taký rok nemáme. */
    public static function yearly(string $family, int $year): ?self
    {
        return self::tryFrom($family . $year);
    }

    /**
     * Odznaky do vysvetliviek (web aj API): ročné len po najbližší, o ktorý sa dá súťažiť
     * (Novoročník do budúceho Nového roka, Hríbkar roka po aktuálny rok),
     * nech v zozname nie je 20 rovnakých položiek dopredu.
     *
     * @return list<self>
     */
    public static function listed(\DateTimeInterface $now): array
    {
        $currentYear = (int) $now->format('Y');

        return array_values(array_filter(self::cases(), fn(self $type) => match ($type->family()) {
            self::FAMILY_NEW_YEAR => $type->year() <= $currentYear + 1,
            self::FAMILY_BADGE_OF_YEAR => $type->year() <= $currentYear,
            default => true,
        }));
    }
}
