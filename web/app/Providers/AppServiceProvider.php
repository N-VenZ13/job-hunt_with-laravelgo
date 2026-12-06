<?php

namespace App\Providers;

use Illuminate\Mail\Markdown;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Job titles come from outside sources. In Markdown emails, a title
        // like "[Apply here](https://evil.example)" would otherwise become a
        // working link; this escapes Markdown syntax in {{ }} output.
        Markdown::withSecuredEncoding();
    }
}
