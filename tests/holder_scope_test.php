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

use core_external\external_api;
use core_reportbuilder\external\systemreports\retrieve;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use tool_certificate\reportbuilder\local\systemreports\issues as issues_report;

/**
 * Whose certificates a session reaches: by the groups of a course, and in a session made by "Log in as".
 *
 * @package    tool_certificate
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[Group('tool_certificate')]
#[CoversClass(permission::class)]
#[CoversClass(template::class)]
#[CoversClass(certificate::class)]
#[CoversClass(issues_report::class)]
final class holder_scope_test extends \advanced_testcase {
    /** @var bool[] every door open */
    private const OPEN = ['view' => true, 'regenerate' => true, 'revoke' => true];
    /** @var bool[] every door closed */
    private const CLOSED = ['view' => false, 'regenerate' => false, 'revoke' => false];
    /** @var \tool_certificate_generator */
    private \tool_certificate_generator $certgenerator;
    /** @var template a site template */
    private template $template;
    /** @var \stdClass the course */
    private \stdClass $course;
    /** @var \stdClass a teacher who does not access all groups, in group A */
    private \stdClass $teacher;
    /** @var \stdClass a learner of group A */
    private \stdClass $mine;
    /** @var \stdClass a learner of group B */
    private \stdClass $theirs;

    /**
     * Set up: a course with two groups.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->redirectMessages();
        $generator = self::getDataGenerator();
        $this->certgenerator = $generator->get_plugin_generator('tool_certificate');
        $this->template = $this->certgenerator->create_template((object) ['name' => 'Diploma']);
        $this->course = $generator->create_course(['groupmode' => SEPARATEGROUPS]);
        $this->teacher = $generator->create_and_enrol($this->course, 'teacher');
        $this->mine = $generator->create_and_enrol($this->course, 'student');
        $this->theirs = $generator->create_and_enrol($this->course, 'student');
        $groupa = $generator->create_group(['courseid' => $this->course->id]);
        $groupb = $generator->create_group(['courseid' => $this->course->id]);
        groups_add_member($groupa, $this->teacher);
        groups_add_member($groupa, $this->mine);
        groups_add_member($groupb, $this->theirs);
    }

    /**
     * Issues the template in the course.
     *
     * @param \stdClass $user
     * @return \stdClass the issue
     */
    private function issue_in_course(\stdClass $user): \stdClass {
        return $this->certgenerator->issue($this->template, $user, null, [], 'mod_coursecertificate', (int) $this->course->id);
    }

    /**
     * Calls a web service as the browser's AJAX request does.
     *
     * @param string $function
     * @param int $issueid
     * @return array core's answer
     */
    private function call(string $function, int $issueid): array {
        $_POST['sesskey'] = sesskey();
        return external_api::call_external_function($function, ['id' => $issueid], true);
    }

    /**
     * Whether the current user reaches an issue through the services and the reader. The issue is revoked when they do.
     *
     * @param \stdClass $issue
     * @return bool[] keyed by door: view, regenerate, revoke
     */
    private function doors(\stdClass $issue): array {
        return [
            'view' => permission::can_view_issue($this->template, $issue, $this->template->get_issue_context($issue)),
            'regenerate' => !$this->call('tool_certificate_regenerate_issue_file', (int) $issue->id)['error'],
            'revoke' => !$this->call('tool_certificate_revoke_issue', (int) $issue->id)['error'],
        ];
    }

    /**
     * In a course with separate groups, a teacher limited to their groups neither views, regenerates nor revokes the
     * certificate of a learner of another group, or of one who left the groups, and is answered as for a missing one.
     */
    public function test_separate_groups_limit_the_issues_a_teacher_reaches(): void {
        global $DB;
        $left = self::getDataGenerator()->create_and_enrol($this->course, 'student');
        $mine = $this->issue_in_course($this->mine);
        $theirs = $this->issue_in_course($this->theirs);
        $leftissue = $this->issue_in_course($left);
        $coursecontext = \context_course::instance($this->course->id);

        $this->setUser($this->teacher);
        // The convenient facts: the teacher issues in the course, and enters it.
        $this->assertTrue(permission::can_issue_to_anybody($coursecontext));
        $this->assertFalse(has_capability('moodle/site:accessallgroups', $coursecontext));
        $this->assertSame(self::CLOSED, $this->doors($theirs));
        $this->assertSame(self::CLOSED, $this->doors($leftissue));
        $this->assertTrue($DB->record_exists('tool_certificate_issues', ['id' => $theirs->id]));
        $refused = $this->call('tool_certificate_revoke_issue', (int) $theirs->id);
        $missing = $this->call('tool_certificate_revoke_issue', (int) $leftissue->id + 100);
        $this->assertSame($missing['exception']->message, $refused['exception']->message);

        // Controls: the teacher's own group, and a teacher who accesses all groups.
        $this->assertSame(self::OPEN, $this->doors($mine));
        $this->setUser(self::getDataGenerator()->create_and_enrol($this->course, 'editingteacher'));
        $this->assertSame(self::OPEN, $this->doors($theirs));
        $this->assertSame(self::OPEN, $this->doors($leftissue));
        // The holder's own certificate asks no group.
        $again = $this->issue_in_course($this->theirs);
        $this->setUser($this->theirs);
        $this->assertTrue(permission::can_view_issue($this->template, $again, $coursecontext));
    }

    /**
     * A teacher with no group reaches nobody's certificate, and visible groups limit nothing.
     */
    public function test_no_group_reaches_nobody_and_visible_groups_everybody(): void {
        $lonely = self::getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $issue = $this->issue_in_course($this->theirs);
        $this->setUser($lonely);
        $this->assertSame(self::CLOSED, $this->doors($issue));

        update_course((object) ['id' => $this->course->id, 'groupmode' => VISIBLEGROUPS]);
        $this->setUser($lonely);
        $this->assertSame(self::OPEN, $this->doors($issue));
    }

    /**
     * The certificate of an activity is reached by the activity's own group mode, as its report lists it, and not by
     * the course's.
     */
    public function test_the_activity_group_mode_decides_its_certificates(): void {
        global $DB;
        if (!\core_component::get_component_directory('mod_coursecertificate')) {
            $this->markTestSkipped('mod_coursecertificate is not installed');
        }
        $record = ['course' => $this->course->id, 'template' => $this->template->get_id()];
        $activity = self::getDataGenerator()->create_module('coursecertificate', $record, ['groupmode' => NOGROUPS]);
        $this->assertEquals(NOGROUPS, get_fast_modinfo($this->course)->get_cm($activity->cmid)->effectivegroupmode);
        $issue = $this->issue_in_course($this->theirs);

        // The course has separate groups, the activity none: its report lists everybody.
        $this->setUser($this->teacher);
        $this->assertSame(self::OPEN, $this->doors($issue));

        // The course has no groups, the activity separate ones.
        update_course((object) ['id' => $this->course->id, 'groupmode' => NOGROUPS]);
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $activity->cmid]);
        \course_modinfo::purge_course_cache($this->course->id);
        $issue = $this->issue_in_course($this->theirs);
        $this->setUser($this->teacher);
        $this->assertSame(self::CLOSED, $this->doors($issue));
        // Control: a learner of the teacher's group.
        $this->assertSame(self::OPEN, $this->doors($this->issue_in_course($this->mine)));
    }

    /**
     * A course template's certificates issued by hand, which name no course, follow the course's groups, in the services
     * and in the template's report.
     */
    public function test_a_course_template_report_lists_the_teacher_groups(): void {
        $coursecontext = \context_course::instance($this->course->id);
        $this->template = $this->certgenerator->create_template(
            (object) ['name' => 'Course template', 'contextid' => $coursecontext->id]
        );
        $mine = $this->certgenerator->issue($this->template, $this->mine);
        $theirs = $this->certgenerator->issue($this->template, $this->theirs);
        $codes = function () use ($coursecontext, $mine, $theirs): array {
            $parameters = [['name' => 'templateid', 'value' => (string) $this->template->get_id()]];
            $answer = retrieve::execute(issues_report::class, ['contextid' => $coursecontext->id], '', '', 0, $parameters, 0, 100);
            $json = json_encode($answer);
            return array_values(array_filter([$mine->code, $theirs->code], fn($code) => str_contains($json, $code)));
        };

        $this->setUser($this->teacher);
        $this->assertSame([$mine->code], $codes());
        $this->assertSame(self::CLOSED, $this->doors($theirs));

        // Controls: a teacher who accesses all groups lists both; the teacher reaches their own group's.
        $this->setUser(self::getDataGenerator()->create_and_enrol($this->course, 'editingteacher'));
        $this->assertSame([$mine->code, $theirs->code], $codes());
        $this->setUser($this->teacher);
        $this->assertSame(self::OPEN, $this->doors($mine));
    }

    /**
     * A session made by "Log in as" from inside a course reads the learner's certificates of that course alone: the
     * list, its count, the app page and the certificate itself.
     */
    public function test_log_in_as_from_a_course_reads_that_course_alone(): void {
        $other = self::getDataGenerator()->create_course();
        self::getDataGenerator()->enrol_user($this->mine->id, $other->id, 'student');
        $here = $this->issue_in_course($this->mine);
        $there = $this->certgenerator->issue($this->template, $this->mine, null, [], 'mod_coursecertificate', (int) $other->id);
        $nowhere = $this->certgenerator->issue($this->template, $this->mine);
        $all = [$here, $there, $nowhere];
        $userid = (int) $this->mine->id;
        $reads = fn(): array => [
            'view' => array_map(fn($issue) => permission::can_download_issue($this->template, $issue), $all),
            'list' => count(certificate::get_issues_for_user($userid, 0, 0)),
            'count' => certificate::count_issues_for_user($userid),
            'app' => count(output\mobile::mobile_my_certificates_data($userid)['certificates']),
        ];

        $this->setAdminUser();
        \core\session\manager::loginas($userid, \context_course::instance($this->course->id));
        $this->assertTrue(\core\session\manager::is_loggedinas());
        $this->assertTrue(permission::can_view_list($userid));
        $this->assertSame(['view' => [true, false, false], 'list' => 1, 'count' => 1, 'app' => 1], $reads());

        // Controls: "Log in as" from the site, and the learner's own session.
        $everything = ['view' => [true, true, true], 'list' => 3, 'count' => 3, 'app' => 3];
        $this->setAdminUser();
        \core\session\manager::loginas($userid, \context_system::instance());
        $this->assertSame($everything, $reads());
        $this->setUser($this->mine);
        $this->assertSame($everything, $reads());
    }
}
