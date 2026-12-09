<?php

namespace Modules\Contract\Filament\RelationManagers;

use App\Contract\ContractParties;
use App\Filament\Support\ProvidesRelationPageActions;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\Contract\Filament\Actions\ContractActions;
use Modules\Contract\Filament\Resources\Contracts\Tables\ContractsTable;
use Modules\Contract\Models\Contract;
use Modules\Contract\Models\ContractType;
use Modules\Contract\Services\Contracts;

/**
 * The «قراردادها» tab of an employee's or learner's page (ADR 0020): their
 * contracts with the same actions as the contracts list, and a new one for
 * them. Added to each party's member model by the module's provider.
 */
class ContractsRelationManager extends RelationManager implements ProvidesRelationPageActions
{
    public const RELATIONSHIP = 'contracts';

    protected static string $relationship = self::RELATIONSHIP;

    protected static ?string $title = 'قراردادها';

    protected static string|BackedEnum|null $icon = Heroicon::OutlinedDocumentCheck;

    protected static ?string $modelLabel = 'قرارداد';

    protected static ?string $pluralModelLabel = 'قراردادها';

    #[Locked]
    public bool $usesPageHeaderActions = false;

    public static function getRelationPageActions(Model $ownerRecord): array
    {
        return [self::newContractAction($ownerRecord, onPage: true)];
    }

    protected function getListeners(): array
    {
        return [...parent::getListeners(), 'contract-draft-created' => '$refresh'];
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['contractType', 'contractable', 'media', 'parent', 'renewals']))
            ->columns(ContractsTable::columns(withPerson: false))
            ->headerActions($this->usesPageHeaderActions ? [] : [self::newContractAction($this->getOwnerRecord())])
            ->recordActions(ContractsTable::recordActions());
    }

    /**
     * A draft for this person; it is issued from its row.
     */
    private static function newContractAction(Model $ownerRecord, bool $onPage = false): Action
    {
        return Action::make('prepare')
            ->label('قرارداد جدید')
            ->icon(Heroicon::OutlinedPlus)
            ->authorize('create', Contract::class)
            ->modalWidth('3xl')
            ->modalSubmitActionLabel('ذخیره پیش‌نویس')
            ->schema([
                Select::make('contract_type_id')
                    ->label('نوع قرارداد')
                    ->options(fn (): array => self::typeOptions($ownerRecord))
                    ->required()
                    ->live()
                    ->afterStateUpdated(fn (Select $component) => $component->getContainer()
                        ->getComponent('contractTerms', withHidden: true)?->getChildSchema()?->fill()),
                Group::make(function (Get $get) use ($ownerRecord): array {
                    $typeId = filter_var($get('contract_type_id'), FILTER_VALIDATE_INT);
                    $type = $typeId === false ? null : self::draftTypes()->find($typeId);

                    return $type === null ? [] : ContractActions::termsWithPreview($type, $ownerRecord);
                })
                    ->key('contractTerms')
                    ->columns(2)
                    ->visible(fn (Get $get): bool => filled($get('contract_type_id'))),
            ])
            ->action(function (array $data, Contracts $contracts, Component $livewire) use ($ownerRecord, $onPage): void {
                $type = self::draftTypes()->findOrFail($data['contract_type_id']);

                /** @var User $user */
                $user = auth()->user();
                ContractActions::attempt(function () use ($contracts, $type, $ownerRecord, $data, $user, $livewire, $onPage): void {
                    $contracts->saveDraft(null, $type, $ownerRecord, $data, $user);

                    if ($onPage) {
                        $livewire->dispatch('contract-draft-created')->to(self::class);
                    }
                }, 'پیش‌نویس قرارداد ساخته شد؛ برای صدور از ردیف آن «صدور» را بزنید.');
            });
    }

    /**
     * @return array<int, string>
     */
    private static function typeOptions(Model $ownerRecord): array
    {
        return ContractParties::forRecord($ownerRecord) === null ? [] : self::draftTypes()->ordered()->pluck('title', 'id')->all();
    }

    /**
     * @return Builder<ContractType>
     */
    private static function draftTypes(): Builder
    {
        return ContractType::definedTypes()->active()->amendments(false);
    }
}
