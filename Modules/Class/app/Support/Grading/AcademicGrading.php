<?php

namespace Modules\Class\Support\Grading;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Collection;
use Modules\Class\Models\Classroom;

/**
 * The optional academic record and curriculum behind school grading.
 */
interface AcademicGrading
{
    public function profileFor(Classroom $classroom): ?GradingProfile;

    /**
     * @return Collection<int, ReportCardContext> keyed by term ID
     */
    public function recordsFor(User $learner, Tenant $tenant): Collection;
}
