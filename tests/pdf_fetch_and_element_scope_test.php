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

use core_form\external\dynamic_form as dynamic_form_service;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use tool_certificate\local\variables;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/pdflib.php');

/**
 * What a template author's text, image and element choices may reach.
 *
 * @package    tool_certificate
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[Group('tool_certificate')]
#[CoversClass(element_helper::class)]
#[CoversClass(edit_element_form::class)]
#[CoversClass(variables::class)]
#[CoversClass(\certificateelement_userfield\element::class)]
#[CoversClass(template::class)]
final class pdf_fetch_and_element_scope_test extends \advanced_testcase {
    /** @var \tool_certificate_generator */
    private \tool_certificate_generator $certgenerator;

    /**
     * Set up.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->certgenerator = $this->getDataGenerator()->get_plugin_generator('tool_certificate');
    }

    /**
     * Submits the element form as the template editor's modal does.
     *
     * @param array $args the modal's arguments: the element id, or the page and the element type
     * @param array $fields the form fields
     * @return array the web service's answer
     */
    private function submit_element(array $args, array $fields): array {
        $_POST['sesskey'] = sesskey();
        $formdata = $args + $fields + ['sesskey' => sesskey(), '_qf__tool_certificate_edit_element_form' => 1];
        return dynamic_form_service::execute(edit_element_form::class, http_build_query($formdata, '', '&'));
    }

    /**
     * A PDF that records the HTML written into a cell and the SVG drawn.
     *
     * @param array $written receives each HTML text written
     * @param array $svgs receives each SVG drawn
     * @return \pdf
     */
    private function recording_pdf(array &$written, array &$svgs): \pdf {
        $pdf = $this->getMockBuilder(\pdf::class)->onlyMethods(['writeHTMLCell', 'ImageSVG'])->getMock();
        $pdf->method('writeHTMLCell')->willReturnCallback(function () use (&$written) {
            $written[] = func_get_arg(4);
            return 0;
        });
        $pdf->method('ImageSVG')->willReturnCallback(function ($file) use (&$svgs) {
            $svgs[] = $file;
            return null;
        });
        $pdf->AddPage();
        return $pdf;
    }

    /**
     * The text element writes no image or stylesheet TCPDF would fetch, in any spelling TCPDF reads.
     */
    public function test_a_text_element_writes_nothing_tcpdf_fetches(): void {
        $this->setAdminUser();
        $template = $this->certgenerator->create_template((object) ['name' => 'Fetch']);
        $pageid = $this->certgenerator->create_page($template)->get_id();
        $text = 'Kept <b>bold</b>'
            . '<img src="http://169.254.169.254/latest/meta-data/">'
            . '<IMG SRC="/etc/passwd">'
            . '<img/src="http://internal.invalid/a.png">'
            . '<link rel="stylesheet" type="text/css" href="http://internal.invalid/a.css">'
            . '<LINK type="text/css" href="/etc/hosts">';
        $element = $this->certgenerator->create_element($pageid, 'text', ['text' => $text]);

        $written = [];
        $svgs = [];
        $element->render($this->recording_pdf($written, $svgs), false, $this->getDataGenerator()->create_user(), null);

        $this->assertCount(1, $written);
        $fetched = '/<\s*\/?\s*img|<link|internal\.invalid|169\.254|etc\/(passwd|hosts)/i';
        $this->assertDoesNotMatchRegularExpression($fetched, $written[0]);
        // Control in the same render: the text and its formatting are printed.
        $this->assertStringContainsString('Kept <b>bold</b>', $written[0]);
    }

    /**
     * The helper mirrors TCPDF's own reading: a tag it reads as an image goes, a text that only mentions one stays.
     */
    public function test_without_fetches_reads_tags_as_tcpdf_does(): void {
        $this->assertSame('a b', element_helper::without_fetches('a <img src="x"/>b'));
        $this->assertSame('', element_helper::without_fetches('<img src="x"><link href="y" type="text/css">'));
        // Removing an image or a link cannot join a stylesheet link out of the pieces around it, at any depth.
        $this->assertStringNotContainsString('<link', element_helper::without_fetches('<<img x>link href="y">'));
        $nested = '<l<l<link>ink>ink type="text/css" href="http://internal.invalid/x.css">';
        $this->assertStringNotContainsString('<link', element_helper::without_fetches($nested));
        $this->assertStringNotContainsString('<link', element_helper::without_fetches('<li<li<link>nk>nk type="text/css">'));
        // TCPDF drops a NUL inside a tag after reading it.
        $nul = "<im\0g src=\"http://internal.invalid/a.png\">";
        $this->assertStringNotContainsString('src', element_helper::without_fetches($nul));
        $this->assertSame('&lt;img src="x"&gt; <i>i</i>', element_helper::without_fetches('&lt;img src="x"&gt; <i>i</i>'));
    }

    /**
     * An SVG keeps only the images written into the file as PNG, JPEG or GIF, and one that is not XML is not drawn.
     */
    public function test_an_svg_draws_no_image_tcpdf_would_fetch(): void {
        $png = 'data:image/png;base64,' . base64_encode('png');
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink">'
            . '<image xlink:href="http://169.254.169.254/x.png" width="1" height="1"/>'
            . '<image xlink:href="/etc/passwd" width="1" height="1"/>'
            . '<image href="file:///etc/passwd" width="1" height="1"/>'
            . '<image href="' . $png . '" xlink:href="http://169.254.169.254/both.png" width="1" height="1"/>'
            . '<image xlink:href="data:image/svg+xml;base64,' . base64_encode('<svg/>') . '" width="1" height="1"/>'
            . '<image xlink:href="' . $png . '" width="1" height="1"/>'
            . '<rect width="1" height="1"/></svg>';

        $clean = element_helper::svg_without_fetches($svg);

        $this->assertNotNull($clean);
        $this->assertDoesNotMatchRegularExpression('/169\.254|etc\/passwd|svg\+xml/', $clean);
        // Control: the embedded PNG and the drawing stay.
        $this->assertStringContainsString($png, $clean);
        $this->assertStringContainsString('<rect', $clean);
        $this->assertNull(element_helper::svg_without_fetches('<svg><image xlink:href="http://x"></svg'));
        // TCPDF reads `xlink:href` by its written name: a prefix the file never declares still names the link it fetches.
        $unbound = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10">'
            . '<image href="' . $png . '" xlink:href="http://169.254.169.254/unbound.png"/></svg>';
        $this->assertStringNotContainsString('169.254', (string) element_helper::svg_without_fetches($unbound));
    }

    /**
     * The image element hands TCPDF the cleaned SVG of its stored file, and draws nothing for one it cannot read.
     */
    public function test_the_image_element_draws_the_cleaned_svg(): void {
        $this->setAdminUser();
        $template = $this->certgenerator->create_template((object) ['name' => 'SVG']);
        $pageid = $this->certgenerator->create_page($template)->get_id();
        $element = $this->certgenerator->create_element(
            $pageid,
            'image',
            ['image' => file_get_unused_draft_itemid(), 'width' => 10, 'height' => 10]
        );
        $fs = get_file_storage();
        $record = [
            'contextid' => $template->get_context()->id,
            'component' => 'tool_certificate',
            'filearea' => 'element',
            'itemid' => $element->get_id(),
            'filepath' => '/',
            'filename' => 'logo.svg',
        ];
        $file = $fs->create_file_from_string($record, '<svg xmlns="http://www.w3.org/2000/svg" '
            . 'xmlns:xlink="http://www.w3.org/1999/xlink" width="10" height="10">'
            . '<image xlink:href="http://169.254.169.254/x.png" width="1" height="1"/><rect width="1" height="1"/></svg>');
        $this->assertSame('image/svg+xml', $file->get_mimetype());

        $written = [];
        $svgs = [];
        element_helper::render_image($this->recording_pdf($written, $svgs), $element, $file, [], 10, 10);
        $this->assertCount(1, $svgs);
        $this->assertStringStartsWith('@', $svgs[0]);
        $this->assertStringNotContainsString('169.254', $svgs[0]);
        $this->assertStringContainsString('<rect', $svgs[0]);

        $broken = $fs->create_file_from_string(['filename' => 'broken.svg'] + $record, '<svg><image xlink:href="http://x"');
        $svgs = [];
        element_helper::render_image($this->recording_pdf($written, $svgs), $element, $broken, [], 10, 10);
        $this->assertSame([], $svgs);
    }

    /**
     * The image element keeps the file manager's limit of one file, whatever the draft area holds.
     */
    public function test_the_image_element_saves_one_file_from_the_draft(): void {
        global $USER;
        $this->setAdminUser();
        $template = $this->certgenerator->create_template((object) ['name' => 'Image']);
        $pageid = $this->certgenerator->create_page($template)->get_id();
        $draftid = file_get_unused_draft_itemid();
        $fs = get_file_storage();
        foreach (['a.png', 'b.png', 'c.png'] as $name) {
            $fs->create_file_from_string([
                'contextid' => \context_user::instance($USER->id)->id,
                'component' => 'user',
                'filearea' => 'draft',
                'itemid' => $draftid,
                'filepath' => '/',
                'filename' => $name,
            ], 'image');
        }

        $element = $this->certgenerator->create_element($pageid, 'image', ['image' => $draftid, 'width' => 10]);

        $files = $fs->get_area_files($template->get_context()->id, 'tool_certificate', 'element', $element->get_id(), '', false);
        $this->assertCount(1, $files);
    }

    /**
     * A regeneration reads the issue's data again: a row loaded before an erasure does not write the erased data back.
     */
    public function test_a_regeneration_does_not_write_back_an_old_copy_of_the_issue(): void {
        global $DB;
        $this->setAdminUser();
        $template = $this->certgenerator->create_template((object) ['name' => 'Regenerate']);
        $this->certgenerator->create_page($template);
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Ana', 'lastname' => 'Lima']);
        $this->redirectMessages();
        $issueid = $template->issue_certificate($user->id, null, ['secret' => 'old answer']);
        $stale = $DB->get_record('tool_certificate_issues', ['id' => $issueid]);
        $this->assertStringContainsString('old answer', $stale->data);

        // An erasure runs while a regeneration task holds the row it read before.
        $DB->set_field('tool_certificate_issues', 'data', json_encode(['erased' => true]), ['id' => $issueid]);
        $DB->set_field('tool_certificate_issues', 'expires', 1999999999, ['id' => $issueid]);
        $template->create_issue_file($stale, true);

        $data = json_decode($DB->get_field('tool_certificate_issues', 'data', ['id' => $issueid]), true);
        $this->assertArrayNotHasKey('secret', $data);
        $this->assertTrue($data['erased']);
        $this->assertSame(1999999999, (int) $DB->get_field('tool_certificate_issues', 'expires', ['id' => $issueid]));
        // Control: the regeneration still wrote what it is for, the holder's current name.
        $this->assertSame('Ana Lima', $data['userfullname']);
    }

    /**
     * An element type the administrator disabled cannot be added through the element form.
     */
    public function test_a_disabled_element_type_cannot_be_added(): void {
        global $DB;
        $this->setAdminUser();
        $template = $this->certgenerator->create_template((object) ['name' => 'Disabled']);
        $pageid = $this->certgenerator->create_page($template)->get_id();
        $args = ['pageid' => $pageid, 'element' => 'text'];
        $fields = ['name' => 'T', 'text' => 'Hello', 'font' => 'freesans', 'fontsize' => 12, 'colour' => '#000000',
            'posx' => 0, 'posy' => 0, 'width' => 0, 'refpoint' => 0];
        set_config('disabled', 1, 'certificateelement_text');

        try {
            $this->submit_element($args, $fields);
            $this->fail('A disabled element type was added');
        } catch (\moodle_exception $e) {
            $this->assertSame('elementtypenotavailable', $e->errorcode);
        }
        $this->assertSame(0, $DB->count_records('tool_certificate_elements', ['pageid' => $pageid]));

        // Control: the same submission with the type enabled again.
        set_config('disabled', 0, 'certificateelement_text');
        $result = $this->submit_element($args, $fields);
        $this->assertTrue($result['submitted']);
        $this->assertSame(1, $DB->count_records('tool_certificate_elements', ['pageid' => $pageid]));
    }

    /**
     * A disabled element type declares no variable, though core still calls its hook callback.
     */
    public function test_a_disabled_element_type_declares_no_variable(): void {
        $this->setAdminUser();
        $this->assertArrayHasKey('user:fullname', variables::get_all());

        set_config('disabled', 1, 'certificateelement_userfield');

        $this->assertArrayNotHasKey('user:fullname', variables::get_all());
    }

    /**
     * An author who may not see other users' identity or hidden profile fields cannot choose one to print.
     */
    public function test_an_author_chooses_only_fields_they_may_see(): void {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/user/profile/lib.php');
        $category = $this->getDataGenerator()->create_category();
        $catcontext = \context_coursecat::instance($category->id);
        $template = $this->certgenerator->create_template((object) ['name' => 'Fields', 'categoryid' => $category->id]);
        $pageid = $this->certgenerator->create_page($template)->get_id();
        $hidden = $this->getDataGenerator()->create_custom_profile_field(['datatype' => 'text', 'shortname' => 'secret',
            'name' => 'Secret', 'visible' => PROFILE_VISIBLE_NONE]);
        $public = $this->getDataGenerator()->create_custom_profile_field(['datatype' => 'text', 'shortname' => 'motto',
            'name' => 'Motto', 'visible' => PROFILE_VISIBLE_ALL]);
        // The element lists custom fields through availability_profile, which keeps them for the request.
        \availability_profile\condition::wipe_static_cache();
        $this->setAdminUser();
        $kept = $this->certgenerator->create_element($pageid, 'userfield', ['name' => 'Kept', 'userfield' => 'email']);

        // An author who manages templates in the category and holds nothing about users.
        $roleid = create_role('Template author', 'templateauthor', '');
        assign_capability('tool/certificate:manage', CAP_ALLOW, $roleid, $catcontext->id);
        $author = $this->getDataGenerator()->create_user();
        role_assign($roleid, $author->id, $catcontext->id);
        $this->setUser($author);
        // The convenient fact: the author manages this template.
        $this->assertTrue($template->can_manage());
        $this->assertFalse(has_capability('moodle/site:viewuseridentity', $catcontext));

        $args = ['pageid' => $pageid, 'element' => 'userfield'];
        // The menu the author is shown offers neither field.
        $menu = (new edit_element_form(null, null, 'post', '', [], true, $args, true))->render();
        $this->assertStringNotContainsString('value="email"', $menu);
        $this->assertStringNotContainsString('value="' . $hidden->id . '"', $menu);
        $this->assertStringContainsString('value="' . $public->id . '"', $menu);
        $fields = ['name' => 'U', 'font' => 'freesans', 'fontsize' => 12, 'colour' => '#000000', 'posx' => 0, 'posy' => 0,
            'width' => 0, 'refpoint' => 0];
        $before = $DB->count_records('tool_certificate_elements', ['pageid' => $pageid]);
        foreach (['email', 'idnumber', (string) $hidden->id] as $field) {
            $result = $this->submit_element($args, $fields + ['userfield' => $field]);
            $this->assertFalse($result['submitted'], 'Field ' . $field);
            $this->assertSame($before, $DB->count_records('tool_certificate_elements', ['pageid' => $pageid]));
        }
        $this->assertFalse(variables::get_all()['user:email']->is_listed());
        $this->assertFalse(variables::get_all()['user:profile_secret']->is_listed());

        // An author who may see the site's identity fields chooses those, and no other identity column.
        assign_capability('moodle/site:viewuseridentity', CAP_ALLOW, $roleid, $catcontext->id);
        accesslib_clear_all_caches_for_unit_testing();
        $this->assertSame('email', $CFG->showuseridentity);
        $this->assertTrue(\certificateelement_userfield\element::author_can_choose('email', $catcontext));
        $this->assertFalse(\certificateelement_userfield\element::author_can_choose('idnumber', $catcontext));
        unassign_capability('moodle/site:viewuseridentity', $roleid, $catcontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Controls: the name and a field everybody sees are saved, and so is the field an element already prints.
        foreach (['fullname', (string) $public->id] as $field) {
            $this->assertTrue($this->submit_element($args, $fields + ['userfield' => $field])['submitted'], 'Field ' . $field);
        }
        $this->assertSame($before + 2, $DB->count_records('tool_certificate_elements', ['pageid' => $pageid]));
        $rename = $this->submit_element(['id' => $kept->get_id()], ['name' => 'Renamed', 'userfield' => 'email'] + $fields);
        $this->assertTrue($rename['submitted']);
        $this->assertTrue(variables::get_all()['user:fullname']->is_listed());

        // And an administrator may choose every field.
        $this->setAdminUser();
        $this->assertTrue(variables::get_all()['user:email']->is_listed());
        $this->assertTrue(variables::get_all()['user:profile_secret']->is_listed());
    }
}
