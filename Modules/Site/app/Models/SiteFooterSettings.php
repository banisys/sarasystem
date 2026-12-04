<?php

namespace Modules\Site\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

#[Fillable(['tenant_id', 'configuration'])]
class SiteFooterSettings extends Model
{
    use BelongsToTenant;

    protected $table = 'site_tenant_footer_settings';

    /** @return array<string, mixed> */
    public static function forTenant(?Tenant $tenant): array
    {
        $settings = $tenant?->execute(fn (): ?self => self::query()->first());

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
            ...($settings?->configuration ?? self::legacyDefaults()),
        ];
    }

    /** @return array<string, mixed> */
    private static function legacyDefaults(): array
    {
        $configuration = DB::table('site_footer_settings')->where('id', 1)->value('configuration');

        return json_decode($configuration ?? '{}', associative: true, flags: JSON_THROW_ON_ERROR);
    }

    protected function casts(): array
    {
        return ['configuration' => 'array'];
    }
}
