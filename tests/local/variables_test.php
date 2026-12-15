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

namespace tool_certificate\local;

use advanced_testcase;
use tool_certificate\hook\collect_variables;
use tool_certificate_generator;

/**
 * Tests of the certificate variables: the catalogue, the check of a text and the replacement.
 *
 * @package    tool_certificate
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(variables::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(variable::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(collect_variables::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(course_dates::class)]
final class variables_test extends advanced_testcase {
    /**
     * Test set up.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        \tool_certificate\customfield\issue_handler::reset_caches();
    }

    /**
     * Get certificate generator
     *
     * @return tool_certificate_generator
     */
    protected function get_generator(): tool_certificate_generator {
        return $this->getDataGenerator()->get_plugin_generator('tool_certificate');
    }

    /**
     * A variable that prints a fixed value, for the tests of the replacement.
     *
     * @param string $key the key
     * @param string $value the value it prints
     * @return variable
     */
    protected function fixed(string $key, string $value): variable {
        return new variable($key, $key, 'Tests', fn(): string => $value, ['short' => 'S']);
    }

    /**
     * The element plugins of this tool declare their variables through the hook.
     */
    public function test_get_all_has_the_native_variables(): void {
        $keys = array_keys(variables::get_all());
        foreach (
            ['user:fullname', 'user:username', 'user:legalname', 'issue:date', 'issue:expiry', 'issue:code',
                'issue:verifyurl', 'course:startdate', 'course:enddate'] as $key
        ) {
            $this->assertContains($key, $keys);
        }
    }

    /**
     * A custom profile field is a variable; one whose short name a key cannot hold is left out.
     */
    public function test_get_all_has_profile_fields(): void {
        $this->getDataGenerator()->create_custom_profile_field(['datatype' => 'text', 'shortname' => 'cpf', 'name' => 'CPF']);
        $this->getDataGenerator()->create_custom_profile_field(['datatype' => 'text', 'shortname' => 'a.b', 'name' => 'Dot']);

        $all = variables::get_all();

        $this->assertSame('CPF', $all['user:profile_cpf']->get_label());
        $this->assertArrayNotHasKey('user:profile_a.b', $all);
    }

    /**
     * A key declared twice keeps its first declaration and says so.
     */
    public function test_hook_keeps_the_first_of_a_key(): void {
        $hook = new collect_variables();
        $hook->add($this->fixed('test:one', 'first'));
        $hook->add($this->fixed('test:one', 'second'));

        $this->assertDebuggingCalled();
        $user = $this->getDataGenerator()->create_user();
        $this->assertSame('first', $hook->get_variables()['test:one']->resolve($user, null, true));
    }

    /**
     * Keys and formats are checked when a variable is declared.
     */
    public function test_variable_refuses_an_invalid_key(): void {
        $this->expectException(\coding_exception::class);
        new variable('User:name', 'Label', 'Group', fn(): string => '');
    }

    /**
     * A format the variable does not accept prints in the default format.
     */
    public function test_variable_unknown_format_prints_the_default(): void {
        $user = $this->getDataGenerator()->create_user();
        $variable = new variable(
            'test:format',
            'Label',
            'Group',
            fn(\stdClass $user, ?\stdClass $issue, bool $preview, string $format): string => "[{$format}]",
            ['short' => 'S']
        );

        $this->assertSame('[short]', $variable->resolve($user, null, true, 'short'));
        $this->assertSame('[]', $variable->resolve($user, null, true, 'long'));
    }

    /**
     * Only known variables in accepted formats pass the check of a text, whatever stands between the braces.
     */
    public function test_find_invalid(): void {
        $known = ['test:one' => $this->fixed('test:one', '1')];

        $this->assertSame([], variables::find_invalid('A {{test:one}} and {{ test:one | short }}, {single}', $known));
        $this->assertSame(
            ['{{test:two}}', '{{test:one|long}}', '{{test:<b>one</b>}}', '{{}}'],
            variables::find_invalid(
                '{{test:two}} {{test:one|long}} {{test:<b>one</b>}} {{}} {{test:two}} {{test:one}}',
                $known
            )
        );
    }

    /**
     * Values are escaped for HTML once, keep their line breaks, and are never read again as variables.
     */
    public function test_replace_escapes_and_reads_once(): void {
        $user = $this->getDataGenerator()->create_user();
        $known = [
            'test:name' => $this->fixed('test:name', "Ana & <b>Bia</b>\n{{test:other}}"),
            'test:other' => $this->fixed('test:other', 'SECRET'),
        ];

        $html = variables::replace('<p>{{test:name}}</p>', $known, $user, null, false);

        $this->assertSame("<p>Ana &amp; &lt;b&gt;Bia&lt;/b&gt;<br>\n{{test:other}}</p>", $html);
        $this->assertStringNotContainsString('SECRET', $html);
    }

    /**
     * An unknown variable prints nothing on an issued certificate and stays visible in a preview.
     */
    public function test_replace_unknown_variable(): void {
        $user = $this->getDataGenerator()->create_user();
        $issue = (object) ['id' => 1, 'courseid' => 0];
        $known = ['test:one' => $this->fixed('test:one', 'one')];

        $this->assertSame('one-', variables::replace('{{test:one}}-{{test:gone}}', $known, $user, $issue, false));
        $this->assertSame('one-{{test:gone}}', variables::replace('{{test:one}}-{{test:gone}}', $known, $user, null, true));
    }

    /**
     * A rich variable prints its plain text, escaped, unless the caller gives what cleans its HTML.
     */
    public function test_replace_rich_value(): void {
        $user = $this->getDataGenerator()->create_user();
        $rich = new variable(
            'test:list',
            'List',
            'Test',
            fn(): string => '* {{test:other}}',
            [],
            true,
            fn(): string => '<ul><li>{{test:other}}</li></ul>'
        );
        $known = ['test:list' => $rich, 'test:other' => $this->fixed('test:other', 'SECRET')];
        $cleaner = fn(string $html): string => $html . '<!--cleaned-->';
        $clean = '<ul><li>{{test:other}}</li></ul><!--cleaned-->';

        $this->assertSame('<p>* {{test:other}}</p>', variables::replace('<p>{{test:list}}</p>', $known, $user, null, false));

        // A paragraph holding only the variable gives way to the block; one with a style stays, as a div.
        $replace = fn(string $html): string => variables::replace($html, $known, $user, null, false, $cleaner);
        $this->assertSame($clean, $replace('<p> {{test:list}} </p>'));
        $this->assertSame(
            '<div style="text-align: center;">' . $clean . '</div>',
            $replace('<p style="text-align: center;">{{test:list}}</p>')
        );
        $this->assertSame("<p>List: {$clean}</p>", $replace('<p>List: {{test:list}}</p>'));
        $this->assertSame('<p>SECRET </p>', $replace('<p>{{test:other}} </p>'));
    }

    /**
     * The picker lists only the listed variables, by group.
     */
    public function test_get_options(): void {
        $hidden = new variable('test:hidden', 'Hidden', 'Tests', fn(): string => '', [], false);
        $named = new variable('test:named', 'R&D <b>unit</b>', 'Tests & more', fn(): string => '');
        $options = variables::get_options([
            'test:one' => $this->fixed('test:one', '1'),
            'test:hidden' => $hidden,
            'test:named' => $named,
        ]);

        // The option's text is printed as given by core's template, so it comes escaped; the group's label is not.
        $this->assertSame([
            'Tests' => ['{{test:one}}' => 'test:one'],
            'Tests & more' => ['{{test:named}}' => 'R&amp;D &lt;b&gt;unit&lt;/b&gt;'],
        ], $options);
    }

    /**
     * A text the pattern cannot read is refused, never taken for one without variables.
     */
    public function test_find_invalid_refuses_an_unreadable_text(): void {
        $text = 'Certified: {{user:fullname}}';
        $all = variables::get_all();
        // Control: the text is valid while the pattern can read it.
        $this->assertSame([], variables::find_invalid($text, $all));

        $jit = ini_get('pcre.jit');
        $limit = ini_get('pcre.backtrack_limit');
        ini_set('pcre.jit', '0');
        ini_set('pcre.backtrack_limit', '1');
        try {
            $invalid = variables::find_invalid($text, $all);
        } finally {
            ini_set('pcre.jit', $jit);
            ini_set('pcre.backtrack_limit', $limit);
        }

        $this->assertSame([variables::UNREADABLE], $invalid);
    }

    /**
     * An issue in a course keeps the course dates of the day it was issued.
     */
    public function test_course_dates_are_copied_at_issue(): void {
        global $DB;
        $start = make_timestamp(2026, 3, 2);
        $end = make_timestamp(2026, 6, 30);
        $course = $this->getDataGenerator()->create_course(['startdate' => $start, 'enddate' => $end]);
        $user = $this->getDataGenerator()->create_user();
        $template = $this->get_generator()->create_template((object) ['name' => 'Certificate 1']);
        $issue = $this->get_generator()->issue($template, $user, null, [], 'tool_certificate', (int) $course->id);
        $all = variables::get_all();
        $expected = \tool_certificate\element_helper::format_date($start, 'strftimedatefullshort');

        // The course changes after the issue: the certificate keeps the copy.
        $DB->set_field('course', 'startdate', make_timestamp(2027, 1, 1), ['id' => $course->id]);
        $issue = \tool_certificate\template::get_issue_from_code($issue->code);

        $this->assertSame($expected, $all['course:startdate']->resolve($user, $issue, false, 'strftimedatefullshort'));
        $this->assertSame(
            \tool_certificate\element_helper::format_date($end, ''),
            $all['course:enddate']->resolve($user, $issue, false)
        );

        // Control: without the copy (an issue older than it), the course is read as it is now.
        $data = json_decode($issue->data, true);
        unset($data[course_dates::DATA_KEY]);
        $issue->data = json_encode($data);
        $this->assertSame(
            \tool_certificate\element_helper::format_date(make_timestamp(2027, 1, 1), 'strftimedatefullshort'),
            $all['course:startdate']->resolve($user, $issue, false, 'strftimedatefullshort')
        );
    }

    /**
     * An issue outside a course has no course dates; a course without an end date prints none.
     */
    public function test_course_dates_without_course(): void {
        $user = $this->getDataGenerator()->create_user();
        $template = $this->get_generator()->create_template((object) ['name' => 'Certificate 1']);
        $issue = $this->get_generator()->issue($template, $user);
        $course = $this->getDataGenerator()->create_course(['enddate' => 0]);
        $courseissue = $this->get_generator()->issue($template, $user, null, [], 'tool_certificate', (int) $course->id);
        $all = variables::get_all();

        $this->assertArrayNotHasKey(course_dates::DATA_KEY, json_decode($issue->data, true));
        $this->assertSame('', $all['course:startdate']->resolve($user, $issue, false));
        $this->assertSame('', $all['course:enddate']->resolve($user, $courseissue, false));
        $this->assertNotSame('', $all['course:startdate']->resolve($user, $courseissue, false));
    }
}
