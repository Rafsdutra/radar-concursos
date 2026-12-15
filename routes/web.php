<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\DocumentController;
use App\Http\Controllers\Admin\DuplicateController;
use App\Http\Controllers\Admin\InterestCriteriaController;
use App\Http\Controllers\Admin\ReviewController;
use App\Http\Controllers\Admin\SourceController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\ConcursoController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FilterProfileController;
use App\Http\Controllers\MunicipioSearchController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Controllers\TrackingController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::middleware(['auth', 'throttle:web'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::get('/concursos', [ConcursoController::class, 'index'])->name('concursos.index');
    Route::get('/concursos/{concurso}', [ConcursoController::class, 'show'])->name('concursos.show');
    Route::patch('/concursos/{concurso}/tracking', [TrackingController::class, 'update'])->name('concursos.tracking');

    Route::get('/filtros', [FilterProfileController::class, 'index'])->name('filter-profiles.index');
    Route::post('/filtros', [FilterProfileController::class, 'store'])->name('filter-profiles.store');
    Route::post('/filtros/preview', [FilterProfileController::class, 'preview'])->name('filter-profiles.preview');
    Route::put('/filtros/{profile}', [FilterProfileController::class, 'update'])->name('filter-profiles.update');
    Route::delete('/filtros/{profile}', [FilterProfileController::class, 'destroy'])->name('filter-profiles.destroy');

    Route::get('/municipios', MunicipioSearchController::class)->name('municipios.search');

    Route::get('/calendario', [CalendarController::class, 'index'])->name('calendar.index');
    Route::get('/concursos/{concurso}/agenda.ics', [CalendarController::class, 'ics'])->name('concursos.ics');

    Route::get('/notificacoes', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notificacoes/{id}/abrir', [NotificationController::class, 'open'])->whereUuid('id')->name('notifications.open');
    Route::post('/notificacoes/lidas', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::put('/notificacoes/preferencias', [NotificationController::class, 'updateSettings'])->name('notifications.settings');
    Route::post('/push/subscriptions', [PushSubscriptionController::class, 'store'])->name('push.subscribe');
    Route::delete('/push/subscriptions', [PushSubscriptionController::class, 'destroy'])->name('push.unsubscribe');
    Route::post('/push/teste', [PushSubscriptionController::class, 'test'])->middleware('throttle:5,1')->name('push.test');

    Route::get('/settings/security', SecurityController::class)->name('settings.security');

    Route::prefix('admin')->name('admin.')->middleware('admin')->group(function () {
        Route::get('/sources', [SourceController::class, 'index'])->name('sources.index');
        Route::get('/sources/{source}', [SourceController::class, 'show'])->name('sources.show');
        Route::post('/sources/{source}/run', [SourceController::class, 'run'])->name('sources.run');
        Route::patch('/sources/{source}/toggle', [SourceController::class, 'toggle'])->name('sources.toggle');

        Route::get('/criterios', [InterestCriteriaController::class, 'edit'])->name('criteria.edit');
        Route::put('/criterios', [InterestCriteriaController::class, 'update'])->name('criteria.update');

        Route::get('/revisao', [ReviewController::class, 'index'])->name('review.index');
        Route::post('/revisao', [ReviewController::class, 'store'])->middleware('throttle:10,1')->name('review.store');
        Route::get('/revisao/{concurso}', [ReviewController::class, 'show'])->name('review.show');
        Route::put('/revisao/{concurso}', [ReviewController::class, 'update'])->name('review.update');
        Route::post('/sugestoes/{suggestion}/aplicar', [ReviewController::class, 'applySuggestion'])->name('suggestions.apply');
        Route::post('/sugestoes/{suggestion}/descartar', [ReviewController::class, 'rejectSuggestion'])->name('suggestions.reject');
        Route::patch('/ia', [ReviewController::class, 'toggleLlm'])->name('llm.toggle');

        Route::get('/duplicados', [DuplicateController::class, 'index'])->name('duplicates.index');
        Route::post('/duplicados/juntar', [DuplicateController::class, 'merge'])->middleware('throttle:30,1')->name('duplicates.merge');
        Route::post('/duplicados/descartar', [DuplicateController::class, 'dismiss'])->name('duplicates.dismiss');
        Route::post('/documentos/{document}/reprocessar', [DocumentController::class, 'reprocess'])->middleware('throttle:10,1')->name('documents.reprocess');
    });
});
