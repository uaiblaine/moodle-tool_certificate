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

use advanced_testcase;

/**
 * Tests of the paragraph's HTML allowlist.
 *
 * @package    certificateelement_paragraph
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(html_sanitiser::class)]
final class html_sanitiser_test extends advanced_testcase {
    /**
     * Cases of HTML and what the allowlist leaves of it.
     *
     * @return array
     */
    public static function clean_provider(): array {
        return [
            'allowed tags and variables are kept' => [
                'A escola certifica que<br>{{user:fullname}}<br>CPF nº. <i>{{user:username}}</i>, <b>concluiu</b>',
                'A escola certifica que<br>{{user:fullname}}<br>CPF nº. <i>{{user:username}}</i>, <b>concluiu</b>',
            ],
            'images, links and scripts go' => [
                '<p>A <img src="http://example.com/x.png"> <a href="http://example.com">link</a> '
                    . '<script>alert(1)</script><iframe src="http://example.com"></iframe></p>',
                '<p>A  link </p>',
            ],
            'headings are blocks of their own and keep their allowed styles' => [
                '<h1>Title</h1><h2 class="x" style="text-align: center; margin: 0">Sub</h2>after',
                '<div>Title</div><div style="text-align: center;">Sub</div>after',
            ],
            'lists are kept, nested ones too' => [
                'before<ol class="x"><li>a<ul><li>b</li></ul></li><li>c</li></ol>after',
                'before<ol><li>a<ul><li>b</li></ul></li><li>c</li></ol>after',
            ],
            'an item outside a list starts a line' => [
                'a<li>b</li>',
                'a<br>b',
            ],
            'an item in a cell without a list is text' => [
                '<table><tr><td><li>a</li></td></tr></table>',
                '<table cellpadding="2"><tr><td>a</td></tr></table>',
            ],
            'a table inside a list item becomes lines' => [
                '<ul><li><table><tr><td>a</td><td>b</td></tr></table></li></ul>',
                '<ul><li><div>a b</div></li></ul>',
            ],
            'a cell holds lines: blocks and list items each start one' => [
                '<table><tr><td><p style="text-align: center; color: #c00">a</p><p>b</p></td>'
                    . '<td><ul><li>x</li><li>y</li></ul><ol><li>z</li><li>w</li></ol>end</td></tr></table>',
                '<table cellpadding="2"><tr><td style="text-align: center;"><span style="color: #c00;">a</span><br>b</td>'
                    . "<td>\u{2022} x<br>\u{2022} y<br>1. z<br>2. w<br>end</td></tr></table>",
            ],
            'a list without items goes, its text stays' => [
                'a<ul> </ul>b<ol>c</ol>',
                'a bc',
            ],
            'a term list keeps its lines, the first one as the list does' => [
                "<dl>\n<dt>first</dt><dd>second</dd></dl>",
                "<div>\nfirst<br>second</div>",
            ],
            'a table is kept with cells spaced, its rows without their sections' => [
                '<table><thead><tr><th>a</th><th>b</th></tr></thead><tbody><tr><td>c</td><td>d</td></tr></tbody></table>',
                '<table cellpadding="2"><tr><th>a</th><th>b</th></tr><tr><td>c</td><td>d</td></tr></table>',
            ],
            'a table keeps its border, spans, widths and cell styles only' => [
                '<table border="5" width="900" style="width: 900px; border-collapse: collapse" onclick="x">'
                    . '<tr><td colspan="2" rowspan="9" style="width: 60%; color: #c00">a</td><td width="40%">b</td></tr>'
                    . '<tr><td style="width: 300px">c</td></tr></table>',
                '<table border="1" cellpadding="2"><tr><td style="color: #c00;" colspan="2" width="60%">a</td>'
                    . '<td width="40%">b</td></tr>'
                    . "<tr><td>\u{00a0}</td><td>\u{00a0}</td><td>c</td></tr></table>",
            ],
            'a cell spanning rows leaves blank cells below it, so the columns stay' => [
                '<table><tr><td>a</td><td rowspan="3">b</td><td>c</td></tr><tr><td>d</td><td>e</td></tr>'
                    . '<tr><td>f</td><td>g</td></tr></table>',
                "<table cellpadding=\"2\"><tr><td>a</td><td>b</td><td>c</td></tr><tr><td>d</td><td>\u{00a0}</td><td>e</td></tr>"
                    . "<tr><td>f</td><td>\u{00a0}</td><td>g</td></tr></table>",
            ],
            'a span is bounded' => [
                '<table><tr><td colspan="500">a</td></tr></table>',
                '<table cellpadding="2"><tr><td colspan="20">a</td></tr></table>',
            ],
            'column widths move to the cells' => [
                '<table><colgroup><col style="width: 70%;"><col width="30%"></colgroup>'
                    . '<tr><td>a</td><td>b</td></tr></table>',
                '<table cellpadding="2"><tr><td width="70%">a</td><td width="30%">b</td></tr></table>',
            ],
            'short rows are filled, so no cell is lost' => [
                '<table><tr><td>a</td></tr><tr><td>b</td><td>c</td></tr></table>',
                "<table cellpadding=\"2\"><tr><td>a</td><td>\u{00a0}</td></tr><tr><td>b</td><td>c</td></tr></table>",
            ],
            'what is not a row or a cell moves before the table' => [
                '<table><caption>Title</caption>loose<tr>more<td>a</td></tr><tr></tr></table>',
                '<div>Title</div>loosemore<table cellpadding="2"><tr><td>a</td></tr></table>',
            ],
            'a table without cells goes' => [
                'a<table></table><table><tbody><tr></tr></tbody></table>b',
                'ab',
            ],
            'a table inside a table becomes lines' => [
                '<table><tr><td><table><tr><td>x</td><td>y</td></tr></table></td><td>b</td></tr></table>',
                '<table cellpadding="2"><tr><td>x y</td><td>b</td></tr></table>',
            ],
            'a table with too many columns becomes lines' => [
                '<table><tr>' . str_repeat('<td>a</td>', 21) . '</tr></table>',
                '<div>' . rtrim(str_repeat('a ', 21)) . '</div>',
            ],
            'cells and rows outside a table are text' => [
                '<div><tr><td>x</td><td>y</td></tr></div>',
                '<div><br>x y</div>',
            ],
            'an empty item goes, and what it leaves empty' => [
                '<ul><li></li><li><img src="x.png"></li><li>b</li></ul><ol><li><ul><li></li></ul></li></ol>end',
                '<ul><li>b</li></ul>end',
            ],
            'an emptied cell keeps its closing tag' => [
                '<table><tr><td><ul><li></li></ul></td></tr></table>',
                "<table cellpadding=\"2\"><tr><td></td></tr></table>",
            ],
            'a table with too many cells becomes lines' => [
                '<table><tr><td colspan="20">a</td></tr>' . str_repeat('<tr><td>b</td></tr>', 50) . '</table>',
                '<div>a' . str_repeat('<br>b', 50) . '</div>',
            ],
            'a table keeps the padding of its cellpadding attribute' => [
                '<table cellpadding="10"><tr><td>a</td></tr></table>',
                '<table cellpadding="10"><tr><td>a</td></tr></table>',
            ],
            'a table keeps the padding of its style' => [
                '<table style="padding: 6px"><tr><td>a</td></tr></table>',
                '<table cellpadding="6"><tr><td>a</td></tr></table>',
            ],
            'a padding with several values keeps the first' => [
                '<table style="padding: 4px 10px 1px"><tr><td>a</td></tr></table>',
                '<table cellpadding="4"><tr><td>a</td></tr></table>',
            ],
            'a padding in millimetres is read in pixels' => [
                '<table style="padding: 3mm"><tr><td>a</td></tr></table>',
                '<table cellpadding="11.3"><tr><td>a</td></tr></table>',
            ],
            'a padding in points is read in pixels' => [
                '<table cellpadding="6pt"><tr><td>a</td></tr></table>',
                '<table cellpadding="8"><tr><td>a</td></tr></table>',
            ],
            'a padding in em is the default' => [
                '<table style="padding: 1em"><tr><td>a</td></tr></table>',
                '<table cellpadding="2"><tr><td>a</td></tr></table>',
            ],
            'a padding in percent is the default' => [
                '<table style="padding: 50%"><tr><td>a</td></tr></table>',
                '<table cellpadding="2"><tr><td>a</td></tr></table>',
            ],
            'a negative padding is the default' => [
                '<table style="padding: -5px"><tr><td>a</td></tr></table>',
                '<table cellpadding="2"><tr><td>a</td></tr></table>',
            ],
            'a padding that is no length is the default' => [
                '<table cellpadding="abc"><tr><td>a</td></tr></table>',
                '<table cellpadding="2"><tr><td>a</td></tr></table>',
            ],
            'a padding above the largest is cut to it' => [
                '<table cellpadding="90"><tr><td>a</td></tr></table>',
                '<table cellpadding="40"><tr><td>a</td></tr></table>',
            ],
            'the style of a table wins over its attribute' => [
                '<table cellpadding="10" style="padding: 5px"><tr><td>a</td></tr></table>',
                '<table cellpadding="5"><tr><td>a</td></tr></table>',
            ],
            'no padding is a padding of zero' => [
                '<table cellpadding="0"><tr><td>a</td></tr></table>',
                '<table cellpadding="0"><tr><td>a</td></tr></table>',
            ],
            'a decimal padding is rounded to a tenth' => [
                '<table cellpadding="2.55"><tr><td>a</td></tr></table>',
                '<table cellpadding="2.6"><tr><td>a</td></tr></table>',
            ],
            'the first cell that sets a padding speaks for a table that sets none' => [
                '<table><tr><td style="padding: 8px">a</td><td style="padding: 2px">b</td></tr></table>',
                '<table cellpadding="8"><tr><td>a</td><td>b</td></tr></table>',
            ],
            'the padding of a table wins over its cells' => [
                '<table cellpadding="12"><tr><td style="padding: 8px">a</td></tr></table>',
                '<table cellpadding="12"><tr><td>a</td></tr></table>',
            ],
            'the padding of a cell outside a table goes' => [
                'x<td style="padding: 8px">a</td>',
                'xa',
            ],
            'the padding of a cell of a table that becomes lines goes' => [
                '<ul><li><table><tr><td style="padding: 8px">a</td></tr></table></li></ul>',
                '<ul><li><div>a</div></li></ul>',
            ],
            'a rule is a line break' => ['a<hr>b', 'a<br>b'],
            'other blocks are blocks of their own' => [
                '<blockquote><p>quote</p></blockquote><section>part</section>',
                '<div><p>quote</p></div><div>part</div>',
            ],
            'controls and drawings go with their text' => [
                '<button>Press</button><textarea>typed</textarea><select><option>picked</option></select>'
                    . '<svg><text>drawn</text></svg>kept',
                'kept',
            ],
            'every attribute but style goes' => [
                '<b onclick="alert(1)" class="x" id="y" data-a="b">bold</b>',
                '<b>bold</b>',
            ],
            'namespaced attributes go too' => [
                '<b xml:lang="pt" xmlns="http://example.com/ns" lang="pt">bold</b>',
                '<b>bold</b>',
            ],
            'only the outermost font size is kept, so sizes do not multiply' => [
                '<span style="font-size: 5em"><span style="color: #c00; font-size: 5em">a'
                    . '<i style="font-size: 200%">b</i></span></span><font size="7"><span style="font-size: 2em">c</span></font>',
                '<span style="font-size: 5em;"><span style="color: #c00;">a<i>b</i></span></span>'
                    . '<span style="font-size: 2em;">c</span>',
            ],
            'style keeps allowed properties only' => [
                '<span style="color: #c00; background: url(http://example.com/x.png); font-weight: bold; '
                    . 'position: absolute">x</span>',
                '<span style="color: #c00; font-weight: bold;">x</span>',
            ],
            'font size is relative and bounded' => [
                '<span style="font-size: 14pt">a</span><span style="font-size: 120%">b</span>'
                    . '<span style="font-size: 1.5em">c</span><span style="font-size: 900%">d</span>',
                '<span>a</span><span style="font-size: 120%;">b</span><span style="font-size: 1.5em;">c</span><span>d</span>',
            ],
            'a variable inside a style is no value' => [
                '<span style="color: {{user:fullname}}">x</span>',
                '<span>x</span>',
            ],
            'comments go and escaped text stays escaped' => [
                'Ação <!-- note --> &amp; <b>x</b> 3 &lt; 4',
                'Ação  &amp; <b>x</b> 3 &lt; 4',
            ],
            'empty' => [' ', ''],
        ];
    }

    /**
     * The allowlist keeps what it lists and nothing else.
     *
     * @param string $html the HTML
     * @param string $expected what is left
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('clean_provider')]
    public function test_clean(string $html, string $expected): void {
        $this->assertSame($expected, html_sanitiser::clean($html));
    }

    /**
     * Lists written as lines keep their bullets, numbers and levels, and nothing else changes.
     */
    public function test_lists_to_lines(): void {
        $html = html_sanitiser::clean('<p>Intro</p><ol><li>a<ul><li>b</li><li>c</li></ul></li><li>d</li></ol><p>End</p>');
        $this->assertSame(2, html_sanitiser::list_depth($html));
        $this->assertSame(
            "<p>Intro</p><br>1. a<br>\u{00a0}\u{00a0}\u{00a0}\u{00a0}\u{2022} b<br>"
                . "\u{00a0}\u{00a0}\u{00a0}\u{00a0}\u{2022} c<br>2. d<br><p>End</p>",
            html_sanitiser::lists_to_lines($html)
        );
        $this->assertSame(0, html_sanitiser::list_depth('<p>no list</p>'));
        $this->assertSame(1, html_sanitiser::list_depth('<ul><li>a</li></ul><ol><li>b</li></ol>'));
    }

    /**
     * A value of a variable keeps no font size, so it cannot multiply the size around it.
     */
    public function test_clean_without_sizes(): void {
        $this->assertSame(
            '<span style="color: #c00;">a</span><ul><li>b</li></ul>',
            html_sanitiser::clean(
                '<span style="font-size: 2em; color: #c00">a</span><ul><li style="font-size: 3em">b</li></ul>',
                false
            )
        );
    }

    /**
     * A font size below a quarter of the element's and a line height below half the font's are removed, so no text is
     * printed too small to read or over another line; the smallest allowed ones are kept.
     */
    public function test_a_size_too_small_to_read_is_removed(): void {
        $toosmall = ['font-size: 0%', 'font-size: 0em', 'font-size: 0.2em', 'font-size: 24%', 'line-height: 0', 'line-height: 0.4'];
        foreach ($toosmall as $style) {
            $this->assertSame('<p>a</p>', html_sanitiser::clean('<p style="' . $style . '">a</p>'), $style);
        }
        // Controls: the smallest sizes kept.
        foreach (['font-size: 25%;', 'font-size: 0.25em;', 'line-height: 0.5;'] as $style) {
            $this->assertSame('<p style="' . $style . '">a</p>', html_sanitiser::clean('<p style="' . $style . '">a</p>'));
        }
    }

    /**
     * What the allowlist returns is what it returns again, and no cell is left with the padding it carried.
     */
    public function test_a_padding_is_cleaned_once(): void {
        foreach (self::clean_provider() as [$html]) {
            $once = html_sanitiser::clean($html);
            $this->assertSame($once, html_sanitiser::clean($once), $html);
            $this->assertStringNotContainsString('data-cellpadding', $once, $html);
        }
    }

    /**
     * The cells of all the tables of a text count together.
     */
    public function test_tables_share_the_cell_limit(): void {
        $table = '<table>' . str_repeat('<tr><td colspan="20">a</td></tr>', 30) . '</table>';

        $html = html_sanitiser::clean($table . $table);

        $this->assertSame(1, substr_count($html, '<table'));
    }

    /**
     * Broken lists and tables that would make TCPDF raise errors print cleanly once cleaned.
     */
    public function test_cleaned_markup_prints_without_errors(): void {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $broken = [
            '<div><td>loose</td><li>item</li><tr><td>row</td></tr></div>',
            '<table></table><table><tr></tr></table><ul></ul>end',
            '<table border="1">loose<tr>more<td>a</td></tr></table>',
            '<table border="1"><tr><td rowspan="50">a</td><td colspan="50">b</td></tr><tr><td>c</td></tr></table>',
            '<table border="1"><tr><td>a</td></tr><tr><td>b</td><td>c</td><td>d</td></tr></table>',
            '<table><tbody><tr><td rowspan="3">a</td></tr></tbody></table><ul><table><li>x</li></table></ul>',
            '<table><tr><td><ul><li></li></ul></td></tr></table><ul><li></li><li>b</li></ul>',
            '<table><tr><td><sup><td></td></sup></td></tr></table>',
            '<table><tr><td><div><tr><td>x</td></tr></div></td></tr></table>',
            '<table><tr><td><col width="5%">x</td></tr></table>',
            '<ul><table><tr><th>a<br><li>b </li></th></tr></table></ul>',
            'x<table border="1"><tr><td></td><td></td><td></td><th><ol><li><br></li></ol></th></tr></table>',
            '<table><thead><tr><th><div><div>x</div></div><br><sup><div>y</div></sup></th></tr></thead></table>',
        ];
        $pdf = new \pdf();
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->AddPage();
        $errors = [];
        set_error_handler(function (int $number, string $message) use (&$errors): bool {
            $errors[] = $message;
            return true;
        });
        try {
            foreach ($broken as $html) {
                $pdf->writeHTMLCell(100, 0, 10, null, html_sanitiser::clean($html), 0, 1);
            }
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $errors);
    }
}
