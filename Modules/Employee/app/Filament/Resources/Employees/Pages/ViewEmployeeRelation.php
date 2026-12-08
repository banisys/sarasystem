<?php

namespace Modules\Employee\Filament\Resources\Employees\Pages;

use App\Filament\Support\ProvidesRelationPageActions;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Livewire\Attributes\Locked;

class ViewEmployeeRelation extends ViewEmployee
{
    #[Locked]
    public string $relationship = '';

    public function mount(int|string $record, string $relationship = ''): void
    {
        $this->relationship = $relationship;

        parent::mount($record);
    }

    protected function authorizeAccess(): void
    {
        parent::authorizeAccess();

        abort_if($this->getCachedRelationManagers() === [], 404);
    }

    protected function getAllRelationManagers(): array
    {
        return array_filter(
            static::getResource()::getRelations(),
            fn (string $manager): bool => $manager::getRelationshipName() === $this->relationship,
        );
    }

    public function getTitle(): string
    {
        $manager = $this->getRelationManager();

        return $manager::getTitle($this->getRecord(), static::class).' · '.parent::getTitle();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([$this->getRelationManagersContentComponent()]);
    }

    protected function getHeaderActions(): array
    {
        $manager = $this->getRelationManager();

        return is_subclass_of($manager, ProvidesRelationPageActions::class)
            ? $manager::getRelationPageActions($this->getRecord())
            : [];
    }

    protected function getRelationManagerLivewireData(): array
    {
        $data = parent::getRelationManagerLivewireData();

        if (is_subclass_of($this->getRelationManager(), ProvidesRelationPageActions::class)) {
            $data['usesPageHeaderActions'] = true;
        }

        return $data;
    }

    /** @return class-string<RelationManager> */
    private function getRelationManager(): string
    {
        return array_values($this->getCachedRelationManagers())[0];
    }
}
