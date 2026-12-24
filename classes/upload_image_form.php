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

/**
 * This file contains the class that handles uploading files.
 *
 * @package    tool_certificate
 * @copyright  2013 Mark Nelson <markn@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_certificate;

defined('MOODLE_INTERNAL') || die('Direct access to this script is forbidden.');

require_once($CFG->libdir . '/formslib.php');

/**
 * Handles uploading files.
 *
 * @package    tool_certificate
 * @copyright  2013 Mark Nelson <markn@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class upload_image_form extends \moodleform {
    /** @var array the filemanager options */
    protected $filemanageroptions = [];

    /**
     * The file manager's options, which the save applies too ({@see certificate::upload_files()}): the draft area is
     * the client's, and the form's limits are the server's.
     *
     * @return array
     */
    public static function get_filemanager_options(): array {
        global $CFG;
        return [
            'maxbytes' => $CFG->maxbytes,
            'subdirs' => 1,
            'accepted_types' => 'web_image',
        ];
    }

    /**
     * Form definition.
     */
    public function definition() {
        $mform = $this->_form;
        $this->filemanageroptions = self::get_filemanager_options();
        $mform->addElement(
            'filemanager',
            'certificateimage',
            get_string('uploadimage', 'tool_certificate'),
            '',
            $this->filemanageroptions
        );

        $this->add_action_buttons();
    }

    /**
     * Refuses a new image the certificates cannot print.
     *
     * @param array $data the submitted data
     * @param array $files the submitted files
     * @return array errors keyed by field
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $unprintable = element_helper::get_unprintable_draft_images(
            (int) $data['certificateimage'],
            (int) \context_system::instance()->id,
            'image',
            0
        );
        if ($unprintable) {
            $errors['certificateimage'] = get_string('imagenotprintable', 'tool_certificate', s(implode(', ', $unprintable)));
        }
        return $errors;
    }

    /**
     * Fill in the current page data for this certificate.
     */
    public function definition_after_data() {
        $mform = $this->_form;

        // Editing existing instance - copy existing files into draft area.
        $draftitemid = file_get_submitted_draft_itemid('certificateimage');
        file_prepare_draft_area(
            $draftitemid,
            \context_system::instance()->id,
            'tool_certificate',
            'image',
            0,
            $this->filemanageroptions
        );
        $element = $mform->getElement('certificateimage');
        $element->setValue($draftitemid);
    }
}
