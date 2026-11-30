<?php

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Modules\Class\Http\Controllers\MyClassController;
use Modules\Class\Http\Controllers\OnlineSessionController;
use Modules\Class\Http\Controllers\ReportCardController;
use Modules\Class\Http\Controllers\ScoreBookController;
use Modules\Class\Http\Controllers\SessionMaterialController;

// Signed, short-lived links to sessions' materials (docs/decisions/0025-teaching-plans-and-session-content.md).
Route::middleware(['auth', 'signed'])->group(function () {
    Route::get('/class-materials/{media}', SessionMaterialController::class)->name('class.materials');
});

// Entering a session's online room, from either panel (docs/decisions/0073-online-class-platforms.md).
Route::middleware(['auth', 'auth.session'])->get('/online-classes/sessions/{session}', OnlineSessionController::class)
    ->whereNumber('session')
    ->name('class.online.enter');

// «تقویم آموزشی» in the user panel, inside the current tenant (docs/decisions/0026-my-classes.md).
Route::middleware(['auth', 'auth.session', 'tenant'])->prefix('profile/academic-calendar')->name('my-classes.')->group(function () {
    Route::get('/', [MyClassController::class, 'index'])->name('index');
    Route::get('/sessions/{session}', [MyClassController::class, 'show'])->name('session');
    Route::post('/sessions/{session}/gallery', [MyClassController::class, 'uploadGalleryFile'])->name('gallery.store');
    Route::get('/sessions/{session}/gallery/{media}', [MyClassController::class, 'showGalleryFile'])
        ->whereNumber('media')->name('gallery.show');
    Route::patch('/sessions/{session}/seating', [MyClassController::class, 'updateSeating'])->name('seating.update');
    Route::post('/sessions/{session}/reminders/{target}', [MyClassController::class, 'addReminder'])->name('reminders.store');
    Route::post('/sessions/{session}/attendance', [MyClassController::class, 'attendance'])->name('attendance');
    Route::post('/sessions/{session}/content', [MyClassController::class, 'content'])->name('content');
    Route::get('/sessions/{session}/lessons/{lesson}/files/{file}', [MyClassController::class, 'sharedLessonFile'])
        ->whereNumber(['lesson', 'file'])->name('lessons.file');
    Route::post('/sessions/{session}/homework', [MyClassController::class, 'submitHomework'])->name('homework');
    Route::post('/sessions/{session}/grades', [MyClassController::class, 'grade'])->name('grades');
});

// Preserve bookmarked calendar views and session details.
Route::middleware(['auth', 'auth.session', 'tenant'])->prefix('profile/my-classes')->group(function () {
    Route::get('/', [MyClassController::class, 'memberships'])->name('my-classes.memberships');
    Route::get('/{classroom}/learners/{learner}/performance', [MyClassController::class, 'learnerPerformance'])
        ->whereNumber(['classroom', 'learner'])->name('my-classes.learner-performance');
    Route::get('/{classroom}', [MyClassController::class, 'membership'])->whereNumber('classroom')->name('my-classes.membership');
    Route::get('/sessions/{session}', fn (Request $request, string $session): RedirectResponse => to_route(
        'my-classes.session', ['session' => $session] + $request->query(),
    ));
});

// Score books and published report cards in the current branch.
Route::middleware(['auth', 'auth.session', 'tenant'])->prefix('profile/classes')->name('class.')->group(function () {
    Route::get('/scores', [ScoreBookController::class, 'index'])->name('scores.index');
    Route::get('/scores/{classroom}/{subjectId}', [ScoreBookController::class, 'show'])->whereNumber('subjectId')->name('scores.show');
    Route::post('/scores/{classroom}/{subjectId}', [ScoreBookController::class, 'store'])->whereNumber('subjectId')->name('scores.store');
    Route::get('/report-cards', [ReportCardController::class, 'index'])->name('report-cards.index');
    Route::get('/report-cards/{periodId}/pdf/{classroomId?}', [ReportCardController::class, 'pdf'])
        ->whereNumber(['periodId', 'classroomId'])->name('report-cards.pdf');
});

// Keep older bookmarks and form submissions working after the module move.
Route::middleware(['auth', 'auth.session', 'tenant'])->prefix('profile/school')->name('school.')->group(function () {
    Route::get('/scores', [ScoreBookController::class, 'index'])->name('scores.index');
    Route::get('/scores/{classroom}/{subjectId}', [ScoreBookController::class, 'show'])->whereNumber('subjectId')->name('scores.show');
    Route::post('/scores/{classroom}/{subjectId}', [ScoreBookController::class, 'store'])->whereNumber('subjectId')->name('scores.store');
    Route::get('/report-cards', [ReportCardController::class, 'index'])->name('report-cards.index');
});
