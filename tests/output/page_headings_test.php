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

namespace tool_certificate\output;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;

/**
 * The pages of a template print its name in the heading, the title and the breadcrumb once escaped.
 *
 * @package    tool_certificate
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[Group('tool_certificate')]
#[CoversNothing]
final class page_headings_test extends \advanced_testcase {
    /** @var string a name as typed: the only characters on which the plain and the escaped spelling differ */
    private const NAME = 'Q&A < 3';

    /** @var string the name escaped once for HTML */
    private const ESCAPED = 'Q&amp;A &lt; 3';

    /**
     * Runs a page of the plugin as a request by the current user would, and returns what it printed.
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
     * Core's page heading, set without formatting, is run through the cleaner, which escapes `&` and `<` and drops
     * markup: the name was never an injection, and the escaped name the pages hand over prints the same, once. The
     * title and the breadcrumb escape the plain name themselves.
     */
    public function test_the_core_heading_cleaner_leaves_the_escaped_name_once_in_every_page_of_a_template(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_certificate');
        $template = $generator->create_template((object) ['name' => self::NAME]);
        $generator->create_page($template);
        // Control: a name core's cleaner leaves alone prints the same through the same path.
        $control = $generator->create_template((object) ['name' => 'Plain name']);
        $generator->create_page($control);

        $requests = [
            'template.php' => ['id' => $template->get_id()],
            'template_details.php' => ['id' => $template->get_id()],
            'certificates.php' => ['templateid' => $template->get_id()],
        ];
        foreach ($requests as $script => $params) {
            $output = $this->page($script, $params);
            $this->assertStringContainsString(self::ESCAPED, $PAGE->heading, $script);
            $this->assertStringNotContainsString('&amp;amp;', $PAGE->heading, $script);
            $this->assertStringContainsString(self::ESCAPED, $PAGE->title, $script);
            $this->assertStringNotContainsString('&amp;amp;', $PAGE->title, $script);
            $this->assertStringNotContainsString('&amp;amp;', $output, $script);
            $crumbs = array_map(fn($item) => (string) $item->text, array_values($PAGE->navbar->get_items()));
            $this->assertContains(self::NAME, $crumbs, $script);
        }

        $this->page('template.php', ['id' => $control->get_id()]);
        $this->assertStringContainsString('Plain name', $PAGE->heading);
    }
}
