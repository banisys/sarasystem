<?php

namespace App\PublicSite;

use Filament\Support\Colors\Color;

enum TenantPalette: string
{
    case Blue = '#2563eb';
    case Teal = '#0f766e';
    case Emerald = '#047857';
    case Violet = '#7c3aed';
    case Pink = '#ec4899';
    case Amber = '#b45309';

    public function label(): string
    {
        return match ($this) {
            self::Blue => 'آبی',
            self::Teal => 'فیروزه‌ای',
            self::Emerald => 'سبز',
            self::Violet => 'بنفش',
            self::Pink => 'صورتی',
            self::Amber => 'کهربایی',
        };
    }

    /** @return array<int, string> */
    public function shades(): array
    {
        return match ($this) {
            self::Blue => Color::Blue,
            self::Teal => Color::Teal,
            self::Emerald => Color::Emerald,
            self::Violet => Color::Violet,
            self::Pink => Color::Pink,
            self::Amber => Color::Amber,
        };
    }
}
