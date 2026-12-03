<?php

namespace Modules\Site\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['id', 'configuration'])]
class SiteFooterSettings extends Model
{
    public const int SINGLETON_ID = 1;

    /** @return array<string, mixed> */
    public static function current(): array
    {
        return [
            'enabled' => true,
            'background_color' => '#ffffff',
            'text_color' => '#60586c',
            'heading_color' => '#241c32',
            'link_color' => '#60586c',
            'columns' => 3,
            'width' => 'contained',
            'alignment' => 'start',
            'spacing' => 'normal',
            'show_border' => true,
            'show_tenants' => true,
            'sections' => [],
            'bottom_text' => config('app.name'),
            ...self::query()->find(self::SINGLETON_ID)?->configuration ?? [],
        ];
    }

    protected function casts(): array
    {
        return ['configuration' => 'array'];
    }
}
