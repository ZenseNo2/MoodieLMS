<?php

use App\Http\Controllers\AssignmentController;
use App\Http\Controllers\GradebookController;
use App\Http\Controllers\GradingController;
use App\Http\Controllers\QuestionController;
use App\Http\Controllers\QuizAttemptController;
use App\Http\Controllers\QuizController;
use App\Http\Controllers\QuizGradingController;
use App\Http\Controllers\QuizQuestionController;
use App\Http\Controllers\SubmissionController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Assignments, quizzes and grades (FR-14 to FR-24, Member C)
|--------------------------------------------------------------------------
| Loaded inside the `auth` group of routes/web.php, so every route here needs a signed-in user.
| Scoped bindings make /courses/1/assignments/9 a 404 when assignment 9 belongs to another course.
*/

Route::resource('courses.assignments', AssignmentController::class)->except('index')->scoped();

// Submissions (FR-15) and grading them (FR-16)
Route::scopeBindings()->prefix('/courses/{course}/assignments/{assignment}')->name('courses.assignments.')->group(function () {
    Route::post('/submission', [SubmissionController::class, 'store'])->name('submit');
    Route::get('/submissions/{submission}/file', [SubmissionController::class, 'file'])->name('submissions.file');

    Route::get('/submissions', [GradingController::class, 'index'])->name('submissions.index');
    Route::get('/submissions/download', [GradingController::class, 'download'])->name('submissions.download');   // above {submission}
    Route::get('/submissions/{submission}', [GradingController::class, 'show'])->name('submissions.show');
    Route::put('/submissions/{submission}/grade', [GradingController::class, 'update'])->name('submissions.grade');
});

// Question bank (FR-21)
Route::resource('courses.questions', QuestionController::class)->except('show')->scoped();
Route::post('/courses/{course}/questions/{question}/duplicate', [QuestionController::class, 'duplicate'])
    ->name('courses.questions.duplicate')->scopeBindings();

// Quizzes (FR-17) and their questions from the bank
Route::resource('courses.quizzes', QuizController::class)->except('index')->scoped();
Route::scopeBindings()->prefix('/courses/{course}/quizzes/{quiz}/questions')->name('courses.quizzes.questions.')
    ->controller(QuizQuestionController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::delete('/{question}', 'destroy')->name('destroy');
        Route::post('/{question}/move', 'move')->name('move');
    });

// Taking a quiz (FR-17, FR-18, FR-20)
Route::scopeBindings()->prefix('/courses/{course}/quizzes/{quiz}/attempts')->name('courses.quizzes.attempts.')
    ->controller(QuizAttemptController::class)->group(function () {
        Route::post('/', 'store')->name('store');
        Route::get('/preview', 'preview')->name('preview');
        Route::get('/{attempt}', 'show')->name('show');
        Route::post('/{attempt}', 'save')->name('save');
    });

// Lecturers grade short answers and essays (FR-19)
Route::scopeBindings()->prefix('/courses/{course}/quizzes/{quiz}/attempts')->name('courses.quizzes.attempts.')
    ->controller(QuizGradingController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('/{attempt}/grade', 'grade')->name('grade');
    });

// Grades (FR-22 to FR-24): lecturers see everyone and export, students see their own
Route::get('/courses/{course}/grades', [GradebookController::class, 'index'])->name('courses.grades.index');
Route::get('/courses/{course}/grades/export', [GradebookController::class, 'export'])->name('courses.grades.export');
