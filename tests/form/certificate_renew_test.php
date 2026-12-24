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

namespace tool_certificate\form;

use context_course;
use core_form\external\dynamic_form as dynamic_form_service;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use tool_certificate\scripted_file_system;
use tool_certificate\task\regenerate_certificates;
use tool_certificate\template;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/scripted_file_system.php');

/**
 * Which issues the renew form regenerates, entered through core's dynamic form service.
 *
 * Each posted issue is decided by its own template and course, never by a template id posted beside it.
 *
 * @package    tool_certificate
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[Group('tool_certificate')]
#[CoversClass(certificate_renew::class)]
#[CoversClass(regenerate_certificates::class)]
#[CoversClass(template::class)]
final class certificate_renew_test extends \advanced_testcase {
    /** @var \tool_certificate_generator */
    protected $certgenerator;
    /** @var \stdClass */
    protected $teacher;
    /** @var \stdClass */
    protected $course;
    /** @var template A template of the teacher's course */
    protected $owntemplate;
    /** @var \stdClass An issue of that template, in that course */
    protected $ownissue;
    /** @var \stdClass An issue of a site template, made outside any course */
    protected $foreignissue;

    /**
     * Set up: a course teacher who issues their course template, and an issue they have no right to.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->certgenerator = self::getDataGenerator()->get_plugin_generator('tool_certificate');
        $this->course = self::getDataGenerator()->create_course();
        $coursecontext = context_course::instance($this->course->id);
        $this->teacher = self::getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->owntemplate = $this->certgenerator->create_template((object) [
            'name' => 'Course template',
            'contextid' => $coursecontext->id,
        ]);
        $learner = self::getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->ownissue = $this->certgenerator->issue(
            $this->owntemplate,
            $learner,
            null,
            [],
            'tool_certificate',
            (int) $this->course->id
        );
        $sitetemplate = $this->certgenerator->create_template((object) ['name' => 'Site template']);
        $this->foreignissue = $this->certgenerator->issue($sitetemplate, self::getDataGenerator()->create_user());
    }

    /**
     * The site's file system comes back, whatever a test did to it.
     */
    protected function tearDown(): void {
        scripted_file_system::uninstall();
        parent::tearDown();
    }

    /**
     * Submits the form as the browser does.
     *
     * @param array $formdata Posted fields
     * @return array The service's answer
     */
    protected function submit(array $formdata): array {
        // Core reads the session key from the request, as the browser's AJAX call sends it.
        $_POST['sesskey'] = sesskey();
        $formdata += ['sesskey' => sesskey(), '_qf__tool_certificate_form_certificate_renew' => 1, 'sendnotification' => 0];
        return dynamic_form_service::execute(certificate_renew::class, http_build_query($formdata, '', '&'));
    }

    /**
     * The id of an issue's stored PDF, which a regeneration replaces.
     *
     * @param \stdClass $issue
     * @return int|null
     */
    protected function file_id(\stdClass $issue): ?int {
        $files = get_file_storage()->get_area_files(
            \context_system::instance()->id,
            'tool_certificate',
            'issues',
            $issue->id,
            'id',
            false
        );
        return $files ? (int) reset($files)->get_id() : null;
    }

    /**
     * Asserts that a submission is refused and queues nothing.
     *
     * @param array $formdata
     */
    protected function assert_refused(array $formdata): void {
        global $DB;
        $before = $DB->count_records('task_adhoc', ['classname' => '\\' . regenerate_certificates::class]);
        try {
            $this->submit($formdata);
            $this->fail('The renew form accepted ' . json_encode($formdata));
        } catch (\moodle_exception $e) {
            $this->assertEquals('issuenotallowed', $e->errorcode, $e->getMessage() . ' ' . $e->debuginfo);
        }
        $this->assertEquals($before, $DB->count_records('task_adhoc', ['classname' => '\\' . regenerate_certificates::class]));
    }

    /**
     * Another template's issues cannot ride on a template the teacher may issue.
     */
    public function test_a_teacher_cannot_regenerate_an_issue_of_another_template(): void {
        $this->setUser($this->teacher);
        // The convenient fact: the teacher issues the template they post.
        $this->assertTrue($this->owntemplate->can_issue_to_anybody());
        $foreignfile = $this->file_id($this->foreignissue);

        $this->assert_refused([
            'actiontype' => 'regeneratesingleuser',
            'templateid' => $this->owntemplate->get_id(),
            'issueids' => $this->foreignissue->id,
        ]);
        $this->assert_refused([
            'actiontype' => 'regenerateselectedusers',
            'templateid' => $this->owntemplate->get_id(),
            'issueids' => $this->ownissue->id . ',' . $this->foreignissue->id,
        ]);
        $this->assert_refused(['actiontype' => 'regeneratesingleuser', 'issueids' => $this->foreignissue->id]);
        $this->assertSame($foreignfile, $this->file_id($this->foreignissue));

        // Control: the teacher's own issue is regenerated, its file replaced.
        $ownfile = $this->file_id($this->ownissue);
        $result = $this->submit(['actiontype' => 'regeneratesingleuser', 'issueids' => $this->ownissue->id]);
        $this->assertTrue($result['submitted']);
        $this->assertNotSame($ownfile, $this->file_id($this->ownissue));
    }

    /**
     * Every issue of a template is the template's own context's to regenerate, and only of a template the user issues.
     */
    public function test_a_teacher_regenerates_all_issues_only_of_their_own_template(): void {
        global $DB;
        $this->setUser($this->teacher);
        $this->assert_refused(['actiontype' => 'regenerateall', 'templateid' => $this->foreignissue->templateid]);
        $this->assert_refused(['actiontype' => 'regenerateall', 'templateid' => 0]);

        // Control: the teacher's own template.
        $this->submit(['actiontype' => 'regenerateall', 'templateid' => $this->owntemplate->get_id()]);
        $this->assertEquals(1, $DB->count_records('task_adhoc', ['classname' => '\\' . regenerate_certificates::class]));
    }

    /**
     * The queued task runs as the user who queued it, and skips an issue that user may not regenerate.
     */
    public function test_the_task_asks_again_as_the_user_who_queued_it(): void {
        $this->setUser($this->teacher);
        regenerate_certificates::queue(
            'regenerateselectedusers',
            0,
            [(int) $this->ownissue->id, (int) $this->foreignissue->id],
            false
        );
        $tasks = \core\task\manager::get_adhoc_tasks(regenerate_certificates::class);
        $this->assertCount(1, $tasks);
        $this->assertEquals($this->teacher->id, reset($tasks)->get_userid());

        $ownfile = $this->file_id($this->ownissue);
        $foreignfile = $this->file_id($this->foreignissue);
        $this->setAdminUser();
        ob_start();
        $this->runAdhocTasks(regenerate_certificates::class);
        $output = ob_get_clean();

        $this->assertStringContainsString("Skipping issue {$this->foreignissue->id}", $output);
        $this->assertSame($foreignfile, $this->file_id($this->foreignissue));
        // Control: the teacher's own issue in the same run.
        $this->assertNotSame($ownfile, $this->file_id($this->ownissue));
    }

    /**
     * What the form regenerates while an earlier selection waits for its retry, by a selection or by the action of one
     * row, is not written to again by that retry; the row's action without a message leaves the message to it.
     */
    public function test_what_the_form_did_meanwhile_is_not_written_to_again(): void {
        global $DB;
        $this->preventResetByRollback();
        $this->setUser($this->teacher);
        $sink = $this->redirectMessages();
        $issues = [$this->ownissue];
        for ($i = 0; $i < 2; $i++) {
            $learner = self::getDataGenerator()->create_and_enrol($this->course, 'student');
            $courseid = (int) $this->course->id;
            $issues[] = $this->certgenerator->issue($this->owntemplate, $learner, null, [], 'tool_certificate', $courseid);
        }
        $issueids = implode(',', array_column($issues, 'id'));
        $selection = ['actiontype' => 'regenerateselectedusers', 'issueids' => $issueids, 'sendnotification' => 1];
        $this->assertTrue($this->submit($selection)['submitted']);
        $sink->clear();

        // The first run stores nothing.
        scripted_file_system::install(fn() => throw new \moodle_exception('storedfileproblem', 'error'));
        $time = \core\di::get(\core\clock::class)->time();
        $task = \core\task\manager::get_next_adhoc_task($time, false, regenerate_certificates::class);
        ob_start();
        try {
            $task->execute();
            $this->fail('The run did not fail');
        } catch (\moodle_exception $e) {
            $this->assertSame('regenerationfailed', $e->errorcode);
            \core\task\manager::adhoc_task_failed($task);
        } finally {
            ob_end_clean();
            scripted_file_system::uninstall();
        }
        $this->assertSame(0, $sink->count());

        // The form's request starts after the one that queued the run.
        $_SERVER['REQUEST_TIME'] = time();
        $single = ['actiontype' => 'regeneratesingleuser'];
        $this->assertTrue($this->submit($single + ['issueids' => $issues[0]->id, 'sendnotification' => 1])['submitted']);
        $this->assertTrue($this->submit($single + ['issueids' => $issues[1]->id])['submitted']);
        $this->assertEquals([$issues[0]->userid], array_column($sink->get_messages(), 'useridto'));

        $retry = \core\task\manager::get_next_adhoc_task($time + YEARSECS, false, regenerate_certificates::class);
        $this->assertEquals($task->get_id(), $retry->get_id());
        ob_start();
        $retry->execute();
        ob_end_clean();
        \core\task\manager::adhoc_task_complete($retry);
        $this->assertEqualsCanonicalizing(array_column($issues, 'userid'), array_column($sink->get_messages(), 'useridto'));
        $this->assertFalse($DB->record_exists('task_adhoc', ['id' => $task->get_id()]));
    }

    /**
     * An action outside the form's three is refused before anything is read or queued.
     */
    public function test_an_unknown_action_is_refused(): void {
        global $DB;
        $this->setUser($this->teacher);
        try {
            $this->submit(['actiontype' => 'regenerateeverything', 'issueids' => $this->ownissue->id]);
            $this->fail('An unknown action was accepted');
        } catch (\moodle_exception $e) {
            $this->assertEquals('invalidparameter', $e->errorcode);
        }
        $this->assertEquals(0, $DB->count_records('task_adhoc', ['classname' => '\\' . regenerate_certificates::class]));
    }

    /**
     * Opens the course to guests without a password and suspends the teacher's enrolment: the teacher keeps the
     * course role, and core lets them in as a guest.
     */
    protected function lapse_the_teacher_in_a_guest_open_course(): void {
        global $DB;
        $guest = $DB->get_record('enrol', ['courseid' => $this->course->id, 'enrol' => 'guest'], '*', MUST_EXIST);
        enrol_get_plugin('guest')->update_status($guest, ENROL_INSTANCE_ENABLED);
        $this->assertSame('', (string) $guest->password);
        $manual = $DB->get_record('enrol', ['courseid' => $this->course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        enrol_get_plugin('manual')->update_user_enrol($manual, $this->teacher->id, ENROL_USER_SUSPENDED);
    }

    /**
     * A teacher whose enrolment is suspended, in a course open to guests without a password, regenerates nothing of
     * the course, though the course role and core's guest access both still answer yes.
     */
    public function test_a_lapsed_teacher_in_a_guest_open_course_regenerates_nothing(): void {
        global $DB;
        $this->lapse_the_teacher_in_a_guest_open_course();
        $this->setUser($this->teacher);
        $coursecontext = context_course::instance($this->course->id);
        // The convenient facts: the role outlives the enrolment, and core lets the teacher in as a guest.
        $this->assertTrue(has_capability('tool/certificate:issue', $coursecontext));
        $this->assertTrue(can_access_course($this->course));
        $enrolments = $DB->count_records('user_enrolments', ['userid' => $this->teacher->id]);
        $ownfile = $this->file_id($this->ownissue);

        $this->assert_refused(['actiontype' => 'regeneratesingleuser', 'issueids' => $this->ownissue->id]);
        $this->assert_refused(['actiontype' => 'regenerateselectedusers', 'issueids' => $this->ownissue->id]);
        $this->assert_refused(['actiontype' => 'regenerateall', 'templateid' => $this->owntemplate->get_id()]);
        $this->assertSame($ownfile, $this->file_id($this->ownissue));
        $this->assertEquals($enrolments, $DB->count_records('user_enrolments', ['userid' => $this->teacher->id]));

        // Control: the enrolment active again, the same request regenerates the issue.
        $manual = $DB->get_record('enrol', ['courseid' => $this->course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        enrol_get_plugin('manual')->update_user_enrol($manual, $this->teacher->id, ENROL_USER_ACTIVE);
        $this->setUser($this->teacher);
        $this->assertTrue($this->submit(['actiontype' => 'regeneratesingleuser', 'issueids' => $this->ownissue->id])['submitted']);
        $this->assertNotSame($ownfile, $this->file_id($this->ownissue));
    }

    /**
     * An issue id that names no issue gets the answer of an issue the user may not regenerate, so the form tells
     * nobody which ids exist.
     */
    public function test_a_missing_issue_answers_as_a_refused_one(): void {
        global $DB;
        $this->setUser($this->teacher);
        $missing = (int) $DB->get_field_sql('SELECT MAX(id) FROM {tool_certificate_issues}') + 100;
        $foreignfile = $this->file_id($this->foreignissue);

        $this->assert_refused(['actiontype' => 'regeneratesingleuser', 'issueids' => $missing]);
        $this->assert_refused(['actiontype' => 'regeneratesingleuser', 'issueids' => $this->foreignissue->id]);
        $this->assert_refused(['actiontype' => 'regenerateselectedusers', 'issueids' => $this->ownissue->id . ',' . $missing]);
        $this->assertSame($foreignfile, $this->file_id($this->foreignissue));

        // Control: the teacher's own issue alone is queued.
        $this->submit(['actiontype' => 'regenerateselectedusers', 'issueids' => $this->ownissue->id]);
        $this->assertEquals(1, $DB->count_records('task_adhoc', ['classname' => '\\' . regenerate_certificates::class]));
    }

    /**
     * A request naming more issue ids than the bound is refused before any issue is read or anything queued; a
     * request at the bound is read.
     */
    public function test_too_many_issue_ids_are_refused(): void {
        global $DB;
        $this->setUser($this->teacher);
        $toomany = implode(',', array_fill(0, certificate_renew::MAX_ISSUES + 1, $this->ownissue->id));
        try {
            $this->submit(['actiontype' => 'regenerateselectedusers', 'issueids' => $toomany]);
            $this->fail('The renew form accepted more issue ids than its bound');
        } catch (\moodle_exception $e) {
            $this->assertEquals('toomanyissues', $e->errorcode);
        }
        $this->assertEquals(0, $DB->count_records('task_adhoc', ['classname' => '\\' . regenerate_certificates::class]));

        // Control: as many ids as the bound allows (the same issue, named again) are read and queued.
        $atbound = implode(',', array_fill(0, certificate_renew::MAX_ISSUES, $this->ownissue->id));
        $this->assertTrue($this->submit(['actiontype' => 'regenerateselectedusers', 'issueids' => $atbound])['submitted']);
        $this->assertEquals(1, $DB->count_records('task_adhoc', ['classname' => '\\' . regenerate_certificates::class]));
    }
}
