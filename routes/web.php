<?php

use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\UserImportController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EnrollmentController;
use App\Http\Controllers\ForumController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\MaterialController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SectionController;
use App\Http\Controllers\WhiteboardController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Guests: login and password reset (FR-01, FR-02)
|--------------------------------------------------------------------------
*/
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);

    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->name('password.email')->middleware('throttle:6,1');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->name('password.update');
});

// Language switcher, for guests and users (FR-32).
Route::post('/locale/{locale}', LocaleController::class)->name('locale.switch');

/*
|--------------------------------------------------------------------------
| Signed-in users
|--------------------------------------------------------------------------
*/
Route::middleware('auth')->group(function () {
    Route::redirect('/', '/dashboard');
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/dashboard', DashboardController::class)->name('dashboard');                       // FR-28
    Route::get('/calendar/events', [CalendarController::class, 'events'])->name('calendar.events');  // FR-29

    // Profile (FR-04)
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'password'])->name('profile.password');
    Route::delete('/profile/avatar', [ProfileController::class, 'destroyAvatar'])->name('profile.avatar.destroy');

    // Notifications (FR-27)
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/{id}/open', [NotificationController::class, 'open'])->name('notifications.open');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.readAll');

    // Courses (FR-07, FR-09). /courses/create and /courses/join stay above /courses/{course}.
    Route::get('/courses', [CourseController::class, 'index'])->name('courses.index');
    Route::get('/courses/create', [CourseController::class, 'create'])->name('courses.create');
    Route::post('/courses', [CourseController::class, 'store'])->name('courses.store');
    Route::post('/courses/join', [EnrollmentController::class, 'join'])->name('courses.join')->middleware('throttle:10,1'); // FR-10
    Route::get('/courses/{course}', [CourseController::class, 'show'])->name('courses.show');
    Route::get('/courses/{course}/edit', [CourseController::class, 'edit'])->name('courses.edit');
    Route::put('/courses/{course}', [CourseController::class, 'update'])->name('courses.update');

    Route::prefix('/courses/{course}')->name('courses.')->scopeBindings()->group(function () {
        // Sections (FR-08)
        Route::post('/sections', [SectionController::class, 'store'])->name('sections.store');
        Route::put('/sections/{section}', [SectionController::class, 'update'])->name('sections.update');
        Route::post('/sections/{section}/move', [SectionController::class, 'move'])->name('sections.move');

        // Participants (FR-11)
        Route::get('/participants', [EnrollmentController::class, 'index'])->name('participants.index');
        Route::post('/participants', [EnrollmentController::class, 'store'])->name('participants.store');
        Route::delete('/participants/{user}', [EnrollmentController::class, 'destroy'])->name('participants.destroy')->withoutScopedBindings();

        // Materials (FR-12, FR-13)
        Route::get('/materials/{material}/file', [MaterialController::class, 'file'])->name('materials.file');

        // Announcements (FR-25) and forum (FR-26)
        Route::get('/announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
        Route::post('/announcements', [AnnouncementController::class, 'store'])->name('announcements.store');
        Route::delete('/announcements/{announcement}', [AnnouncementController::class, 'destroy'])->name('announcements.destroy');

        Route::get('/forum', [ForumController::class, 'index'])->name('forum.index');
        Route::post('/forum', [ForumController::class, 'store'])->name('forum.store');
        Route::get('/forum/{forumPost}', [ForumController::class, 'show'])->name('forum.show');
        Route::post('/forum/{forumPost}/replies', [ForumController::class, 'reply'])->name('forum.reply');
        Route::delete('/forum/{forumPost}', [ForumController::class, 'destroy'])->name('forum.destroy');

        // Whiteboard (FR-33 to FR-35)
        Route::get('/board', [WhiteboardController::class, 'show'])->name('board.show');
        Route::put('/board', [WhiteboardController::class, 'update'])->name('board.update');
        Route::post('/board/lock', [WhiteboardController::class, 'lock'])->name('board.lock');
        Route::post('/board/clear', [WhiteboardController::class, 'clear'])->name('board.clear');
    });
    Route::resource('courses.materials', MaterialController::class)->except('index')->scoped();

    // Class chat (FR-36 to FR-38)
    Route::prefix('/courses/{course}/chat')->name('courses.chat.')->controller(ChatController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/messages', 'messages')->name('messages');
        Route::post('/', 'store')->name('store')->middleware('throttle:chat');
        Route::post('/read', 'read')->name('read');
        Route::patch('/{chatMessage}', 'update')->name('update')->scopeBindings();
        Route::delete('/{chatMessage}', 'destroy')->name('destroy')->scopeBindings();
        Route::post('/{chatMessage}/pin', 'pin')->name('pin')->scopeBindings();
        Route::get('/{chatMessage}/file', 'file')->name('file')->scopeBindings();
    });

    // Assignments, quizzes and grades (FR-14 to FR-24, Member C)
    require __DIR__.'/assessments.php';

    /*
    |----------------------------------------------------------------------
    | Admin (FR-05, FR-06, FR-30, FR-31)
    |----------------------------------------------------------------------
    */
    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/users/import', [UserImportController::class, 'create'])->name('users.import');
        Route::post('/users/import', [UserImportController::class, 'store'])->name('users.import.store');
        Route::get('/users/import/template', [UserImportController::class, 'template'])->name('users.import.template');
        Route::post('/users/{user}/toggle-active', [UserController::class, 'toggleActive'])->name('users.toggle');
        Route::resource('users', UserController::class)->except(['show', 'destroy']);

        Route::get('/activity', [ActivityLogController::class, 'index'])->name('activity.index');

        Route::get('/settings', [SettingController::class, 'edit'])->name('settings.edit');
        Route::put('/settings', [SettingController::class, 'update'])->name('settings.update');
    });
});
