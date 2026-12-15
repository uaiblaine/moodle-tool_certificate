<?php
// This file is part of the tool_certificate plugin for Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace certificateelement_paragraph\local;

/**
 * Reduces a paragraph's HTML to the tags and inline styles a certificate prints.
 *
 * An allowlist: any other element is unwrapped (its text kept), the elements in {@see self::DROPPED} go
 * with their content, every attribute but `style` goes, and a style keeps only the properties of
 * {@see self::PROPERTIES} whose value matches. That leaves TCPDF nothing to fetch (no image, link or
 * table) and no size that ignores the shrinking of the font: a font size is relative, at most
 * {@see self::MAX_RELATIVE_FONT_SIZE} times the element's, and only the outermost one is kept, so sizes do not multiply.
 * So that pasted text does not run together, an element of {@see self::BLOCKS} becomes a `div`, one of
 * {@see self::ROWS} starts on a new line, and the cells of a row are kept apart by a space.
 *
 * @package    certificateelement_paragraph
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class html_sanitiser {
    /** @var string[] the elements kept */
    public const TAGS = ['b', 'br', 'div', 'em', 'i', 'p', 'small', 'span', 'strong', 'sub', 'sup', 'u'];

    /** @var string[] the elements kept as a `div`: a block of its own, without its look */
    public const BLOCKS = [
        'address', 'article', 'aside', 'blockquote', 'center', 'details', 'dl', 'fieldset', 'figcaption', 'figure',
        'footer', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'legend', 'main', 'menu', 'nav', 'ol', 'pre', 'section',
        'summary', 'table', 'ul',
    ];

    /**
     * @var string[] the elements of a list or table that each start a line. Only a line break, not a `div`: TCPDF
     *     leaves an empty line between one `div` and the next
     */
    public const ROWS = ['caption', 'dd', 'dt', 'li', 'tr'];

    /** @var string[] the blocks made of {@see self::ROWS}: their first row needs no line break */
    private const LISTS = ['dl', 'menu', 'ol', 'table', 'ul'];

    /** @var string[] the elements removed with their content */
    public const DROPPED = [
        'audio', 'button', 'canvas', 'embed', 'form', 'head', 'iframe', 'img', 'input', 'link', 'math', 'meta',
        'noscript', 'object', 'picture', 'script', 'select', 'style', 'svg', 'template', 'textarea', 'title', 'video',
    ];

    /** @var array the style properties kept, each with the pattern its value must match */
    public const PROPERTIES = [
        'color' => '/^(#[0-9a-f]{3}|#[0-9a-f]{6}|[a-z]{3,20}|rgb\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*\))$/iD',
        'font-size' => '/^(\d{1,3}(\.\d{1,2})?%|\d(\.\d{1,2})?em)$/D',
        'font-style' => '/^(normal|italic|oblique)$/iD',
        'font-weight' => '/^(normal|bold|bolder|lighter|[1-9]00)$/iD',
        'line-height' => '/^\d(\.\d{1,2})?$/D',
        'text-align' => '/^(left|center|right|justify)$/iD',
        'text-decoration' => '/^(none|underline|line-through|overline)$/iD',
        'text-transform' => '/^(none|uppercase|lowercase|capitalize)$/iD',
    ];

    /** @var float the largest relative font size, as a multiple of the element's */
    public const MAX_RELATIVE_FONT_SIZE = 5.0;

    /**
     * Returns the HTML with only the allowed tags and styles.
     *
     * @param string $html the HTML, already cleaned by core's format_text()
     * @return string
     */
    public static function clean(string $html): string {
        if (trim($html) === '') {
            return '';
        }
        $document = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML(
            '<?xml encoding="UTF-8"?><div>' . $html . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = null;
        foreach ($document->childNodes as $node) {
            if ($node instanceof \DOMElement) {
                $root = $node;
                break;
            }
        }
        if ($root === null) {
            return '';
        }
        self::clean_children($root);

        $clean = '';
        foreach ($root->childNodes as $node) {
            $clean .= $document->saveHTML($node);
        }
        return $clean;
    }

    /**
     * Cleans the children of a node, depth first.
     *
     * @param \DOMNode $parent the node
     * @param bool $sized whether an ancestor already sets a font size: relative sizes would multiply, so only the
     *     outermost one is kept
     */
    private static function clean_children(\DOMNode $parent, bool $sized = false): void {
        // A copy of the list: the loop removes and moves nodes.
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if ($node instanceof \DOMText && !$node instanceof \DOMCdataSection) {
                continue;
            }
            if (!$node instanceof \DOMElement) {
                // Comments, processing instructions and character data sections.
                $parent->removeChild($node);
                continue;
            }
            $tag = strtolower($node->nodeName);
            if (in_array($tag, self::DROPPED, true)) {
                $parent->removeChild($node);
                continue;
            }
            $list = in_array($tag, self::LISTS, true);
            if (in_array($tag, self::BLOCKS, true)) {
                $tag = 'div';
            } else if ($tag === 'hr') {
                $tag = 'br';
            }
            if (!in_array($tag, self::TAGS, true)) {
                if (in_array($tag, self::ROWS, true)) {
                    $node->insertBefore($node->ownerDocument->createElement('br'), $node->firstChild);
                } else if (($tag === 'td' || $tag === 'th') && $node->nextElementSibling !== null) {
                    $node->appendChild($node->ownerDocument->createTextNode(' '));
                }
                // Unwrapped: its children take its place, under the same ancestors.
                self::clean_children($node, $sized);
                while ($node->firstChild) {
                    $parent->insertBefore($node->firstChild, $node);
                }
                $parent->removeChild($node);
                continue;
            }
            $style = self::clean_style($node->getAttribute('style'), !$sized);
            self::clean_children($node, $sized || str_contains($style, 'font-size:'));
            // A new element of the same name, so no attribute of the old one survives, namespaced ones included.
            $clean = $node->ownerDocument->createElement($tag);
            while ($node->firstChild) {
                $clean->appendChild($node->firstChild);
            }
            if ($style !== '') {
                $clean->setAttribute('style', $style);
            }
            if ($list) {
                self::drop_leading_break($clean);
            }
            $parent->replaceChild($clean, $node);
        }
    }

    /**
     * Removes the line break a block starts with, if it does.
     *
     * @param \DOMElement $block the block, already cleaned
     */
    private static function drop_leading_break(\DOMElement $block): void {
        foreach ($block->childNodes as $node) {
            if ($node instanceof \DOMText && trim($node->data) === '') {
                continue;
            }
            if ($node->nodeName === 'br') {
                $block->removeChild($node);
            }
            return;
        }
    }

    /**
     * Keeps the allowed properties of an inline style.
     *
     * @param string $style the style attribute
     * @param bool $sizeallowed whether a font size may be kept
     * @return string the allowed declarations, `property: value;` each, or ''
     */
    public static function clean_style(string $style, bool $sizeallowed = true): string {
        $kept = [];
        foreach (explode(';', $style) as $declaration) {
            if (!str_contains($declaration, ':')) {
                continue;
            }
            [$property, $value] = array_map('trim', explode(':', $declaration, 2));
            $property = strtolower($property);
            if (!isset(self::PROPERTIES[$property]) || !preg_match(self::PROPERTIES[$property], $value)) {
                continue;
            }
            if ($property === 'font-size' && (!$sizeallowed || self::relative_size($value) > self::MAX_RELATIVE_FONT_SIZE)) {
                continue;
            }
            $kept[$property] = $property . ': ' . $value . ';';
        }
        return implode(' ', $kept);
    }

    /**
     * Returns a relative font size as a multiple of the element's.
     *
     * @param string $value a value matching the `font-size` pattern
     * @return float
     */
    private static function relative_size(string $value): float {
        if (str_ends_with($value, '%')) {
            return (float) substr($value, 0, -1) / 100;
        }
        return (float) substr($value, 0, -2);
    }
}
