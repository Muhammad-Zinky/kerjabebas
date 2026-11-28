<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ContractController;
use App\Http\Controllers\EmailVerificationController;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\JobController;
use App\Http\Controllers\MilestoneController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProposalController;
use Illuminate\Support\Facades\Route;

Route::get('/', [JobController::class, 'index'])->name('home');
Route::get('/jobs', [JobController::class, 'index'])->name('jobs.index');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register']);

    Route::get('/auth/google/redirect', [GoogleAuthController::class, 'redirect'])
        ->name('auth.google.redirect');
    Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])
        ->name('auth.google.callback');
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])
        ->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'send'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    Route::middleware('verified')->group(function () {
        Route::get('/profile/edit', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');

        Route::get('/jobs/create', [JobController::class, 'create'])->name('jobs.create');
        Route::post('/jobs', [JobController::class, 'store'])->name('jobs.store');
        Route::get('/jobs/{job:slug}/edit', [JobController::class, 'edit'])->name('jobs.edit');
        Route::put('/jobs/{job:slug}', [JobController::class, 'update'])->name('jobs.update');
        Route::delete('/jobs/{job:slug}', [JobController::class, 'destroy'])->name('jobs.destroy');

        Route::post('/jobs/{job:slug}/proposals', [ProposalController::class, 'store'])
            ->middleware('throttle:proposals')
            ->name('proposals.store');
        Route::patch('/proposals/{proposal}/status', [ProposalController::class, 'updateStatus'])
            ->name('proposals.status');
        Route::post('/proposals/{proposal}/accept', [ProposalController::class, 'accept'])
            ->name('proposals.accept');

        Route::get('/contracts', [ContractController::class, 'index'])
            ->name('contracts.index');
        Route::get('/contracts/{contract}', [ContractController::class, 'show'])
            ->name('contracts.show');
        Route::get('/contracts/{contract}/invoice', [ContractController::class, 'invoice'])
            ->name('contracts.invoice');
        Route::patch('/contracts/{contract}/complete', [ContractController::class, 'complete'])
            ->name('contracts.complete');

        Route::post('/contracts/{contract}/milestones', [MilestoneController::class, 'store'])
            ->name('milestones.store');
        Route::patch('/contracts/{contract}/milestones/{milestone}/start', [MilestoneController::class, 'start'])
            ->name('milestones.start');
        Route::post('/contracts/{contract}/milestones/{milestone}/deliverable', [MilestoneController::class, 'submitDeliverable'])
            ->name('milestones.deliverable');
        Route::patch('/contracts/{contract}/milestones/{milestone}/review', [MilestoneController::class, 'review'])
            ->name('milestones.review');
        Route::post('/contracts/{contract}/milestones/{milestone}/payment-proof', [MilestoneController::class, 'uploadPaymentProof'])
            ->name('milestones.payment-proof');
        Route::get('/contracts/{contract}/milestones/{milestone}/payment-proof', [MilestoneController::class, 'viewPaymentProof'])
            ->name('milestones.payment-proof.view');
        Route::get('/contracts/{contract}/milestones/{milestone}/deliverable', [MilestoneController::class, 'viewDeliverable'])
            ->name('milestones.deliverable.view');
    });
});

Route::get('/jobs/{job:slug}', [JobController::class, 'show'])->name('jobs.show');
Route::get('/u/{username}', [ProfileController::class, 'show'])->name('profile.show');
