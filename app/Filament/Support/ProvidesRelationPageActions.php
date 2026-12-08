<?php

namespace App\Filament\Support;

use Filament\Actions\Action;
use Illuminate\Database\Eloquent\Model;

/**
 * Relation managers that move actions into a dedicated relation page's header.
 * Hosts set the manager's usesPageHeaderActions property when rendering it.
 */
interface ProvidesRelationPageActions
{
    public bool $usesPageHeaderActions { get; set; }

    /** @return list<Action> */
    public static function getRelationPageActions(Model $ownerRecord): array;
}
