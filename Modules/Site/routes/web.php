<?php

use Illuminate\Support\Facades\Route;
use Modules\Site\Http\Controllers\PageImageController;
use Modules\Site\Widgets\Widget;

Route::middleware('web')
    ->get('/_site-media/{page}/images/{filename}', PageImageController::class)
    ->whereNumber('page')
    ->where('filename', Widget::IMAGE_NAME)
    ->name('site.page-image');
