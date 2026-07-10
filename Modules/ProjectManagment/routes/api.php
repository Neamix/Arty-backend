<?php

use Illuminate\Support\Facades\Route;
use Modules\ProjectManagment\Http\Controllers\BoardController;
use Modules\ProjectManagment\Http\Controllers\CommentController;
use Modules\ProjectManagment\Http\Controllers\FieldController;
use Modules\ProjectManagment\Http\Controllers\FieldOptionController;
use Modules\ProjectManagment\Http\Controllers\FormController;
use Modules\ProjectManagment\Http\Controllers\LeadController;
use Modules\ProjectManagment\Http\Controllers\ProjectController;
use Modules\ProjectManagment\Http\Controllers\ProjectMemberController;

Route::middleware('workspace')->prefix('v1')->scopeBindings()->group(function () {
    Route::get('projects', [ProjectController::class, 'index'])->name('projects.index');
    Route::post('projects', [ProjectController::class, 'store'])->name('projects.store');

    Route::middleware('project.role:guest')->group(function () {
        Route::get('projects/{project}/sheet', [BoardController::class, 'sheet'])->name('projects.sheet.show');
        Route::get('projects/{project}/calendar', [BoardController::class, 'calendar'])->name('projects.calendar.show');

        Route::get('projects/{project}', [ProjectController::class, 'show'])->name('projects.show');
        Route::get('projects/{project}/members', [ProjectMemberController::class, 'index'])->name('projects.members.index');
        Route::get('projects/{project}/form', [FormController::class, 'show'])->name('projects.form.show');
        Route::get('projects/{project}/leads', [LeadController::class, 'index'])->name('projects.leads.index');
        Route::get('projects/{project}/leads/{lead}', [LeadController::class, 'show'])->name('projects.leads.show');
        Route::get('projects/{project}/leads/{lead}/comments', [CommentController::class, 'index'])->name('projects.leads.comments.index');
        Route::get('projects/{project}/fields', [FieldController::class, 'index'])->name('projects.fields.index');
        Route::get('projects/{project}/fields/{field}', [FieldController::class, 'show'])->name('projects.fields.show');
        Route::get('projects/{project}/fields/{field}/options', [FieldOptionController::class, 'index'])->name('projects.fields.options.index');
        Route::get('projects/{project}/fields/{field}/options/{option}', [FieldOptionController::class, 'show'])->name('projects.fields.options.show');
    });

    Route::middleware('project.role:member')->group(function () {
        Route::post('projects/{project}/leads', [LeadController::class, 'store'])->name('projects.leads.store');
        Route::put('projects/{project}/leads/{lead}', [LeadController::class, 'update'])->name('projects.leads.update');
        Route::patch('projects/{project}/leads/{lead}', [LeadController::class, 'update'])->name('projects.leads.patch');
        Route::post('projects/{project}/leads/{lead}/comments', [CommentController::class, 'store'])->name('projects.leads.comments.store');
    });

    Route::middleware('project.role:admin')->group(function () {
        Route::put('projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
        Route::patch('projects/{project}', [ProjectController::class, 'update'])->name('projects.patch');
        Route::delete('projects/{project}', [ProjectController::class, 'destroy'])->name('projects.destroy');

        Route::post('projects/{project}/members', [ProjectMemberController::class, 'store'])->name('projects.members.store');
        Route::put('projects/{project}/members/{projectMember}', [ProjectMemberController::class, 'update'])->name('projects.members.update');
        Route::patch('projects/{project}/members/{projectMember}', [ProjectMemberController::class, 'update'])->name('projects.members.patch');
        Route::delete('projects/{project}/members/{projectMember}', [ProjectMemberController::class, 'destroy'])->name('projects.members.destroy');

        Route::put('projects/{project}/form', [FormController::class, 'upsert'])->name('projects.form.upsert');
        Route::patch('projects/{project}/form', [FormController::class, 'upsert'])->name('projects.form.patch');

        Route::delete('projects/{project}/leads/{lead}', [LeadController::class, 'destroy'])->name('projects.leads.destroy');

        Route::post('projects/{project}/fields', [FieldController::class, 'store'])->name('projects.fields.store');
        Route::put('projects/{project}/fields/{field}', [FieldController::class, 'update'])->name('projects.fields.update');
        Route::patch('projects/{project}/fields/{field}', [FieldController::class, 'update'])->name('projects.fields.patch');
        Route::delete('projects/{project}/fields/{field}', [FieldController::class, 'destroy'])->name('projects.fields.destroy');

        Route::post('projects/{project}/fields/{field}/options', [FieldOptionController::class, 'store'])->name('projects.fields.options.store');
        Route::put('projects/{project}/fields/{field}/options/{option}', [FieldOptionController::class, 'update'])->name('projects.fields.options.update');
        Route::patch('projects/{project}/fields/{field}/options/{option}', [FieldOptionController::class, 'update'])->name('projects.fields.options.patch');
        Route::delete('projects/{project}/fields/{field}/options/{option}', [FieldOptionController::class, 'destroy'])->name('projects.fields.options.destroy');
    });
});
