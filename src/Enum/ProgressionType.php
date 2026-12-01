<?php

namespace App\Enum;

enum ProgressionType: string
{
    case WEIGHT = 'weight';
    case REPS = 'reps';

    public function getLabel(): string
    {
        return match ($this) {
            self::WEIGHT => 'Ciężar (kg)',
            self::REPS => 'Powtórzenia',
        };
    }
}
