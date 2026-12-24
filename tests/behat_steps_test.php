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

use Behat\Gherkin\Node\TableNode;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;

/**
 * The Behat steps that make templates and issues, which features of other plugins use too.
 *
 * @package    tool_certificate
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[Group('tool_certificate')]
#[CoversNothing]
final class behat_steps_test extends \advanced_testcase {
    /**
     * A certificate that a feature issues can be opened: its template has a page, as one made in the form does, unless
     * the feature asks for none.
     */
    public function test_issue_of_a_template_made_by_the_step_has_a_pdf(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/admin/tool/certificate/tests/behat/behat_tool_certificate.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $user = $this->getDataGenerator()->create_user();

        $steps = new \behat_tool_certificate();
        $steps->the_following_certificate_templates_exist(new TableNode([['name'], ['Unsaid']]));
        $steps->the_following_certificate_templates_exist(new TableNode([['name', 'numberofpages'], ['Two', '2'], ['None', '0']]));
        $steps->the_following_certificate_issues_exist(new TableNode([
            ['template', 'user'],
            ['Unsaid', $user->username],
            ['Two', $user->username],
            ['None', $user->username],
        ]));

        $pages = [];
        $ispdf = [];
        foreach (['Unsaid', 'Two', 'None'] as $name) {
            $template = template::find_by_name($name);
            $pages[$name] = count($template->get_pages());
            $issue = $DB->get_record('tool_certificate_issues', ['templateid' => $template->get_id()], '*', MUST_EXIST);
            $ispdf[$name] = str_starts_with($template->get_issue_file($issue)->get_content(), '%PDF');
        }
        $this->assertSame(['Unsaid' => 1, 'Two' => 2, 'None' => 0], $pages);
        $this->assertSame(['Unsaid' => true, 'Two' => true, 'None' => false], $ispdf);
    }
}
