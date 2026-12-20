<?php

namespace App\Enums;

enum AssetStatusEnum: int
{
    case CURRENT = 1;   // Purchased, not yet started depreciation
    case RUNNING = 2;   // Depreciation in progress
    case CLOSED = 3;    // Fully depreciated
    case DISPOSED = 4;  // Sold or scrapped

    public function label(): string
    {
        return __(match ($this) {
            self::CURRENT => 'Current',
            self::RUNNING => 'Running',
            self::CLOSED => 'Closed',
            self::DISPOSED => 'Disposed',
        });
    }

    public static function fromName(?string $name): ?int
    {
        return match (strtolower((string) $name)) {
            'current' => self::CURRENT->value,
            'running' => self::RUNNING->value,
            'closed' => self::CLOSED->value,
            'disposed' => self::DISPOSED->value,
            default => null,
        };
    }
}
