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

namespace certificateelement_userfield;

use core_user\fields;

/**
 * The certificate element userfield's core interaction API.
 *
 * @package    certificateelement_userfield
 * @copyright  2013 Mark Nelson <markn@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class element extends \tool_certificate\element {
    /**
     * Returns the columns of the user table this element may print, with their names.
     *
     * @return array column (or `fullname`) => display name
     */
    public static function get_user_columns(): array {
        return [
            'fullname' => fields::get_display_name('fullname'),
            'firstname' => fields::get_display_name('firstname'),
            'lastname' => fields::get_display_name('lastname'),
            'email' => fields::get_display_name('email'),
            'city' => fields::get_display_name('city'),
            'country' => fields::get_display_name('country'),
            'url' => fields::get_display_name('url'),
            'idnumber' => fields::get_display_name('idnumber'),
            'username' => fields::get_display_name('username'),
            'institution' => fields::get_display_name('institution'),
            'department' => fields::get_display_name('department'),
            'phone1' => fields::get_display_name('phone1'),
            'phone2' => fields::get_display_name('phone2'),
            'address' => fields::get_display_name('address'),
        ];
    }

    /**
     * This function renders the form elements when adding a certificate element.
     *
     * @param \MoodleQuickForm $mform the edit_form instance
     */
    public function render_form_elements($mform) {
        // Get the user profile fields.
        $userfields = self::get_user_columns();

        // Get the user custom fields.
        $arrcustomfields = \availability_profile\condition::get_custom_profile_fields();
        $customfields = [];
        foreach ($arrcustomfields as $key => $customfield) {
            $customfields[$customfield->id] = $key;
        }

        // Combine the two.
        $fields = $userfields + $customfields;

        // Create the select box where the user field is selected.
        $mform->addElement('select', 'userfield', get_string('userfield', 'certificateelement_userfield'), $fields);
        $mform->setType('userfield', PARAM_ALPHANUM);
        $mform->addHelpButton('userfield', 'userfield', 'certificateelement_userfield');

        parent::render_form_elements($mform);
    }

    /**
     * Handles saving the form elements created by this element.
     * Can be overridden if more functionality is needed.
     *
     * @param \stdClass $data the form data or partial data to be updated (i.e. name, posx, etc.)
     */
    public function save_form_data(\stdClass $data) {
        $data->data = $data->userfield;
        parent::save_form_data($data);
    }

    /**
     * Returns a field value
     *
     * @param \stdClass $user the user we are rendering this for
     */
    protected function get_user_field_value($user) {
        return self::get_field_value($user, (string) $this->get_data());
    }

    /**
     * Returns the value of one user field, as this element prints it.
     *
     * Shared with the certificate variables of {@see hook_callbacks}, so both print the same value.
     *
     * @param \stdClass $user the user we are rendering this for
     * @param string $field `fullname`, a column of the user table, or the id of a custom profile field
     * @return string the value; a custom profile field's is the HTML it displays
     */
    public static function get_field_value(\stdClass $user, string $field): string {
        global $CFG, $DB;

        if ($field === 'fullname') {
            return fullname($user);
        } else if (is_number($field)) {
            // Must be a custom user profile field.
            if ($record = $DB->get_record('user_info_field', ['id' => $field])) {
                $file = $CFG->dirroot . '/user/profile/field/' . $record->datatype . '/field.class.php';
                if (file_exists($file)) {
                    require_once($CFG->dirroot . '/user/profile/lib.php');
                    require_once($file);
                    $class = "profile_field_{$record->datatype}";
                    /** @var \profile_field_base $pfield */
                    $pfield = new $class($record->id, $user->id);
                    return (string) $pfield->display_data();
                }
            }
        } else if (!empty($user->$field)) {
            // Field in the user table.
            return (string) \core_user::clean_field($user->$field, $field);
        }
        return '';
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
        // The value to display on the PDF.
        $value = $this->get_user_field_value($user);
        \tool_certificate\element_helper::render_content($pdf, $this, $value);
    }

    /**
     * Render the element in html.
     *
     * This function is used to render the element when we are using the
     * drag and drop interface to position it.
     */
    public function render_html() {
        global $USER;

        // The value to display - we always want to show a value here so it can be repositioned.
        $value = $this->get_user_field_value($USER);
        $value = strlen($value) ? $value : $this->get_data();
        return \tool_certificate\element_helper::render_html_content($this, $value);
    }

    /**
     * Prepare data to pass to moodleform::set_data()
     *
     * @return \stdClass|array
     */
    public function prepare_data_for_form() {
        $record = parent::prepare_data_for_form();
        if (!empty($this->get_data())) {
            $record->userfield = $this->get_data();
        }
        return $record;
    }
}
