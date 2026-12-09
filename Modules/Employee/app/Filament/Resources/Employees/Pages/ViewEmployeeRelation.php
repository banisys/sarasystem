<?php

namespace Modules\Employee\Filament\Resources\Employees\Pages;

use App\Filament\Support\ProvidesRelationPageActions;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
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
        $managers = array_filter(
            static::getResource()::getRelations(),
            fn (string $manager): bool => $manager::getRelationshipName() === $this->relationship,
        );

        if (in_array($this->relationship, ['documents', 'contracts'], true)) {
            return array_map(fn (string $manager) => $manager::make(['lazy' => false]), $managers);
        }

        return $managers;
    }

    public function getTitle(): string
    {
        $manager = $this->getRelationManager();

        return $manager::getTitle($this->getRecord(), static::class).' · '.parent::getTitle();
    }

    public function getHeading(): string|Htmlable
    {
        $manager = $this->getRelationManager();

        return new HtmlString(view('filament.admin.page-heading', [
            'title' => $manager::getTitle($this->getRecord(), static::class),
            'context' => parent::getTitle(),
        ])->render());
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
        return $this->normalizeRelationManagerClass(array_values($this->getCachedRelationManagers())[0]);
    }
}
