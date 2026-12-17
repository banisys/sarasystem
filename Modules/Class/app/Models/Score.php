<?php

namespace Modules\Class\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Class\Enums\DescriptiveLevel;

/**
 * A number or descriptive level for a learner, subject, and grading period.
 * In a period with continuous scores, `score` is the final one (ADR 0236).
 * Academic scores follow the learner in the branch. Class scores belong to that class.
 */
#[Fillable(['tenant_id', 'period_id', 'user_id', 'subject_id', 'classroom_id', 'is_classroom_scoped', 'continuous_score', 'score', 'level', 'note', 'entered_by_id', 'entered_at'])]
class Score extends Model
{
    use BelongsToTenant;

    protected $table = 'class_scores';

    /** @param Builder<Score> $query */
    public function scopeInGradingScope(Builder $query, ?int $classroomId): void
    {
        $query->where('is_classroom_scoped', $classroomId !== null)
            ->when($classroomId !== null, fn (Builder $query) => $query->where('classroom_id', $classroomId));
    }

    /** @return BelongsTo<Classroom, $this> */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    /**
     * @return BelongsTo<ScorePeriod, $this>
     */
    public function period(): BelongsTo
    {
        return $this->belongsTo(ScorePeriod::class, 'period_id')->withoutGlobalScopes();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class)->withoutGlobalScopes();
    }

    protected function casts(): array
    {
        return [
            'is_classroom_scoped' => 'boolean',
            'continuous_score' => 'decimal:2',
            'score' => 'decimal:2',
            'level' => DescriptiveLevel::class,
            'entered_at' => 'datetime',
        ];
    }
}
