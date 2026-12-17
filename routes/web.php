<?php

use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    if (! auth()) {
        return Inertia::render('Welcome');
    }

    return to_route('dashboard');
})->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'dashboard'])->name('dashboard');

    Route::get('/admin-dashboard', [AdminDashboardController::class, 'dashboard'])
        ->middleware('check-role-access')
        ->name('admin-dashboard');

    Route::get('/users/search', [UserController::class, 'search'])->name('users.search');

    Route::patch('/tasks/{task}/complete', [TaskController::class, 'markAsCompleted'])->name('tasks.complete');

    Route::resource('/tasks', TaskController::class);

    Route::resource('/projects', ProjectController::class)->only(['index', 'show', 'store', 'update', 'destroy']);
    Route::put('/projects/{project}/milestones', [ProjectController::class, 'updateMilestones'])->name('projects.milestones.update');
    Route::patch('/projects/{project}/archive', [ProjectController::class, 'archive'])->name('projects.archive');
    Route::patch('/projects/{project}/unarchive', [ProjectController::class, 'unarchive'])->name('projects.unarchive');
    Route::post('/projects/{project}/members', [ProjectController::class, 'storeMember'])->name('projects.members.store');
    Route::delete('/projects/{project}/members/{user}', [ProjectController::class, 'destroyMember'])->name('projects.members.destroy');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
