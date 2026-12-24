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

declare(strict_types=1);

namespace tool_certificate\external;

use core_external\external_api;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use tool_certificate\template;

/**
 * Whom the issue form's user selector offers, entered through core's web service door.
 *
 * @package    tool_certificate
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[Group('tool_certificate')]
#[CoversClass(issues::class)]
#[CoversClass(template::class)]
final class potential_users_selector_test extends \advanced_testcase {
    /** @var \tool_certificate_generator */
    protected $certgenerator;

    /**
     * Set up.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->certgenerator = self::getDataGenerator()->get_plugin_generator('tool_certificate');
    }

    /**
     * Calls the selector as the browser's AJAX request does.
     *
     * @param int $templateid
     * @param int $limitnum
     * @param string $search
     * @return array core's answer: 'error', and 'exception' or 'data'
     */
    protected function call(int $templateid, int $limitnum = 0, string $search = ''): array {
        $_POST['sesskey'] = sesskey();
        return external_api::call_external_function(
            'tool_certificate_potential_users_selector',
            ['search' => $search, 'itemid' => $templateid, 'limitfrom' => 0, 'limitnum' => $limitnum],
            true
        );
    }

    /**
     * The ids of the users a successful call returned.
     *
     * @param array $answer
     * @return int[] sorted
     */
    protected function ids(array $answer): array {
        $this->assertFalse($answer['error'], json_encode($answer['exception'] ?? null));
        $ids = array_map('intval', array_column($answer['data'], 'id'));
        sort($ids);
        return $ids;
    }

    /**
     * A template in a course's context.
     *
     * @param \stdClass $course
     * @return template
     */
    protected function course_template(\stdClass $course): template {
        return $this->certgenerator->create_template((object) [
            'name' => 'Course template',
            'contextid' => \context_course::instance($course->id)->id,
        ]);
    }

    /**
     * A limit of 0, or above the cap, returns the cap; a smaller one is kept.
     */
    public function test_a_request_returns_at_most_the_cap(): void {
        // The form's selector lists 100 users and asks for one more, to tell "too many" apart.
        $cap = 101;
        $template = $this->certgenerator->create_template((object) ['name' => 'Site template']);
        for ($i = 0; $i < $cap + 4; $i++) {
            self::getDataGenerator()->create_user();
        }
        $this->setAdminUser();

        $this->assertCount($cap, $this->ids($this->call($template->get_id(), 0)));
        $this->assertCount($cap, $this->ids($this->call($template->get_id(), 5000)));
        // Control: a limit below the cap is the limit.
        $this->assertCount(3, $this->ids($this->call($template->get_id(), 3)));
        $this->assertSame($cap, issues::MAX_POTENTIAL_USERS);
    }

    /**
     * A course template offers only the course's actively enrolled users; a site template offers anybody.
     */
    public function test_a_course_template_offers_only_its_active_participants(): void {
        global $DB;
        $course = self::getDataGenerator()->create_course();
        $teacher = self::getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $active = self::getDataGenerator()->create_and_enrol($course, 'student');
        $suspended = self::getDataGenerator()->create_and_enrol($course, 'student');
        $outsider = self::getDataGenerator()->create_user();
        $manual = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        enrol_get_plugin('manual')->update_user_enrol($manual, $suspended->id, ENROL_USER_SUSPENDED);
        $template = $this->course_template($course);

        $this->setUser($teacher);
        $this->assertSame([(int) $teacher->id, (int) $active->id], $this->ids($this->call($template->get_id())));

        // Control: a site template, asked by the administrator, offers the outsider and the suspended learner.
        $sitetemplate = $this->certgenerator->create_template((object) ['name' => 'Site template']);
        $this->setAdminUser();
        $ids = $this->ids($this->call($sitetemplate->get_id()));
        $this->assertContains((int) $outsider->id, $ids);
        $this->assertContains((int) $suspended->id, $ids);
    }

    /**
     * In a course with separate groups, a teacher who does not access all groups is offered the members of their own
     * groups, and nobody when they have none.
     */
    public function test_separate_groups_limit_the_offer_to_the_teacher_groups(): void {
        $course = self::getDataGenerator()->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $coursecontext = \context_course::instance($course->id);
        $teacher = self::getDataGenerator()->create_and_enrol($course, 'teacher');
        $lonely = self::getDataGenerator()->create_and_enrol($course, 'teacher');
        $editor = self::getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $mine = self::getDataGenerator()->create_and_enrol($course, 'student');
        $theirs = self::getDataGenerator()->create_and_enrol($course, 'student');
        $group1 = self::getDataGenerator()->create_group(['courseid' => $course->id]);
        $group2 = self::getDataGenerator()->create_group(['courseid' => $course->id]);
        groups_add_member($group1, $teacher);
        groups_add_member($group1, $mine);
        groups_add_member($group2, $theirs);
        $template = $this->course_template($course);

        $this->setUser($teacher);
        $this->assertTrue(has_capability('tool/certificate:issue', $coursecontext));
        $this->assertFalse(has_capability('moodle/site:accessallgroups', $coursecontext));
        $this->assertSame([(int) $teacher->id, (int) $mine->id], $this->ids($this->call($template->get_id())));

        $this->setUser($lonely);
        $this->assertSame([], $this->ids($this->call($template->get_id())));

        // Control: a teacher who accesses all groups is offered both groups' learners.
        $this->setUser($editor);
        $ids = $this->ids($this->call($template->get_id()));
        $this->assertContains((int) $mine->id, $ids);
        $this->assertContains((int) $theirs->id, $ids);
    }

    /**
     * Identity fields and full names are shown as the template's context allows, not as the site context does.
     */
    public function test_identity_and_full_names_follow_the_template_context(): void {
        global $CFG;
        $CFG->fullnamedisplay = 'firstname';
        $CFG->alternativefullnameformat = 'firstname lastname';
        set_config('showuseridentity', 'email');
        $syscontext = \context_system::instance();
        $issuer = self::getDataGenerator()->create_user();
        $roleid = self::getDataGenerator()->create_role();
        foreach (['tool/certificate:issue', 'moodle/site:viewuseridentity', 'moodle/site:viewfullnames'] as $capability) {
            assign_capability($capability, CAP_ALLOW, $roleid, $syscontext->id);
        }
        role_assign($roleid, $issuer->id, $syscontext->id);
        $open = self::getDataGenerator()->create_category();
        $closed = self::getDataGenerator()->create_category();
        $closedcontext = \context_coursecat::instance($closed->id);
        foreach (['moodle/site:viewuseridentity', 'moodle/site:viewfullnames'] as $capability) {
            assign_capability($capability, CAP_PROHIBIT, $roleid, $closedcontext->id);
        }
        $learner = self::getDataGenerator()->create_user(
            ['firstname' => 'Bob', 'lastname' => 'Smith', 'email' => 'bob@example.com']
        );
        $closedtemplate = $this->certgenerator->create_template((object) ['name' => 'Closed', 'categoryid' => $closed->id]);
        $opentemplate = $this->certgenerator->create_template((object) ['name' => 'Open', 'categoryid' => $open->id]);
        $this->assertSame($closedcontext->id, $closedtemplate->get_context()->id);

        $this->setUser($issuer);
        // The convenient fact: the site context shows both.
        $this->assertTrue(has_capability('moodle/site:viewuseridentity', $syscontext));
        $answer = $this->call($closedtemplate->get_id(), 0, 'Bob');
        $this->assertFalse($answer['error'], json_encode($answer['exception'] ?? null));
        $this->assertCount(1, $answer['data']);
        $this->assertSame('Bob', $answer['data'][0]['fullname']);
        $this->assertArrayNotHasKey('email', array_filter($answer['data'][0]));
        // Not found by the hidden identity field either.
        $answer = $this->call($closedtemplate->get_id(), 0, 'bob@example');
        $this->assertSame([], $answer['data']);

        // Control: the template of a category without the prohibition shows both.
        $answer = $this->call($opentemplate->get_id(), 0, 'Bob');
        $this->assertSame('Bob Smith', $answer['data'][0]['fullname']);
        $this->assertSame('bob@example.com', $answer['data'][0]['email']);
        $this->assertSame([(int) $learner->id], $this->ids($this->call($opentemplate->get_id(), 0, 'bob@example')));
    }

    /**
     * A template id that names no template gets the answer of a template the caller may not issue.
     */
    public function test_a_missing_template_answers_as_a_refused_one(): void {
        global $DB;
        $course = self::getDataGenerator()->create_course();
        $template = $this->course_template($course);
        $missing = (int) $DB->get_field_sql('SELECT MAX(id) FROM {tool_certificate_templates}') + 100;

        $this->setUser(self::getDataGenerator()->create_and_enrol($course, 'student'));
        $refused = $this->call($template->get_id());
        $nosuch = $this->call($missing);
        $this->assertTrue($refused['error']);
        $this->assertTrue($nosuch['error']);
        $this->assertSame('nopermissions', $refused['exception']->errorcode);
        $this->assertSame($refused['exception']->errorcode, $nosuch['exception']->errorcode);
        $this->assertSame($refused['exception']->message, $nosuch['exception']->message);

        // Control: the administrator gets the course template's candidates.
        $this->setAdminUser();
        $this->assertFalse($this->call($template->get_id())['error']);
    }

    /**
     * A user who holds a valid certificate is not offered, whatever expired ones they hold besides; one whose every
     * certificate expired is offered once.
     */
    public function test_only_users_without_a_valid_certificate_are_offered(): void {
        $template = $this->certgenerator->create_template((object) ['name' => 'Renewed']);
        $other = $this->certgenerator->create_template((object) ['name' => 'Other']);
        $renewed = self::getDataGenerator()->create_user();
        $endless = self::getDataGenerator()->create_user();
        $expired = self::getDataGenerator()->create_user();
        $elsewhere = self::getDataGenerator()->create_user();
        $past = time() - DAYSECS;
        $held = [[$renewed, $past], [$renewed, time() + YEARSECS], [$endless, $past], [$endless, 0], [$expired, $past],
            [$expired, $past - DAYSECS]];
        foreach ($held as [$user, $expires]) {
            $this->certgenerator->issue($template, $user, $expires);
        }
        $this->certgenerator->issue($other, $elsewhere);

        $this->setAdminUser();
        $ids = $this->ids($this->call($template->get_id()));
        $this->assertDebuggingNotCalled();
        $this->assertNotContains((int) $renewed->id, $ids);
        $this->assertNotContains((int) $endless->id, $ids);
        // Controls: the expired holder once, and the holder of another template's certificate.
        $this->assertCount(1, array_keys($ids, (int) $expired->id, true));
        $this->assertContains((int) $elsewhere->id, $ids);
    }
}
