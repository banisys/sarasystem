<?php

namespace Modules\Site\Filament\Resources\SiteMenus\Schemas;

use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Modules\Site\Policies\MenuPolicy;

class MenuForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                ...($schema->getOperation() === 'create' ? [
                    Select::make('tenant_id')
                        ->label(config('madreseyeto.tenant_label'))
                        ->options(self::creatableTenantOptions(...))
                        ->default(function (): ?int {
                            $options = self::creatableTenantOptions();

                            return count($options) === 1 ? array_key_first($options) : null;
                        })
                        ->required(),
                ] : []),
                TextInput::make('title')
                    ->label('عنوان')
                    ->helperText('فقط برای شناختن منو در پنل؛ مثلاً «منوی بالای سایت».')
                    ->required()
                    ->maxLength(255),
            ])
            ->columns(1);
    }

    /** @return array<int, string> */
    private static function creatableTenantOptions(): array
    {
        /** @var User $user */
        $user = auth()->user();

        return MenuPolicy::tenantOptions($user, 'Create:Menu');
    }
}
