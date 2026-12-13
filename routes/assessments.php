<?php

use App\Http\Controllers\AssignmentController;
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

// Submissions (FR-15)
Route::scopeBindings()->prefix('/courses/{course}/assignments/{assignment}')->name('courses.assignments.')->group(function () {
    Route::post('/submission', [SubmissionController::class, 'store'])->name('submit');
    Route::get('/submissions/{submission}/file', [SubmissionController::class, 'file'])->name('submissions.file');
});
