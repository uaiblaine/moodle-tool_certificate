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

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use tool_certificate\template;

/**
 * Names and user fields are escaped once at each sink that prints them: plain where the sink escapes, escaped where
 * it prints HTML.
 *
 * Each name holds `&` and `<`, the only characters on which the two spellings differ.
 *
 * @package    tool_certificate
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[Group('tool_certificate')]
#[CoversClass(verify_certificate_result::class)]
#[CoversClass(mobile::class)]
#[CoversClass(template::class)]
#[CoversClass(\tool_certificate\element::class)]
#[CoversClass(\tool_certificate\form\category_selector::class)]
#[CoversClass(\tool_certificate\reportbuilder\local\systemreports\templates::class)]
#[CoversClass(\certificateelement_userfield\element::class)]
final class name_sinks_test extends \advanced_testcase {
    /** @var string a name as typed */
    private const NAME = 'Q&A < 3';

    /** @var string the name escaped once for HTML */
    private const ESCAPED = 'Q&amp;A &lt; 3';

    /** @var \tool_certificate_generator */
    protected $certgenerator;

    /**
     * Set up.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->certgenerator = self::getDataGenerator()->get_plugin_generator('tool_certificate');
    }

    /**
     * The verification page prints the holder's name and the certificate's name as text.
     */
    public function test_the_verification_table_escapes_the_names(): void {
        global $DB, $PAGE;
        $template = $this->certgenerator->create_template((object) ['name' => self::NAME]);
        $user = self::getDataGenerator()->create_user();
        $issue = $this->certgenerator->issue($template, $user);
        // The name is read from the issue's data, which the components that issue write.
        $data = json_encode(['userfullname' => '<em>Ann</em> & Co']);
        $DB->set_field('tool_certificate_issues', 'data', $data, ['id' => $issue->id]);

        $result = \tool_certificate\certificate::verify($issue->code);
        $html = $PAGE->get_renderer('core')->render(new verify_certificate_results($result));

        $this->assertStringNotContainsString('<em>Ann</em>', $html);
        $this->assertStringContainsString('&lt;em&gt;Ann&lt;/em&gt; &amp; Co', $html);
        $this->assertStringContainsString('>' . self::ESCAPED . '<', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
    }

    /**
     * A template's and an element's inplace editable print the name as HTML once, and their label as text once.
     */
    public function test_the_editable_names_escape_once(): void {
        global $PAGE;
        $this->setAdminUser();
        $template = $this->certgenerator->create_template((object) ['name' => self::NAME]);
        $pageid = $this->certgenerator->create_page($template)->get_id();
        $element = $this->certgenerator->create_element($pageid, 'text', ['name' => self::NAME, 'text' => 'x']);
        $output = $PAGE->get_renderer('core');

        foreach ([$template->get_editable_name(), $element->get_inplace_editable()] as $editable) {
            $html = $output->render($editable);
            $this->assertMatchesRegularExpression('/>\s*' . preg_quote(self::ESCAPED, '/') . '\s*</', $html);
            $this->assertStringNotContainsString(self::NAME, $html);
            $this->assertStringContainsString('data-editlabel="' . s(get_string('newvaluefor', 'form', self::NAME)) . '"', $html);
            $this->assertStringNotContainsString('&amp;amp;', $html);
        }

        // The duplicate form's confirmation, a static text, prints the name as HTML once.
        $form = new \tool_certificate\form\category_selector(null, null, 'post', '', [], true, ['id' => $template->get_id()], true);
        $html = $form->render();
        $this->assertStringContainsString(get_string('duplicatetemplateconfirm', 'tool_certificate', self::ESCAPED), $html);
        $this->assertStringNotContainsString(self::NAME, $html);

        // A select's option, the report's template filter.
        $this->assertSame(self::ESCAPED, template::get_visible_templates_list()[$template->get_id()]);
    }

    /**
     * The templates list prints a template's name as HTML once, in its link and its editable.
     */
    public function test_the_templates_list_escapes_the_name_once(): void {
        global $PAGE;
        $this->setAdminUser();
        $PAGE->set_url('/admin/tool/certificate/manage_templates.php');
        $this->certgenerator->create_template((object) ['name' => self::NAME]);

        $html = (new templates_page((int) SITEID))->export_for_template($PAGE->get_renderer('core'))['content'];
        $this->assertStringContainsString('>' . self::ESCAPED . '</a>', $html);
        $this->assertStringNotContainsString('>' . self::NAME . '<', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
    }

    /**
     * The delete and duplicate links of the templates list carry the name as the page shows it, plain: the script that
     * reads them escapes it once for the dialogue's HTML.
     */
    public function test_the_list_actions_carry_the_formatted_plain_name(): void {
        global $PAGE;
        $this->setAdminUser();
        $PAGE->set_url('/admin/tool/certificate/manage_templates.php');
        filter_set_global_state('multilang', TEXTFILTER_ON);
        filter_set_applies_to_strings('multilang', true);
        $multilang = '<span class="multilang" lang="en">Hello & bye</span><span class="multilang" lang="xx">Other</span>';
        $this->certgenerator->create_template((object) ['name' => $multilang]);
        $this->certgenerator->create_template((object) ['name' => self::NAME]);

        $html = (new templates_page((int) SITEID))->export_for_template($PAGE->get_renderer('core'))['content'];
        preg_match_all('/data-name="([^"]*)"/', $html, $found);
        $names = array_map('htmlspecialchars_decode', $found[1]);
        // Both templates, each by its duplicate and its delete link.
        $this->assertCount(4, $names);
        sort($names);
        $this->assertSame(['Hello & bye', 'Hello & bye', self::NAME, self::NAME], $names);
        $this->assertStringNotContainsString('multilang', implode('', $found[1]));
        $this->assertStringNotContainsString('&amp;amp;', $html);
    }

    /**
     * The user field element prints a column of the user table as text, on the PDF and in the editor.
     */
    public function test_the_user_field_prints_a_column_as_text(): void {
        global $USER;
        $this->setAdminUser();
        $template = $this->certgenerator->create_template((object) ['name' => 'Fields']);
        $pageid = $this->certgenerator->create_page($template)->get_id();
        $institution = $this->certgenerator->create_element($pageid, 'userfield', ['name' => 'I', 'userfield' => 'institution']);
        $fullname = $this->certgenerator->create_element($pageid, 'userfield', ['name' => 'F', 'userfield' => 'fullname']);
        $user = self::getDataGenerator()->create_user(['lastname' => 'Li', 'institution' => 'R&D < 3']);
        // A name as an import that does not clean it would store it.
        $user->firstname = '<b>Bo</b>';

        $written = [];
        $pdf = $this->getMockBuilder(\pdf::class)->onlyMethods(['writeHTMLCell'])->getMock();
        $pdf->method('writeHTMLCell')->willReturnCallback(function () use (&$written) {
            $written[] = func_get_arg(4);
            return 0;
        });
        $institution->render($pdf, false, $user, null);
        $fullname->render($pdf, false, $user, null);
        $this->assertSame(['R&amp;D &lt; 3', '&lt;b&gt;Bo&lt;/b&gt; Li'], $written);

        // The editor shows the author's own fields alike.
        $USER->institution = 'R&D < 3';
        $this->assertStringContainsString('>R&amp;D &lt; 3</div>', $institution->render_html());
    }

    /**
     * The app's page carries no name in its template, which the app reads as Angular; the names reach it as data.
     */
    public function test_the_app_page_carries_no_name_in_its_template(): void {
        $user = self::getDataGenerator()->create_user();
        $name = '{{ 7 * 7 }} ' . self::NAME;
        $template = $this->certgenerator->create_template((object) ['name' => $name]);
        $issue = $this->certgenerator->issue($template, $user);
        $this->setUser($user);

        $result = mobile::mobile_my_certificates_view(['userid' => $user->id]);
        $html = $result['templates'][0]['html'];
        $this->assertStringNotContainsString('7 * 7', $html);
        $this->assertStringContainsString("CONTENT_OTHERDATA.certificates['{$issue->id}'].name", $html);

        // Control: the name, plain, and the file's URL are in the page's data.
        $data = json_decode($result['otherdata']['certificates'], true);
        $this->assertSame($name, $data[$issue->id]['name']);
        $this->assertStringContainsString('code=' . $issue->code, $data[$issue->id]['fileurl']);
    }

    /**
     * The page editor's element list titles each element's edit link with its name as text: a name is never read as
     * part of a template (core's string helper renders what it returns again) nor as the string's JSON argument.
     */
    public function test_the_element_list_titles_the_name_as_text(): void {
        global $PAGE;
        $this->setAdminUser();
        $template = $this->certgenerator->create_template((object) ['name' => 'Layout']);
        $page = $this->certgenerator->create_page($template);
        $name = 'x"}}, {"a {{{icon}}} & {{elementtype}}';
        $element = $this->certgenerator->create_element($page->get_id(), 'text', ['name' => $name, 'text' => 'x']);
        $output = $PAGE->get_renderer('core');

        $html = $output->render_from_template(
            'tool_certificate/edit_layout_page',
            template::instance($template->get_id())->get_pages()[$page->get_id()]->get_exporter()->export($output)
        );
        $this->assertMatchesRegularExpression('/data-action="editelement"[^>]*>/', $html);
        preg_match('/data-action="editelement"[^>]*>/', $html, $link);
        $expected = s(get_string('editelement', 'tool_certificate', $element->get_display_name()));
        $this->assertStringContainsString('title="' . $expected . '"', $link[0]);
        // The page's own edit link, whose number reaches the string the same way.
        $this->assertStringContainsString('title="' . s(get_string('editpage', 'tool_certificate', 1)) . '"', $html);
    }
}
