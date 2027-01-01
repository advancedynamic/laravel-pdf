<?php

declare(strict_types=1);

namespace PdfLib\Laravel;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Traits\Conditionable;
use Illuminate\Support\Traits\Macroable;
use PdfLib\Document\PdfDocument;
use PdfLib\Html\HtmlConverter;
use PdfLib\Page\PageSize;
use PdfLib\Security\Encryption\Encryptor;

/**
 * A PDF made from a Blade view or HTML.
 *
 * The methods have the names of barryvdh/laravel-dompdf, so that code written
 * for it needs few changes.
 */
class HtmlPdf implements Responsable
{
    use Conditionable;
    use Macroable;

    /** Options of dompdf that are not needed here. Their value does not matter. */
    private const IGNORED_OPTIONS = [
        'dpi', 'artifactpathvalidation', 'fontcache', 'fontdir', 'logoutputfile', 'tempdir', 'ishtml5parserenabled', 'isfontsubsettingenabled',
        'fontheightratio', 'pdfbackend', 'isjavascriptenabled', 'debugpng', 'debugkeeptemp',
        'debugcss', 'debuglayout', 'debuglayoutlines', 'debuglayoutblocks', 'debuglayoutinline', 'debuglayoutpaddingbox',
    ];

    /** Names of permissions by the method of the encryptor */
    private const PERMISSIONS = [
        'print' => 'allowPrinting',
        'modify' => 'allowModifying',
        'copy' => 'allowCopying',
        'add' => 'allowAnnotations',
    ];

    private ?string $html = null;
    private string $mediaType = 'print';
    private ?PdfDocument $document = null;
    private PageSize $paper;

    /** @var array{float, float, float, float}|null Top, right, bottom, left */
    private ?array $margins = null;
    private bool $usesDompdfMargins;
    private string $fontFamily;
    private float $fontSize;
    /** @var list<string> */
    private array $imageDirectories;
    private bool $allowsRemoteImages;
    private bool $throwsOnWarnings;

    /** @var array<string, string> */
    private array $info = [];

    /** @var list<string> */
    private array $warnings = [];

    /** @var array{string, string, array<array-key, string>}|null */
    private ?array $encryption = null;

    /** @var list<callable(HtmlConverter): mixed> */
    private array $callbacks = [];

    /**
     * @param array<string, mixed> $config The "html" part of config/pdf.php
     * @param string|null $disk Disk for save(), null for local paths
     */
    public function __construct(private readonly array $config = [], private readonly ?string $disk = null)
    {
        $this->setPaper(
            is_string($config['paper'] ?? null) || is_array($config['paper'] ?? null) ? $config['paper'] : 'a4',
            is_string($config['orientation'] ?? null) ? $config['orientation'] : null,
        );
        if (isset($config['margins'])) {
            $this->setMargins($config['margins']);
        }
        $this->usesDompdfMargins = (bool) ($config['dompdf_margins'] ?? false);
        $this->fontFamily = is_string($config['font'] ?? null) ? $config['font'] : 'Helvetica';
        $this->fontSize = is_numeric($config['font_size'] ?? null) ? (float) $config['font_size'] : 12.0;
        if (is_string($config['media'] ?? null)) {
            $this->setMediaType($config['media']);
        }
        $directories = $config['image_directory'] ?? [];
        // The configured ones may not exist, for example without uploads.
        $this->imageDirectories = array_values(array_filter((array) $directories, static fn(mixed $path): bool => is_string($path) && is_dir($path)));
        $this->allowsRemoteImages = (bool) ($config['remote_images'] ?? false);
        $this->throwsOnWarnings = (bool) ($config['throw_warnings'] ?? false);
    }

    /**
     * Use a Blade view.
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed> $mergeData
     */
    public function loadView(string $view, array $data = [], array $mergeData = [], ?string $encoding = null): static
    {
        return $this->loadHTML(View::make($view, $data, $mergeData)->render(), $encoding);
    }

    /**
     * @param string|null $encoding Encoding of the HTML, UTF-8 by default
     */
    public function loadHTML(string $html, ?string $encoding = null): static
    {
        if ($encoding !== null && !in_array(strtoupper($encoding), ['UTF-8', 'UTF8'], true)) {
            if (!in_array(strtoupper($encoding), array_map('strtoupper', mb_list_encodings()), true)) {
                throw new \InvalidArgumentException("Unknown encoding: $encoding");
            }
            $html = (string) mb_convert_encoding($html, 'UTF-8', $encoding);
        }
        $this->html = $html;

        return $this->changed();
    }

    /**
     * Use a local HTML file. Do not pass paths that users can choose.
     */
    public function loadFile(string $file): static
    {
        $html = is_file($file) ? file_get_contents($file) : false;
        if ($html === false) {
            throw new \InvalidArgumentException("HTML file not found: $file");
        }

        return $this->loadHTML($html);
    }

    /**
     * Set the paper. "@page { size }" in the document replaces it.
     *
     * @param string|array<array-key, mixed>|PageSize $paper Name, [width, height] or [0, 0, width, height] in points
     */
    public function setPaper(string|array|PageSize $paper, ?string $orientation = null): static
    {
        $this->paper = PaperSize::resolve($paper, $orientation);

        return $this->changed();
    }

    /**
     * Set the page margins in points. "@page { margin }" in the document replaces them.
     *
     * @param mixed $margins One number, or top, right, bottom and left with or without these names
     */
    public function setMargins(mixed $margins): static
    {
        if (!is_array($margins)) {
            $margins = array_fill(0, 4, $margins);
        }
        $result = [];
        foreach (['top', 'right', 'bottom', 'left'] as $index => $side) {
            $margin = $margins[$side] ?? $margins[$index] ?? 50;
            if (!is_numeric($margin) || $margin < 0) {
                throw new \InvalidArgumentException("The $side margin must be a positive number");
            }
            $result[] = (float) $margin;
        }
        $this->margins = $result;

        return $this->changed();
    }

    /**
     * Use the page margins that dompdf has for the same document.
     *
     * Without other rules a page then has margins of 1.2 cm, and "* { margin: 0 }"
     * or "html { margin: 0 }" removes them even if "@page" sets others.
     */
    public function useDompdfMargins(bool $use = true): static
    {
        $this->usesDompdfMargins = $use;

        return $this->changed();
    }

    /**
     * Set the media type for "@media" rules: "print", or "screen" like the default of dompdf.
     */
    public function setMediaType(string $type): static
    {
        $type = strtolower(trim($type));
        HtmlConverter::create()->setMediaType($type); // Refuses wrong values.
        $this->mediaType = $type;

        return $this->changed();
    }

    public function setDefaultFont(string $family, ?float $size = null): static
    {
        $this->fontFamily = $family;
        $this->fontSize = $size ?? $this->fontSize;

        return $this->changed();
    }

    /**
     * Allow images from directories and the ones below them, null for none.
     */
    public function setImageDirectory(?string $directory, string ...$others): static
    {
        $this->imageDirectories = $directory === null ? [] : [$directory, ...array_values($others)];

        return $this->changed();
    }

    /**
     * Allow images to be downloaded from public servers.
     */
    public function allowRemoteImages(bool $allow = true): static
    {
        $this->allowsRemoteImages = $allow;

        return $this->changed();
    }

    /**
     * Set an option by its dompdf name.
     *
     * @param string|array<string, mixed> $option
     *
     * @throws \InvalidArgumentException if the option is not known, or can not work here
     */
    public function setOption(string|array $option, mixed $value = null): static
    {
        foreach (is_array($option) ? $option : [$option => $value] as $name => $setting) {
            $key = strtolower(str_replace('_', '', $name));
            // "enable_remote" and "isRemoteEnabled" are the same.
            $key = (string) preg_replace('/^enable(.+)$/', 'is$1enabled', $key);
            match (true) {
                $key === 'isremoteenabled' => $this->allowRemoteImages((bool) $setting),
                $key === 'defaultfont' && is_string($setting) => $this->setDefaultFont($setting),
                $key === 'defaultmediatype' && is_string($setting) => $this->setMediaType($setting),
                $key === 'chroot' && (is_string($setting) || is_array($setting)) => $this->setImageDirectory(...array_values((array) $setting)),
                $key === 'defaultpapersize' && (is_string($setting) || is_array($setting)) => $this->setPaper($setting),
                $key === 'defaultpaperorientation' && is_string($setting) => $this->setPaper($this->paper, $setting),
                $key === 'isphpenabled' => $setting
                    ? throw new \InvalidArgumentException('PHP in documents is not supported. Use counter(page) in CSS, or draw on getDocument()')
                    : null,
                in_array($key, self::IGNORED_OPTIONS, true) => null,
                // Limits that are not set
                $setting === null && in_array($key, ['allowedremotehosts', 'allowedprotocols'], true) => null,
                default => throw new \InvalidArgumentException("The option \"$name\" is not known or has a wrong value"),
            };
        }

        return $this;
    }

    /**
     * @param array<string, mixed> $options
     */
    public function setOptions(array $options): static
    {
        return $this->setOption($options);
    }

    /**
     * Throw an exception if something in the HTML has no effect.
     */
    public function setWarnings(bool $warnings = true): static
    {
        $this->throwsOnWarnings = $warnings;

        return $this->changed();
    }

    /**
     * Set Title, Author, Subject, Keywords or Creator.
     *
     * @param array<string, string> $info
     */
    public function addInfo(array $info): static
    {
        foreach ($info as $name => $value) {
            $name = ucfirst(strtolower($name));
            if (!in_array($name, ['Title', 'Author', 'Subject', 'Keywords', 'Creator'], true)) {
                throw new \InvalidArgumentException("Unknown document information: $name");
            }
            $this->info[$name] = $value;
        }

        return $this->changed();
    }

    /**
     * Encrypt the PDF with AES-256.
     *
     * @param string $password Password for opening the PDF, may be empty
     * @param string $ownerPassword Password for changing the permissions. A random one is used if it is empty.
     * @param array<array-key, string> $permissions What readers may do: "print", "modify", "copy" and "add"
     */
    public function setEncryption(
        #[\SensitiveParameter]
        string $password,
        #[\SensitiveParameter]
        string $ownerPassword = '',
        array $permissions = [],
    ): static {
        $unknown = array_diff($permissions, array_keys(self::PERMISSIONS));
        if ($unknown !== []) {
            throw new \InvalidArgumentException('Unknown permission: ' . implode(', ', $unknown));
        }
        $this->encryption = [$password, $ownerPassword, $permissions];

        return $this;
    }

    /**
     * Change the converter before the HTML is converted.
     *
     * @param callable(HtmlConverter): mixed $callback
     */
    public function configure(callable $callback): static
    {
        $this->callbacks[] = $callback;

        return $this->changed();
    }

    /**
     * Get the document, for example to draw on its pages. Changes are kept for the output.
     */
    public function getDocument(): PdfDocument
    {
        return $this->document ??= $this->convert();
    }

    /**
     * Get what had no effect, such as unsupported CSS or missing images.
     *
     * @return list<string>
     */
    public function getWarnings(): array
    {
        $this->getDocument();

        return $this->warnings;
    }

    /**
     * Get the PDF as a string.
     */
    public function output(): string
    {
        $pdf = $this->getDocument()->render();
        if ($this->encryption === null) {
            return $pdf;
        }

        [$password, $ownerPassword, $permissions] = $this->encryption;
        $encryptor = (new Encryptor())
            ->loadContent($pdf)
            ->setPasswords($password, $ownerPassword === '' ? bin2hex(random_bytes(16)) : $ownerPassword)
            ->setEncryptionMode(Encryptor::AES_256)
            ->denyAllPermissions();
        foreach (array_intersect_key(self::PERMISSIONS, array_flip($permissions)) as $method) {
            $encryptor->$method();
        }

        return $encryptor->encryptToString();
    }

    /**
     * Save the PDF to a local path, or to a disk if one is given or configured.
     */
    public function save(string $filename, ?string $disk = null): static
    {
        $disk ??= $this->disk;
        $isSaved = $disk === null
            ? file_put_contents($filename, $this->output()) !== false
            : Storage::disk($disk)->put($filename, $this->output());
        if (!$isSaved) {
            throw new \RuntimeException("Could not save the PDF: $filename");
        }

        return $this;
    }

    public function download(string $filename = 'document.pdf'): Response
    {
        return PdfResponse::make($this->output(), $filename, 'attachment');
    }

    /**
     * Show the PDF in the browser.
     */
    public function stream(string $filename = 'document.pdf'): Response
    {
        return PdfResponse::make($this->output(), $filename, 'inline');
    }

    public function inline(string $filename = 'document.pdf'): Response
    {
        return $this->stream($filename);
    }

    public function toResponse($request): Response
    {
        return $this->stream();
    }

    private function changed(): static
    {
        $this->document = null;

        return $this;
    }

    private function convert(): PdfDocument
    {
        if ($this->html === null) {
            throw new \LogicException('There is no HTML yet, call loadView(), loadHTML() or loadFile()');
        }

        $html = $this->usesDompdfMargins ? DompdfMargins::apply($this->html, $this->mediaType) : $this->html;
        $margins = $this->margins ?? array_fill(0, 4, $this->usesDompdfMargins ? DompdfMargins::DEFAULT : 50.0);

        $converter = HtmlConverter::create()
            ->setPageSize($this->paper)
            ->setMargins(...$margins)
            ->setMediaType($this->mediaType)
            ->setDefaultFont($this->fontFamily, $this->fontSize)
            ->allowRemoteImages($this->allowsRemoteImages);
        if ($this->imageDirectories !== []) {
            $converter->setImageDirectory(...$this->imageDirectories);
            $html = self::makeImagesLocal($html);
        }

        $fonts = is_array($this->config['fonts'] ?? null) ? $this->config['fonts'] : [];
        $directory = $this->config['font_directory'] ?? null;
        (new FontRegistry($fonts, is_string($directory) ? $directory : null))->register($converter, $this->fontFamily . "\n" . $html);

        foreach ($this->callbacks as $callback) {
            $callback($converter);
        }

        $document = $converter->convert($html);
        $this->warnings = $converter->getWarnings();
        if ($this->throwsOnWarnings && $this->warnings !== []) {
            throw new \RuntimeException(implode("\n", $this->warnings));
        }

        $title = preg_match('/<title\b[^>]*+>([^<]*+)</i', $html, $match) === 1
            ? trim(html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'))
            : '';
        foreach ($this->info + ($title === '' || !mb_check_encoding($title, 'UTF-8') ? [] : ['Title' => $title]) as $name => $value) {
            match ($name) {
                'Title' => $document->setTitle($value),
                'Author' => $document->setAuthor($value),
                'Subject' => $document->setSubject($value),
                'Keywords' => $document->setKeywords($value),
                default => $document->setCreator($value),
            };
        }

        return $document;
    }

    /**
     * Make the addresses from asset() and "file:" paths local.
     */
    private static function makeImagesLocal(string $html): string
    {
        $address = rtrim(asset(''), '/');
        $prefixes = ['file://(?=/)'];
        if ($address !== '') {
            $prefixes[] = preg_quote($address, '~') . '(?=/)';
        }

        return (string) preg_replace(
            '~(<img\b[^>]*?\ssrc\s*=\s*["\']?\s*)(?:' . implode('|', $prefixes) . ')~i',
            '$1',
            $html,
        );
    }
}
