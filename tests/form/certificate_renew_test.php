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
use tool_certificate\task\regenerate_certificates;
use tool_certificate\template;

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
}
