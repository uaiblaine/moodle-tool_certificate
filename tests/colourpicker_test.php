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

namespace tool_certificate;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/admin/tool/certificate/includes/colourpicker.php');

/**
 * The colour picker of the element forms.
 *
 * @package    tool_certificate
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[Group('tool_certificate')]
#[CoversClass(\moodlequickform_tool_certificate_colourpicker::class)]
final class colourpicker_test extends \advanced_testcase {
    /**
     * The field is named by a hidden label of its own, with no class core reports as deprecated on 5.x.
     */
    public function test_the_field_is_labelled_without_a_deprecated_class(): void {
        $element = new \moodlequickform_tool_certificate_colourpicker('colour', 'Font colour');
        $element->updateAttributes(['id' => 'id_colour', 'value' => '#000000']);

        $html = $element->toHtml();
        $this->assertStringContainsString('<label class="visually-hidden" for="id_colour">Font colour</label>', $html);
        $this->assertStringContainsString('<input type="text" id="id_colour" name="colour" value="#000000"', $html);
        foreach (['accesshide', 'sr-only'] as $deprecated) {
            $this->assertStringNotContainsString($deprecated, $html);
        }
    }
}
