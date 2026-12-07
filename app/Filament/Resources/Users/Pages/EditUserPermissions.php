<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\Tenant;
use App\Models\User;
use BezhanSalleh\FilamentShield\Traits\HasShieldFormComponents;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component as Livewire;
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

    /** The slug of the branch whose direct permissions the form shows; kept in the URL. */
    #[Url(as: 'permission_branch')]
    public ?string $permissionBranchSlug = null;

    /** @var array<string, list<string>> branch slug => selected permission names, for the tabs opened */
    #[Locked]
    public array $branchPermissions = [];

    #[Override]
    public function mount(int|string $record): void
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        if ($this->permissionBranchSlug === null) {
            $this->permissionBranchSlug = Tenant::current()->slug;
        } else {
            abort_unless(static::permissionBranches()->has($this->permissionBranchSlug), 404);
        }

        parent::mount($record);
    }

    /**
     * Branches that get tabs: the active ones, the primary first.
     *
     * @return Collection<string, string> slug => name
     */
    public static function permissionBranches(): Collection
    {
        return once(fn (): Collection => Tenant::query()->active()->orderByDesc('is_primary')->orderBy('name')->pluck('name', 'slug'));
    }

    #[Computed]
    public function permissionBranch(): Tenant
    {
        return Tenant::query()->active()->where('slug', $this->permissionBranchSlug)->firstOrFail();
    }

    /**
     * The direct grants selected in the open tab: its unsaved changes, or the
     * account's saved direct grants in that branch.
     *
     * @return list<string>
     */
    #[Computed]
    public function directPermissionNames(): array
    {
        return $this->branchPermissions[$this->permissionBranchSlug] ?? $this->savedDirectPermissionNames;
    }

    /** @return list<string> */
    #[Computed]
    public function savedDirectPermissionNames(): array
    {
        return $this->permissionBranch->execute(fn (): array => $this->getRecord()->unsetRelation('permissions')->permissions()
            ->where('guard_name', 'web')->pluck('name')->all());
    }

    /**
     * Permissions the account has in the open tab's branch only through its
     * roles there. They are shown ticked and locked; roles are edited in the role form.
     *
     * @return list<string>
     */
    #[Computed]
    public function rolePermissionNames(): array
    {
        $user = $this->getRecord();

        try {
            $names = $this->permissionBranch->execute(fn (): array => $user->unsetRelation('roles')->getPermissionsViaRoles()
                ->where('guard_name', 'web')->pluck('name')->unique()->values()->all());
        } finally {
            $user->unsetRelation('roles');
        }

        return array_values(array_diff($names, $this->savedDirectPermissionNames));
    }

    /**
     * The ticks shown in the open tab: direct grants and role permissions.
     *
     * @return list<string>
     */
    public function shownPermissionNames(): array
    {
        return array_values(array_unique([...$this->directPermissionNames, ...$this->rolePermissionNames]));
    }

    public function updatingPermissionBranchSlug(?string $slug): void
    {
        abort_unless($slug !== null && static::permissionBranches()->has($slug), 404);

        $this->rememberShownPermissions();
    }

    public function updatedPermissionBranchSlug(): void
    {
        unset($this->permissionBranch, $this->directPermissionNames, $this->savedDirectPermissionNames, $this->rolePermissionNames);
        $allSelected = true;

        foreach ($this->permissionCheckboxLists() as $field) {
            $options = array_keys($field->getOptions());
            $selected = array_values(array_intersect($options, $this->shownPermissionNames()));
            $field->state($selected);
            $allSelected = $allSelected && count($selected) === count($options);
        }

        $this->data['select_all'] = $allSelected;
    }

    /**
     * Keeps the open tab's selections, so another tab can be opened.
     */
    private function rememberShownPermissions(): void
    {
        $this->branchPermissions[$this->permissionBranchSlug] = $this->permissionCheckboxLists()
            ->flatMap(fn (CheckboxList $field): array => array_values(array_intersect(array_keys($field->getOptions()), (array) $field->getState())))
            ->diff($this->rolePermissionNames)
            ->unique()->values()->all();
    }

    /**
     * @return Collection<int, CheckboxList>
     */
    private function permissionCheckboxLists(): Collection
    {
        return collect($this->form->getFlatComponents(withActions: false))
            ->filter(fn (mixed $component): bool => $component instanceof CheckboxList && $component->isVisible())
            ->values();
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
        return 'مجوزهای هر شعبه فقط در همان شعبه و در کنار دسترسی‌های نقش‌های کاربر اعمال می‌شوند.';
    }

    #[Override]
    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('دسترسی‌ها')
                // Direct grants are ticked in red (theme.css), role permissions in gray.
                ->extraAttributes(['class' => 'direct-permissions'])
                ->description(new HtmlString(
                    '<span style="display:inline-flex;align-items:center;gap:.4rem;margin-inline-end:1rem"><span style="width:.9rem;height:.9rem;border-radius:.25rem;background:var(--danger-600)"></span>دسترسی مستقیم (قابل تغییر)</span>'
                    .'<span style="display:inline-flex;align-items:center;gap:.4rem"><span style="width:.9rem;height:.9rem;border-radius:.25rem;background:var(--gray-500)"></span>از نقش‌های کاربر در این شعبه (در فرم نقش تغییر می‌کند)</span>'
                ))
                ->schema([
                    Tabs::make('permissionBranches')
                        ->label('شعبه‌ی دسترسی')
                        ->key('permissionBranches')
                        ->livewireProperty('permissionBranchSlug')
                        ->tabPanels(false)
                        ->tabs(fn (): array => static::permissionBranches()->map(fn (string $name): Tab => Tab::make($name))->all()),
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
        // Role permissions are ticked but locked (gray); only direct grants are editable.
        return $field->live(false)
            ->disableOptionWhen(fn (string $value, mixed $livewire): bool => $livewire instanceof self && in_array($value, $livewire->rolePermissionNames, true))
            ->in(fn (CheckboxList $component): array => array_keys($component->getOptions()));
    }

    public static function setPermissionStateForRecordPermissions(Component $component, string $operation, array $permissions, ?Model $record): void
    {
        $page = $component->getLivewire();

        if ($page instanceof self && $record instanceof User && $component->isVisible()) {
            $component->state(array_values(array_intersect(array_keys($permissions), $page->shownPermissionNames())));
        }
    }

    /**
     * Shield's «انتخاب همه / لغو انتخاب همه», keeping the locked role permissions ticked.
     */
    public static function bulkToggleableAction(Action $action, Component $component, Livewire $livewire, Set $set, bool $resetState = false): void
    {
        $action
            ->livewireClickHandlerEnabled(true)
            ->action(function () use ($component, $livewire, $set, $resetState): void {
                $options = array_keys($component->getOptions());
                /** @phpstan-ignore-next-line */
                $component->state($resetState ? array_values(array_intersect($options, $livewire->rolePermissionNames)) : $options);
                static::toggleSelectAllViaEntities($livewire, $set);
            });
    }

    /**
     * Shield's «انتخاب همه» toggle, keeping the locked role permissions ticked.
     */
    public static function toggleEntitiesViaSelectAll(Livewire $livewire, Set $set, bool $state): void
    {
        /** @phpstan-ignore-next-line */
        collect($livewire->form->getFlatComponents(withActions: false))
            ->whereInstanceOf(CheckboxList::class)
            ->each(function (CheckboxList $field) use ($livewire, $set, $state): void {
                $options = array_keys($field->getOptions());
                /** @phpstan-ignore-next-line */
                $set($field->getName(), $state ? $options : array_values(array_intersect($options, $livewire->rolePermissionNames)));
            });
    }

    #[Override]
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return [];
    }

    /**
     * Saves the direct grants of every branch whose tab was opened. Grants
     * outside the form's catalog stay as they are.
     */
    #[Override]
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $this->rememberShownPermissions();
        $editable = $this->permissionCheckboxLists()->flatMap(fn (CheckboxList $field): array => array_keys($field->getOptions()))->unique();

        $user = User::query()->lockForUpdate()->findOrFail($record->getKey());
        abort_unless(UserResource::canEditDirectPermissions($user), 403);

        foreach ($this->branchPermissions as $slug => $names) {
            $branch = Tenant::query()->active()->where('slug', $slug)->first();

            $branch?->execute(function () use ($user, $editable, $names): void {
                $retained = $user->unsetRelation('permissions')->permissions()
                    ->where(fn (Builder $query): Builder => $query->where('guard_name', '!=', 'web')->orWhereNotIn('name', $editable))
                    ->get();
                $granted = Permission::query()->where('guard_name', 'web')->whereIn('name', $editable->intersect($names))->get();

                $user->syncPermissions($retained->concat($granted));
            });
        }

        $user->unsetRelation('permissions');
        unset($this->directPermissionNames, $this->savedDirectPermissionNames, $this->rolePermissionNames);

        return $user;
    }

    #[Override]
    protected function getSavedNotificationTitle(): string
    {
        return 'دسترسی‌های مستقیم ذخیره شدند';
    }
}
