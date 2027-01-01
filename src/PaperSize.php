<?php

declare(strict_types=1);

namespace PdfLib\Laravel;

use PdfLib\Page\PageSize;

/**
 * Finds the page size for a name or a size in points.
 *
 * @internal
 */
final class PaperSize
{
    /**
     * @param string|array<array-key, mixed>|PageSize $paper Name such as "a4", [width, height] or
     *                                                       [0, 0, width, height] in points
     * @param string|null $orientation "portrait", "landscape" or null to keep the one of the paper
     */
    public static function resolve(string|array|PageSize $paper, ?string $orientation = null): PageSize
    {
        $size = match (true) {
            $paper instanceof PageSize => $paper,
            is_array($paper) => self::fromPoints($paper),
            default => self::fromName($paper),
        };

        return match (strtolower($orientation ?? '')) {
            '' => $size,
            'portrait' => $size->portrait(),
            'landscape' => $size->landscape(),
            default => throw new \InvalidArgumentException("Unknown orientation: $orientation"),
        };
    }

    /**
     * @param array<array-key, mixed> $paper
     */
    private static function fromPoints(array $paper): PageSize
    {
        $numbers = array_values($paper);
        if (count($numbers) === 4) {
            $numbers = array_slice($numbers, 2);
        }
        [$width, $height] = $numbers + [null, null];
        if (count($numbers) !== 2 || !is_numeric($width) || !is_numeric($height) || $width <= 0 || $height <= 0) {
            throw new \InvalidArgumentException('A paper size needs a width and a height in points');
        }

        return PageSize::create((float) $width, (float) $height);
    }

    private static function fromName(string $name): PageSize
    {
        return match (strtolower(trim($name))) {
            'a3' => PageSize::a3(),
            'a4' => PageSize::a4(),
            'a5' => PageSize::a5(),
            'a6' => PageSize::fromMm(105, 148, 'A6'),
            'b5' => PageSize::fromMm(176, 250, 'B5'),
            'f4' => PageSize::fromMm(215, 330, 'F4'),
            'folio' => PageSize::create(612, 936, 'Folio'),
            'letter' => PageSize::letter(),
            'legal' => PageSize::legal(),
            'tabloid' => PageSize::tabloid(),
            'ledger' => PageSize::ledger(),
            'executive' => PageSize::executive(),
            default => throw new \InvalidArgumentException("Unknown paper size: $name"),
        };
    }
}
