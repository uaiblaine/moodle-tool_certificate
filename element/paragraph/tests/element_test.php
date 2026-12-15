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

namespace certificateelement_paragraph;

use advanced_testcase;
use tool_certificate\customfield\issue_handler;
use tool_certificate\element_helper;
use tool_certificate\local\variables;
use tool_certificate_generator;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/pdflib.php');

/**
 * Tests of the paragraph element.
 *
 * @package    certificateelement_paragraph
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(element::class)]
final class element_test extends advanced_testcase {
    /** @var string a text long enough to need several lines in a narrow box */
    private const LONG_TEXT = 'The school certifies that the person named here completed every module of the course, '
        . 'with the hours, the assessments and the attendance its rules require, in the period stated below.';

    /**
     * Test set up.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        issue_handler::reset_caches();
    }

    /**
     * Get certificate generator
     *
     * @return tool_certificate_generator
     */
    protected function get_generator(): tool_certificate_generator {
        return $this->getDataGenerator()->get_plugin_generator('tool_certificate');
    }

    /**
     * Creates a template whose page holds one paragraph.
     *
     * @param array $data the form data of the paragraph, over defaults
     * @return element the element
     */
    protected function create_paragraph(array $data = []): element {
        $template = $this->get_generator()->create_template((object) ['name' => 'Certificate 1']);
        $pageid = $this->get_generator()->create_page($template)->get_id();
        $data += [
            'name' => 'Paragraph',
            'text' => 'Certified: {{user:fullname}}',
            'font' => 'freesans',
            'fontsize' => 12,
            'colour' => '#000000',
            'posx' => 20,
            'posy' => 30,
            'refpoint' => 0,
            'width' => 120,
            'height' => 40,
            'textalign' => 'L',
            'valign' => 'T',
            'lineheight' => 1.25,
            'overflow' => element::OVERFLOW_SHRINK,
            'minfontsize' => 6,
        ];
        /** @var element $element */
        $element = $this->get_generator()->create_element($pageid, 'paragraph', $data);
        return $element;
    }

    /**
     * A PDF that records the HTML of every cell written to it, and writes nothing.
     *
     * @param array $written receives the HTML of each cell, in order
     * @return \pdf
     */
    protected function recording_pdf(array &$written): \pdf {
        $pdf = $this->getMockBuilder(\pdf::class)->onlyMethods(['writeHTMLCell'])->getMock();
        $pdf->method('writeHTMLCell')->willReturnCallback(function () use (&$written) {
            $written[] = func_get_arg(4);
        });
        $pdf->AddPage('L', [297, 210]);
        return $pdf;
    }

    /**
     * A real PDF that fails after a few pages, so a text TCPDF would add pages for without end fails a test
     * instead of taking the memory of the whole run.
     *
     * @return \pdf
     */
    protected function guarded_pdf(): \pdf {
        $pdf = new class extends \pdf {
            /**
             * Refuses a sixth page. TCPDF's own method name, which the naming rule does not allow.
             *
             * @param string $orientation the orientation
             * @param mixed $format the format
             * @param bool $tocpage whether it is a table of contents
             * @return void
             */
            public function startPage($orientation = '', $format = '', $tocpage = false) { // phpcs:ignore moodle.NamingConventions
                if ($this->page >= 5) {
                    throw new \RuntimeException('Pages without end.');
                }
                parent::startPage($orientation, $format, $tocpage);
            }
        };
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetAutoPageBreak(true, 0);
        $pdf->AddPage('L', [297, 210]);
        $pdf->setCellHeightRatio(1.25);
        $pdf->setCellPaddings(0, 0, 0, 0);
        return $pdf;
    }

    /**
     * A real PDF on a landscape A4 page, with the line height and paddings the element prints with.
     *
     * @return \pdf
     */
    protected function real_pdf(): \pdf {
        $pdf = new \pdf();
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetAutoPageBreak(true, 0);
        $pdf->AddPage('L', [297, 210]);
        $pdf->setCellHeightRatio(1.25);
        $pdf->setCellPaddings(0, 0, 0, 0);
        return $pdf;
    }

    /**
     * Issued by the administrator (as a cron is), the paragraph prints the learner's values.
     */
    public function test_render_prints_the_learners_values(): void {
        $learner = $this->getDataGenerator()->create_user(['firstname' => 'Ana', 'lastname' => 'Souza & Lima']);
        $this->setAdminUser();
        $element = $this->create_paragraph([
            'text' => 'Certified: <b>{{user:fullname}}</b>, code {{issue:code}} <img src="http://example.com/x.png">',
        ]);
        $issue = $this->get_generator()->issue($element->get_template(), $learner);

        $written = [];
        $element->render($this->recording_pdf($written), false, \core_user::get_user($learner->id), $issue);

        $printed = end($written);
        $this->assertSame("Certified: <b>Ana Souza &amp; Lima</b>, code {$issue->code} ", $printed);
        $this->assertStringNotContainsString(fullname(get_admin()), $printed);
    }

    /**
     * A preview reads the user it is given and no issue; a style keeps its allowed properties through core's cleaning.
     */
    public function test_render_preview(): void {
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Bia', 'lastname' => 'Reis']);
        $element = $this->create_paragraph(['text' => 'Certified: <span style="color: #c00; position: absolute">'
            . '{{user:fullname}}</span>']);

        $written = [];
        $element->render($this->recording_pdf($written), true, $user, null);

        $this->assertSame('Certified: <span style="color: #c00;">Bia Reis</span>', end($written));
    }

    /**
     * A preview that carries an unsaved issue (the course certificate activity's preview) prints the values that
     * issue holds, as the fields element does; without one, each field prints its preview value.
     */
    public function test_render_preview_prints_the_unsaved_issue_it_is_given(): void {
        issue_handler::create()->ensure_field_exists('coursefullname', 'text', 'Course full name', true, 'Course full name');
        issue_handler::reset_caches();
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Bia', 'lastname' => 'Reis']);
        $element = $this->create_paragraph(['text' => '{{user:fullname}}: {{field:coursefullname}}']);

        // Control: a preview without an issue prints the field's preview value.
        $written = [];
        $element->render($this->recording_pdf($written), true, $user, null);
        $this->assertSame('Bia Reis: Course full name', end($written));

        $issue = (object) ['id' => 0, 'courseid' => 0, 'data' => json_encode(['coursefullname' => 'Ethics & law'])];
        $written = [];
        $element->render($this->recording_pdf($written), true, $user, $issue);
        $this->assertSame('Bia Reis: Ethics &amp; law', end($written));
    }

    /**
     * The edit form refuses unknown variables, a box outside the page and values out of their bounds.
     */
    public function test_validation(): void {
        $this->setAdminUser();
        $form = $this->get_generator()->create_template_and_edit_element_form('paragraph');
        $valid = [
            'text' => 'Certified: {{user:fullname}} on {{issue:date|strftimedatefullshort}}',
            'fontsize' => 12,
            'width' => 120,
            'height' => 40,
            'lineheight' => 1.25,
            'overflow' => element::OVERFLOW_SHRINK,
            'minfontsize' => 6,
        ];

        // Control: the same form accepts valid values.
        $this->assertSame([], $form->validation($valid, []));

        $errors = $form->validation([
            'text' => '{{user:nosuchfield}} {{issue:date|nosuchformat}}',
            'width' => 0,
            'height' => 1000,
            'lineheight' => 5,
            'minfontsize' => 13,
        ] + $valid, []);
        $this->assertSame(['text', 'widthgroup', 'heightgroup', 'lineheight', 'minfontsize'], array_keys($errors));
        $this->assertStringContainsString('{{user:nosuchfield}}, {{issue:date|nosuchformat}}', $errors['text']);

        $errors = $form->validation(['text' => str_repeat('a', element::MAX_TEXT_LENGTH + 1)] + $valid, []);
        $this->assertSame(['text'], array_keys($errors));

        // The smallest size is not asked for when the text overflows.
        $errors = $form->validation(['overflow' => element::OVERFLOW_VISIBLE, 'minfontsize' => 99] + $valid, []);
        $this->assertSame([], $errors);
    }

    /**
     * A variable the author may not choose is refused however its braces are written, when the text prints it.
     */
    public function test_validation_judges_the_text_as_printed(): void {
        // On, so a check that ran the filters would read one language only.
        filter_set_global_state('multilang', TEXTFILTER_ON);
        $this->setAdminUser();
        $form = $this->get_generator()->create_template_and_edit_element_form('paragraph');
        $data = [
            'fontsize' => 12,
            'width' => 120,
            'height' => 40,
            'lineheight' => 1.25,
            'overflow' => element::OVERFLOW_VISIBLE,
        ];
        $texts = [
            'character references' => '&#123;&#123;field:secret}}',
            'a closing brace as a character reference' => '{{field:secret}&#125;',
            'a comment' => '{<!---->{field:secret}}',
            'an unknown tag' => '{<x>{field:secret}}',
            'an unwrapped link' => '{<a></a>{field:secret}}',
            'the second language' => '<span lang="en" class="multilang">Secret</span>'
                . '<span lang="pt" class="multilang">{<!---->{field:secret}}</span>',
        ];
        issue_handler::create()->ensure_field_exists('secret', 'text', 'Secret', true, 'Preview secret');

        // Control: while the field is visible on templates, each text is accepted.
        foreach ($texts as $case => $text) {
            $this->assertSame([], $form->validation(['text' => $text] + $data, []), $case);
        }

        $field = issue_handler::create()->find_field_by_shortname('secret');
        $field->set('configdata', json_encode(['visible' => 0, 'previewvalue' => 'Preview secret']));
        $field->save();
        issue_handler::reset_caches();

        foreach ($texts as $case => $text) {
            $errors = $form->validation(['text' => $text] + $data, []);
            $this->assertSame(['text'], array_keys($errors), $case);
            $this->assertStringContainsString('{{field:secret}}', $errors['text'], $case);
        }

        // What is stored is still checked: a variable broken by markup the cleaning removes is reported as written,
        // and so is one that never prints.
        foreach (['{{user:<x>fullname}}', '<!-- {{user:nosuchfield}} -->'] as $text) {
            $errors = $form->validation(['text' => $text] + $data, []);
            $this->assertSame(['text'], array_keys($errors), $text);
        }

        // One mistake is listed once, as written.
        $errors = $form->validation(['text' => '{{a & b}}'] + $data, []);
        $this->assertSame(1, substr_count($errors['text'], '{{a '));
    }

    /**
     * A filter that joins braces the text keeps apart makes no variable, and a variable the text writes prints.
     */
    public function test_a_filter_makes_no_variable(): void {
        filter_set_global_state('multilang', TEXTFILTER_ON);
        set_config('allowfilters', 'multilang', 'tool_certificate');
        issue_handler::create()->ensure_field_exists('secret', 'text', 'Secret', false, 'Preview secret');
        $learner = $this->getDataGenerator()->create_user(['firstname' => 'Ana', 'lastname' => 'Souza']);
        $this->setAdminUser();
        $split = '{<span lang="en" class="multilang"></span><span lang="pt" class="multilang"></span>{field:secret}}';
        $element = $this->create_paragraph(['text' => $split]);
        $issue = $this->get_generator()->issue($element->get_template(), $learner, null, ['secret' => 'Classified']);
        $issue = \tool_certificate\template::get_issue_from_code($issue->code);

        // The precondition: the filter does join the braces.
        $this->assertStringContainsString('{{field:secret}}', element_helper::format_text($split));
        $this->assertStringNotContainsString('Classified', $element->get_html($learner, $issue, false));

        // Control: written whole, in each language of a multilingual text, the variable of a saved text prints.
        $element = $this->create_paragraph(['text' => '<span lang="en" class="multilang">Mark: {{field:secret}}</span>'
            . '<span lang="pt" class="multilang">Nota: {{field:secret}}</span>']);
        $this->assertSame('Mark: Classified', $element->get_html($learner, $issue, false));
    }

    /**
     * A course text area keeps its lists and tables, cleaned as the text around it; a text field stays text.
     */
    public function test_a_text_area_field_keeps_its_formatting(): void {
        $handler = issue_handler::create();
        $handler->ensure_field_exists('syllabus', 'textarea', 'Syllabus', true, '<ul><li>Preview topic</li></ul>');
        $handler->ensure_field_exists('note', 'text', 'Note', true, 'Preview note');
        $learner = $this->getDataGenerator()->create_user();
        $this->setAdminUser();
        $element = $this->create_paragraph(['text' => '<p>Syllabus:</p><p>{{field:syllabus}}</p><p>{{field:note}}</p>']);
        $issue = $this->get_generator()->issue($element->get_template(), $learner, null, [
            'syllabus' => '<ul><li style="font-size: 5em; color: #c00">One</li><li>{{user:email}}</li></ul>'
                . '<img src="http://example.com/x.png">',
            'note' => 'Plain note',
        ]);
        issue_handler::reset_caches();

        $html = $element->get_html(\core_user::get_user($learner->id), $issue, false);

        $this->assertStringStartsWith(
            '<p>Syllabus:</p><ul><li style="color: #c00;">One</li><li>{{user:email}}</li></ul>',
            $html
        );
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString($learner->email, $html);
        $this->assertStringContainsString('<p>Plain note</p>', $html);
        $variables = variables::get_all();
        $this->assertTrue($variables['field:syllabus']->is_rich());
        $this->assertFalse($variables['field:note']->is_rich());
        $this->assertStringContainsString(
            '<ul><li>Preview topic</li></ul>',
            $element->get_html($learner, null, true)
        );
    }

    /**
     * The padding a table asks for makes its cells, and so the text, taller: by the table's attribute, its style or
     * its first cell's, and the default where it asks for none.
     */
    public function test_a_table_padding_makes_the_cells_taller(): void {
        $this->setAdminUser();
        $height = function (string $table): float {
            $element = $this->create_paragraph(['text' => $table, 'width' => 120, 'height' => 200]);
            $html = $element->get_html(\core_user::get_user(get_admin()->id), null, true);
            return $element->get_layout($this->real_pdf(), $html, 'freesans', '')['height'];
        };
        $cells = '<tr><td>one</td><td>two</td></tr><tr><td>three</td><td>four</td></tr></table>';
        $default = $height('<table border="1">' . $cells);

        $this->assertEqualsWithDelta($default, $height('<table border="1" cellpadding="2">' . $cells), 0.01);
        $this->assertGreaterThan($default + 5, $height('<table border="1" cellpadding="10">' . $cells));
        $this->assertGreaterThan($default + 5, $height('<table border="1" style="padding: 10px">' . $cells));
        $padded = '<table border="1"><tr><td style="padding: 10px">one</td><td>two</td></tr>';
        $this->assertGreaterThan($default + 5, $height($padded . '<tr><td>three</td><td>four</td></tr></table>'));
        // Cut at the largest.
        $this->assertEqualsWithDelta(
            $height('<table border="1" cellpadding="40">' . $cells),
            $height('<table border="1" cellpadding="400">' . $cells),
            0.01
        );
    }

    /**
     * A list that leaves TCPDF no room prints, and measures, as lines: drawn as a list it would add pages until
     * the memory runs out. An ordered list three levels deep in a box 4 cm wide is one TCPDF does that with.
     */
    public function test_a_list_without_room_prints_as_lines(): void {
        global $USER;
        $this->setAdminUser();
        $list = str_repeat('<ol><li>abc', 3) . str_repeat('</li></ol>', 3);
        $element = $this->create_paragraph(['text' => $list, 'width' => 40]);

        // Measured.
        $layout = $element->get_layout($this->guarded_pdf(), $list, 'freesans', '');
        $this->assertLessThan(40, $layout['height']);

        // Drawn.
        $pdf = $this->guarded_pdf();
        $element->render($pdf, true, $USER, null);
        $this->assertSame(1, $pdf->getNumPages());
    }

    /**
     * A field that holds a table, printed in a cell of the text's own table, becomes lines there.
     */
    public function test_a_table_value_in_a_cell_becomes_lines(): void {
        $handler = issue_handler::create();
        $handler->ensure_field_exists('syllabus', 'textarea', 'Syllabus', true, '');
        $learner = $this->getDataGenerator()->create_user();
        $this->setAdminUser();
        $element = $this->create_paragraph(['text' => '<table><thead><tr><th>{{field:syllabus}}</th></tr></thead>'
            . '<tbody><tr><td rowspan="2">{{field:syllabus}}</td><td>y</td></tr><tr><td>x</td></tr></tbody></table>']);
        $issue = $this->get_generator()->issue($element->get_template(), $learner, null, [
            'syllabus' => '<table><tr><td>a</td></tr></table>',
        ]);
        issue_handler::reset_caches();

        $html = $element->get_html(\core_user::get_user($learner->id), $issue, false);

        $this->assertSame(1, substr_count($html, '<table'));
        $errors = [];
        set_error_handler(function (int $number, string $message) use (&$errors): bool {
            $errors[] = $message;
            return true;
        });
        try {
            $this->real_pdf()->writeHTMLCell(100, 0, 10, 10, $html, 0, 1);
        } finally {
            restore_error_handler();
        }
        $this->assertSame([], $errors);
    }

    /**
     * An issue field that no certificate has stored yet is offered and accepted: the form creates it first.
     */
    public function test_issue_fields_are_offered_before_any_certificate_is_issued(): void {
        global $CFG;
        require_once(__DIR__ . '/fixtures/certificate_fields.php');
        // The callbacks are read from this cache, so the fixture stands for the issuing components.
        \cache::make('core', 'plugin_functions')->set(
            $CFG->allversionshash . '_tool_certificate_fields_libphp',
            ['tool' => ['certificate' => 'certificateelement_paragraph_fixture_certificate_fields']]
        );
        $this->setAdminUser();
        $data = [
            'text' => '{{field:coursefullname}}',
            'fontsize' => 12,
            'width' => 120,
            'height' => 40,
            'lineheight' => 1.25,
            'overflow' => element::OVERFLOW_VISIBLE,
        ];

        // Precondition: no certificate has been issued, so there is no such field and no such variable.
        $handler = issue_handler::create();
        $this->assertNull($handler->find_field_by_shortname('coursefullname'));
        $this->assertArrayNotHasKey('field:coursefullname', \tool_certificate\local\variables::get_all());

        $form = $this->get_generator()->create_template_and_edit_element_form('paragraph');
        // The option of the variables list, not the example the help text gives.
        $this->assertStringContainsString('value="{{field:coursefullname}}"', $form->render());

        // Saved without the form having been drawn, as a submitted dynamic form is checked.
        $handler->find_field_by_shortname('coursefullname')->delete();
        issue_handler::reset_caches();
        $this->assertNull(issue_handler::create()->find_field_by_shortname('coursefullname'));
        $this->assertSame([], $form->validation($data, []));

        // Control: a field no component declares is still refused.
        $errors = $form->validation(['text' => '{{field:nosuchfield}}'] + $data, []);
        $this->assertSame(['text'], array_keys($errors));
    }

    /**
     * Settings stored by any path print within their bounds.
     */
    public function test_settings_are_bounded(): void {
        $element = $this->create_paragraph();
        $element->save((object) ['data' => json_encode([
            'text' => ['not', 'a', 'string'],
            'height' => -5,
            'textalign' => 'X',
            'valign' => 'Q',
            'lineheight' => 9,
            'overflow' => 'clip',
            'minfontsize' => 1,
        ])]);

        $this->assertSame([
            'text' => '',
            'height' => 1,
            'textalign' => 'L',
            'valign' => 'T',
            'lineheight' => element::MAX_LINE_HEIGHT,
            'overflow' => element::OVERFLOW_SHRINK,
            'minfontsize' => element::MIN_FONT_SIZE,
        ], $element->get_settings());
    }

    /**
     * The form shows the stored settings.
     */
    public function test_prepare_data_for_form(): void {
        $element = $this->create_paragraph(['valign' => 'M', 'overflow' => element::OVERFLOW_VISIBLE, 'height' => 55]);

        $record = $element->prepare_data_for_form();

        $this->assertSame('M', $record->valign);
        $this->assertSame(element::OVERFLOW_VISIBLE, $record->overflow);
        $this->assertSame(55, $record->height);
        $this->assertSame('Certified: {{user:fullname}}', $record->text);
    }

    /**
     * A text taller than the box shrinks until it fits, and the PDF is left as it was.
     */
    public function test_layout_shrinks_to_fit(): void {
        $element = $this->create_paragraph(['width' => 60, 'height' => 20, 'text' => self::LONG_TEXT]);
        $pdf = $this->real_pdf();
        $y = $pdf->GetY();

        $layout = $element->get_layout($pdf, self::LONG_TEXT, 'freesans', '');

        $this->assertLessThan(12, $layout['fontsize']);
        $this->assertGreaterThanOrEqual(6, $layout['fontsize']);
        $this->assertLessThanOrEqual(20, $layout['height']);
        $this->assertEquals(30.0, $layout['y']);
        $this->assertSame(1, $pdf->getNumPages());
        $this->assertEquals($y, $pdf->GetY());

        // Control: the same text at its own size is taller than the box.
        $element->save((object) ['data' => json_encode(['overflow' => element::OVERFLOW_VISIBLE] + $element->get_settings())]);
        $layout = $element->get_layout($pdf, self::LONG_TEXT, 'freesans', '');
        $this->assertEquals(12, $layout['fontsize']);
        $this->assertGreaterThan(20, $layout['height']);
    }

    /**
     * A text that does not fit even at the smallest size prints at that size.
     */
    public function test_layout_stops_at_the_smallest_size(): void {
        $element = $this->create_paragraph(['width' => 30, 'height' => 5, 'minfontsize' => 10]);

        $layout = $element->get_layout($this->real_pdf(), self::LONG_TEXT, 'freesans', '');

        $this->assertEquals(10, $layout['fontsize']);
        $this->assertGreaterThan(5, $layout['height']);
    }

    /**
     * A short text sits in the middle or at the bottom of the box, and the box follows its reference point.
     */
    public function test_layout_alignment(): void {
        $element = $this->create_paragraph(['valign' => 'M', 'refpoint' => 1, 'posx' => 150, 'width' => 100]);
        $layout = $element->get_layout($this->real_pdf(), 'One line', 'freesans', '');
        $this->assertEqualsWithDelta(30 + (40 - $layout['height']) / 2, $layout['y'], 0.001);
        $this->assertEquals(100.0, $layout['x']);

        $element = $this->create_paragraph(['valign' => 'B', 'refpoint' => 2, 'posx' => 150, 'width' => 100]);
        $layout = $element->get_layout($this->real_pdf(), 'One line', 'freesans', '');
        $this->assertEqualsWithDelta(30 + 40 - $layout['height'], $layout['y'], 0.001);
        $this->assertEquals(50.0, $layout['x']);
    }

    /**
     * The editor shows the box at its height, with the current user's values and no markup beyond the allowlist.
     */
    public function test_render_html(): void {
        global $DB;
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Ana', 'lastname' => 'Souza']);
        // Core's user creation strips tags from a name, so the markup is written the way an authentication sync can.
        $DB->set_field('user', 'lastname', '<b>Souza</b>', ['id' => $user->id]);
        $user = \core_user::get_user($user->id);
        $this->assertSame('<b>Souza</b>', $user->lastname);
        $this->setUser($user);
        $element = $this->create_paragraph([
            'text' => '<script>alert(1)</script><a href="http://example.com"><img src="http://example.com/x.png"></a>'
                . '<table onclick="x"><tr><td>Certified: {{user:fullname}}</td></tr></table>',
            'height' => 35,
            'valign' => 'B',
        ]);

        $html = $element->render_html();

        $this->assertStringContainsString('data-height="35"', $html);
        $this->assertStringContainsString('justify-content: flex-end;', $html);
        $this->assertStringContainsString('Certified: Ana &lt;b&gt;Souza&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<script', $html);
        // Core's cleaning keeps links, images and a table's attributes; the allowlist does not, in the editor as
        // on the certificate.
        $this->assertStringContainsString('<table cellpadding="2"><tr><td>', $html);
        $this->assertStringNotContainsString('<a ', $html);
        $this->assertStringNotContainsString('<img', $html);
    }

    /**
     * The edit form renders, with the variables to insert after an empty first choice.
     */
    public function test_edit_element_form(): void {
        $this->setAdminUser();
        $form = $this->get_generator()->create_template_and_edit_element_form('paragraph');

        $html = $form->render();

        $this->assertStringContainsString('{{user:fullname}}', $html);
        $this->assertStringContainsString('name="insertvariable"', $html);
        // The first choice is empty, so picking any variable is a change the module hears.
        $this->assertSame(1, preg_match('~<select[^>]*name="insertvariable"[^>]*>\s*<option value=""~', $html));
    }
}
