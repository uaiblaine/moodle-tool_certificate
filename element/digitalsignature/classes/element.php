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

use tool_certificate\element_helper;

/**
 * The certificate element digital signature's core interaction API.
 *
 * @package    certificateelement_digitalsignature
 * @copyright  2017 Mark Nelson <markn@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class element extends \certificateelement_image\element {
    /** @var string The key of the encrypted passphrase in the element's data */
    const PASSWORD_KEY = 'signaturepasswordencrypted';

    /**
     * @var string The key of the passphrase stored in plain text before it was encrypted, read until the upgrade
     *     ({@see tool_certificate_upgrade_encrypt_signature_passwords()}) or the element's next save replaces it
     */
    const LEGACY_PASSWORD_KEY = 'signaturepassword';

    /**
     * @var array The file manager options for the certificate.
     */
    protected $signaturefilemanageroptions = [];

    /**
     * Constructor.
     */
    protected function __construct() {
        global $COURSE;

        $this->signaturefilemanageroptions = [
            'maxbytes' => $COURSE->maxbytes,
            'subdirs' => 0,
            'accepted_types' => ['.crt'],
            'maxfiles' => 1,
        ];

        parent::__construct();
    }

    /**
     * This function renders the form elements when adding a certificate element.
     *
     * @param \MoodleQuickForm $mform the edit_form instance
     */
    public function render_form_elements($mform) {
        $mform->addElement(
            'filemanager',
            'image',
            get_string('uploadimage', 'tool_certificate'),
            '',
            $this->filemanageroptions
        );

        $this->add_printable_image_rule($mform);

        // Ensure that user hasn't uploaded a file and selected a shared image (should be neither or just one).
        if (element_helper::render_shared_image_picker_element($mform)) {
            $mform->addFormRule(function ($data) {
                $draffiles = file_get_draft_area_info($data['image']);
                if ($draffiles['filesize'] && $data['fileid']) {
                    return ['image' => get_string('errormultipleimages', 'certificateelement_digitalsignature')];
                }
                return [];
            });
        }

        element_helper::render_form_element_width($mform, 'certificateelement_digitalsignature');
        element_helper::render_form_element_height($mform, 'certificateelement_digitalsignature');

        // If user isn't uploading a file or selecting a shared image, they must specify height and width.
        $mform->addFormRule(function ($data) {
            $errors = [];
            $draftfiles = file_get_draft_area_info($data['image']);
            $noimage = !$draftfiles['filesize'] && empty($data['fileid']);
            if ($noimage && empty($data['width'])) {
                $errors['width'] = get_string('invalidwidth', 'tool_certificate');
            }
            if ($noimage && empty($data['height'])) {
                $errors['height'] = get_string('invalidheight', 'tool_certificate');
            }
            return $errors;
        });

        // The signing certificate holds a private key: the file manager is only for a replacement, and starts empty
        // (see prepare_data_for_form()); the stored file is named beside it, and kept unless replaced or removed.
        $mform->addElement(
            'filemanager',
            'signature',
            get_string('digitalsignature', 'certificateelement_digitalsignature'),
            '',
            $this->signaturefilemanageroptions
        );
        $stored = $this->get_id() ? $this->get_signature_file() : null;
        if ($stored) {
            $mform->addElement(
                'static',
                'signaturecurrent',
                get_string('signaturecurrent', 'certificateelement_digitalsignature'),
                s($stored->get_filename())
            );
            $mform->addElement(
                'advcheckbox',
                'signatureremove',
                '',
                get_string('signatureremove', 'certificateelement_digitalsignature')
            );
            $mform->setType('signatureremove', PARAM_BOOL);
        }

        $mform->addElement('text', 'signaturename', get_string('signaturename', 'certificateelement_digitalsignature'));
        $mform->setType('signaturename', PARAM_TEXT);
        $mform->setDefault('signaturename', '');

        // Never filled from the stored value (see prepare_data_for_form()): left empty, the save keeps it.
        $mform->addElement(
            'passwordunmask',
            'signaturepassword',
            get_string('signaturepassword', 'certificateelement_digitalsignature')
        );
        $mform->setType('signaturepassword', PARAM_RAW);
        $mform->setDefault('signaturepassword', '');
        $mform->addHelpButton('signaturepassword', 'signaturepassword', 'certificateelement_digitalsignature');

        $mform->addElement('text', 'signaturelocation', get_string('signaturelocation', 'certificateelement_digitalsignature'));
        $mform->setType('signaturelocation', PARAM_TEXT);
        $mform->setDefault('signaturelocation', '');

        $mform->addElement('text', 'signaturereason', get_string('signaturereason', 'certificateelement_digitalsignature'));
        $mform->setType('signaturereason', PARAM_TEXT);
        $mform->setDefault('signaturereason', '');

        $mform->addElement(
            'text',
            'signaturecontactinfo',
            get_string('signaturecontactinfo', 'certificateelement_digitalsignature')
        );
        $mform->setType('signaturecontactinfo', PARAM_TEXT);
        $mform->setDefault('signaturecontactinfo', '');

        element_helper::render_form_element_position($mform);
    }

    /**
     * Render the element in html.
     *
     * This function is used to render the element when we are using the
     * drag and drop interface to position it.
     *
     * @return string the html
     */
    public function render_html() {
        global $OUTPUT;
        $imageinfo = ($this->get_data() ? json_decode($this->get_data(), true) : [])
            + ['width' => 0, 'height' => 0];

        if (!$file = $this->get_file()) {
            // Outline of a box.
            $size = element_helper::calculate_image_size(
                'none',
                ['width' => 140, 'height' => 140],
                (float)$imageinfo['width'],
                (float)$imageinfo['height']
            );
            return \html_writer::div('&nbsp;', 'm-0 p-0', ['style' => 'border: 1px dotted black;',
                'data-width' => $size['width'], 'data-height' => $size['height'], ]);
        } else {
            // Link to the file.
            $url = \moodle_url::make_pluginfile_url(
                $file->get_contextid(),
                $file->get_component(),
                $file->get_filearea(),
                $file->get_itemid(),
                $file->get_filepath(),
                $file->get_filename()
            );
            $fileimageinfo = $file->get_imageinfo();
        }

        return element_helper::render_image_html(
            $url,
            $fileimageinfo,
            (float)$imageinfo['width'],
            (float)$imageinfo['height'],
            $this->get_display_name()
        );
    }

    /**
     * Handles saving the form elements created by this element.
     * Can be overridden if more functionality is needed.
     *
     * @param \stdClass $data the form data
     */
    public function save_form_data(\stdClass $data) {
        // The signing certificate goes when the removal box is ticked and no new one is uploaded; its passphrase goes
        // with it, in this save.
        $signaturedraft = (int) ($data->signature ?? 0);
        $replacing = $signaturedraft && file_get_draft_area_info($signaturedraft)['filecount'];
        $removing = !$replacing && !empty($data->signatureremove);

        $data->data = $this->calculate_additional_data($data, $removing);

        \tool_certificate\element::save_form_data($data);

        // Handle file uploads.
        // The file managers' bounds are the save's too: a request that skips the form stores no more files.
        file_save_draft_area_files(
            $data->image,
            $this->get_template()->get_context()->id,
            'tool_certificate',
            'element',
            $this->get_id(),
            $this->filemanageroptions
        );

        // The form never copies the stored signing certificate into the draft area, so an empty draft keeps it: only
        // an upload replaces it, and only the removal box removes it.
        if ($replacing) {
            file_save_draft_area_files(
                $signaturedraft,
                $this->get_template()->get_context()->id,
                'tool_certificate',
                'elementaux',
                $this->get_id(),
                $this->signaturefilemanageroptions
            );
        } else if ($removing) {
            get_file_storage()->delete_area_files(
                $this->get_template()->get_context()->id,
                'tool_certificate',
                'elementaux',
                $this->get_id()
            );
        }
    }

    /**
     * This will handle how form data will be saved into the data column in the
     * tool_certificate_elements table.
     *
     * @param \stdClass $data the form data
     * @param bool $removing whether the signing certificate is being removed, which takes its passphrase with it
     * @return string the json encoded array
     */
    private function calculate_additional_data($data, bool $removing = false) {
        $arrtostore = [
            'signaturename' => $data->signaturename,
            'signaturelocation' => $data->signaturelocation,
            'signaturereason' => $data->signaturereason,
            'signaturecontactinfo' => $data->signaturecontactinfo,
            'width' => !empty($data->width) ? (int) $data->width : 0,
            'height' => !empty($data->height) ? (int) $data->height : 0,
        ];

        // A shared image only; the signing certificate is the element's own upload, never a file named by id.
        if (!empty($data->fileid) && ($file = element_helper::get_shared_image((int) $data->fileid))) {
            $arrtostore += [
                'contextid' => $file->get_contextid(),
                'filearea' => $file->get_filearea(),
                'itemid' => $file->get_itemid(),
                'filepath' => $file->get_filepath(),
                'filename' => $file->get_filename(),
            ];
        }

        $password = $removing ? '' : $this->get_signature_password_to_store((string) ($data->signaturepassword ?? ''));
        if ($password !== '') {
            $arrtostore[self::PASSWORD_KEY] = $password;
        }

        return json_encode($arrtostore);
    }

    /**
     * The passphrase to store, encrypted: the one posted, else the one stored already.
     *
     * The form never shows the stored passphrase, so an empty field means "keep it". A passphrase stored in plain
     * text before it was encrypted is encrypted now.
     *
     * @param string $posted the passphrase posted, empty when the field was left empty
     * @return string the encrypted passphrase, empty when there is none
     */
    private function get_signature_password_to_store(string $posted): string {
        if ($posted !== '') {
            return \core\encryption::encrypt($posted);
        }
        $stored = $this->get_id() ? json_decode((string) $this->get_data(), true) : null;
        if (!is_array($stored)) {
            return '';
        }
        if (!empty($stored[self::PASSWORD_KEY])) {
            return (string) $stored[self::PASSWORD_KEY];
        }
        $legacy = (string) ($stored[self::LEGACY_PASSWORD_KEY] ?? '');
        return $legacy === '' ? '' : \core\encryption::encrypt($legacy);
    }

    /**
     * The passphrase of the signing certificate's private key, in plain text.
     *
     * Read from its encrypted copy; an element saved before the passphrase was encrypted, and not upgraded since,
     * has it in plain text, which is read as it is. Only the PDF reads it: it never goes to a form or a browser.
     *
     * @return string the passphrase, empty when there is none
     * @throws \moodle_exception encryption_decryptfailed when the site's key cannot decrypt it (a key replaced or lost)
     */
    public function get_signature_password(): string {
        $stored = json_decode((string) $this->get_data(), true);
        if (!is_array($stored)) {
            return '';
        }
        if (!empty($stored[self::PASSWORD_KEY])) {
            return \core\encryption::decrypt((string) $stored[self::PASSWORD_KEY]);
        }
        return (string) ($stored[self::LEGACY_PASSWORD_KEY] ?? '');
    }

    /**
     * Handles rendering the element on the pdf.
     *
     * @param \pdf $pdf the pdf object
     * @param bool $preview true if it is a preview, false otherwise
     * @param \stdClass $user the user we are rendering this for
     * @param \stdClass $issue the issue we are rendering
     */
    public function render($pdf, $preview, $user, $issue) {

        $imageinfo = json_decode($this->get_data() ?? '');

        if ($file = $this->get_file()) {
            element_helper::render_image($pdf, $this, $file, [], $imageinfo->width, $imageinfo->height);
        }

        if ($signaturefile = $this->get_signature_file()) {
            $location = make_request_directory() . '/target.crt';
            $signaturefile->copy_content_to($location);
            $info = [
                'Name' => $imageinfo->signaturename,
                'Location' => $imageinfo->signaturelocation,
                'Reason' => $imageinfo->signaturereason,
                'ContactInfo' => $imageinfo->signaturecontactinfo,
            ];
            try {
                $password = $this->get_signature_password();
            } catch (\moodle_exception $e) {
                // The site's key is missing or is not the one that encrypted the passphrase (a node whose secret
                // directory differs, a database restored without its data directory). The certificate is already
                // issued, so the PDF is drawn unsigned instead of failing; the administrator re-enters the passphrase.
                debugging(
                    'Digital signature element ' . $this->get_id() . ' left unsigned: its passphrase cannot be decrypted ('
                        . $e->errorcode . '). Check that every web node and cron share $CFG->secretdataroot.',
                    DEBUG_NORMAL
                );
                return;
            }
            $pdf->setSignature('file://' . $location, '', $password, '', 2, $info);
            $size = element_helper::calculate_image_size($file, [], $imageinfo->width, $imageinfo->height);
            $pdf->setSignatureAppearance($this->get_posx(), $this->get_posy(), $size['width'], $size['height']);
        }
    }

    /**
     * Prepare data to pass to moodleform::set_data()
     *
     * @return \stdClass|array
     */
    public function prepare_data_for_form() {
        $record = parent::prepare_data_for_form();
        if (!empty($this->get_data())) {
            $dateinfo = json_decode($this->get_data());
            // Never the passphrase: the form leaves it empty, and an empty field keeps the stored one.
            $keys = ['signaturename', 'signaturelocation', 'signaturereason', 'signaturecontactinfo'];
            foreach ($keys as $key) {
                if (isset($dateinfo->$key)) {
                    $record->$key = $dateinfo->$key;
                }
            }
        }

        // Never the signing certificate either: copied into the editor's draft area, draftfile.php would serve its
        // private key. The file manager starts empty and the form names the stored file (render_form_elements()).
        return $record;
    }

    /**
     * Fetch stored file.
     *
     * @return \stored_file|bool stored_file instance if exists, null if not
     */
    public function get_signature_file(): ?\stored_file {
        $fs = get_file_storage();

        $files = $fs->get_area_files(
            $this->get_template()->get_context()->id,
            'tool_certificate',
            'elementaux',
            $this->get_id(),
            '',
            false
        );
        if (count($files)) {
            return reset($files);
        }

        return null;
    }

    /**
     * Can be used as a background
     * @return bool
     */
    public function can_be_used_as_a_background() {
        return false;
    }
}
