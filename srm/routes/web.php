<?php

use App\Http\Controllers\Web\AdminController;
use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\BillingController;
use App\Http\Controllers\Web\CourseManageController;
use App\Http\Controllers\Web\SiteController;
use App\Http\Controllers\Web\StudentController;
use App\Http\Controllers\Web\ParentController;
use App\Http\Controllers\Web\SuperController;
use App\Http\Controllers\Web\TeacherController;
use Illuminate\Support\Facades\Route;

Route::get('/', [AuthController::class, 'root']);
Route::get('/login', [AuthController::class, 'show'])->name('login');
Route::post('/login', [AuthController::class, 'login']);
Route::get('/login/choose', [AuthController::class, 'choose']);
Route::post('/login/choose', [AuthController::class, 'chooseSubmit']);
Route::post('/switch-account', [AuthController::class, 'switchAccount'])->middleware('auth');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth');
Route::view('/unsupported', 'unsupported');

Route::middleware(['auth', 'role:SUPERADMIN'])->prefix('super')->group(function () {
    Route::get('/', [SuperController::class, 'index']);
    Route::get('teachers', [SuperController::class, 'teachers']);
    Route::post('teachers/{id}/approve', [SuperController::class, 'approveTeacher'])->whereNumber('id');
    Route::post('teachers/{id}/reject', [SuperController::class, 'rejectTeacher'])->whereNumber('id');
    Route::get('plans', [SuperController::class, 'plans']);
    Route::post('plans/{id}', [SuperController::class, 'updatePlan'])->whereNumber('id');
    Route::post('centers/{id}/pay', [SuperController::class, 'manualPay'])->whereNumber('id');
    Route::post('centers', [SuperController::class, 'store']);
    Route::get('centers/{id}', [SuperController::class, 'show'])->whereNumber('id');
    Route::post('centers/{id}', [SuperController::class, 'update'])->whereNumber('id');
    Route::post('centers/{id}/toggle', [SuperController::class, 'toggle'])->whereNumber('id');
    Route::post('centers/{id}/staff', [SuperController::class, 'addStaff'])->whereNumber('id');
    Route::post('centers/{id}/staff/{userId}/password', [SuperController::class, 'resetPassword'])->whereNumber(['id', 'userId']);
});

// Ommaviy sayt sahifalari (hamma ko'ra oladi)
Route::get('/kurslar', [SiteController::class, 'courses']);
Route::get('/kurslar/{id}', [SiteController::class, 'course'])->whereNumber('id');
Route::get('/yangiliklar', [SiteController::class, 'news']);
Route::get('/yangiliklar/{slug}', [SiteController::class, 'newsItem']);
Route::get('/tariflar', [SiteController::class, 'pricing']);
Route::get('/savollar', [SiteController::class, 'faq']);
Route::get('/{slug}', [SiteController::class, 'page'])->whereIn('slug', \App\Support\SiteContent::slugs());
Route::middleware('guest')->group(function () {
    Route::get('/oqituvchi-arizasi', [SiteController::class, 'teacherForm']);
    Route::post('/oqituvchi-arizasi', [SiteController::class, 'teacherApply'])->middleware('throttle:5,10');
});

// Ommaviy sotuv sayti (mehmonlar): '/' AuthController::root, ro'yxatdan o'tish
Route::middleware('guest')->group(function () {
    Route::get('/register', [SiteController::class, 'register']);
    Route::post('/register', [SiteController::class, 'store'])->middleware('throttle:5,10');
});

// Obuna: muddati tugagan markazning direktori/admini ham kira oladi (ALLOW_EXPIRED)
Route::middleware(['auth', 'role:ADMIN,ALLOW_EXPIRED'])->prefix('admin/billing')->group(function () {
    Route::get('/', [BillingController::class, 'index']);
    Route::post('checkout', [BillingController::class, 'checkout']);
    Route::get('pay/{id}', [BillingController::class, 'pay'])->whereNumber('id');
    Route::post('pay/{id}/confirm', [BillingController::class, 'confirm'])->whereNumber('id');
    Route::post('pay/{id}/cancel', [BillingController::class, 'cancel'])->whereNumber('id');
});

Route::middleware(['auth', 'role:ADMIN'])->prefix('admin')->group(function () {
    Route::get('/', [AdminController::class, 'dashboard']);
    Route::get('users', [AdminController::class, 'users']);
    Route::post('users', [AdminController::class, 'storeUser']);
    Route::post('users/{id}/toggle', [AdminController::class, 'toggleUser'])->whereNumber('id');
    Route::post('users/{id}/password', [AdminController::class, 'resetPassword'])->whereNumber('id');
    Route::get('students/{id}', [AdminController::class, 'studentProfile'])->whereNumber('id');
    Route::get('students/{id}/exams/{examId}', [AdminController::class, 'studentExam'])->whereNumber(['id', 'examId']);
    Route::post('students/{id}/parent', [AdminController::class, 'linkParent'])->whereNumber('id');
    Route::get('catalog', [AdminController::class, 'catalog']);
    Route::post('subjects', [AdminController::class, 'storeSubject']);
    Route::post('rooms', [AdminController::class, 'storeRoom']);
    Route::get('groups', [AdminController::class, 'groups']);
    Route::post('groups', [AdminController::class, 'storeGroup']);
    Route::get('groups/{id}', [AdminController::class, 'group'])->whereNumber('id');
    Route::post('groups/{id}/students', [AdminController::class, 'syncStudents'])->whereNumber('id');
    Route::post('groups/{id}', [AdminController::class, 'updateGroup'])->whereNumber('id');
    Route::post('groups/{id}/slots', [AdminController::class, 'addSlot'])->whereNumber('id');
    Route::post('groups/{id}/slots/{slot}/delete', [AdminController::class, 'deleteSlot'])->whereNumber(['id', 'slot']);
    Route::post('groups/{id}/lessons/{lesson}/cancel', [AdminController::class, 'cancelLesson'])->whereNumber(['id', 'lesson']);
    Route::post('groups/{id}/generate', [AdminController::class, 'generate'])->whereNumber('id');
    Route::get('schedule', [AdminController::class, 'schedule']);
    Route::get('schedule/rooms/{id}', [AdminController::class, 'room'])->whereNumber('id');
    Route::get('exams', [AdminController::class, 'exams']);
    Route::post('exams', [AdminController::class, 'storeExam']);
    Route::get('devices', [AdminController::class, 'devices']);
});

// Kurslar boshqaruvi: markaz admini/direktori (markaz kurslari) va o'qituvchilar (o'z kurslari; mustaqil o'qituvchi ham)
Route::middleware(['auth', 'role:ADMIN,TEACHER'])->prefix('manage')->group(function () {
    Route::get('courses', [CourseManageController::class, 'index']);
    Route::post('courses', [CourseManageController::class, 'store']);
    Route::get('courses/{id}', [CourseManageController::class, 'show'])->whereNumber('id');
    Route::post('courses/{id}', [CourseManageController::class, 'update'])->whereNumber('id');
    Route::post('courses/{id}/status', [CourseManageController::class, 'status'])->whereNumber('id');
    Route::post('courses/{id}/delete', [CourseManageController::class, 'destroy'])->whereNumber('id');
    Route::post('courses/{id}/lessons', [CourseManageController::class, 'addLesson'])->whereNumber('id');
    Route::post('courses/{id}/placement', [CourseManageController::class, 'importPlacement'])->whereNumber('id');
    Route::post('courses/{id}/placement/{q}/delete', [CourseManageController::class, 'deletePlacement'])->whereNumber(['id', 'q']);
    Route::get('lessons/{lid}', [CourseManageController::class, 'lesson'])->whereNumber('lid');
    Route::post('lessons/{lid}', [CourseManageController::class, 'updateLesson'])->whereNumber('lid');
    Route::post('lessons/{lid}/delete', [CourseManageController::class, 'deleteLesson'])->whereNumber('lid');
    Route::post('lessons/{lid}/move', [CourseManageController::class, 'moveLesson'])->whereNumber('lid');
    Route::post('lessons/{lid}/tasks', [CourseManageController::class, 'addTask'])->whereNumber('lid');
    Route::post('lessons/{lid}/tasks/import', [CourseManageController::class, 'importTasks'])->whereNumber('lid');
    Route::post('lessons/{lid}/tasks/{task}/delete', [CourseManageController::class, 'deleteTask'])->whereNumber(['lid', 'task']);
});

// Admin ham o'qituvchi sahifalarini ko'ra oladi (resource-guard Access::teacherGroup ichida)
Route::middleware(['auth', 'role:TEACHER,ADMIN'])->prefix('teacher')->group(function () {
    Route::get('/', [TeacherController::class, 'today']);
    Route::get('lessons/{lesson}/start', [TeacherController::class, 'start'])->whereNumber('lesson');
    Route::get('sessions/{session}', [TeacherController::class, 'session'])->whereNumber('session');
    Route::get('exams', [TeacherController::class, 'exams']);
    Route::post('exams', [TeacherController::class, 'addExam']);
    Route::get('exams/{id}', [TeacherController::class, 'exam'])->whereNumber('id');
    Route::post('exams/{id}/import', [TeacherController::class, 'importQuestions'])->whereNumber('id');
    Route::post('exams/{id}/questions', [TeacherController::class, 'addQuestion'])->whereNumber('id');
    Route::post('exams/{id}/questions/{q}/delete', [TeacherController::class, 'deleteQuestion'])->whereNumber(['id', 'q']);
    Route::get('groups', [TeacherController::class, 'groups']);
    Route::get('groups/{id}', [TeacherController::class, 'group'])->whereNumber('id');
    Route::get('students/{id}', [TeacherController::class, 'studentProfile'])->whereNumber('id');
    Route::get('students/{id}/exams/{examId}', [TeacherController::class, 'studentExam'])->whereNumber(['id', 'examId']);
    Route::get('chat', [TeacherController::class, 'chats']);
    Route::get('groups/{id}/chat', [TeacherController::class, 'chat'])->whereNumber('id');
    Route::post('groups/{id}/topics', [TeacherController::class, 'addTopic'])->whereNumber('id');
    Route::post('groups/{id}/topics/{topic}/status', [TeacherController::class, 'topicStatus'])->whereNumber(['id', 'topic']);
    Route::post('groups/{id}/grades', [TeacherController::class, 'addGrade'])->whereNumber('id');
    Route::post('groups/{id}/homeworks', [TeacherController::class, 'addHomework'])->whereNumber('id');
    Route::post('groups/{id}/submissions/{submission}/grade', [TeacherController::class, 'gradeSubmission'])->whereNumber(['id', 'submission']);
});

Route::middleware(['auth', 'role:STUDENT'])->prefix('student')->group(function () {
    Route::get('/', [StudentController::class, 'home']);
    Route::get('schedule', [StudentController::class, 'schedule']);
    Route::get('grades', [StudentController::class, 'grades']);
    Route::get('homework', [StudentController::class, 'homework']);
    Route::post('homework/{id}', [StudentController::class, 'submitHomework'])->whereNumber('id');
    Route::get('profile', [StudentController::class, 'profile']);
    Route::post('profile/password', [StudentController::class, 'password']);
    Route::get('exams', [StudentController::class, 'exams']);
    Route::get('exams/{id}', [StudentController::class, 'exam'])->whereNumber('id');
    Route::post('exams/{id}/answer', [StudentController::class, 'answer'])->whereNumber('id');
    Route::post('exams/{id}/submit', [StudentController::class, 'submit'])->whereNumber('id');
    Route::get('chat', [StudentController::class, 'chats']);
    Route::get('groups/{id}/chat', [StudentController::class, 'chat'])->whereNumber('id');
});

Route::middleware(['auth', 'role:PARENT'])->prefix('parent')->group(function () {
    Route::get('/', [ParentController::class, 'index']);
    Route::get('children/{id}', [ParentController::class, 'child'])->whereNumber('id');
    Route::get('children/{id}/exams/{examId}', [ParentController::class, 'childExam'])->whereNumber(['id', 'examId']);
    Route::get('children/{id}/status.json', [ParentController::class, 'statusJson'])->whereNumber('id');
    Route::get('requests', [ParentController::class, 'requests']);
    Route::post('requests/{id}/{action}', [ParentController::class, 'decide'])->whereNumber('id');
});
