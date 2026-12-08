<?php

namespace App\Filament\Resources\WorkflowCases\Pages;

use App\Filament\Resources\WorkflowCases\WorkflowCaseResource;
use App\Filament\Support\IndependentOfTenant;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables\Table;

class ListWorkflowCases extends ListRecords implements IndependentOfTenant
{
    protected static string $resource = WorkflowCaseResource::class;

    public function table(Table $table): Table
    {
        return $table->query(fn () => WorkflowCaseResource::getCartableQuery());
    }
}
