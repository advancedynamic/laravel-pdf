<?php

declare(strict_types=1);

namespace PdfLib\Laravel\Tests;

use Orchestra\Testbench\TestCase as Testbench;
use PdfLib\Extraction\TextExtractor;
use PdfLib\Laravel\PdfServiceProvider;

abstract class TestCase extends Testbench
{
    protected function getPackageProviders($app): array
    {
        return [PdfServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('view.paths', [__DIR__ . '/views']);
    }

    protected static function readText(string $pdf, int $page = 0): string
    {
        return trim(TextExtractor::fromString($pdf)->extractText($page));
    }
}
