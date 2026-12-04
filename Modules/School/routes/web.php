<?php

use App\UserPanel\UserPanel;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;
use Modules\Class\Http\Controllers\ReportCardController;
use Modules\Class\Models\ScorePeriod;
use Modules\Class\Services\ReportCards;
use Modules\School\Models\Enrollment;

// Older PDF URLs identify an academic record. Keep those links working.
UserPanel::routes('school/report-cards', function (): void {
    Route::get('/{enrollment}/{periodId}/pdf', function (Request $request, Enrollment $enrollment, int $periodId, ReportCardController $controller, ReportCards $cards): Response {
        abort_unless((int) $request->query('for', $request->user()->getKey()) === $enrollment->user_id
            && ScorePeriod::definedPeriods()->where('term_id', $enrollment->term_id)->whereKey($periodId)->exists(), 404);

        return $controller->pdf($request, $periodId, $cards);
    })->whereNumber('periodId')->name('school.report-cards.pdf');
});
