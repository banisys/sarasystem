<?php

namespace App\Filament\Resources\AllWorkflowCases;

use App\Filament\Resources\AllWorkflowCases\Pages\ListAllWorkflowCases;
use App\Filament\Resources\AllWorkflowCases\Pages\ViewAllWorkflowCase;
use App\Filament\Resources\AllWorkflowCases\Pages\WorkflowCaseFlowchart;
use App\Filament\Resources\AllWorkflowCases\Schemas\AllWorkflowCaseInfolist;
use App\Filament\Resources\AllWorkflowCases\Tables\AllWorkflowCasesTable;
use App\Models\Scopes\TenantScope;
use App\Models\User;
use App\Models\WorkflowCase;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * «همه‌ی پرونده‌ها» lists cases from branches the user may monitor.
 * Record pages open in the case owner's branch.
 */
class AllWorkflowCasesResource extends Resource
{
    protected static ?string $model = WorkflowCase::class;

    // WorkflowCase's TenantScope keeps record pages in the owner branch.
    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static string|UnitEnum|null $navigationGroup = 'کارتابل';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'workflow-cases';

    protected static ?string $navigationLabel = 'همه‌ی پرونده‌ها';

    protected static ?string $modelLabel = 'پرونده';

    protected static ?string $pluralModelLabel = 'همه‌ی پرونده‌ها';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['subject', 'assigneeUser', 'assigneeRole', 'assigneeTenant', 'claimedBy']);
    }

    /** @return Builder<WorkflowCase> */
    public static function getCaseListQuery(): Builder
    {
        return static::getEloquentQuery()
            ->withoutGlobalScope(TenantScope::class)
            ->whereIn('tenant_id', array_keys(static::caseAccessByTenant()))
            ->with('tenant');
    }

    public static function canViewAny(): bool
    {
        return static::caseAccessByTenant() !== [];
    }

    public static function canView(Model $record): bool
    {
        return static::caseAccessByTenant()[$record->tenant_id] ?? false;
    }

    /**
     * Branches with list access, keyed by ID. The value indicates detail access.
     *
     * @return array<int, bool>
     */
    private static function caseAccessByTenant(): array
    {
        $user = auth()->user();
        $panel = Filament::getCurrentPanel();

        if (! $user instanceof User || $panel === null) {
            return [];
        }

        $attributes = request()->attributes;
        $key = self::class.':'.$panel->getId().':'.$user->getKey();

        if (! $attributes->has($key)) {
            $access = [];
            $superAdmin = $user->isSuperAdmin();

            foreach ($user->getTenants($panel) as $tenant) {
                if ($superAdmin) {
                    $access[$tenant->getKey()] = true;

                    continue;
                }

                // Permission relations are cached on the user and depend on the branch.
                $actor = (clone $user)->unsetRelation('roles')->unsetRelation('permissions');
                $canView = $tenant->execute(fn (): ?bool => $actor->can('ViewAny:WorkflowCase')
                    ? $actor->can('View:WorkflowCase')
                    : null);

                if ($canView !== null) {
                    $access[$tenant->getKey()] = $canView;
                }
            }

            $attributes->set($key, $access);
        }

        return $attributes->get($key);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return AllWorkflowCaseInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return AllWorkflowCasesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAllWorkflowCases::route('/'),
            'view' => ViewAllWorkflowCase::route('/{record}'),
            'flowchart' => WorkflowCaseFlowchart::route('/{record}/flowchart'),
        ];
    }
}
