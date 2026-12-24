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

use core_form\external\dynamic_form as dynamic_form_service;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use tool_certificate\template;
use tool_certificate\scripted_file_system;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/scripted_file_system.php');

/**
 * Whom the issue form issues to, entered through core's dynamic form service.
 *
 * @package    tool_certificate
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[Group('tool_certificate')]
#[CoversClass(certificate_issues::class)]
#[CoversClass(template::class)]
final class certificate_issues_test extends \advanced_testcase {
    /** @var \tool_certificate_generator */
    protected $certgenerator;
    /** @var \stdClass */
    protected $course;
    /** @var \stdClass A teacher of the course */
    protected $teacher;
    /** @var \stdClass A learner actively enrolled in the course */
    protected $learner;
    /** @var template A template of the course */
    protected $template;

    /**
     * Set up: a course template and its teacher.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->certgenerator = self::getDataGenerator()->get_plugin_generator('tool_certificate');
        $this->course = self::getDataGenerator()->create_course();
        $this->teacher = self::getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->learner = self::getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->template = $this->certgenerator->create_template((object) [
            'name' => 'Course template',
            'contextid' => \context_course::instance($this->course->id)->id,
        ]);
    }

    /**
     * Submits the form as the browser does.
     *
     * @param array $userids the posted values of the users field
     * @param template|null $template the template, the course's by default
     * @param int|null $tid the template id to post instead of the template's own
     * @return array the service's answer
     */
    protected function submit(array $userids, ?template $template = null, ?int $tid = null): array {
        $_POST['sesskey'] = sesskey();
        $formdata = [
            'tid' => $tid ?? ($template ?? $this->template)->get_id(),
            'users' => $userids,
            'expirydatetype' => \tool_certificate\certificate::DATE_EXPIRATION_NEVER,
            'expirydateabsolute' => ['day' => 1, 'month' => 1, 'year' => 2030, 'hour' => 0, 'minute' => 0],
            'expirydaterelative' => ['number' => 1, 'timeunit' => DAYSECS],
            'sesskey' => sesskey(),
            '_qf__tool_certificate_form_certificate_issues' => 1,
        ];
        return dynamic_form_service::execute(certificate_issues::class, http_build_query($formdata, '', '&'));
    }

    /**
     * The number of issues of a template.
     *
     * @param template|null $template the template, the course's by default
     * @return int
     */
    protected function issues(?template $template = null): int {
        global $DB;
        return $DB->count_records('tool_certificate_issues', ['templateid' => ($template ?? $this->template)->get_id()]);
    }

    /**
     * Asserts that a submission was refused, issued nothing, and showed the error on the users field.
     *
     * @param array $answer the service's answer
     * @param string $stringid the error's lang string
     */
    protected function assert_refused(array $answer, string $stringid): void {
        $this->assertFalse($answer['submitted']);
        $this->assertStringContainsString(
            s(get_string($stringid, 'tool_certificate', 100)),
            $answer['html']
        );
        $this->assertSame(0, $this->issues());
    }

    /**
     * A user who is not enrolled in the course, a deleted user, the guest, a user id that names nobody and a value
     * that is no id are refused alike, and nothing is issued, not even to the learner posted beside them.
     */
    public function test_only_the_course_participants_are_issued(): void {
        global $CFG, $DB;
        $outsider = self::getDataGenerator()->create_user();
        $deleted = self::getDataGenerator()->create_and_enrol($this->course, 'student');
        delete_user($deleted);
        $missing = (int) $DB->get_field_sql('SELECT MAX(id) FROM {user}') + 100;

        $this->setUser($this->teacher);
        // The convenient fact: the teacher may issue the template, and can_issue() asks nothing of the recipient.
        $this->assertTrue($this->template->can_issue((int) $outsider->id));
        foreach ([$outsider->id, $deleted->id, $CFG->siteguest, $missing, 'x'] as $refused) {
            $this->assert_refused($this->submit([$this->learner->id, $refused]), 'usersnotissuable');
        }

        // Control: the learner alone is issued.
        $answer = $this->submit([$this->learner->id]);
        $this->assertTrue($answer['submitted']);
        $this->assertSame('1', $answer['data']);
        $this->assertTrue($DB->record_exists(
            'tool_certificate_issues',
            ['templateid' => $this->template->get_id(), 'userid' => $this->learner->id]
        ));
    }

    /**
     * A submission naming more users than the cap is refused before anything is issued.
     */
    public function test_a_submission_names_at_most_the_cap(): void {
        global $CFG, $DB;
        $sitetemplate = $this->certgenerator->create_template((object) ['name' => 'Site template']);
        $this->setAdminUser();
        $cap = 100;
        $ids = array_map('intval', $DB->get_fieldset_select('user', 'id', 'deleted = 0 AND id <> ?', [$CFG->siteguest]));
        while (count($ids) < $cap + 1) {
            $ids[] = (int) self::getDataGenerator()->create_user()->id;
        }

        $answer = $this->submit(array_slice($ids, 0, $cap + 1), $sitetemplate);
        $this->assertFalse($answer['submitted']);
        $this->assertStringContainsString(s(get_string('toomanyuserstoissue', 'tool_certificate', $cap)), $answer['html']);
        $this->assertSame(0, $this->issues($sitetemplate));

        // Control: two users are issued.
        $answer = $this->submit(array_slice($ids, 0, 2), $sitetemplate);
        $this->assertTrue($answer['submitted']);
        $this->assertSame(2, $this->issues($sitetemplate));
        $this->assertSame($cap, template::MAX_USERS_PER_ISSUE);
    }

    /**
     * The exception a submission ends in.
     *
     * @param int $tid the posted template id
     * @return \Throwable
     */
    protected function refusal(int $tid): \Throwable {
        try {
            $this->submit([$this->learner->id], null, $tid);
        } catch (\Throwable $e) {
            return $e;
        }
        $this->fail('The submission was not refused.');
    }

    /**
     * A template id that names no template gets the answer of a template the caller may not issue, whoever asks.
     */
    public function test_a_missing_template_answers_as_a_refused_one(): void {
        global $DB;
        $missing = (int) $DB->get_field_sql('SELECT MAX(id) FROM {tool_certificate_templates}') + 100;
        $outsider = self::getDataGenerator()->create_user();

        // A learner of the course, and a user outside it: the second would be logged into the course by a form that
        // validated the template's context.
        foreach ([$this->learner, $outsider] as $caller) {
            $this->setUser($caller);
            $refused = $this->refusal($this->template->get_id());
            $nosuch = $this->refusal($missing);
            $this->assertSame('issuenotallowed', $refused->errorcode);
            $this->assertSame(get_class($refused), get_class($nosuch));
            $this->assertSame($refused->errorcode, $nosuch->errorcode);
            $this->assertSame($refused->getMessage(), $nosuch->getMessage());
        }
        $this->assertSame(0, $this->issues());

        // Control: the teacher is accepted for the template that exists, and told nothing of an id that does not.
        $this->setUser($this->teacher);
        $this->assertSame('issuenotallowed', $this->refusal($missing)->errorcode);
        $answer = $this->submit([$this->learner->id]);
        $this->assertTrue($answer['submitted']);
        $this->assertSame(1, $this->issues());
    }

    /**
     * A value of the users field that is a list names no user: the submission is refused like one naming a user who may
     * not get the certificate, and nothing is issued, not even to the learner posted beside it.
     */
    public function test_a_nested_value_of_the_users_field_is_refused(): void {
        $this->setUser($this->teacher);
        foreach ([[$this->learner->id, [1]], [[$this->learner->id]]] as $posted) {
            $this->assert_refused($this->submit($posted), 'usersnotissuable');
        }

        // Control: the learner alone is issued.
        $answer = $this->submit([$this->learner->id]);
        $this->assertTrue($answer['submitted']);
        $this->assertSame(1, $this->issues());
    }

    /**
     * A user who holds a valid certificate of the template, whom the selector does not offer, is refused, also when they
     * hold an expired one; a user whose certificate expired is issued.
     */
    public function test_a_holder_of_a_valid_certificate_is_refused(): void {
        global $DB;
        $this->redirectMessages();
        $renewed = self::getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->certgenerator->issue($this->template, $renewed, time() - DAYSECS);
        $this->certgenerator->issue($this->template, $renewed, time() + YEARSECS);
        $this->certgenerator->issue($this->template, $this->learner, time() - DAYSECS);
        $this->setUser($this->teacher);

        $answer = $this->submit([$this->learner->id, $renewed->id]);
        $this->assertFalse($answer['submitted']);
        $this->assertStringContainsString(s(get_string('usersholdvalidcertificate', 'tool_certificate')), $answer['html']);
        $this->assertSame(3, $this->issues());

        // Control: the learner whose certificate expired is issued.
        $answer = $this->submit([$this->learner->id]);
        $this->assertTrue($answer['submitted']);
        $this->assertSame('1', $answer['data']);
        $this->assertSame(4, $this->issues());
        $this->assertSame(2, $DB->count_records('tool_certificate_issues', ['userid' => $this->learner->id]));
    }

    /**
     * Another submission that issued to the same user after this one was validated leaves nothing to issue.
     */
    public function test_a_certificate_issued_meanwhile_is_not_issued_twice(): void {
        $this->redirectMessages();
        $second = self::getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($this->teacher);
        // While the first user's PDF is stored, the other submission issues to the second.
        scripted_file_system::install(fn(int $call) => $call === 1 ? $this->certgenerator->issue($this->template, $second) : null);
        $answer = $this->submit([$this->learner->id, $second->id]);
        scripted_file_system::uninstall();

        $this->assertTrue($answer['submitted']);
        $this->assertSame('1', $answer['data']);
        $this->assertSame(2, $this->issues());
    }

    /**
     * A certificate that fails does not stop the ones after it, and the person is told.
     */
    public function test_a_failure_does_not_stop_the_other_certificates(): void {
        global $DB;
        $this->preventResetByRollback();
        $second = self::getDataGenerator()->create_and_enrol($this->course, 'student');
        $sink = $this->redirectMessages();
        $this->setUser($this->teacher);
        scripted_file_system::install(
            fn(int $call) => $call === 1 ? throw new \moodle_exception('storedfileproblem', 'error') : null
        );
        try {
            $this->submit([$this->learner->id, $second->id]);
            $this->fail('The failure was not told');
        } catch (\moodle_exception $e) {
            $this->assertSame('issuesfailed', $e->errorcode);
            $this->assertEquals((object) ['failed' => 1, 'issued' => 1], $e->a);
        } finally {
            scripted_file_system::uninstall();
        }
        $this->assertDebuggingCalled();
        $this->assertTrue($DB->record_exists('tool_certificate_issues', ['userid' => $second->id]));
        $this->assertEquals([$second->id], array_column($sink->get_messages(), 'useridto'));

        // Control: without a failure the submission answers with the number issued.
        $third = self::getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->assertSame('1', $this->submit([$third->id])['data']);
    }
}
