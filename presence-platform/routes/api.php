<?php

use App\Http\Controllers\Api\AcademicYearController;
use App\Http\Controllers\Api\CourseController;
use App\Http\Controllers\Api\ParentStudentController;
use App\Http\Controllers\Api\ScheduleController;
use App\Http\Controllers\Api\SchoolClassController;
use App\Http\Controllers\Api\StudentController;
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

// @Zanken : Élèves et Liens parent-élève
Route::apiResource('students', StudentController::class);
Route::apiResource('parent-students', ParentStudentController::class);

// @Zanken : Matières / Cours et Emplois du temps
Route::apiResource('courses', CourseController::class);
Route::apiResource('schedules', ScheduleController::class);
