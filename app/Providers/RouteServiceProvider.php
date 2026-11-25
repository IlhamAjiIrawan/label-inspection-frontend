<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to the "home" route for your application.
     *
     * This is used by Laravel authentication to redirect users after login.
     *
     * @var string
     */
    public const HOME = '/home';

    /**
     * The controller namespace for the application.
     *
     * When present, controller route declarations will automatically be prefixed with this namespace.
     *
     * @var string|null
     */
    // protected $namespace = 'App\\Http\\Controllers';

    /**
     * Define your route model bindings, pattern filters, etc.
     *
     * @return void
     */
    public function boot()
    {
        $this->configureRateLimiting();

        $this->routes(function () {
            Route::prefix('api')
                ->middleware('api')
                ->namespace($this->namespace)
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->namespace($this->namespace)
                ->group(base_path('routes/web.php'));
        });
    }

    /**
     * Configure the rate limiters for the application.
     *
     * @return void
     */
    protected function configureRateLimiting()
    {
        RateLimiter::for('api', function (Request $request) {
            // 300/menit: menampung beban thumbnail Choose Reference (4/kartu) + multi-lembar + polling.
            return Limit::perMinute(300)->by((optional($request->user())->id ?: $request->ip()) . '|api');
        });

        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip());
        });

        // Named limiter khusus Reference agar pemuatan thumbnail (/image) tidak memakan kuota aktivasi/ganti label.
        RateLimiter::for('reference-image', function (Request $request) {
            return Limit::perMinute(300)->by((optional($request->user())->id ?: $request->ip()) . '|reference-image');
        });

        RateLimiter::for('references-read', function (Request $request) {
            return Limit::perMinute(120)->by((optional($request->user())->id ?: $request->ip()) . '|references-read');
        });

        RateLimiter::for('references-write', function (Request $request) {
            return Limit::perMinute(60)->by((optional($request->user())->id ?: $request->ip()) . '|references-write');
        });

        // FIX 429 Check Label (2026-10-08) & Multi-Lembar (M5):
        // Named limiter independen per-route dengan headroom hingga 4 lembar × paralel slot.
        RateLimiter::for('split-preview', function (Request $request) {
            return Limit::perMinute(120)->by((optional($request->user())->id ?: $request->ip()) . '|split-preview');
        });

        // Deteksi region OpenCV Front + Back (1..4 lembar): 90/menit per-user
        RateLimiter::for('detect-regions', function (Request $request) {
            return Limit::perMinute(90)->by((optional($request->user())->id ?: $request->ip()) . '|detect-regions');
        });

        // Polling hasil compare batch similarity: 60/menit terpisah
        RateLimiter::for('compare-result', function (Request $request) {
            return Limit::perMinute(60)->by((optional($request->user())->id ?: $request->ip()) . '|compare-result');
        });

        RateLimiter::for('split-status', function (Request $request) {
            return Limit::perMinute(120)->by((optional($request->user())->id ?: $request->ip()) . '|split-status');
        });

        // FIX 429 Reference OCR (2026-11-20) & Multi-Lembar (M5)
        RateLimiter::for('ocr-preview', function (Request $request) {
            return Limit::perMinute(90)->by((optional($request->user())->id ?: $request->ip()) . '|ocr-preview');
        });

        RateLimiter::for('ocr-status', function (Request $request) {
            return Limit::perMinute(180)->by((optional($request->user())->id ?: $request->ip()) . '|ocr-status');
        });

        RateLimiter::for('sessions-show', function (Request $request) {
            // 120/menit: polling checkPollOcrBrowserLog tiap 2s + GET /api/check/sets/{set_code}.
            return Limit::perMinute(120)->by((optional($request->user())->id ?: $request->ip()) . '|sessions-show');
        });

        RateLimiter::for('check-process', function (Request $request) {
            // 30/menit: cukup untuk beberapa set multi-lembar (maks 4 lembar/set) + retake.
            return Limit::perMinute(30)->by((optional($request->user())->id ?: $request->ip()) . '|check-process');
        });
    }
}
