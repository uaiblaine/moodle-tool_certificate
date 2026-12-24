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
 * Issue new certificate for users.
 *
 * @package    tool_certificate
 * @copyright  2018 Daniel Neis Araujo <daniel@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_certificate\form;

use context;
use core_form\dynamic_form;
use moodle_url;
use tool_certificate\template;
use tool_certificate\certificate as certificate_manager;

/**
 * Certificate issues form class.
 *
 * @package    tool_certificate
 * @copyright  2018 Daniel Neis Araujo <daniel@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class certificate_issues extends dynamic_form {
    /** @var template */
    protected $template;
    /** @var bool whether the submission carried a list in the users field */
    protected $listposted = false;

    /**
     * Get template
     *
     * A posted id that names no template gives a template with no id, which nobody may issue: this runs before the
     * access check, and a missing-record exception would tell who asks which ids exist.
     *
     * @return template
     */
    protected function get_template(): template {
        global $DB;
        if ($this->template === null) {
            $tid = $this->_ajaxformdata['tid'] ?? 0;
            $tid = is_scalar($tid) ? clean_param($tid, PARAM_INT) : 0;
            if ($tid <= 0 || !$DB->record_exists('tool_certificate_templates', ['id' => $tid])) {
                $tid = 0;
            }
            $this->template = template::instance($tid);
        }
        return $this->template;
    }

    /**
     * Definition of the form with user selector and expiration time to issue certificates.
     */
    public function definition() {
        $mform = $this->_form;
        $mform->setDisableShortforms();

        $mform->addElement('hidden', 'tid');
        $mform->setType('tid', PARAM_INT);

        // A list in place of a user id is taken out of the posted data, which the element would print as an option, and
        // {@see self::validation()} refuses the submission.
        $posted = $this->_ajaxformdata['users'] ?? null;
        if (is_array($posted) && array_filter($posted, 'is_scalar') !== $posted) {
            $this->listposted = true;
            $this->_ajaxformdata['users'] = array_filter($posted, 'is_scalar');
        }

        // Users.
        $options = [
            'ajax' => 'tool_certificate/form-potential-user-selector',
            'multiple' => true,
            'data-itemid' => $this->get_template()->get_id(),
        ];
        $selectstr = get_string('selectuserstoissuecertificatefor', 'tool_certificate');
        $mform->addElement('autocomplete', 'users', $selectstr, [], $options);

        // Expiry date.
        certificate_manager::add_expirydate_to_form($mform);
    }

    /**
     * Returns context where this form is used
     *
     * The system context: validating the template's course would log the caller into it (a teacher whose enrolment
     * lapsed in as a guest), and answer a user outside it differently from one who asks for a template that does not
     * exist. {@see self::check_access_for_dynamic_submission()} decides in the template's own context.
     *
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
        if (!$this->get_template()->can_issue_to_anybody()) {
            throw new \moodle_exception('issuenotallowed', 'tool_certificate');
        }
    }

    /**
     * Refuses a submission that names more users than {@see template::MAX_USERS_PER_ISSUE}, a user the template may
     * not be issued to by hand ({@see template::get_issuable_users_sql()}), or one who holds a certificate of it that is
     * still valid, whom the selector does not offer ({@see template::get_users_without_valid_issue_sql()}).
     *
     * Decided before any certificate is issued. A user id that names nobody gets the answer of a refused one.
     *
     * @param array $data the submitted data
     * @param array $files the submitted files
     * @return array errors keyed by field
     */
    public function validation($data, $files) {
        global $DB;
        $errors = parent::validation($data, $files);

        $posted = $data['users'] ?? [];
        $posted = is_array($posted) ? $posted : [$posted];
        if (count($posted) > template::MAX_USERS_PER_ISSUE) {
            $errors['users'] = get_string('toomanyuserstoissue', 'tool_certificate', template::MAX_USERS_PER_ISSUE);
            return $errors;
        }
        if ($this->listposted) {
            // A list in place of an id names no user either.
            $errors['users'] = get_string('usersnotissuable', 'tool_certificate');
            return $errors;
        }
        $userids = $this->get_posted_users($posted);
        if (!$posted) {
            return $errors;
        }
        if (count(array_unique(array_map('strval', $posted))) !== count($userids)) {
            // A value that does not read as a user id names no user: refused as a user who may not get the certificate.
            $errors['users'] = get_string('usersnotissuable', 'tool_certificate');
            return $errors;
        }
        [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'issueuser');
        [$issuablesql, $issuableparams] = $this->get_template()->get_issuable_users_sql('u');
        $issuable = $DB->count_records_sql(
            "SELECT COUNT(1) FROM {user} u WHERE u.id {$insql} AND {$issuablesql}",
            $inparams + $issuableparams
        );
        if ((int) $issuable !== count($userids)) {
            $errors['users'] = get_string('usersnotissuable', 'tool_certificate');
        } else if (count($this->get_users_without_valid_issue($userids)) !== count($userids)) {
            $errors['users'] = get_string('usersholdvalidcertificate', 'tool_certificate');
        }
        return $errors;
    }

    /**
     * The users, of those given, who hold no certificate of the template that is still valid.
     *
     * @param int[] $userids
     * @return int[]
     */
    protected function get_users_without_valid_issue(array $userids): array {
        global $DB;
        [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'issueuser');
        [$notheldsql, $notheldparams] = $this->get_template()->get_users_without_valid_issue_sql('u');
        return $DB->get_fieldset_sql(
            "SELECT u.id FROM {user} u WHERE u.id {$insql} AND {$notheldsql}",
            $inparams + $notheldparams
        );
    }

    /**
     * The distinct user ids a submission names; a value that does not read as an id is dropped.
     *
     * @param array $posted the values of the users field
     * @return int[]
     */
    protected function get_posted_users(array $posted): array {
        $userids = [];
        foreach ($posted as $value) {
            $userid = clean_param($value, PARAM_INT);
            if ((string) $userid === trim((string) $value) && $userid > 0) {
                $userids[$userid] = $userid;
            }
        }
        return array_values($userids);
    }

    /**
     * Process the form submission, used if form was submitted via AJAX
     *
     * This method can return scalar values or arrays that can be json-encoded, they will be passed to the caller JS.
     * Only a submission {@see self::validation()} accepted gets here. Whether a user holds a valid certificate is asked
     * again under a lock, so two submissions at the same time issue one. A certificate that fails does not stop the ones
     * after it; when any failed, the submission ends in an error that says how many, once the others are issued.
     *
     * @return int number of issues created
     * @throws \moodle_exception issuesfailed when a certificate could not be issued completely
     */
    public function process_dynamic_submission(): int {
        $data = $this->get_data();
        $lockfactory = \core\lock\lock_config::get_lock_factory('tool_certificate_issue');

        $i = 0;
        $failed = 0;
        $expirydate = certificate_manager::calculate_expirydate(
            $data->expirydatetype,
            $data->expirydateabsolute,
            $data->expirydaterelative
        );
        foreach ($this->get_posted_users((array) $data->users) as $userid) {
            if (!$this->get_template()->can_issue($userid)) {
                continue;
            }
            $lock = $lockfactory->get_lock("t{$this->get_template()->get_id()}_u{$userid}", 10);
            if (!$lock) {
                $failed++;
                continue;
            }
            try {
                if (!$this->get_users_without_valid_issue([$userid])) {
                    continue;
                }
                // The lock is released as soon as the row is there, before the PDF is drawn.
                if ($this->get_template()->issue_certificate($userid, $expirydate, [], 'tool_certificate', null, $lock)) {
                    $i++;
                }
            } catch (\Throwable $e) {
                $failed++;
                debugging("The certificate of user {$userid} failed: " . $e->getMessage(), DEBUG_DEVELOPER);
            } finally {
                $lock->release();
            }
        }
        if ($failed) {
            throw new \moodle_exception('issuesfailed', 'tool_certificate', '', (object) ['failed' => $failed, 'issued' => $i]);
        }
        return $i;
    }

    /**
     * Load in existing data as form defaults
     *
     * Can be overridden to retrieve existing values from db by entity id and also
     * to preprocess editor and filemanager elements
     */
    public function set_data_for_dynamic_submission(): void {
        $this->set_data($this->_ajaxformdata);
    }

    /**
     * Returns url to set in $PAGE->set_url() when form is being rendered or submitted via AJAX
     *
     * This is used in the form elements sensitive to the page url, such as Atto autosave in 'editor'
     *
     * @return moodle_url
     */
    protected function get_page_url_for_dynamic_submission(): moodle_url {
        return new moodle_url('/admin/tool/certificate/certificates.php', [
            'templateid' => $this->_ajaxformdata['tid'],
        ]);
    }
}
