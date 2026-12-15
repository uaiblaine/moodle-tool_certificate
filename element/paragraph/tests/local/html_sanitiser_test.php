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
            'images, links, scripts and tables go' => [
                '<p>A <img src="http://example.com/x.png"> <a href="http://example.com">link</a> '
                    . '<script>alert(1)</script><iframe src="http://example.com"></iframe></p>'
                    . '<table><tr><td>cell</td></tr></table>',
                '<p>A  link </p><div>cell</div>',
            ],
            'headings are blocks of their own and keep their allowed styles' => [
                '<h1>Title</h1><h2 class="x" style="text-align: center; margin: 0">Sub</h2>after',
                '<div>Title</div><div style="text-align: center;">Sub</div>after',
            ],
            'list items start a line each, the first one as the list does' => [
                'before<ul><li>first</li><li>second</li></ul>after',
                'before<div>first<br>second</div>after',
            ],
            'a nested list is a block of its own' => [
                '<ol><li>a<ul><li>b</li></ul></li><li>c</li></ol>',
                '<div>a<div>b</div><br>c</div>',
            ],
            'table rows start a line each, header rows included, and their cells are spaced' => [
                '<table><thead><tr><th>a</th><th>b</th></tr></thead><tbody><tr><td>c</td></tr></tbody></table>',
                '<div>a b<br>c</div>',
            ],
            'the space between tags does not count as a first line' => [
                "<ul>\n<li>first</li></ul>",
                "<div>\nfirst</div>",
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
}
