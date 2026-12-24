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
 * Certificates-related permissions
 *
 * @package    tool_certificate
 * @copyright  2019 Marina Glancy
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_certificate;

/**
 * Certificates-related permissions
 *
 * @package    tool_certificate
 * @copyright  2019 Marina Glancy
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class permission {
    /**
     * If the current user may manage templates in a context: edit, move, delete, duplicate and preview them.
     *
     * In a course, or below it, the user must also enter the course as staff ({@see self::enters_course()}), as for
     * issuing and reading: the course role that grants the capability outlives a suspended or ended enrolment.
     *
     * @param \context $context
     * @return bool
     */
    public static function can_manage(\context $context): bool {
        return has_capability('tool/certificate:manage', $context) && self::enters_course($context);
    }

    /**
     * Ensures the user has the proper capabilities to manage this template.
     *
     * @param \context $context
     * @throws \required_capability_exception if the user does not have the necessary capabilities (ie. Fred)
     */
    public static function require_can_manage(\context $context) {
        if (!self::can_manage($context)) {
            throw new \required_capability_exception($context, 'tool/certificate:manage', 'nopermission', 'error');
        }
    }

    /**
     * If the current user may issue certificates in a context: issue, regenerate and revoke them, and notify their
     * holders.
     *
     * In a course, or below it, the user must also enter the course as staff ({@see self::enters_course()}): the course
     * role that grants the capability outlives a suspended or ended enrolment.
     *
     * @param \context $context
     * @return bool
     */
    public static function can_issue_to_anybody(\context $context): bool {
        return has_capability('tool/certificate:issue', $context) && self::enters_course($context);
    }

    /**
     * Whether the current user has an active way into the course of a context: the course is visible to them, and
     * they view it without an enrolment (moodle/course:view: a manager, an administrator) or hold an active enrolment
     * in it. A context above every course has no enrolment that could lapse, so it answers yes.
     *
     * Not can_access_course(): for a user without an active enrolment it grants temporary guest access wherever a
     * guest method needs no password, and the role a lapsed enrolment left behind then answers the capability.
     *
     * @param \context $context the context the decision is about
     * @return bool
     */
    public static function enters_course(\context $context): bool {
        $coursecontext = $context->get_course_context(false);
        if (!$coursecontext || (int) $coursecontext->instanceid === (int) SITEID) {
            return true;
        }
        $course = get_course((int) $coursecontext->instanceid);
        if (!$course->visible && !has_capability('moodle/course:viewhiddencourses', $coursecontext)) {
            return false;
        }
        return is_viewing($coursecontext) || is_enrolled($coursecontext, null, '', true);
    }

    /**
     * The course a "Log in as" made from inside a course confines the session to, 0 for any other session.
     *
     * Core confines such a session through has_capability() and require_login() of another course only, so what answers
     * by "the row is the user's own" asks here.
     *
     * @return int the course id
     */
    public static function get_loginas_courseid(): int {
        global $USER;
        if (!\core\session\manager::is_loggedinas() || empty($USER->loginascontext)) {
            return 0;
        }
        $coursecontext = $USER->loginascontext->get_course_context(false);
        return $coursecontext && (int) $coursecontext->instanceid !== (int) SITEID ? (int) $coursecontext->instanceid : 0;
    }

    /**
     * The groups that limit whom the current user reaches in a course, or in one of its activities.
     *
     * @param \context $context a context
     * @param \cm_info|null $cm the activity whose group mode and grouping decide, null for the course's own mode
     * @return int[]|null the ids of the user's own groups, none meaning nobody; null when groups limit nothing: outside a
     *     course, without separate groups, or for a user who accesses all groups
     */
    public static function get_limiting_groups(\context $context, ?\cm_info $cm = null): ?array {
        global $USER;
        $coursecontext = $context->get_course_context(false);
        if (!$coursecontext || (int) $coursecontext->instanceid === (int) SITEID) {
            return null;
        }
        $courseid = (int) $coursecontext->instanceid;
        $groupmode = $cm ? groups_get_activity_groupmode($cm) : get_course($courseid)->groupmode;
        if (
            (int) $groupmode !== SEPARATEGROUPS
                || has_capability('moodle/site:accessallgroups', $cm ? $cm->context : $coursecontext)
        ) {
            return null;
        }
        $groups = groups_get_all_groups($courseid, (int) $USER->id, $cm ? (int) $cm->groupingid : 0, 'g.id');
        return array_map('intval', array_keys($groups));
    }

    /**
     * If groups let the current user reach the holder of an issue: view, regenerate or revoke it.
     *
     * For an issue made in a course by an activity that is still there, that activity's report decides, by its own group
     * mode and grouping (any of them, when several use the template); otherwise the course's group mode does. With
     * separate groups the holder must be, now, in one of the user's groups, as in the report: the certificate of a learner
     * who left the group or the course is left to who accesses all groups.
     *
     * @param template $template the issue's template
     * @param \stdClass $issue a row of tool_certificate_issues
     * @param \context $context the context the issue is decided in ({@see template::get_issue_context()})
     * @return bool
     */
    public static function reaches_issue_holder(template $template, \stdClass $issue, \context $context): bool {
        global $DB;
        $coursecontext = $context->get_course_context(false);
        if (!$coursecontext || (int) $coursecontext->instanceid === (int) SITEID) {
            return true;
        }
        $limits = [];
        if ((int) ($issue->courseid ?? 0) === (int) $coursecontext->instanceid) {
            $cms = get_fast_modinfo((int) $coursecontext->instanceid)->get_instances_of('coursecertificate');
            $templateids = $cms ? $DB->get_records_list('coursecertificate', 'id', array_keys($cms), '', 'id, template') : [];
            foreach ($cms as $instanceid => $cm) {
                if ((int) ($templateids[$instanceid]->template ?? 0) === (int) $template->get_id()) {
                    $limits[] = self::get_limiting_groups($context, $cm);
                }
            }
        }
        foreach ($limits ?: [self::get_limiting_groups($context)] as $groupids) {
            if ($groupids === null) {
                return true;
            }
            if ($groupids) {
                [$insql, $params] = $DB->get_in_or_equal($groupids, SQL_PARAMS_NAMED);
                $params['holderid'] = (int) $issue->userid;
                if ($DB->record_exists_select('groups_members', "userid = :holderid AND groupid {$insql}", $params)) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Checks if current user is hidden by tenancy (belongs to another tenant)
     *
     * @uses \tool_tenant\tenancy::is_user_hidden_by_tenancy()
     *
     * @param int|\stdClass $user
     * @return mixed
     */
    public static function is_user_hidden_by_tenancy($user) {
        return component_class_callback('tool_tenant\\tenancy', 'is_user_hidden_by_tenancy', [$user]);
    }

    /**
     * If current user can verify certificates
     *
     * @return bool
     */
    public static function can_verify(): bool {
        global $CFG;
        // When user is not logged in as guest, we still want to check the capability for the "Guest" role.
        // It should be possible to make this capability available to the guests even when forcelogin is on
        // and "login as guest" is not available.
        if (isloggedin()) {
            return has_capability('tool/certificate:verify', \context_system::instance());
        } else {
            return has_capability('tool/certificate:verify', \context_system::instance(), $CFG->siteguest);
        }
    }

    /**
     * If current user can view the section on admin tree
     *
     * @return bool
     */
    public static function can_view_admin_tree(): bool {
        return self::can_manage_anywhere() || self::get_visible_categories_contexts();
    }

    /**
     * User can manage certificate template on system level or in any course category
     *
     * @return bool
     */
    public static function can_manage_anywhere(): bool {
        return has_capability('tool/certificate:manage', \context_system::instance()) ||
            \core_course_category::make_categories_list('tool/certificate:manage');
    }

    /**
     * User can create certificate template in system context or some course categories
     *
     * @return bool
     */
    public static function can_create(): bool {
        return self::can_manage_anywhere();
    }

    /**
     * User can create certificate template in system context or some course categories
     */
    public static function require_can_create() {
        if (!self::can_create()) {
            throw new \required_capability_exception(
                \context_system::instance(),
                'tool/certificate:manage',
                'nopermission',
                'error'
            );
        }
    }

    /**
     * Get categories/system contexts where templates are present and visible to user
     *
     * "Visible" means that user can either manage them or view or issue certificates on them
     *
     * @param bool $usecache
     * @return array array of context ids (only CONTEXT_COURSECAT or CONTEXT_SYSTEM)
     */
    public static function get_visible_categories_contexts(bool $usecache = true): array {
        global $DB;

        $coursecatcache = \cache::make('core', 'coursecat');
        $key = 'tool_certificate_visiblecat';
        if ($usecache && ($value = $coursecatcache->get($key)) !== false) {
            return json_decode($value, true);
        }
        $ctxsql = \context_helper::get_preload_record_columns_sql('ctx');
        $ctxparams = ['coursecat' => CONTEXT_COURSECAT, 'contextsys' => CONTEXT_SYSTEM];
        $records = $DB->get_records_sql(
            "SELECT DISTINCT ctx.id, $ctxsql FROM {tool_certificate_templates} ct
            JOIN {context} ctx ON (ctx.contextlevel = :coursecat OR ctx.contextlevel = :contextsys) AND ctx.id = ct.contextid",
            $ctxparams
        );
        $ids = [];
        foreach ($records as $record) {
            \context_helper::preload_from_record($record);
            $context = \context::instance_by_id($record->id);
            if (self::can_view_templates_in_context($context)) {
                $ids[] = $record->id;
            }
        }

        $coursecatcache->set($key, json_encode($ids));
        return $ids;
    }

    /**
     * Get templates visible to user
     *
     * "Visible" means that user can either manage, view or issue on template context
     * or every parent context with "shared" property.
     *
     * @param \context $currentcontext
     * @return array
     */
    public static function get_visible_templates(\context $currentcontext): array {
        global $DB;

        if (!self::can_issue_to_anybody($currentcontext)) {
            return [];
        }
        // Get visible category contexts.
        $visiblecatctxs = self::get_visible_categories_contexts(false);
        [$baseinsql, $baseinparams] = $DB->get_in_or_equal($visiblecatctxs, SQL_PARAMS_NAMED, '', true, 0);
        // Get shared parent contexts.
        $parentctxs = $currentcontext->get_parent_context_ids();
        [$parentinsql, $parentinparams] = $DB->get_in_or_equal($parentctxs, SQL_PARAMS_NAMED, '', true, 0);
        // Return templates.
        return $DB->get_records_sql("
            SELECT * FROM {tool_certificate_templates} ct
            WHERE ct.contextid $baseinsql
            OR ct.contextid $parentinsql AND ct.shared = 1
            ", $baseinparams + $parentinparams);
    }

    /**
     * If current user can view the templates in the given context
     *
     * In a course, or below it, only a user who enters the course ({@see self::enters_course()}) does.
     *
     * @param \context $context
     * @return bool
     */
    public static function can_view_templates_in_context(\context $context): bool {
        if ($context instanceof \context_coursecat && !\core_course_category::get($context->instanceid, IGNORE_MISSING)) {
            // Category is not visible.
            return false;
        }
        if (
            $context->contextlevel != CONTEXT_SYSTEM && $context->contextlevel != CONTEXT_COURSECAT
                && $context->contextlevel != CONTEXT_COURSE
        ) {
            return false;
        }
        return has_any_capability(['tool/certificate:issue',
            'tool/certificate:manage',
            'tool/certificate:viewallcertificates', ], $context) && self::enters_course($context);
    }

    /**
     * If current user can view list of certificates
     *
     * In a course, or below it, the capability answers only for a user who enters the course
     * ({@see self::enters_course()}); the holder of the certificates and the organisation's manager are not asked.
     *
     * @param int $userid The id of user which certificates were issued for.
     * @param \context|null $context
     * @return bool
     */
    public static function can_view_list(int $userid, ?\context $context = null): bool {
        global $USER;
        if ($userid == $USER->id) {
            return true;
        }
        if (!$context) {
            $context = \context_system::instance();
        }
        if (
            $context->contextlevel != CONTEXT_SYSTEM && $context->contextlevel != CONTEXT_COURSECAT
                && $context->contextlevel != CONTEXT_COURSE
        ) {
            return false;
        }
        if (class_exists('\\tool_organisation\\organisation')) {
            $user = \tool_organisation\organisation::get_user_with_jobs();
            if ($user && $user->is_manager_over_user($userid)) {
                return true;
            }
        }
        return (has_any_capability(['tool/certificate:viewallcertificates', 'tool/certificate:issue'], $context) &&
                self::enters_course($context) &&
                !self::is_user_hidden_by_tenancy($userid));
    }

    /**
     * Can manage shared images
     * @return bool
     */
    public static function can_manage_images() {
        return has_capability('tool/certificate:image', \context_system::instance());
    }

    /**
     * Can view all certificates
     *
     * In a course, or below it, the capability answers only for a user who enters the course
     * ({@see self::enters_course()}): the course role outlives a suspended or ended enrolment.
     *
     * @param \context|null $context
     * @return bool
     */
    public static function can_view_all_certificates(?\context $context = null) {
        if (!$context) {
            $context = \context_system::instance();
        }
        if (
            $context->contextlevel != CONTEXT_SYSTEM && $context->contextlevel != CONTEXT_COURSE
                && $context->contextlevel != CONTEXT_COURSECAT
        ) {
            return false;
        }
        return has_capability('tool/certificate:viewallcertificates', $context) && self::enters_course($context);
    }

    /**
     * If the current user may download the PDF of an issued certificate.
     *
     * Who may view the issue ({@see self::can_view_issue()}, decided in the issue's own context) downloads it; a
     * verifier does too, unless the site set "Verifiers download the certificate" off, when verifying shows only the
     * result page. Every route to the PDF (pluginfile.php, view.php, the verification result's button) asks this.
     *
     * @param template $template the issue's template
     * @param \stdClass $issue a row of tool_certificate_issues
     * @return bool
     */
    public static function can_download_issue(template $template, \stdClass $issue): bool {
        if (self::can_view_issue($template, $issue, $template->get_issue_context($issue))) {
            return true;
        }
        // A default-on setting: only an explicit '0' turns it off.
        return self::can_verify() && get_config('tool_certificate', 'verifierdownload') !== '0';
    }

    /**
     * If current user can view an issued certificate
     *
     * The holder reads their own certificate and the organisation's manager their reports'. Anyone else needs a
     * capability in the context, and in a course, or below it, an active way into the course
     * ({@see self::enters_course()}) and, with separate groups, a group in common with the holder
     * ({@see self::reaches_issue_holder()}). In a session made by "Log in as" from inside a course, the holder's own
     * certificates are those of that course ({@see self::get_loginas_courseid()}).
     *
     * @param template $template
     * @param \stdClass $issue
     * @param \context|null $context
     * @return bool
     */
    public static function can_view_issue(template $template, \stdClass $issue, ?\context $context = null): bool {
        global $USER;
        if (!$template->get_id()) {
            return false;
        }
        if ($issue->userid == $USER->id) {
            $loginascourseid = self::get_loginas_courseid();
            if (!$loginascourseid || (int) ($issue->courseid ?? 0) === $loginascourseid) {
                return true;
            }
        }
        if (!$context) {
            $context = $template->get_context();
        }
        if (class_exists('\\tool_organisation\\organisation')) {
            $user = \tool_organisation\organisation::get_user_with_jobs();
            if ($user && $user->is_manager_over_user($issue->userid)) {
                return true;
            }
        }

        return has_any_capability(['tool/certificate:issue', 'tool/certificate:viewallcertificates',
                'tool/certificate:manage', ], $context) &&
            self::enters_course($context) &&
            !self::is_user_hidden_by_tenancy($issue->userid) &&
            self::reaches_issue_holder($template, $issue, $context);
    }
}
