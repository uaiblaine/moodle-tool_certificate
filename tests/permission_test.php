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
use context_system;
use context_course;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for functions in lib.php
 *
 * @package     tool_certificate
 * @copyright   2020 Mikel Martín <mikel@moodle.com>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[Group('tool_certificate')]
#[CoversClass(\tool_certificate\permission::class)]
final class permission_test extends advanced_testcase {
    /**
     * @var \stdClass
     */
    private $course1;
    /**
     * @var \tool_certificate\template
     */
    private $template1;
    /**
     * @var \tool_certificate\template
     */
    private $template2;
    /**
     * @var \tool_certificate\template
     */
    private $template3;
    /**
     * @var \tool_certificate\template
     */
    private $template4;
    /**
     * @var \tool_certificate\template
     */
    private $template5;

    /**
     * Get certificate generator
     * @return tool_certificate_generator
     */
    protected function get_generator(): tool_certificate_generator {
        return $this->getDataGenerator()->get_plugin_generator('tool_certificate');
    }

    /**
     * Set up
     */
    public function setUp(): void {
        parent::setUp();
        // Create category tree.
        $cat1 = $this->getDataGenerator()->create_category();
        $cat2 = $this->getDataGenerator()->create_category(['parent' => $cat1->id]);
        $cat3 = $this->getDataGenerator()->create_category(['parent' => $cat2->id]);

        // Create templates.
        $this->template1 = $this->get_generator()->create_template((object)['name' => 'Certificate 1']);
        $this->template2 = $this->get_generator()->create_template((object)['name' => 'Certificate 2']);
        $this->template3 = $this->get_generator()->create_template((object)['name' => 'Certificate 3', 'categoryid' => $cat1->id]);
        $this->template4 = $this->get_generator()->create_template((object)['name' => 'Certificate 4', 'categoryid' => $cat2->id]);
        $this->template5 = $this->get_generator()->create_template((object)['name' => 'Certificate 5', 'categoryid' => $cat3->id]);

        // Create course.
        $this->course1 = $this->getDataGenerator()->create_course(['category' => $cat3->id]);

        /*
         * Now we have
         * System context
         *      $template1
         *      $template2
         *      $category1
         *          $template3
         *          $category2
         *              $template2
         *              $category3
         *                  $template3
         *                  $template4
         * structure.
         */

        $this->resetAfterTest();
    }

    /**
     * Test for get_visible_templates as admin user.
     */
    public function test_get_visible_templates_as_admin(): void {
        $this->setAdminUser();

        // Check admin user can see all the templates.
        $visibletemplates = \tool_certificate\permission::get_visible_templates(context_system::instance());
        $this->assertCount(5, $visibletemplates);
    }

    /**
     * Test for get_visible_templates as teacher user.
     */
    public function test_get_visible_templates_as_teacher(): void {
        // Creater user with role 'editingteacher'.
        $user1 = $this->getDataGenerator()->create_and_enrol($this->course1, 'editingteacher');
        $this->setUser($user1);

        $visibletemplates = \tool_certificate\permission::get_visible_templates(context_course::instance($this->course1->id));

        // Sanity check.
        $this->assertCount(0, $visibletemplates);

        // Update template1 to 'shared'.
        (new \tool_certificate\persistent\template($this->template1->get_id(), (object)['shared' => true]))->save();
        $visibletemplates = \tool_certificate\permission::get_visible_templates(context_course::instance($this->course1->id));
        // Check that template1 is now visible for the user.
        $this->assertCount(1, $visibletemplates);
        $this->assertEquals($this->template1->get_name(), $visibletemplates[$this->template1->get_id()]->name);

        // Update template3 to 'shared'.
        (new \tool_certificate\persistent\template($this->template3->get_id(), (object)['shared' => true]))->save();
        $visibletemplates = \tool_certificate\permission::get_visible_templates(context_course::instance($this->course1->id));
        // Check that template1 and template3 are now visible for the user.
        $this->assertCount(2, $visibletemplates);
        $this->assertEquals($this->template3->get_name(), $visibletemplates[$this->template3->get_id()]->name);

        // Update template5 to 'shared'.
        (new \tool_certificate\persistent\template($this->template5->get_id(), (object)['shared' => true]))->save();
        $visibletemplates = \tool_certificate\permission::get_visible_templates(context_course::instance($this->course1->id));
        // Check that template1, template3 and template5 are now visible for the user.
        $this->assertCount(3, $visibletemplates);
        $this->assertEquals($this->template5->get_name(), $visibletemplates[$this->template5->get_id()]->name);

        // Update template1 to not 'shared'.
        (new \tool_certificate\persistent\template($this->template1->get_id(), (object)['shared' => false]))->save();
        $visibletemplates = \tool_certificate\permission::get_visible_templates(context_course::instance($this->course1->id));
        // Check that template1 is not visible for the user now.
        $this->assertCount(2, $visibletemplates);
        $this->assertArrayNotHasKey($this->template1->get_id(), $visibletemplates);
    }

    /**
     * A teacher whose enrolment is suspended, in a course open to guests without a password, reads no certificate
     * of the course through the readers; the learner's own certificate and the site level stay as they were.
     */
    public function test_the_readers_refuse_a_lapsed_teacher_in_a_guest_open_course(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $coursecontext = context_course::instance($this->course1->id);
        $teacher = $generator->create_and_enrol($this->course1, 'editingteacher');
        $learner = $generator->create_and_enrol($this->course1, 'student');
        $issue = $this->get_generator()->issue($this->template1, $learner, null, [], 'tool_certificate', (int) $this->course1->id);
        $guest = $DB->get_record('enrol', ['courseid' => $this->course1->id, 'enrol' => 'guest'], '*', MUST_EXIST);
        enrol_get_plugin('guest')->update_status($guest, ENROL_INSTANCE_ENABLED);
        $manual = $DB->get_record('enrol', ['courseid' => $this->course1->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        enrol_get_plugin('manual')->update_user_enrol($manual, $teacher->id, ENROL_USER_SUSPENDED);
        enrol_get_plugin('manual')->update_user_enrol($manual, $learner->id, ENROL_USER_SUSPENDED);

        $this->setUser($teacher);
        // The convenient facts: the role outlives the enrolment, and core lets the teacher in as a guest.
        $this->assertTrue(has_capability('tool/certificate:issue', $coursecontext));
        $this->assertTrue(has_capability('tool/certificate:viewallcertificates', $coursecontext));
        $this->assertTrue(can_access_course($this->course1));
        $this->assertFalse(\tool_certificate\permission::enters_course($coursecontext));

        $this->assertFalse(\tool_certificate\permission::can_view_issue($this->template1, $issue, $coursecontext));
        $this->assertFalse(\tool_certificate\permission::can_view_list((int) $learner->id, $coursecontext));
        $this->assertFalse(\tool_certificate\permission::can_view_all_certificates($coursecontext));
        $this->assertFalse(\tool_certificate\permission::can_view_templates_in_context($coursecontext));

        // The learner's own certificate stays readable by its holder, whatever the state of their enrolment.
        $this->setUser($learner);
        $this->assertTrue(\tool_certificate\permission::can_view_issue($this->template1, $issue, $coursecontext));
        $this->assertTrue(\tool_certificate\permission::can_view_list((int) $learner->id, $coursecontext));

        // Control: the enrolment active again, the same calls answer yes.
        enrol_get_plugin('manual')->update_user_enrol($manual, $teacher->id, ENROL_USER_ACTIVE);
        $this->setUser($teacher);
        $this->assertTrue(\tool_certificate\permission::enters_course($coursecontext));
        $this->assertTrue(\tool_certificate\permission::can_view_issue($this->template1, $issue, $coursecontext));
        $this->assertTrue(\tool_certificate\permission::can_view_list((int) $learner->id, $coursecontext));
        $this->assertTrue(\tool_certificate\permission::can_view_all_certificates($coursecontext));
        $this->assertTrue(\tool_certificate\permission::can_view_templates_in_context($coursecontext));
    }

    /**
     * The readers' course rule leaves the site level alone: a role held in the system context reads there with no
     * enrolment anywhere.
     */
    public function test_the_readers_at_the_site_level_need_no_enrolment(): void {
        $manager = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->role_assign('manager', $manager->id, context_system::instance());
        $this->setUser($manager);
        $this->assertTrue(\tool_certificate\permission::can_view_all_certificates(context_system::instance()));
        $this->assertTrue(\tool_certificate\permission::can_view_templates_in_context(context_system::instance()));
        $this->assertTrue(\tool_certificate\permission::can_view_list((int) $manager->id + 1, context_system::instance()));
        $this->assertTrue(\tool_certificate\permission::enters_course(context_system::instance()));
    }
}
