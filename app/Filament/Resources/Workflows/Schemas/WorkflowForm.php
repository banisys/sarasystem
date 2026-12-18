<?php

namespace App\Filament\Resources\Workflows\Schemas;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Identifiers;
use App\Workflow\AssigneeType;
use App\Workflow\StepAction;
use App\Workflow\StepExtension;
use App\Workflow\WorkflowStepDeadline;
use App\Workflow\WorkflowStepExtensions;
use App\Workflow\WorkflowSubjects;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

/**
 * A workflow and its steps (ADR 0016). Each step goes to a role or a
 * person in a tenant, or to a role in a tenant the previous step's
 * assignee chooses (ADR 0239); approving is always possible, the other
 * actions are chosen per step.
 */
class WorkflowForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('فرایند')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('نام')
                            ->required()
                            ->maxLength(255),
                        Select::make('subject_type')
                            ->label('تشکیل پرونده برای')
                            ->options(fn (): array => self::subjectOptions())
                            ->required()
                            ->in(fn (): array => array_keys(self::subjectOptions()))
                            ->disabledOn('edit'),
                        Textarea::make('description')
                            ->label('توضیحات')
                            ->rows(2)
                            ->columnSpanFull(),
                        Toggle::make('is_active')
                            ->label('فعال')
                            ->default(true),
                    ]),
                Section::make('مرحله‌ها')
                    ->schema([
                        Repeater::make('steps')
                            ->hiddenLabel()
                            ->extraAttributes(['class' => 'workflow-steps'])
                            ->minItems(1)
                            ->required()
                            ->addActionLabel('افزودن مرحله')
                            ->collapsible()
                            ->collapsed(fn (string $operation): bool => $operation === 'edit')
                            ->itemLabel(fn (array $state): string => filled($state['name'] ?? null) ? $state['name'] : 'مرحلهٔ جدید')
                            ->columns(['default' => 1, 'md' => 2])
                            ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail): void {
                                $first = is_array($value) ? (array_values($value)[0] ?? []) : [];

                                if ((bool) ($first['tenant_chosen_by_previous_step'] ?? false)) {
                                    $fail(config('madreseyeto.tenant_label').' مرحله‌ی اول را باید همین‌جا تعیین کنید؛ مرحله‌ی قبلی ندارد که آن را انتخاب کند.');
                                }
                            })
                            ->schema(self::stepFields()),
                    ]),
            ])
            ->columns(1);
    }

    /**
     * @return array<int, Field|Fieldset>
     */
    private static function stepFields(): array
    {
        $extensionGroups = collect(WorkflowStepExtensions::all())
            ->map(fn (StepExtension $extension): Group => Group::make($extension->designerFields())
                ->statePath('extensions.'.$extension->key())
                ->columns(['default' => 1, 'md' => 2])
                ->columnSpanFull())
            ->values()
            ->all();

        return [
            TextInput::make('name')
                ->label('نام مرحله')
                ->placeholder('مثلاً: بررسی اولیه، مصاحبه، تأیید مدیر')
                ->required()
                ->maxLength(255)
                ->live(onBlur: true),
            Select::make('tenant_id')
                ->label(config('madreseyeto.tenant_label'))
                ->helperText('کارتابل این '.config('madreseyeto.tenant_label').' پرونده را می‌گیرد.')
                ->options(fn (): array => Tenant::query()->active()->orderBy('name')->pluck('name', 'id')->all())
                ->default(fn (): ?int => Filament::getTenant()?->getKey())
                ->visible(fn (Get $get): bool => ! self::tenantChosen($get))
                ->required()
                ->live()
                ->afterStateUpdated(function (Set $set): void {
                    $set('deadline.role_id', null);
                    $set('deadline.user_id', null);
                }),
            Toggle::make('tenant_chosen_by_previous_step')
                ->label(config('madreseyeto.tenant_label').' را مسئول مرحله‌ی قبل انتخاب کند')
                ->helperText('هنگام تأیید مرحله‌ی قبل، مسئول آن '.config('madreseyeto.tenant_label').' این مرحله را انتخاب می‌کند. نقش، کارهای مجاز و مهلت همین‌جا تعیین می‌شود.')
                ->default(false)
                ->live()
                ->afterStateUpdated(function (Get $get, Set $set): void {
                    $roles = self::stepRoleOptions($get);

                    foreach (['role_id', 'deadline.role_id'] as $field) {
                        if (! array_key_exists((int) $get($field), $roles)) {
                            $set($field, null);
                        }
                    }

                    if (self::tenantChosen($get)) {
                        $set('assignee_type', AssigneeType::Role->value);
                        $set('user_id', null);
                        $set('deadline.recipient_type', AssigneeType::Role->value);
                        $set('deadline.user_id', null);
                    }
                })
                ->columnSpanFull(),
            ToggleButtons::make('assignee_type')
                ->label('مسئول')
                ->options(AssigneeType::class)
                ->default(AssigneeType::Role->value)
                ->disableOptionWhen(fn (Get $get, string $value): bool => self::tenantChosen($get) && $value === AssigneeType::User->value)
                ->helperText(fn (Get $get): ?string => self::tenantChosen($get) ? 'وقتی '.config('madreseyeto.tenant_label').' در مرحله‌ی قبل انتخاب می‌شود، مسئول دارندگان یک نقش در آن است.' : null)
                ->inline()
                ->required()
                ->in(fn (Get $get): array => self::tenantChosen($get) ? [AssigneeType::Role->value] : array_column(AssigneeType::cases(), 'value'))
                ->live(),
            Select::make('role_id')
                ->label('نقش')
                ->helperText('هر کدام از دارندگان این نقش تأیید کند کافی است.')
                ->options(fn (Get $get): array => self::stepRoleOptions($get))
                ->visible(fn (Get $get): bool => self::assigneeType($get) === AssigneeType::Role)
                ->required(fn (Get $get): bool => self::assigneeType($get) === AssigneeType::Role)
                ->in(fn (Get $get): array => array_keys(self::stepRoleOptions($get))),
            Select::make('user_id')
                ->label('شخص')
                ->helperText('از کاربران این '.config('madreseyeto.tenant_label').'؛ با نام، موبایل یا کد ملی جست‌وجو کنید.')
                ->searchable()
                ->getSearchResultsUsing(fn (string $search, Get $get): array => self::searchUsers(self::userQuery($get('tenant_id')), $search))
                ->getOptionLabelUsing(fn (mixed $value): ?string => User::query()->find($value)?->name)
                ->visible(fn (Get $get): bool => self::assigneeType($get) === AssigneeType::User)
                ->required(fn (Get $get): bool => self::assigneeType($get) === AssigneeType::User)
                ->rule(fn (Get $get) => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                    if (! self::userQuery($get('tenant_id'))->whereKey($value)->exists()) {
                        $fail('این شخص عضو این '.config('madreseyeto.tenant_label').' نیست.');
                    }
                }),
            CheckboxList::make('actions')
                ->label('کارهای مجاز در این مرحله')
                ->extraFieldWrapperAttributes(['class' => 'workflow-step-actions'])
                ->options(StepAction::class)
                ->default([StepAction::Reject->value, StepAction::Return->value])
                ->columns(['default' => 1, 'md' => 3])
                ->columnSpanFull(),
            self::deadlineFields(),
            Fieldset::make('تنظیمات تکمیلی مرحله')
                ->extraAttributes(['class' => 'workflow-step-settings'])
                ->columns(1)
                ->columnSpanFull()
                ->schema($extensionGroups)
                ->visible($extensionGroups !== []),
        ];
    }

    private static function deadlineFields(): Fieldset
    {
        return Fieldset::make('مهلت و پیگیری')
            ->columnSpanFull()
            ->columns(1)
            ->schema([
                Group::make([
                    Toggle::make('enabled')
                        ->label('تعیین مهلت برای این مرحله')
                        ->helperText('مهلت از زمان ورود پرونده به مرحله محاسبه می‌شود.')
                        ->default(false)
                        ->live()
                        ->columnSpanFull(),
                    TextInput::make('duration')
                        ->label('مدت انجام')
                        ->integer()
                        ->minValue(1)
                        ->maxValue(WorkflowStepDeadline::MAX_DURATION)
                        ->visible(fn (Get $get): bool => (bool) $get('enabled'))
                        ->required(),
                    Select::make('unit')
                        ->label('واحد زمان')
                        ->options(WorkflowStepDeadline::UNITS)
                        ->default(60)
                        ->visible(fn (Get $get): bool => (bool) $get('enabled'))
                        ->required(),
                    ToggleButtons::make('recipient_type')
                        ->label('مسئول پیگیری پس از پایان مهلت')
                        ->options(AssigneeType::class)
                        ->default(AssigneeType::Role->value)
                        ->disableOptionWhen(fn (Get $get, string $value): bool => self::tenantChosen($get, '../tenant_chosen_by_previous_step') && $value === AssigneeType::User->value)
                        ->in(fn (Get $get): array => self::tenantChosen($get, '../tenant_chosen_by_previous_step') ? [AssigneeType::Role->value] : array_column(AssigneeType::cases(), 'value'))
                        ->inline()
                        ->live()
                        ->visible(fn (Get $get): bool => (bool) $get('enabled'))
                        ->required(),
                    Select::make('role_id')
                        ->label('نقش پیگیر در همین '.config('madreseyeto.tenant_label'))
                        ->options(fn (Get $get): array => self::stepRoleOptions($get, '../'))
                        ->visible(fn (Get $get): bool => (bool) $get('enabled') && self::assigneeType($get, 'recipient_type') === AssigneeType::Role)
                        ->required(),
                    Select::make('user_id')
                        ->label('شخص پیگیر در همین '.config('madreseyeto.tenant_label'))
                        ->searchable()
                        ->getSearchResultsUsing(fn (string $search, Get $get): array => self::searchUsers(self::followUpUsers($get('../tenant_id')), $search))
                        ->getOptionLabelUsing(fn (mixed $value, Get $get): ?string => self::followUpUsers($get('../tenant_id'))->whereKey($value)->value('name'))
                        ->visible(fn (Get $get): bool => (bool) $get('enabled') && self::assigneeType($get, 'recipient_type') === AssigneeType::User)
                        ->required(),
                ])
                    ->statePath('deadline')
                    ->columns(['default' => 1, 'md' => 2]),
            ]);
    }

    /**
     * @param  Builder<User>  $users
     * @return array<int, string>
     */
    private static function searchUsers(Builder $users, string $search): array
    {
        return $users
            ->where(fn (Builder $query) => $query
                ->where('name', 'ilike', '%'.$search.'%')
                ->orWhere('mobile', 'like', '%'.Identifiers::toLatinDigits($search).'%')
                ->orWhere('national_code', 'like', '%'.Identifiers::toLatinDigits($search).'%'))
            ->orderBy('name')
            ->limit(10)
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * @return array<string, string>
     */
    private static function subjectOptions(): array
    {
        $tenant = Filament::getTenant();

        return collect(WorkflowSubjects::all())
            ->filter(fn ($subject): bool => $tenant instanceof Tenant && $subject->availableIn($tenant))
            ->map->designerLabel()
            ->all();
    }

    /**
     * Roles for a step's assignee or follow-up recipient: those of the
     * step's tenant, or, when the tenant is chosen at run time, the roles
     * that can be held in every tenant.
     *
     * @param  string  $step  path from the field to the step's fields
     * @return array<int, string>
     */
    private static function stepRoleOptions(Get $get, string $step = ''): array
    {
        if (! self::tenantChosen($get, $step.'tenant_chosen_by_previous_step')) {
            return self::roleOptions($get($step.'tenant_id'));
        }

        return Role::query()
            ->whereNull('tenant_id')
            ->where('name', '!=', Role::SUPER_ADMIN)
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (Role $role): array => [$role->getKey() => $role->display_name])
            ->all();
    }

    private static function tenantChosen(Get $get, string $field = 'tenant_chosen_by_previous_step'): bool
    {
        return (bool) $get($field);
    }

    /**
     * Roles that can be held in the tenant, except super admin (it holds
     * every tenant anyway).
     *
     * @return array<int, string>
     */
    private static function roleOptions(mixed $tenantId): array
    {
        $tenant = filled($tenantId) ? Tenant::query()->find($tenantId) : null;

        if ($tenant === null) {
            return [];
        }

        return Role::query()->assignableIn($tenant)
            ->where('name', '!=', Role::SUPER_ADMIN)
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (Role $role): array => [$role->getKey() => $role->display_name])
            ->all();
    }

    /**
     * @return Builder<User>
     */
    private static function userQuery(mixed $tenantId): Builder
    {
        $tenant = filled($tenantId) ? Tenant::query()->find($tenantId) : null;

        return $tenant === null ? User::query()->whereRaw('1 = 0') : User::query()->inTenant($tenant);
    }

    /** @return Builder<User> */
    private static function followUpUsers(mixed $tenantId): Builder
    {
        $tenant = filled($tenantId) ? Tenant::query()->active()->find($tenantId) : null;

        return $tenant === null ? User::query()->whereRaw('1 = 0') : User::query()->workflowFollowersIn($tenant);
    }

    private static function assigneeType(Get $get, string $field = 'assignee_type'): ?AssigneeType
    {
        $type = $get($field);

        return $type instanceof AssigneeType ? $type : AssigneeType::tryFrom((string) $type);
    }
}
