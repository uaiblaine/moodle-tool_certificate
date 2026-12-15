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

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;

/**
 * The certificate page view.php, run as a request: one answer for a template or an issue that is missing and one
 * the reader may not see.
 *
 * @package    tool_certificate
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[Group('tool_certificate')]
#[CoversNothing]
final class view_test extends \advanced_testcase {
    /**
     * Runs view.php as a request by the current user would, and returns what it printed.
     *
     * The page finds config.php relative to the working directory, which PHPUnit has already loaded, so the require
     * resolves to a file already included and does nothing. PHP warnings are collected, so a page that reads a
     * property of nothing fails the test.
     *
     * @param array $params the request's parameters
     * @return string what the page printed
     */
    protected function view(array $params): string {
        // The page runs in this method's scope and reads these as its globals.
        global $CFG, $DB, $OUTPUT, $PAGE, $USER, $SITE;

        $PAGE = new \moodle_page();
        $OUTPUT = new \bootstrap_renderer();
        $_GET = $params;
        $cwd = getcwd();
        $warnings = [];
        set_error_handler(function (int $number, string $message) use (&$warnings): bool {
            $warnings[] = $message;
            return true;
        }, E_WARNING | E_NOTICE);
        chdir($CFG->dirroot . '/admin/tool/certificate');
        ob_start();
        try {
            require($CFG->dirroot . '/admin/tool/certificate/view.php');
        } finally {
            $output = ob_get_clean();
            restore_error_handler();
            chdir($cwd);
            $_GET = [];
            $this->assertSame([], $warnings);
        }
        return (string) $output;
    }

    /**
     * Asserts that a request is answered "Not found".
     *
     * @param array $params the request's parameters
     */
    protected function assert_not_found(array $params): void {
        try {
            $this->view($params);
            $this->fail('view.php answered ' . json_encode($params));
        } catch (\moodle_exception $e) {
            $this->assertSame('notfound', $e->errorcode, $e->getMessage() . ' ' . $e->debuginfo);
        }
    }

    /**
     * A preview of a missing template and of a template the reader does not manage get the same answer.
     */
    public function test_a_preview_answers_alike_for_a_missing_and_a_refused_template(): void {
        global $DB;
        $this->resetAfterTest();
        /** @var \tool_certificate_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certificate');
        $template = $generator->create_template((object) ['name' => 'Certificate 1']);
        $generator->create_page($template);
        $missing = (int) $DB->get_field_sql('SELECT MAX(id) FROM {tool_certificate_templates}') + 100;

        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertFalse($template->can_manage());
        $this->assert_not_found(['code' => 'x', 'preview' => 1, 'templateid' => $template->get_id()]);
        $this->assert_not_found(['code' => 'x', 'preview' => 1, 'templateid' => $missing]);

        $this->setAdminUser();
        $this->assert_not_found(['code' => 'x', 'preview' => 1, 'templateid' => $missing]);
        $this->assert_not_found(['code' => 'x', 'preview' => 1, 'templateid' => 0]);
        // Control: the administrator previews the template.
        $this->assertStringStartsWith('%PDF', $this->view(['code' => 'x', 'preview' => 1, 'templateid' => $template->get_id()]));
    }

    /**
     * A code no issue has is "Not found", read without a warning; a code that exists is redirected to its file.
     */
    public function test_an_unknown_code_is_not_found(): void {
        $this->resetAfterTest();
        /** @var \tool_certificate_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certificate');
        $template = $generator->create_template((object) ['name' => 'Certificate 1']);
        $issue = $generator->issue($template, $this->getDataGenerator()->create_user());
        $this->setAdminUser();

        $this->assert_not_found(['code' => 'NOSUCHCODE01']);
        // Control: an issued code reaches the redirect to its file, which a script run from the command line refuses.
        try {
            $this->view(['code' => $issue->code]);
            $this->fail('An issued code was not redirected');
        } catch (\moodle_exception $e) {
            $this->assertSame('redirecterrordetected', $e->errorcode);
        }
    }

    /**
     * A teacher whose enrolment is suspended, in a course open to guests without a password, is told "Not found" for
     * a learner's certificate of the course; their enrolment active again, the page redirects to the file.
     */
    public function test_a_lapsed_teacher_in_a_guest_open_course_cannot_open_a_learners_certificate(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $coursecontext = \context_course::instance($course->id);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');
        /** @var \tool_certificate_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certificate');
        $template = $generator->create_template((object) ['name' => 'Certificate 1']);
        $issue = $generator->issue($template, $learner, null, [], 'tool_certificate', (int) $course->id);
        $guest = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'guest'], '*', MUST_EXIST);
        enrol_get_plugin('guest')->update_status($guest, ENROL_INSTANCE_ENABLED);
        $manual = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        enrol_get_plugin('manual')->update_user_enrol($manual, $teacher->id, ENROL_USER_SUSPENDED);

        // A signed-in user holds "verify" by default, which opens any issued code: the reader's own rule is asked here.
        $userrole = (int) $DB->get_field('role', 'id', ['shortname' => 'user']);
        assign_capability('tool/certificate:verify', CAP_PROHIBIT, $userrole, \context_system::instance(), true);

        $this->setUser($teacher);
        // The convenient facts: the role outlives the enrolment, and core lets the teacher in as a guest.
        $this->assertTrue(has_capability('tool/certificate:viewallcertificates', $coursecontext));
        $this->assertTrue(can_access_course($course));
        $this->assertFalse(\tool_certificate\permission::can_verify());
        $this->assert_not_found(['code' => $issue->code]);

        // Control: the enrolment active again, the same request reaches the redirect to the file.
        enrol_get_plugin('manual')->update_user_enrol($manual, $teacher->id, ENROL_USER_ACTIVE);
        $this->setUser($teacher);
        try {
            $this->view(['code' => $issue->code]);
            $this->fail('An enrolled teacher was not redirected');
        } catch (\moodle_exception $e) {
            $this->assertSame('redirecterrordetected', $e->errorcode);
        }
    }

    /**
     * A teacher whose enrolment is suspended, in a course open to guests without a password, previews no template of
     * the course; their enrolment active again, the preview is drawn.
     */
    public function test_a_lapsed_teacher_previews_no_course_template(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $coursecontext = \context_course::instance($course->id);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        /** @var \tool_certificate_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certificate');
        $template = $generator->create_template((object) ['name' => 'Course template', 'contextid' => $coursecontext->id]);
        $generator->create_page($template);
        $guest = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'guest'], '*', MUST_EXIST);
        enrol_get_plugin('guest')->update_status($guest, ENROL_INSTANCE_ENABLED);
        $manual = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        enrol_get_plugin('manual')->update_user_enrol($manual, $teacher->id, ENROL_USER_SUSPENDED);

        $this->setUser($teacher);
        // The convenient facts: the role outlives the enrolment, and core lets the teacher in as a guest.
        $this->assertTrue(has_capability('tool/certificate:manage', $coursecontext));
        $this->assertTrue(can_access_course($course));
        $this->assert_not_found(['code' => 'x', 'preview' => 1, 'templateid' => $template->get_id()]);

        // Control: the enrolment active again, the same request draws the preview.
        enrol_get_plugin('manual')->update_user_enrol($manual, $teacher->id, ENROL_USER_ACTIVE);
        $this->setUser($teacher);
        $this->assertStringStartsWith('%PDF', $this->view(['code' => 'x', 'preview' => 1, 'templateid' => $template->get_id()]));
    }

    /**
     * With "Verifiers download the certificate" off, a verifier who is neither the holder nor staff is sent on without
     * the certificate's file being built for them; with it on, as before, the file is built and they are sent to it.
     */
    public function test_a_verifier_gets_no_file_when_verifiers_do_not_download(): void {
        $this->resetAfterTest();
        /** @var \tool_certificate_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certificate');
        $template = $generator->create_template((object) ['name' => 'Certificate 1']);
        $generator->create_page($template);
        $holder = $this->getDataGenerator()->create_user();
        $issue = $generator->issue($template, $holder);
        $files = fn(): int => count(get_file_storage()->get_area_files(
            \context_system::instance()->id,
            'tool_certificate',
            'issues',
            $issue->id,
            'id',
            false
        ));
        get_file_storage()->delete_area_files(\context_system::instance()->id, 'tool_certificate', 'issues', $issue->id);
        set_config('verifierdownload', '0', 'tool_certificate');

        $this->setUser($this->getDataGenerator()->create_user());
        // The convenient fact: a signed-in user verifies by default.
        $this->assertTrue(\tool_certificate\permission::can_verify());
        try {
            $this->view(['code' => $issue->code]);
            $this->fail('The verifier was not redirected');
        } catch (\moodle_exception $e) {
            $this->assertSame('redirecterrordetected', $e->errorcode);
        }
        $this->assertSame(0, $files());

        // Control: with the setting on, the same request builds the file it redirects to.
        set_config('verifierdownload', '1', 'tool_certificate');
        try {
            $this->view(['code' => $issue->code]);
            $this->fail('The verifier was not redirected');
        } catch (\moodle_exception $e) {
            $this->assertSame('redirecterrordetected', $e->errorcode);
        }
        $this->assertSame(1, $files());
    }

    /**
     * The verification result offers the certificate's file only to a reader who may download it.
     */
    public function test_the_verification_result_offers_the_file_only_to_who_may_download_it(): void {
        global $PAGE;
        $this->resetAfterTest();
        /** @var \tool_certificate_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certificate');
        $template = $generator->create_template((object) ['name' => 'Certificate 1']);
        $holder = $this->getDataGenerator()->create_user();
        $issue = $generator->issue($template, $holder);
        $render = function () use ($PAGE, $issue): string {
            $result = \tool_certificate\certificate::verify($issue->code);
            $this->assertTrue($result->success);
            return $PAGE->get_renderer('core')->render(new \tool_certificate\output\verify_certificate_result($result->issue));
        };
        $link = 'view.php?code=' . $issue->code;
        set_config('verifierdownload', '0', 'tool_certificate');

        $this->setUser($this->getDataGenerator()->create_user());
        $html = $render();
        $this->assertStringNotContainsString($link, $html);
        // The result itself is shown.
        $this->assertStringContainsString('Certificate 1', $html);

        // Controls: the holder is offered the file, and so is the verifier once the setting is on.
        $this->setUser($holder);
        $this->assertStringContainsString($link, $render());
        $this->setUser($this->getDataGenerator()->create_user());
        set_config('verifierdownload', '1', 'tool_certificate');
        $this->assertStringContainsString($link, $render());
    }
}
