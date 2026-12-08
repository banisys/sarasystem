<?php

namespace Modules\Employee\Filament\Resources\Employees\Pages;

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
        $manager = array_values($this->getCachedRelationManagers())[0];

        return $manager::getTitle($this->getRecord(), static::class).' · '.parent::getTitle();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([$this->getRelationManagersContentComponent()]);
    }
}
