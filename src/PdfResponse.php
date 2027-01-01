<?php

declare(strict_types=1);

namespace PdfLib\Laravel;

use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * Creates responses for files.
 *
 * @internal
 */
final class PdfResponse
{
    public static function make(
        string $content,
        string $filename,
        string $disposition,
        string $type = 'application/pdf',
    ): Response {
        // Browsers only need the last part, and the header must not have a path.
        $filename = trim((string) preg_replace('/[\/\\\\\x00-\x1f\x7f]+/', '-', $filename), '-');
        $filename = $filename === '' ? 'document' : $filename;
        $fallback = str_replace('%', '', Str::ascii($filename));

        return new Response($content, 200, [
            'Content-Type' => $type,
            'Content-Disposition' => HeaderUtils::makeDisposition($disposition, $filename, $fallback === '' ? 'document' : $fallback),
            'Content-Length' => (string) strlen($content),
            'Cache-Control' => 'private, max-age=0, must-revalidate',
        ]);
    }
}
