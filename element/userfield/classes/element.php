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
    /** @var string[] columns core shows only to whoever holds moodle/site:viewuseridentity */
    private const IDENTITY_COLUMNS = ['email', 'idnumber', 'username', 'institution', 'department', 'phone1', 'phone2',
        'address'];

    /** @var string[] columns every reader of a user's name sees */
    private const NAME_COLUMNS = ['fullname', 'firstname', 'lastname'];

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

        // Combine the two, keeping what the author may see and the field the element already prints.
        $context = $this->get_template()->get_context();
        $stored = (string) $this->get_data();
        $fields = array_filter(
            $userfields + $customfields,
            fn($field): bool => (string) $field === $stored || self::author_can_choose((string) $field, $context),
            ARRAY_FILTER_USE_KEY
        );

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
     * Validates the chosen field: one the author may see, or the one the element already prints.
     *
     * @param array $data the submitted data
     * @param array $files the submitted files
     * @return array field name => error message
     */
    public function validate_form_elements($data, $files) {
        $errors = parent::validate_form_elements($data, $files);
        // A value outside the menu reaches here as no value at all: the select drops what it does not offer.
        $field = (string) ($data['userfield'] ?? '');
        $stored = (string) $this->get_data();
        $allowed = $field !== '' && ($field === $stored || self::author_can_choose($field, $this->get_template()->get_context()));
        if (!$allowed) {
            $errors['userfield'] = get_string('userfieldnotallowed', 'certificateelement_userfield');
        }
        return $errors;
    }

    /**
     * Whether a template author may choose a field to print, in the template's context.
     *
     * A certificate is read by its holder, by whoever issues or manages the template and by anybody verifying its
     * code, so an author chooses only a field core would show them about another user: the name; an identity field
     * the site shows (`showuseridentity`) with moodle/site:viewuseridentity, as
     * {@see \core_user\fields::get_identity_fields()} lists them, or any with moodle/user:viewalldetails; a field the
     * site hides (`hiddenuserfields`) with the capability
     * to see hidden fields; and a custom profile field by its visibility, as {@see \profile_field_base::is_visible()}
     * judges it for somebody else's profile (teachers' and private fields need moodle/user:viewalldetails). What is
     * already printed stays: the rule is for the field newly chosen.
     *
     * @param string $field `fullname`, a column of the user table, or the id of a custom profile field
     * @param \context $context the template's context
     * @return bool
     */
    public static function author_can_choose(string $field, \context $context): bool {
        global $CFG, $DB;

        if (in_array($field, self::NAME_COLUMNS, true)) {
            return true;
        }
        if (is_number($field)) {
            require_once($CFG->dirroot . '/user/profile/lib.php');
            $visible = $DB->get_field('user_info_field', 'visible', ['id' => (int) $field]);
            if ($visible === false) {
                return false;
            }
            return match ((int) $visible) {
                (int) PROFILE_VISIBLE_ALL => true,
                (int) PROFILE_VISIBLE_TEACHERS,
                (int) PROFILE_VISIBLE_PRIVATE => has_capability('moodle/user:viewalldetails', $context),
                default => has_capability('moodle/user:viewalldetails', \context_system::instance()),
            };
        }
        if (!array_key_exists($field, self::get_user_columns())) {
            return false;
        }
        if (in_array($field, self::IDENTITY_COLUMNS, true) && !has_capability('moodle/user:viewalldetails', $context)) {
            $shown = array_map('trim', explode(',', (string) ($CFG->showuseridentity ?? '')));
            if (!in_array($field, $shown, true) || !has_capability('moodle/site:viewuseridentity', $context)) {
                return false;
            }
        }
        $hidden = array_map('trim', explode(',', (string) ($CFG->hiddenuserfields ?? '')));
        if (in_array($field, $hidden, true)) {
            $capability = $context->get_course_context(false)
                ? 'moodle/course:viewhiddenuserfields'
                : 'moodle/user:viewhiddendetails';
            return has_capability($capability, $context);
        }
        return true;
    }

    /**
     * Whether the current user may choose a field in any context where they manage templates.
     *
     * The certificate variables are offered by text, not by template: a field is listed when the author could pick it
     * in the element of some template of theirs.
     *
     * @param string $field `fullname`, a column of the user table, or the id of a custom profile field
     * @return bool
     */
    public static function author_can_choose_somewhere(string $field): bool {
        global $USER;
        // The categories are listed once per user and request: every variable of every paragraph asks.
        $cache = \cache::make_from_params(\cache_store::MODE_REQUEST, 'certificateelement_userfield', 'authorcategories');
        $userid = (int) ($USER->id ?? 0);
        $categoryids = $cache->get($userid);
        if ($categoryids === false) {
            $categoryids = array_keys(\core_course_category::make_categories_list('tool/certificate:manage'));
            $cache->set($userid, $categoryids);
        }
        $contexts = [\context_system::instance()];
        foreach ($categoryids as $categoryid) {
            $contexts[] = \context_coursecat::instance($categoryid);
        }
        foreach ($contexts as $context) {
            if (self::author_can_choose($field, $context)) {
                return true;
            }
        }
        return false;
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
        // The value to display on the PDF, which TCPDF reads as HTML.
        $value = $this->get_user_field_html($user);
        \tool_certificate\element_helper::render_content($pdf, $this, $value);
    }

    /**
     * Returns the value of the element's field as HTML, for the PDF and the editor.
     *
     * A column of the user table holds plain text, escaped here once; a custom profile field's display is HTML
     * already. The certificate variables read the plain value instead ({@see self::get_field_value()}).
     *
     * @param \stdClass $user the user we are rendering this for
     * @return string
     */
    protected function get_user_field_html(\stdClass $user): string {
        $field = (string) $this->get_data();
        $value = self::get_field_value($user, $field);
        return is_number($field) ? $value : \tool_certificate\local\variables::escape($value);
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
        $value = $this->get_user_field_html($USER);
        $value = strlen($value) ? $value : s((string) $this->get_data());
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
