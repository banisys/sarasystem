<?php

namespace Modules\School\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['teaching_plan_id', 'grade_id', 'major_id'])]
class TeachingPlanGrade extends Model
{
    use BelongsToTenant;

    protected $table = 'school_teaching_plan_grades';

    /** @return BelongsTo<Grade, $this> */
    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }
}
