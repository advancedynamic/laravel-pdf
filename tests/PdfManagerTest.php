<?php

declare(strict_types=1);

namespace PdfLib\Laravel\Tests;

use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Storage;
use PdfLib\Laravel\Facades\PDF;

/**
 * Work with existing documents.
 */
final class PdfManagerTest extends TestCase
{
    public function testLoadedDocumentsKeepTheirPages(): void
    {
        Storage::fake('files');
        $content = self::createPdf(2);
        Storage::disk('files')->put('a.pdf', $content);
        $path = (string) tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($path, $content);

        foreach ([PDF::loadContent($content), PDF::load($path), PDF::loadFromDisk('a.pdf', 'files')] as $pdf) {
            self::assertSame(2, $pdf->getPageCount());
            self::assertSame('page 2', self::readText($pdf->render(), 1));
        }
        unlink($path);
    }

    public function testMissingFileOnDisk(): void
    {
        Storage::fake('files');

        $this->expectException(\RuntimeException::class);
        PDF::loadFromDisk('missing.pdf', 'files');
    }

    public function testEncrypt(): void
    {
        foreach (['aes128', 'aes256'] as $method) {
            $encrypted = PDF::encrypt(self::createPdf(), 'secret', 'owner', $method);

            self::assertStringContainsString('/Encrypt', $encrypted);
            self::assertSame(1, PDF::loadContent($encrypted, 'secret')->getPageCount());
        }

        $this->expectException(\InvalidArgumentException::class);
        PDF::encrypt(self::createPdf(), 'secret', null, 'rot13');
    }

    public function testOptimize(): void
    {
        foreach (['minimal', 'standard', 'maximum'] as $level) {
            self::assertSame('page 1', self::readText(PDF::optimize(self::createPdf(), $level)));
        }

        $this->expectException(\InvalidArgumentException::class);
        PDF::optimize(self::createPdf(), 'best');
    }

    public function testWatermarkAndPageNumbers(): void
    {
        $pdf = PDF::addPageNumbers(PDF::watermark(self::createPdf(2), 'DRAFT', ['fontSize' => 40]), '{n} / {total}');

        self::assertStringContainsString('2 / 2', self::readText($pdf, 1));
        self::assertStringContainsString('page 2', self::readText($pdf, 1));
        self::assertStringContainsString('/ca 0.3', $pdf);
    }

    public function testForm(): void
    {
        $document = PDF::create()->addPage();
        $document->addTextField('name')->setRect([50, 700, 250, 720]);
        $path = (string) tempnam(sys_get_temp_dir(), 'pdf');
        $document->save($path);

        self::assertSame(['name'], array_keys(PDF::getFormFields($path)));
        self::assertEquals(
            ['x' => 50, 'y' => 700, 'width' => 200, 'height' => 20, 'page' => 1, 'type' => 'Tx'],
            PDF::extractFieldCoordinates($path)['name'],
        );
        $filled = PDF::fillForm($path, ['name' => 'Value']);
        self::assertSame(['name' => 'Value'], PDF::formFillerFromContent($filled)->getFieldValues());
        $flattened = PDF::fillForm($path, ['name' => 'Value'], true);
        self::assertSame([], PDF::formFillerFromContent($flattened)->getFieldValues());
        self::assertSame('Value', self::readText($flattened));
        unlink($path);
    }

    public function testMergeAndStore(): void
    {
        Storage::fake('files');
        $path = (string) tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($path, self::createPdf());

        self::assertTrue(PDF::mergeAndStore([$path, $path], 'merged.pdf', 'files'));
        self::assertSame(2, PDF::loadFromDisk('merged.pdf', 'files')->getPageCount());
        unlink($path);
    }

    public function testResponseMacros(): void
    {
        $header = static fn(mixed $response): ?string => $response->headers->get('Content-Disposition');

        self::assertSame('attachment; filename="a b.pdf"', $header(Response::pdfDownload('x', 'a b.pdf')));
        self::assertSame('inline; filename=a.pdf', $header(Response::pdfInline('x', 'a.pdf')));
        self::assertSame('inline; filename=a.pdf', $header(Response::pdf('x', 'a.pdf', true)));
        self::assertSame('attachment; filename="a\"; x=\"b.pdf"', $header(PDF::download('x', 'a"; x="b.pdf')));
    }

    private static function createPdf(int $pages = 1): string
    {
        $html = [];
        for ($page = 1; $page <= $pages; $page++) {
            $html[] = "<p>page $page</p>";
        }

        return PDF::loadHTML(implode('<div style="page-break-after:always"></div>', $html))->output();
    }
}
