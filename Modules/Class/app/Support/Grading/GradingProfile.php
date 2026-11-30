<?php

namespace Modules\Class\Support\Grading;

use Illuminate\Support\Collection;
use Modules\Class\Enums\ScoreScale;

final readonly class GradingProfile
{
    /**
     * @param  Collection<int, array{id: int, title: string, coefficient: float}>  $subjects
     */
    public function __construct(public ScoreScale $scale, public Collection $subjects) {}
}
