<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\EventReportController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\RefundController;
use App\Http\Controllers\Api\TicketController;
use App\Http\Controllers\Api\TicketTypeController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function () {
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:5,1');
    Route::post('register/verify-otp', [AuthController::class, 'verifyRegistrationOtp'])->middleware('throttle:10,1');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('login/verify-otp', [AuthController::class, 'verifyLoginOtp'])->middleware('throttle:10,1');
    Route::post('forgot-password', [AuthController::class, 'forgetPassword'])->middleware('throttle:5,1');
    Route::post('reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:5,1');

    Route::get('email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    Route::middleware('jwt.auth')->group(function () {
        Route::get('me', [AuthController::class, 'me']);
        Route::post('logout', [AuthController::class, 'logout']);
        Route::post('refresh', [AuthController::class, 'refreshToken']);
        Route::post('email/resend', [AuthController::class, 'resendVerification'])->middleware('throttle:3,1');
        Route::delete('account', [AuthController::class, 'deleteAccount']);
    });
});

// public
Route::get('categories', [CategoryController::class, 'index']);
Route::get('categories/{slug}', [CategoryController::class, 'show']);
Route::get('events', [EventController::class, 'index']);
Route::get('events/{slug}', [EventController::class, 'show']);
Route::get('events/{slug}/ticket-types', [TicketTypeController::class, 'indexAvailable']);

Route::middleware('jwt.auth')->group(function () {

    // customer
    Route::post('orders', [OrderController::class, 'store'])->middleware('throttle:20,1');
    Route::get('orders', [OrderController::class, 'index']);
    Route::get('orders/{order}', [OrderController::class, 'show']);
    Route::post('orders/{order}/cancel', [OrderController::class, 'cancel']);
    Route::get('orders/{order}/history', [OrderController::class, 'history']);
    Route::get('orders/{order}/tickets', [TicketController::class, 'byOrder']);
    Route::post('orders/{order}/checkout', [PaymentController::class, 'checkout'])->middleware('throttle:10,1');
    Route::post('payments/{payment}/refunds', [RefundController::class, 'store'])->middleware('throttle:10,1');
    Route::get('tickets', [TicketController::class, 'index']);
    Route::get('tickets/{ticket}', [TicketController::class, 'show']);

    // organizer
    Route::prefix('organizer')->group(function () {
        Route::get('events', [EventController::class, 'indexOwn']);
        Route::post('events', [EventController::class, 'store']);
        Route::patch('events/{event}', [EventController::class, 'update']);
        Route::post('events/{event}/submit', [EventController::class, 'submit']);
        Route::post('events/{event}/maintenance', [EventController::class, 'maintenance']);
        Route::post('events/{event}/resume', [EventController::class, 'resume']);

        Route::get('events/{event}/ticket-types', [TicketTypeController::class, 'indexOwn']);
        Route::post('events/{event}/ticket-types', [TicketTypeController::class, 'store']);
        Route::patch('ticket-types/{ticketType}', [TicketTypeController::class, 'update']);
        Route::post('ticket-types/{ticketType}/maintenance', [TicketTypeController::class, 'maintenance']);

        Route::post('tickets/validate', [TicketController::class, 'validateTicket'])->middleware('throttle:120,1');
    });

    Route::prefix('reports')->group(function () {
        Route::get('events/{event}', [EventReportController::class, 'show']);
        Route::get('events/{event}/stock-rejections', [EventReportController::class, 'stockRejectionsByEvent']);
        Route::get('ticket-types/{ticketType}/stock-rejections', [EventReportController::class, 'stockRejectionsByTicketType']);
    });

    // ---- admin
    Route::prefix('admin')->group(function () {
        Route::get('users/admins', [UserController::class, 'indexAdmin']);
        Route::get('users/organizers', [UserController::class, 'indexOrganizer']);
        Route::get('users/deleted', [UserController::class, 'findUserDelete']);
        Route::post('users/admins', [UserController::class, 'addAdmin']);
        Route::post('users/organizers', [UserController::class, 'addOrganizer']);
        Route::patch('users/admins/{user}', [UserController::class, 'updateAdmin']);
        Route::delete('users/{user}', [UserController::class, 'deleteAdmin']);
        Route::post('users/{user}/restore', [UserController::class, 'restoreUser'])->withTrashed();

        Route::post('categories', [CategoryController::class, 'store']);
        Route::patch('categories/{category}', [CategoryController::class, 'update']);
        Route::delete('categories/{category}', [CategoryController::class, 'destroy']);

        Route::get('events', [EventController::class, 'indexAdmin']);
        Route::get('events/pending-review', [EventController::class, 'pendingReview']);
        Route::post('events/{event}/approve', [EventController::class, 'approve']);
        Route::post('events/{event}/reject', [EventController::class, 'reject']);
        Route::delete('events/{event}', [EventController::class, 'destroy']);
        Route::post('events/{event}/restore', [EventController::class, 'restore'])->withTrashed();

        Route::post('ticket-types/{ticketType}/cancel', [TicketTypeController::class, 'cancel']);
        Route::get('orders', [OrderController::class, 'indexAdmin']);
    });
});
