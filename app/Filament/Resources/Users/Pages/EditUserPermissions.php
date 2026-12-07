<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\Tenant;
use App\Models\User;
use BezhanSalleh\FilamentShield\Traits\HasShieldFormComponents;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Override;
use Spatie\Permission\Models\Permission;

/** @extends EditRecord<User> */
class EditUserPermissions extends EditRecord
{
    use HasShieldFormComponents {
        getCheckboxListFormComponent as private shieldCheckboxList;
        getResourceEntitiesSchema as private shieldResourceEntitiesSchema;
    }

    protected static string $resource = UserResource::class;

    protected ?bool $hasDatabaseTransactions = true;

    #[Locked]
    public int $permissionBranchId;

    #[Override]
    public function mount(int|string $record): void
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        $branchSlug = request()->query('permission_branch');
        $this->permissionBranchId = $branchSlug === null
            ? Tenant::current()->getKey()
            : Tenant::query()->active()->where('slug', $branchSlug)->firstOrFail()->getKey();

        parent::mount($record);
    }

    #[Computed]
    public function permissionBranch(): Tenant
    {
        return Tenant::query()->active()->findOrFail($this->permissionBranchId);
    }

    /** @return list<string> */
    #[Computed]
    public function directPermissionNames(): array
    {
        return $this->permissionBranch->execute(fn (): array => $this->getRecord()->permissions()
            ->where('guard_name', 'web')->pluck('name')->all());
    }

    #[Override]
    protected function authorizeAccess(): void
    {
        abort_unless(UserResource::canEditDirectPermissions($this->getRecord()), 403);
    }

    #[Override]
    public function getTitle(): string
    {
        return 'دسترسی‌های مستقیم '.$this->getRecordTitle();
    }

    #[Override]
    public function getBreadcrumb(): string
    {
        return 'دسترسی‌های مستقیم';
    }

    #[Override]
    public function getSubheading(): string
    {
        return 'مجوزهای انتخاب‌شده برای «'.$this->permissionBranch->name.'» در کنار دسترسی‌های نقش‌ها اعمال می‌شوند.';
    }

    /** @return list<Action> */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            Action::make('selectPermissionBranch')
                ->label('تغییر شعبهٔ دسترسی')
                ->icon(Heroicon::OutlinedBuildingOffice2)
                ->modalDescription('اگر تغییری در مجوزها داده‌اید، پیش از تغییر شعبه آن را ذخیره کنید.')
                ->modalSubmitActionLabel('نمایش دسترسی‌ها')
                ->fillForm(fn (): array => ['branch' => $this->permissionBranch->slug])
                ->schema([
                    Select::make('branch')
                        ->label('شعبه')
                        ->options(fn (): array => Tenant::query()->active()->orderBy('name')->pluck('name', 'slug')->all())
                        ->searchable()
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $this->authorizeAccess();

                    $this->redirect($this->getResourceUrl('permissions', [
                        'record' => $this->getRecord(),
                        'permission_branch' => $data['branch'],
                    ]), navigate: true);
                }),
        ];
    }

    #[Override]
    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('دسترسی‌ها')
                ->schema([
                    static::getSelectAllFormComponent()
                        ->helperText('همه‌ی دسترسی‌های فهرست را برای این کاربر در این شعبه فعال کن.'),
                    static::getShieldFormComponents(),
                ])
                ->columnSpanFull(),
        ]);
    }

    /**
     * Shield's permission sections without the technical model path, as in the role form.
     *
     * @return array<int, Section>
     */
    public static function getResourceEntitiesSchema(): ?array
    {
        return array_map(fn (Section $section): Section => $section->description(null), static::shieldResourceEntitiesSchema() ?? []);
    }

    public static function getCheckboxListFormComponent(string $name, array $options, bool $searchable = true, array|int|string|null $columns = null, array|int|string|null $columnSpan = null): Component
    {
        $registered = once(fn (): array => Permission::query()->where('guard_name', 'web')->pluck('name')->flip()->all());

        /** @var CheckboxList $field */
        $field = static::shieldCheckboxList($name, array_intersect_key($options, $registered), $searchable, $columns, $columnSpan);

        // Sent with the next request instead of on every click, as in the role form.
        return $field->live(false);
    }

    public static function setPermissionStateForRecordPermissions(Component $component, string $operation, array $permissions, ?Model $record): void
    {
        $page = $component->getLivewire();

        if ($page instanceof self && $record instanceof User && $component->isVisible()) {
            $component->state(array_values(array_intersect(array_keys($permissions), $page->directPermissionNames)));
        }
    }

    #[Override]
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return [];
    }

    #[Override]
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $fields = collect($this->form->getFlatComponents(withActions: false))
            ->whereInstanceOf(CheckboxList::class);
        $editable = $fields->flatMap(fn (CheckboxList $field): array => array_keys($field->getOptions()))->unique();
        $selected = $fields->flatMap(fn (CheckboxList $field): array => $data[$field->getName()] ?? [])->unique();

        $user = User::query()->lockForUpdate()->findOrFail($record->getKey());
        abort_unless(UserResource::canEditDirectPermissions($user), 403);

        $this->permissionBranch->execute(function () use ($user, $editable, $selected): void {
            $retained = $user->permissions()
                ->where(fn (Builder $query): Builder => $query->where('guard_name', '!=', 'web')->orWhereNotIn('name', $editable))
                ->get();
            $granted = Permission::query()->where('guard_name', 'web')->whereIn('name', $selected)->get();

            $user->syncPermissions($retained->concat($granted));
        });

        unset($this->directPermissionNames);

        return $user;
    }

    #[Override]
    protected function getSavedNotificationTitle(): string
    {
        return 'دسترسی‌های مستقیم ذخیره شدند';
    }
}
