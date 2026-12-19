<?php

namespace Modules\Site\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Modules\Site\Models\Page;
use Modules\Site\Widgets\Widget;
use Modules\Site\Widgets\Widgets;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A widget image of a published page. Only images that a visible widget of
 * a shown column refers to are served (ADR 0243).
 */
class PageImageController
{
    public function __invoke(int $page, string $filename): StreamedResponse
    {
        $publishedPage = Page::withoutTenantScope()
            ->where('is_published', true)
            ->whereHas('tenant', fn ($query) => $query->active())
            ->findOrFail($page);

        $path = Widget::imageDirectory($publishedPage).'/'.$filename;
        $widgets = Widgets::all();
        $isShownImage = collect(array_merge(...array_values($publishedPage->shownColumnWidgets())))
            ->contains(fn (array $widget): bool => isset($widgets[$widget['type'] ?? ''])
                && Widget::isVisible($widget['data'] ?? [])
                && in_array($path, $widgets[$widget['type']]::imagePaths($widget['data'] ?? []), true));

        $disk = Storage::disk('local');
        abort_unless($isShownImage && $disk->fileExists($path), 404);

        return $disk->response($path, headers: [
            'Cache-Control' => 'public, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
