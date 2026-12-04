<?php

use App\UserPanel\UserPanel;
use Illuminate\Support\Facades\Route;
use Modules\Exam\Http\Controllers\AttemptController;
use Modules\Exam\Http\Controllers\ContextExamController;
use Modules\Exam\Http\Controllers\ExamController;
use Modules\Exam\Http\Controllers\QuestionLibraryController;
use Modules\Exam\Http\Middleware\ResolveSharedExamTenant;

// User-panel routes work inside the current tenant (docs/decisions/0002-tenancy-model.md).
UserPanel::routes('performance', function (): void {
    Route::get('/', [ExamController::class, 'performance'])->name('exams.performance');
});

UserPanel::routes('exams', function (): void {
    Route::get('/', [ExamController::class, 'index'])->name('index');
    Route::prefix('library')->name('library')->controller(QuestionLibraryController::class)->group(function () {
        Route::get('/', 'index');
        Route::get('/banks/{bank}', 'bankQuestions')->whereNumber('bank')->name('.banks.show');
        Route::post('/banks/{bank}/questions', 'storeBankQuestion')->whereNumber('bank')->name('.banks.questions.store');
        Route::post('/banks', 'storeBank')->name('.banks.store');
        Route::patch('/banks/{bank}', 'updateBank')->name('.banks.update');
        Route::delete('/banks/{bank}', 'destroyBank')->name('.banks.destroy');
        Route::get('/questions', 'questions')->name('.questions');
        Route::post('/questions', 'storeQuestion')->name('.questions.store');
        Route::patch('/questions/{question}', 'updateQuestion')->name('.questions.update');
        Route::delete('/questions/{question}', 'destroyQuestion')->name('.questions.destroy');
        Route::post('/questions/{question}/banks', 'addSharedQuestion')->name('.questions.banks.store');
    });
    Route::get('/contexts/{type}/{context}', [ContextExamController::class, 'show'])
        ->withoutMiddleware('tenant')->whereNumber('context')->name('context');
    Route::get('/contexts/{type}/{context}/paper', [ContextExamController::class, 'paper'])
        ->whereNumber('context')->name('context.paper');
    Route::post('/contexts/{type}/{context}', [ContextExamController::class, 'store'])->whereNumber('context')->name('context.store');
    Route::get('/contexts/{type}/{context}/banks/{bank}/questions', [ContextExamController::class, 'bankQuestions'])
        ->whereNumber(['context', 'bank'])->name('context.bank-questions');
    Route::patch('/contexts/{type}/{context}/exams/{exam}', [ContextExamController::class, 'publish'])->whereNumber('context')->name('context.publish');
    Route::patch('/contexts/{type}/{context}/exams/{exam}/settings', [ContextExamController::class, 'updateSettings'])
        ->whereNumber('context')->name('context.settings.update');
    Route::patch('/contexts/{type}/{context}/exams/{exam}/group', [ContextExamController::class, 'updateGroup'])
        ->whereNumber('context')->name('context.group.update');
    Route::get('/contexts/{type}/{context}/exams/{exam}/questions', [ContextExamController::class, 'preview'])->whereNumber('context')->name('context.preview');
    Route::patch('/contexts/{type}/{context}/exams/{exam}/questions', [ContextExamController::class, 'reorder'])->whereNumber('context')->name('context.reorder');
    Route::delete('/contexts/{type}/{context}/exams/{exam}', [ContextExamController::class, 'destroy'])->whereNumber('context')->name('context.destroy');
    Route::get('/contexts/{type}/{context}/attempts/{attempt}', [ContextExamController::class, 'review'])->whereNumber('context')->name('context.review');
    Route::post('/contexts/{type}/{context}/attempts/{attempt}', [ContextExamController::class, 'grade'])->whereNumber('context')->name('context.grade');
    Route::get('/{exam}', [ExamController::class, 'show'])->whereNumber('exam')->name('show');
    Route::post('/{exam}/attempt', [AttemptController::class, 'store'])->whereNumber('exam')->name('attempt.start');
    Route::put('/{exam}/attempt', [AttemptController::class, 'update'])->whereNumber('exam')->name('attempt.save');
    Route::post('/{exam}/attempt/submit', [AttemptController::class, 'submit'])->whereNumber('exam')->name('attempt.submit');
    Route::get('/{exam}/attempt/answers/{answer}/solution', [AttemptController::class, 'solution'])->whereNumber(['exam', 'answer'])->name('attempt.solution');
}, name: 'exams.', middleware: [ResolveSharedExamTenant::class, 'tenant']);
