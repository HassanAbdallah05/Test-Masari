<?php

use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\AssistantController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CompanionController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\ToolsController;
use Illuminate\Support\Facades\Route;

// ── Public ───────────────────────────────────────────────────────────────
Route::get('/', [CatalogController::class, 'home'])->name('home');
Route::get('/majors', [CatalogController::class, 'majors'])->name('majors.index');
Route::get('/majors/{major}', [CatalogController::class, 'major'])->name('majors.show');
Route::get('/careers', [CatalogController::class, 'careers'])->name('careers.index');
Route::get('/careers/{career}', [CatalogController::class, 'career'])->name('careers.show');
Route::get('/scholarships', [CatalogController::class, 'scholarships'])->name('scholarships');
Route::get('/compare', [CatalogController::class, 'compare'])->name('compare');
Route::view('/about', 'about')->name('about');
Route::view('/data', 'data')->name('data');
Route::post('/assistant', [AssistantController::class, 'message'])->middleware('throttle:assistant')->name('assistant.message');
Route::post('/companion', [CompanionController::class, 'answer'])->middleware('throttle:companion')->name('companion.answer');
Route::put('/companion/name', [CompanionController::class, 'rename'])->middleware('auth')->name('companion.rename');
Route::put('/companion/pet', [CompanionController::class, 'pet'])->middleware('auth')->name('companion.pet');
Route::delete('/companion', [CompanionController::class, 'restart'])->name('companion.restart');
Route::post('/assistant/guide', [AssistantController::class, 'guide'])->middleware('throttle:assistant')->name('assistant.guide');
Route::delete('/assistant', [AssistantController::class, 'clear'])->name('assistant.clear');
Route::post('/locale/{locale}', [CatalogController::class, 'locale'])->whereIn('locale', ['en', 'ar'])->name('locale');

// ── Authentication ───────────────────────────────────────────────────────
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:auth');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:auth');
    Route::get('/forgot-password', [AuthController::class, 'showForgot'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendReset'])->middleware('throttle:auth')->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'showReset'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'reset'])->middleware('throttle:auth')->name('password.update');
    Route::get('/admin/login', [AuthController::class, 'showAdminLogin'])->name('admin.login');
    Route::post('/admin/login', [AuthController::class, 'adminLogin'])->middleware('throttle:auth');
});
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// ── Student workspace ────────────────────────────────────────────────────
Route::middleware(['auth', 'student'])->group(function () {
    Route::get('/grade', [StudentController::class, 'grade'])->name('grade');
    Route::post('/grade', [StudentController::class, 'storeGrade'])->name('grade.store');
    Route::get('/onboarding', [StudentController::class, 'onboarding'])->name('onboarding');
    Route::post('/onboarding', [StudentController::class, 'storeOnboarding'])->name('onboarding.store');
    Route::get('/onboarding/done', [StudentController::class, 'onboardingDone'])->name('onboarding.done');
    Route::get('/dashboard', [StudentController::class, 'dashboard'])->name('dashboard');
    Route::get('/profile', [StudentController::class, 'profile'])->name('profile');
    Route::put('/profile', [StudentController::class, 'updateProfile'])->name('profile.update');
    Route::get('/preferences', [StudentController::class, 'preferences'])->name('preferences');
    Route::put('/preferences', [StudentController::class, 'updatePreferences'])->name('preferences.update');
    Route::delete('/preferences', [StudentController::class, 'clearPreferences'])->name('preferences.clear');
    Route::put('/preferences/items/{item}', [StudentController::class, 'confirmPreference'])->name('preferences.confirm');
    Route::delete('/preferences/items/{item}', [StudentController::class, 'forgetPreference'])->name('preferences.forget');
    Route::get('/saved', [StudentController::class, 'saved'])->name('saved');
    Route::post('/majors/{major}/save', [StudentController::class, 'toggleSave'])->name('majors.save');
    Route::get('/settings', [StudentController::class, 'settings'])->name('settings');
    Route::put('/settings', [StudentController::class, 'updateSettings'])->name('settings.update');
    Route::put('/settings/password', [StudentController::class, 'updatePassword'])->name('settings.password');

    Route::get('/chat', [CompanionController::class, 'chat'])->name('chat');
    Route::get('/chat/{chat}', [CompanionController::class, 'open'])->name('chat.open');
    Route::delete('/chat/{chat}', [CompanionController::class, 'forget'])->name('chat.forget');
    Route::post('/chat/messages/{message}/report', [CompanionController::class, 'report'])->name('chat.report');

    Route::get('/calculator', [ToolsController::class, 'calculator'])->name('calculator');
    Route::post('/calculator', [ToolsController::class, 'calculate'])->name('calculator.run');
    Route::get('/calculator/results', [ToolsController::class, 'results'])->name('calculator.results');
    Route::delete('/calculator/results', [ToolsController::class, 'forgetResults'])->name('calculator.results.forget');
    Route::get('/questionnaire', [ToolsController::class, 'questionnaire'])->name('questionnaire');
    Route::get('/recommendations', [ToolsController::class, 'recommendations'])->name('recommendations');
    Route::delete('/recommendations/{recommendation}', [ToolsController::class, 'forgetRecommendation'])->name('recommendations.forget');
});

// ── Administration ───────────────────────────────────────────────────────
Route::prefix('admin')->name('admin.')->middleware('admin')->group(function () {
    Route::get('/', [AdminController::class, 'dashboard'])->name('dashboard');

    Route::get('/colleges', [AdminController::class, 'colleges'])->name('colleges');
    Route::post('/colleges', [AdminController::class, 'saveCollege'])->name('colleges.store');
    Route::put('/colleges/{college}', [AdminController::class, 'saveCollege'])->name('colleges.update');
    Route::delete('/colleges/{college}', [AdminController::class, 'deleteCollege'])->name('colleges.destroy');

    Route::get('/majors', [AdminController::class, 'majors'])->name('majors');
    Route::get('/majors/create', [AdminController::class, 'editMajor'])->name('majors.create');
    Route::post('/majors', [AdminController::class, 'saveMajor'])->name('majors.store');
    Route::get('/majors/{major:id}/edit', [AdminController::class, 'editMajor'])->name('majors.edit');
    Route::put('/majors/{major:id}', [AdminController::class, 'saveMajor'])->name('majors.update');
    Route::delete('/majors/{major:id}', [AdminController::class, 'deleteMajor'])->name('majors.destroy');

    Route::get('/careers', [AdminController::class, 'careers'])->name('careers');
    Route::get('/careers/create', [AdminController::class, 'editCareer'])->name('careers.create');
    Route::post('/careers', [AdminController::class, 'saveCareer'])->name('careers.store');
    Route::get('/careers/{career:id}/edit', [AdminController::class, 'editCareer'])->name('careers.edit');
    Route::put('/careers/{career:id}', [AdminController::class, 'saveCareer'])->name('careers.update');
    Route::delete('/careers/{career:id}', [AdminController::class, 'deleteCareer'])->name('careers.destroy');

    Route::get('/scholarships', [AdminController::class, 'scholarships'])->name('scholarships');
    Route::get('/scholarships/create', [AdminController::class, 'editScholarship'])->name('scholarships.create');
    Route::post('/scholarships', [AdminController::class, 'saveScholarship'])->name('scholarships.store');
    Route::get('/scholarships/{scholarship}/edit', [AdminController::class, 'editScholarship'])->name('scholarships.edit');
    Route::put('/scholarships/{scholarship}', [AdminController::class, 'saveScholarship'])->name('scholarships.update');
    Route::delete('/scholarships/{scholarship}', [AdminController::class, 'deleteScholarship'])->name('scholarships.destroy');

    Route::get('/reports', [AdminController::class, 'reports'])->name('reports');
    Route::put('/reports/{message}', [AdminController::class, 'reviewReport'])->name('reports.review');
    Route::get('/tags', [AdminController::class, 'tags'])->name('tags');
    Route::put('/tags/{tag}', [AdminController::class, 'reviewTag'])->name('tags.review');
    Route::put('/tag-links/{major:id}/{tag}', [AdminController::class, 'reviewLink'])->name('tags.link');
    Route::get('/riasec', [AdminController::class, 'riasec'])->name('riasec');
    Route::put('/riasec/{mapping}', [AdminController::class, 'reviewRiasec'])->name('riasec.review');

    Route::get('/updates', [AdminController::class, 'updates'])->name('updates');
    Route::get('/updates/{update}', [AdminController::class, 'showUpdate'])->name('updates.show');
    Route::put('/updates/{update}', [AdminController::class, 'reviewUpdate'])->name('updates.review');
});
