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

namespace tool_certificate;

use advanced_testcase;
use tool_certificate_generator;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for functions in observer.php
 *
 * @package     tool_certificate
 * @copyright   2020 Mikel Martín <mikel@moodle.com>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[Group('tool_certificate')]
#[CoversClass(\tool_certificate_observer::class)]
final class observer_test extends advanced_testcase {
    /**
     * Test setup
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Get certificate generator
     * @return tool_certificate_generator
     */
    protected function get_generator(): tool_certificate_generator {
        return $this->getDataGenerator()->get_plugin_generator('tool_certificate');
    }

    /**
     * Test issues with courseid are removed when course is deleted.
     *
     * @return void
     */
    public function test_course_deleted(): void {
        global $DB;

        $course1 = $this->getDataGenerator()->create_course();
        $course2 = $this->getDataGenerator()->create_course();

        $user1 = $this->getDataGenerator()->create_and_enrol($course1);
        $user2 = $this->getDataGenerator()->create_and_enrol($course1);

        $certificate1 = $this->get_generator()->create_template((object)['name' => 'Template 01']);
        $certificate2 = $this->get_generator()->create_template((object)['name' => 'Template 02']);
        // Using dummy component name.
        $certificate1->issue_certificate($user1->id, null, [], 'mod_myawesomecert', $course1->id);
        $certificate2->issue_certificate($user1->id, null, [], 'mod_myawesomecert', $course1->id);
        $certificate2->issue_certificate($user2->id, null, [], 'mod_myawesomecert', $course1->id);

        $certificate1->issue_certificate($user1->id, null, [], 'mod_myawesomecert', $course2->id);

        $this->assertEquals(3, $DB->count_records('tool_certificate_issues', ['courseid' => $course1->id]));
        $this->assertEquals(1, $DB->count_records('tool_certificate_issues', ['courseid' => $course2->id]));

        ob_start();
        delete_course($course1);
        ob_end_clean();

        $this->assertEmpty($DB->count_records('tool_certificate_issues', ['courseid' => $course1->id]));
        $this->assertEquals(1, $DB->count_records('tool_certificate_issues', ['courseid' => $course2->id]));
    }

    /**
     * A deleted course's issues go with the custom field values stored with them and their PDFs; another course's
     * stay.
     */
    public function test_course_deleted_removes_the_issue_field_data_and_files(): void {
        global $DB;
        // A test before this one may leave the handler singleton holding fields of its rolled-back transaction (the
        // course certificate activity provisions them when it is installed).
        \tool_certificate\customfield\issue_handler::reset_caches();
        $handler = \tool_certificate\customfield\issue_handler::create();
        $handler->ensure_field_exists('coursefullname', 'text', 'Course', true);
        \tool_certificate\customfield\issue_handler::reset_caches();
        $fieldid = (int) $handler->find_field_by_shortname('coursefullname')->get('id');
        $course1 = $this->getDataGenerator()->create_course();
        $course2 = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $template = $this->get_generator()->create_template((object) ['name' => 'Template 01']);
        $gone = $template->issue_certificate($user->id, null, ['coursefullname' => 'One'], 'mod_myawesomecert', $course1->id);
        $kept = $template->issue_certificate($user->id, null, ['coursefullname' => 'Two'], 'mod_myawesomecert', $course2->id);
        $files = fn(int $issueid): int => count(get_file_storage()->get_area_files(
            \context_system::instance()->id,
            'tool_certificate',
            'issues',
            $issueid,
            '',
            false
        ));
        $this->assertEquals(1, $DB->count_records('customfield_data', ['fieldid' => $fieldid, 'instanceid' => $gone]));
        $this->assertEquals(1, $files($gone));

        ob_start();
        delete_course($course1);
        ob_end_clean();

        $this->assertEquals(0, $DB->count_records('customfield_data', ['fieldid' => $fieldid, 'instanceid' => $gone]));
        $this->assertEquals(0, $files($gone));
        // Control: the other course's issue keeps its value and its PDF.
        $this->assertEquals(1, $DB->count_records('customfield_data', ['fieldid' => $fieldid, 'instanceid' => $kept]));
        $this->assertEquals(1, $files($kept));
    }
}
