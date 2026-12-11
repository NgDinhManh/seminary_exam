<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\BankBackupController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentImportController;
use App\Http\Controllers\DocumentImportDeletionController;
use App\Http\Controllers\ExamAttemptController;
use App\Http\Controllers\ExamController;
use App\Http\Controllers\ExamDeletionController;
use App\Http\Controllers\ExamExportController;
use App\Http\Controllers\ExamManagementController;
use App\Http\Controllers\ExamTemplateController;
use App\Http\Controllers\QuestionController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\SystemResetController;
use App\Http\Controllers\TopicController;
use App\Http\Middleware\LocalInstall;
use Illuminate\Support\Facades\Route;

Route::middleware([LocalInstall::class, 'guest'])->group(function (): void {
    Route::get('/login', [SessionController::class, 'create'])->name('login');
    Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:8,1');
    Route::get('/setup', [AccountController::class, 'setup'])->name('setup');
    Route::post('/setup', [AccountController::class, 'create'])->middleware('throttle:8,1');
    Route::get('/forgot-password', [AccountController::class, 'forgot'])->name('password.request');
    Route::post('/forgot-password', [AccountController::class, 'sendResetLink'])->middleware('throttle:6,1,password-link')->name('password.email');
    Route::get('/reset-password/{token}', [AccountController::class, 'resetForm'])->name('password.reset');
    Route::post('/reset-password', [AccountController::class, 'resetPassword'])->middleware('throttle:8,1,password-reset')->name('password.update');
});

Route::middleware([LocalInstall::class, 'auth'])->group(function (): void {
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');

    Route::get('/settings', [AccountController::class, 'show'])->name('settings.account');
    Route::patch('/settings/name', [AccountController::class, 'changeName'])->name('settings.name');
    Route::get('/settings/bank', [BankBackupController::class, 'show'])->name('settings.bank');
    Route::get('/settings/bank/download', [BankBackupController::class, 'download'])->name('settings.bank.download');
    Route::post('/settings/bank/preview', [BankBackupController::class, 'preview']);
    Route::post('/settings/bank/import', [BankBackupController::class, 'store']);
    Route::get('/settings/reset', [SystemResetController::class, 'show'])->name('settings.reset');
    Route::post('/settings/reset/code', [SystemResetController::class, 'sendCode'])->middleware('throttle:6,1,system-reset-code');
    Route::delete('/settings/reset', [SystemResetController::class, 'destroy'])->middleware('throttle:8,1,system-reset-apply');
    Route::middleware('throttle:8,1,account-settings')->group(function (): void {
        Route::post('/settings/mail-test', [AccountController::class, 'testMail']);
        Route::patch('/settings/password', [AccountController::class, 'changePassword']);
        Route::post('/settings/email', [AccountController::class, 'startEmailChange']);
        Route::patch('/settings/email', [AccountController::class, 'verifyEmailChange']);
    });

    Route::get('/topics', [TopicController::class, 'index'])->name('topics.index');
    Route::post('/topics', [TopicController::class, 'store'])->name('topics.store');
    Route::patch('/topics/{topic}', [TopicController::class, 'update'])->whereNumber('topic')->name('topics.update');

    Route::delete('/topics/{topic}', [TopicController::class, 'destroy'])->whereNumber('topic')->name('topics.destroy');
    Route::post('/topics/{topic}/move', [TopicController::class, 'move'])->whereNumber('topic')->name('topics.move');

    Route::get('/questions', [QuestionController::class, 'index'])->name('questions.index');
    Route::get('/questions/create', [QuestionController::class, 'create'])->name('questions.create');
    Route::post('/questions', [QuestionController::class, 'store'])->name('questions.store');
    Route::patch('/questions/status', [QuestionController::class, 'changeStatus'])->name('questions.status');
    Route::get('/questions/delete', [QuestionController::class, 'previewDeletion'])->name('questions.delete.preview');
    Route::delete('/questions/delete', [QuestionController::class, 'destroy'])->middleware('throttle:8,1')->name('questions.delete');
    Route::get('/questions/{question}/edit', [QuestionController::class, 'edit'])->whereNumber('question')->name('questions.edit');
    Route::put('/questions/{question}', [QuestionController::class, 'update'])->whereNumber('question')->name('questions.update');
    Route::get('/questions/{question}/correction', [QuestionController::class, 'correction'])->whereNumber('question')->name('questions.correction');
    Route::post('/questions/{question}/correction', [QuestionController::class, 'storeCorrection'])->whereNumber('question')->name('questions.correction.store');

    Route::get('/exams', [ExamController::class, 'index'])->name('exams.index');
    Route::get('/exams/create', [ExamController::class, 'create'])->name('exams.create');
    Route::post('/exams', [ExamController::class, 'store'])->name('exams.store');
    Route::get('/exam-templates', [ExamTemplateController::class, 'index'])->name('exam-templates.index');
    Route::post('/exam-templates', [ExamTemplateController::class, 'store'])->name('exam-templates.store');
    Route::patch('/exam-templates/{template}', [ExamTemplateController::class, 'update'])->whereNumber('template')->name('exam-templates.update');
    Route::delete('/exam-templates/{template}', [ExamTemplateController::class, 'destroy'])->whereNumber('template')->name('exam-templates.destroy');
    Route::get('/exams/{exam}', [ExamController::class, 'show'])->whereNumber('exam')->name('exams.show');
    Route::get('/exams/{exam}/questions', [ExamController::class, 'questions'])->whereNumber('exam')->name('exams.questions');
    Route::get('/exams/{exam}/edit', [ExamManagementController::class, 'edit'])->whereNumber('exam')->name('exams.edit');
    Route::patch('/exams/{exam}', [ExamManagementController::class, 'update'])->whereNumber('exam')->name('exams.update');
    Route::patch('/exams/{exam}/archive', [ExamManagementController::class, 'archive'])->whereNumber('exam')->name('exams.archive');
    Route::get('/exams/{exam}/deletion', [ExamDeletionController::class, 'preview'])->whereNumber('exam')->name('exams.deletion.preview');
    Route::delete('/exams/{exam}/deletion', [ExamDeletionController::class, 'destroy'])->whereNumber('exam')->middleware('throttle:8,1')->name('exams.deletion.destroy');
    Route::post('/exams/{exam}/exports', [ExamExportController::class, 'store'])->whereNumber('exam')->name('exams.exports.store');
    Route::get('/exams/{exam}/exports/{export}/{part}', [ExamExportController::class, 'download'])
        ->whereNumber(['exam', 'export'])->whereIn('part', ['exam', 'answer_key'])->name('exams.exports.download');
    Route::post('/exams/{exam}/retry', [ExamController::class, 'retry'])->whereNumber('exam')->name('exams.retry');
    Route::get('/exam-attempts/{attempt}', [ExamAttemptController::class, 'show'])->whereNumber('attempt')->name('exam-attempts.show');
    Route::patch('/exam-attempts/{attempt}/answer', [ExamAttemptController::class, 'answer'])->whereNumber('attempt')->name('exam-attempts.answer');
    Route::post('/exam-attempts/{attempt}/submit', [ExamAttemptController::class, 'submit'])->whereNumber('attempt')->name('exam-attempts.submit');
    Route::post('/exam-attempts/{attempt}/mistakes', [ExamAttemptController::class, 'mistakes'])->whereNumber('attempt')->name('exam-attempts.mistakes');

    Route::get('/imports', [DocumentImportController::class, 'index'])->name('imports.index');
    Route::post('/imports', [DocumentImportController::class, 'store'])->name('imports.store');
    Route::get('/imports/{document}', [DocumentImportController::class, 'show'])->whereNumber('document')->name('imports.show');
    Route::get('/imports/{document}/download', [DocumentImportController::class, 'download'])->whereNumber('document')->name('imports.download');
    Route::get('/imports/{document}/reread', [DocumentImportController::class, 'preview'])->whereNumber('document')->name('imports.reread.preview');
    Route::patch('/imports/{document}/reread', [DocumentImportController::class, 'reread'])->whereNumber('document')->name('imports.reread');
    Route::patch('/imports/{document}/archive', [DocumentImportController::class, 'archive'])->whereNumber('document')->name('imports.archive');
    Route::get('/imports/{document}/recall', [DocumentImportDeletionController::class, 'previewRecall'])->whereNumber('document')->name('imports.recall.preview');
    Route::delete('/imports/{document}/recall', [DocumentImportDeletionController::class, 'recall'])->whereNumber('document')->middleware('throttle:8,1')->name('imports.recall');
    Route::get('/imports/deletion', [DocumentImportDeletionController::class, 'preview'])->name('imports.deletion.preview');
    Route::delete('/imports/deletion', [DocumentImportDeletionController::class, 'destroy'])->middleware('throttle:8,1')->name('imports.deletion.destroy');
    Route::post('/imports/{document}/bulk', [DocumentImportController::class, 'bulk'])->whereNumber('document')->name('imports.bulk');
    Route::patch('/imports/{document}/items/{item}', [DocumentImportController::class, 'update'])->whereNumber(['document', 'item'])->name('imports.items.update');
});
