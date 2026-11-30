<?php

namespace Modules\School\Services;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Class\Models\Classroom;
use Modules\Class\Support\Grading\AcademicGrading;
use Modules\Class\Support\Grading\GradingProfile;
use Modules\Class\Support\Grading\ReportCardContext;
use Modules\School\Models\ClassroomGrade;
use Modules\School\Models\Curriculum;
use Modules\School\Models\Enrollment;
use Modules\School\Models\Grade;

class SchoolGrading implements AcademicGrading
{
    public function profileFor(Classroom $classroom): ?GradingProfile
    {
        $assignment = ClassroomGrade::withoutTenantScope()
            ->where('tenant_id', $classroom->tenant_id)
            ->where('classroom_id', $classroom->getKey())
            ->with('grade.stage')
            ->first();

        return $assignment ? $this->profile($assignment->grade, $assignment->major_id) : null;
    }

    public function recordsFor(User $learner, Tenant $tenant): Collection
    {
        return Enrollment::withoutTenantScope()
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $learner->getKey())
            ->with(['grade.stage', 'major', 'classroom'])
            ->get()
            ->mapWithKeys(fn (Enrollment $enrollment): array => [$enrollment->term_id => $this->reportCardFor($enrollment, $learner, $tenant)]);
    }

    public function reportCardFor(Enrollment $enrollment, User $learner, Tenant $tenant): ReportCardContext
    {
        return new ReportCardContext(
            learner: $learner,
            tenant: $tenant,
            profile: $this->profile($enrollment->grade, $enrollment->major_id),
            classroom: $enrollment->classroom?->title,
            grade: $enrollment->grade->title.' ('.$enrollment->grade->stage->title.')',
            major: $enrollment->major?->title,
        );
    }

    private function profile(Grade $grade, ?int $majorId): GradingProfile
    {
        $subjects = Curriculum::query()->with('subject')
            ->where('grade_id', $grade->getKey())
            ->where(fn (Builder $query) => $query->whereNull('major_id')->when($majorId, fn (Builder $query, int $major) => $query->orWhere('major_id', $major)))
            ->orderBy('sort')
            ->get()
            ->map(fn (Curriculum $item): array => [
                'id' => $item->subject_id,
                'title' => $item->subject->title,
                'coefficient' => (float) $item->coefficient,
            ]);

        return new GradingProfile($grade->stage->scale, $subjects);
    }
}
