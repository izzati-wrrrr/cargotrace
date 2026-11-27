<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\URL;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Di server (production) semua alamat yang dibuat Laravel memakai https.
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }
    }
}