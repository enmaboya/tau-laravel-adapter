<?php

declare(strict_types=1);

namespace Tau;

use Illuminate\Routing\Route;
use Illuminate\Support\ServiceProvider;
use Tau\Console\RoutesCommand;
use Tau\Console\StartCommand;

final class TauServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::macro('tau', function (string $component): Route {
            /** @var Route $this */
            return $this->setAction([...$this->getAction(), 'tau' => $component]);
        });

        $this->loadRoutesFrom(__DIR__.'/routes.php');

        if ($this->app->runningInConsole()) {
            $this->commands([RoutesCommand::class, StartCommand::class]);
        }
    }

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/config.php', 'tau');
    }
}
