<?php

declare(strict_types=1);

namespace PdfLib\Laravel;

/**
 * Finds the page margins that dompdf would use.
 *
 * In dompdf the page is the "html" element, so a rule like "* { margin: 0 }"
 * also removes the margins of the page, even if there is an "@page" rule. In
 * CSS, and in pdf-lib, the margins of "@page" do not depend on other rules.
 *
 * @internal
 */
final class DompdfMargins
{
    /** Margin of a page without any rule, 1.2 cm in points */
    public const DEFAULT = 34.016;

    /**
     * Add a rule with these margins to the HTML, if the page has others.
     */
    public static function apply(string $html): string
    {
        if (preg_match_all('/<style\b[^>]*+>(.*?)<\/style/is', $html, $matches) < 1) {
            return $html;
        }
        $css = (string) preg_replace('/\/\*.*?\*\//s', '', implode("\n", $matches[1]));

        // "html" and ":root" win against "*", wherever they are.
        $margins = ['all' => '', 'root' => ''];
        preg_match_all('/([^{};]++)\{([^{}]*+)\}/', $css, $rules, PREG_SET_ORDER);
        foreach ($rules as [, $selectors, $declarations]) {
            $selectors = array_map(static fn(string $selector): string => strtolower(trim($selector)), explode(',', $selectors));
            if ($selectors[0] === '@page' && preg_match('/margin[^;]*!\s*important/i', $declarations) === 1) {
                return $html;
            }
            $level = match (true) {
                array_intersect($selectors, ['html', ':root']) !== [] => 'root',
                in_array('*', $selectors, true) => 'all',
                default => null,
            };
            if ($level === null) {
                continue;
            }
            preg_match_all('/(?<![\w-])margin(?:-(?:top|right|bottom|left))?\s*+:[^;]++/i', $declarations, $found);
            foreach ($found[0] as $declaration) {
                $margins[$level] .= $declaration . ';';
            }
        }

        // The converter adds the space of "html" to that of "body", dompdf has used it for the page.
        $rules = ':root { margin: 0 !important; padding: 0 !important }';
        $declarations = $margins['all'] . $margins['root'];
        if ($declarations !== '') {
            $rules = "@page { $declarations } $rules";
        }

        return "$html<style>$rules</style>";
    }
}
