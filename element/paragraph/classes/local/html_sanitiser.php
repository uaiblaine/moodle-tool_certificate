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
 * Reduces a paragraph's HTML to the tags, attributes and inline styles a certificate prints.
 *
 * An allowlist: any other element is unwrapped (its text kept), the elements in {@see self::DROPPED} go
 * with their content, and a style keeps only the properties of {@see self::PROPERTIES} whose value matches.
 * The only attributes besides `style` are a table's `border` and a cell's `colspan` and width in percent. That
 * leaves TCPDF nothing to fetch (no image or link) and no size that ignores the shrinking of the font: a font
 * size is relative, from {@see self::MIN_RELATIVE_FONT_SIZE} to {@see self::MAX_RELATIVE_FONT_SIZE} times the
 * element's, and only the outermost one is kept, so sizes do not multiply. A line height is at least
 * {@see self::MIN_LINE_HEIGHT}: a text too small to read, or lines drawn over each other, would be printed on a
 * certificate nobody can read whole.
 *
 * Lists and tables are kept in the shape TCPDF can draw, since it raises PHP errors on an item, row or cell out
 * of place and loses cells of uneven rows: see {@see self::fix_table()}. A table's sections go and its rows
 * stay: TCPDF repeats a `thead` on each page, and runs out of memory on a table that is nothing else. A cell
 * holds lines of text only: TCPDF can loop for ever on a span of rows or a list in a cell. What cannot be kept
 * becomes lines of text, so that nothing runs together. A list is drawn as one only where there is room for it,
 * which the printer asks with {@see self::list_depth()} before it calls {@see self::lists_to_lines()}.
 *
 * @package    certificateelement_paragraph
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class html_sanitiser {
    /** @var string[] the elements kept */
    public const TAGS = [
        'b', 'br', 'div', 'em', 'i', 'li', 'ol', 'p', 'small', 'span', 'strong', 'sub', 'sup', 'table', 'td', 'th',
        'tr', 'u', 'ul',
    ];

    /** @var string[] the elements kept as a `div`: a block of its own, without its look */
    public const BLOCKS = [
        'address', 'article', 'aside', 'blockquote', 'caption', 'center', 'details', 'dl', 'fieldset', 'figcaption',
        'figure', 'footer', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'legend', 'main', 'menu', 'nav', 'pre',
        'section', 'summary',
    ];

    /**
     * @var string[] the elements of a term list that each start a line. Only a line break, not a `div`: TCPDF
     *     leaves an empty line between one `div` and the next
     */
    public const ROWS = ['dd', 'dt'];

    /** @var string[] the blocks made of lines: their first line needs no line break */
    private const LISTS = ['dl', 'menu'];

    /** @var string[] the elements a table's columns are read from, removed once read */
    private const COLUMNS = ['col', 'colgroup'];

    /** @var int the most columns a table may have, and the most a cell may span */
    public const MAX_COLUMNS = 20;

    /**
     * @var int the most cells the tables of a text may hold together, the empty ones that fill short rows
     *     included: TCPDF's memory grows with them
     */
    public const MAX_CELLS = 1000;

    /** @var array the parts of a table, each with the element it must be a child of */
    private const PARTS = ['tr' => ['table'], 'td' => ['tr'], 'th' => ['tr']];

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

    /** @var float the padding of a table's cells when the text sets none, in CSS pixels */
    public const DEFAULT_PADDING = 2.0;

    /** @var float the largest padding of a table's cells, in CSS pixels: a larger one is cut to it */
    public const MAX_PADDING = 40.0;

    /** @var string the attribute that carries a cell's padding to its table, removed before the text is returned */
    private const CELL_PADDING = 'data-cellpadding';

    /** @var float the largest relative font size, as a multiple of the element's */
    public const MAX_RELATIVE_FONT_SIZE = 5.0;

    /** @var float the smallest relative font size, as a multiple of the element's */
    public const MIN_RELATIVE_FONT_SIZE = 0.25;

    /** @var float the smallest line height, as a multiple of the font size */
    public const MIN_LINE_HEIGHT = 0.5;

    /**
     * Returns the HTML with only the allowed tags and styles.
     *
     * @param string $html the HTML, already cleaned by core's format_text()
     * @param bool $sizes whether font sizes may be kept: not for a value that prints inside another text
     * @return string
     */
    public static function clean(string $html, bool $sizes = true): string {
        $root = self::parse($html);
        if ($root === null) {
            return '';
        }
        self::clean_children($root, !$sizes);
        // Lists before the tables, so a cell is flattened without empty items, and after, for what the tables left.
        self::fix_lists($root);
        self::fix_tables($root);
        self::fix_lists($root);
        return self::serialise($root);
    }

    /**
     * Returns how many lists deep a text goes.
     *
     * @param string $html a text this class cleaned
     * @return int 0 without lists
     */
    public static function list_depth(string $html): int {
        preg_match_all('~<(/?)(?:ol|ul)\b~', $html, $matches);
        $depth = 0;
        $deepest = 0;
        foreach ($matches[1] as $slash) {
            $depth += $slash === '' ? 1 : -1;
            $deepest = max($deepest, $depth);
        }
        return $deepest;
    }

    /**
     * Writes every list of a text as lines, items with a bullet or their number, indented by their level.
     *
     * @param string $html a text this class cleaned
     * @return string
     */
    public static function lists_to_lines(string $html): string {
        $root = self::parse($html);
        if ($root === null) {
            return '';
        }
        self::flatten_blocks($root, './/li|.//ol|.//ul');
        return self::serialise($root);
    }

    /**
     * Reads HTML into a `div` that holds it.
     *
     * @param string $html the HTML
     * @return \DOMElement|null null when there is nothing in it
     */
    private static function parse(string $html): ?\DOMElement {
        if (trim($html) === '') {
            return null;
        }
        $document = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML(
            '<?xml encoding="UTF-8"?><div>' . $html . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        foreach ($document->childNodes as $node) {
            if ($node instanceof \DOMElement) {
                return $node;
            }
        }
        return null;
    }

    /**
     * Returns what a parsed `div` holds as HTML.
     *
     * @param \DOMElement $root the element {@see self::parse()} returned
     * @return string
     */
    private static function serialise(\DOMElement $root): string {
        $html = '';
        foreach ($root->childNodes as $node) {
            $html .= $root->ownerDocument->saveHTML($node);
        }
        return $html;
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
            if (!in_array($tag, self::TAGS, true) && !in_array($tag, self::COLUMNS, true)) {
                if (in_array($tag, self::ROWS, true)) {
                    $node->insertBefore($node->ownerDocument->createElement('br'), $node->firstChild);
                }
                // Unwrapped: its children take its place, under the same ancestors.
                self::clean_children($node, $sized);
                self::unwrap($node);
                continue;
            }
            $style = self::clean_style($node->getAttribute('style'), !$sized);
            $attributes = self::clean_attributes($node, $tag);
            self::clean_children($node, $sized || str_contains($style, 'font-size:'));
            // A new element of the same name, so no attribute of the old one survives, namespaced ones included.
            $clean = $node->ownerDocument->createElement($tag);
            while ($node->firstChild) {
                $clean->appendChild($node->firstChild);
            }
            if ($style !== '') {
                $clean->setAttribute('style', $style);
            }
            foreach ($attributes as $name => $value) {
                $clean->setAttribute($name, $value);
            }
            if ($list) {
                self::drop_leading_break($clean);
            }
            $parent->replaceChild($clean, $node);
        }
    }

    /**
     * Returns the attributes an element keeps besides its style, their values rebuilt.
     *
     * @param \DOMElement $element the element as written
     * @param string $tag the name it keeps
     * @return array name => value
     */
    private static function clean_attributes(\DOMElement $element, string $tag): array {
        $attributes = [];
        if ($tag === 'table' && (int) $element->getAttribute('border') > 0) {
            $attributes['border'] = '1';
        }
        if ($tag === 'table') {
            $padding = self::padding($element->getAttribute('cellpadding'), $element->getAttribute('style'));
            if ($padding !== '') {
                $attributes['cellpadding'] = $padding;
            }
        }
        if ($tag === 'td' || $tag === 'th') {
            $padding = self::padding('', $element->getAttribute('style'));
            if ($padding !== '') {
                $attributes[self::CELL_PADDING] = $padding;
            }
            foreach (['colspan', 'rowspan'] as $name) {
                $span = (int) $element->getAttribute($name);
                if ($span > 1) {
                    $attributes[$name] = (string) min($span, self::MAX_COLUMNS);
                }
            }
        }
        if ($tag === 'td' || $tag === 'th' || $tag === 'col') {
            $width = self::percent_width($element);
            if ($width !== '') {
                $attributes['width'] = $width;
            }
        }
        return $attributes;
    }

    /**
     * Returns the padding an element asks for, in CSS pixels, from its style or its attribute.
     *
     * TCPDF pads every cell of a table alike, so a table has one value: with several (`padding: 4px 10px`) the
     * first is kept. Pixels, points and millimetres are read, and a bare number is pixels, as in HTML's
     * `cellpadding`; any other unit is dropped, since a size relative to the font or the box has nothing to be
     * relative to here. A value above {@see self::MAX_PADDING} is cut to it.
     *
     * @param string $attribute the value of the `cellpadding` attribute, or ''
     * @param string $style the style attribute, whose `padding` takes precedence
     * @return string such as `10` or `3.8`, or '' when none is asked for
     */
    private static function padding(string $attribute, string $style): string {
        $value = $attribute;
        if (preg_match('/(?:^|;)\s*padding\s*:\s*([^;]+)/i', $style, $matches)) {
            $value = $matches[1];
        }
        $value = preg_split('/\s+/', trim($value))[0];
        if (!preg_match('/^(\d{1,3}(?:\.\d{1,3})?)(px|pt|mm)?$/iD', $value, $matches)) {
            return '';
        }
        $pixels = (float) $matches[1];
        $unit = strtolower($matches[2] ?? 'px');
        if ($unit === 'pt') {
            $pixels *= 96 / 72;
        } else if ($unit === 'mm') {
            $pixels *= 96 / 25.4;
        }
        $pixels = round(min($pixels, self::MAX_PADDING), 1);
        return rtrim(rtrim(number_format($pixels, 1, '.', ''), '0'), '.') ?: '0';
    }

    /**
     * Returns the width an element asks for as a percentage, from its style or its attribute.
     *
     * Any other unit is dropped: a fixed width would ignore the box the text is fitted into.
     *
     * @param \DOMElement $element the element
     * @return string such as `40%`, or ''
     */
    private static function percent_width(\DOMElement $element): string {
        $width = $element->getAttribute('width');
        if (preg_match('/(?:^|;)\s*width\s*:\s*([^;]+)/i', $element->getAttribute('style'), $matches)) {
            $width = trim($matches[1]);
        }
        if (!preg_match('/^(\d{1,3}(\.\d{1,4})?)%$/D', $width, $matches)) {
            return '';
        }
        $percent = round((float) $matches[1], 2);
        return ($percent > 0 && $percent <= 100) ? $percent . '%' : '';
    }

    /**
     * Gives every table a shape TCPDF can draw, the inner ones first.
     *
     * @param \DOMElement $root the cleaned HTML
     */
    private static function fix_tables(\DOMElement $root): void {
        // A row or cell out of place is text, before the tables are read.
        foreach (self::PARTS as $tag => $parents) {
            foreach (iterator_to_array($root->getElementsByTagName($tag)) as $element) {
                if (!in_array($element->parentNode->nodeName, $parents, true)) {
                    self::flatten_part($element);
                }
            }
        }
        $cells = self::MAX_CELLS;
        foreach (array_reverse(iterator_to_array($root->getElementsByTagName('table'))) as $table) {
            if (self::has_ancestor($table, ['ol', 'table', 'ul'])) {
                // TCPDF draws a table in a cell or in a list badly.
                self::flatten_table($table);
                continue;
            }
            $cells -= self::fix_table($table, $cells);
        }
        // Columns have been read.
        foreach (self::COLUMNS as $tag) {
            foreach (iterator_to_array($root->getElementsByTagName($tag)) as $element) {
                self::unwrap($element);
            }
        }
        foreach (['td', 'th'] as $tag) {
            foreach ($root->getElementsByTagName($tag) as $cell) {
                $cell->removeAttribute(self::CELL_PADDING);
                self::flatten_blocks($cell, './/div|.//li|.//ol|.//p|.//ul');
            }
        }
    }

    /**
     * Makes one table regular: only rows with cells, no cell spanning rows, rows of one length, and
     * column widths on the cells. What is not a row or a cell moves before the table; a table with no cells
     * goes, and one with more than {@see self::MAX_COLUMNS} columns, or more cells than are left, becomes lines.
     *
     * @param \DOMElement $table the table
     * @param int $budget how many cells the table may hold
     * @return int the cells it holds, 0 when it is no longer a table
     */
    private static function fix_table(\DOMElement $table, int $budget): int {
        $widths = [];
        foreach (iterator_to_array($table->getElementsByTagName('col')) as $col) {
            $widths[] = $col->getAttribute('width');
        }
        foreach (iterator_to_array($table->childNodes) as $child) {
            if (in_array($child->nodeName, self::COLUMNS, true)) {
                $table->removeChild($child);
            } else {
                self::fix_row($table, $child);
            }
        }

        $rows = iterator_to_array($table->getElementsByTagName('tr'));
        if ($rows === []) {
            $table->parentNode->removeChild($table);
            return 0;
        }
        // Checked before the grid is built, which costs by the cell.
        $written = $table->getElementsByTagName('td')->length + $table->getElementsByTagName('th')->length;
        if (count($rows) > $budget || $written > $budget) {
            self::flatten_table($table);
            return 0;
        }

        // A cell does not reach into the rows below, on which TCPDF can loop for ever: they get a blank cell there.
        $covered = [];
        $cells = [];
        $filled = [];
        $columns = 0;
        foreach ($rows as $index => $row) {
            $column = 0;
            $below = [];
            foreach (self::child_elements($row, ['td', 'th']) as $cell) {
                while (($covered[$column] ?? 0) > 0) {
                    $row->insertBefore(self::blank_cell($row->ownerDocument), $cell);
                    $column++;
                }
                $colspan = max(1, (int) $cell->getAttribute('colspan'));
                if ($column + $colspan > self::MAX_COLUMNS) {
                    self::flatten_table($table);
                    return 0;
                }
                $rowspan = (int) $cell->getAttribute('rowspan');
                $cell->removeAttribute('rowspan');
                for ($right = 0; $right < $colspan; $right++) {
                    $below[$column + $right] = $rowspan - 1;
                }
                $cells[] = [$cell, $column, $colspan];
                $column += $colspan;
            }
            $filled[$index] = $column;
            $columns = max($columns, $column);
            $covered = $below + array_map(fn(int $left): int => $left - 1, $covered);
        }
        if ($columns * count($rows) > $budget) {
            self::flatten_table($table);
            return 0;
        }

        foreach ($cells as [$cell, $column, $colspan]) {
            $spanned = array_slice($widths, $column, $colspan);
            if (!$cell->hasAttribute('width') && count($spanned) === $colspan && !in_array('', $spanned, true)) {
                $cell->setAttribute('width', min(100, array_sum(array_map('floatval', $spanned))) . '%');
            }
        }
        foreach ($rows as $index => $row) {
            for ($column = $filled[$index]; $column < $columns; $column++) {
                $row->appendChild(self::blank_cell($row->ownerDocument));
            }
        }
        if (!$table->hasAttribute('cellpadding')) {
            // The first cell that sets a padding speaks for the table.
            $padding = '';
            foreach ($cells as [$cell]) {
                $padding = $cell->getAttribute(self::CELL_PADDING);
                if ($padding !== '') {
                    break;
                }
            }
            $table->setAttribute('cellpadding', $padding !== '' ? $padding : (string) self::DEFAULT_PADDING);
        }
        return $columns * count($rows);
    }

    /**
     * A cell holding a space.
     *
     * @param \DOMDocument $document the document it is for
     * @return \DOMElement
     */
    private static function blank_cell(\DOMDocument $document): \DOMElement {
        $cell = $document->createElement('td');
        $cell->appendChild($document->createTextNode("\u{00a0}"));
        return $cell;
    }

    /**
     * Keeps a child of a table if it is a row with cells, else moves it before the table.
     *
     * @param \DOMElement $table the table
     * @param \DOMNode $row the child
     */
    private static function fix_row(\DOMElement $table, \DOMNode $row): void {
        if ($row instanceof \DOMText && trim($row->data) === '') {
            return;
        }
        if ($row->nodeName !== 'tr') {
            $table->parentNode->insertBefore($row, $table);
            return;
        }
        foreach (iterator_to_array($row->childNodes) as $cell) {
            $blank = $cell instanceof \DOMText && trim($cell->data) === '';
            if (!$blank && $cell->nodeName !== 'td' && $cell->nodeName !== 'th') {
                $table->parentNode->insertBefore($cell, $table);
            }
        }
        if (self::child_elements($row, ['td', 'th']) === []) {
            $row->parentNode->removeChild($row);
        }
    }

    /**
     * Reduces blocks to lines: a list's items and each block start one, items with a bullet or their number,
     * indented by their level. A block's alignment goes to the container, its other styles stay on its text.
     *
     * @param \DOMElement $container a cell, or the whole text
     * @param string $blocks which of its descendants become lines, as XPath
     */
    private static function flatten_blocks(\DOMElement $container, string $blocks): void {
        $document = $container->ownerDocument;
        $xpath = new \DOMXPath($document);
        // The markers first, while every item still has its list: one pass over each list numbers it.
        foreach ($xpath->query('.//ol|.//ul', $container) as $list) {
            $depth = 0;
            for ($node = $list->parentNode; $node !== null && !$node->isSameNode($container); $node = $node->parentNode) {
                $depth += ($node->nodeName === 'ol' || $node->nodeName === 'ul') ? 1 : 0;
            }
            foreach (self::child_elements($list, ['li']) as $index => $item) {
                $marker = $list->nodeName === 'ol' ? ($index + 1) . '. ' : "\u{2022} ";
                $indent = str_repeat("\u{00a0}", 4 * $depth);
                $item->insertBefore($document->createTextNode($indent . $marker), $item->firstChild);
            }
        }
        // The inner and the later ones first.
        foreach (array_reverse(iterator_to_array($xpath->query($blocks, $container))) as $block) {
            if ($block->nodeName === 'ol' || $block->nodeName === 'ul') {
                self::break_after($block);
                self::unwrap($block);
                continue;
            }
            $style = $block->getAttribute('style');
            if (preg_match('/text-align: [a-z]+;/i', $style, $matches)) {
                if (!str_contains($container->getAttribute('style'), 'text-align:')) {
                    $container->setAttribute('style', trim($matches[0] . ' ' . $container->getAttribute('style')));
                }
                $style = trim(str_replace($matches[0], '', $style));
            }
            if ($style !== '') {
                $span = $document->createElement('span');
                $span->setAttribute('style', $style);
                while ($block->firstChild) {
                    $span->appendChild($block->firstChild);
                }
                $block->appendChild($span);
            }
            $block->insertBefore($document->createElement('br'), $block->firstChild);
            self::break_after($block);
            self::unwrap($block);
        }
        self::drop_leading_break($container);
    }

    /**
     * Ends a block that becomes a line with a line break when something follows it on the same line.
     *
     * @param \DOMElement $block the block
     */
    private static function break_after(\DOMElement $block): void {
        $next = $block->nextSibling;
        while ($next instanceof \DOMText && trim($next->data) === '') {
            $next = $next->nextSibling;
        }
        if ($next !== null && $next->nodeName !== 'br') {
            $block->appendChild($block->ownerDocument->createElement('br'));
        }
    }

    /**
     * Turns a table into lines: a `div` whose rows each start a line, their cells spaced.
     *
     * @param \DOMElement $table the table
     */
    private static function flatten_table(\DOMElement $table): void {
        $block = $table->ownerDocument->createElement('div');
        while ($table->firstChild) {
            $block->appendChild($table->firstChild);
        }
        $table->parentNode->replaceChild($block, $table);
        // Cells before their rows: a cell is spaced only from the next cell of its own row.
        foreach (['col', 'colgroup', 'td', 'th', 'tr'] as $tag) {
            foreach (iterator_to_array($block->getElementsByTagName($tag)) as $element) {
                self::flatten_part($element);
            }
        }
        self::drop_leading_break($block);
    }

    /**
     * Turns a part of a table into text: a row starts a line, a cell is spaced from the next.
     *
     * @param \DOMElement $element a row, a cell or a column
     */
    private static function flatten_part(\DOMElement $element): void {
        if ($element->nodeName === 'tr') {
            $element->insertBefore($element->ownerDocument->createElement('br'), $element->firstChild);
        } else if (($element->nodeName === 'td' || $element->nodeName === 'th') && $element->nextElementSibling !== null) {
            $element->appendChild($element->ownerDocument->createTextNode(' '));
        }
        self::unwrap($element);
    }

    /**
     * Removes empty items, and turns lists without items and items without a list into text.
     *
     * An item with nothing in it would print as empty lines.
     *
     * @param \DOMElement $root the cleaned HTML
     */
    private static function fix_lists(\DOMElement $root): void {
        // An item that is not a list's own child is text.
        foreach (iterator_to_array($root->getElementsByTagName('li')) as $item) {
            if (!in_array($item->parentNode->nodeName, ['ol', 'ul'], true)) {
                $item->insertBefore($item->ownerDocument->createElement('br'), $item->firstChild);
                self::unwrap($item);
            }
        }
        // The inner ones first, so what is left empty by them goes too.
        $found = (new \DOMXPath($root->ownerDocument))->query('.//li|.//ol|.//ul', $root);
        foreach (array_reverse(iterator_to_array($found)) as $element) {
            if ($element->nodeName !== 'li') {
                if (self::child_elements($element, ['li', 'ol', 'ul']) === []) {
                    self::unwrap($element);
                }
                continue;
            }
            $holds = 0;
            foreach (['br', 'ol', 'table', 'ul'] as $tag) {
                $holds += $element->getElementsByTagName($tag)->length;
            }
            if ($holds === 0 && trim($element->textContent) === '') {
                $element->parentNode->removeChild($element);
            }
        }
    }

    /**
     * Puts the children of an element in its place.
     *
     * @param \DOMElement $element the element
     */
    private static function unwrap(\DOMElement $element): void {
        while ($element->firstChild) {
            $element->parentNode->insertBefore($element->firstChild, $element);
        }
        $element->parentNode->removeChild($element);
    }

    /**
     * Whether one of an element's ancestors has one of the names.
     *
     * @param \DOMElement $element the element
     * @param string[] $names the names
     * @return bool
     */
    private static function has_ancestor(\DOMElement $element, array $names): bool {
        for ($node = $element->parentNode; $node !== null; $node = $node->parentNode) {
            if (in_array($node->nodeName, $names, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Returns the children of a node that have one of the names.
     *
     * @param \DOMNode $parent the node
     * @param string[] $names the names
     * @return \DOMElement[]
     */
    private static function child_elements(\DOMNode $parent, array $names): array {
        $children = [];
        foreach ($parent->childNodes as $node) {
            if ($node instanceof \DOMElement && in_array($node->nodeName, $names, true)) {
                $children[] = $node;
            }
        }
        return $children;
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
            if (
                $property === 'font-size'
                && (
                    !$sizeallowed
                    || self::relative_size($value) > self::MAX_RELATIVE_FONT_SIZE
                    || self::relative_size($value) < self::MIN_RELATIVE_FONT_SIZE
                )
            ) {
                continue;
            }
            if ($property === 'line-height' && (float) $value < self::MIN_LINE_HEIGHT) {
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
