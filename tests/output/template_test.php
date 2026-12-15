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

namespace tool_certificate\output;

/**
 * Tests the export of the template edit page.
 *
 * @package    tool_certificate
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_certificate\output\template
 */
#[\PHPUnit\Framework\Attributes\CoversClass(template::class)]
final class template_test extends \advanced_testcase {
    /**
     * The page offers the preview of its own template, the one view.php serves.
     */
    public function test_the_page_offers_the_preview_of_its_template(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_url('/admin/tool/certificate/template.php');
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certificate');
        $generator->create_template(['name' => 'Other']);
        $template = $generator->create_template(['name' => 'Previewed']);

        $data = $template->get_exporter()->export($PAGE->get_renderer('core'));

        $url = new \moodle_url($data->previewurl);
        $this->assertTrue($url->compare(new \moodle_url('/admin/tool/certificate/view.php'), URL_MATCH_BASE));
        $this->assertSame((string) $template->get_id(), (string) $url->get_param('templateid'));
        $this->assertSame('1', (string) $url->get_param('preview'));
    }

    /**
     * The preview button is drawn after the add button, so the two right floats put it to its left.
     */
    public function test_the_preview_button_sits_left_of_the_new_page_button(): void {
        global $PAGE, $OUTPUT;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_url('/admin/tool/certificate/template.php');
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certificate');
        $template = $generator->create_template(['name' => 'Previewed']);

        $data = $template->get_exporter()->export($PAGE->get_renderer('core'));
        $html = $OUTPUT->render_from_template('tool_certificate/content_heading', $data);

        $add = strpos($html, 'data-element="addbutton"');
        $preview = strpos($html, 'data-element="previewbutton"');
        $this->assertNotFalse($add);
        $this->assertNotFalse($preview);
        $this->assertGreaterThan($add, $preview);
        $this->assertStringContainsString(get_string('previewcertificate', 'tool_certificate'), $html);

        // Control: a heading without a preview URL, as the other pages that share it, draws no preview button.
        unset($data->previewurl);
        $html = $OUTPUT->render_from_template('tool_certificate/content_heading', $data);
        $this->assertStringNotContainsString('data-element="previewbutton"', $html);
    }
}
