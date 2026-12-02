<?php

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\CommonController;
use App\Http\Controllers\Api\CourseController;
use App\Http\Controllers\Api\ParentController;
use App\Http\Controllers\Api\StudentController;
use App\Http\Controllers\Api\TeacherController;
use Illuminate\Support\Facades\Route;

// Prefiks: /api/v1 (bootstrap/app.php)
Route::get('time', [AuthController::class, 'time']);
Route::post('auth/login', [AuthController::class, 'login']);

// ---- Ta'lim ekotizimi: ommaviy katalog (mehmonlar ham ko'radi) va ro'yxatdan o'tish ----
Route::post('auth/register', [CourseController::class, 'register'])->middleware('throttle:20,60');
Route::get('catalog/home', [CourseController::class, 'home']);
Route::get('catalog/categories', [CourseController::class, 'categories']);
Route::get('catalog/courses', [CourseController::class, 'courses']);
Route::get('catalog/courses/{id}', [CourseController::class, 'course'])->whereNumber('id');

Route::middleware('api.auth')->group(function () {
    // ---- O'rganish: mustaqil o'quvchi, markaz o'quvchisi, o'qituvchi, ota-ona (admin — o'z kursini ko'rish uchun) ----
    Route::middleware('role:LEARNER,STUDENT,TEACHER,PARENT,ADMIN')->group(function () {
        Route::post('courses/{id}/enroll', [CourseController::class, 'enroll'])->whereNumber('id');
        Route::post('courses/{id}/checkout', [CourseController::class, 'checkout'])->whereNumber('id');
        Route::post('course-orders/{id}/confirm-demo', [CourseController::class, 'confirmDemo'])->whereNumber('id');
        Route::get('courses/{id}/placement', [CourseController::class, 'placement'])->whereNumber('id');
        Route::post('courses/{id}/placement', [CourseController::class, 'submitPlacement'])->whereNumber('id');
        Route::post('courses/{id}/level', [CourseController::class, 'setLevel'])->whereNumber('id');
        Route::get('my/courses', [CourseController::class, 'myCourses']);
        Route::get('courses/{id}/learn', [CourseController::class, 'learn'])->whereNumber('id');
        Route::get('course-lessons/{id}', [CourseController::class, 'lesson'])->whereNumber('id');
        Route::post('course-lessons/{id}/submit', [CourseController::class, 'submitLesson'])->whereNumber('id');
        Route::get('darsxona', [CourseController::class, 'darsxona']);
    });
    Route::middleware('role:LEARNER')->prefix('darsxona')->group(function () {
        Route::post('links', [CourseController::class, 'link']);
        Route::delete('links/{userId}', [CourseController::class, 'unlink'])->whereNumber('userId');
        Route::post('links/{userId}/token', [CourseController::class, 'centerToken'])->whereNumber('userId');
    });

    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::post('auth/change-password', [AuthController::class, 'changePassword']);
    Route::get('me', [AuthController::class, 'me']);

    Route::post('me/devices', [CommonController::class, 'registerDevice']);
    Route::patch('me/devices/{id}', [CommonController::class, 'updateDevice'])->whereNumber('id');
    Route::get('notifications', [CommonController::class, 'notifications']);
    Route::post('notifications/read-all', [CommonController::class, 'readAll']);
    Route::post('notifications/{id}/read', [CommonController::class, 'readNotification'])->whereNumber('id');
    Route::get('files/{id}', [CommonController::class, 'download'])->whereNumber('id');
    Route::post('files', [CommonController::class, 'upload']);

    // ---- Guruh chati (faqat guruh o'qituvchisi va o'quvchilari; a'zolik Access::chatGroup ichida) ----
    Route::middleware('role:STUDENT,TEACHER')->prefix('chat')->group(function () {
        Route::get('groups', [ChatController::class, 'groups']);
        Route::get('groups/{id}/members', [ChatController::class, 'members'])->whereNumber('id');
        Route::get('groups/{id}/messages', [ChatController::class, 'messages'])->whereNumber('id');
        Route::post('groups/{id}/messages', [ChatController::class, 'send'])->whereNumber('id');
        Route::delete('groups/{id}/messages/{messageId}', [ChatController::class, 'destroy'])->whereNumber(['id', 'messageId']);
        Route::post('groups/{id}/read', [ChatController::class, 'read'])->whereNumber('id');
    });

    // ---- O'quvchi ----
    Route::middleware('role:STUDENT')->group(function () {
        Route::get('student/dashboard', [StudentController::class, 'dashboard']);
        Route::get('student/schedule', [StudentController::class, 'schedule']);
        Route::get('student/exams', [StudentController::class, 'exams']);
        Route::get('student/materials', [StudentController::class, 'materials']);
        Route::get('student/homeworks', [StudentController::class, 'homeworks']);
        Route::post('homeworks/{id}/submissions', [StudentController::class, 'submit'])->whereNumber('id');
        Route::get('student/whitelist-contacts', [StudentController::class, 'contacts']);
        Route::post('student/whitelist-contacts', [StudentController::class, 'addContact']);
        Route::delete('student/whitelist-contacts/{id}', [StudentController::class, 'removeContact'])->whereNumber('id');

        Route::post('lessons/sessions/{id}/scan', [StudentController::class, 'scan'])->whereNumber('id');
        Route::post('lock/{id}/ack', [StudentController::class, 'ack'])->whereNumber('id');
        Route::post('lock/{id}/heartbeat', [StudentController::class, 'heartbeat'])->whereNumber('id');
        Route::post('lock/{id}/events', [StudentController::class, 'events'])->whereNumber('id');
        Route::get('lock/{id}/state', [StudentController::class, 'state'])->whereNumber('id');
        Route::post('lock/{id}/unlock-report', [StudentController::class, 'unlockReport'])->whereNumber('id');
        Route::post('lock/{id}/offline-code/verify', [StudentController::class, 'verifyOfflineCode'])->whereNumber('id');
    });

    // ---- O'qituvchi / admin: jonli dars va guruhlar ----
    Route::middleware('role:TEACHER,ADMIN')->group(function () {
        Route::get('teacher/lessons', [TeacherController::class, 'lessons']);
        Route::get('teacher/groups', [TeacherController::class, 'groups']);
        Route::get('teacher/groups/{id}', [TeacherController::class, 'group'])->whereNumber('id');
        Route::post('groups/{id}/syllabus-topics', [TeacherController::class, 'addTopic'])->whereNumber('id');
        Route::patch('groups/{id}/syllabus-topics/{topicId}', [TeacherController::class, 'topicStatus'])->whereNumber(['id', 'topicId']);
        Route::post('grades', [TeacherController::class, 'addGrade']);
        Route::post('groups/{id}/homeworks', [TeacherController::class, 'addHomework'])->whereNumber('id');
        Route::post('homework-submissions/{id}/grade', [TeacherController::class, 'gradeSubmission'])->whereNumber('id');
        Route::get('lessons/{id}', [TeacherController::class, 'lesson'])->whereNumber('id');
        Route::post('lessons/{id}/capture-nonce', [TeacherController::class, 'captureNonce'])->whereNumber('id');
        Route::post('lessons/{id}/sessions/start', [TeacherController::class, 'start'])->whereNumber('id');
        Route::put('lessons/{id}/attendance', [TeacherController::class, 'attendance'])->whereNumber('id');
        Route::get('lessons/sessions/{id}', [TeacherController::class, 'monitor'])->whereNumber('id');
        Route::get('lessons/sessions/{id}/qr', [TeacherController::class, 'qr'])->whereNumber('id');
        Route::post('lessons/sessions/{id}/end', [TeacherController::class, 'end'])->whereNumber('id');
        Route::post('lessons/sessions/{id}/override', [TeacherController::class, 'overrideSession'])->whereNumber('id');
        Route::post('lock/{id}/override', [TeacherController::class, 'overrideLock'])->whereNumber('id');
    });
    Route::get('lock/{id}/offline-code', [TeacherController::class, 'offlineCode'])->whereNumber('id')->middleware('role:TEACHER,PARENT,ADMIN');

    // ---- Ota-ona ----
    Route::middleware('role:PARENT')->prefix('parent')->group(function () {
        Route::get('children', [ParentController::class, 'children']);
        Route::get('children/{id}/status', [ParentController::class, 'status'])->whereNumber('id');
        Route::get('children/{id}/attendance', [ParentController::class, 'attendance'])->whereNumber('id');
        Route::get('children/{id}/grades', [ParentController::class, 'grades'])->whereNumber('id');
        Route::get('children/{id}/homeworks', [ParentController::class, 'homeworks'])->whereNumber('id');
        Route::get('children/{id}/exams', [ParentController::class, 'exams'])->whereNumber('id');
        Route::get('children/{id}/contacts', [ParentController::class, 'contacts'])->whereNumber('id');
        Route::get('whitelist-requests', [ParentController::class, 'requests']);
        Route::post('whitelist-requests/{id}/approve', [ParentController::class, 'approve'])->whereNumber('id');
        Route::post('whitelist-requests/{id}/reject', [ParentController::class, 'reject'])->whereNumber('id');
    });

    // ---- Admin ----
    Route::middleware('role:ADMIN')->prefix('admin')->group(function () {
        Route::get('dashboard', [AdminController::class, 'dashboard']);
        Route::get('users', [AdminController::class, 'users']);
        Route::post('users', [AdminController::class, 'storeUser']);
        Route::post('users/{id}/toggle', [AdminController::class, 'toggleUser'])->whereNumber('id');
        Route::post('users/{id}/reset-password', [AdminController::class, 'resetPassword'])->whereNumber('id');
        Route::post('students/{id}/parents', [AdminController::class, 'linkParent'])->whereNumber('id');
        Route::get('catalog', [AdminController::class, 'catalog']);
        Route::post('subjects', [AdminController::class, 'storeSubject']);
        Route::post('rooms', [AdminController::class, 'storeRoom']);
        Route::get('groups', [AdminController::class, 'groups']);
        Route::post('groups', [AdminController::class, 'storeGroup']);
        Route::get('groups/{id}', [AdminController::class, 'group'])->whereNumber('id');
        Route::put('groups/{id}/students', [AdminController::class, 'syncStudents'])->whereNumber('id');
        Route::post('groups/{id}/slots', [AdminController::class, 'addSlot'])->whereNumber('id');
        Route::post('groups/{id}/generate', [AdminController::class, 'generateLessons'])->whereNumber('id');
        Route::get('exams', [AdminController::class, 'exams']);
        Route::post('exams', [AdminController::class, 'storeExam']);
        Route::get('devices', [AdminController::class, 'devices']);
        Route::get('audit-logs', [AdminController::class, 'auditLogs']);
    });
});
