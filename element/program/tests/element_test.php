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

namespace certificateelement_program;

use advanced_testcase;
use tool_certificate_generator;
use core_text;
use stdClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Unit tests for code element.
 *
 * @package    certificateelement_program
 * @copyright  2018 Daniel Neis Araujo <daniel@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[Group('tool_certificate')]
#[CoversClass(element::class)]
final class element_test extends advanced_testcase {
    /**
     * Test set up.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        \tool_certificate\customfield\issue_handler::reset_caches();
    }

    /**
     * Get certificate generator
     * @return tool_certificate_generator
     */
    protected function get_generator(): tool_certificate_generator {
        return $this->getDataGenerator()->get_plugin_generator('tool_certificate');
    }

    /**
     * Test format_preview_data
     */
    public function test_format_preview_data(): void {
        $certificate1 = $this->get_generator()->create_template((object)['name' => 'Certificate 1']);
        $pageid = $this->get_generator()->create_page($certificate1)->get_id();
        $element = new stdClass();
        \tool_certificate\customfield\issue_handler::create()->ensure_field_exists(
            'certificationname',
            'text',
            'Certification name preview',
            true,
            'Certification name preview'
        );
        $element->data = json_encode(['display' => 'certificationname']);
        /** @var \certificateelement_program\element $e */
        $e = $this->get_generator()->new_element($pageid, 'program', $element);
        $this->assertTrue(strpos($e->format_preview_data(), 'Certification name preview') >= 0);

        \tool_certificate\customfield\issue_handler::create()->ensure_field_exists(
            'programname',
            'text',
            'Program name preview',
            true,
            'Program name preview'
        );
        $element->data = json_encode(['display' => 'programname']);
        /** @var \certificateelement_program\element $e */
        $e = $this->get_generator()->new_element($pageid, 'program', $element);
        $this->assertTrue(strpos($e->format_preview_data(), 'Program name preview') >= 0);

        $element->data = json_encode(['display' => 'completiondate']);
        /** @var \certificateelement_program\element $e */
        $e = $this->get_generator()->new_element($pageid, 'program', $element);
        $this->assertFalse(empty($e->format_preview_data()));

        $element->data = json_encode(['display' => 'completedcourses']);
        /** @var \certificateelement_program\element $e */
        $e = $this->get_generator()->new_element($pageid, 'program', $element);
        $this->assertFalse(empty($e->format_preview_data()));
    }

    /**
     * Test format_issue_data
     */
    public function test_format_issue_data(): void {
        $certificate1 = $this->get_generator()->create_template((object)['name' => 'Certificate 1']);
        $pageid = $this->get_generator()->create_page($certificate1)->get_id();
        $element = new stdClass();

        // Create issue customfields.
        $handler = \tool_certificate\customfield\issue_handler::create();
        $handler->ensure_field_exists(
            'certificationname',
            'text',
            'Certification name preview',
            true,
            'Certification name preview'
        );
        $handler->ensure_field_exists('programname', 'text', 'Program name', true, 'Program name preview');
        $handler->ensure_field_exists(
            'programcompletiondate',
            'date',
            'Program completion date',
            true,
            userdate(strtotime(date('Y-01-01')), get_string('strftimedatefullshort')),
            ['includetime' => false]
        );
        $handler->ensure_field_exists(
            'programcompletedcourses',
            'textarea',
            'Courses completed in program',
            true,
            '<ul><li>C01</li><li>C02</li><li>C03</li></ul>'
        );

        $element->data = json_encode(['display' => 'certificationname']);
        /** @var \certificateelement_program\element $e */
        $e = $this->get_generator()->new_element($pageid, 'program', $element);

        $user1 = $this->getDataGenerator()->create_user();

        $data = ['certificationname' => 'Certification 1', 'programname' => 'Program 1', 'programcompletiondate' => '1/2/12',
                 'programcompletedcourses' => '<p>Course1,<br>Course2</p>', ];
        $issueid = $certificate1->issue_certificate($user1->id, null, $data, 'tool_program');
        $issue = (object)['id' => $issueid];

        $element->data = json_encode(['display' => 'certificationname']);
        /** @var \certificateelement_program\element $e */
        $e = $this->get_generator()->new_element($pageid, 'program', $element);
        $this->assertEquals($data['certificationname'], $e->format_issue_data($issue));

        $element->data = json_encode(['display' => 'programname']);
        /** @var \certificateelement_program\element $e */
        $e = $this->get_generator()->new_element($pageid, 'program', $element);
        $this->assertEquals($data['programname'], $e->format_issue_data($issue));

        $element->data = json_encode(['display' => 'programcompletiondate']);
        /** @var \certificateelement_program\element $e */
        $e = $this->get_generator()->new_element($pageid, 'program', $element);
        $this->assertEquals('1/2/12', $e->format_issue_data($issue));

        $element->data = json_encode(['display' => 'programcompletedcourses']);
        /** @var \certificateelement_program\element $e */
        $e = $this->get_generator()->new_element($pageid, 'program', $element);
        $this->assertEquals('<p>Course1,<br />Course2</p>', $e->format_issue_data($issue));
    }

    /**
     * A preview that carries an unsaved issue shows the values its data names, and placeholders for the rest.
     */
    public function test_format_preview_data_with_known_values(): void {
        $certificate1 = $this->get_generator()->create_template((object)['name' => 'Certificate 1']);
        $pageid = $this->get_generator()->create_page($certificate1)->get_id();
        $handler = \tool_certificate\customfield\issue_handler::create();
        $handler->ensure_field_exists('coursefullname', 'text', 'Course full name', true, 'Course full name');
        $handler->ensure_field_exists('coursegrade', 'text', 'Course grade', true, 'Grade');
        $handler->ensure_field_exists('coursecustomfield_area', 'text', 'Course: Area', true, 'Area');
        $element = (object) ['data' => json_encode(['display' => 'coursefullname'])];
        $fullname = $this->get_generator()->new_element($pageid, 'program', $element);
        $element = (object) ['data' => json_encode(['display' => 'coursegrade'])];
        $grade = $this->get_generator()->new_element($pageid, 'program', $element);
        $element = (object) ['data' => json_encode(['display' => 'coursecustomfield_area'])];
        $area = $this->get_generator()->new_element($pageid, 'program', $element);

        // Control: without an issue every field shows its preview value.
        $this->assertSame('Course full name', $fullname->format_preview_data());
        $this->assertSame('Grade', $grade->format_preview_data());
        $this->assertSame('Area', $area->format_preview_data());

        $issue = (object) ['id' => 0, 'data' => json_encode(['coursefullname' => 'Ethics & law', 'coursecustomfield_area' => ''])];
        $this->assertSame('Ethics &amp; law', $fullname->format_preview_data($issue));
        // A field the issue does not name keeps its preview value.
        $this->assertSame('Grade', $grade->format_preview_data($issue));
        // A field the issue names empty prints nothing, as the issued certificate would, not its name.
        $this->assertSame('', $area->format_preview_data($issue));
        // A value that reads as false in PHP is still a value.
        $issue = (object) ['id' => 0, 'data' => json_encode(['coursecustomfield_area' => '0'])];
        $this->assertSame('0', $area->format_preview_data($issue));
    }

    /**
     * Test save_unique_data
     */
    public function test_save_unique_data(): void {
        global $DB;
        $certificate1 = $this->get_generator()->create_template((object)['name' => 'Certificate 1']);
        $pageid = $this->get_generator()->create_page($certificate1)->get_id();
        $e = $this->get_generator()->new_element($pageid, 'program');
        $newdata = (object)['display' => 'certificationname'];
        $expected = json_encode($newdata);
        $e->save_form_data($newdata);
        $el = $DB->get_record('tool_certificate_elements', ['id' => $e->get_id()]);
        $this->assertEquals($expected, $el->data);
    }

    /**
     * Test rendering
     */
    public function test_render_content(): void {
        $certificate1 = $this->get_generator()->create_template((object)['name' => 'Certificate 1']);
        $pageid = $this->get_generator()->create_page($certificate1)->get_id();
        foreach (['programname', 'certificationname', 'completiondate', 'programcompletedcourses'] as $displaytype) {
            $formdata = ['display' => $displaytype];
            $e = $this->get_generator()->create_element($pageid, 'program', $formdata);
            $this->assertNotEmpty($e->render_html());
        }

        // Generate PDF for preview.
        $filecontents = $this->get_generator()->generate_pdf($certificate1, true);
        $this->assertGreaterThan(30000, core_text::strlen($filecontents, '8bit'));

        // Generate PDF for issue.
        $issue = $this->get_generator()->issue(
            $certificate1,
            $this->getDataGenerator()->create_user(),
            null,
            ['programname' => 'P', 'certificationname' => 'C', 'programcompletiondate' => '1/1/11',
            'programcompletedcourses' => 'list',
            ],
            'tool_certification'
        );
        $filecontents = $this->get_generator()->generate_pdf($certificate1, false, $issue);
        $this->assertGreaterThan(30000, core_text::strlen($filecontents, '8bit'));
    }

    /**
     * A text-area field with a list is printed in a box too narrow for the list's indents as lines: drawn as a
     * list, TCPDF adds pages until the memory runs out.
     */
    public function test_a_text_area_field_in_a_narrow_box_prints(): void {
        $handler = \tool_certificate\customfield\issue_handler::create();
        $handler->ensure_field_exists('syllabus', 'textarea', 'Syllabus', true, '');
        $this->setAdminUser();
        $template = $this->get_generator()->create_template((object) ['name' => 'Certificate 1']);
        $pageid = $this->get_generator()->create_page($template)->get_id();
        $element = $this->get_generator()->create_element($pageid, 'program', [
            'display' => 'syllabus', 'font' => 'freesans', 'fontsize' => 12, 'colour' => '#000000',
            'posx' => 20, 'posy' => 30, 'refpoint' => 0, 'width' => 40,
        ]);
        $issue = $this->get_generator()->issue($template, $this->getDataGenerator()->create_user(), null, [
            'syllabus' => str_repeat('<ol><li>abc', 3) . str_repeat('</li></ol>', 3),
        ]);
        \tool_certificate\customfield\issue_handler::reset_caches();

        $pdf = $this->get_generator()->create_guarded_pdf();
        $element->render($pdf, false, \core_user::get_user($issue->userid), $issue);
        $this->assertSame(1, $pdf->getNumPages());
    }

    /**
     * Tests that the edit element form can be initiated without any errors
     */
    public function test_edit_element_form(): void {
        $this->setAdminUser();

        preg_match('|^certificateelement_(\w*)\\\\|', get_class($this), $matches);
        $form = $this->get_generator()->create_template_and_edit_element_form($matches[1]);
        $this->assertNotEmpty($form->render());
    }
}
