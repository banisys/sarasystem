<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\Tenant;
use App\Models\User;
use BezhanSalleh\FilamentShield\Traits\HasShieldFormComponents;
use Filament\Forms\Components\CheckboxList;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Override;
use Spatie\Permission\Models\Permission;

/** @extends EditRecord<User> */
class EditUserPermissions extends EditRecord
{
    use HasShieldFormComponents {
        getCheckboxListFormComponent as private shieldCheckboxList;
    }

    protected static string $resource = UserResource::class;

    protected ?bool $hasDatabaseTransactions = true;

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
        return 'شعبهٔ '.Tenant::current()->name.' · مجوزهای این صفحه در کنار دسترسی‌های نقش‌ها اعمال می‌شوند.';
    }

    #[Override]
    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([static::getSelectAllFormComponent()])->columnSpanFull(),
            static::getShieldFormComponents(),
        ]);
    }

    public static function getCheckboxListFormComponent(string $name, array $options, bool $searchable = true, array|int|string|null $columns = null, array|int|string|null $columnSpan = null): Component
    {
        $registered = once(fn (): array => Permission::query()->where('guard_name', 'web')->pluck('name')->flip()->all());

        return static::shieldCheckboxList($name, array_intersect_key($options, $registered), $searchable, $columns, $columnSpan);
    }

    public static function setPermissionStateForRecordPermissions(Component $component, string $operation, array $permissions, ?Model $record): void
    {
        if ($record instanceof User && $component->isVisible()) {
            $component->state(array_values(array_intersect(
                array_keys($permissions),
                $record->getDirectPermissions()->where('guard_name', 'web')->pluck('name')->all(),
            )));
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

        $retained = $user->permissions()
            ->where(fn (Builder $query): Builder => $query->where('guard_name', '!=', 'web')->orWhereNotIn('name', $editable))
            ->get();
        $granted = Permission::query()->where('guard_name', 'web')->whereIn('name', $selected)->get();

        $user->syncPermissions($retained->concat($granted));

        return $user;
    }

    #[Override]
    protected function getSavedNotificationTitle(): string
    {
        return 'دسترسی‌های مستقیم ذخیره شدند';
    }
}
