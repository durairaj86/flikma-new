<?php

namespace App\Enums;

enum ArrivalNoticeEnum: int
{
    case DRAFT = 1;
    case NOTIFIED = 2;
    case COLLECTED = 3;
    case CANCELLED = 4;

    public function label(): string
    {
        return __(match ($this) {
            self::DRAFT => 'Draft',
            self::NOTIFIED => 'Notified',
            self::COLLECTED => 'D.O Collected',
            self::CANCELLED => 'Cancelled',
        });
    }

    public static function fromName(?string $name): ?int
    {
        return match (strtolower((string) $name)) {
            'draft' => self::DRAFT->value,
            'notified' => self::NOTIFIED->value,
            'collected' => self::COLLECTED->value,
            'cancelled' => self::CANCELLED->value,
            default => null,
        };
    }
}
