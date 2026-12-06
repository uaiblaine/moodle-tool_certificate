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

namespace tool_certificate\output;

use tool_certificate\reportbuilder\local\systemreports\templates;

/**
 * Tests that the site course is the system level of the manage templates page, not a course.
 *
 * @package    tool_certificate
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certificate\output\templates_page
 */
#[\PHPUnit\Framework\Attributes\CoversClass(templates_page::class)]
final class templates_page_test extends \advanced_testcase {
    /**
     * resetAfterTest() does not restore superglobals.
     */
    protected function tearDown(): void {
        unset($_GET['courseid']);
        parent::tearDown();
    }

    /**
     * The report of the site course is a system report; an ordinary course keeps its own context.
     */
    public function test_the_site_course_report_is_in_the_system_context(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_url('/admin/tool/certificate/manage_templates.php');
        $course = $this->getDataGenerator()->create_course();

        (new templates_page())->export_for_template($PAGE->get_renderer('core'));
        $this->assertEquals([\context_system::instance()->id], $this->report_contextids());

        (new templates_page((int) $course->id))->export_for_template($PAGE->get_renderer('core'));
        $this->assertEqualsCanonicalizing(
            [\context_system::instance()->id, \context_course::instance($course->id)->id],
            $this->report_contextids()
        );
    }

    /**
     * Asking the page for the site course by id gives the system page, as asking for no course does.
     */
    public function test_the_page_treats_a_requested_site_course_as_the_system_page(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        global $PAGE;
        $html = $this->request_manage_templates((int) SITEID);
        $this->assertStringContainsString('data-contextid="' . \context_system::instance()->id . '"', $html);
        $this->assertStringNotContainsString('limitedwidth', $PAGE->bodyclasses);
    }

    /**
     * The control for the page: an ordinary course is requested as a course page.
     */
    public function test_the_page_of_an_ordinary_course_is_in_that_course(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();

        global $PAGE;
        $html = $this->request_manage_templates((int) $course->id);
        $this->assertStringContainsString('data-contextid="' . \context_course::instance($course->id)->id . '"', $html);
        $this->assertStringContainsString('limitedwidth', $PAGE->bodyclasses);
    }

    /**
     * A requested course id of 0 is the system page: the report is built for the site course, not for course 0.
     */
    public function test_a_requested_course_id_of_zero_is_the_system_page(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        global $PAGE;
        $html = $this->request_manage_templates(0);
        $this->assertStringContainsString('data-contextid="' . \context_system::instance()->id . '"', $html);
        $this->assertStringNotContainsString('limitedwidth', $PAGE->bodyclasses);
    }

    /**
     * The course variant of the page asks for entry to the course, as core's course pages do: a manager of the
     * course's category who may not enter the course is sent away and sees no page, one who is enrolled sees it.
     */
    public function test_the_course_page_needs_entry_to_the_course(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $category = $generator->create_category();
        $course = $generator->create_course(['category' => $category->id, 'fullname' => 'Course for enrolled people']);
        $roleid = $generator->create_role();
        assign_capability('tool/certificate:manage', CAP_ALLOW, $roleid, \context_system::instance()->id, true);
        $manager = $generator->create_user();
        role_assign($roleid, $manager->id, \context_coursecat::instance($category->id)->id);
        $this->setUser($manager);

        $entered = false;
        try {
            $this->request_manage_templates((int) $course->id);
            $entered = true;
        } catch (\moodle_exception $e) {
            $this->assertNotEquals('issueormangenotallowed', $e->errorcode);
        }
        $this->assertFalse($entered, 'A manager who may not enter the course must not get its page');

        $generator->enrol_user($manager->id, $course->id, 'student');
        $html = $this->request_manage_templates((int) $course->id);
        $this->assertStringContainsString('Course for enrolled people', $html);
    }

    /**
     * The context ids the templates report has been created in.
     *
     * @return array
     */
    private function report_contextids(): array {
        global $DB;
        return array_values($DB->get_fieldset_select(
            \core_reportbuilder\local\models\report::TABLE,
            'contextid',
            'source = ?',
            [templates::class]
        ));
    }

    /**
     * Run manage_templates.php for a course id from the query string.
     *
     * @param int $courseid The requested course.
     * @return string What the script printed.
     */
    private function request_manage_templates(int $courseid): string {
        global $CFG, $DB, $PAGE, $OUTPUT, $USER, $SITE, $COURSE, $SESSION;
        $_GET['courseid'] = $courseid;
        $cwd = getcwd();
        // The script includes config.php by a relative path.
        chdir($CFG->dirroot . '/admin/tool/certificate');
        ob_start();
        try {
            require($CFG->dirroot . '/admin/tool/certificate/manage_templates.php');
        } finally {
            $html = (string) ob_get_clean();
            chdir($cwd);
        }
        return $html;
    }
}
