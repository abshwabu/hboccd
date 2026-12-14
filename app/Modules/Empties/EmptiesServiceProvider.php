<?php

namespace App\Modules\Empties;

use App\Modules\Empties\Contracts\BottlerEmptiesRecorder;
use App\Modules\Empties\Services\NullBottlerEmptiesRecorder;
use Illuminate\Support\ServiceProvider;

class EmptiesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(BottlerEmptiesRecorder::class, NullBottlerEmptiesRecorder::class);
    }

    public function boot(): void
    {
        //
    }
}
