# CLAUDE.md

Laravel package around `advancedynamic/pdf-lib`. Namespace `PdfLib\Laravel\`.

## Commands

```bash
composer update
composer test
composer analyse
composer cs-check
```

CI runs PHP 8.1 to 8.5 with Laravel 10 to 13, so avoid newer syntax.

## Structure

- `HtmlPdf`: PDF from a view or HTML. Its methods have the names of barryvdh/laravel-dompdf; keep them compatible.
- `PdfManager`: everything else, behind the `PDF` facade. New methods also need a `@method` line in `Facades/PDF.php`.
- `DompdfMargins`: page margins as dompdf computes them. The tests compare with the real dompdf, which is a development dependency only.
- `FontRegistry`, `PaperSize`, `PdfResponse`: helpers, not public API.

Features of PDF itself belong in pdf-lib, not here. Unsupported values throw an exception. Add user-visible changes to `CHANGELOG.md`.
