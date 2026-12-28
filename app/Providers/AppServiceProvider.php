<?php

namespace App\Providers;

use App\Services\GeoLocator;
use Carbon\Carbon;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Ensure e-invoicing bindings even if bootstrap/cache/services.php is stale on FTP hosts.
        $this->app->register(\App\Providers\ElectronicInvoicingServiceProvider::class);
        $this->app->singleton(GeoLocator::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        \Illuminate\Support\Facades\View::composer(
            ['layouts.navigation', 'layouts.topbar'],
            \App\Http\View\Composers\NavigationComposer::class
        );

        \Illuminate\Support\Facades\View::composer(
            'layouts.breadcrumbs',
            \App\Http\View\Composers\BreadcrumbComposer::class
        );

        Carbon::setLocale(app()->getLocale());

        Blade::directive('schoolMsg', function ($expression) {
            return "<?php echo \\App\\Support\\SchoolContext::msg(view()->shared('schoolContextSchool'), {$expression}); ?>";
        });

        Blade::directive('money', function ($value) {
            return "<?php echo \\App\\Support\\Money::format($value); ?>";
        });

        Blade::directive('moneyBoth', function ($value) {
            return "<?php echo \\App\\Support\\Money::format($value); ?> / <?php echo \\App\\Support\\Money::format($value * 1.2); ?>";
        });

        Blade::directive('moneyVAT', function ($value) {
            return "<?php echo \\App\\Support\\Money::format($value * 1.2); ?>";
        });

        Blade::directive('formatDate', function ($value) {
            return "<?php echo ($value) ? \\Carbon\Carbon::parse($value)->format('d/m/Y') : ''; ?>";
        });

        Blade::directive('monthName', function ($value) {
            return "<?php echo ucfirst(\\Carbon\\Carbon::parse(mktime(0, 0, 0, (int) {$value}, 1, date('Y')))->locale(\\App\\Support\\TerminologyLocale::normalizeBaseLocale(app()->getLocale()))->translatedFormat('F')); ?>";
        });
    }
}
