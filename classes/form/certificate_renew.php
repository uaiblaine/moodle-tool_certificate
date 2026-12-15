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

namespace tool_certificate\form;

use context;
use core_form\dynamic_form;
use moodle_url;
use tool_certificate\task\regenerate_certificates;
use tool_certificate\template;

/**
 * Certificate renew form class.
 *
 * @package   tool_certificate
 * @copyright 2025 Moodle Pty Ltd <support@moodle.com>
 * @author    2025 Tasio Bertomeu Gomez <tasio.bertomeu@moodle.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class certificate_renew extends dynamic_form {
    /** @var string Regenerate every issue of a template */
    const ACTION_ALL = 'regenerateall';
    /** @var string Regenerate the issues selected in a list */
    const ACTION_SELECTED = 'regenerateselectedusers';
    /** @var string Regenerate one issue */
    const ACTION_SINGLE = 'regeneratesingleuser';
    /**
     * @var int The most issue ids one request may name: a page of the issues report selects far fewer, and each id
     *     costs a check and a regeneration
     */
    const MAX_ISSUES = 1000;

    /** @var \stdClass[]|null The posted issues once loaded, see {@see self::get_posted_issues()} */
    protected $postedissues = null;

    /**
     * Definition of the form to issue certificates.
     */
    public function definition(): void {
        $mform = $this->_form;
        $mform->setDisableShortforms();
        $mform->addElement('hidden', 'actiontype', $this->optional_param('actiontype', '', PARAM_ALPHA));
        $mform->setType('actiontype', PARAM_ALPHA);
        $mform->addElement('hidden', 'templateid', $this->optional_param('templateid', '', PARAM_INT));
        $mform->setType('templateid', PARAM_INT);
        $mform->addElement('hidden', 'issueids', $this->optional_param('issueids', '', PARAM_SEQUENCE));
        $mform->setType('issueids', PARAM_SEQUENCE);
        $mform->addElement('html', $this->get_html());
        $mform->addElement('advcheckbox', 'sendnotification', null, $this->get_checkbox_text());
        $mform->addHelpButton('sendnotification', 'sendnotificationaffectedusers', 'tool_certificate');
    }

    /**
     * Get the appropriate HTML for the modal based on action type.
     *
     * @return string
     */
    private function get_html(): string {
        switch ($this->optional_param('actiontype', '', PARAM_ALPHA)) {
            case 'regenerateall':
                return get_string('regeneratefileconfirmallusers', 'tool_certificate');
            case 'regenerateselectedusers':
                return get_string('regeneratefileconfirmselectedusers', 'tool_certificate');
            case 'regeneratesingleuser':
            default:
                return get_string('regeneratefileconfirmsingleuser', 'tool_certificate');
        }
    }

    /**
     * Get the appropriate text for the send notification checkbox based on action type.
     *
     * @return string
     */
    private function get_checkbox_text(): string {
        $actiontype = $this->optional_param('actiontype', '', PARAM_ALPHA);

        if ($actiontype === 'regenerateall' || $actiontype === 'regenerateselectedusers') {
            return get_string('sendnotificationaffectedusers', 'tool_certificate');
        }

        return get_string('sendnotificationsingleuser', 'tool_certificate');
    }

    /**
     * Returns context where this form is used
     * @return context
     */
    protected function get_context_for_dynamic_submission(): context {
        return \context_system::instance();
    }

    /**
     * Check if current user has access to this form, otherwise throw exception
     *
     * Sometimes permission check may depend on the action and/or id of the entity.
     * If necessary, form data is available in $this->_ajaxformdata or
     * by calling $this->optional_param()
     */
    protected function check_access_for_dynamic_submission(): void {
        global $DB;
        $actiontype = $this->get_action_type();
        if ($actiontype === self::ACTION_ALL) {
            // Every issue of one template: the template's own context decides, and no issue id is read.
            $templateid = $this->optional_param('templateid', 0, PARAM_INT);
            if ($templateid <= 0 || !$DB->record_exists('tool_certificate_templates', ['id' => $templateid])) {
                throw new \moodle_exception('issuenotallowed', 'tool_certificate');
            }
            $template = template::instance($templateid);
            if (!$template->can_issue_to_anybody($template->get_context())) {
                throw new \moodle_exception('issuenotallowed', 'tool_certificate');
            }
            return;
        }

        // Each posted issue is decided by its own template and course; a posted template id is not read for these actions.
        foreach ($this->get_posted_issues() as $issue) {
            if (!template::can_regenerate_issue($issue)) {
                throw new \moodle_exception('issuenotallowed', 'tool_certificate');
            }
        }
    }

    /**
     * The posted action, one of the ACTION_* constants.
     *
     * @return string
     * @throws \moodle_exception For any other value
     */
    protected function get_action_type(): string {
        $actiontype = $this->optional_param('actiontype', '', PARAM_ALPHA);
        if (!in_array($actiontype, [self::ACTION_ALL, self::ACTION_SELECTED, self::ACTION_SINGLE], true)) {
            throw new \moodle_exception('invalidparameter', 'debug');
        }
        return $actiontype;
    }

    /**
     * The issues the request names, every one of them existing, exactly one for the single-user action.
     *
     * @return \stdClass[] Rows of tool_certificate_issues keyed by id
     * @throws \moodle_exception toomanyissues past {@see self::MAX_ISSUES} ids, before any is read; requiredparam
     *     without an id; issuenotallowed when an id names no issue, the answer of an issue the user may not regenerate
     */
    protected function get_posted_issues(): array {
        global $DB;
        if ($this->postedissues === null) {
            $posted = explode(',', $this->optional_param('issueids', '', PARAM_SEQUENCE));
            if (count($posted) > self::MAX_ISSUES) {
                throw new \moodle_exception('toomanyissues', 'tool_certificate', '', self::MAX_ISSUES);
            }
            $issueids = array_values(array_unique(array_filter(array_map('intval', $posted))));
            if (!$issueids || ($this->get_action_type() === self::ACTION_SINGLE && count($issueids) !== 1)) {
                throw new \moodle_exception('requiredparam', 'tool_certificate');
            }
            $issues = $DB->get_records_list('tool_certificate_issues', 'id', $issueids);
            if (count($issues) !== count($issueids)) {
                // Not told apart from a refused issue, so the form says nothing of which ids exist.
                throw new \moodle_exception('issuenotallowed', 'tool_certificate');
            }
            $this->postedissues = $issues;
        }
        return $this->postedissues;
    }

    /**
     * Process the form submission, used if form was submitted via AJAX
     *
     * This method can return scalar values or arrays that can be json-encoded, they will be passed to the caller JS.
     *
     * @return void
     */
    public function process_dynamic_submission(): void {
        $data = $this->get_data();
        $actiontype = $this->get_action_type();

        // Only what check_access_for_dynamic_submission() decided on is acted on: the same issues, or the same template.
        if ($actiontype === self::ACTION_SINGLE) {
            $issues = $this->get_posted_issues();
            $issue = reset($issues);
            $template = template::instance((int)$issue->templateid);
            $template->create_issue_file($issue, true, (bool) $data->sendnotification);
        } else if ($actiontype === self::ACTION_ALL) {
            regenerate_certificates::queue(
                $actiontype,
                $this->optional_param('templateid', 0, PARAM_INT),
                [],
                (bool) $data->sendnotification,
            );
        } else {
            regenerate_certificates::queue(
                $actiontype,
                0,
                array_keys($this->get_posted_issues()),
                (bool) $data->sendnotification,
            );
        }
    }

    /**
     * Load in existing data as form defaults
     *
     * Can be overridden to retrieve existing values from db by entity id and also
     * to preprocess editor and filemanager elements
     */
    public function set_data_for_dynamic_submission(): void {
    }

    /**
     * Returns url to set in $PAGE->set_url() when form is being rendered or submitted via AJAX
     *
     * This is used in the form elements sensitive to the page url, such as Atto autosave in 'editor'
     *
     * @return moodle_url
     */
    protected function get_page_url_for_dynamic_submission(): moodle_url {
        global $DB;

        $path = '/admin/tool/certificate/manage_templates.php';
        $templateid = $this->optional_param('templateid', 0, PARAM_INT);
        if ($this->optional_param('actiontype', '', PARAM_ALPHA) !== 'regenerateall') {
            $path = '/admin/tool/certificate/certificates.php';
            // Read before check_access_for_dynamic_submission(), so a missing issue must not answer differently.
            $issueids = explode(",", $this->optional_param('issueids', '', PARAM_SEQUENCE));
            $issue = $DB->get_record('tool_certificate_issues', ['id' => (int) $issueids[0]], 'templateid');
            $templateid = $issue ? (int) $issue->templateid : 0;
        }

        return new moodle_url($path, ['templateid' => $templateid]);
    }
}
