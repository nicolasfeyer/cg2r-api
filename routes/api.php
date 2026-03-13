<?php

use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\CandidacyController;
use App\Http\Controllers\ElectionController;
use App\Http\Controllers\PartyController;
use App\Http\Controllers\PeopleController;
use Illuminate\Support\Facades\Route;

// Constrain numeric path segments to prevent clashes with literal route segments
Route::pattern('year', '[0-9]{4}');
Route::pattern('list_no', '[0-9]+');

// OpenAPI spec — served from the pre-generated static file
Route::get('/api-docs.json', function () {
    return response()->file(storage_path('api-docs/api-docs.json'), [
        'Content-Type' => 'application/json',
    ]);
});

// -----------------------------------------------------------------------
// Parties
// -----------------------------------------------------------------------
Route::get('/parties', [PartyController::class, 'index']);

// -----------------------------------------------------------------------
// Elections — core
// -----------------------------------------------------------------------
Route::get('/elections/{power}', [ElectionController::class, 'index']);
Route::get('/elections/{power}/lists', [ElectionController::class, 'lists']);
Route::get('/elections/{power}/{year}/summary', [ElectionController::class, 'summary']);
Route::get('/elections/{power}/{year}/lists', [ElectionController::class, 'yearLists']);
Route::get('/elections/{power}/{year}/{list_no}/results', [ElectionController::class, 'results']);

// -----------------------------------------------------------------------
// Elections — analytics
// -----------------------------------------------------------------------
Route::get('/elections/{power}/{year}/votes', [AnalyticsController::class, 'votes']);
Route::get('/elections/{power}/{year}/external-support', [AnalyticsController::class, 'externalSupport']);
Route::get('/elections/{power}/{year}/trade-balance', [AnalyticsController::class, 'tradeBalance']);
Route::get('/elections/{power}/seats/history', [AnalyticsController::class, 'seatsHistory']);
Route::get('/elections/{power}/candidates/history', [AnalyticsController::class, 'candidatesHistory']);

// -----------------------------------------------------------------------
// Candidacies
// -----------------------------------------------------------------------
Route::get('/candidacies/{power}/{year}/scatter', [CandidacyController::class, 'scatter']);
Route::get('/candidacies/{power}/scatter', [CandidacyController::class, 'scatter']);
Route::get('/candidacies', [CandidacyController::class, 'search']);

// -----------------------------------------------------------------------
// People
// -----------------------------------------------------------------------
Route::get('/people/results', [PeopleController::class, 'results']);
Route::get('/people/weathercocks', [PeopleController::class, 'weathercocks']);
