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

namespace tool_certificate\reportbuilder\local\systemreports;

use context;
use context_course;
use context_coursecat;
use context_module;
use context_system;
use core_external\external_api;
use core_reportbuilder\exception\report_access_exception;
use core_reportbuilder\external\systemreports\retrieve;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use stdClass;

/**
 * Who may read the issues report, entered through core's report builder web service.
 *
 * The web service takes the report's context and parameters from the client, so every test posts a context or a
 * template id the client chose and checks that the report is refused unless they name the template's own context.
 *
 * @package    tool_certificate
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[Group('tool_certificate')]
#[CoversClass(issues::class)]
final class issues_test extends \advanced_testcase {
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
     * Calls the report builder web service as a client would.
     *
     * @param context $context The context the client posts
     * @param array $parameters Report parameters the client posts, name => value
     * @return string The report data as JSON, to look for issue codes in
     */
    protected function retrieve(context $context, array $parameters): string {
        $posted = [];
        foreach ($parameters as $name => $value) {
            $posted[] = ['name' => $name, 'value' => (string) $value];
        }
        $result = retrieve::execute(issues::class, ['contextid' => $context->id], '', '', 0, $posted, 0, 100);
        $result = external_api::clean_returnvalue(retrieve::execute_returns(), $result);
        return json_encode($result);
    }

    /**
     * Asserts that the client's request is refused.
     *
     * @param context $context
     * @param array $parameters
     */
    protected function assert_refused(context $context, array $parameters): void {
        try {
            $this->retrieve($context, $parameters);
            $this->fail('The report was shown for ' . json_encode($parameters) . ' in context ' . $context->id);
        } catch (report_access_exception $e) {
            $this->assertInstanceOf(report_access_exception::class, $e);
        }
    }

    /**
     * Issues a certificate of a template to a new user.
     *
     * @param \tool_certificate\template $template
     * @param int|null $courseid
     * @return stdClass The issue
     */
    protected function issue_to_new_user(\tool_certificate\template $template, ?int $courseid = null): stdClass {
        $user = self::getDataGenerator()->create_user();
        return $this->certgenerator->issue($template, $user, null, [], 'tool_certificate', $courseid);
    }

    /**
     * A course teacher reads no issue of the site through their own course's context, whatever template they name.
     */
    public function test_a_course_teacher_reads_only_their_course_template_through_the_course_context(): void {
        $course = self::getDataGenerator()->create_course();
        $coursecontext = context_course::instance($course->id);
        $teacher = self::getDataGenerator()->create_and_enrol($course, 'editingteacher');

        $sitetemplate = $this->certgenerator->create_template((object) ['name' => 'Site template']);
        $siteissue = $this->issue_to_new_user($sitetemplate);
        $coursetemplate = $this->certgenerator->create_template((object) [
            'name' => 'Course template',
            'contextid' => $coursecontext->id,
        ]);
        $courseissue = $this->issue_to_new_user($coursetemplate, (int) $course->id);

        $this->setUser($teacher);
        // The convenient fact: the teacher holds the report's capabilities in the context they post.
        $this->assertTrue(has_capability('tool/certificate:viewallcertificates', $coursecontext));
        $this->assertTrue(has_capability('tool/certificate:issue', $coursecontext));

        $this->assert_refused($coursecontext, ['templateid' => 0]);
        $this->assert_refused($coursecontext, ['templateid' => $sitetemplate->get_id()]);
        $this->assert_refused($coursecontext, []);

        // Control: the course's own template, in its own context, is the teacher's to read, and lists only its issues.
        $json = $this->retrieve($coursecontext, ['templateid' => $coursetemplate->get_id()]);
        $this->assertStringContainsString($courseissue->code, $json);
        $this->assertStringNotContainsString($siteissue->code, $json);
    }

    /**
     * A manager of one category reads no issue of a template that lives in another category.
     */
    public function test_a_category_manager_reads_no_template_of_another_category(): void {
        global $DB;
        $categorya = self::getDataGenerator()->create_category();
        $categoryb = self::getDataGenerator()->create_category();
        $contexta = context_coursecat::instance($categorya->id);
        $manager = self::getDataGenerator()->create_user();
        $managerroleid = (int) $DB->get_field('role', 'id', ['shortname' => 'manager']);
        role_assign($managerroleid, $manager->id, $contexta->id);

        $templatea = $this->certgenerator->create_template((object) ['name' => 'A', 'categoryid' => $categorya->id]);
        $issuea = $this->issue_to_new_user($templatea);
        $templateb = $this->certgenerator->create_template((object) ['name' => 'B', 'categoryid' => $categoryb->id]);
        $issueb = $this->issue_to_new_user($templateb);

        $this->setUser($manager);
        $this->assertTrue(has_capability('tool/certificate:viewallcertificates', $contexta));

        $this->assert_refused($contexta, ['templateid' => $templateb->get_id()]);
        $this->assert_refused($contexta, ['templateid' => 0]);

        // Control: the category's own template in its own context.
        $json = $this->retrieve($contexta, ['templateid' => $templatea->get_id()]);
        $this->assertStringContainsString($issuea->code, $json);
        $this->assertStringNotContainsString($issueb->code, $json);
    }

    /**
     * A template id that names no template is refused like one the viewer may not see, not with another error.
     */
    public function test_a_missing_template_reads_as_refused(): void {
        global $DB;
        $this->setAdminUser();
        $template = $this->certgenerator->create_template((object) ['name' => 'Site template']);
        $issue = $this->issue_to_new_user($template);
        $missingid = (int) $DB->get_field_sql('SELECT MAX(id) FROM {tool_certificate_templates}') + 1;

        $this->assert_refused(context_system::instance(), ['templateid' => $missingid]);
        $this->assert_refused(context_system::instance(), ['templateid' => -1]);

        // Control: the administrator reads an existing template in its own context.
        $json = $this->retrieve(context_system::instance(), ['templateid' => $template->get_id()]);
        $this->assertStringContainsString($issue->code, $json);
    }

    /**
     * In a course certificate activity the report reads only the activity's own template.
     */
    public function test_an_activity_reads_only_its_own_template(): void {
        if (!\core_component::get_component_directory('mod_coursecertificate')) {
            $this->markTestSkipped('mod_coursecertificate is not installed');
        }
        $course = self::getDataGenerator()->create_course();
        $teacher = self::getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $activitytemplate = $this->certgenerator->create_template((object) ['name' => 'Activity template']);
        $othertemplate = $this->certgenerator->create_template((object) ['name' => 'Other template']);
        $activityissue = $this->issue_to_new_user($activitytemplate, (int) $course->id);
        $otherissue = $this->issue_to_new_user($othertemplate, (int) $course->id);
        $activity = self::getDataGenerator()->create_module('coursecertificate', [
            'course' => $course->id,
            'template' => $activitytemplate->get_id(),
        ]);
        $modulecontext = context_module::instance($activity->cmid);

        $this->setUser($teacher);
        $this->assert_refused($modulecontext, ['templateid' => $othertemplate->get_id()]);

        // Control: the activity's own template.
        $json = $this->retrieve($modulecontext, ['templateid' => $activitytemplate->get_id()]);
        $this->assertStringContainsString($activityissue->code, $json);
        $this->assertStringNotContainsString($otherissue->code, $json);
    }

    /**
     * A module context of another activity type is no course certificate, whatever template is posted.
     */
    public function test_another_activity_type_is_refused(): void {
        $course = self::getDataGenerator()->create_course();
        $teacher = self::getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $template = $this->certgenerator->create_template((object) ['name' => 'Site template']);
        $this->issue_to_new_user($template, (int) $course->id);
        $page = self::getDataGenerator()->create_module('page', ['course' => $course->id]);

        $this->setUser($teacher);
        $this->assert_refused(context_module::instance($page->cmid), ['templateid' => $template->get_id()]);
        $this->assert_refused(context_module::instance($page->cmid), ['templateid' => 0]);
    }

    /**
     * In a course certificate activity the report is refused to a teacher whose enrolment is suspended in a course
     * open to guests without a password, and shown to them once the enrolment is active.
     */
    public function test_an_activity_report_is_refused_to_a_lapsed_teacher(): void {
        global $DB;
        if (!\core_component::get_component_directory('mod_coursecertificate')) {
            $this->markTestSkipped('mod_coursecertificate is not installed');
        }
        $course = self::getDataGenerator()->create_course();
        $teacher = self::getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $template = $this->certgenerator->create_template((object) ['name' => 'Activity template']);
        $issue = $this->issue_to_new_user($template, (int) $course->id);
        $activity = self::getDataGenerator()->create_module('coursecertificate', [
            'course' => $course->id,
            'template' => $template->get_id(),
        ]);
        $modulecontext = context_module::instance($activity->cmid);
        $guest = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'guest'], '*', MUST_EXIST);
        enrol_get_plugin('guest')->update_status($guest, ENROL_INSTANCE_ENABLED);
        $manual = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        enrol_get_plugin('manual')->update_user_enrol($manual, $teacher->id, ENROL_USER_SUSPENDED);

        $this->setUser($teacher);
        // The convenient facts: the role outlives the enrolment, and core lets the teacher in as a guest.
        $this->assertTrue(has_capability('tool/certificate:viewallcertificates', $modulecontext));
        $this->assertTrue(can_access_course($course));
        $this->assert_refused($modulecontext, ['templateid' => $template->get_id()]);

        // Control: the enrolment active again, the report shows the issue.
        enrol_get_plugin('manual')->update_user_enrol($manual, $teacher->id, ENROL_USER_ACTIVE);
        $this->setUser($teacher);
        $this->assertStringContainsString($issue->code, $this->retrieve($modulecontext, ['templateid' => $template->get_id()]));
    }
}
