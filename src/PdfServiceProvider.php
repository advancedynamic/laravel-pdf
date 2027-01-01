<?php

declare(strict_types=1);

namespace PdfLib\Laravel;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Response;

class PdfServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/pdf.php', 'pdf');

        $this->app->singleton(PdfManager::class, function ($app) {
            return new PdfManager($app['config']->get('pdf', []));
        });

        $this->app->alias(PdfManager::class, 'pdf');
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->publishes([
            __DIR__ . '/../config/pdf.php' => config_path('pdf.php'),
        ], 'pdf-config');

        $this->registerResponseMacros();
    }

    /**
     * Register response macros for PDF downloads and streaming.
     */
    protected function registerResponseMacros(): void
    {
        Response::macro('pdf', fn(string $content, ?string $filename = null, bool $inline = false) => PdfResponse::make(
            $content,
            $filename ?? 'document.pdf',
            $inline || $filename === null ? 'inline' : 'attachment',
        ));

        Response::macro('pdfDownload', fn(string $content, string $filename = 'document.pdf') => PdfResponse::make(
            $content,
            $filename,
            'attachment',
        ));

        Response::macro('pdfInline', fn(string $content, string $filename = 'document.pdf') => PdfResponse::make(
            $content,
            $filename,
            'inline',
        ));
    }
}
