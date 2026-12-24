<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\DraftController;
use App\Http\Controllers\ErpController;
use App\Http\Controllers\FindingController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LookupController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PwaController;
use App\Http\Controllers\QualityController;
use App\Http\Controllers\SetupController;
use App\Http\Controllers\SubmissionAdminController;
use App\Http\Controllers\SubmissionController;
use Illuminate\Support\Facades\Route;

Route::get('/brand/logo', [BrandController::class, 'logo'])->name('brand.logo');
Route::get('/brand/favicon', [BrandController::class, 'favicon'])->name('brand.favicon');
Route::get('/manifest.webmanifest', [PwaController::class, 'manifest'])->name('pwa.manifest');
Route::get('/sw.js', [PwaController::class, 'worker'])->name('pwa.worker');
Route::get('/offline', [PwaController::class, 'offline'])->name('pwa.offline');
Route::get('/pwa/icon-{size}.png', [PwaController::class, 'icon'])->whereIn('size', [192, 512])->name('pwa.icon');
Route::post('/locale', [AuthController::class, 'locale'])->name('locale');
Route::post('/theme', [AuthController::class, 'theme'])->name('theme');

// First run: no company pack installed yet.
Route::get('/setup', [SetupController::class, 'show'])->name('setup');
Route::post('/setup', [SetupController::class, 'install'])->name('setup.install');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.store');
    Route::get('/auth/microsoft', [AuthController::class, 'redirectToMicrosoft'])->name('auth.microsoft');
    Route::get('/auth/microsoft/callback', [AuthController::class, 'microsoftCallback']);
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/', [HomeController::class, 'home'])->name('home');

    // Inspections. Who may do what is decided by SubmissionPolicy; the role middleware only keeps
    // the obviously wrong roles out early. Reviewers never reach a route that changes anything.
    Route::get('/inspections', [SubmissionController::class, 'index'])->name('submissions.index');
    Route::get('/inspections/export.xlsx', [SubmissionController::class, 'excel'])->middleware('role:reviewer,admin')->name('submissions.excel');

    Route::middleware('role:submitter,admin')->group(function () {
        Route::get('/inspections/new', [SubmissionController::class, 'choose'])->name('submissions.new');
        Route::get('/inspections/new/{form}', [SubmissionController::class, 'create'])->name('submissions.create');
        Route::post('/inspections/new/{form}', [SubmissionController::class, 'store'])->name('submissions.store');
        Route::post('/inspections/new/{form}/draft', [DraftController::class, 'store'])->name('drafts.store');
        Route::get('/inspections/{submission}/edit', [SubmissionController::class, 'edit'])->name('submissions.edit');
        Route::put('/inspections/{submission}', [SubmissionController::class, 'update'])->name('submissions.update');
        Route::put('/inspections/{submission}/draft', [DraftController::class, 'update'])->name('drafts.update');
        Route::post('/inspections/{submission}/photos', [AttachmentController::class, 'store'])->name('photos.store');
        Route::post('/inspections/{submission}/next', [SubmissionController::class, 'next'])->name('submissions.next');

        // My profile: the saved signature (drawn or uploaded once, used with one tap).
        Route::get('/profile', [ProfileController::class, 'show'])->name('profile');
        Route::get('/profile/signature', [ProfileController::class, 'image'])->name('profile.signature');
        Route::post('/profile/signature', [ProfileController::class, 'store'])->name('profile.signature.store');
        Route::delete('/profile/signature', [ProfileController::class, 'destroy'])->name('profile.signature.destroy');

        // Options of a dropdown field (ERP list + values people added) and adding one.
        Route::get('/lookups/{list}', [LookupController::class, 'index'])->middleware('throttle:120,1')->name('lookups.index');
        Route::post('/lookups/{list}', [LookupController::class, 'store'])->middleware('throttle:30,1')->name('lookups.store');

        // Look a document number up in the ERP (read-only) to fill in the form.
        Route::get('/erp/document', [ErpController::class, 'document'])->middleware('throttle:40,1')->name('erp.document');
    });

    Route::get('/inspections/{submission}', [SubmissionController::class, 'show'])->withTrashed()->name('submissions.show');
    Route::get('/inspections/{submission}/revisions/{number}', [SubmissionController::class, 'revision'])->withTrashed()->whereNumber('number')->name('submissions.revision');
    Route::get('/inspections/{submission}/pdf', [SubmissionController::class, 'pdf'])->withTrashed()->name('submissions.pdf');
    Route::get('/attachments/{attachment}', [AttachmentController::class, 'show'])->name('attachments.show');

    // Checker statistics: reviewers and admins read them.
    Route::middleware('role:reviewer,admin')->group(function () {
        Route::get('/quality', [QualityController::class, 'index'])->name('quality.index');
        Route::get('/quality/export.xlsx', [QualityController::class, 'excel'])->name('quality.excel');
    });

    Route::middleware('role:admin')->group(function () {
        Route::post('/inspections/{submission}/findings', [FindingController::class, 'store'])->name('findings.store');
        Route::post('/inspections/{submission}/findings/{finding}/void', [FindingController::class, 'void'])->name('findings.void');
        Route::post('/inspections/{submission}/lock', [SubmissionAdminController::class, 'lock'])->name('submissions.lock');
        Route::post('/inspections/{submission}/unlock', [SubmissionAdminController::class, 'unlock'])->name('submissions.unlock');
        Route::delete('/inspections/{submission}', [SubmissionAdminController::class, 'destroy'])->name('submissions.destroy');
        Route::post('/inspections/{reference}/restore', [SubmissionAdminController::class, 'restore'])->name('submissions.restore');
        Route::delete('/attachments/{attachment}', [AttachmentController::class, 'destroy'])->name('attachments.destroy');
    });

    // Administration: admins only.
    Route::prefix('admin')->name('admin.')->middleware('role:admin')->group(function () {
        Route::get('/', [Admin\DashboardController::class, 'index'])->name('dashboard');
        Route::get('/audit', [Admin\AuditController::class, 'index'])->name('audit');

        Route::get('/users', [Admin\UserController::class, 'index'])->name('users.index');
        Route::get('/users/import', [Admin\ImportController::class, 'show'])->name('import');
        Route::post('/users/import', [Admin\ImportController::class, 'upload'])->name('import.upload');
        Route::post('/users/import/apply', [Admin\ImportController::class, 'apply'])->name('import.apply');
        Route::get('/users/import/template', [Admin\ImportController::class, 'template'])->name('import.template');
        Route::get('/users/create', [Admin\UserController::class, 'create'])->name('users.create');
        Route::post('/users', [Admin\UserController::class, 'store'])->name('users.store');
        Route::get('/users/{user}/edit', [Admin\UserController::class, 'edit'])->name('users.edit');
        Route::put('/users/{user}', [Admin\UserController::class, 'update'])->name('users.update');

        Route::get('/forms', [Admin\FormController::class, 'index'])->name('forms.index');
        Route::get('/forms/create', [Admin\FormBuilderController::class, 'create'])->name('forms.create');
        Route::post('/forms', [Admin\FormBuilderController::class, 'store'])->name('forms.store');
        Route::get('/forms/{form}', [Admin\FormController::class, 'show'])->name('forms.show');
        Route::get('/forms/{form}/builder', [Admin\FormBuilderController::class, 'edit'])->name('forms.builder');
        Route::put('/forms/{form}/draft', [Admin\FormBuilderController::class, 'save'])->name('forms.draft');
        Route::delete('/forms/{form}/draft', [Admin\FormBuilderController::class, 'discard'])->name('forms.discard');
        Route::post('/forms/{form}/preview', [Admin\FormBuilderController::class, 'preview'])->name('forms.preview');
        Route::post('/forms/{form}/publish', [Admin\FormBuilderController::class, 'publish'])->name('forms.publish');
        Route::post('/forms/{form}/toggle', [Admin\FormController::class, 'toggle'])->name('forms.toggle');
        Route::get('/forms/{form}/download', [Admin\FormController::class, 'download'])->name('forms.download');
        Route::post('/forms/{form}/upload', [Admin\FormController::class, 'upload'])->name('forms.upload');

        Route::get('/suggestions', [Admin\SuggestionController::class, 'index'])->name('suggestions.index');
        Route::delete('/suggestions/{suggestion}', [Admin\SuggestionController::class, 'destroy'])->name('suggestions.destroy');

        Route::get('/sites', [Admin\SiteController::class, 'index'])->name('sites.index');
        Route::post('/sites', [Admin\SiteController::class, 'store'])->name('sites.store');
        Route::put('/sites/{site}', [Admin\SiteController::class, 'update'])->name('sites.update');

        Route::get('/finding-categories', [Admin\FindingCategoryController::class, 'index'])->name('finding-categories.index');
        Route::post('/finding-categories', [Admin\FindingCategoryController::class, 'store'])->name('finding-categories.store');
        Route::put('/finding-categories/{category}', [Admin\FindingCategoryController::class, 'update'])->name('finding-categories.update');

        Route::get('/departments', [Admin\DepartmentController::class, 'index'])->name('departments.index');
        Route::post('/departments', [Admin\DepartmentController::class, 'store'])->name('departments.store');
        Route::put('/departments/{department}', [Admin\DepartmentController::class, 'update'])->name('departments.update');
        Route::delete('/departments/{department}', [Admin\DepartmentController::class, 'destroy'])->name('departments.destroy');

        Route::get('/settings', [Admin\SettingsController::class, 'index'])->name('settings');
        Route::post('/settings/logo', [Admin\SettingsController::class, 'logo'])->name('settings.logo');
        Route::delete('/settings/logo', [Admin\SettingsController::class, 'logoRemove'])->name('settings.logo.remove');
        Route::post('/settings/favicon', [Admin\SettingsController::class, 'favicon'])->name('settings.favicon');
        Route::delete('/settings/favicon', [Admin\SettingsController::class, 'faviconRemove'])->name('settings.favicon.remove');
        Route::post('/settings/mail', [Admin\SettingsController::class, 'mailToggle'])->name('settings.mail');
        Route::post('/settings/mail/test', [Admin\SettingsController::class, 'mailTest'])->name('settings.mail.test');
        Route::post('/settings/pack', [Admin\SettingsController::class, 'packUpload'])->name('settings.pack');

        Route::get('/entra', [Admin\EntraController::class, 'pending'])->name('entra.pending');
        Route::post('/entra/approve', [Admin\EntraController::class, 'approve'])->name('entra.approve');
        Route::post('/entra/ignore', [Admin\EntraController::class, 'ignore'])->name('entra.ignore');
        Route::post('/entra/{candidate}/restore', [Admin\EntraController::class, 'restore'])->name('entra.restore');
        Route::post('/entra/settings', [Admin\EntraController::class, 'settings'])->name('entra.settings');
        Route::post('/entra/run', [Admin\EntraController::class, 'run'])->name('entra.run');
    });
});
