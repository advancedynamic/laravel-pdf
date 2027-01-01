<?php

declare(strict_types=1);

namespace PdfLib\Laravel;

use PdfLib\Font\FontFactory;
use PdfLib\Html\HtmlConverter;

/**
 * Registers the configured fonts that a document uses.
 *
 * @internal
 */
final class FontRegistry
{
    private const STYLES = ['normal', 'bold', 'italic', 'bold_italic'];

    /** @var array<string, array<string, string>> Files by family and style */
    private array $families = [];

    /**
     * @param array<array-key, mixed> $fonts Files by family: a path, or paths by style
     * @param string|null $directory Directory with files like "Name.ttf" and "Name-Bold.ttf"
     */
    public function __construct(array $fonts = [], ?string $directory = null)
    {
        if ($directory !== null) {
            $this->addDirectory($directory);
        }
        foreach ($fonts as $family => $files) {
            $styles = [];
            foreach (is_array($files) ? $files : ['normal' => $files] as $style => $file) {
                if (!in_array($style, self::STYLES, true) || !is_string($file)) {
                    throw new \InvalidArgumentException(
                        "The font \"$family\" needs a path, or paths for " . implode(', ', self::STYLES),
                    );
                }
                $styles[$style] = $file;
            }
            $this->families[(string) $family] = $styles;
        }
    }

    /**
     * Register the fonts whose names are in the HTML. Others would only cost time.
     */
    public function register(HtmlConverter $converter, string $html): void
    {
        foreach ($this->families as $family => $files) {
            // A file is called "DejaVuSans", the font "DejaVu Sans".
            $letters = mb_str_split((string) preg_replace('/\s+/', '', $family));
            $pattern = implode('\s?', array_map(static fn(string $letter): string => preg_quote($letter, '/'), $letters));
            preg_match_all("/(?<![\\w-])$pattern(?![\\w-])/iu", $html, $names);
            foreach (array_unique(array_map('strtolower', $names[0])) as $name) {
                $fonts = [];
                foreach (self::STYLES as $style) {
                    $fonts[] = isset($files[$style]) ? FontFactory::fromFile($files[$style]) : null;
                }
                [$normal, $bold, $italic, $boldItalic] = $fonts;
                $normal ??= $bold ?? $italic ?? $boldItalic;
                if ($normal !== null) {
                    $converter->registerFont($name, $normal, $bold, $italic, $boldItalic);
                }
            }
        }
    }

    private function addDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            throw new \InvalidArgumentException("Font directory not found: $directory");
        }
        foreach (scandir($directory) ?: [] as $file) {
            if (preg_match('/^(.+?)(?:[-_ ](regular|book|bold|italic|oblique|bold[-_ ]?(?:italic|oblique)))?\.(?:ttf|otf)$/iD', $file, $match) !== 1) {
                continue;
            }
            $name = strtolower($match[2] ?? '');
            $isItalic = str_ends_with($name, 'italic') || str_ends_with($name, 'oblique');
            $style = match (true) {
                str_starts_with($name, 'bold') => $isItalic ? 'bold_italic' : 'bold',
                $isItalic => 'italic',
                default => 'normal',
            };
            $this->families[$match[1]][$style] = $directory . DIRECTORY_SEPARATOR . $file;
        }
    }
}
