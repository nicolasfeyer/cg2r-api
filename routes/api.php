<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ElectionController;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');


Route::get('/elections/latest/summary', [ElectionController::class, 'latestSummary']);
Route::get('/elections/results', [ElectionController::class, 'results_by_year_and_list']);
