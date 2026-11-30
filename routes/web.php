<?php

use ArK761\LibreFdbHistory\Http\Controllers\HistoryController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->group(function (): void {
    Route::get('plugin/librefdb-history', [HistoryController::class, 'index'])->name('librefdb-history.index');
});
