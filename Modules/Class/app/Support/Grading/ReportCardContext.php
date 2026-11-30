<?php

namespace Modules\Class\Support\Grading;

use App\Models\Tenant;
use App\Models\User;

final readonly class ReportCardContext
{
    public function __construct(
        public User $learner,
        public Tenant $tenant,
        public GradingProfile $profile,
        public ?string $classroom = null,
        public ?int $classroomId = null,
        public ?string $grade = null,
        public ?string $major = null,
    ) {}
}
