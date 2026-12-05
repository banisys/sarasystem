<?php

namespace App\Filament\Resources\Tenants\Schemas;

use App\Models\Tenant;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

class TenantSocialLinks
{
    private const array IRANIAN = [
        'eitaa' => ['ایتا', 'eitaa.com'],
        'rubika' => ['روبیکا', 'rubika.ir'],
        'bale' => ['بله', 'ble.ir', 'bale.ai'],
        'soroush' => ['سروش‌پلاس', 'splus.ir', 'soroushplus.com'],
        'aparat' => ['آپارات', 'aparat.com'],
    ];

    private const array INTERNATIONAL = [
        'instagram' => ['اینستاگرام', 'instagram.com'],
        'telegram' => ['تلگرام', 't.me', 'telegram.me', 'telegram.dog'],
        'whatsapp' => ['واتس‌اپ', 'wa.me', 'whatsapp.com'],
        'youtube' => ['یوتیوب', 'youtube.com', 'youtu.be'],
        'linkedin' => ['لینکدین', 'linkedin.com'],
        'x' => ['ایکس (توییتر)', 'x.com', 'twitter.com'],
        'facebook' => ['فیسبوک', 'facebook.com', 'fb.com', 'fb.me'],
        'tiktok' => ['تیک‌تاک', 'tiktok.com'],
    ];

    /**
     * @return list<Component>
     */
    public static function components(): array
    {
        return [
            Section::make('شبکه‌های ایرانی')
                ->columns(['sm' => 2, 'xl' => 3])
                ->schema(self::profileFields(self::IRANIAN, 'png')),
            Section::make('شبکه‌های بین‌المللی')
                ->columns(['sm' => 2, 'xl' => 3])
                ->schema(self::profileFields(self::INTERNATIONAL, 'svg')),
            Repeater::make('social_links')
                ->label('لینک‌های سفارشی قبلی')
                ->visible(fn (?Tenant $record): bool => self::formData($record?->social_links)['social_links'] !== [])
                ->defaultItems(0)
                ->addable(false)
                ->columns(2)
                ->schema([
                    TextInput::make('label')
                        ->label('نام شبکه')
                        ->required()
                        ->maxLength(80),
                    self::urlField('url')
                        ->label('لینک')
                        ->required(),
                ]),
        ];
    }

    /**
     * @param  array<string, non-empty-list<string>>  $platforms
     * @return list<TextInput>
     */
    private static function profileFields(array $platforms, string $iconExtension): array
    {
        $fields = [];

        foreach ($platforms as $key => [$label, $domain]) {
            $icon = e(asset("social-icons/{$key}.{$iconExtension}"));

            $fields[] = self::urlField("social_profiles.{$key}")
                ->label($label)
                ->placeholder("https://{$domain}/…")
                ->prefixIcon(new HtmlString('<img src="'.$icon.'" alt="" width="18" height="18">'));
        }

        return $fields;
    }

    private static function urlField(string $name): TextInput
    {
        return TextInput::make($name)
            ->type('url')
            ->trim()
            ->rule('url:http,https')
            ->maxLength(2048)
            ->extraInputAttributes(['dir' => 'ltr']);
    }

    /**
     * @param  list<array{key?: string|null, label: string, url: string}>|null  $links
     * @return array{social_profiles: array<string, string>, social_links: list<array{label: string, url: string}>}
     */
    public static function formData(?array $links): array
    {
        $profiles = [];
        $otherLinks = [];
        $platforms = self::IRANIAN + self::INTERNATIONAL;

        foreach ($links ?? [] as $link) {
            $key = array_key_exists('key', $link) ? $link['key'] : self::keyForUrl($link['url']);

            if ($key !== null && isset($platforms[$key]) && ! isset($profiles[$key])) {
                $profiles[$key] = $link['url'];
            } else {
                $otherLinks[] = ['label' => $link['label'], 'url' => $link['url']];
            }
        }

        return ['social_profiles' => $profiles, 'social_links' => $otherLinks];
    }

    private static function keyForUrl(string $url): ?string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        foreach (self::IRANIAN + self::INTERNATIONAL as $key => $platform) {
            foreach (array_slice($platform, 1) as $domain) {
                if ($host === $domain || Str::endsWith($host, ".{$domain}")) {
                    return $key;
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function prepareForSave(array $data): array
    {
        $links = [];

        foreach (self::IRANIAN + self::INTERNATIONAL as $key => [$label]) {
            $url = $data['social_profiles'][$key] ?? null;

            if (filled($url)) {
                $links[] = ['key' => $key, 'label' => $label, 'url' => $url];
            }
        }

        foreach ($data['social_links'] ?? [] as $link) {
            $links[] = ['key' => null, 'label' => $link['label'], 'url' => $link['url']];
        }

        unset($data['social_profiles']);
        $data['social_links'] = $links;

        return $data;
    }
}
