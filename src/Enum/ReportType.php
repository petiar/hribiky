<?php

namespace App\Enum;

/**
 * Typy hlásení problému s hríbikom („Nahlásiť problém“ na detaile, POST /api/mushrooms/{id}/reports).
 *
 * Nový typ = nový `case` + preklady `report.type.<hodnota>` (a `report.type_help.<hodnota>`)
 * v messages.sk.yaml a messages.cs.yaml. Formulár na webe, validácia, administrácia
 * aj GET /api/report-types sa prispôsobia samy; test ReportTypeTest stráži preklady.
 *
 * Hodnoty (`destroyed`…) sú súčasťou API — existujúce nemeň ani neodoberaj.
 */
enum ReportType: string
{
    case Destroyed = 'destroyed';
    case Damaged = 'damaged';
    case Duplicate = 'duplicate';
    case WrongLocation = 'wrong_location';
    case WrongInfo = 'wrong_info';
    case Inappropriate = 'inappropriate';
    case Other = 'other';

    public function labelKey(): string
    {
        return 'report.type.' . $this->value;
    }

    public function helpKey(): string
    {
        return 'report.type_help.' . $this->value;
    }

    /** Bez textu by hlásenie nedávalo zmysel (kde je hríbik naozaj, čo je zle…). */
    public function requiresText(): bool
    {
        return match ($this) {
            self::WrongLocation, self::WrongInfo, self::Other => true,
            default => false,
        };
    }

    /**
     * Formulár ponúkne výber pôvodného hríbika (hríbiky v okolí). Ak ho používateľ nevyberie
     * (napr. pôvodný je ďalej), musí napísať text — viď MushroomReportService.
     */
    public function needsDuplicateTarget(): bool
    {
        return $this === self::Duplicate;
    }
}
