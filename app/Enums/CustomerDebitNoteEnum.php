<?php

namespace App\Enums;

enum CustomerDebitNoteEnum: int
{
    case DRAFT = 1;
    case APPROVED = 2;
    case CANCELLED = 3;

    public function label(): string
    {
        return __(match ($this) {
            self::DRAFT => 'Draft',
            self::APPROVED => 'Approved',
            self::CANCELLED => 'Cancelled',
        });
    }

    public static function fromName(?string $name): ?int
    {
        return match (strtolower((string) $name)) {
            'draft' => self::DRAFT->value,
            'approved' => self::APPROVED->value,
            'cancelled' => self::CANCELLED->value,
            default => null,
        };
    }
}
