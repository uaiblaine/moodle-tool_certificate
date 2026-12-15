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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * The sort of the issue lists is a list of columns, never SQL.
 *
 * @package    tool_certificate
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[Group('tool_certificate')]
#[CoversClass(certificate::class)]
final class certificate_sort_test extends \advanced_testcase {
    /**
     * The sorts that are not a list of columns.
     *
     * @return array the sorts
     */
    public static function refused_sorts(): array {
        return [
            'a second statement' => ['id; DROP TABLE {user}'],
            'a subquery' => ['(select 1)'],
            'a case' => ['CASE WHEN 1=1 THEN id END'],
            'a comment' => ['id -- x'],
            'a column that is not listed' => ['password'],
            'a qualified column that is not listed' => ['u.password DESC'],
            'a direction that is not one' => ['id SIDEWAYS'],
            'a trailing comma' => ['id ASC,'],
            'a function' => ['pg_sleep(1)'],
            'a null order that is not one' => ['id ASC NULLS SOMETIMES'],
        ];
    }

    /**
     * Each of the three lists refuses a sort that is not a list of columns, and answers one that is.
     *
     * @param string $sort the sort
     */
    #[DataProvider('refused_sorts')]
    public function test_a_sort_that_is_not_a_list_of_columns_is_refused(string $sort): void {
        $this->resetAfterTest();
        $generator = self::getDataGenerator()->get_plugin_generator('tool_certificate');
        $course = self::getDataGenerator()->create_course();
        $user = self::getDataGenerator()->create_and_enrol($course, 'student');
        $template = $generator->create_template((object) ['name' => 'Sorted']);
        $template->issue_certificate((int) $user->id, null, [], 'mod_sorted', $course->id);

        $lists = [
            fn(string $sort) => certificate::get_issues_for_template($template->get_id(), 0, 10, $sort),
            fn(string $sort) => certificate::get_issues_for_user((int) $user->id, 0, 10, $sort),
            fn(string $sort) => certificate::get_issues_for_course(
                $template->get_id(),
                (int) $course->id,
                'mod_sorted',
                NOGROUPS,
                null,
                0,
                10,
                $sort
            ),
        ];
        foreach ($lists as $index => $list) {
            // Control: the same call with a sort that is a list of columns answers the issue.
            $this->assertCount(1, $list('timecreated DESC, id DESC'), (string) $index);
            try {
                $list($sort);
                $this->fail("List $index accepted: $sort");
            } catch (\coding_exception $e) {
                $this->assertStringContainsString('sort', $e->getMessage());
            }
        }
    }

    /**
     * Every sort the callers pass is accepted: the defaults, the mobile page's, the course module's and each column
     * of the user's table that sorts, both ways, as the table builds it.
     */
    public function test_the_sorts_the_callers_pass_are_accepted(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = self::getDataGenerator()->get_plugin_generator('tool_certificate');
        $course = self::getDataGenerator()->create_course();
        $user = self::getDataGenerator()->create_and_enrol($course, 'student');
        $template = $generator->create_template((object) ['name' => 'Sorted']);
        $template->issue_certificate((int) $user->id, null, [], 'mod_sorted', $course->id);
        $PAGE->set_url('/admin/tool/certificate/my.php');

        $this->assertCount(1, certificate::get_issues_for_user((int) $user->id, 0, 10));
        $this->assertCount(1, certificate::get_issues_for_user((int) $user->id, 0, 10, 'timecreated DESC, id DESC'));
        $this->assertCount(1, certificate::get_issues_for_template($template->get_id(), 0, 10, 'ci.timecreated DESC'));
        $this->assertCount(1, certificate::get_issues_for_course(
            $template->get_id(),
            (int) $course->id,
            'mod_sorted',
            NOGROUPS,
            null,
            0,
            10,
            'userid ASC'
        ));

        foreach (['name', 'timecreated', 'expires'] as $column) {
            foreach ([SORT_ASC, SORT_DESC] as $direction) {
                $_GET['tsort'] = $column;
                $_GET['tdir'] = $direction;
                $table = new my_certificates_table((int) $user->id);
                $table->define_baseurl(new \moodle_url('/admin/tool/certificate/my.php'));
                ob_start();
                $table->out(10, false);
                $output = ob_get_clean();
                $this->assertStringContainsString('Sorted', $output, $column);
                $this->assertStringContainsString($column, $table->get_sql_sort(), $column);
            }
        }
        $_GET = [];
    }
}
