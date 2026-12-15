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

namespace certificateelement_digitalsignature;

use advanced_testcase;
use tool_certificate_generator;
use core_text;
use core\clock;
use core_form\external\dynamic_form as dynamic_form_service;
use tool_certificate\edit_element_form;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Unit tests for digitalsignature element.
 *
 * @package    certificateelement_digitalsignature
 * @copyright  2018 Daniel Neis Araujo <daniel@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[Group('tool_certificate')]
#[CoversClass(element::class)]
#[CoversClass(edit_element_form::class)]
final class element_test extends advanced_testcase {
    /** @var clock $clock */
    private readonly clock $clock;

    /**
     * Test set up.
     */
    public function setUp(): void {
        parent::setUp();
        $this->clock = $this->mock_clock_with_frozen();
        $this->resetAfterTest();
    }

    /**
     * Get certificate generator
     * @return tool_certificate_generator
     */
    protected function get_generator(): tool_certificate_generator {
        return $this->getDataGenerator()->get_plugin_generator('tool_certificate');
    }

    public function test_render_html_content(): void {
        $certificate1 = $this->get_generator()->create_template((object)['name' => 'Certificate 1']);
        $pageid = $this->get_generator()->create_page($certificate1)->get_id();
        $e = $this->get_generator()->create_element($pageid, 'digitalsignature');
        // A smoke test: rendering must not fail; what is drawn is not checked.
        $this->assertNotEmpty($e->render_html());

        // Generate PDF for preview.
        $filecontents = $this->get_generator()->generate_pdf($certificate1, true);
        $this->assertGreaterThan(30000, core_text::strlen($filecontents, '8bit'));

        // Generate PDF for issue.
        $issue = $this->get_generator()->issue(
            $certificate1,
            $this->getDataGenerator()->create_user(),
            $this->clock->time() + YEARSECS
        );
        $filecontents = $this->get_generator()->generate_pdf($certificate1, false, $issue);
        $this->assertGreaterThan(30000, core_text::strlen($filecontents, '8bit'));
    }

    /** @var string The passphrase of the fixture signature_encrypted.crt, whose private key it encrypts */
    private const PASSPHRASE = 'Fixture passphrase & <test>';

    /**
     * Puts a file in the current user's draft area, as the file manager does.
     *
     * @param string|null $content the file's content, or null for an empty area
     * @param string $filename the file's name
     * @return int the draft item id
     */
    protected function draft_area(?string $content, string $filename = 'signature.crt'): int {
        global $USER;
        $draftid = file_get_unused_draft_itemid();
        if ($content !== null) {
            get_file_storage()->create_file_from_string([
                'contextid' => \context_user::instance($USER->id)->id,
                'component' => 'user',
                'filearea' => 'draft',
                'itemid' => $draftid,
                'filepath' => '/',
                'filename' => $filename,
            ], $content);
        }
        return $draftid;
    }

    /**
     * Submits the element's edit form as the browser does, through core's dynamic form service.
     *
     * @param array $formdata the posted fields
     * @return array the service's answer
     */
    protected function submit_form(array $formdata): array {
        $_POST['sesskey'] = sesskey();
        $formdata += [
            'sesskey' => sesskey(),
            '_qf__tool_certificate_edit_element_form' => 1,
            'name' => 'Signature',
            'image' => $this->draft_area(null),
            'signature' => $this->draft_area(null),
            'signaturename' => 'Registrar',
            'signaturelocation' => '',
            'signaturereason' => '',
            'signaturecontactinfo' => '',
            'width' => 20,
            'height' => 10,
            'posx' => 10,
            'posy' => 10,
        ];
        return dynamic_form_service::execute(edit_element_form::class, http_build_query($formdata, '', '&'));
    }

    /**
     * The element's stored data, as the database holds it.
     *
     * @param int $id the element id
     * @return array
     */
    protected function stored_data(int $id): array {
        global $DB;
        return json_decode((string) $DB->get_field('tool_certificate_elements', 'data', ['id' => $id]), true);
    }

    /**
     * The passphrase is stored encrypted, never sent back to the form, kept when the field is left empty and
     * replaced by a new one; the PDF is signed with it.
     */
    public function test_the_passphrase_is_stored_encrypted_and_never_returned(): void {
        global $DB;
        $this->setAdminUser();
        $template = $this->get_generator()->create_template((object) ['name' => 'Certificate 1']);
        $pageid = $this->get_generator()->create_page($template)->get_id();
        $crt = file_get_contents(__DIR__ . '/fixtures/signature_encrypted.crt');

        $result = $this->submit_form([
            'pageid' => $pageid,
            'element' => 'digitalsignature',
            'signature' => $this->draft_area($crt),
            'signaturepassword' => self::PASSPHRASE,
        ]);
        $this->assertTrue($result['submitted']);
        // The answer to the browser carries no stored data, encrypted or not.
        $this->assertStringNotContainsString('signaturepassword', $result['data']);
        $id = (int) $DB->get_field('tool_certificate_elements', 'id', ['pageid' => $pageid, 'element' => 'digitalsignature']);

        $stored = $this->stored_data($id);
        $this->assertArrayNotHasKey('signaturepassword', $stored);
        $this->assertNotEquals(self::PASSPHRASE, $stored['signaturepasswordencrypted']);
        $this->assertSame(self::PASSPHRASE, \core\encryption::decrypt($stored['signaturepasswordencrypted']));
        $this->assertStringNotContainsString(
            json_encode(self::PASSPHRASE),
            $DB->get_field('tool_certificate_elements', 'data', ['id' => $id])
        );

        // The edit form is filled from the stored data (the control: the name), never with the passphrase.
        $element = \tool_certificate\element::instance($id);
        $this->assertObjectNotHasProperty('signaturepassword', $element->prepare_data_for_form());
        $form = dynamic_form_service::execute(edit_element_form::class, http_build_query(['id' => $id], '', '&'));
        $this->assertStringContainsString('value="Registrar"', $form['html']);
        $this->assertStringNotContainsString('Fixture passphrase', $form['html']);
        $this->assertStringNotContainsString($stored['signaturepasswordencrypted'], $form['html']);

        // The PDF is signed with the decrypted passphrase: the signature holds the signer's certificate.
        preg_match('/-----BEGIN CERTIFICATE-----(.*?)-----END CERTIFICATE-----/s', $crt, $pem);
        $der = base64_decode(preg_replace('/\s+/', '', $pem[1]));
        $pdf = $this->get_generator()->generate_pdf($template, true);
        $this->assertStringContainsString(bin2hex(substr($der, 0, 64)), $pdf);

        // An empty field keeps the stored passphrase.
        $this->submit_form(['id' => $id, 'signaturepassword' => '', 'signaturename' => 'Dean']);
        $kept = $this->stored_data($id);
        $this->assertSame('Dean', $kept['signaturename']);
        $this->assertSame(self::PASSPHRASE, \core\encryption::decrypt($kept['signaturepasswordencrypted']));

        // A new value replaces it.
        $this->submit_form(['id' => $id, 'signaturepassword' => 'Another one']);
        $replaced = $this->stored_data($id);
        $this->assertSame('Another one', \core\encryption::decrypt($replaced['signaturepasswordencrypted']));
        $this->assertSame('Another one', \tool_certificate\element::instance($id)->get_signature_password());
    }

    /**
     * An element saved before the passphrase was encrypted still signs with its plain-text passphrase, and its first
     * save encrypts it.
     */
    public function test_a_legacy_plain_text_passphrase_is_still_read(): void {
        global $DB;
        $this->setAdminUser();
        $template = $this->get_generator()->create_template((object) ['name' => 'Certificate 1']);
        $pageid = $this->get_generator()->create_page($template)->get_id();
        $element = $this->get_generator()->create_element($pageid, 'digitalsignature');
        $DB->set_field('tool_certificate_elements', 'data', json_encode([
            'signaturename' => 'Registrar',
            'signaturepassword' => self::PASSPHRASE,
            'width' => 20,
            'height' => 10,
        ]), ['id' => $element->get_id()]);

        $legacy = \tool_certificate\element::instance($element->get_id());
        $this->assertSame(self::PASSPHRASE, $legacy->get_signature_password());
        $this->assertObjectNotHasProperty('signaturepassword', $legacy->prepare_data_for_form());

        // Saved with the field left empty, the legacy passphrase is kept, now encrypted.
        $this->submit_form(['id' => $element->get_id(), 'signaturepassword' => '']);
        $stored = $this->stored_data($element->get_id());
        $this->assertArrayNotHasKey('signaturepassword', $stored);
        $this->assertSame(self::PASSPHRASE, \core\encryption::decrypt($stored['signaturepasswordencrypted']));
    }

    /**
     * A passphrase the site's key cannot decrypt (a node whose secret directory differs, a database restored without
     * its data directory) leaves the PDF unsigned, with the image drawn and a debugging message, and fails nothing.
     */
    public function test_an_undecryptable_passphrase_leaves_the_pdf_unsigned(): void {
        global $DB;
        $this->setAdminUser();
        $template = $this->get_generator()->create_template((object) ['name' => 'Certificate 1']);
        $pageid = $this->get_generator()->create_page($template)->get_id();
        $crt = file_get_contents(__DIR__ . '/fixtures/signature_encrypted.crt');
        $this->submit_form([
            'pageid' => $pageid,
            'element' => 'digitalsignature',
            'signature' => $this->draft_area($crt),
            'signaturepassword' => self::PASSPHRASE,
        ]);
        $id = (int) $DB->get_field('tool_certificate_elements', 'id', ['pageid' => $pageid, 'element' => 'digitalsignature']);
        preg_match('/-----BEGIN CERTIFICATE-----(.*?)-----END CERTIFICATE-----/s', $crt, $pem);
        $signer = bin2hex(substr(base64_decode(preg_replace('/\s+/', '', $pem[1])), 0, 64));

        // Control: with the key that encrypted it, the PDF carries the signer's certificate.
        $this->assertStringContainsString($signer, $this->get_generator()->generate_pdf($template, true));
        $this->assertDebuggingNotCalled();

        // The stored value no longer decrypts.
        $stored = $this->stored_data($id);
        $stored['signaturepasswordencrypted'] = substr($stored['signaturepasswordencrypted'], 0, -8) . 'AAAAAAAA';
        $DB->set_field('tool_certificate_elements', 'data', json_encode($stored), ['id' => $id]);
        $element = \tool_certificate\element::instance($id);
        try {
            $element->get_signature_password();
            $this->fail('The corrupted passphrase was decrypted');
        } catch (\moodle_exception $e) {
            $this->assertSame('encryption_decryptfailed', $e->errorcode);
        }

        $pdf = $this->get_generator()->generate_pdf($template, true);
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertStringNotContainsString($signer, $pdf);
        $this->assertDebuggingCalled();
        $this->assertSame($stored, $this->stored_data($id));
    }

    /**
     * The editor's export of the element, which feeds the template page, carries no stored data: the encrypted
     * passphrase has no reader there.
     */
    public function test_the_editor_export_carries_no_stored_data(): void {
        global $DB, $PAGE;
        $this->setAdminUser();
        $template = $this->get_generator()->create_template((object) ['name' => 'Certificate 1']);
        $pageid = $this->get_generator()->create_page($template)->get_id();
        $this->submit_form([
            'pageid' => $pageid,
            'element' => 'digitalsignature',
            'signaturepassword' => self::PASSPHRASE,
        ]);
        $id = (int) $DB->get_field('tool_certificate_elements', 'id', ['pageid' => $pageid, 'element' => 'digitalsignature']);
        $blob = $this->stored_data($id)['signaturepasswordencrypted'];

        // The control: the blob is stored, and the export still carries what the editor draws.
        $this->assertNotEmpty($blob);
        $exported = \tool_certificate\element::instance($id)->get_exporter()->export($PAGE->get_renderer('core'));
        $this->assertSame($id, (int) $exported->id);
        $this->assertSame('Signature', $exported->name);
        $this->assertNotEmpty($exported->elementtype);
        $this->assertSame('', $exported->data);
        $this->assertStringNotContainsString($blob, json_encode($exported));
    }

    /**
     * A duplicated template keeps the encrypted passphrase, which still decrypts.
     */
    public function test_a_duplicate_keeps_the_encrypted_passphrase(): void {
        $this->setAdminUser();
        $template = $this->get_generator()->create_template((object) ['name' => 'Certificate 1']);
        $pageid = $this->get_generator()->create_page($template)->get_id();
        $this->submit_form([
            'pageid' => $pageid,
            'element' => 'digitalsignature',
            'signaturepassword' => self::PASSPHRASE,
        ]);

        // Read again: the template remembers the pages it had when created, none.
        $copy = \tool_certificate\template::instance($template->get_id())->duplicate();
        $elements = [];
        foreach ($copy->get_pages() as $page) {
            $elements = array_merge($elements, array_values($page->get_elements()));
        }
        $this->assertCount(1, $elements);
        $this->assertArrayNotHasKey('signaturepassword', $this->stored_data($elements[0]->get_id()));
        $this->assertSame(self::PASSPHRASE, $elements[0]->get_signature_password());
    }

    /**
     * The save keeps one image and one signature file, whatever the draft areas hold: the file managers' bounds are
     * the save's too, so a request that skips the form stores no more.
     */
    public function test_the_save_keeps_one_file_per_area(): void {
        global $USER;
        $this->setAdminUser();
        $template = $this->get_generator()->create_template((object) ['name' => 'Certificate 1']);
        $pageid = $this->get_generator()->create_page($template)->get_id();
        $fill = function (string $extension): int {
            global $USER;
            $draftid = $this->draft_area('first', 'a.' . $extension);
            foreach (['b', 'c'] as $name) {
                get_file_storage()->create_file_from_string([
                    'contextid' => \context_user::instance($USER->id)->id,
                    'component' => 'user',
                    'filearea' => 'draft',
                    'itemid' => $draftid,
                    'filepath' => '/',
                    'filename' => $name . '.' . $extension,
                ], $name);
            }
            return $draftid;
        };
        $image = $fill('png');
        $signature = $fill('crt');
        // The precondition: each draft holds three files.
        $usercontextid = \context_user::instance($USER->id)->id;
        $this->assertCount(3, get_file_storage()->get_area_files($usercontextid, 'user', 'draft', $image, 'id', false));
        $this->assertCount(3, get_file_storage()->get_area_files($usercontextid, 'user', 'draft', $signature, 'id', false));

        $element = $this->get_generator()->create_element($pageid, 'digitalsignature', [
            'name' => 'Signature',
            'image' => $image,
            'signature' => $signature,
            'signaturename' => '',
            'signaturelocation' => '',
            'signaturereason' => '',
            'signaturecontactinfo' => '',
            'width' => 20,
            'height' => 10,
            'posx' => 10,
            'posy' => 10,
        ]);

        $contextid = $template->get_context()->id;
        foreach (['element', 'elementaux'] as $area) {
            $stored = get_file_storage()->get_area_files($contextid, 'tool_certificate', $area, $element->get_id(), 'id', false);
            // One file is kept (the control: the save does store), never the three.
            $this->assertCount(1, $stored, $area);
        }
    }

    /**
     * The draft files of the current user that hold a given content.
     *
     * @param string $contenthash the content's hash
     * @return int how many draft files hold it
     */
    protected function drafts_holding(string $contenthash): int {
        global $DB, $USER;
        return $DB->count_records('files', [
            'contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'contenthash' => $contenthash,
        ]);
    }

    /**
     * The element's stored signing certificate.
     *
     * @param int $id the element id
     * @return \stored_file|null
     */
    protected function signing_file(int $id): ?\stored_file {
        return \tool_certificate\element::instance($id)->get_signature_file();
    }

    /**
     * The signing certificate holds a private key: the edit form shows its name, never copies it into the editor's
     * draft area (where draftfile.php would serve it), and an empty file manager keeps it.
     */
    public function test_the_signing_certificate_never_reaches_a_draft_area(): void {
        global $CFG, $DB;
        $this->setAdminUser();
        $template = $this->get_generator()->create_template((object) ['name' => 'Certificate 1']);
        $pageid = $this->get_generator()->create_page($template)->get_id();
        $crt = file_get_contents(__DIR__ . '/fixtures/signature_encrypted.crt');
        $png = file_get_contents($CFG->dirroot . '/lib/tests/fixtures/gd-logo.png');
        $result = $this->submit_form([
            'pageid' => $pageid,
            'element' => 'digitalsignature',
            'image' => $this->draft_area($png, 'seal.png'),
            'signature' => $this->draft_area($crt, 'registrar.crt'),
        ]);
        $this->assertTrue($result['submitted']);
        $id = (int) $DB->get_field('tool_certificate_elements', 'id', ['pageid' => $pageid, 'element' => 'digitalsignature']);
        $stored = $this->signing_file($id);
        $this->assertNotNull($stored);
        $crthash = $stored->get_contenthash();
        $imagehash = \tool_certificate\element::instance($id)->get_file()->get_contenthash();
        // The uploads went through draft areas: clear them, so only the edit form can put the files back there.
        $DB->delete_records('files', ['component' => 'user', 'filearea' => 'draft']);

        // The edit form, opened as the template editor's modal opens it.
        $form = dynamic_form_service::execute(edit_element_form::class, http_build_query(['id' => $id], '', '&'));

        $this->assertSame(0, $this->drafts_holding($crthash));
        // Control in the same form: the element's image is copied into its file manager, as before.
        $this->assertSame(1, $this->drafts_holding($imagehash));
        // The form names the configured file instead.
        $this->assertStringContainsString('registrar.crt', $form['html']);

        // Saved with the signature file manager left empty, the stored certificate stays.
        $this->assertTrue($this->submit_form(['id' => $id, 'signaturename' => 'Dean'])['submitted']);
        $this->assertSame($crthash, $this->signing_file($id)?->get_contenthash());
        $this->assertSame('Dean', $this->stored_data($id)['signaturename']);

        // Control: an uploaded file replaces it, and the removal box removes it.
        $this->submit_form(['id' => $id, 'signature' => $this->draft_area('other', 'other.crt')]);
        $this->assertSame('other.crt', $this->signing_file($id)?->get_filename());
        $this->submit_form(['id' => $id, 'signatureremove' => 1]);
        $this->assertNull($this->signing_file($id));
    }

    /**
     * Removing the signing certificate removes its passphrase from the element's data in the same save; a save that
     * keeps the certificate keeps the passphrase.
     */
    public function test_removing_the_signing_certificate_removes_its_passphrase(): void {
        global $DB;
        $this->setAdminUser();
        $template = $this->get_generator()->create_template((object) ['name' => 'Certificate 1']);
        $pageid = $this->get_generator()->create_page($template)->get_id();
        $crt = file_get_contents(__DIR__ . '/fixtures/signature_encrypted.crt');
        $this->submit_form([
            'pageid' => $pageid,
            'element' => 'digitalsignature',
            'signature' => $this->draft_area($crt),
            'signaturepassword' => self::PASSPHRASE,
        ]);
        $id = (int) $DB->get_field('tool_certificate_elements', 'id', ['pageid' => $pageid, 'element' => 'digitalsignature']);
        $this->assertNotNull($this->signing_file($id));
        $this->assertNotEmpty($this->stored_data($id)['signaturepasswordencrypted']);

        // Control: a save that keeps the certificate keeps the passphrase.
        $this->submit_form(['id' => $id, 'signaturename' => 'Dean']);
        $this->assertNotNull($this->signing_file($id));
        $this->assertSame(self::PASSPHRASE, \core\encryption::decrypt($this->stored_data($id)['signaturepasswordencrypted']));

        // The removal box removes the certificate and the passphrase, whether or not the field was filled in again.
        $this->submit_form(['id' => $id, 'signatureremove' => 1, 'signaturename' => 'Rector']);
        $this->assertNull($this->signing_file($id));
        $stored = $this->stored_data($id);
        $this->assertArrayNotHasKey('signaturepasswordencrypted', $stored);
        $this->assertArrayNotHasKey('signaturepassword', $stored);
        $raw = (string) $DB->get_field('tool_certificate_elements', 'data', ['id' => $id]);
        $this->assertStringNotContainsString('password', $raw);
        // The rest of the save is written: the control that the save ran.
        $this->assertSame('Rector', $stored['signaturename']);
    }

    /**
     * A duplicate copies the signing certificate straight to the copy, never through the duplicator's draft area.
     */
    public function test_a_duplicate_copies_the_signing_certificate_without_a_draft(): void {
        global $DB;
        $this->setAdminUser();
        $template = $this->get_generator()->create_template((object) ['name' => 'Certificate 1']);
        $pageid = $this->get_generator()->create_page($template)->get_id();
        $crt = file_get_contents(__DIR__ . '/fixtures/signature_encrypted.crt');
        $this->submit_form([
            'pageid' => $pageid,
            'element' => 'digitalsignature',
            'signature' => $this->draft_area($crt),
        ]);
        $id = (int) $DB->get_field('tool_certificate_elements', 'id', ['pageid' => $pageid, 'element' => 'digitalsignature']);
        $crthash = $this->signing_file($id)->get_contenthash();
        $DB->delete_records('files', ['component' => 'user', 'filearea' => 'draft']);

        $copy = \tool_certificate\template::instance($template->get_id())->duplicate();

        $this->assertSame(0, $this->drafts_holding($crthash));
        // Control: the copy signs with the same certificate.
        $elements = [];
        foreach ($copy->get_pages() as $page) {
            $elements = array_merge($elements, array_values($page->get_elements()));
        }
        $this->assertCount(1, $elements);
        $this->assertSame($crthash, $this->signing_file($elements[0]->get_id())?->get_contenthash());
    }

    /**
     * The save stores no reference to a file the request names for the signature: the signing certificate is the
     * element's own upload, and nothing reads such a reference.
     */
    public function test_a_named_signature_file_is_not_stored(): void {
        $this->setAdminUser();
        $template = $this->get_generator()->create_template((object) ['name' => 'Certificate 1']);
        $pageid = $this->get_generator()->create_page($template)->get_id();
        $other = $this->get_generator()->create_template((object) ['name' => 'Other']);
        $foreign = get_file_storage()->create_file_from_string([
            'contextid' => $other->get_context()->id,
            'component' => 'tool_certificate',
            'filearea' => 'elementaux',
            'itemid' => 999,
            'filepath' => '/',
            'filename' => 'someone-else.crt',
        ], 'KEY');

        $element = $this->get_generator()->create_element($pageid, 'digitalsignature', [
            'name' => 'Signature',
            'image' => $this->draft_area(null),
            'signature' => $this->draft_area('mine', 'mine.crt'),
            'signaturefileid' => $foreign->get_id(),
            'signaturename' => 'Registrar',
            'signaturelocation' => '',
            'signaturereason' => '',
            'signaturecontactinfo' => '',
            'width' => 20,
            'height' => 10,
        ]);

        $stored = $this->stored_data($element->get_id());
        $this->assertStringNotContainsString('someone-else', json_encode($stored));
        $this->assertArrayNotHasKey('signaturecontextid', $stored);
        // Control: the same save stored the rest, and the element's own upload.
        $this->assertSame('Registrar', $stored['signaturename']);
        $this->assertSame('mine.crt', $this->signing_file($element->get_id())?->get_filename());
    }

    /**
     * Tests that the edit element form can be initiated without any errors
     */
    public function test_edit_element_form(): void {
        $this->setAdminUser();

        preg_match('|^certificateelement_(\w*)\\\\|', get_class($this), $matches);
        $form = $this->get_generator()->create_template_and_edit_element_form($matches[1]);
        $this->assertNotEmpty($form->render());
    }
}
