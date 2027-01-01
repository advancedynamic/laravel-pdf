<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Storage Disk
    |--------------------------------------------------------------------------
    |
    | The default filesystem disk to use when storing PDFs. If null, the
    | default filesystem disk from config/filesystems.php will be used.
    |
    */

    'disk' => env('PDF_DISK', null),

    /*
    |--------------------------------------------------------------------------
    | Default PDF Options
    |--------------------------------------------------------------------------
    |
    | Default options applied to all new PDF documents created via the facade.
    | These can be overridden when calling PDF::create($options).
    |
    */

    'defaults' => [
        'author' => env('PDF_AUTHOR', env('APP_NAME', 'Laravel')),
        'creator' => env('PDF_CREATOR', 'PdfLib'),
        // 'title' => null,
        // 'subject' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Views and HTML
    |--------------------------------------------------------------------------
    |
    | Used by PDF::loadView(), PDF::loadHTML() and the htmlToPdf methods.
    | "@page" rules in a document replace the paper and the margins.
    |
    */

    'html' => [
        // a3 to a6, b5, f4, folio, letter, legal, ... or [width, height] in points
        'paper' => 'a4',
        'orientation' => null,

        // Points: one number, or [top, right, bottom, left]. Null for the default.
        'margins' => null,

        // Use the page margins of dompdf: 1.2 cm by default, and "* { margin: 0 }"
        // also removes the margins of the page. For templates written for dompdf.
        'dompdf_margins' => env('PDF_DOMPDF_MARGINS', false),

        // Media type for "@media" rules. Templates written for dompdf expect "screen",
        // which ignores "@media print".
        'media' => env('PDF_MEDIA_TYPE', 'print'),

        'font' => 'Helvetica',
        'font_size' => 12,

        // Fonts for other characters than those of Western European languages:
        // 'DejaVu Sans' => ['normal' => '...ttf', 'bold' => '...', 'italic' => '...', 'bold_italic' => '...'],
        'fonts' => [],

        // Or a directory with files like DejaVuSans.ttf and DejaVuSans-Bold.ttf
        'font_directory' => null,

        // Local images are only read from these directories and the ones below them.
        'image_directory' => [public_path(), storage_path('app/public')],

        // Download images from public servers.
        'remote_images' => false,

        // Throw an exception if something in a document has no effect.
        'throw_warnings' => false,
    ],

];
