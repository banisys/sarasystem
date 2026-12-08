<?php

namespace App\Filament\Resources\AllWorkflowCases\Pages;

use App\Filament\Resources\AllWorkflowCases\AllWorkflowCasesResource;
use App\Filament\Support\IndependentOfTenant;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables\Table;

class ListAllWorkflowCases extends ListRecords implements IndependentOfTenant
{
    protected static string $resource = AllWorkflowCasesResource::class;

    public function table(Table $table): Table
    {
        return $table->query(fn () => AllWorkflowCasesResource::getCaseListQuery());
    }
}
