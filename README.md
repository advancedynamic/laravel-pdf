# Laravel PDF

PDF for Laravel, built on [advancedynamic/pdf-lib](https://github.com/advancedynamic/pdf-lib): Blade views and HTML to PDF, signatures, forms, encryption, merging, watermarks and Office conversion. Everything runs in PHP, without a browser or other programs.

Needs PHP 8.1 and Laravel 10 or later.

```bash
composer require advancedynamic/laravel-pdf
php artisan vendor:publish --tag=pdf-config   # optional
```

## Views and HTML

```php
use PdfLib\Laravel\Facades\PDF;

return PDF::loadView('invoice', ['order' => $order])
    ->setPaper('a4', 'landscape')
    ->download('invoice.pdf');
```

| Method | |
| --- | --- |
| `loadView($view, $data)`, `loadHTML($html)`, `loadFile($path)` | Set the content |
| `setPaper($paper, $orientation)` | `a3` to `a6`, `b5`, `f4`, `folio`, `letter`, `legal`, ..., or `[width, height]` in points |
| `setMargins($margins)` | Points: one number, or `[top, right, bottom, left]` |
| `setEncryption($password, $ownerPassword, $permissions)` | AES-256. Allowed are only the given `print`, `modify`, `copy` and `add` |
| `addInfo(['Title' => ...])` | The title is taken from `<title>` otherwise |
| `download($name)`, `stream($name)` | Responses. Returning the PDF from a controller streams it |
| `save($path, $disk)`, `output()` | File or string |
| `getDocument()` | The `PdfDocument`, for example to draw on its pages before the output |
| `getWarnings()`, `setWarnings(true)` | What had no effect, as a list or as an exception |
| `configure(fn ($converter) => ...)` | Everything else the `HtmlConverter` can do |

Use CSS for pages: `@page { size: A4 landscape; margin: 20mm }`, `position: fixed` for headers and footers on every page, and `content: counter(page) " / " counter(pages)` in `::before` or `::after` for page numbers. The [README of pdf-lib](https://github.com/advancedynamic/pdf-lib#readme) lists the supported HTML and CSS. Styles have to be in the document, `<link>` is not read.

**Images** are only read from `public/` and `storage/app/public/` by default, also with `public_path()`, `storage_path()` or `asset()`, and through the link of `php artisan storage:link`. Change `image_directory` for others. Images from other servers need `remote_images`. SVG is not supported, so make QR codes as PNG.

**Fonts**: the built-in fonts only have Western European characters. Add others in `config/pdf.php`, with `fonts` or a `font_directory` that has files like `DejaVuSans.ttf` and `DejaVuSans-Bold.ttf`. Only the fonts a document uses are loaded.

### Coming from barryvdh/laravel-dompdf

The methods have the same names. In most files only the import changes:

```diff
-use Barryvdh\DomPDF\Facade\Pdf;
+use PdfLib\Laravel\Facades\PDF;
```

Calls written as `Pdf::loadView()` still work, since PHP ignores the case of class names.

- Set `PDF_DOMPDF_MARGINS=true`, or call `useDompdfMargins()`, for the page margins that dompdf has. There `* { margin: 0 }` also removes the margins of the page, even if `@page` sets others.
- Set `PDF_MEDIA_TYPE=screen`, or call `setMediaType('screen')`, if the templates have `@media print` rules. dompdf ignores these by default.
- While both packages are installed, the global alias `\PDF` (also `use PDF;`) belongs to one of them, usually dompdf. Import the facade with its full name.
- Type hints like `Barryvdh\DomPDF\PDF` become `PdfLib\Laravel\HtmlPdf`. There is no `app('dompdf.wrapper')`, use `PDF::html()`.
- DejaVu Sans is not included. Without `font_directory` the built-in Helvetica is used for it.
- `setOptions()` accepts the options of dompdf. Those without a meaning here are ignored, and those that can not work, such as `isPhpEnabled`, throw an exception.
- `setWarnings(true)` shows which CSS of a template has no effect.

## Other documents

```php
$content = PDF::sign($pdf, storage_path('cert.p12'), $password, ['reason' => 'Approved']);
$content = PDF::fillForm($path, ['name' => 'Value'], flatten: true);
$content = PDF::mergeFiles([$first, $second]);
$content = PDF::encrypt($pdf, $userPassword, $ownerPassword);
$content = PDF::watermark($pdf, 'DRAFT', ['opacity' => 0.2]);
$content = PDF::addPageNumbers($pdf, '{n} / {total}');

PDF::docxToPdfFile($docx, $output);          // also xlsx and pptx
PDF::pdfToDocx($path, $output);              // also xlsx
PDF::store($content, 'files/a.pdf', 's3');
return PDF::download($content, 'a.pdf');

$pdf = PDF::loadFromDisk('files/a.pdf');     // PdfDocument with all pages
```

`$pdf` is the content of a PDF or a `PdfDocument`. `merger()`, `splitter()`, `stamper()`, `signer()` and the like return the classes of pdf-lib.

## License

MIT
