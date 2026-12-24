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

namespace tool_certificate\external;

use core_external\external_api;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The position an element is moved to stays on its page.
 *
 * @package    tool_certificate
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[Group('tool_certificate')]
#[CoversClass(elements::class)]
final class update_element_position_test extends \advanced_testcase {
    /**
     * Calls the web service as the browser's AJAX request does.
     *
     * @param array $args the service's arguments
     * @return array core's answer: 'error', and 'exception' or 'data'
     */
    private function call(array $args): array {
        $_POST['sesskey'] = sesskey();
        return external_api::call_external_function('tool_certificate_update_element', $args, true);
    }

    /**
     * A position outside the page, on either axis, is refused before the row is written; a position on it moves the
     * element.
     */
    public function test_a_position_outside_the_page_is_refused_and_one_on_it_moves_the_element(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = self::getDataGenerator()->get_plugin_generator('tool_certificate');
        $template = $generator->create_template((object) ['name' => 'Layout']);
        $page = $generator->create_page($template);
        $width = (int) $page->to_record()->width;
        $height = (int) $page->to_record()->height;
        $element = $generator->create_element($page->get_id(), 'text', ['name' => 'Text', 'text' => 'Hello', 'posx' => 5,
            'posy' => 6]);
        $id = $element->get_id();
        $position = fn() => [(int) $DB->get_field('tool_certificate_elements', 'posx', ['id' => $id]),
            (int) $DB->get_field('tool_certificate_elements', 'posy', ['id' => $id])];

        $refused = [[-$width - 1, 10], [10, -$height - 1], [$width + 1, 10], [10, $height + 1], [-$width - 5, -$height - 5],
            [PHP_INT_MAX, 10], [PHP_INT_MIN, 10]];
        foreach ($refused as [$x, $y]) {
            $answer = $this->call(['id' => $id, 'posx' => $x, 'posy' => $y]);
            $this->assertTrue($answer['error'], "$x,$y");
            $this->assertSame('invalidparameter', $answer['exception']->errorcode, "$x,$y");
            $this->assertSame([5, 6], $position(), "$x,$y");
        }

        // Control: the same call with a position on the page, the edges included, moves the element.
        $this->assertFalse($this->call(['id' => $id, 'posx' => 50, 'posy' => 60])['error']);
        $this->assertSame([50, 60], $position());
        $this->assertFalse($this->call(['id' => $id, 'posx' => $width, 'posy' => $height])['error']);
        $this->assertSame([$width, $height], $position());
        // Control: the editor drags an element partly off the top and left edges, and that move is accepted.
        $this->assertFalse($this->call(['id' => $id, 'posx' => -$width, 'posy' => -$height])['error']);
        $this->assertSame([-$width, -$height], $position());
        $this->assertFalse($this->call(['id' => $id, 'posx' => 0, 'posy' => 0])['error']);
        $this->assertSame([0, 0], $position());

        // An omitted coordinate leaves the position as it is.
        $answer = $this->call(['id' => $id, 'posx' => 7]);
        $this->assertFalse($answer['error']);
        $this->assertFalse($answer['data']);
        $this->assertSame([0, 0], $position());
    }

    /**
     * The position sent is the reference point's: an element aligned right or centred, whose left side the editor lets
     * reach the page's right edge, is saved there, and refused further.
     */
    public function test_an_aligned_element_may_reach_the_right_edge(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = self::getDataGenerator()->get_plugin_generator('tool_certificate');
        $template = $generator->create_template((object) ['name' => 'Layout']);
        $page = $generator->create_page($template, ['width' => 297, 'height' => 210]);
        $posx = fn(int $id): int => (int) $DB->get_field('tool_certificate_elements', 'posx', ['id' => $id]);
        // The reference point, the width of the box, a position on the page's edge, and the first one beyond.
        $cases = [
            'aligned right' => [2, 50, 320, 595],
            'aligned right, no box' => [2, 0, 594, 595],
            'centred' => [1, 50, 322, 446],
            'aligned right, wider than the page' => [2, 400, 697, 698],
            'aligned left' => [0, 50, 297, 298],
        ];
        foreach ($cases as $case => [$refpoint, $width, $accepted, $refused]) {
            $id = $generator->create_element($page->get_id(), 'text', ['name' => 'Text', 'text' => 'Hello', 'posx' => 5,
                'posy' => 6, 'refpoint' => $refpoint, 'width' => $width])->get_id();
            $answer = $this->call(['id' => $id, 'posx' => $refused, 'posy' => 10]);
            $this->assertTrue($answer['error'], $case);
            $this->assertSame('invalidparameter', $answer['exception']->errorcode, $case);
            $this->assertSame(5, $posx($id), $case);
            $this->assertFalse($this->call(['id' => $id, 'posx' => $accepted, 'posy' => 10])['error'], $case);
            $this->assertSame($accepted, $posx($id), $case);
        }
    }
}
