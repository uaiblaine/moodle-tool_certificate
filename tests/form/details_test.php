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
use context_coursecat;
use context_system;
use core_form\external\dynamic_form as dynamic_form_service;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use tool_certificate\template;

/**
 * Where the template details form saves a template, entered through core's dynamic form service.
 *
 * The client posts the context and the category; the target context must be decided by the server, and the user must
 * manage templates there.
 *
 * @package    tool_certificate
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[Group('tool_certificate')]
#[CoversClass(details::class)]
final class details_test extends \advanced_testcase {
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
     * Submits the form as the browser does.
     *
     * @param array $formdata Posted fields
     * @return array The service's answer
     */
    protected function submit(array $formdata): array {
        // Core reads the session key from the request, as the browser's AJAX call sends it.
        $_POST['sesskey'] = sesskey();
        $formdata += ['sesskey' => sesskey(), '_qf__tool_certificate_form_details' => 1];
        return dynamic_form_service::execute(details::class, http_build_query($formdata, '', '&'));
    }

    /**
     * The fields of a new template's first page.
     *
     * @return array
     */
    protected function new_page_fields(): array {
        return ['width' => 297, 'height' => 210, 'leftmargin' => 0, 'rightmargin' => 0];
    }

    /**
     * Gives a user the manager role in a category.
     *
     * @param \stdClass $user
     * @param \core_course_category|\stdClass $category
     */
    protected function make_category_manager(\stdClass $user, $category): void {
        global $DB;
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'manager']);
        role_assign($roleid, $user->id, context_coursecat::instance($category->id)->id);
    }

    /**
     * A course teacher who manages their course's template cannot move it to another context by posting one.
     */
    public function test_a_course_teacher_cannot_move_their_course_template(): void {
        $course = self::getDataGenerator()->create_course();
        $coursecontext = context_course::instance($course->id);
        $teacher = self::getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $template = $this->certgenerator->create_template((object) [
            'name' => 'Course template',
            'contextid' => $coursecontext->id,
            'shared' => 0,
        ]);

        $this->setUser($teacher);
        // The convenient fact: the teacher manages the template where it lives, not where they post.
        $this->assertTrue(has_capability('tool/certificate:manage', $coursecontext));
        $this->assertFalse(has_capability('tool/certificate:manage', context_system::instance()));

        $result = $this->submit([
            'id' => $template->get_id(),
            'name' => 'Renamed',
            'shared' => 1,
            'contextid' => context_system::instance()->id,
        ]);

        // Control in the same request: the rename is saved, so the post went through.
        $this->assertTrue($result['submitted']);
        $saved = template::instance($template->get_id());
        $this->assertEquals('Renamed', $saved->get_name());
        $this->assertEquals($coursecontext->id, $saved->get_context()->id);
    }

    /**
     * A category manager cannot create a system template by leaving out the category.
     */
    public function test_a_category_manager_cannot_create_without_a_category(): void {
        global $DB;
        $category = self::getDataGenerator()->create_category();
        $other = self::getDataGenerator()->create_category();
        $manager = self::getDataGenerator()->create_user();
        $this->make_category_manager($manager, $category);
        $this->setUser($manager);
        $this->assertFalse(has_capability('tool/certificate:manage', context_system::instance()));

        $before = $DB->count_records('tool_certificate_templates');
        $base = ['id' => 0, 'name' => 'New', 'shared' => 1, 'contextid' => context_system::instance()->id]
            + $this->new_page_fields();
        foreach ([[], ['categoryid' => 0], ['categoryid' => $other->id]] as $posted) {
            try {
                $this->submit($base + $posted);
                $this->fail('A template was created with ' . json_encode($posted));
            } catch (\moodle_exception $e) {
                $this->assertEquals('invalidcategoryid', $e->errorcode);
            }
            $this->assertEquals($before, $DB->count_records('tool_certificate_templates'));
        }

        // Control: the category the manager manages.
        $result = $this->submit($base + ['categoryid' => $category->id]);
        $this->assertTrue($result['submitted']);
        $created = template::instance((int) json_decode($result['data'])->id);
        $this->assertEquals(context_coursecat::instance($category->id)->id, $created->get_context()->id);
    }

    /**
     * A template opened from a course page is created in the course's category, and only where the user manages.
     */
    public function test_a_template_from_a_course_page_is_created_in_a_managed_category(): void {
        global $DB;
        $category = self::getDataGenerator()->create_category();
        $other = self::getDataGenerator()->create_category();
        $owncourse = self::getDataGenerator()->create_course(['category' => $category->id]);
        $foreigncourse = self::getDataGenerator()->create_course(['category' => $other->id]);
        $manager = self::getDataGenerator()->create_user();
        $this->make_category_manager($manager, $category);
        self::getDataGenerator()->enrol_user($manager->id, $foreigncourse->id, 'editingteacher');
        $this->setUser($manager);
        $foreigncontext = context_course::instance($foreigncourse->id);
        // The convenient facts: the manager may create templates somewhere, and manages templates in the foreign course.
        $this->assertTrue(\tool_certificate\permission::can_create());
        $this->assertTrue(has_capability('tool/certificate:manage', $foreigncontext));

        $before = $DB->count_records('tool_certificate_templates');
        $base = ['id' => 0, 'name' => 'New', 'shared' => 0] + $this->new_page_fields();
        foreach ([[], ['categoryid' => $other->id]] as $posted) {
            try {
                $this->submit($base + ['contextid' => $foreigncontext->id] + $posted);
                $this->fail('A template was created from a foreign course with ' . json_encode($posted));
            } catch (\moodle_exception $e) {
                $this->assertEquals('invalidcategoryid', $e->errorcode);
            }
            $this->assertEquals($before, $DB->count_records('tool_certificate_templates'));
        }

        // Control: the course page of the managed category, whose picker starts at that category.
        $owncontext = context_course::instance($owncourse->id);
        $result = $this->submit($base + ['contextid' => $owncontext->id, 'categoryid' => $category->id]);
        $this->assertTrue($result['submitted']);
        $created = template::instance((int) json_decode($result['data'])->id);
        $this->assertEquals(context_coursecat::instance($category->id)->id, $created->get_context()->id);
    }

    /**
     * A category manager moves a category template only to a category they manage.
     */
    public function test_a_category_template_moves_only_to_a_managed_category(): void {
        $category = self::getDataGenerator()->create_category();
        $second = self::getDataGenerator()->create_category();
        $other = self::getDataGenerator()->create_category();
        $manager = self::getDataGenerator()->create_user();
        $this->make_category_manager($manager, $category);
        $this->make_category_manager($manager, $second);
        $template = $this->certgenerator->create_template((object) ['name' => 'T', 'categoryid' => $category->id]);
        $this->setUser($manager);

        try {
            $this->submit(['id' => $template->get_id(), 'name' => 'T', 'shared' => 0, 'categoryid' => $other->id]);
            $this->fail('The template moved to a category the user does not manage');
        } catch (\moodle_exception $e) {
            $this->assertEquals('invalidcategoryid', $e->errorcode);
        }
        $this->assertEquals(
            context_coursecat::instance($category->id)->id,
            template::instance($template->get_id())->get_context()->id
        );

        // Control: the second managed category.
        $this->submit(['id' => $template->get_id(), 'name' => 'T', 'shared' => 0, 'categoryid' => $second->id]);
        $this->assertEquals(
            context_coursecat::instance($second->id)->id,
            template::instance($template->get_id())->get_context()->id
        );
    }
}
