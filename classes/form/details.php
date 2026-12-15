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
 * Class details
 *
 * @package     tool_certificate
 * @copyright   2019 Marina Glancy
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_certificate\form;

use tool_certificate\permission;
use tool_certificate\template;
use core_form\dynamic_form;

/**
 * Class details
 *
 * @package     tool_certificate
 * @copyright   2019 Marina Glancy
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class details extends dynamic_form {
    /** @var template */
    protected $template;

    /**
     * Template getter
     * @return template
     */
    protected function get_template(): template {
        $id = $this->optional_param('id', 0, PARAM_INT);
        if ($this->template === null) {
            if ($id) {
                // A template that does not exist is refused as one the user does not manage.
                $this->template = template::require_manageable($id);
            } else {
                $this->template = template::instance(0, (object)['contextid' => $this->get_new_template_context()->id]);
            }
        }
        return $this->template;
    }

    /**
     * The context a new template starts in, from the page that opens the form.
     *
     * The page posts it, so it is only a key and the default of the category picker: whether the user may create the
     * template there is decided in {@see self::resolve_target_context()}. Templates are created in the system or a
     * category, the levels {@see permission::can_create()} and the template lists know; the course page opens the form
     * in its course's category, so a template created there is listed on that page.
     *
     * @return \context
     * @throws \moodle_exception When the posted context is not one a template can live in
     */
    protected function get_new_template_context(): \context {
        $contextid = $this->optional_param('contextid', \context_system::instance()->id, PARAM_INT);
        $context = \context::instance_by_id($contextid);
        if ($context instanceof \context_course) {
            $context = $context->get_parent_context();
        }
        if (!in_array($context->contextlevel, [CONTEXT_SYSTEM, CONTEXT_COURSECAT])) {
            throw new \moodle_exception('invalidcontext', 'error');
        }
        return $context;
    }

    /**
     * Returns context where this form is used
     *
     * An existing template is edited in its own context, whatever the request posts.
     *
     * @return \context
     */
    public function get_context_for_dynamic_submission(): \context {
        if ($this->optional_param('id', 0, PARAM_INT)) {
            return $this->get_template()->get_context();
        }
        return $this->get_new_template_context();
    }

    /**
     * The context the submitted template is saved in, refused unless the user manages templates there.
     *
     * A template of the system or of a category changes context only through the category picker, whose list is the
     * server's ({@see self::get_category_options()}); any other template stays where it is, or for a new one where the
     * page that opened the form is. A posted context is never the target.
     *
     * @param \stdClass $data Submitted data
     * @return \context
     * @throws \moodle_exception When the category is not one the picker offers
     * @throws \required_capability_exception When the user does not manage templates in the target context
     */
    protected function resolve_target_context(\stdClass $data): \context {
        $template = $this->get_template();
        $options = $this->get_category_options();
        if ($options) {
            if (!isset($data->categoryid) || !array_key_exists((int) $data->categoryid, $options)) {
                throw new \moodle_exception('invalidcategoryid', 'error');
            }
            $target = get_category_or_system_context((int) $data->categoryid);
        } else if ($template->get_id()) {
            $target = $template->get_context();
        } else {
            $target = $this->get_new_template_context();
        }
        permission::require_can_manage($target);
        return $target;
    }

    /**
     * Form definition
     */
    public function definition() {
        $mform = $this->_form;
        $mform->setDisableShortforms();

        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);

        $mform->addElement('text', 'name', get_string('name', 'tool_certificate'), 'maxlength="255"');
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required');

        if ($categoryoptions = $this->get_category_options()) {
            $mform->addElement('select', 'categoryid', get_string('coursecategory'), $categoryoptions);
            $mform->setType('categoryid', PARAM_INT);
        } else if (!$this->get_template()->get_id()) {
            // Only the form that creates a template carries the page's context, and only as a key (see get_template()).
            $mform->addElement('hidden', 'contextid');
            $mform->setType('contextid', PARAM_INT);
            $mform->setDefault('contextid', $this->get_new_template_context()->id);
        }

        $mform->addElement('advcheckbox', 'shared', get_string('availableincourses', 'tool_certificate'));
        $mform->addHelpButton('shared', 'availableincourses', 'tool_certificate');
        $mform->setDefault('shared', 1);

        if (!$this->get_template()->get_id()) {
            page::add_page_elements($mform);
        } else {
            // Add save button on details page.
            $this->add_action_buttons(false);
        }
    }

    /**
     * Get list of categories where user can manage templates
     *
     * @return array
     */
    protected function get_category_options() {
        $template = $this->get_template();
        if (!in_array($template->get_context()->contextlevel, [CONTEXT_COURSECAT, CONTEXT_SYSTEM])) {
            // Not possible to edit category of a template that is defined on any other level.
            return [];
        }

        $options = \core_course_category::make_categories_list('tool/certificate:manage');
        $systemcontext = \context_system::instance();
        if (has_capability('tool/certificate:manage', $systemcontext)) {
            $options = [0 => get_string('none')] + $options;
        }
        return $options;
    }

    /**
     * Some basic validation.
     *
     * @param array $data
     * @param array $files
     * @return array the errors that were found
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);

        if (\core_text::strlen($data['name']) > 255) {
            $errors['name'] = get_string('nametoolong', 'tool_certificate');
        }
        return $errors;
    }

    /**
     * Check if current user has access to this form.
     */
    public function check_access_for_dynamic_submission(): void {
        if ($this->get_template()->get_id()) {
            $this->get_template()->require_can_manage();
        } else {
            permission::require_can_create();
        }
    }

    /**
     * Process the form submission
     *
     * @return mixed
     */
    public function process_dynamic_submission() {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $data = $this->get_data();

        // Decided before the first write: the target context is the server's, and the user must manage templates there.
        $target = $this->resolve_target_context($data);
        unset($data->categoryid);
        $data->contextid = (int) $target->id;
        if (!$this->get_template()->get_id()) {
            $this->template = template::create($data);
            $this->template->new_page()->save($data);
        } else {
            if ($data->contextid !== (int) $this->template->get_context()->id) {
                // Move template files to the new context if the context has changed.
                $this->template->move_files_to_new_context($data->contextid);
            }
            $this->template->save($data);
        }
        $url = new \moodle_url('/admin/tool/certificate/template.php', ['id' => $this->template->get_id()]);
        return ['id' => $this->template->get_id(), 'url' => $url->out(false)];
    }

    /**
     * Load in existing data as form defaults.
     */
    public function set_data_for_dynamic_submission(): void {
        $template = $this->get_template();
        if ($template->get_id()) {
            $this->set_data([
                'id' => $this->template->get_id(),
                'name' => $this->template->get_name(),
                'shared' => $this->template->get_shared(),
                'categoryid' => $this->template->get_category_id(), ]);
        } else {
            $data = template::instance()->new_page()->to_record();
            unset($data->id, $data->templateid);
            $data->contextid = $this->optional_param('contextid', null, PARAM_INT);
            $data->categoryid = $template->get_category_id();
            $this->set_data($data);
        }
    }

    /**
     * Returns url to set in $PAGE->set_url() when form is being rendered or submitted via AJAX
     *
     * @return \moodle_url
     */
    protected function get_page_url_for_dynamic_submission(): \moodle_url {
        return new \moodle_url('/admin/tool/certificate/template_details.php', [
            'id' => $this->optional_param('id', 0, PARAM_INT),
        ]);
    }
}
