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
 * This file contains the certificate element program's core interaction API.
 *
 * @package   certificateelement_program
 * @copyright 2018 Daniel Neis Araujo <daniel@moodle.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace certificateelement_program;

use core_customfield\data_controller;
use core_customfield\field_controller;
use tool_certificate\customfield\issue_handler;

/**
 * The certificate element program's core interaction API.
 *
 * @package   certificateelement_program
 * @copyright 2018 Daniel Neis Araujo <daniel@moodle.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class element extends \tool_certificate\element {
    /**
     * This function renders the form elements when adding a certificate element.
     *
     * @param \MoodleQuickForm $mform the edit_form instance
     */
    public function render_form_elements($mform) {
        $handler = issue_handler::create();
        $handler->create_custom_fields_if_not_exist();

        $fields = $handler->get_fields();
        $options = ['' => ''];
        $textareas = [];
        foreach ($fields as $field) {
            if ($handler->can_view($field, 0)) {
                $options[$field->get('shortname')] = $field->get_formatted_name();
                if ($field->get('type') === 'textarea') {
                    $textareas[] = $field->get('shortname');
                }
            }
        }

        $mform->addElement('select', 'display', get_string('fieldoptions', 'certificateelement_program'), $options);
        $mform->addHelpButton('display', 'fieldoptions', 'certificateelement_program');
        $mform->addRule('display', null, 'required');

        parent::render_form_elements($mform);

        foreach ($textareas as $key) {
            $mform->hideIf('refpoint', 'display', 'eq', $key);
        }
    }

    /**
     * Handles saving the form elements created by this element.
     * Can be overridden if more functionality is needed.
     *
     * @param \stdClass $data the form data or partial data to be updated (i.e. name, posx, etc.)
     */
    public function save_form_data(\stdClass $data) {
        $data->data = json_encode(['display' => $data->display]);
        $field = issue_handler::create()->find_field_by_shortname($data->display);
        if ($field && $field->get('type') === 'textarea') {
            $data->refpoint = 0;
        }
        parent::save_form_data($data);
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
            $record->display = $dateinfo->display;
        }
        return $record;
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
        global $DB;
        if ($preview) {
            $display = $this->format_preview_data($issue);
        } else {
            $display = $this->format_issue_data($issue);
        }
        \tool_certificate\element_helper::render_content($pdf, $this, $display);
    }

    /**
     * This function selects the field from issue data and formats it to be displayed.
     * @param \stdClass $issue
     * @return string The formated field to be displayed
     */
    public function format_issue_data($issue) {
        $thisdata = json_decode($this->get_data(), true);
        return self::get_issue_value($issue, (string) $thisdata['display']);
    }

    /**
     * Returns the value of one certificate custom field of an issue, as this element prints it.
     *
     * Shared with the certificate variables `field:<shortname>` ({@see hook_callbacks}).
     *
     * @param \stdClass $issue the issue
     * @param string $shortname the field's short name
     * @return string the HTML the field displays, '' when the issue has no value
     */
    public static function get_issue_value(\stdClass $issue, string $shortname): string {
        $customfields = issue_handler::create()->get_instance_data($issue->id, true);
        foreach ($customfields as $data) {
            if ($data->get_field()->get('shortname') === $shortname) {
                return (string) $data->export_value();
            }
        }
        return '';
    }

    /**
     * This function generates dummy data and formats it to be displayed for each field type.
     *
     * A preview may carry an issue that was never saved, whose `data` holds the values its caller
     * already knows (a course certificate activity knows its course): a field named there shows that
     * value, formatted as an issued certificate formats it, and every other field its preview value.
     *
     * @param \stdClass|null $issue the unsaved issue of the preview, or null
     * @return string The formated field to be displayed
     */
    public function format_preview_data($issue = null) {
        $data = json_decode($this->get_data(), true);
        return self::get_preview_value((string) $data['display'], $issue);
    }

    /**
     * Returns the preview value of one certificate custom field, as this element previews it.
     *
     * Shared with the certificate variables `field:<shortname>` ({@see hook_callbacks}), so a preview prints the
     * same value through either. A field the preview's unsaved issue names in its `data` prints that value, as an
     * issued certificate prints it: "0" as 0 and an empty value as nothing, never the field's name.
     *
     * @param string $shortname the field's short name
     * @param \stdClass|null $issue the unsaved issue of the preview, or null
     * @return string the HTML the field displays for the known or preview value, or the short name without one
     */
    public static function get_preview_value(string $shortname, ?\stdClass $issue = null): string {
        if ($field = issue_handler::create()->find_field_by_shortname($shortname)) {
            $known = json_decode($issue->data ?? '', true);
            $isknown = is_array($known) && array_key_exists($shortname, $known);
            $value = $isknown ? (string) $known[$shortname] : $field->get_configdata_property('previewvalue');
            $fielddata = data_controller::create(0, null, $field);
            $fielddata->set($fielddata->datafield(), $value);
            $fielddata->set('id', -1);
            $expvalue = (string) $fielddata->export_value();
            if ($isknown || $expvalue !== '') {
                return $expvalue;
            }
        }
        return $shortname;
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
        return \tool_certificate\element_helper::render_html_content($this, $this->format_preview_data());
    }
}
