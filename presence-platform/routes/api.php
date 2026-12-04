<?php

use App\Http\Controllers\Api\AcademicYearController;
use App\Http\Controllers\Api\SchoolClassController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// @Zanken : Années scolaires et Classes
Route::apiResource('academic-years', AcademicYearController::class);
Route::apiResource('classes', SchoolClassController::class)->parameters(['classes' => 'schoolClass']);
Route::get('classes/{schoolClass}/students', [SchoolClassController::class, 'students']);
Route::get('classes/{schoolClass}/schedule', [SchoolClassController::class, 'schedule']);
