<?php

declare(strict_types=1);

namespace PdfLib\Laravel\Tests;

use Dompdf\Dompdf;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use PdfLib\Document\PdfDocument;
use PdfLib\Laravel\Facades\PDF;
use PdfLib\Laravel\HtmlPdf;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * PDFs from views and HTML.
 */
final class HtmlPdfTest extends TestCase
{
    public function testView(): void
    {
        $pdf = PDF::loadView('letter', ['name' => 'A & B']);

        self::assertSame('Dear A & B', self::readText($pdf->output()));
        self::assertSame('Invoice & more', $pdf->getDocument()->getTitle());
    }

    public function testEachPdfHasItsOwnSettings(): void
    {
        PDF::setPaper('a5', 'landscape')->loadHTML('<p>a</p>')->output();

        self::assertSize(595, 842, PDF::loadHTML('<p>b</p>'));
    }

    /**
     * @param string|list<int|float> $paper
     */
    #[DataProvider('providePapers')]
    public function testPaper(string|array $paper, ?string $orientation, int $width, int $height): void
    {
        self::assertSize($width, $height, PDF::setPaper($paper, $orientation)->loadHTML('<p>a</p>'));
    }

    /**
     * @return array<string, array{string|list<int|float>, string|null, int, int}>
     */
    public static function providePapers(): array
    {
        return [
            'name' => ['A4', null, 595, 842],
            'landscape' => ['a4', 'landscape', 842, 595],
            'points' => [[300, 500], null, 300, 500],
            'points like in dompdf' => [[0, 0, 226.77, 566.93], 'portrait', 227, 567],
            'folio' => ['folio', null, 612, 936],
        ];
    }

    public function testUnknownPaper(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        PDF::setPaper('a44');
    }

    public function testSettingsAfterTheHtmlAreUsed(): void
    {
        $pdf = PDF::loadHTML('<p>a</p>');
        $pdf->output();

        self::assertSize(842, 595, $pdf->setPaper('a4', 'landscape'));
    }

    public function testDownload(): void
    {
        $response = PDF::loadHTML('<p>a</p>')->download('Tagihan "Mei"/é 50%.pdf');
        $header = (string) $response->headers->get('Content-Disposition');

        self::assertStringStartsWith('%PDF-', (string) $response->getContent());
        self::assertSame('application/pdf', $response->headers->get('Content-Type'));
        self::assertSame((string) strlen((string) $response->getContent()), $response->headers->get('Content-Length'));
        self::assertStringStartsWith('attachment; filename="Tagihan \"Mei\"-e 50.pdf"', $header);
        self::assertStringContainsString("filename*=utf-8''Tagihan%20%22Mei%22-%C3%A9%2050%25.pdf", $header);
    }

    public function testStream(): void
    {
        $header = PDF::loadHTML('<p>a</p>')->stream("a\r\nX-Header: 1.pdf")->headers->get('Content-Disposition');

        self::assertSame('inline; filename="a-X-Header: 1.pdf"', $header);
    }

    public function testPdfAsResponseOfARoute(): void
    {
        Route::get('/pdf', static fn(): HtmlPdf => PDF::loadView('letter', ['name' => 'C']));

        $response = $this->get('/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        self::assertSame('Dear C', self::readText((string) $response->getContent()));
    }

    public function testSave(): void
    {
        Storage::fake('files');
        $path = (string) tempnam(sys_get_temp_dir(), 'pdf');

        PDF::loadHTML('<p>a</p>')->save($path)->save('b/c.pdf', 'files');

        self::assertSame('a', self::readText((string) file_get_contents($path)));
        self::assertSame('a', self::readText((string) Storage::disk('files')->get('b/c.pdf')));
        unlink($path);
    }

    public function testDrawingOnThePages(): void
    {
        $pdf = PDF::loadHTML('<p>first</p>');
        $pdf->getDocument()->getPage(0)?->addText('stamp', 50, 30);

        self::assertStringContainsString('stamp', self::readText($pdf->output()));
    }

    public function testEncryption(): void
    {
        $pdf = PDF::loadHTML('<p>secret</p>')->setEncryption('user', 'owner', ['print'])->output();

        self::assertSame(1, PdfDocument::loadFromString($pdf, 'user')->getPageCount());
        self::assertSame(1, PdfDocument::loadFromString($pdf, 'owner')->getPageCount());
        $this->expectException(\Throwable::class);
        PdfDocument::loadFromString($pdf, 'wrong')->getPageCount();
    }

    public function testWarnings(): void
    {
        $pdf = PDF::loadHTML('<p style="display:flex">a</p>');
        self::assertStringContainsString('flex', implode($pdf->getWarnings()));

        $this->expectException(\RuntimeException::class);
        $pdf->setWarnings(true)->output();
    }

    public function testDompdfOptions(): void
    {
        $pdf = PDF::setOptions([
            'isHtml5ParserEnabled' => true, 'enable_font_subsetting' => false, 'dpi' => 150, 'defaultFont' => 'serif',
            'isRemoteEnabled' => false, 'isPhpEnabled' => false, 'chroot' => [public_path()], 'allowed_remote_hosts' => null,
        ])->loadHTML('<p>a</p>');
        self::assertStringContainsString('Times', $pdf->output());

        foreach ([['isPhpEnabled', true], ['allowed_remote_hosts', ['a.example']], ['no_such_option', 1]] as [$name, $value]) {
            try {
                $pdf->setOption($name, $value);
                self::fail("$name was accepted");
            } catch (\InvalidArgumentException $exception) {
                self::assertStringContainsString($name === 'isPhpEnabled' ? 'PHP' : $name, $exception->getMessage());
            }
        }
    }

    public function testMediaType(): void
    {
        $html = '<style>body { padding: 20px } @media print { body { padding: 0 } * { margin: 0 } }</style><p>X</p>';
        $left = static fn(HtmlPdf $pdf): float => self::getTextPosition($pdf->loadHTML($html)->output())[0];
        $print = $left(PDF::html());
        $screen = $left(PDF::html()->setMediaType('screen'));

        self::assertEqualsWithDelta(15.0, $screen - $print, 0.01);
        self::assertSame($screen, $left(PDF::setOption('defaultMediaType', 'screen')));
        self::assertSame($print, $left(PDF::setOptions(['default_media_type' => 'print'])));
        self::assertEqualsWithDelta(34.016 + 15, $left(PDF::html()->setMediaType('screen')->useDompdfMargins()), 0.01);
        self::assertEqualsWithDelta(0.0, $left(PDF::html()->useDompdfMargins()), 0.01);

        self::assertSame($screen, $left(new HtmlPdf(['media' => 'screen'])));

        $this->expectException(\InvalidArgumentException::class);
        PDF::setOption('defaultMediaType', '');
    }

    public function testImagesOfThePublicDirectory(): void
    {
        $directory = sys_get_temp_dir() . '/laravel-pdf-' . uniqid() . ' & public';
        mkdir("$directory/img", 0o777, true);
        $png = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true);
        file_put_contents("$directory/img/a.png", $png);
        $this->app?->usePublicPath($directory);

        foreach (['img/a.png', '/img/a.png', "$directory/img/a.png", e("$directory/img/a.png"), "file://$directory/img/a.png", asset('img/a.png')] as $source) {
            $pdf = PDF::html()->setImageDirectory($directory)->loadHTML("<img alt=\"x\" src=\"$source\">");
            self::assertSame([], $pdf->getWarnings(), $source);
            self::assertStringContainsString('/Subtype /Image', $pdf->output(), $source);
        }
        foreach ([__FILE__, '../../etc/passwd', $directory . '/../x.png', 'file:///etc/passwd'] as $source) {
            self::assertNotSame([], PDF::html()->setImageDirectory($directory)->loadHTML("<img src=\"$source\">")->getWarnings(), $source);
        }

        unlink("$directory/img/a.png");
        rmdir("$directory/img");
        rmdir($directory);
    }

    public function testImagesOfThePublicStorage(): void
    {
        $directory = sys_get_temp_dir() . '/laravel-pdf-' . uniqid();
        foreach (["$directory/public", "$directory/uploads/logos", "$directory/private"] as $path) {
            mkdir($path, 0o777, true);
        }
        $png = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true);
        file_put_contents("$directory/uploads/logos/a.png", $png);
        file_put_contents("$directory/private/b.png", $png);
        symlink("$directory/uploads", "$directory/public/storage");
        symlink("$directory/private", "$directory/public/private");
        $this->app?->usePublicPath("$directory/public");
        $load = static fn(string $source): array => (new HtmlPdf(['image_directory' => ["$directory/public", "$directory/uploads", "$directory/missing"]]))
            ->loadHTML("<img src=\"$source\">")->getWarnings();

        foreach ([asset('storage/logos/a.png'), public_path('storage/logos/a.png'), "$directory/uploads/logos/a.png", '/storage/logos/a.png'] as $source) {
            self::assertSame([], $load($source), $source);
        }
        foreach ([asset('private/b.png'), public_path('private/b.png'), "$directory/private/b.png"] as $source) {
            self::assertNotSame([], $load($source), $source);
        }

        unlink("$directory/public/storage");
        unlink("$directory/public/private");
        unlink("$directory/uploads/logos/a.png");
        unlink("$directory/private/b.png");
        array_map(rmdir(...), ["$directory/public", "$directory/uploads/logos", "$directory/uploads", "$directory/private", $directory]);
    }

    public function testFontDirectory(): void
    {
        config()->set('pdf.html.font_directory', self::getFontDirectory());
        $this->app?->forgetInstance(\PdfLib\Laravel\PdfManager::class);
        PDF::clearResolvedInstances();

        $pdf = PDF::loadHTML('<p style="font-family: \'DejaVu Sans\', sans-serif">Ж <b>Щ</b></p>');

        self::assertSame([], $pdf->getWarnings());
        self::assertSame('Ж Щ', self::readText($pdf->output()));
        self::assertStringContainsString('DejaVuSans-Bold', $pdf->output());
        self::assertStringNotContainsString('DejaVu', PDF::loadHTML('<p>a</p>')->output());
    }

    public function testFontsByName(): void
    {
        $file = self::getFontDirectory() . '/DejaVuSerif.ttf';
        $pdf = (new HtmlPdf(['fonts' => ['My Font' => $file], 'font' => 'My Font']))->loadHTML('<p>Ж</p>');

        self::assertSame('Ж', self::readText($pdf->output()));
        $this->expectException(\InvalidArgumentException::class);
        (new HtmlPdf(['fonts' => ['My Font' => ['fat' => $file]]]))->loadHTML('<p>a</p>')->output();
    }

    #[DataProvider('provideMargins')]
    public function testDompdfMarginsAreThoseOfDompdf(string $css): void
    {
        $html = "<html><head><style>$css p { margin: 0; padding: 0 }</style></head><body><p>X</p></body></html>";
        $dompdf = new Dompdf();
        $dompdf->setPaper([0, 0, 400, 400]);
        $dompdf->loadHtml($html);
        $dompdf->render();
        $expected = self::getTextPosition($dompdf->output(['compress' => 0]) ?? '');

        $pdf = PDF::setPaper([400, 400])->useDompdfMargins()->loadHTML($html);

        // Both put the baseline at a slightly different place in the line.
        $actual = self::getTextPosition($pdf->output());
        self::assertEqualsWithDelta($expected[0], $actual[0], 0.1);
        self::assertEqualsWithDelta($expected[1], $actual[1], 2.0);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function provideMargins(): array
    {
        return [
            'nothing' => [''],
            'page' => ['@page { margin: 20pt }'],
            'everything' => ['* { margin: 0 }'],
            'everything and page' => ['* { margin: 0; padding: 0 } @page { margin: 20pt }'],
            'page and everything' => ['@page { margin: 20pt } * { margin: 0 }'],
            'important page' => ['* { margin: 0 } @page { margin: 20pt !important }'],
            'html before everything' => ['html { margin: 30pt } * { margin: 0 }'],
            'html and body' => ['html, body { margin: 0 }'],
            'root' => [':root { margin: 5pt }'],
            'body' => ['body { margin: 7pt }'],
            'one side' => ['* { margin-left: 3pt }'],
            'pseudo elements' => ['*, *::before { margin: 0 }'],
            'comment' => ['/* html { margin: 0 } */ @page { margin: 1cm 2cm }'],
            'padding' => ['html { padding: 9pt }'],
            'html and another body' => ['html { margin: 5pt } body { margin: 7pt; padding: 2pt }'],
            'body before html' => ['body { margin: 7pt } html { margin: 5pt; padding: 3pt }'],
            'everything and body' => ['* { margin: 0; padding: 0 } body { margin: 15mm }'],
        ];
    }

    public function testMarginsFollowCssByDefault(): void
    {
        [$x] = self::getTextPosition(PDF::loadHTML('<style>* { margin: 0 } @page { margin: 20pt }</style><p>X</p>')->output());

        self::assertEqualsWithDelta(20, $x, 0.1);
    }

    private static function assertSize(int $width, int $height, HtmlPdf $pdf): void
    {
        $page = $pdf->getDocument()->getPage(0);

        self::assertEqualsWithDelta($width, $page?->getWidth(), 1);
        self::assertEqualsWithDelta($height, $page?->getHeight(), 1);
    }

    private static function getFontDirectory(): string
    {
        return \Composer\InstalledVersions::getInstallPath('dompdf/dompdf') . '/lib/fonts';
    }

    /**
     * @return array{float, float}
     */
    private static function getTextPosition(string $pdf): array
    {
        $spans = \PdfLib\Extraction\TextExtractor::fromString($pdf)->extractPositionedText(0);
        self::assertNotEmpty($spans);

        return [$spans[0]->x, $spans[0]->y];
    }
}
