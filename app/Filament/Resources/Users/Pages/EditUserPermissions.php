<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Filament\Support\FlatShieldPermissionSections;
use App\Models\Tenant;
use App\Models\User;
use BezhanSalleh\FilamentShield\Traits\HasShieldFormComponents;
use Filament\Forms\Components\CheckboxList;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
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
    use FlatShieldPermissionSections;
    use HasShieldFormComponents {
        getCheckboxListFormComponent as private shieldCheckboxList;
        getResourceEntitiesSchema as private shieldResourceEntitiesSchema;
    }

    protected static string $resource = UserResource::class;

    protected ?bool $hasDatabaseTransactions = true;

    /**
     * Shares the floating save bar of the permission editors (theme.css).
     *
     * @return array<string>
     */
    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'fi-permission-editor-page'];
    }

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

        // The tabs depend on the account, and the form fills from the open tab.
        $this->record = $this->resolveRecord($record);

        if ($this->permissionBranchSlug === null) {
            $current = Tenant::current()?->slug;
            $this->permissionBranchSlug = $this->permissionBranches()->has($current) ? $current : $this->permissionBranches()->keys()->first();
        } else {
            abort_unless($this->permissionBranches()->has($this->permissionBranchSlug), 404);
        }

        parent::mount($record);
    }

    /**
     * Branches that get tabs, the primary first: those where the account
     * holds a role, and for a head-office member every active branch
     * (ADR 0238).
     *
     * @return Collection<string, string> slug => name
     */
    public function permissionBranches(): Collection
    {
        $user = $this->getRecord();

        return once(fn (): Collection => Tenant::query()->active()
            ->when(! $user->isHeadOfficeMember(), fn ($query) => $query->whereIn('tenants.id', $user->tenants()->select('tenants.id')->getQuery()))
            ->orderByDesc('is_primary')->orderBy('name')->pluck('name', 'slug'));
    }

    /**
     * Names of the permissions that may be ticked in the open tab: null when
     * all may, because the account holds a role in that branch. Elsewhere,
     * those the account has in the head office, which it has there
     * automatically unless taken away (ADR 0238).
     *
     * @return list<string>|null
     */
    #[Computed]
    public function grantablePermissionNames(): ?array
    {
        $user = $this->getRecord();
        $user->forgetDirectGrantLimits();
        $limit = $user->directGrantLimit($this->permissionBranch->getKey());

        return $limit === null ? null : Permission::query()->whereKey($limit)->pluck('name')->all();
    }

    #[Computed]
    public function permissionBranch(): Tenant
    {
        return Tenant::query()->active()->where('slug', $this->permissionBranchSlug)->firstOrFail();
    }

    /**
     * The ticks in the open tab: its unsaved changes, or the account's
     * direct grants and the role permissions not taken away (ADR 0203).
     *
     * @return list<string>
     */
    #[Computed]
    public function shownPermissionNames(): array
    {
        return $this->branchPermissions[$this->permissionBranchSlug]
            ?? array_values(array_diff(array_unique([...$this->savedDirectPermissionNames, ...$this->allRolePermissionNames]), $this->deniedPermissionNames));
    }

    /** @return list<string> */
    #[Computed]
    public function savedDirectPermissionNames(): array
    {
        return $this->permissionBranch->execute(fn (): array => $this->getRecord()->unsetRelation('permissions')->permissions()
            ->where('guard_name', 'web')->pluck('name')->all());
    }

    /**
     * Everything the account's roles give in the open tab's branch,
     * including what was taken away.
     *
     * @return list<string>
     */
    #[Computed]
    public function allRolePermissionNames(): array
    {
        $user = $this->getRecord();

        try {
            return $this->permissionBranch->execute(fn (): array => $user->unsetRelation('roles')->permissionsGrantedByRoles()
                ->where('guard_name', 'web')->pluck('name')->unique()->values()->all());
        } finally {
            $user->unsetRelation('roles');
        }
    }

    /**
     * Role permissions that aren't also direct grants: gray when ticked,
     * crossed out when unticked (taken away).
     *
     * @return list<string>
     */
    #[Computed]
    public function rolePermissionNames(): array
    {
        return array_values(array_diff($this->allRolePermissionNames, $this->savedDirectPermissionNames));
    }

    /** @return list<string> */
    #[Computed]
    public function deniedPermissionNames(): array
    {
        $ids = $this->permissionBranch->execute(fn (): array => $this->getRecord()->deniedPermissionIds());

        return Permission::query()->whereKey($ids)->pluck('name')->all();
    }

    public function updatingPermissionBranchSlug(?string $slug): void
    {
        abort_unless($slug !== null && $this->permissionBranches()->has($slug), 404);

        $this->rememberShownPermissions();
    }

    public function updatedPermissionBranchSlug(): void
    {
        $this->forgetBranchState();
        $allSelected = true;

        foreach ($this->permissionCheckboxLists() as $field) {
            $options = array_keys($field->getOptions());
            $selected = array_values(array_intersect($options, $this->shownPermissionNames));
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
            ->unique()->values()->all();
    }

    private function forgetBranchState(): void
    {
        unset($this->permissionBranch, $this->shownPermissionNames, $this->savedDirectPermissionNames, $this->allRolePermissionNames, $this->rolePermissionNames, $this->deniedPermissionNames, $this->grantablePermissionNames);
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
        return 'مجوزهای هر شعبه فقط در همان شعبه و در کنار دسترسی‌های نقش‌های کاربر اعمال می‌شوند. عضو ستاد هر دسترسی‌ای را که در ستاد دارد، در همه‌ی شعبه‌ها هم خودکار دارد و می‌توان آن را در یک شعبه از او گرفت.';
    }

    #[Override]
    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('دسترسی‌ها')
                // Direct grants are ticked in red (theme.css), role permissions in gray.
                ->extraAttributes(['class' => 'direct-permissions'])
                ->description(fn (): HtmlString => new HtmlString(
                    '<span style="display:inline-flex;align-items:center;gap:.4rem;margin-inline-end:1rem"><span style="width:.9rem;height:.9rem;border-radius:.25rem;background:var(--danger-600)"></span>دسترسی مستقیم</span>'
                    .'<span style="display:inline-flex;align-items:center;gap:.4rem;margin-inline-end:1rem"><span style="width:.9rem;height:.9rem;border-radius:.25rem;background:var(--gray-500)"></span>از نقش‌های کاربر در این شعبه یا از ستاد</span>'
                    .'<span style="display:inline-flex;align-items:center;gap:.4rem"><s>نمایش</s> دسترسی نقش که از این کاربر گرفته شده</span>'
                    .($this->grantablePermissionNames === null ? '' : '<br><span style="display:inline-block;margin-top:.5rem">کاربر در این شعبه نقشی ندارد؛ دسترسی‌های ستاد را خودکار دارد و فقط همان‌ها را می‌توان در این شعبه از او گرفت یا پس داد.</span>')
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
     * The permissions without Shield's tabs (FlatShieldPermissionSections).
     */
    public static function getShieldFormComponents(): Component
    {
        return static::flatShieldPermissionSections();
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

        $available = array_intersect_key($options, $registered);

        /** @var CheckboxList $field */
        $field = static::shieldCheckboxList($name, $available, $searchable, $columns, $columnSpan);

        // Sent with the next request instead of on every click, as in the role form.
        // Role permissions are marked so theme.css shows them gray, or crossed out when taken away.
        return $field->live(false)
            ->allowHtml()
            // Where the account holds no role, only what it has in the head office (ADR 0238).
            ->disableOptionWhen(fn (string $value, mixed $livewire): bool => $livewire instanceof self
                && $livewire->grantablePermissionNames !== null
                && ! in_array($value, $livewire->grantablePermissionNames, true))
            ->options(fn (mixed $livewire): array => collect($available)
                ->map(fn (string $label, string $value): HtmlString => new HtmlString(
                    $livewire instanceof self && in_array($value, $livewire->rolePermissionNames, true)
                        ? '<span class="role-permission" title="از نقش‌های کاربر یا از ستاد">'.e($label).'</span>'
                        : e($label)
                ))
                ->all());
    }

    /**
     * Shield's version, which would also tick the options that can't be
     * given in the open tab (ADR 0238).
     */
    public static function toggleEntitiesViaSelectAll(Livewire $livewire, Set $set, bool $state): void
    {
        collect($livewire->form->getFlatComponents(withActions: false))
            ->filter(fn (mixed $component): bool => $component instanceof CheckboxList)
            ->each(fn (CheckboxList $field) => $state
                ? $set($field->getName(), array_keys($field->getEnabledOptions()))
                : $field->state([]));
    }

    public static function setPermissionStateForRecordPermissions(Component $component, string $operation, array $permissions, ?Model $record): void
    {
        $page = $component->getLivewire();

        if ($page instanceof self && $record instanceof User && $component->isVisible()) {
            $component->state(array_values(array_intersect(array_keys($permissions), $page->shownPermissionNames)));
        }
    }

    #[Override]
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return [];
    }

    /**
     * Saves every branch whose tab was opened (ADR 0203). A ticked permission
     * the roles don't give becomes a direct grant; an unticked role permission
     * is taken away from the account. Grants outside the form's catalog stay.
     */
    #[Override]
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $this->rememberShownPermissions();
        $editable = $this->permissionCheckboxLists()->flatMap(fn (CheckboxList $field): array => array_keys($field->getOptions()))->unique();

        $user = User::query()->lockForUpdate()->findOrFail($record->getKey());
        abort_unless(UserResource::canEditDirectPermissions($user), 403);

        // The head office first: what is given elsewhere depends on it (ADR 0238).
        $branchPermissions = $this->permissionBranches()->keys()->intersect(array_keys($this->branchPermissions))
            ->mapWithKeys(fn (string $slug): array => [$slug => $this->branchPermissions[$slug]]);

        foreach ($branchPermissions as $slug => $names) {
            $branch = Tenant::query()->active()->where('slug', $slug)->first();

            $branch?->execute(function () use ($user, $editable, $names, $branch): void {
                $user->forgetDirectGrantLimits();
                $limit = $user->directGrantLimit($branch->getKey());
                $grantable = $limit === null ? $editable : $editable->intersect(Permission::query()->whereKey($limit)->pluck('name'));
                $selected = $grantable->intersect($names);
                $fromRoles = $user->unsetRelation('roles')->permissionsGrantedByRoles()->where('guard_name', 'web')->pluck('name');
                $current = $user->unsetRelation('permissions')->permissions()->get();

                $retained = $current->filter(fn (Permission $permission): bool => $permission->guard_name !== 'web' || ! $editable->contains($permission->name));
                // Kept: direct grants still ticked, even when a role also gives them.
                $directNames = $selected->diff($fromRoles)->merge($current->pluck('name')->intersect($selected));
                $granted = Permission::query()->where('guard_name', 'web')->whereIn('name', $directNames)->get();
                $user->syncPermissions($retained->concat($granted));

                $denied = Permission::query()->where('guard_name', 'web')->whereIn('name', $fromRoles->intersect($editable)->diff($selected))->pluck('id');
                $user->syncDeniedPermissions($denied->map(fn (mixed $id): int => (int) $id));
                $user->unsetRelation('roles')->unsetRelation('permissions');
            });
        }

        $this->branchPermissions = [];
        $this->forgetBranchState();

        return $user;
    }

    #[Override]
    protected function getSavedNotificationTitle(): string
    {
        return 'دسترسی‌های مستقیم ذخیره شدند';
    }
}
