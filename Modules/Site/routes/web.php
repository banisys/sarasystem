<?php

use Illuminate\Support\Facades\Route;
use Modules\Site\Http\Controllers\HeroBannerImageController;
use Modules\Site\Widgets\HeroBannerWidget;

Route::middleware('web')
    ->get('/_site-media/{page}/hero/{filename}', HeroBannerImageController::class)
    ->whereNumber('page')
    ->where('filename', HeroBannerWidget::IMAGE_NAME)
    ->name('site.hero-banner-image');
