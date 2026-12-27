<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use OdontoApp\Catalog\Interfaces\Http\Controllers\ApplyPriceAdjustmentController;
use OdontoApp\Catalog\Interfaces\Http\Controllers\ChangePriceTableController;
use OdontoApp\Catalog\Interfaces\Http\Controllers\ChangeProcedureController;
use OdontoApp\Catalog\Interfaces\Http\Controllers\CreatePriceTableController;
use OdontoApp\Catalog\Interfaces\Http\Controllers\CreateProcedureController;
use OdontoApp\Catalog\Interfaces\Http\Controllers\CreateProcedureGroupController;
use OdontoApp\Catalog\Interfaces\Http\Controllers\PreviewPriceAdjustmentController;
use OdontoApp\Catalog\Interfaces\Http\Controllers\PriceTablesController;
use OdontoApp\Catalog\Interfaces\Http\Controllers\ProcedureGroupsController;
use OdontoApp\Catalog\Interfaces\Http\Controllers\ProceduresController;
use OdontoApp\Catalog\Interfaces\Http\Controllers\RemovePriceTableController;
use OdontoApp\Catalog\Interfaces\Http\Controllers\RemoveProcedureController;
use OdontoApp\Catalog\Interfaces\Http\Controllers\RemoveProcedureGroupController;
use OdontoApp\Catalog\Interfaces\Http\Controllers\RenameProcedureGroupController;
use OdontoApp\Catalog\Interfaces\Http\Controllers\SetProcedurePriceController;

/* Routes of the Catalog module (PRD-005), under /api/v1. */

Route::middleware('auth')->group(function (): void {
    Route::get('procedure-groups', ProcedureGroupsController::class);
    Route::post('procedure-groups', CreateProcedureGroupController::class);
    Route::put('procedure-groups/{group}', RenameProcedureGroupController::class);
    Route::delete('procedure-groups/{group}', RemoveProcedureGroupController::class);
    Route::get('procedures', ProceduresController::class);
    Route::post('procedures', CreateProcedureController::class);
    Route::put('procedures/{procedure}', ChangeProcedureController::class);
    Route::delete('procedures/{procedure}', RemoveProcedureController::class);
    Route::get('price-tables', PriceTablesController::class);
    Route::post('price-tables', CreatePriceTableController::class);
    Route::put('price-tables/{table}', ChangePriceTableController::class);
    Route::delete('price-tables/{table}', RemovePriceTableController::class);
    Route::put('price-tables/{table}/prices/{procedure}', SetProcedurePriceController::class);
    Route::post('price-tables/{table}/adjustments/preview', PreviewPriceAdjustmentController::class);
    Route::post('price-tables/{table}/adjustments', ApplyPriceAdjustmentController::class);
});
