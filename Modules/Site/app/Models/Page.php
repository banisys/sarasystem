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
#[Fillable(['tenant_id', 'title', 'path', 'is_published', 'column_count', 'content', 'second_column_content', 'third_column_content'])]
class Page extends Model
{
    /** @use HasFactory<PageFactory> */
    use BelongsToTenant, HasFactory;

    public const HOME_PATH = '/';

    public const MAX_COLUMNS = 3;

    /**
     * The attribute holding each column's widgets, first column first
     * (ADR 0240). `content` predates columns and stays the first one.
     */
    public const COLUMN_ATTRIBUTES = ['content', 'second_column_content', 'third_column_content'];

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
     * The layout's column count, 1 to MAX_COLUMNS.
     */
    public function columnCount(): int
    {
        return max(1, min(self::MAX_COLUMNS, (int) ($this->column_count ?? 1)));
    }

    /**
     * The widgets of each column of the layout, first column first.
     *
     * @return list<array<array{type?: string, data?: array<string, mixed>}>>
     */
    public function columnWidgets(): array
    {
        return array_map(
            fn (string $attribute): array => $this->{$attribute} ?? [],
            array_slice(self::COLUMN_ATTRIBUTES, 0, $this->columnCount()),
        );
    }

    /**
     * Every widget of the page, column by column.
     *
     * @return list<array{type?: string, data?: array<string, mixed>}>
     */
    public function allWidgets(): array
    {
        return array_merge(...$this->columnWidgets());
    }

    /**
     * Column contents for a new column count: widgets of columns that no
     * longer exist move to the end of the last remaining column, so a
     * narrower layout never loses widgets.
     *
     * @param  array<string, mixed>  $data  column attributes => widgets
     * @return array<string, list<mixed>>
     */
    public static function fitColumns(array $data, int $columnCount): array
    {
        $columnCount = max(1, min(self::MAX_COLUMNS, $columnCount));
        $columns = array_map(fn (string $attribute): array => array_values($data[$attribute] ?? []), self::COLUMN_ATTRIBUTES);

        foreach (array_slice($columns, $columnCount, null, true) as $index => $widgets) {
            $columns[$columnCount - 1] = [...$columns[$columnCount - 1], ...$widgets];
            $columns[$index] = [];
        }

        return array_combine(self::COLUMN_ATTRIBUTES, $columns);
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
            'column_count' => 'integer',
            'content' => 'array',
            'second_column_content' => 'array',
            'third_column_content' => 'array',
        ];
    }
}
