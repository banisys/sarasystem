<?php

use App\UserPanel\UserPanel;
use Illuminate\Support\Facades\Route;
use Modules\Contract\Http\Controllers\MyContractController;

// The person's own contracts in the user panel, inside the current tenant
// (docs/decisions/0020-contracts.md).
UserPanel::routes('contracts', function (): void {
    Route::get('/', [MyContractController::class, 'index'])->name('index');
    Route::get('/{contract}', [MyContractController::class, 'show'])->whereNumber('contract')->name('show');
    Route::get('/{contract}/pdf', [MyContractController::class, 'pdf'])->whereNumber('contract')->name('pdf');
    Route::post('/{contract}/code', [MyContractController::class, 'sendCode'])->whereNumber('contract')->name('code');
    Route::post('/{contract}/sign', [MyContractController::class, 'sign'])->whereNumber('contract')->name('sign');
}, name: 'contracts.');
