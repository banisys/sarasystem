<?php

namespace App\PublicSite;

use App\Models\Tenant;
use Closure;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The public site of the installation (ADR 0009, ADR 0010): every active
 * tenant has pages under /{slug}/..., the primary tenant directly under /.
 */
class PublicSite
{
    public const RESOLVER_TAG = 'public-site.page-resolvers';

    private const FOOTER_SETTINGS = 'public-site.footer-settings';

    /**
     * @var array<string, Closure(Tenant): list<array<string, mixed>>>
     */
    protected static array $navigationProviders = [];

    /**
     * Let a module supply links for the site header, e.g. the tenant's
     * menu (ADR 0012). Each link: {title, url (null = no link), new_tab,
     * children: [links]}. The links of all providers are shown in order.
     * Registering a name again replaces it (the app boots once per test).
     *
     * @param  Closure(Tenant): list<array<string, mixed>>  $callback
     */
    public static function navigationUsing(string $name, Closure $callback): void
    {
        static::$navigationProviders[$name] = $callback;
    }

    /** @param Closure(?Tenant): array<string, mixed> $callback */
    public static function footerUsing(Closure $callback): void
    {
        app()->instance(self::FOOTER_SETTINGS, $callback);
    }

    /**
     * Public URL of a path ("/" or "/about-us") on the tenant's site.
     */
    public static function url(Tenant $tenant, string $path = '/'): string
    {
        $path = '/'.trim($path, '/');

        if ($tenant->is_primary) {
            return url($path);
        }

        return url(rtrim('/'.$tenant->slug.$path, '/'));
    }

    /**
     * Split a request path into the tenant whose site it is and the path on
     * that site. A first segment naming a non-primary active tenant selects
     * that tenant; anything else is a path on the primary tenant's site.
     *
     * @return array{0: Tenant|null, 1: string}
     */
    public static function locate(string $requestPath): array
    {
        $path = '/'.trim($requestPath, '/');
        $firstSegment = Str::before(ltrim($path, '/'), '/');

        if ($firstSegment !== '') {
            $tenant = app(HiddenRecords::class)->exclude(Tenant::query()->active()->where('slug', $firstSegment))->first();

            if ($tenant !== null) {
                return [$tenant, '/'.trim(Str::after(ltrim($path, '/'), $firstSegment), '/')];
            }
        }

        return [Tenant::primary(), $path];
    }

    /**
     * Props for the public header and footer (PublicLayout.vue).
     *
     * Under "site", because the shared "tenant" prop is the logged-in user's tenant.
     *
     * @return array{site: array{tenant: array{name: string, display_name: string, logo_url: string|null, url: string, color: array{primary: string, contrast: string}|null, palette: array<int, string>|null}, navigation: list<array<string, mixed>>, footer: array{settings: array<string, mixed>, tenant_label: string, tenants: list<array{name: string, url: string}>}}}
     */
    public static function layoutProps(?Tenant $tenant): array
    {
        $logo = self::availableLogo($tenant);
        $primary = $tenant !== null && ! $tenant->is_primary && (blank($tenant->display_name) || $logo === null)
            ? Tenant::primary()
            : null;
        $logo ??= self::availableLogo($primary);
        $titleTenant = filled($tenant?->display_name) ? $tenant : ($primary ?? $tenant);

        return ['site' => [
            'tenant' => [
                'name' => $tenant?->name ?? config('app.name'),
                'display_name' => filled($titleTenant?->display_name) ? $titleTenant->display_name : ($titleTenant?->name ?? config('app.name')),
                'logo_url' => $logo === null ? null : Storage::disk('local')->temporaryUrl($logo, now()->addHour()),
                'url' => $tenant === null ? url('/') : self::url($tenant),
                'color' => $tenant?->primary_color === null ? null : ['primary' => $tenant->primary_color, 'contrast' => $tenant->primaryColorContrast()],
                'palette' => TenantPalette::tryFrom(strtolower($tenant?->primary_color ?? ''))?->shades(),
            ],
            'navigation' => $tenant === null ? [] : collect(static::$navigationProviders)->flatMap(fn (Closure $callback): array => $callback($tenant))->values()->all(),
            'footer' => self::footer($tenant),
        ]];
    }

    private static function availableLogo(?Tenant $tenant): ?string
    {
        $path = $tenant?->logo_path;

        return filled($path) && Storage::disk('local')->fileExists($path) ? $path : null;
    }

    /** @return array{settings: array<string, mixed>, tenant_label: string, tenants: list<array{name: string, url: string}>} */
    private static function footer(?Tenant $tenant): array
    {
        $settings = app()->bound(self::FOOTER_SETTINGS)
            ? app(self::FOOTER_SETTINGS)($tenant)
            : ['enabled' => true, 'show_tenants' => true, 'bottom_text' => config('app.name')];

        $tenants = $settings['enabled'] && $settings['show_tenants']
            ? app(HiddenRecords::class)->exclude(Tenant::query()->active())->orderByDesc('is_primary')->orderBy('name')->orderBy('id')->get()
                ->map(fn (Tenant $tenant): array => ['name' => $tenant->name, 'url' => self::url($tenant)])
                ->all()
            : [];

        return [
            'settings' => $settings,
            'tenant_label' => config('madreseyeto.tenant_plural_label'),
            'tenants' => count($tenants) > 1 ? $tenants : [],
        ];
    }
}
