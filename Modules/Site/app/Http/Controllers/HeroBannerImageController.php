<?php

namespace Modules\Site\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Modules\Site\Models\Page;
use Modules\Site\Widgets\HeroBannerWidget;
use Modules\Site\Widgets\Widget;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HeroBannerImageController
{
    public function __invoke(int $page, string $filename): StreamedResponse
    {
        $publishedPage = Page::withoutTenantScope()
            ->where('is_published', true)
            ->whereHas('tenant', fn ($query) => $query->active())
            ->findOrFail($page);

        $path = HeroBannerWidget::imageDirectory($publishedPage).'/'.$filename;
        $isVisibleSlide = collect($publishedPage->allWidgets())
            ->contains(fn (array $widget): bool => ($widget['type'] ?? null) === HeroBannerWidget::type()
                && Widget::isVisible($widget['data'] ?? [])
                && in_array($path, array_column($widget['data']['slides'] ?? [], 'image'), true));

        $disk = Storage::disk('local');
        abort_unless($isVisibleSlide && $disk->fileExists($path), 404);

        return $disk->response($path, headers: [
            'Cache-Control' => 'public, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
