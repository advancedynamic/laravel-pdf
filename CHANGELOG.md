# Changelog

## [Unreleased]

## [0.3.0] - 2027-01-01

### Changed
- Needs `advancedynamic/pdf-lib` 0.13, which supports `float`, `position: absolute`, dashed borders and `white-space: nowrap` in HTML. The margin and padding of `<body>` are on every page now, so documents can have more pages than before.

### Fixed
- A `<br>` with `display: table-cell` in HTML used all memory. Update if you convert HTML from others.

## [0.2.0] - 2027-01-01

### Added
- The media type for `@media` rules, with `media` in the configuration, `setMediaType()` or the option `defaultMediaType`, which was ignored before. Use `screen` for templates written for dompdf.

### Changed
- Needs `advancedynamic/pdf-lib` 0.12.

## [0.1.0] - 2027-01-01

First version for `advancedynamic/pdf-lib` 0.11. The package is now called `advancedynamic/laravel-pdf`.

### Added
- `PDF::loadView()`, `loadHTML()` and `loadFile()` with the methods of barryvdh/laravel-dompdf, such as `setPaper()`, `download()`, `stream()`, `save()` and `output()`.
- Page margins like those of dompdf, with `dompdf_margins` in the configuration or `useDompdfMargins()`.
- Fonts from the configuration or a directory, and images from the public directory and the public storage.
- Laravel 12 and 13.

### Changed
- `encrypt()` uses AES-256 by default. RC4 is not available anymore.
- Unknown paper sizes, encryption methods and optimization levels throw an exception instead of using the default.

### Fixed
- `load()`, `loadContent()` and `loadFromDisk()` returned an empty document.
- Encryption, optimization, watermarks, page numbers, forms and the HTML conversion called methods that do not exist.
- File names with quotes or line breaks could change the headers of a response.
- Exports to DOCX and XLSX left temporary files behind.

### Removed
- Laravel 9 and the unused `temp_dir` setting.
