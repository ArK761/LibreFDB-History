<?php

use ArK761\LibreFdbHistory\Http\Controllers\HistoryController;
use Illuminate\Support\Facades\Route;

// ONE route for the whole plugin. Tabs/actions use ?tab=... so the LibreNMS
// route cache does not need to change when the plugin is updated.
Route::middleware(['web', 'auth'])->group(function (): void {
    Route::match(['get', 'post'], 'plugin/librefdb-history', [HistoryController::class, 'index'])
        ->name('librefdb-history.index');
});
