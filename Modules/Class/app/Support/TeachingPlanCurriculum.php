<?php

namespace Modules\Class\Support;

use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;

interface TeachingPlanCurriculum
{
    /** @return list<Field> */
    public function fields(Select $subject): array;
}
