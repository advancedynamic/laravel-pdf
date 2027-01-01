<?php

declare(strict_types=1);

namespace PdfLib\Laravel;

use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use PdfLib\Page\PageSize;
use PdfLib\Document\PdfDocument;
use PdfLib\Export\Docx\PdfToDocxConverter;
use PdfLib\Export\Xlsx\PdfToXlsxConverter;
use PdfLib\Form\FormFiller;
use PdfLib\Form\FormFlattener;
use PdfLib\Form\FormParser;
use PdfLib\Html\HtmlConverter;
use PdfLib\Import\Docx\DocxToPdfConverter;
use PdfLib\Import\Pptx\PptxToPdfConverter;
use PdfLib\Import\Xlsx\XlsxToPdfConverter;
use PdfLib\Manipulation\Cropper;
use PdfLib\Manipulation\Merger;
use PdfLib\Manipulation\Optimizer;
use PdfLib\Manipulation\Rotator;
use PdfLib\Manipulation\Splitter;
use PdfLib\Manipulation\Stamper;
use PdfLib\Parser\PdfParser;
use PdfLib\Security\Encryption\Encryptor;
use PdfLib\Security\Signature\Signer;

/**
 * PDF Manager for Laravel.
 *
 * Provides a convenient API for working with PDFs in Laravel applications.
 */
class PdfManager
{
    /** @var array<string, mixed> */
    protected array $config;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(array $config = [])
    {
        $this->config = $config;
    }

    // =========================================================================
    // Document Creation
    // =========================================================================

    /**
     * Create a new PDF document.
     *
     * @param array<string, mixed> $options
     */
    public function create(array $options = []): PdfDocument
    {
        $options = array_merge($this->config['defaults'] ?? [], $options);

        $pdf = PdfDocument::create();

        if (isset($options['title'])) {
            $pdf->setTitle($options['title']);
        }

        if (isset($options['author'])) {
            $pdf->setAuthor($options['author']);
        }

        if (isset($options['subject'])) {
            $pdf->setSubject($options['subject']);
        }

        if (isset($options['creator'])) {
            $pdf->setCreator($options['creator']);
        }

        return $pdf;
    }

    // =========================================================================
    // Views and HTML
    // =========================================================================

    /**
     * Start a PDF from HTML with the settings of config/pdf.php.
     */
    public function html(): HtmlPdf
    {
        $config = $this->config['html'] ?? [];
        $disk = $this->config['disk'] ?? null;

        return new HtmlPdf(is_array($config) ? $config : [], is_string($disk) ? $disk : null);
    }

    /**
     * Make a PDF from a Blade view.
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed> $mergeData
     */
    public function loadView(string $view, array $data = [], array $mergeData = [], ?string $encoding = null): HtmlPdf
    {
        return $this->html()->loadView($view, $data, $mergeData, $encoding);
    }

    /**
     * Make a PDF from HTML.
     */
    public function loadHTML(string $html, ?string $encoding = null): HtmlPdf
    {
        return $this->html()->loadHTML($html, $encoding);
    }

    /**
     * Make a PDF from a local HTML file.
     */
    public function loadFile(string $file): HtmlPdf
    {
        return $this->html()->loadFile($file);
    }

    /**
     * Start a PDF from HTML with a paper size.
     *
     * @param string|array<array-key, mixed>|PageSize $paper
     */
    public function setPaper(string|array|PageSize $paper, ?string $orientation = null): HtmlPdf
    {
        return $this->html()->setPaper($paper, $orientation);
    }

    /**
     * Start a PDF from HTML with options.
     *
     * @param string|array<string, mixed> $option
     */
    public function setOption(string|array $option, mixed $value = null): HtmlPdf
    {
        return $this->html()->setOption($option, $value);
    }

    /**
     * @param array<string, mixed> $options
     */
    public function setOptions(array $options): HtmlPdf
    {
        return $this->html()->setOptions($options);
    }

    // =========================================================================
    // Loading PDFs
    // =========================================================================

    /**
     * Load and parse a PDF from a file path.
     */
    public function parse(string $path): PdfParser
    {
        return PdfParser::parseFile($path);
    }

    /**
     * Load and parse PDF content.
     */
    public function parseContent(string $content): PdfParser
    {
        return PdfParser::parseString($content);
    }

    /**
     * Load a PDF from a storage disk and parse it.
     */
    public function parseFromDisk(string $path, ?string $disk = null): PdfParser
    {
        return PdfParser::parseString($this->readFromDisk($path, $disk));
    }

    /**
     * Load a PDF from a file path, with all of its pages.
     */
    public function load(string $path, #[\SensitiveParameter] ?string $password = null): PdfDocument
    {
        return PdfDocument::load($path, $password);
    }

    /**
     * Load a PDF from a storage disk.
     */
    public function loadFromDisk(
        string $path,
        ?string $disk = null,
        #[\SensitiveParameter]
        ?string $password = null,
    ): PdfDocument {
        return $this->loadContent($this->readFromDisk($path, $disk), $password);
    }

    /**
     * Load a PDF from string content, with all of its pages.
     */
    public function loadContent(string $content, #[\SensitiveParameter] ?string $password = null): PdfDocument
    {
        return PdfDocument::loadFromString($content, $password);
    }

    // =========================================================================
    // Manipulation Tools
    // =========================================================================

    /**
     * Create a new PDF merger.
     */
    public function merger(): Merger
    {
        return new Merger();
    }

    /**
     * Create a new PDF splitter.
     */
    public function splitter(?string $path = null): Splitter
    {
        return new Splitter($path);
    }

    /**
     * Create a new PDF cropper.
     */
    public function cropper(?string $path = null): Cropper
    {
        return new Cropper($path);
    }

    /**
     * Create a new PDF rotator.
     */
    public function rotator(?string $path = null): Rotator
    {
        return new Rotator($path);
    }

    /**
     * Create a new PDF stamper (watermarks, headers, footers).
     */
    public function stamper(?string $path = null): Stamper
    {
        return new Stamper($path);
    }

    /**
     * Create a new PDF optimizer.
     */
    public function optimizer(?string $path = null): Optimizer
    {
        return new Optimizer($path);
    }

    // =========================================================================
    // Security - Encryption
    // =========================================================================

    /**
     * Create a new PDF encryptor.
     */
    public function encryptor(): Encryptor
    {
        return new Encryptor();
    }

    /**
     * Encrypt a PDF with a password.
     *
     * @param string|PdfDocument $pdf PDF content or document
     * @param string $userPassword Password for opening the PDF
     * @param string|null $ownerPassword Password for full access (defaults to user password)
     * @param string $method Encryption method: 'aes256' or 'aes128'
     */
    public function encrypt(
        string|PdfDocument $pdf,
        #[\SensitiveParameter]
        string $userPassword,
        #[\SensitiveParameter]
        ?string $ownerPassword = null,
        string $method = 'aes256',
    ): string {
        $mode = match ($method) {
            'aes256' => Encryptor::AES_256,
            'aes128' => Encryptor::AES_128,
            default => throw new \InvalidArgumentException("Unknown encryption method: $method"),
        };

        return $this->encryptor()
            ->loadContent(self::getContent($pdf))
            ->setPasswords($userPassword, $ownerPassword ?? $userPassword)
            ->setEncryptionMode($mode)
            ->encryptToString();
    }

    /**
     * Encrypt and download a PDF.
     */
    public function encryptAndDownload(
        string|PdfDocument $pdf,
        #[\SensitiveParameter]
        string $userPassword,
        string $filename = 'encrypted.pdf',
        string $method = 'aes256',
    ): Response {
        $encrypted = $this->encrypt($pdf, $userPassword, null, $method);
        return $this->download($encrypted, $filename);
    }

    // =========================================================================
    // Security - Digital Signatures
    // =========================================================================

    /**
     * Create a new PDF signer.
     */
    public function signer(): Signer
    {
        return new Signer();
    }

    /**
     * Sign a PDF with a certificate.
     *
     * @param string|PdfDocument $pdf PDF content or document
     * @param string $certificatePath Path to the certificate file (.p12, .pfx, or .pem)
     * @param string $certificatePassword Password for the certificate
     * @param array<string, mixed> $options Additional signing options
     */
    public function sign(
        string|PdfDocument $pdf,
        string $certificatePath,
        string $certificatePassword,
        array $options = [],
    ): string {
        $content = self::getContent($pdf);

        $signer = $this->signer();
        $signer->loadContent($content);
        $signer->loadCertificate($certificatePath, $certificatePassword, $options['key'] ?? null);

        if (isset($options['reason'])) {
            $signer->setReason($options['reason']);
        }

        if (isset($options['location'])) {
            $signer->setLocation($options['location']);
        }

        if (isset($options['contact'])) {
            $signer->setContactInfo($options['contact']);
        }

        return $signer->sign();
    }

    /**
     * Apply multiple signatures to a PDF using different certificates.
     *
     * Each signer uses their own certificate to sign the document sequentially.
     * Signatures are applied using PDF incremental updates (preserving previous signatures).
     *
     * @param string|PdfDocument $pdf PDF content or document
     * @param array<array{cert: string, password: string, key?: string, reason?: string, location?: string, contact?: string}> $signers
     * @return string Signed PDF content
     *
     * @example
     * ```php
     * $signed = PDF::multiSign($pdf, [
     *     ['cert' => 'approver.p12', 'password' => 'pass1', 'reason' => 'Approved'],
     *     ['cert' => 'reviewer.p12', 'password' => 'pass2', 'reason' => 'Reviewed'],
     *     ['cert' => 'manager.p12', 'password' => 'pass3', 'reason' => 'Final approval'],
     * ]);
     * ```
     */
    public function multiSign(string|PdfDocument $pdf, array $signers): string
    {
        $content = self::getContent($pdf);

        return Signer::multiSignContent($content, $signers);
    }

    /**
     * Apply multiple signatures and download.
     *
     * @param string|PdfDocument $pdf PDF content or document
     * @param array<array{cert: string, password: string, key?: string, reason?: string, location?: string}> $signers
     */
    public function multiSignAndDownload(
        string|PdfDocument $pdf,
        array $signers,
        string $filename = 'signed.pdf',
    ): Response {
        $signed = $this->multiSign($pdf, $signers);
        return $this->download($signed, $filename);
    }

    // =========================================================================
    // Form Handling
    // =========================================================================

    /**
     * Create a form filler for an existing PDF.
     */
    public function formFiller(string $path): FormFiller
    {
        return FormFiller::load($path);
    }

    /**
     * Create a form filler from PDF content.
     */
    public function formFillerFromContent(string $content): FormFiller
    {
        return FormFiller::loadContent($content);
    }

    /**
     * Create a form filler from storage.
     */
    public function formFillerFromDisk(string $path, ?string $disk = null): FormFiller
    {
        return $this->formFillerFromContent($this->readFromDisk($path, $disk));
    }

    /**
     * Fill a PDF form with data.
     *
     * @param string $path Path to the PDF form
     * @param array<string, mixed> $data Field name => value mapping
     * @param bool $flatten Whether to flatten the form after filling
     */
    public function fillForm(string $path, array $data, bool $flatten = false): string
    {
        $filler = $this->formFiller($path);

        foreach ($data as $field => $value) {
            $filler->setFieldValue($field, $value);
        }

        $result = $filler->fill();

        if ($flatten) {
            return FormFlattener::fromContent($result)->flattenAll()->getContent();
        }

        return $result;
    }

    /**
     * Get form fields from a PDF.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getFormFields(string $path): array
    {
        $fields = [];
        foreach ($this->formParser($path)->getFields() as $field) {
            $fields[$field->getName()] = $field->toArray();
        }

        return $fields;
    }

    // =========================================================================
    // Form Parsing (Coordinate Extraction)
    // =========================================================================

    /**
     * Create a form parser to extract field coordinates.
     */
    public function formParser(string $path): FormParser
    {
        return FormParser::fromFile($path);
    }

    /**
     * Create a form parser from PDF content.
     */
    public function formParserFromContent(string $content): FormParser
    {
        return FormParser::fromString($content);
    }

    /**
     * Create a form parser from storage disk.
     */
    public function formParserFromDisk(string $path, ?string $disk = null): FormParser
    {
        return FormParser::fromString($this->readFromDisk($path, $disk));
    }

    /**
     * Extract field coordinates from a PDF.
     *
     * @return array<string, array{x: float, y: float, width: float, height: float, page: int, type: string}>
     */
    public function extractFieldCoordinates(string $path): array
    {
        $parser = $this->formParser($path);
        $fields = $parser->getFields();
        $coordinates = [];

        foreach ($fields as $field) {
            $rect = $field->getRect();
            $coordinates[$field->getName()] = [
                'x' => $rect[0],
                'y' => $rect[1],
                'width' => $rect[2] - $rect[0],
                'height' => $rect[3] - $rect[1],
                'page' => $field->getPage(),
                'type' => $field->getFieldType(),
            ];
        }

        return $coordinates;
    }

    // =========================================================================
    // HTML to PDF Conversion
    // =========================================================================

    /**
     * Create an HTML to PDF converter.
     */
    public function htmlConverter(): HtmlConverter
    {
        return HtmlConverter::create();
    }

    /**
     * Convert HTML string to PDF.
     *
     * @param array<string, mixed> $options pageSize, orientation, margins (top, right, bottom, left)
     *                                      and font (family, size)
     */
    public function htmlToPdf(string $html, array $options = []): PdfDocument
    {
        return $this->createHtmlPdf($html, $options)->getDocument();
    }

    /**
     * Convert HTML string to PDF and save to a local file.
     *
     * @param array<string, mixed> $options See htmlToPdf()
     */
    public function htmlToPdfFile(string $html, string $outputPath, array $options = []): void
    {
        $this->htmlToPdf($html, $options)->save($outputPath);
    }

    /**
     * Convert HTML string to PDF and return as download response.
     *
     * @param array<string, mixed> $options
     */
    public function htmlToPdfDownload(string $html, string $filename = 'document.pdf', array $options = []): Response
    {
        $pdf = $this->htmlToPdf($html, $options);
        return $this->download($pdf, $filename);
    }

    /**
     * Convert HTML string to PDF and return as inline response.
     *
     * @param array<string, mixed> $options
     */
    public function htmlToPdfInline(string $html, string $filename = 'document.pdf', array $options = []): Response
    {
        $pdf = $this->htmlToPdf($html, $options);
        return $this->inline($pdf, $filename);
    }

    // =========================================================================
    // Import Converters (Office to PDF)
    // =========================================================================

    /**
     * Create a DOCX to PDF converter.
     */
    public function docxConverter(): DocxToPdfConverter
    {
        return DocxToPdfConverter::create();
    }

    /**
     * Convert DOCX file to PDF.
     *
     * @param array<string, mixed> $options Converter options
     */
    public function docxToPdf(string $docxPath, array $options = []): PdfDocument
    {
        $converter = $this->docxConverter();

        if (isset($options['pageSize'])) {
            $converter->setPageSize(PaperSize::resolve($options['pageSize']));
        }

        if (isset($options['margins'])) {
            $margins = $options['margins'];
            $converter->setMargins(
                $margins['top'] ?? 50,
                $margins['right'] ?? 50,
                $margins['bottom'] ?? 50,
                $margins['left'] ?? 50,
            );
        }

        if (isset($options['font'])) {
            $converter->setDefaultFont(
                $options['font']['family'] ?? 'Helvetica',
                $options['font']['size'] ?? 12,
            );
        }

        if (isset($options['pages'])) {
            $converter->setPages($options['pages']);
        }

        return $converter->toPdfDocument($docxPath);
    }

    /**
     * Convert DOCX file to PDF and save to file.
     *
     * @param array<string, mixed> $options
     */
    public function docxToPdfFile(string $docxPath, string $outputPath, array $options = []): void
    {
        $pdf = $this->docxToPdf($docxPath, $options);
        $pdf->save($outputPath);
    }

    /**
     * Convert DOCX file to PDF and return as download response.
     *
     * @param array<string, mixed> $options
     */
    public function docxToPdfDownload(string $docxPath, string $filename = 'document.pdf', array $options = []): Response
    {
        $pdf = $this->docxToPdf($docxPath, $options);
        return $this->download($pdf, $filename);
    }

    /**
     * Create an XLSX to PDF converter.
     */
    public function xlsxConverter(): XlsxToPdfConverter
    {
        return XlsxToPdfConverter::create();
    }

    /**
     * Convert XLSX file to PDF.
     *
     * @param array<string, mixed> $options Converter options
     */
    public function xlsxToPdf(string $xlsxPath, array $options = []): PdfDocument
    {
        $converter = $this->xlsxConverter();

        if (isset($options['pageSize'])) {
            $converter->setPageSize(PaperSize::resolve($options['pageSize']));
        }

        if (isset($options['landscape'])) {
            $converter->setLandscape($options['landscape']);
        }

        if (isset($options['margins'])) {
            $margins = $options['margins'];
            $converter->setMargins(
                $margins['top'] ?? 50,
                $margins['right'] ?? 50,
                $margins['bottom'] ?? 50,
                $margins['left'] ?? 50,
            );
        }

        if (isset($options['font'])) {
            $converter->setDefaultFont(
                $options['font']['family'] ?? 'Helvetica',
                $options['font']['size'] ?? 10,
            );
        }

        if (isset($options['sheets'])) {
            $converter->setSheets($options['sheets']);
        }

        if (isset($options['gridlines'])) {
            $converter->showGridlines($options['gridlines']);
        }

        if (isset($options['headers'])) {
            $converter->showHeaders($options['headers']);
        }

        if (isset($options['sheetPerPage'])) {
            $converter->setSheetPerPage($options['sheetPerPage']);
        }

        return $converter->toPdfDocument($xlsxPath);
    }

    /**
     * Convert XLSX file to PDF and save to file.
     *
     * @param array<string, mixed> $options
     */
    public function xlsxToPdfFile(string $xlsxPath, string $outputPath, array $options = []): void
    {
        $pdf = $this->xlsxToPdf($xlsxPath, $options);
        $pdf->save($outputPath);
    }

    /**
     * Convert XLSX file to PDF and return as download response.
     *
     * @param array<string, mixed> $options
     */
    public function xlsxToPdfDownload(string $xlsxPath, string $filename = 'spreadsheet.pdf', array $options = []): Response
    {
        $pdf = $this->xlsxToPdf($xlsxPath, $options);
        return $this->download($pdf, $filename);
    }

    /**
     * Create a PPTX to PDF converter.
     */
    public function pptxConverter(): PptxToPdfConverter
    {
        return PptxToPdfConverter::create();
    }

    /**
     * Convert PPTX file to PDF.
     *
     * @param array<string, mixed> $options Converter options
     */
    public function pptxToPdf(string $pptxPath, array $options = []): PdfDocument
    {
        $converter = $this->pptxConverter();

        if (isset($options['pageSize'])) {
            $converter->setPageSize(PaperSize::resolve($options['pageSize']));
        }

        if (isset($options['margins'])) {
            $margins = $options['margins'];
            $converter->setMargins(
                $margins['top'] ?? 30,
                $margins['right'] ?? 30,
                $margins['bottom'] ?? 30,
                $margins['left'] ?? 30,
            );
        }

        if (isset($options['slides'])) {
            $converter->setSlides($options['slides']);
        }

        if (isset($options['slideNumbers'])) {
            $converter->includeSlideNumbers($options['slideNumbers']);
        }

        if (isset($options['handout'])) {
            $converter->setHandoutMode($options['handout']);
        }

        return $converter->toPdfDocument($pptxPath);
    }

    /**
     * Convert PPTX file to PDF and save to file.
     *
     * @param array<string, mixed> $options
     */
    public function pptxToPdfFile(string $pptxPath, string $outputPath, array $options = []): void
    {
        $pdf = $this->pptxToPdf($pptxPath, $options);
        $pdf->save($outputPath);
    }

    /**
     * Convert PPTX file to PDF and return as download response.
     *
     * @param array<string, mixed> $options
     */
    public function pptxToPdfDownload(string $pptxPath, string $filename = 'presentation.pdf', array $options = []): Response
    {
        $pdf = $this->pptxToPdf($pptxPath, $options);
        return $this->download($pdf, $filename);
    }

    // =========================================================================
    // Export Converters (PDF to Office)
    // =========================================================================

    /**
     * Create a PDF to DOCX converter.
     */
    public function pdfToDocxConverter(): PdfToDocxConverter
    {
        return PdfToDocxConverter::create();
    }

    /**
     * Convert PDF to DOCX.
     *
     * @param array<string, mixed> $options Converter options
     */
    public function pdfToDocx(string $pdfPath, string $outputPath, array $options = []): void
    {
        $this->createDocxExporter($options)->convert($pdfPath, $outputPath);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function createDocxExporter(array $options): PdfToDocxConverter
    {
        $converter = $this->pdfToDocxConverter();

        if (isset($options['preserveFormatting'])) {
            $converter->preserveLayout($options['preserveFormatting']);
        }

        if (isset($options['preserveImages'])) {
            $converter->extractImages($options['preserveImages']);
        }

        if (isset($options['pages'])) {
            $converter->setPages($options['pages']);
        }

        return $converter;
    }

    /**
     * Convert PDF to DOCX and return as download response.
     *
     * @param array<string, mixed> $options
     */
    public function pdfToDocxDownload(string $pdfPath, string $filename = 'document.docx', array $options = []): Response
    {
        return PdfResponse::make(
            $this->createDocxExporter($options)->convertToString($pdfPath),
            $filename,
            'attachment',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        );
    }

    /**
     * Create a PDF to XLSX converter.
     */
    public function pdfToXlsxConverter(): PdfToXlsxConverter
    {
        return PdfToXlsxConverter::create();
    }

    /**
     * Convert PDF to XLSX.
     *
     * @param array<string, mixed> $options Converter options
     */
    public function pdfToXlsx(string $pdfPath, string $outputPath, array $options = []): void
    {
        $this->createXlsxExporter($options)->convert($pdfPath, $outputPath);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function createXlsxExporter(array $options): PdfToXlsxConverter
    {
        $converter = $this->pdfToXlsxConverter();

        if (isset($options['detectTables'])) {
            $converter->detectTables($options['detectTables']);
        }

        if (isset($options['pages'])) {
            $converter->setPages($options['pages']);
        }

        return $converter;
    }

    /**
     * Convert PDF to XLSX and return as download response.
     *
     * @param array<string, mixed> $options
     */
    public function pdfToXlsxDownload(string $pdfPath, string $filename = 'spreadsheet.xlsx', array $options = []): Response
    {
        return PdfResponse::make(
            $this->createXlsxExporter($options)->convertToString($pdfPath),
            $filename,
            'attachment',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        );
    }

    // =========================================================================
    // Response Helpers
    // =========================================================================

    /**
     * Generate a download response for a PDF.
     *
     * @param string|PdfDocument $pdf PDF content or document
     */
    public function download(string|PdfDocument $pdf, string $filename = 'document.pdf'): Response
    {
        return PdfResponse::make(self::getContent($pdf), $filename, 'attachment');
    }

    /**
     * Generate an inline response for a PDF (display in browser).
     *
     * @param string|PdfDocument $pdf PDF content or document
     */
    public function inline(string|PdfDocument $pdf, string $filename = 'document.pdf'): Response
    {
        return PdfResponse::make(self::getContent($pdf), $filename, 'inline');
    }

    /**
     * Alias for inline() - stream PDF to browser.
     *
     * @param string|PdfDocument $pdf PDF content or document
     */
    public function stream(string|PdfDocument $pdf, string $filename = 'document.pdf'): Response
    {
        return $this->inline($pdf, $filename);
    }

    // =========================================================================
    // Storage Helpers
    // =========================================================================

    /**
     * Store a PDF to a storage disk.
     *
     * @param string|PdfDocument $pdf PDF content or document
     */
    public function store(string|PdfDocument $pdf, string $path, ?string $disk = null): bool
    {
        return Storage::disk($this->getDisk($disk))->put($path, self::getContent($pdf));
    }

    // =========================================================================
    // Quick Operations
    // =========================================================================

    /**
     * Merge multiple PDF files.
     *
     * @param array<string> $files Array of file paths
     */
    public function merge(array $files): Merger
    {
        $merger = $this->merger();

        foreach ($files as $file) {
            $merger->addFile($file);
        }

        return $merger;
    }

    /**
     * Quick method to merge and get content.
     *
     * @param array<string> $files Array of file paths
     */
    public function mergeFiles(array $files): string
    {
        return $this->merge($files)->merge();
    }

    /**
     * Quick method to merge and download.
     *
     * @param array<string> $files Array of file paths
     */
    public function mergeAndDownload(array $files, string $filename = 'merged.pdf'): Response
    {
        $content = $this->mergeFiles($files);
        return $this->download($content, $filename);
    }

    /**
     * Quick method to merge and store.
     *
     * @param array<string> $files Array of file paths
     */
    public function mergeAndStore(array $files, string $path, ?string $disk = null): bool
    {
        $content = $this->mergeFiles($files);
        return $this->store($content, $path, $disk);
    }

    /**
     * Optimize a PDF for smaller file size.
     *
     * @param string|PdfDocument $pdf PDF content or document
     * @param string $level Optimization level: 'minimal', 'standard', 'maximum'
     */
    public function optimize(string|PdfDocument $pdf, string $level = 'standard'): string
    {
        return $this->optimizer()
            ->loadContent(self::getContent($pdf))
            ->setLevel(match ($level) {
                'minimal' => Optimizer::LEVEL_MINIMAL,
                'standard' => Optimizer::LEVEL_STANDARD,
                'maximum' => Optimizer::LEVEL_MAXIMUM,
                default => throw new \InvalidArgumentException("Unknown optimization level: $level"),
            })
            ->optimize();
    }

    /**
     * Add watermark to a PDF.
     *
     * @param string|PdfDocument $pdf PDF content or document
     * @param string $text Watermark text
     * @param array<string, mixed> $options rotation, opacity, and the options of Stamper, such as
     *                                      fontSize, color (three numbers from 0 to 1) and pages
     */
    public function watermark(string|PdfDocument $pdf, string $text, array $options = []): string
    {
        $options += ['rotation' => 45, 'opacity' => 0.3, 'fontSize' => 60, 'color' => [0.78, 0.78, 0.78]];

        return $this->stamper()
            ->loadContent(self::getContent($pdf))
            ->addWatermark($text, config: $options)
            ->apply()
            ->render();
    }

    /**
     * Add page numbers to a PDF.
     *
     * @param string|PdfDocument $pdf PDF content or document
     * @param string $format Page number format (use {n} or {page} for current, {total} for total)
     * @param string $position Position: 'bottom-center', 'bottom-right', 'bottom-left', 'top-center', 'top-right', 'top-left'
     */
    public function addPageNumbers(
        string|PdfDocument $pdf,
        string $format = 'Page {n} of {total}',
        string $position = 'bottom-center',
    ): string {
        return $this->stamper()
            ->loadContent(self::getContent($pdf))
            ->addPageNumbers(str_replace('{n}', '{page}', $format), $position)
            ->apply()
            ->render();
    }

    private static function getContent(string|PdfDocument $pdf): string
    {
        return $pdf instanceof PdfDocument ? $pdf->render() : $pdf;
    }

    private function getDisk(?string $disk): ?string
    {
        $disk ??= $this->config['disk'] ?? null;

        // Laravel uses the default disk for null.
        return is_string($disk) ? $disk : null;
    }

    private function readFromDisk(string $path, ?string $disk): string
    {
        return Storage::disk($this->getDisk($disk))->get($path)
            ?? throw new \RuntimeException("Could not read PDF from disk: {$path}");
    }

    /**
     * @param array<string, mixed> $options
     */
    private function createHtmlPdf(string $html, array $options): HtmlPdf
    {
        $pdf = $this->loadHTML($html);
        if (isset($options['pageSize']) || isset($options['orientation'])) {
            $pdf->setPaper($options['pageSize'] ?? 'a4', $options['orientation'] ?? null);
        }
        if (isset($options['margins'])) {
            $pdf->setMargins($options['margins']);
        }
        if (isset($options['font'])) {
            $pdf->setDefaultFont($options['font']['family'] ?? 'Helvetica', $options['font']['size'] ?? 12);
        }

        return $pdf;
    }
}
