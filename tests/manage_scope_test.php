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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Who manages a template: in a course, only a user with an active way into the course, through every door.
 *
 * @package    tool_certificate
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[Group('tool_certificate')]
#[CoversClass(permission::class)]
#[CoversClass(template::class)]
#[CoversClass(external\elements::class)]
#[CoversClass(external\templates::class)]
final class manage_scope_test extends \advanced_testcase {
    /** @var \tool_certificate_generator */
    private \tool_certificate_generator $certgenerator;

    /**
     * Set up.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->certgenerator = $this->getDataGenerator()->get_plugin_generator('tool_certificate');
    }

    /**
     * Calls a web service as the browser's AJAX request does.
     *
     * @param string $function the service's name
     * @param array $args its arguments
     * @return array core's answer: 'error', and 'exception' or 'data'
     */
    private function call(string $function, array $args): array {
        $_POST['sesskey'] = sesskey();
        return external_api::call_external_function($function, $args, true);
    }

    /**
     * Runs a page of the plugin as a request by the current user would, and returns what it printed.
     *
     * The page finds config.php relative to the working directory, which PHPUnit has already loaded, so the require
     * resolves to a file already included and does nothing.
     *
     * @param string $script the page's file name
     * @param array $params the request's parameters
     * @return string what the page printed
     */
    private function page(string $script, array $params): string {
        // The page runs in this method's scope and reads these as its globals.
        global $CFG, $DB, $OUTPUT, $PAGE, $USER, $SITE, $COURSE, $SESSION;

        $PAGE = new \moodle_page();
        $OUTPUT = new \bootstrap_renderer();
        $_GET = $params;
        $cwd = getcwd();
        chdir($CFG->dirroot . '/admin/tool/certificate');
        ob_start();
        try {
            require($CFG->dirroot . '/admin/tool/certificate/' . $script);
        } finally {
            $output = ob_get_clean();
            chdir($cwd);
            $_GET = [];
        }
        return (string) $output;
    }

    /**
     * A course open to guests without a password, a teacher of it whose enrolment is suspended, and a template of the
     * course with a page and an element.
     *
     * @return array the course, its context, the teacher, the manual enrolment instance, the template and the element
     */
    private function lapsed_teacher_fixture(): array {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $coursecontext = \context_course::instance($course->id);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $guest = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'guest'], '*', MUST_EXIST);
        enrol_get_plugin('guest')->update_status($guest, ENROL_INSTANCE_ENABLED);
        $manual = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        enrol_get_plugin('manual')->update_user_enrol($manual, $teacher->id, ENROL_USER_SUSPENDED);
        $template = $this->certgenerator->create_template((object) ['name' => 'Course template',
            'contextid' => $coursecontext->id]);
        $pageid = $this->certgenerator->create_page($template)->get_id();
        $element = $this->certgenerator->create_element($pageid, 'text', ['name' => 'Text', 'text' => 'Hello',
            'posx' => 5, 'posy' => 5]);
        return [$course, $coursecontext, $teacher, $manual, $template, $element];
    }

    /**
     * A teacher whose enrolment is suspended, in a course open to guests without a password, manages no template of
     * the course through any door: the rule, the element and template services, the in-place editor and the preview.
     */
    public function test_a_lapsed_teacher_manages_no_template_of_the_course(): void {
        global $DB;
        [$course, $coursecontext, $teacher, $manual, $template, $element] = $this->lapsed_teacher_fixture();
        $elementid = $element->get_id();
        $templates = $DB->count_records('tool_certificate_templates');

        $this->setUser($teacher);
        // The convenient facts: the role outlives the enrolment, and core lets the teacher in as a guest.
        $this->assertTrue(has_capability('tool/certificate:manage', $coursecontext));
        $this->assertTrue(can_access_course($course));

        $this->assertFalse(permission::can_manage($coursecontext));
        $this->assertFalse($template->can_manage());
        $answer = $this->call('tool_certificate_update_element', ['id' => $elementid, 'posx' => 50, 'posy' => 60]);
        $this->assertTrue($answer['error']);
        $this->assertSame('5', (string) $DB->get_field('tool_certificate_elements', 'posx', ['id' => $elementid]));
        $answer = $this->call('tool_certificate_delete_element', ['id' => $elementid]);
        $this->assertTrue($answer['error']);
        $this->assertTrue($DB->record_exists('tool_certificate_elements', ['id' => $elementid]));
        $answer = $this->call('tool_certificate_duplicate_template', ['id' => $template->get_id()]);
        $this->assertTrue($answer['error']);
        $this->assertSame($templates, $DB->count_records('tool_certificate_templates'));
        $answer = $this->call('tool_certificate_delete_template', ['id' => $template->get_id()]);
        $this->assertTrue($answer['error']);
        $this->assertTrue($DB->record_exists('tool_certificate_templates', ['id' => $template->get_id()]));
        $answer = $this->call('core_update_inplace_editable', ['component' => 'tool_certificate',
            'itemtype' => 'templatename', 'itemid' => $template->get_id(), 'value' => 'Renamed']);
        $this->assertTrue($answer['error']);
        $this->assertSame('Course template', $DB->get_field('tool_certificate_templates', 'name', ['id' => $template->get_id()]));

        // Control: the enrolment active again, the same calls move the element, rename and duplicate the template.
        enrol_get_plugin('manual')->update_user_enrol($manual, $teacher->id, ENROL_USER_ACTIVE);
        $this->setUser($teacher);
        $this->assertTrue($template->can_manage());
        $moved = $this->call('tool_certificate_update_element', ['id' => $elementid, 'posx' => 50, 'posy' => 60]);
        $this->assertFalse($moved['error']);
        $this->assertSame('50', (string) $DB->get_field('tool_certificate_elements', 'posx', ['id' => $elementid]));
        $this->assertFalse($this->call('core_update_inplace_editable', ['component' => 'tool_certificate',
            'itemtype' => 'templatename', 'itemid' => $template->get_id(), 'value' => 'Renamed'])['error']);
        $this->assertSame('Renamed', $DB->get_field('tool_certificate_templates', 'name', ['id' => $template->get_id()]));
        $this->assertFalse($this->call('tool_certificate_duplicate_template', ['id' => $template->get_id()])['error']);
        $this->assertSame($templates + 1, $DB->count_records('tool_certificate_templates'));
        $this->assertFalse($this->call('tool_certificate_delete_element', ['id' => $elementid])['error']);
        $this->assertFalse($DB->record_exists('tool_certificate_elements', ['id' => $elementid]));
    }

    /**
     * An element or template id that names nothing gets the answer of one the caller may not manage, so the services
     * tell nobody which ids exist.
     */
    public function test_a_missing_element_or_template_answers_as_a_refused_one(): void {
        global $DB;
        [$course, , , , $template, $element] = $this->lapsed_teacher_fixture();
        $missingelement = (int) $DB->get_field_sql('SELECT MAX(id) FROM {tool_certificate_elements}') + 100;
        $missingtemplate = (int) $DB->get_field_sql('SELECT MAX(id) FROM {tool_certificate_templates}') + 100;
        $calls = [
            ['tool_certificate_update_element', ['posx' => 1, 'posy' => 1], $element->get_id(), $missingelement],
            ['tool_certificate_delete_element', [], $element->get_id(), $missingelement],
            ['tool_certificate_duplicate_template', [], $template->get_id(), $missingtemplate],
            ['tool_certificate_delete_template', [], $template->get_id(), $missingtemplate],
        ];

        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));
        foreach ($calls as [$function, $args, $existing, $missing]) {
            $refused = $this->call($function, ['id' => $existing] + $args);
            $nosuch = $this->call($function, ['id' => $missing] + $args);
            $this->assertTrue($refused['error'], $function);
            $this->assertTrue($nosuch['error'], $function);
            $this->assertSame('nopermissions', $refused['exception']->errorcode, $function);
            $this->assertSame($refused['exception']->errorcode, $nosuch['exception']->errorcode, $function);
            $this->assertSame($refused['exception']->message, $nosuch['exception']->message, $function);
            $this->assertSame((string) $refused['exception']->link, (string) $nosuch['exception']->link, $function);
        }
        $this->assertTrue($DB->record_exists('tool_certificate_elements', ['id' => $element->get_id()]));
        $this->assertTrue($DB->record_exists('tool_certificate_templates', ['id' => $template->get_id()]));

        // Control: the administrator deletes the template through the same service.
        $this->setAdminUser();
        $this->assertFalse($this->call('tool_certificate_delete_template', ['id' => $template->get_id()])['error']);
        $this->assertFalse($DB->record_exists('tool_certificate_templates', ['id' => $template->get_id()]));
    }

    /**
     * The issues page answers an id that names nothing as it answers one whose issues the user may not view.
     */
    public function test_the_issues_page_answers_a_missing_id_as_a_refused_one(): void {
        global $DB;
        [$course, , , , $template] = $this->lapsed_teacher_fixture();
        $missing = (int) $DB->get_field_sql('SELECT MAX(id) FROM {tool_certificate_templates}') + 100;

        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));
        $this->assertFalse($template->can_view_issues());
        $answers = [];
        foreach ([$template->get_id(), $missing] as $id) {
            try {
                $this->page('certificates.php', ['templateid' => $id]);
                $this->fail('The issues page answered');
            } catch (\moodle_exception $e) {
                $answers[] = $e;
            }
        }
        $this->assertSame('issueormangenotallowed', $answers[0]->errorcode);
        $this->assertSame(get_class($answers[0]), get_class($answers[1]));
        $this->assertSame($answers[0]->errorcode, $answers[1]->errorcode);
        $this->assertSame($answers[0]->getMessage(), $answers[1]->getMessage());
        $this->assertSame((string) $answers[0]->link, (string) $answers[1]->link);

        // Control: who may view the issues sees the page.
        $this->setAdminUser();
        $this->assertStringContainsString(
            get_string('issuedcertificates', 'tool_certificate'),
            $this->page('certificates.php', ['templateid' => $template->get_id()])
        );
    }

    /**
     * The dynamic forms of the template editor answer an id that names nothing as they answer one the user may not
     * manage: same exception class, code, message and link, so the forms tell nobody which ids exist.
     */
    public function test_the_forms_answer_a_missing_id_as_a_refused_one(): void {
        global $DB;
        [$course, , , , $template, $element] = $this->lapsed_teacher_fixture();
        $pageid = (int) $DB->get_field('tool_certificate_elements', 'pageid', ['id' => $element->get_id()]);
        $missingelement = (int) $DB->get_field_sql('SELECT MAX(id) FROM {tool_certificate_elements}') + 100;
        $missingpage = (int) $DB->get_field_sql('SELECT MAX(id) FROM {tool_certificate_pages}') + 100;
        $missingtemplate = (int) $DB->get_field_sql('SELECT MAX(id) FROM {tool_certificate_templates}') + 100;
        $doors = [
            'page by id' => [form\page::class, ['id' => $pageid], ['id' => $missingpage]],
            'page by template' => [form\page::class, ['templateid' => $template->get_id()],
                ['templateid' => $missingtemplate]],
            'element by id' => [edit_element_form::class, ['id' => $element->get_id()], ['id' => $missingelement]],
            'element by page' => [edit_element_form::class, ['pageid' => $pageid, 'element' => 'text'],
                ['pageid' => $missingpage, 'element' => 'text']],
            'duplicate picker' => [form\category_selector::class, ['id' => $template->get_id()],
                ['id' => $missingtemplate]],
            'details' => [form\details::class, ['id' => $template->get_id()], ['id' => $missingtemplate]],
        ];
        $run = function (string $class, array $data): ?\Throwable {
            $_POST['sesskey'] = sesskey();
            try {
                \core_form\external\dynamic_form::execute($class, http_build_query($data + ['sesskey' => sesskey()], '', '&'));
            } catch (\Throwable $e) {
                return $e;
            }
            return null;
        };

        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));
        foreach ($doors as $door => [$class, $existing, $missing]) {
            $refused = $run($class, $existing);
            $nosuch = $run($class, $missing);
            $this->assertInstanceOf(\required_capability_exception::class, $refused, $door);
            $this->assertNotNull($nosuch, $door);
            $this->assertSame(get_class($refused), get_class($nosuch), $door);
            $this->assertSame($refused->errorcode, $nosuch->errorcode, $door);
            $this->assertSame($refused->getMessage(), $nosuch->getMessage(), $door);
            $this->assertSame((string) $refused->link, (string) $nosuch->link, $door);
        }

        // Control: the administrator opens the same forms for the same ids.
        $this->setAdminUser();
        foreach ($doors as $door => [$class, $existing]) {
            $this->assertNull($run($class, $existing), $door);
        }
    }

    /**
     * The template pages answer an id that names nothing as they answer one the user may not manage.
     */
    public function test_the_template_pages_answer_a_missing_id_as_a_refused_one(): void {
        global $DB;
        [$course, , , , $template] = $this->lapsed_teacher_fixture();
        $pageid = (int) $DB->get_field('tool_certificate_pages', 'id', ['templateid' => $template->get_id()]);
        $missingtemplate = (int) $DB->get_field_sql('SELECT MAX(id) FROM {tool_certificate_templates}') + 100;
        $missingpage = (int) $DB->get_field_sql('SELECT MAX(id) FROM {tool_certificate_pages}') + 100;
        $requests = [
            'template_details.php' => [['id' => $template->get_id()], ['id' => $missingtemplate]],
            'template.php' => [['id' => $template->get_id()], ['id' => $missingtemplate]],
            'template.php page action' => [
                ['pageid' => $pageid, 'action' => 'deletepage', 'sesskey' => sesskey()],
                ['pageid' => $missingpage, 'action' => 'deletepage', 'sesskey' => sesskey()],
            ],
        ];
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));
        foreach ($requests as $door => [$existing, $missing]) {
            $script = strtok($door, ' ');
            $answers = [];
            foreach ([$existing, $missing] as $params) {
                try {
                    $this->page($script, $params);
                    $this->fail($door . ' answered');
                } catch (\moodle_exception $e) {
                    $answers[] = $e;
                }
            }
            $this->assertSame(get_class($answers[0]), get_class($answers[1]), $door);
            $this->assertSame($answers[0]->errorcode, $answers[1]->errorcode, $door);
            $this->assertSame($answers[0]->getMessage(), $answers[1]->getMessage(), $door);
            $this->assertSame((string) $answers[0]->link, (string) $answers[1]->link, $door);
        }
        $this->assertTrue($DB->record_exists('tool_certificate_pages', ['id' => $pageid]));
        $this->setAdminUser();
        $this->assertStringContainsString('template-details', $this->page('template_details.php', ['id' => $template->get_id()]));
    }

    /**
     * The details page of a template is the manager's: a user who only issues from the template does not open it.
     */
    public function test_the_details_page_needs_the_right_to_manage(): void {
        $category = $this->getDataGenerator()->create_category();
        $catcontext = \context_coursecat::instance($category->id);
        $template = $this->certgenerator->create_template((object) ['name' => 'Details', 'categoryid' => $category->id]);
        $this->certgenerator->create_page($template);
        $roleid = create_role('Issuer', 'certissuer', '');
        assign_capability('tool/certificate:issue', CAP_ALLOW, $roleid, $catcontext->id);
        $issuer = $this->getDataGenerator()->create_user();
        role_assign($roleid, $issuer->id, $catcontext->id);

        $this->setUser($issuer);
        \cache::make('core', 'coursecat')->purge();
        // The convenient fact: the issuer reads the template's issues.
        $this->assertTrue($template->can_view_issues());
        $this->assertFalse($template->can_manage());
        try {
            $this->page('template_details.php', ['id' => $template->get_id()]);
            $this->fail('An issuer opened the details page');
        } catch (\required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }

        // Control: who manages the category opens the page and its form.
        assign_capability('tool/certificate:manage', CAP_ALLOW, $roleid, $catcontext->id);
        accesslib_clear_all_caches_for_unit_testing();
        \cache::make('core', 'coursecat')->purge();
        $this->assertStringContainsString('template-details', $this->page('template_details.php', ['id' => $template->get_id()]));
    }

    /**
     * The templates page of a course answers by the course: a user who manages templates elsewhere, and whose
     * enrolment in this course is suspended, neither opens it nor is offered to create a template there.
     */
    public function test_the_course_templates_page_needs_an_active_way_into_the_course(): void {
        [$course, $coursecontext, $teacher, $manual] = $this->lapsed_teacher_fixture();
        $elsewhere = $this->getDataGenerator()->create_category();
        $roleid = create_role('Template author', 'templateauthor', '');
        assign_capability('tool/certificate:manage', CAP_ALLOW, $roleid, \context_coursecat::instance($elsewhere->id)->id);
        role_assign($roleid, $teacher->id, \context_coursecat::instance($elsewhere->id)->id);

        $this->setUser($teacher);
        \cache::make('core', 'coursecat')->purge();
        // The convenient facts: the teacher sees the templates menu, creates templates, and core lets them in as a guest.
        $this->assertTrue(permission::can_view_admin_tree());
        $this->assertTrue(permission::can_create());
        $this->assertTrue(can_access_course($course));
        try {
            $this->page('manage_templates.php', ['courseid' => $course->id]);
            $this->fail('A lapsed teacher opened the course templates page');
        } catch (\moodle_exception $e) {
            $this->assertSame('issueormangenotallowed', $e->errorcode);
        }

        // Control: the enrolment active again, the page opens with its create button.
        enrol_get_plugin('manual')->update_user_enrol($manual, $teacher->id, ENROL_USER_ACTIVE);
        $this->setUser($teacher);
        \cache::make('core', 'coursecat')->purge();
        $this->assertTrue(permission::can_view_templates_in_context($coursecontext));
        $output = $this->page('manage_templates.php', ['courseid' => $course->id]);
        $this->assertStringContainsString('data-contextid', $output);
    }
}
