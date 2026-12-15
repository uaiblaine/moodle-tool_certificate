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

namespace tool_certificate\reportbuilder\datasource;

use core_reportbuilder_testcase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use tool_certificate\reportbuilder\local\formatters\certificate as formatter;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once("{$CFG->dirroot}/reportbuilder/tests/helpers.php");

/**
 * The template name column of the custom reports: the cell is HTML, so the name is escaped once, and it is formatted
 * in the context of the template.
 *
 * @package    tool_certificate
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[Group('tool_certificate')]
#[CoversClass(formatter::class)]
#[CoversClass(templates::class)]
#[CoversClass(issues::class)]
final class name_column_test extends core_reportbuilder_testcase {
    /**
     * The content of a custom report with the template name column.
     *
     * @param string $source the datasource class
     * @return array the cells of the column, one per row
     */
    private function names(string $source): array {
        $generator = self::getDataGenerator()->get_plugin_generator('core_reportbuilder');
        $report = $generator->create_report(['name' => 'Names', 'source' => $source, 'default' => false]);
        $generator->create_column(['reportid' => $report->get('id'), 'uniqueidentifier' => 'template:name']);
        return array_map(fn(array $row) => array_values($row)[0], $this->get_custom_report_content($report->get('id')));
    }

    /**
     * A template name with `&` and `<` is a cell escaped once, in both datasources.
     */
    public function test_the_name_cell_of_a_custom_report_is_escaped_once(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $certgenerator = self::getDataGenerator()->get_plugin_generator('tool_certificate');
        $template = $certgenerator->create_template((object) ['name' => 'Q&A < 3']);
        $plain = $certgenerator->create_template((object) ['name' => 'Plain name']);
        $user = self::getDataGenerator()->create_user();
        $template->issue_certificate((int) $user->id);
        $plain->issue_certificate((int) $user->id);

        foreach ([templates::class, issues::class] as $source) {
            $cells = $this->names($source);
            $this->assertEqualsCanonicalizing(['Q&amp;A &lt; 3', 'Plain name'], $cells, $source);
        }
    }

    /**
     * A name is formatted in the context of its template: a multilang name in a category's template is filtered where
     * the filter is on for that category only, and the same markup in a system template is not.
     */
    public function test_the_name_cell_is_formatted_in_the_context_of_the_template(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        filter_set_global_state('multilang', TEXTFILTER_OFF);
        filter_set_applies_to_strings('multilang', true);
        $category = self::getDataGenerator()->create_category();
        filter_set_local_state('multilang', \context_coursecat::instance($category->id)->id, TEXTFILTER_ON);
        $multilang = '<span class="multilang" lang="en">Hello & bye</span><span class="multilang" lang="xx">Other</span>';
        $certgenerator = self::getDataGenerator()->get_plugin_generator('tool_certificate');
        $incategory = $certgenerator->create_template((object) ['name' => $multilang, 'categoryid' => $category->id]);
        $insystem = $certgenerator->create_template((object) ['name' => $multilang]);
        $user = self::getDataGenerator()->create_user();
        $incategory->issue_certificate((int) $user->id);
        $insystem->issue_certificate((int) $user->id);

        foreach ([templates::class, issues::class] as $source) {
            $cells = $this->names($source);
            // The filter chose the language in the category's template; the system one has its tags stripped.
            $this->assertEqualsCanonicalizing(['Hello &amp; bye', 'Hello &amp; byeOther'], $cells, $source);
        }
    }
}
