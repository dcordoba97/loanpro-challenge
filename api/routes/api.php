<?php

declare(strict_types=1);

use App\Http\Controllers\CatalogController;
use App\Http\Controllers\LogController;
use App\Http\Controllers\MessageController;
use Illuminate\Support\Facades\Route;

Route::post('messages', [MessageController::class, 'store'])->name('messages.store');
Route::get('logs',      [LogController::class, 'index'])->name('logs.index');
Route::get('categories', [CatalogController::class, 'categories'])->name('catalog.categories');
Route::get('channels',   [CatalogController::class, 'channels'])->name('catalog.channels');
