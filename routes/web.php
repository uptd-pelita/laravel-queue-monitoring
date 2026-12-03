<?php

use UptdPelita\QueueMonitor\Http\Controllers\ApiController;
use UptdPelita\QueueMonitor\Http\Controllers\AssetController;
use UptdPelita\QueueMonitor\Http\Controllers\AuditController;
use UptdPelita\QueueMonitor\Http\Controllers\BatchController;
use UptdPelita\QueueMonitor\Http\Controllers\DashboardController;
use UptdPelita\QueueMonitor\Http\Controllers\FailedJobController;
use UptdPelita\QueueMonitor\Http\Controllers\JobHistoryController;
use UptdPelita\QueueMonitor\Http\Controllers\MetricsController;
use UptdPelita\QueueMonitor\Http\Controllers\QueueController;
use UptdPelita\QueueMonitor\Http\Controllers\WorkerController;
use Illuminate\Support\Facades\Route;

$queueName = '[^/]+';
$throttle = 'throttle:'.config('queue-monitor.action_throttle', '60,1');

Route::get('/assets/{file}', AssetController::class)->where('file', 'queue-monitor\.(css|js)')->name('asset');

Route::get('/', DashboardController::class)->name('dashboard');
Route::get('/api/stats', ApiController::class)->name('api.stats');

Route::controller(QueueController::class)->prefix('queues/{connection}/{queue}')->name('queues.')
    ->where(['connection' => '[A-Za-z0-9_.\-]+', 'queue' => $queueName, 'state' => 'pending|delayed|reserved', 'job' => '[^/]+'])
    ->group(function () use ($throttle) {
        Route::get('/', 'show')->name('show');
        Route::get('/jobs/{state}/{job}', 'job')->name('job');
        Route::middleware($throttle)->group(function () {
            Route::delete('/jobs/{state}/{job}', 'destroyJob')->name('jobs.destroy');
            Route::post('/pause', 'pause')->name('pause');
            Route::post('/resume', 'resume')->name('resume');
            Route::post('/clear', 'clear')->name('clear');
        });
    });

Route::middleware($throttle)->controller(QueueController::class)->group(function () {
    Route::post('/pause-all', 'pauseAll')->name('pause-all');
    Route::post('/resume-all', 'resumeAll')->name('resume-all');
    Route::post('/restart-workers', 'restartWorkers')->name('restart-workers');
});

Route::controller(FailedJobController::class)->prefix('failed')->name('failed.')->group(function () use ($throttle) {
    Route::get('/', 'index')->name('index');
    Route::get('/export', 'export')->name('export');
    Route::get('/{id}', 'show')->name('show');
    Route::middleware($throttle)->group(function () {
        Route::post('/retry', 'retryMany')->name('retry-many');
        Route::post('/forget', 'forgetMany')->name('forget-many');
        Route::post('/flush', 'flush')->name('flush');
        Route::post('/{id}/retry', 'retry')->name('retry');
        Route::delete('/{id}', 'destroy')->name('destroy');
    });
});

Route::controller(JobHistoryController::class)->prefix('jobs')->name('jobs.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{id}', 'show')->whereNumber('id')->name('show');
});

Route::controller(BatchController::class)->prefix('batches')->name('batches.')->group(function () use ($throttle) {
    Route::get('/', 'index')->name('index');
    Route::get('/{id}', 'show')->name('show');
    Route::middleware($throttle)->group(function () {
        Route::post('/{id}/retry', 'retry')->name('retry');
        Route::post('/{id}/cancel', 'cancel')->name('cancel');
        Route::delete('/{id}', 'destroy')->name('destroy');
    });
});

Route::get('/metrics', MetricsController::class)->name('metrics');

Route::controller(WorkerController::class)->prefix('workers')->name('workers.')->group(function () use ($throttle) {
    Route::get('/', 'index')->name('index');
    Route::post('/{id}/stop', 'stop')->middleware($throttle)->name('stop');
    Route::delete('/offline', 'forgetOffline')->middleware($throttle)->name('forget-offline');
});

Route::get('/audit', AuditController::class)->name('audit');
