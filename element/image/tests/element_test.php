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

namespace certificateelement_image;

use advanced_testcase;
use tool_certificate_generator;
use core_text;
use core\clock;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Unit tests for image element.
 *
 * @package    certificateelement_image
 * @copyright  2018 Daniel Neis Araujo <daniel@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[Group('tool_certificate')]
#[CoversClass(element::class)]
final class element_test extends advanced_testcase {
    /** @var clock $clock */
    private readonly clock $clock;

    /**
     * Test set up.
     */
    public function setUp(): void {
        parent::setUp();
        $this->clock = $this->mock_clock_with_frozen();
        $this->resetAfterTest();
    }

    /**
     * Get certificate generator
     * @return tool_certificate_generator
     */
    protected function get_generator(): tool_certificate_generator {
        return $this->getDataGenerator()->get_plugin_generator('tool_certificate');
    }

    public function test_render_html_content(): void {
        $certificate1 = $this->get_generator()->create_template((object)['name' => 'Certificate 1']);
        $pageid = $this->get_generator()->create_page($certificate1)->get_id();
        $e = $this->get_generator()->create_element($pageid, 'image');
        // A smoke test: rendering must not fail; what is drawn is not checked.
        $this->assertNotEmpty($e->render_html());

        // Generate PDF for preview.
        $filecontents = $this->get_generator()->generate_pdf($certificate1, true);
        $this->assertGreaterThan(30000, core_text::strlen($filecontents, '8bit'));

        // Generate PDF for issue.
        $issue = $this->get_generator()->issue(
            $certificate1,
            $this->getDataGenerator()->create_user(),
            $this->clock->time() + YEARSECS
        );
        $filecontents = $this->get_generator()->generate_pdf($certificate1, false, $issue);
        $this->assertGreaterThan(30000, core_text::strlen($filecontents, '8bit'));
    }

    /**
     * The save references a shared image only: a file id the request names elsewhere (another template's element, an
     * issued certificate, a signing certificate) is not stored, and the element draws nothing from it.
     */
    public function test_only_a_shared_image_is_referenced(): void {
        $this->setAdminUser();
        $template = $this->get_generator()->create_template((object) ['name' => 'Certificate 1']);
        $pageid = $this->get_generator()->create_page($template)->get_id();
        $other = $this->get_generator()->create_template((object) ['name' => 'Other',
            'categoryid' => $this->getDataGenerator()->create_category()->id]);
        $fs = get_file_storage();
        $record = ['component' => 'tool_certificate', 'filepath' => '/', 'itemid' => 999];
        $foreign = [
            $fs->create_file_from_string($record + ['contextid' => $other->get_context()->id, 'filearea' => 'element',
                'filename' => 'other.png'], 'OTHER'),
            $fs->create_file_from_string($record + ['contextid' => \context_system::instance()->id, 'filearea' => 'issues',
                'filename' => 'ABCDEFGHIJ12.pdf'], 'PDF'),
            $fs->create_file_from_string($record + ['contextid' => $other->get_context()->id, 'filearea' => 'elementaux',
                'filename' => 'key.crt'], 'KEY'),
            $fs->create_file_from_string(['contextid' => \context_system::instance()->id, 'component' => 'user',
                'filearea' => 'draft', 'itemid' => 5, 'filepath' => '/', 'filename' => 'image.png'], 'USER'),
            // The area's name in another context, and in another component.
            $fs->create_file_from_string($record + ['contextid' => $other->get_context()->id, 'filearea' => 'image',
                'filename' => 'elsewhere.png'], 'ELSEWHERE'),
            $fs->create_file_from_string(['contextid' => \context_system::instance()->id, 'component' => 'core_admin',
                'filearea' => 'image', 'itemid' => 0, 'filepath' => '/', 'filename' => 'core.png'], 'CORE'),
        ];
        $shared = $fs->create_file_from_string($record + ['contextid' => \context_system::instance()->id,
            'filearea' => 'image', 'itemid' => 0, 'filename' => 'shared.png'], 'SHARED');

        foreach ($foreign as $file) {
            $element = $this->get_generator()->create_element($pageid, 'image', [
                'image' => file_get_unused_draft_itemid(),
                'fileid' => $file->get_id(),
                'width' => 10,
                'height' => 10,
            ]);
            $stored = json_decode($element->get_data(), true);
            $this->assertArrayNotHasKey('filename', $stored, $file->get_filename());
            $this->assertNull(\tool_certificate\element::instance($element->get_id())->get_file(), $file->get_filename());
        }

        // Control: the shared image is referenced and drawn.
        $element = $this->get_generator()->create_element($pageid, 'image', [
            'image' => file_get_unused_draft_itemid(),
            'fileid' => $shared->get_id(),
            'width' => 10,
            'height' => 10,
        ]);
        $referenced = \tool_certificate\element::instance($element->get_id())->get_file();
        $this->assertSame((int) $shared->get_id(), (int) $referenced?->get_id());
    }

    /**
     * A stored row that names a file outside the shared images (saved before the save checked it, or copied by a
     * duplicate) draws nothing: the element checks the coordinates again where it reads them.
     */
    public function test_a_stored_reference_to_another_area_is_not_read(): void {
        global $DB;
        $this->setAdminUser();
        $template = $this->get_generator()->create_template((object) ['name' => 'Certificate 1']);
        $pageid = $this->get_generator()->create_page($template)->get_id();
        $element = $this->get_generator()->create_element($pageid, 'image', [
            'image' => file_get_unused_draft_itemid(),
            'width' => 10,
            'height' => 10,
        ]);
        $fs = get_file_storage();
        $system = \context_system::instance()->id;
        $issue = $fs->create_file_from_string(['contextid' => $system, 'component' => 'tool_certificate',
            'filearea' => 'issues', 'itemid' => 7, 'filepath' => '/', 'filename' => 'ABCDEFGHIJ12.pdf'], 'PDF');
        $otherelement = $fs->create_file_from_string(['contextid' => $template->get_context()->id,
            'component' => 'tool_certificate', 'filearea' => 'element', 'itemid' => 999, 'filepath' => '/',
            'filename' => 'other.png'], 'OTHER');
        $core = $fs->create_file_from_string(['contextid' => $system, 'component' => 'core_admin',
            'filearea' => 'image', 'itemid' => 0, 'filepath' => '/', 'filename' => 'core.png'], 'CORE');
        $shared = $fs->create_file_from_string(['contextid' => $system, 'component' => 'tool_certificate',
            'filearea' => 'image', 'itemid' => 0, 'filepath' => '/', 'filename' => 'shared.png'], 'SHARED');

        $point = function (\stored_file $file) use ($DB, $element): ?\stored_file {
            $DB->set_field('tool_certificate_elements', 'data', json_encode([
                'width' => 10, 'height' => 10, 'contextid' => $file->get_contextid(), 'filearea' => $file->get_filearea(),
                'itemid' => $file->get_itemid(), 'filepath' => $file->get_filepath(), 'filename' => $file->get_filename(),
            ]), ['id' => $element->get_id()]);
            return \tool_certificate\element::instance($element->get_id())->get_shared_file();
        };
        foreach ([$issue, $otherelement, $core] as $file) {
            $this->assertNull($point($file), $file->get_filename());
        }
        // Control: the same row naming a shared image is read.
        $this->assertSame((int) $shared->get_id(), (int) $point($shared)?->get_id());
    }

    /**
     * Tests that the edit element form can be initiated without any errors
     */
    public function test_edit_element_form(): void {
        $this->setAdminUser();

        preg_match('|^certificateelement_(\w*)\\\\|', get_class($this), $matches);
        $form = $this->get_generator()->create_template_and_edit_element_form($matches[1]);
        $this->assertNotEmpty($form->render());
    }
}
