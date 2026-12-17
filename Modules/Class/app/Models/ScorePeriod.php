<?php

namespace Modules\Class\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Class\Enums\ScoreScale;

/**
 * A score period of a term («دوره‌ی نمره‌دهی»), e.g. «مهر»,
 * «نوبت اول» (ADR 0032): teachers give each learner a score per subject
 * in it, until its entry closes; once published, its report cards are
 * shown to learners and guardians. Defined in the primary tenant.
 * It may take a continuous score beside the final one (ADR 0236).
 */
#[Fillable(['tenant_id', 'term_id', 'title', 'starts_on', 'ends_on', 'entry_closes_on', 'is_published', 'sort', 'has_continuous_score', 'continuous_weight', 'final_weight'])]
class ScorePeriod extends Model
{
    use BelongsToTenant;

    protected $table = 'class_score_periods';

    protected $attributes = [
        'has_continuous_score' => false,
        'continuous_weight' => 1,
        'final_weight' => 1,
    ];

    /**
     * @return Builder<ScorePeriod>
     */
    public static function definedPeriods(): Builder
    {
        return static::withoutTenantScope()->where('tenant_id', Tenant::primary()?->getKey())->orderBy('sort')->orderBy('starts_on');
    }

    public function isOpenForTeachers(): bool
    {
        return ! $this->is_published && ($this->entry_closes_on === null || ! $this->entry_closes_on->copy()->endOfDay()->isPast());
    }

    /**
     * Whether a class with this scale gets a continuous and a final score.
     * Descriptive assessment has no numbers to combine.
     */
    public function hasContinuousScoreOn(ScoreScale $scale): bool
    {
        return $this->has_continuous_score && $scale === ScoreScale::Numeric;
    }

    /**
     * The learner's numeric result: the weighted average of the continuous and
     * final scores once both are entered, or the only score.
     */
    public function resultOf(?Score $score): ?float
    {
        if ($score?->score === null) {
            return null;
        }

        if (! $this->has_continuous_score) {
            return (float) $score->score;
        }

        if ($score->continuous_score === null) {
            return null;
        }

        $continuousWeight = (float) $this->continuous_weight;
        $finalWeight = (float) $this->final_weight;

        return round(
            ((float) $score->continuous_score * $continuousWeight + (float) $score->score * $finalWeight) / ($continuousWeight + $finalWeight),
            2,
        );
    }

    /**
     * Terms are the primary tenant's.
     *
     * @return BelongsTo<Term, $this>
     */
    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class)->withoutGlobalScopes();
    }

    /**
     * Scores of every tenant.
     *
     * @return HasMany<Score, $this>
     */
    public function scores(): HasMany
    {
        return $this->hasMany(Score::class, 'period_id')->withoutGlobalScopes();
    }

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'entry_closes_on' => 'date',
            'is_published' => 'boolean',
            'has_continuous_score' => 'boolean',
            'continuous_weight' => 'decimal:2',
            'final_weight' => 'decimal:2',
        ];
    }
}
