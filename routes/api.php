<?php

declare(strict_types=1);

use App\Http\Controllers\Api\ArticleController;
use App\Http\Controllers\Api\HealthController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthController::class)->name('api.health');

Route::prefix('articles')->group(function () {
    Route::get('/', [ArticleController::class, 'index'])->name('api.articles.index');
    Route::get('/{article}', [ArticleController::class, 'show'])->name('api.articles.show');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/', [ArticleController::class, 'store'])->name('api.articles.store');
    });
});

Route::middleware('auth:sanctum')->get('/user', fn (Request $request) => $request->user());
