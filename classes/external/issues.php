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

namespace tool_certificate\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_value;
use core_external\external_multiple_structure;
use core_external\external_single_structure;

/**
 * Class issues
 *
 * @package     tool_certificate
 * @copyright   2018 Daniel Neis
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class issues extends external_api {
    /**
     * Returns the delete_issue() parameters.
     *
     * @return external_function_parameters
     */
    public static function revoke_issue_parameters() {
        return new external_function_parameters(
            [
                'id' => new external_value(PARAM_INT, 'The issue id'),
            ]
        );
    }

    /**
     * Handles deleting a certificate issue.
     *
     * @param int $issueid The issue id.
     */
    public static function revoke_issue($issueid) {
        $params = self::validate_parameters(self::revoke_issue_parameters(), ['id' => $issueid]);
        // The system context: validating the issue's course would run require_login() on it, which lets a teacher
        // whose enrolment lapsed in as a guest. The plugin's own rule decides, in the issue's context.
        self::validate_context(\context_system::instance());

        $issue = self::get_issue_allowed((int) $params['id']);
        $template = \tool_certificate\template::instance($issue->templateid);
        if (!$template->can_revoke((int) $issue->userid, $template->get_issue_context($issue))) {
            throw self::issue_not_allowed();
        }

        // Delete the issue.
        $template->revoke_issue($issue->id);
    }

    /**
     * Loads the issue a service was asked about.
     *
     * @param int $issueid the posted issue id
     * @return \stdClass the row of tool_certificate_issues
     * @throws \required_capability_exception the answer of a refused issue when there is no such issue, so the
     *     services tell nobody which ids exist
     */
    protected static function get_issue_allowed(int $issueid): \stdClass {
        global $DB;
        $issue = $issueid > 0 ? $DB->get_record('tool_certificate_issues', ['id' => $issueid]) : false;
        if (!$issue) {
            throw self::issue_not_allowed();
        }
        return $issue;
    }

    /**
     * The one answer for an issue the caller may not change and for an issue that does not exist.
     *
     * In the system context, so the answer's link names no course of the issue.
     *
     * @return \required_capability_exception
     */
    protected static function issue_not_allowed(): \required_capability_exception {
        return new \required_capability_exception(\context_system::instance(), 'tool/certificate:issue', 'nopermissions', 'error');
    }

    /**
     * Returns the revoke_issue result value.
     *
     * @return null
     */
    public static function revoke_issue_returns() {
        return null;
    }

    /**
     * Returns the regenerate_issue_file() parameters.
     *
     * @return external_function_parameters
     */
    public static function regenerate_issue_file_parameters() {
        return new external_function_parameters(
            [
                'id' => new external_value(PARAM_INT, 'The issue id'),
            ]
        );
    }

    /**
     * Handles regenerating a certificate issue file.
     *
     * @param int $issueid The issue id.
     */
    public static function regenerate_issue_file($issueid) {
        $params = self::validate_parameters(self::regenerate_issue_file_parameters(), ['id' => $issueid]);
        // The system context, as in revoke_issue(): the plugin's own rule decides, in the issue's context.
        self::validate_context(\context_system::instance());

        $issue = self::get_issue_allowed((int) $params['id']);
        if (!\tool_certificate\template::can_regenerate_issue($issue)) {
            throw self::issue_not_allowed();
        }

        // Regenerate the issue file.
        \tool_certificate\template::instance($issue->templateid)->create_issue_file($issue, true);
    }

    /**
     * Returns the regenerate_issue_file result value.
     *
     * @return null
     */
    public static function regenerate_issue_file_returns() {
        return null;
    }

    /** @var int the most users one selector request returns: the form's selector asks for one more than it lists */
    public const MAX_POTENTIAL_USERS = 101;

    /** @var int the most characters of a search the selector reads */
    public const MAX_SEARCH_LENGTH = 100;

    /**
     * Parameters for the users selector WS.
     * @return external_function_parameters
     */
    public static function potential_users_selector_parameters(): external_function_parameters {
        return new external_function_parameters([
            'search' => new external_value(PARAM_NOTAGS, 'Search string', VALUE_REQUIRED),
            'itemid' => new external_value(PARAM_INT, 'Item id', VALUE_REQUIRED),
            'limitfrom' => new external_value(PARAM_INT, 'The number to start getting the users from', VALUE_DEFAULT, 0),
            'limitnum' => new external_value(
                PARAM_INT,
                'The number of users to get, at most ' . self::MAX_POTENTIAL_USERS . '; 0 means that many',
                VALUE_DEFAULT,
                0
            ),
        ]);
    }

    /**
     * The users the issue form's selector offers: the template's candidates ({@see template::get_issuable_users_sql()})
     * who hold no certificate of it that is still valid.
     *
     * Names and identity fields are shown as the template's context allows, and a request returns at most
     * {@see self::MAX_POTENTIAL_USERS} users, whatever limit it asks.
     *
     * @param string $search
     * @param int $itemid the template id
     * @param int $limitfrom Amount of records to skip.
     * @param int $limitnum Amount of records to fetch.
     * @return array
     * @throws \required_capability_exception when the user may not issue the template, and alike when there is no such
     *     template, so the service tells nobody which ids exist
     */
    public static function potential_users_selector(
        string $search,
        int $itemid,
        int $limitfrom = 0,
        int $limitnum = 0
    ): array {
        global $DB;

        $params = self::validate_parameters(
            self::potential_users_selector_parameters(),
            ['search' => $search, 'itemid' => $itemid, 'limitfrom' => $limitfrom, 'limitnum' => $limitnum]
        );
        $search = \core_text::substr(trim($params['search']), 0, self::MAX_SEARCH_LENGTH);
        $itemid = (int) $params['itemid'];
        $limitfrom = max(0, (int) $params['limitfrom']);
        $limitnum = (int) $params['limitnum'];
        $limitnum = ($limitnum > 0 && $limitnum < self::MAX_POTENTIAL_USERS) ? $limitnum : self::MAX_POTENTIAL_USERS;

        // The system context, as the other services of the plugin: validating a course template's context would run
        // require_login() on the course, which lets a teacher whose enrolment lapsed in as a guest.
        self::validate_context(\context_system::instance());

        if ($itemid <= 0 || !$DB->record_exists('tool_certificate_templates', ['id' => $itemid])) {
            throw self::issue_not_allowed();
        }
        $template = \tool_certificate\template::instance($itemid);
        if (!$template->can_issue_to_anybody()) {
            throw self::issue_not_allowed();
        }
        $context = $template->get_context();

        [$issuablesql, $issuableparams] = $template->get_issuable_users_sql('u');
        $join = ' LEFT JOIN {tool_certificate_issues} ci ON u.id = ci.userid AND ci.templateid = :templateid';
        $where = $issuablesql . ' AND (ci.id IS NULL OR (ci.expires > 0 AND ci.expires < :now))';
        $params = $issuableparams;
        $params['templateid'] = $itemid;
        $params['now'] = \core\di::get(\core\clock::class)->time();

        $fields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        // Custom user profile fields are not supported (MDL-70456). The identity fields the template's context shows.
        $extrasearchfields = \core_user\fields::get_identity_fields($context, false);

        if (in_array('email', $extrasearchfields)) {
            $fields .= ', u.email';
        } else {
            $fields .= ', null AS email';
        }

        [$wheresql, $whereparams] = users_search_sql($search, 'u', USER_SEARCH_CONTAINS, $extrasearchfields);
        $query = "SELECT u.id, $fields
            FROM {user} u $join
            WHERE ($where) AND $wheresql";
        $params += $whereparams;

        [$sortsql, $sortparams] = users_order_by_sql('u', $search, $context);
        $query .= " ORDER BY {$sortsql}";
        $params += $sortparams;

        $result = $DB->get_records_sql($query, $params, $limitfrom, $limitnum);
        $viewfullnames = has_capability('moodle/site:viewfullnames', $context);
        if ($result) {
            $result = array_map(function ($record) use ($viewfullnames) {
                return (object)['id' => $record->id, 'fullname' => fullname($record, $viewfullnames), 'email' => $record->email];
            }, $result);
        }
        return $result;
    }

    /**
     * Return for User selector.
     * @return external_multiple_structure
     */
    public static function potential_users_selector_returns(): external_multiple_structure {
        return new external_multiple_structure(new external_single_structure([
            'id' => new external_value(
                \core_user::get_property_type('id'),
                'ID of the user'
            ),
            'fullname' => new external_value(
                \core_user::get_property_type('firstname'),
                'The fullname of the user'
            ),
            'email' => new external_value(
                \core_user::get_property_type('email'),
                'An email address',
                VALUE_OPTIONAL
            ),
        ]));
    }
}
