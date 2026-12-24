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
use context_coursecat;
use tool_certificate\persistent\element;
use tool_certificate\persistent\page;
use tool_certificate\persistent\template;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for functions in lib.php
 *
 * @package    tool_certificate
 * @copyright  2019 Marina Glancy
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[Group('tool_certificate')]
#[CoversFunction('tool_certificate_can_course_category_delete')]
#[CoversFunction('tool_certificate_can_course_category_delete_move')]
#[CoversFunction('tool_certificate_pluginfile')]
final class lib_test extends advanced_testcase {
    /**
     * Test set up.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Get certificate generator
     * @return tool_certificate_generator
     */
    protected function get_certificate_generator(): tool_certificate_generator {
        return $this->getDataGenerator()->get_plugin_generator('tool_certificate');
    }

    /**
     * Test tool_certificate_can_course_category_delete.
     */
    public function test_can_course_category_delete(): void {
        $user = $this->getDataGenerator()->create_user();
        $roleid = create_role('Dummy role', 'dummyrole', 'dummy role description');
        $this->setUser($user);

        $cat1 = $this->getDataGenerator()->create_category(['name' => 'Cat1']);
        $cat2 = $this->getDataGenerator()->create_category(['name' => 'Cat2', 'parent' => $cat1->id]);
        $cat3 = $this->getDataGenerator()->create_category(['name' => 'Cat3', 'parent' => $cat2->id]);
        $cat4 = $this->getDataGenerator()->create_category(['name' => 'Cat4', 'parent' => $cat1->id]);

        $template1 = $this->get_certificate_generator()->create_template((object)['name' => 'Certificate 1',
            'contextid' => $cat1->get_context()->id, ]);
        $template2 = $this->get_certificate_generator()->create_template((object)['name' => 'Certificate 2',
            'contextid' => $cat3->get_context()->id, ]);

        /*
         * Now we have
         * $category1
         *      $template1
         *      $category2
         *          $category3
         *              $template2
         *      $category4
         * structure.
         */

        // Check 'can_course_category_delete' without capabilities in a category with templates.
        $this->assertFalse(tool_certificate_can_course_category_delete($cat1));
        // Check 'can_course_category_delete' without capabilities in a category without templates.
        $this->assertTrue(tool_certificate_can_course_category_delete($cat4));

        // Add capabilities and check again in a category with templates.
        $this->get_certificate_generator()->assign_manage_capability($user->id, $roleid, $cat1->get_context());
        $this->assertTrue(tool_certificate_can_course_category_delete($cat1));
    }

    /**
     * Test tool_certificate_can_course_category_delete_move.
     */
    public function test_can_course_category_delete_move(): void {
        $user = $this->getDataGenerator()->create_user();
        $roleid = create_role('Dummy role', 'dummyrole', 'dummy role description');
        $this->setUser($user);

        $cat1 = $this->getDataGenerator()->create_category(['name' => 'Cat1']);
        $cat2 = $this->getDataGenerator()->create_category(['name' => 'Cat2', 'parent' => $cat1->id]);
        $cat3 = $this->getDataGenerator()->create_category(['name' => 'Cat3', 'parent' => $cat2->id]);
        $cat4 = $this->getDataGenerator()->create_category(['name' => 'Cat4', 'parent' => $cat1->id]);

        $template1 = $this->get_certificate_generator()->create_template((object)['name' => 'Certificate 1',
            'contextid' => $cat1->get_context()->id, ]);
        $template2 = $this->get_certificate_generator()->create_template((object)['name' => 'Certificate 2',
            'contextid' => $cat3->get_context()->id, ]);

        /*
         * Now we have
         * $category1
         *      $template1
         *      $category2
         *          $category3
         *              $template2
         *      $category4
         * structure.
         */

        // Check 'can_course_category_delete_move' without capabilities in a category with templates.
        $this->assertFalse(tool_certificate_can_course_category_delete_move($cat3, $cat2));
        // Check 'can_course_category_delete_move' without capabilities in a category without templates.
        $this->assertTrue(tool_certificate_can_course_category_delete_move($cat4, $cat2));

        // Add capabilities in deleted categoty and check again in a category with templates.
        $this->get_certificate_generator()->assign_manage_capability($user->id, $roleid, $cat3->get_context());
        $this->assertFalse(tool_certificate_can_course_category_delete_move($cat3, $cat2));

        // Add capabilities also in destination categoty and check again in a category with templates.
        $this->get_certificate_generator()->assign_manage_capability($user->id, $roleid, $cat2->get_context());
        $this->assertTrue(tool_certificate_can_course_category_delete_move($cat3, $cat2));
    }

    /**
     * Test move/remove template on category deletion.
     */
    public function test_delete_category_with_certificates(): void {
        $roleid = create_role('Dummy role', 'dummyrole', 'dummy role description');

        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        $cat1 = $this->getDataGenerator()->create_category();
        $cat2 = $this->getDataGenerator()->create_category();
        $cat3 = $this->getDataGenerator()->create_category();
        $cat1context = context_coursecat::instance($cat1->id);
        $cat2context = context_coursecat::instance($cat2->id);
        $cat3context = context_coursecat::instance($cat3->id);

        // Create certificates with pages and elements (including files) so we can check they are moved/deleted correctly.
        $certificate1 = $this->get_certificate_generator()->create_template((object)[
            'name' => 'Certificate 1',
            'contextid' => $cat1context->id,
        ]);
        $certificatepage1 = $this->get_certificate_generator()->create_page($certificate1->get_id());
        $certificateelement1 = $this->get_certificate_generator()->create_element($certificatepage1->get_id(), 'text');

        $certificate2 = $this->get_certificate_generator()->create_template((object)[
            'name' => 'Certificate 2',
            'contextid' => $cat2context->id,
        ]);
        $certificatepage2 = $this->get_certificate_generator()->create_page($certificate2->get_id());
        $certificateelement2 = $this->get_certificate_generator()->create_element($certificatepage2->get_id(), 'image');

        $fs = get_file_storage();

        $filerecord = [
            'contextid' => $certificate2->get_context()->id,
            'component' => 'tool_certificate',
            'filearea' => 'element',
            'itemid' => $certificateelement2->get_id(),
            'filepath' => '/',
            'filename' => 'image.png',
        ];
        $fs->create_file_from_string($filerecord, 'Cat');

        // Check 'can_course_category_delete' without capabilities.
        $this->assertFalse(tool_certificate_can_course_category_delete($cat1));

        // Add capabilities and check again.
        $this->get_certificate_generator()->assign_manage_capability($user->id, $roleid, $cat1context);
        $this->assertTrue(tool_certificate_can_course_category_delete($cat1));

        // Delete cat1 with all its content.
        $cat1->delete_full();

        // Check certificate1, plus page and element, were all removed.
        $this->assertFalse(template::record_exists($certificate1->get_id()));
        $this->assertFalse(page::record_exists_select('templateid = ?', [$certificate1->get_id()]));
        $this->assertFalse(element::record_exists_select('pageid = ?', [$certificatepage1->get_id()]));

        // Check 'can_course_category_delete_move' without capabilities.
        $this->assertFalse(tool_certificate_can_course_category_delete_move($cat2, $cat3));

        // Add capabilities and check again.
        $this->get_certificate_generator()->assign_manage_capability($user->id, $roleid, $cat2context);
        $this->get_certificate_generator()->assign_manage_capability($user->id, $roleid, $cat3context);
        $this->assertTrue(tool_certificate_can_course_category_delete_move($cat2, $cat3));

        // Delete cat2 moving content to cat3.
        $cat2->delete_move($cat3->id);

        // Check certificate2 in now in cat3, along with the element file it contains.
        $certificatemoved = new template($certificate2->get_id());
        $this->assertEquals($cat3context->id, $certificatemoved->get('contextid'));

        $certificatemovedfiles = $fs->get_area_files(
            $cat3context->id,
            'tool_certificate',
            'element',
            $certificateelement2->get_id(),
            'filename',
            false
        );
        $this->assertCount(1, $certificatemovedfiles);
    }

    /**
     * Test category deletion for the purpose of callback behaviour with no certificates.
     */
    public function test_delete_category_with_no_certificates(): void {
        $user = $this->getDataGenerator()->create_user();
        $roleid = create_role('Dummy role', 'dummyrole', 'dummy role description');
        $this->setUser($user);

        $cat1 = $this->getDataGenerator()->create_category();
        $cat2 = $this->getDataGenerator()->create_category();
        $cat3 = $this->getDataGenerator()->create_category();
        $cat1context = context_coursecat::instance($cat1->id);
        $cat2context = context_coursecat::instance($cat2->id);
        $cat3context = context_coursecat::instance($cat3->id);

        // Check 'can_course_category_delete'.
        $this->assertTrue(tool_certificate_can_course_category_delete($cat1));

        // Delete cat1 with all its content.
        $cat1->delete_full();

        // Check 'can_course_category_delete_move'.
        $this->assertTrue(tool_certificate_can_course_category_delete_move($cat2, $cat3));

        // Delete cat2 moving content to cat3.
        $cat2->delete_move($cat3->id);
    }

    /**
     * Calls the plugin's file callback as pluginfile.php does, and tells whether it went on to send the file.
     *
     * The request says the browser holds the file already, so core answers "304 Not Modified" and prints nothing,
     * which leaves PHPUnit's output buffers alone; send_file() turns on ignore_user_abort() first thing when it is told
     * not to die, which is how the test sees that the file reached the send.
     *
     * @param \context $context the context of the URL
     * @param string $filearea the file area of the URL
     * @param array $args the rest of the URL's path
     * @param string $contenthash the content hash of the file the URL names
     * @return bool whether the callback handed the file to core to send
     */
    protected function reaches_send(\context $context, string $filearea, array $args, string $contenthash): bool {
        global $CFG;
        require_once($CFG->dirroot . '/admin/tool/certificate/lib.php');
        $_SERVER['HTTP_IF_NONE_MATCH'] = '"' . $contenthash . '"';
        ignore_user_abort(false);
        // PHPUnit has printed already, so every header core sets warns; those warnings are the send's, not the test's.
        set_error_handler(
            fn(int $number, string $message): bool => str_starts_with($message, 'Cannot modify header information'),
            E_WARNING
        );
        try {
            $answer = tool_certificate_pluginfile(null, null, $context, $filearea, $args, true, ['dontdie' => true]);
        } finally {
            restore_error_handler();
            unset($_SERVER['HTTP_IF_NONE_MATCH']);
            $reached = (bool) ignore_user_abort(false);
        }
        $this->assertFalse($answer);
        return $reached;
    }

    /**
     * The signing certificate with its private key is never served, not even to a template manager; the element's
     * image beside it is.
     */
    public function test_the_signing_certificate_is_never_served(): void {
        $this->setAdminUser();
        $template = $this->get_certificate_generator()->create_template((object) ['name' => 'Certificate 1']);
        $pageid = $this->get_certificate_generator()->create_page($template)->get_id();
        $element = $this->get_certificate_generator()->create_element($pageid, 'digitalsignature');
        $context = $template->get_context();
        $fs = get_file_storage();
        $record = [
            'contextid' => $context->id,
            'component' => 'tool_certificate',
            'itemid' => $element->get_id(),
            'filepath' => '/',
        ];
        $key = $fs->create_file_from_string($record + ['filearea' => 'elementaux', 'filename' => 'signature.crt'], 'KEY');
        $image = $fs->create_file_from_string($record + ['filearea' => 'element', 'filename' => 'image.png'], 'IMAGE');
        // The convenient fact: the reader manages the template the file belongs to.
        $this->assertTrue($template->can_manage());

        $this->assertFalse($this->reaches_send(
            $context,
            'elementaux',
            [$element->get_id(), 'signature.crt'],
            $key->get_contenthash()
        ));
        // Control: the element's own image area is sent to the same reader.
        $this->assertTrue($this->reaches_send(
            $context,
            'element',
            [$element->get_id(), 'image.png'],
            $image->get_contenthash()
        ));
    }

    /**
     * An issue, its stored PDF and the URL arguments pluginfile.php hands the callback for it.
     *
     * @param \stdClass $holder the holder
     * @return array the template, the issue, the URL arguments and the file's content hash
     */
    protected function issue_with_file(\stdClass $holder): array {
        $template = $this->get_certificate_generator()->create_template((object) ['name' => 'Certificate 1']);
        $this->get_certificate_generator()->create_page($template);
        $issue = $this->get_certificate_generator()->issue($template, $holder);
        $file = $template->get_issue_file($issue);
        return [$template, $issue, [$file->get_timemodified(), $issue->code . '.pdf'], $file->get_contenthash()];
    }

    /**
     * A code that names no issue gets the answer of an issue the reader may not open: nothing is sent, and nothing
     * tells which codes exist.
     */
    public function test_a_missing_code_answers_as_a_refused_one(): void {
        global $DB;
        $holder = $this->getDataGenerator()->create_user();
        [, $issue, $args, $hash] = $this->issue_with_file($holder);
        $userrole = (int) $DB->get_field('role', 'id', ['shortname' => 'user']);
        assign_capability('tool/certificate:verify', CAP_PROHIBIT, $userrole, \context_system::instance(), true);
        $system = \context_system::instance();

        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertFalse(permission::can_verify());
        $this->assertFalse($this->reaches_send($system, 'issues', $args, $hash));
        $this->assertFalse($this->reaches_send($system, 'issues', [$args[0], 'NOSUCHCODE01.pdf'], $hash));

        // Control: the holder is sent their certificate through the same URL.
        $this->setUser($holder);
        $this->assertTrue($this->reaches_send($system, 'issues', $args, $hash));
        $this->assertTrue($DB->record_exists('tool_certificate_issues', ['id' => $issue->id]));
    }

    /**
     * An empty stored file, what a template without pages draws, is not sent: a blank download would pass for the
     * certificate.
     */
    public function test_an_empty_certificate_is_not_sent(): void {
        $holder = $this->getDataGenerator()->create_user();
        $template = $this->get_certificate_generator()->create_template((object) ['name' => 'Blank']);
        $issue = $this->get_certificate_generator()->issue($template, $holder);
        $file = $template->get_issue_file($issue);
        $this->assertEquals(0, $file->get_filesize());
        [, , $args, $hash] = $this->issue_with_file($holder);
        $system = \context_system::instance();

        $this->setUser($holder);
        $this->assertTrue(permission::can_download_issue($template, $issue));
        $blank = [$file->get_timemodified(), $issue->code . '.pdf'];
        $this->assertFalse($this->reaches_send($system, 'issues', $blank, $file->get_contenthash()));
        // Control: the same holder is sent a certificate that has something to show.
        $this->assertTrue($this->reaches_send($system, 'issues', $args, $hash));
    }

    /**
     * With "Verifiers download the certificate" off, a verifier who is neither the holder nor staff is not sent the
     * PDF; the holder and who views every certificate still are, and the setting on sends it to the verifier again.
     */
    public function test_verifiers_download_only_when_the_site_allows_it(): void {
        $holder = $this->getDataGenerator()->create_user();
        [, , $args, $hash] = $this->issue_with_file($holder);
        $system = \context_system::instance();
        $verifier = $this->getDataGenerator()->create_user();
        $staff = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->role_assign('manager', $staff->id, $system->id);
        set_config('verifierdownload', '0', 'tool_certificate');

        $this->setUser($verifier);
        // The convenient fact: a signed-in user verifies by default.
        $this->assertTrue(permission::can_verify());
        $this->assertFalse($this->reaches_send($system, 'issues', $args, $hash));
        $this->setUser($holder);
        $this->assertTrue($this->reaches_send($system, 'issues', $args, $hash));
        $this->setUser($staff);
        $this->assertTrue($this->reaches_send($system, 'issues', $args, $hash));

        // Control: the setting on, as on a site that never changed it, sends the PDF to the verifier.
        set_config('verifierdownload', '1', 'tool_certificate');
        $this->setUser($verifier);
        $this->assertTrue($this->reaches_send($system, 'issues', $args, $hash));
        unset_config('verifierdownload', 'tool_certificate');
        $this->assertTrue($this->reaches_send($system, 'issues', $args, $hash));
    }
}
