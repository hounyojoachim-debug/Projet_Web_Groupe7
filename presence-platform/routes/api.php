<?php

use App\Http\Controllers\Api\AcademicYearController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CourseController;
use App\Http\Controllers\Api\ParentStudentController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ScheduleController;
use App\Http\Controllers\Api\SchoolClassController;
use App\Http\Controllers\Api\StudentController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'me']);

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

    Route::middleware('role:admin,direction,teacher')->group(function () {
        Route::get('/attendance-sessions', [AttendanceController::class, 'index']);
        Route::post('/attendance-sessions', [AttendanceController::class, 'open']);
        Route::post('/attendance-sessions/{attendanceSession}/mark', [AttendanceController::class, 'mark']);
        Route::post('/attendance-sessions/{attendanceSession}/close', [AttendanceController::class, 'close']);
        Route::get('/reports/attendance', [ReportController::class, 'attendance']);
    });

    Route::middleware('role:student')->post('/attendance/scan', [AttendanceController::class, 'scan']);
});
