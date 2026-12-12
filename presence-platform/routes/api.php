<?php

use App\Http\Controllers\Api\AbsenceRequestController;
use App\Http\Controllers\Api\AcademicYearController;
use App\Http\Controllers\Api\AdminUserController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\CourseController;
use App\Http\Controllers\Api\ParentStudentController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ScheduleController;
use App\Http\Controllers\Api\SchoolClassController;
use App\Http\Controllers\Api\StudentController;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:5,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'me']);
    Route::patch('/user', [AuthController::class, 'update']);

    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
    Route::patch('/notifications/read-all', [NotificationController::class, 'markAllAsRead']);
    Route::delete('/notifications', [NotificationController::class, 'destroyAll']);
    Route::get('/notifications/{notification}', [NotificationController::class, 'show']);
    Route::patch('/notifications/{notification}/read', [NotificationController::class, 'markAsRead']);
    Route::patch('/notifications/{notification}/unread', [NotificationController::class, 'markAsUnread']);
    Route::delete('/notifications/{notification}', [NotificationController::class, 'destroy']);

    Route::middleware('role:admin,direction')->group(function () {
        Route::get('/admin/users', [AdminUserController::class, 'index']);
        Route::post('/admin/users', [AdminUserController::class, 'store']);
        Route::delete('/admin/users/{user}', [AdminUserController::class, 'destroy']);
    });

    Route::middleware('role:admin,direction,teacher,parent,student')->group(function () {
        Route::get('academic-years', [AcademicYearController::class, 'index']);
        Route::get('academic-years/{academic_year}', [AcademicYearController::class, 'show']);
        Route::get('classes', [SchoolClassController::class, 'index']);
        Route::get('classes/{schoolClass}', [SchoolClassController::class, 'show']);
        Route::get('classes/{schoolClass}/schedule', [SchoolClassController::class, 'schedule']);
        Route::get('courses', [CourseController::class, 'index']);
        Route::get('courses/{course}', [CourseController::class, 'show']);
    });

    Route::middleware('role:admin,direction,teacher,parent,student')->group(function () {
        Route::get('schedules', [ScheduleController::class, 'index']);
    });

    Route::middleware('role:admin,direction,teacher')->group(function () {
        Route::get('classes/{schoolClass}/students', [SchoolClassController::class, 'students']);
        Route::get('students', [StudentController::class, 'index']);
        Route::get('students/{student}', [StudentController::class, 'show']);
        Route::get('schedules/{schedule}', [ScheduleController::class, 'show']);
    });

    Route::middleware('role:admin,direction')->group(function () {
        Route::apiResource('academic-years', AcademicYearController::class)->parameters(['academic-years' => 'academic_year'])->except(['index', 'show']);
        Route::apiResource('classes', SchoolClassController::class)->parameters(['classes' => 'schoolClass'])->except(['index', 'show']);
        Route::apiResource('students', StudentController::class)->except(['index', 'show']);
        Route::apiResource('parent-students', ParentStudentController::class);
        Route::apiResource('courses', CourseController::class)->except(['index', 'show']);
        Route::apiResource('schedules', ScheduleController::class)->except(['index', 'show']);
    });

    Route::middleware('role:direction')->group(function () {
        Route::patch('absence-requests/{absenceRequest}/review', [AbsenceRequestController::class, 'review']);
    });

    Route::middleware('role:direction,parent,student')->group(function () {
        Route::get('absence-requests', [AbsenceRequestController::class, 'index']);
        Route::get('absence-requests/{absenceRequest}', [AbsenceRequestController::class, 'show']);
    });

    Route::get('teacher/absence-requests/approved', [AbsenceRequestController::class, 'approvedForTeacher'])
        ->middleware('role:teacher');

    Route::get('absence-requests/{absenceRequest}/document', [AbsenceRequestController::class, 'document'])
        ->middleware('role:direction,parent,student')
        ->name('absence-requests.document');

    Route::middleware('role:admin,direction,teacher')->group(function () {
        Route::get('/attendance-sessions', [AttendanceController::class, 'index']);
        Route::post('/attendance-sessions', [AttendanceController::class, 'open']);
        Route::post('/attendance-sessions/{attendanceSession}/close', [AttendanceController::class, 'close']);
        Route::get('/reports/attendance', [ReportController::class, 'attendance']);
    });

    Route::post('/attendance-sessions/{attendanceSession}/mark', [AttendanceController::class, 'mark'])->middleware('role:direction,teacher');

    Route::middleware('role:student')->post('/attendance/scan', [AttendanceController::class, 'scan']);

    Route::middleware('role:student,parent')->group(function () {
        Route::post('absence-requests', [AbsenceRequestController::class, 'store']);
    });
});
