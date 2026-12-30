<?php

namespace App\Enums;

enum SeatType: string
{
    case Standard = 'standard';
    case Premium = 'premium';
    case Recliner = 'recliner';
    case Sofa = 'sofa';

    /**
     * Width on the seating plan in half-seat steps. A sofa seats two and is sold as one.
     */
    public function width(): int
    {
        return match ($this) {
            self::Standard, self::Premium => 2,
            self::Recliner => 3,
            self::Sofa => 4,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Standard => __('Standard'),
            self::Premium => __('Premium'),
            self::Recliner => __('Recliner'),
            self::Sofa => __('Sofa for two'),
        };
    }

    public function colour(): string
    {
        return match ($this) {
            self::Standard => '#b3263b',
            self::Premium => '#f5d76b',
            self::Recliner => '#8fc0e6',
            self::Sofa => '#86c79d',
        };
    }
}
