<?php

namespace App\Providers;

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
        \Laravel\Sanctum\Sanctum::getAccessTokenFromRequestUsing(function (\Illuminate\Http\Request $request) {
            $token = $request->bearerToken() ?: $request->header("X-Api-Token") ?: $request->query("token");
            return is_string($token) ? preg_replace("/^Bearer\s+/i", "", trim($token)) : null;
        });

        //
    }
}
