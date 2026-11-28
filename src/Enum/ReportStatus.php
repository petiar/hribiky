<?php

namespace App\Enum;

enum ReportStatus: string
{
    case New = 'new';
    case Resolved = 'resolved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Nové',
            self::Resolved => 'Vyriešené',
            self::Rejected => 'Zamietnuté',
        };
    }
}
