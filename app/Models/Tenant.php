<?php

namespace App\Models;

use App\PublicSite\PublicSite;
use Closure;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Multitenancy\Models\Tenant as BaseTenant;

/**
 * One organizational unit of the installation: a school, branch or department.
 *
 * Membership is not stored separately: a user belongs to a tenant when they
 * hold at least one role in it (Spatie permission teams, team = tenant).
 */
#[Fillable(['name', 'display_name', 'slug', 'is_active', 'primary_color', 'address', 'phone', 'social_links', ...self::LOGO_ATTRIBUTES])]
#[Hidden(self::LOGO_ATTRIBUTES)]
class Tenant extends BaseTenant
{
    public const array LOGO_ATTRIBUTES = ['logo_path', 'logo_2_path', 'logo_3_path', 'logo_4_path', 'logo_5_path', 'logo_6_path'];

    /** @var list<Closure(): iterable<string>> */
    protected static array $slugReservers = [];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_primary' => 'boolean',
            'social_links' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updated(function (Tenant $tenant): void {
            if ($tenant->wasChanged(self::LOGO_ATTRIBUTES)) {
                $previousLogos = array_filter(Arr::only($tenant->getOriginal(), self::LOGO_ATTRIBUTES));
                $currentLogos = array_filter($tenant->only(self::LOGO_ATTRIBUTES));
                $removedLogos = array_diff($previousLogos, $currentLogos);

                if ($removedLogos !== []) {
                    DB::afterCommit(fn () => Storage::disk('local')->delete(array_values($removedLogos)));
                }
            }
        });

        static::deleted(function (Tenant $tenant): void {
            $logos = array_filter($tenant->only(self::LOGO_ATTRIBUTES));

            if ($logos !== []) {
                DB::afterCommit(fn () => Storage::disk('local')->delete(array_values($logos)));
            }
        });
    }

    /**
     * The tenant whose home page is the site root (ADR 0009), if one is set.
     */
    public static function primary(): ?self
    {
        return static::query()->active()->where('is_primary', true)->first();
    }

    /**
     * Make this the only primary tenant.
     */
    public function makePrimary(): void
    {
        DB::transaction(function (): void {
            static::query()->whereKeyNot($this->getKey())->where('is_primary', true)->update(['is_primary' => false]);
            $this->forceFill(['is_primary' => true])->save();
        });
    }

    /**
     * Why this tenant cannot be deleted, or null when it can. Beyond this,
     * a tenant with data in tables that reference it is refused by the
     * database (see deleteWithAccess()).
     */
    public function deletionBlocker(): ?string
    {
        if ($this->is_primary) {
            return 'اصلی را نمی‌توان حذف کرد؛ اول یکی دیگر را اصلی کنید.';
        }

        $holdsSuperAdmin = DB::table('model_has_roles')
            ->where('tenant_id', $this->getKey())
            ->whereIn('role_id', DB::table('roles')->whereNull('tenant_id')->where('name', Role::SUPER_ADMIN)->select('id'))
            ->exists();

        return $holdsSuperAdmin ? 'مدیر کل سامانه در این مورد نقش دارد؛ اول نقش او را به جای دیگری منتقل کنید.' : null;
    }

    /**
     * Delete the tenant with the roles and role assignments that belong to
     * it, all or nothing. Throws QueryException when other data (employees,
     * classes, …) still references it: deactivate it instead.
     */
    public function deleteWithAccess(): void
    {
        DB::transaction(function (): void {
            DB::table('model_has_roles')->where('tenant_id', $this->getKey())->delete();
            DB::table('model_has_permissions')->where('tenant_id', $this->getKey())->delete();
            DB::table('roles')->where('tenant_id', $this->getKey())->delete();

            $this->delete();
        });
    }

    /**
     * Choose the higher contrast of white or black for text on the tenant's
     * primary colour (ADR 0094). Null when the tenant has no colour of its own.
     */
    public function primaryColorContrast(): ?string
    {
        if ($this->primary_color === null) {
            return null;
        }

        $luminance = collect(sscanf($this->primary_color, '#%02x%02x%02x'))
            ->map(fn (int $channel): float => $channel / 255 <= 0.04045
                ? $channel / 255 / 12.92
                : (($channel / 255 + 0.055) / 1.055) ** 2.4)
            ->pipe(fn ($channels): float => 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2]);

        $whiteContrast = 1.05 / ($luminance + 0.05);
        $blackContrast = ($luminance + 0.05) / 0.05;

        return $whiteContrast >= $blackContrast ? '#ffffff' : '#000000';
    }

    /**
     * Public home page: the site root for the primary tenant, /{slug} for the others.
     */
    public function homeUrl(): string
    {
        return PublicSite::url($this);
    }

    /**
     * Let a module reserve more slugs, e.g. the first segments of the
     * primary tenant's public pages (ADR 0010).
     *
     * @param  Closure(): iterable<string>  $callback
     */
    public static function reserveSlugsUsing(Closure $callback): void
    {
        static::$slugReservers[] = $callback;
    }

    /**
     * Slugs a tenant may not take: routeSlugs() plus those reserved by
     * modules (reserveSlugsUsing()).
     *
     * @return list<string>
     */
    public static function reservedSlugs(): array
    {
        $moduleSlugs = collect(static::$slugReservers)->flatMap(fn (Closure $callback): iterable => $callback());

        return collect(static::routeSlugs())->merge($moduleSlugs)->unique()->values()->all();
    }

    /**
     * First URL segments taken by the app: the first segment of every route
     * and every entry in public/ (cpadmin, login, build, ...).
     *
     * @return list<string>
     */
    public static function routeSlugs(): array
    {
        $routeSegments = collect(Route::getRoutes()->getRoutes())
            ->map(fn ($route): string => Str::before(ltrim($route->uri(), '/'), '/'))
            ->reject(fn (string $segment): bool => $segment === '' || str_starts_with($segment, '{'));

        $publicEntries = collect(File::glob(public_path('*')))->map(fn (string $path): string => pathinfo($path, PATHINFO_FILENAME));

        return $routeSegments->merge($publicEntries)->map(fn (string $name): string => Str::lower($name))->unique()->values()->all();
    }

    /**
     * Users holding any role in this tenant.
     *
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, config('permission.table_names.model_has_roles'), 'tenant_id', config('permission.column_names.model_morph_key'))
            ->wherePivot('model_type', (new User)->getMorphClass())
            ->distinct();
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
