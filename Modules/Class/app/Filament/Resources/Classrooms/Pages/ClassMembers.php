<?php

namespace Modules\Class\Filament\Resources\Classrooms\Pages;

use Modules\Class\Filament\Resources\Classrooms\RelationManagers\MembersRelationManager;

class ClassMembers extends ClassroomSectionPage
{
    protected static function manager(): string
    {
        return MembersRelationManager::class;
    }

    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'class-members-page'];
    }

    protected function getHeaderActions(): array
    {
        return MembersRelationManager::getRelationPageActions($this->getRecord());
    }

    protected function getRelationManagerLivewireData(): array
    {
        return [...parent::getRelationManagerLivewireData(), 'usesPageHeaderActions' => true];
    }

    protected static function sectionTitle(): string
    {
        return 'اعضا';
    }
}
