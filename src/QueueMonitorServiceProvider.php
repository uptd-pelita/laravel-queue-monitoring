<?php

namespace UptdPelita\QueueMonitor;

use UptdPelita\QueueMonitor\Console\CheckCommand;
use UptdPelita\QueueMonitor\Console\PruneCommand;
use UptdPelita\QueueMonitor\Http\Middleware\Authorize;
use UptdPelita\QueueMonitor\Inspectors\InspectorFactory;
use UptdPelita\QueueMonitor\Listeners\QueueEventSubscriber;
use UptdPelita\QueueMonitor\Repositories\FailedJobRepository;
use UptdPelita\QueueMonitor\Services\QueueRegistry;
use UptdPelita\QueueMonitor\Support\Format;
use UptdPelita\QueueMonitor\Support\Theme;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class QueueMonitorServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/queue-monitor.php', 'queue-monitor');

        $this->app->singleton(InspectorFactory::class, fn ($app) => new InspectorFactory($app['queue']));
        $this->app->singleton(QueueEventSubscriber::class);
        $this->app->scoped(QueueRegistry::class);
        $this->app->bind(FailedJobRepository::class, fn ($app) => new FailedJobRepository($app['queue.failer']));
        $this->app->scoped(Theme::class, fn () => new Theme((string) config('queue-monitor.theme', 'custom')));
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'queue-monitor');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        $this->registerGates();
        $this->registerRoutes();
        $this->registerViewData();

        Event::subscribe(QueueEventSubscriber::class);

        if ($this->app->runningInConsole()) {
            $this->commands([PruneCommand::class, CheckCommand::class]);
            $this->registerPublishing();
            $this->registerSchedule();
        }
    }

    protected function registerGates(): void
    {
        // Defined after the application has booted so the host's own definitions win.
        $this->app->booted(function () {
            if (! Gate::has('viewQueueMonitor')) {
                Gate::define('viewQueueMonitor', fn ($user = null) => $this->app->environment('local'));
            }

            if (! Gate::has('manageQueueMonitor')) {
                Gate::define('manageQueueMonitor', fn ($user = null) => Gate::forUser($user)->allows('viewQueueMonitor'));
            }
        });
    }

    protected function registerRoutes(): void
    {
        if (! config('queue-monitor.enabled', true) || $this->app->routesAreCached()) {
            return;
        }

        Route::group([
            'domain' => config('queue-monitor.domain'),
            'prefix' => trim((string) config('queue-monitor.path', 'queue-monitor'), '/'),
            'as' => 'queue-monitor.',
            'middleware' => array_merge((array) config('queue-monitor.middleware', ['web']), [Authorize::class]),
        ], fn () => $this->loadRoutesFrom(__DIR__.'/../routes/web.php'));
    }

    protected function registerViewData(): void
    {
        View::composer('queue-monitor::*', function ($view) {
            $view->with('ui', $this->app->make(Theme::class));
            $view->with('fmt', $this->app->make(Format::class));
        });
    }

    protected function registerPublishing(): void
    {
        $this->publishes([__DIR__.'/../config/queue-monitor.php' => config_path('queue-monitor.php')], 'queue-monitor-config');
        $this->publishes([__DIR__.'/../resources/views' => resource_path('views/vendor/queue-monitor')], 'queue-monitor-views');
    }

    protected function registerSchedule(): void
    {
        if (! config('queue-monitor.schedule', true)) {
            return;
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('queue-monitor:prune')->hourly()->withoutOverlapping()->runInBackground();

            if (config('queue-monitor.alerts.enabled')) {
                $schedule->command('queue-monitor:check')->everyMinute()->withoutOverlapping();
            }
        });
    }
}
