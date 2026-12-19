<?php

namespace Modules\Site\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Tenant;
use App\PublicSite\PublicSite;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Site\Database\Factories\PageFactory;

/**
 * One public page of a tenant's site, at PublicSite::url($tenant, $path).
 * Every tenant has a home page at "/", made with the tenant and never
 * deleted (ADR 0010).
 */
#[Fillable(['tenant_id', 'title', 'path', 'is_published', 'content', 'has_right_sidebar', 'right_sidebar_content', 'has_left_sidebar', 'left_sidebar_content'])]
class Page extends Model
{
    /** @use HasFactory<PageFactory> */
    use BelongsToTenant, HasFactory;

    public const HOME_PATH = '/';

    /**
     * The attribute holding each column's widgets, in their order on the
     * page (RTL: right sidebar, main, left sidebar; ADR 0242). `content`
     * predates the sidebars and is the main column.
     */
    public const COLUMN_ATTRIBUTES = ['right_sidebar_content', 'content', 'left_sidebar_content'];

    /** Each sidebar's widget attribute => the flag that shows it. */
    public const SIDEBAR_TOGGLES = ['right_sidebar_content' => 'has_right_sidebar', 'left_sidebar_content' => 'has_left_sidebar'];

    public const PATH_PATTERN = '/^\/$|^(\/[a-z0-9]+(?:-[a-z0-9]+)*)+$/';

    protected $table = 'site_pages';

    protected static function booted(): void
    {
        static::deleting(fn (self $page): bool => ! $page->isHome());
    }

    protected static function newFactory(): PageFactory
    {
        return PageFactory::new();
    }

    /**
     * The tenant's home page, created (published, titled with the tenant's
     * name) if it does not exist yet.
     */
    public static function ensureHomeFor(Tenant $tenant): self
    {
        return static::withoutTenantScope()->firstOrCreate(
            ['tenant_id' => $tenant->getKey(), 'path' => self::HOME_PATH],
            ['title' => $tenant->name, 'is_published' => true],
        );
    }

    public function isHome(): bool
    {
        return $this->path === self::HOME_PATH;
    }

    /**
     * "About-Us/" → "/about-us"; "" → "/".
     */
    public static function normalizePath(?string $path): string
    {
        $segments = array_filter(explode('/', Str::lower(trim((string) $path))), fn (string $segment): bool => $segment !== '');

        return '/'.implode('/', $segments);
    }

    /**
     * Why the path can't be used for a page of the tenant, or null if it can.
     * The first segment must not be an app route or a tenant slug, for every
     * tenant: any tenant may become primary and serve its pages from the root.
     */
    public static function pathProblem(string $path, Tenant $tenant, ?self $ignore = null): ?string
    {
        if (! preg_match(self::PATH_PATTERN, $path)) {
            return 'فقط حروف کوچک انگلیسی، عدد و خط تیره، با / بین بخش‌ها؛ مثلاً /about-us';
        }

        $firstSegment = Str::before(ltrim($path, '/'), '/');

        if ($firstSegment !== '' && (in_array($firstSegment, Tenant::routeSlugs(), true) || Tenant::query()->where('slug', $firstSegment)->exists())) {
            return "«/{$firstSegment}» برای بخش دیگری از سامانه یا یک ".config('madreseyeto.tenant_label').' رزرو است.';
        }

        $taken = static::withoutTenantScope()
            ->where('tenant_id', $tenant->getKey())
            ->where('path', $path)
            ->when($ignore, fn ($query) => $query->whereKeyNot($ignore->getKey()))
            ->exists();

        return $taken ? 'این '.config('madreseyeto.tenant_label').' صفحه‌ای با همین آدرس دارد.' : null;
    }

    /**
     * The widgets of each column, switched-off sidebars included.
     *
     * @return array<string, array<array{type?: string, data?: array<string, mixed>}>> column attribute => widgets
     */
    public function columnWidgets(): array
    {
        return array_combine(self::COLUMN_ATTRIBUTES, array_map(fn (string $attribute): array => $this->{$attribute} ?? [], self::COLUMN_ATTRIBUTES));
    }

    /**
     * The columns the site shows: the main one and the switched-on sidebars.
     *
     * @return array<string, array<array{type?: string, data?: array<string, mixed>}>> column attribute => widgets
     */
    public function shownColumnWidgets(): array
    {
        return array_filter(
            $this->columnWidgets(),
            fn (string $attribute): bool => ! isset(self::SIDEBAR_TOGGLES[$attribute]) || (bool) $this->{self::SIDEBAR_TOGGLES[$attribute]},
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * Every widget of the page, switched-off sidebars included.
     *
     * @return list<array{type?: string, data?: array<string, mixed>}>
     */
    public function allWidgets(): array
    {
        return array_merge(...array_values($this->columnWidgets()));
    }

    public function url(): string
    {
        return PublicSite::url($this->tenant, $this->path);
    }

    protected function path(): Attribute
    {
        return Attribute::make(set: fn (?string $value): string => static::normalizePath($value));
    }

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'content' => 'array',
            'has_right_sidebar' => 'boolean',
            'right_sidebar_content' => 'array',
            'has_left_sidebar' => 'boolean',
            'left_sidebar_content' => 'array',
        ];
    }
}
