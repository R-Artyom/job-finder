<?php

use App\Http\Controllers\Areas\SyncController as AreasSyncController;
use App\Http\Controllers\Vacancies\IndexController as VacanciesIndexController;
use App\Http\Controllers\Vacancies\SyncController as VacanciesSyncController;
use App\Http\Controllers\Vacancies\SyncVacancyIdController as VacanciesSyncVacancyIdController;
use App\Http\Middleware\AuthenticateSync;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

// Вакансии
Route::get('/vacancies', [VacanciesIndexController::class, '__invoke'])->name('vacancies.index');

Route::prefix('v1/sync')->middleware(AuthenticateSync::class)->group(function () {
    // Получить данные о счетчике vacancyId
    Route::get('vacancy-counter', [VacanciesSyncVacancyIdController::class, '__invoke']);
    // Получить данные о вакансиях по диапазону
    Route::get('vacancies', [VacanciesSyncController::class, '__invoke']);
    // Получить все данные о регионах
    Route::get('regions', [AreasSyncController::class, '__invoke']);
});
