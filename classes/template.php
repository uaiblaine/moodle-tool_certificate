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
 * Class represents a certificate template.
 *
 * @package    tool_certificate
 * @copyright  2016 Mark Nelson <markn@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_certificate;

use context_helper;
use core\message\message;
use core\output\inplace_editable;
use core_user;
use moodle_url;
use tool_certificate\customfield\issue_handler;

/**
 * Class represents a certificate template.
 *
 * @package    tool_certificate
 * @copyright  2016 Mark Nelson <markn@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class template {
    /**
     * @var int the most users one submission of the issue form may name: each gets a PDF and a message in the
     *     request that issues them
     */
    public const MAX_USERS_PER_ISSUE = 100;

    /** @var persistent\template */
    protected $persistent;

    /** @var page[] */
    protected $pages;

    /**
     * The constructor.
     */
    protected function __construct() {
    }

    /**
     * Instance of a template
     *
     * @param int $id
     * @param null|\stdClass $obj
     * @return template
     */
    public static function instance(int $id = 0, ?\stdClass $obj = null): template {
        $data = new \stdClass();
        if ($obj !== null) {
            // Ignore fields that are not properties.
            $data = (object)array_intersect_key((array)$obj, \tool_certificate\persistent\template::properties_definition());
        }
        $t = new self();
        $t->persistent = new \tool_certificate\persistent\template($id, $data);
        return $t;
    }

    /**
     * Handles saving data.
     *
     * @param \stdClass $data the template data
     */
    public function save($data) {
        global $DB;
        $this->persistent->set('name', $data->name);
        if (isset($data->contextid)) {
            $this->persistent->set('contextid', $data->contextid);
        }
        if (isset($data->shared)) {
            $this->persistent->set('shared', $data->shared);
        }
        $this->persistent->save();
        \tool_certificate\event\template_updated::create_from_template($this)->trigger();
    }

    /**
     * Template pages
     *
     * An empty list is not remembered: it is what a template says while it is being made, and certificates issued with
     * the same object once it has its pages would be stored as empty files.
     *
     * @return \tool_certificate\page[]
     */
    public function get_pages() {
        if (!$this->pages) {
            $this->pages = \tool_certificate\page::get_pages_in_template($this);
        }
        return $this->pages;
    }

    /**
     * New page (not saved)
     *
     * @return page
     */
    public function new_page() {
        $pages = $this->get_pages();

        if ($pages) {
            $lastpage = array_pop($pages);
            $data = $lastpage->to_record();
            unset($data->id, $data->timecreated, $data->timemodified);
            $data->sequence++;
        } else {
            $data = (object)['templateid' => $this->get_id()];
        }
        // The caller saves it, and the list read above does not have it.
        $this->pages = null;
        return page::instance(0, $data);
    }

    /**
     * Handles saving page data.
     *
     * @param \stdClass $data the template data
     */
    public function save_page($data) {
        global $DB;

        // One form covers every page; it may be split into one form per page.

        // Set the time to a variable.
        $time = \core\di::get(\core\clock::class)->time();

        // Get the existing pages and save the page data.
        if ($pages = $DB->get_records('tool_certificate_pages', ['templateid' => $data->tid])) {
            // Loop through existing pages.
            foreach ($pages as $page) {
                // Get the name of the fields we want from the form.
                $width = 'pagewidth_' . $page->id;
                $height = 'pageheight_' . $page->id;
                $leftmargin = 'pageleftmargin_' . $page->id;
                $rightmargin = 'pagerightmargin_' . $page->id;
                // Create the page data to update the DB with.
                $p = new \stdClass();
                $p->id = $page->id;
                $p->width = $data->$width;
                $p->height = $data->$height;
                $p->leftmargin = $data->$leftmargin;
                $p->rightmargin = $data->$rightmargin;
                $p->timemodified = $time;
                // Update the page.
                $DB->update_record('tool_certificate_pages', $p);
            }
        }
        $this->pages = null;
    }

    /**
     * Handles deleting the template.
     *
     * The issues go first: a deletion a time limit interrupts leaves a template that still has its pages, so the
     * certificates left can be printed, and deleting it again finishes the job.
     */
    public function delete() {
        // Revoke certificate issues.
        $this->revoke_issues();

        foreach ($this->get_pages() as $page) {
            $page->delete();
        }

        $event = \tool_certificate\event\template_deleted::create_from_template($this);

        // Now, finally delete the actual template.
        $this->persistent->delete();

        $event->trigger();
    }

    /**
     * Handles deleting a page from the template.
     *
     * The last page stays, whatever a request asks: the editor offers no control to delete it, and a template without
     * pages draws empty certificates.
     *
     * @param int $pageid the template page
     */
    public function delete_page($pageid) {
        global $DB;

        $pages = $this->get_pages();
        if (!array_key_exists($pageid, $pages) || count($pages) < 2) {
            return;
        }
        $sequence = $pages[$pageid]->to_record()->sequence;
        $pages[$pageid]->delete();

        // Now we want to decrease the page number values of
        // the pages that are greater than the page we deleted.
        $sql = "UPDATE {tool_certificate_pages}
                   SET sequence = sequence - 1
                 WHERE templateid = :templateid
                   AND sequence > :sequence";
        $DB->execute($sql, ['templateid' => $this->get_id(), 'sequence' => $sequence]);
        $this->pages = null;
    }

    /**
     * Handles deleting an element from the template.
     *
     * @param int $elementid the template page
     */
    public function delete_element($elementid) {
        global $DB;

        // Ensure element exists and delete it.
        $element = $DB->get_record('tool_certificate_elements', ['id' => $elementid], '*', MUST_EXIST);
        if (!array_key_exists($element->pageid, $this->get_pages())) {
            return;
        }

        // Get an instance of the element class.
        try {
            \tool_certificate\element::instance(0, $element)->delete();
        } catch (\moodle_exception $e) {
            // The plugin files are missing, so just remove the entry from the DB.
            $DB->delete_records('tool_certificate_elements', ['id' => $elementid]);
        }

        // Now we want to decrease the sequence numbers of the elements
        // that are greater than the element we deleted.
        $sql = "UPDATE {tool_certificate_elements}
                   SET sequence = sequence - 1
                 WHERE pageid = :pageid
                   AND sequence > :sequence";
        $DB->execute($sql, ['pageid' => $element->pageid, 'sequence' => $element->sequence]);
    }

    /**
     * Generate the PDF for the template.
     *
     * @param bool $preview True if it is a preview, false otherwise
     * @param \stdClass $issue The issued certificate we want to view
     * @param bool $return
     * @return string|null Return the PDF as string if $return specified
     */
    public function generate_pdf($preview = false, $issue = null, $return = false) {
        global $CFG, $USER;

        if (is_null($issue)) {
            $user = $USER;
        } else {
            $user = \core_user::get_user($issue->userid);
        }

        require_once($CFG->libdir . '/pdflib.php');

        // Get the pages for the template, there should always be at least one page for each template.
        if ($pages = $this->get_pages()) {
            // Create the pdf object.
            $pdf = new \pdf();

            // If 'issuelang' setting, force the current language to the users being issued otherwise force site language.
            if (get_config('tool_certificate', 'issuelang') && isset($user->lang)) {
                $currentlang = force_current_language($user->lang);
            } else {
                $currentlang = force_current_language($CFG->lang);
            }
            // The language is restored however the PDF ends: an element that throws must not leave the rest of the
            // request (a page, a task's next issue) in the certificate's language.
            try {
                $pdf->setPrintHeader(false);
                $pdf->setPrintFooter(false);
                $pdf->SetTitle($this->get_formatted_name());
                $pdf->setViewerPreferences([
                    'DisplayDocTitle' => true,
                ]);
                $pdf->SetAutoPageBreak(true, 0);
                // Remove full-stop at the end, if it exists, to avoid "..pdf" being created and being filtered by
                // clean_filename.
                $filename = rtrim($this->get_formatted_name(), '.');
                $filename = clean_filename($filename . '.pdf');
                // Loop through the pages and display their content.
                foreach ($pages as $page) {
                    $pagerecord = $page->to_record();
                    // Add the page to the PDF.
                    if ($pagerecord->width > $pagerecord->height) {
                        $orientation = 'L';
                    } else {
                        $orientation = 'P';
                    }
                    $pdf->AddPage($orientation, [$pagerecord->width, $pagerecord->height]);
                    $pdf->SetMargins($pagerecord->leftmargin, 0, $pagerecord->rightmargin);
                    // Get the elements for the page.
                    if ($elements = $page->get_elements()) {
                        // Loop through and display.
                        foreach ($elements as $element) {
                            $element->render($pdf, $preview, $user, $issue);
                        }
                    }
                }
            } finally {
                force_current_language($currentlang);
            }

            if ($return) {
                $output = $pdf->Output('', 'S');
                // Destroys the created pdf object upon return to avoid memory exhaustion.
                $pdf->_destroy(true);
                return $output;
            }
            if (defined('PHPUNIT_TEST') && PHPUNIT_TEST) {
                // For some reason phpunit on travis-ci.com do not return 'cli' on php_sapi_name().
                echo $pdf->Output($filename, 'S');
            } else {
                $pdf->Output($filename);
            }
        }
    }

    /**
     * Duplicates the template into a new one
     *
     * @param \context|null $context
     * @return template
     */
    public function duplicate(?\context $context = null) {
        $data = new \stdClass();
        $data->name = get_string('certificatecopy', 'tool_certificate', $this->get_name());
        $data->shared = $this->get_shared();
        $data->contextid = $context ? $context->id : $this->get_context()->id;
        $newtemplate = self::create($data);

        // Copy the data to the new template.
        foreach ($this->get_pages() as $page) {
            $page->duplicate($newtemplate);
        }

        return $newtemplate;
    }

    /**
     * Move element files related to the template to a new context.
     * Note: Template issue files and shared image files are always stored in system_context, we don't need to move them.
     *
     * @param int $newcontextid
     */
    public function move_files_to_new_context(int $newcontextid) {
        $fs = get_file_storage();
        $oldcontextid = $this->get_context()->id;
        foreach ($this->get_pages() as $page) {
            foreach ($page->get_elements() as $element) {
                $fs->move_area_files_to_new_context(
                    $oldcontextid,
                    $newcontextid,
                    'tool_certificate',
                    'element',
                    $element->get_id()
                );
                $fs->move_area_files_to_new_context(
                    $oldcontextid,
                    $newcontextid,
                    'tool_certificate',
                    'elementaux',
                    $element->get_id()
                );
            }
        }
    }

    /**
     * Moves the template to another context with everything stored in its own: the elements' files and the custom field
     * values of the certificates issued from it outside a course.
     *
     * @param \context $newcontext
     */
    public function move_to_context(\context $newcontext): void {
        if ((int) $this->persistent->get('contextid') === (int) $newcontext->id) {
            return;
        }
        $this->move_files_to_new_context((int) $newcontext->id);
        $this->persistent->set('contextid', (int) $newcontext->id);
        $this->persistent->update();
        issue_handler::create()->move_values_to_context((int) $this->get_id(), $newcontext);
    }

    /**
     * Move page up or down one
     *
     * @param int $pageid
     * @param int $direction
     */
    public function move_page(int $pageid, int $direction) {
        $pages = $this->get_pages();
        $ids = array_keys($pages);
        if (($idx = array_search($pageid, $ids)) === false) {
            return;
        }
        if ($idx + $direction < 0 || $idx + $direction >= count($pages)) {
            return;
        }
        $t = $ids[$idx + $direction];
        $ids[$idx + $direction] = $ids[$idx];
        $ids[$idx] = $t;
        foreach ($ids as $sequence => $id) {
            $pages[$id]->save((object)['sequence' => $sequence]);
        }
        $this->pages = null;
    }

    /**
     * Update element sequence
     *
     * @param int $elementid
     * @param int $sequence
     * @return bool
     */
    public function update_element_sequence(int $elementid, int $sequence) {
        if ($sequence < 1) {
            return false;
        }
        foreach ($this->get_pages() as $page) {
            $elementids = array_keys($page->get_elements());
            if (!in_array($elementid, $elementids)) {
                continue;
            }
            if ($sequence > count($elementids)) {
                return false;
            }
            $elementids = array_diff($elementids, [$elementid]);
            array_splice($elementids, $sequence - 1, 0, [$elementid]);
            $idx = 1;
            foreach ($elementids as $id) {
                if ($page->get_elements()[$id]->get_sequence() != $idx) {
                    $page->get_elements()[$id]->save((object)['sequence' => $idx]);
                }
                $idx++;
            }
            return true;
        }
        return false;
    }

    /**
     * Returns the id of the template.
     *
     * @return int the id of the template
     */
    public function get_id() {
        return $this->persistent->get('id');
    }

    /**
     * Course category where this template is defined or 0 for system
     *
     * @return int
     */
    public function get_category_id() {
        $context = $this->get_context();
        if ($context instanceof \context_coursecat) {
            return $context->instanceid;
        }
        return 0;
    }

    /**
     * Returns the name of the template.
     *
     * @return string the name of the template
     */
    public function get_name() {
        return $this->persistent->get('name');
    }

    /**
     * Returns the shared setting of the template.
     *
     * @return string the shared setting of the template
     */
    public function get_shared() {
        return $this->persistent->get('shared');
    }

    /**
     * Returns the formatted name of the template.
     *
     * @param bool $escape whether the name is escaped for HTML ({@see persistent\template::get_formatted_name()})
     * @return string the name of the template
     */
    public function get_formatted_name(bool $escape = false) {
        return $this->persistent->get_formatted_name($escape);
    }

    /**
     * Get editable name
     *
     * @return inplace_editable
     */
    public function get_editable_name(): inplace_editable {
        $editable = $this->can_manage();
        // The display value is printed as HTML; the label goes through the template's escaping.
        $displayname = $this->get_formatted_name(true);
        if ($editable) {
            $displayname = \html_writer::link($this->edit_url(), $displayname);
        }
        return new \core\output\inplace_editable(
            'tool_certificate',
            'templatename',
            $this->get_id(),
            $editable,
            $displayname,
            $this->get_name(),
            get_string('edittemplatename', 'tool_certificate'),
            get_string('newvaluefor', 'form', $this->get_formatted_name())
        );
    }

    /**
     * Returns the context of the template ({@see persistent\template::resolve_context()}).
     *
     * @return \context the context
     */
    public function get_context(): \context {
        return $this->persistent->get_context();
    }

    /**
     * Convert to record
     *
     * @return object
     */
    public function to_record() {
        return $this->persistent->to_record();
    }

    /**
     * Ensures the user has the proper capabilities to manage this template.
     *
     * @throws \required_capability_exception if the user does not have the necessary capabilities (ie. Fred)
     */
    public function require_can_manage() {
        permission::require_can_manage($this->get_context());
    }

    /**
     * The URL to view an issued certificate
     *
     * @param string $code
     * @return \moodle_url
     */
    public static function view_url($code): \moodle_url {
        return new \moodle_url('/admin/tool/certificate/view.php', ['code' => $code]);
    }

    /**
     * The URL to edit certificate template
     *
     * @return \moodle_url
     */
    public function edit_url(): \moodle_url {
        return new \moodle_url('/admin/tool/certificate/template.php', ['id' => $this->get_id()]);
    }

    /**
     * The URL to verify an issued certificate from it's code
     *
     * @param string $code
     * @return \moodle_url
     */
    public static function verification_url($code): \moodle_url {
        return new \moodle_url('/admin/tool/certificate/index.php', ['code' => $code]);
    }

    /**
     * The URL to manage templates
     *
     * @return \moodle_url
     */
    public static function manage_url(): \moodle_url {
        return new \moodle_url('/admin/tool/certificate/manage_templates.php');
    }

    /**
     * Returns a template an element belongs to
     *
     * @param int $id
     * @return template
     */
    public static function find_by_element_id($id): template {
        return self::find_by_element_id_or_null((int) $id, MUST_EXIST);
    }

    /**
     * Returns the template an element belongs to, or null when there is no such element.
     *
     * @param int $id the element id
     * @param int $strictness IGNORE_MISSING, or MUST_EXIST to throw for a missing element
     * @return template|null
     */
    public static function find_by_element_id_or_null(int $id, int $strictness = IGNORE_MISSING): ?template {
        global $DB;
        $template = $DB->get_record_sql('SELECT t.* FROM {tool_certificate_templates} t
            JOIN {tool_certificate_pages} p ON p.templateid = t.id
            JOIN {tool_certificate_elements} e ON e.pageid = p.id
            WHERE e.id = :id', ['id' => $id], $strictness);
        return $template ? self::instance(0, $template) : null;
    }

    /**
     * The template a request names to change, by its own id or by one of its elements' ids, refused unless the user
     * manages it ({@see permission::can_manage()}).
     *
     * A missing template or element gets the refusal of one the user does not manage, from the system context, so
     * the answer tells nobody which ids exist or which course a template belongs to.
     *
     * @param int $templateid the template id, 0 when the element names it
     * @param int $elementid the element id, when the template id is 0
     * @return template
     * @throws \required_capability_exception when there is no such template or the user does not manage it
     */
    public static function require_manageable(int $templateid, int $elementid = 0): template {
        global $DB;
        if ($templateid) {
            $record = $DB->get_record('tool_certificate_templates', ['id' => $templateid]);
            $template = $record ? self::instance(0, $record) : null;
        } else {
            $template = self::find_by_element_id_or_null($elementid);
        }
        if (!$template || !$template->can_manage()) {
            throw new \required_capability_exception(\context_system::instance(), 'tool/certificate:manage', 'nopermissions', '');
        }
        return $template;
    }

    /**
     * The template a request names to list its issues, refused unless the user may view them
     * ({@see self::can_view_issues()}).
     *
     * A missing template gets the refusal of one the user may not view, so the answer tells nobody which ids exist.
     *
     * @param int $templateid the template id
     * @return template
     * @throws \moodle_exception issueormangenotallowed when there is no such template or the user may not view its issues
     */
    public static function require_issues_viewable(int $templateid): template {
        global $DB;
        $record = $DB->get_record('tool_certificate_templates', ['id' => $templateid]);
        $template = $record ? self::instance(0, $record) : null;
        if (!$template || !$template->can_view_issues()) {
            throw new \moodle_exception('issueormangenotallowed', 'tool_certificate');
        }
        return $template;
    }

    /**
     * The template a page belongs to, refused unless the user manages it, as {@see self::require_manageable()}.
     *
     * @param int $pageid the page id
     * @return template
     * @throws \required_capability_exception when there is no such page or the user does not manage its template
     */
    public static function require_manageable_for_page(int $pageid): template {
        global $DB;
        return self::require_manageable((int) $DB->get_field('tool_certificate_pages', 'templateid', ['id' => $pageid]));
    }

    /**
     * If a user can manage this template.
     *
     * @return bool
     */
    public function can_manage(): bool {
        return permission::can_manage($this->get_context());
    }

    /**
     * If a user can duplicate this template.
     *
     * @param \context $targetcontext
     * @return bool
     */
    public function can_duplicate(\context $targetcontext): bool {
        return permission::can_manage($this->get_context()) && permission::can_manage($targetcontext);
    }

    /**
     * If a user can duplicate this template.
     *
     * @param \context $targetcontext
     */
    public function require_can_duplicate(\context $targetcontext) {
        permission::require_can_manage($this->get_context());
        permission::require_can_manage($targetcontext);
    }

    /**
     * If a user can issue certificates from this template (to anybody)
     *
     * @param \context|null $context
     * @return bool
     */
    public function can_issue_to_anybody(?\context $context = null): bool {
        return $this->get_id() && permission::can_issue_to_anybody($context ?? $this->get_context());
    }

    /**
     * The context a decision about one issue of this template is taken in.
     *
     * An issue made in a course is decided in that course while the course exists, any other in the template's context,
     * as the issues report, the revoke and regenerate services and the renew form all decide it.
     *
     * @param \stdClass $issue A row of tool_certificate_issues of this template
     * @return \context
     */
    public function get_issue_context(\stdClass $issue): \context {
        if (!empty($issue->courseid)) {
            $context = \context_course::instance((int) $issue->courseid, IGNORE_MISSING);
            if ($context) {
                return $context;
            }
        }
        return $this->get_context();
    }

    /**
     * If the current user may regenerate the file of an issue and notify its recipient.
     *
     * The issue's own template and context decide, never a template the request names beside it, and in a course with
     * separate groups its holder must be one the user reaches ({@see permission::reaches_issue_holder()}).
     *
     * @param \stdClass $issue A row of tool_certificate_issues
     * @return bool
     */
    public static function can_regenerate_issue(\stdClass $issue): bool {
        $template = self::instance((int) $issue->templateid);
        $context = $template->get_issue_context($issue);
        return $template->can_issue((int) $issue->userid, $context)
            && permission::reaches_issue_holder($template, $issue, $context);
    }

    /**
     * If the current user may revoke an issue: who may regenerate it may ({@see self::can_regenerate_issue()}).
     *
     * @param \stdClass $issue A row of tool_certificate_issues
     * @return bool
     */
    public static function can_revoke_issue(\stdClass $issue): bool {
        return self::can_regenerate_issue($issue);
    }

    /**
     * If a user can issue certificate from this template to particular user
     *
     * @param int $issuetouserid When issuing to a specific user, validate user's tenant.
     * @param \context|null $context
     * @return bool
     */
    public function can_issue(int $issuetouserid, ?\context $context = null): bool {
        return $this->can_issue_to_anybody($context) && !permission::is_user_hidden_by_tenancy($issuetouserid);
    }

    /**
     * The users the current user may issue this template to by hand: the candidates of the issue form's selector,
     * and the only users the form accepts.
     *
     * A real account (not deleted, confirmed, not the guest) the tenancy lets the current user see. For a template
     * of a course, only a user actively enrolled in that course and, in a course with separate groups, a member of
     * one of the current user's groups unless they access all groups, as the course's participants page lists them.
     * Whether the current user may issue at all is {@see self::can_issue_to_anybody()}, asked before.
     *
     * @param string $alias the alias of the {user} table in the caller's query
     * @return array [string $where, array $params] a condition on that table, with named parameters
     */
    public function get_issuable_users_sql(string $alias = 'u'): array {
        global $CFG;

        $where = "{$alias}.deleted = 0 AND {$alias}.confirmed = 1 AND {$alias}.id <> :issuableguestid AND "
            . \tool_certificate\certificate::get_users_subquery($alias);
        $params = ['issuableguestid' => (int) $CFG->siteguest];

        $coursecontext = $this->get_context()->get_course_context(false);
        if (!$coursecontext || (int) $coursecontext->instanceid === (int) SITEID) {
            return [$where, $params];
        }
        $groupids = permission::get_limiting_groups($coursecontext);
        if ($groupids === []) {
            // No group of their own: nobody, never everybody (get_enrolled_sql() reads an empty list as no filter).
            return ['1 = 0', []];
        }
        [$enrolledsql, $enrolledparams] = get_enrolled_sql($coursecontext, '', $groupids ?? 0, true);
        return ["{$where} AND {$alias}.id IN ({$enrolledsql})", $params + $enrolledparams];
    }

    /**
     * The users who hold no certificate of this template that is still valid, whoever issued it: the issue form offers
     * and accepts only them. An archived certificate still verifies, so it counts.
     *
     * @param string $alias the alias of the {user} table in the caller's query
     * @return array [string $where, array $params] a condition on that table, with named parameters
     */
    public function get_users_without_valid_issue_sql(string $alias = 'u'): array {
        $where = "NOT EXISTS (SELECT 1
                                FROM {tool_certificate_issues} heldissue
                               WHERE heldissue.userid = {$alias}.id AND heldissue.templateid = :heldtemplateid
                                     AND (heldissue.expires IS NULL OR heldissue.expires = 0 OR heldissue.expires > :heldnow))";
        return [$where, [
            'heldtemplateid' => (int) $this->get_id(),
            'heldnow' => \core\di::get(\core\clock::class)->time(),
        ]];
    }

    /**
     * A user can revoke certificates from this template.
     *
     * @param int $userid
     * @param \context|null $context
     * @return bool
     */
    public function can_revoke(int $userid, ?\context $context = null): bool {
        return $this->can_issue($userid, $context);
    }

    /**
     * Can view issues for this template
     *
     * @param \context|null $issuecontext
     * @return bool
     */
    public function can_view_issues(?\context $issuecontext = null) {
        // The context is not always matching template context, e.g. when template is used in the course module.
        return permission::can_view_templates_in_context($issuecontext ?? $this->get_context());
    }

    /**
     * Get issue record from database base on it's code.
     *
     * @param string $issuecode
     * @return \stdClass
     */
    public static function get_issue_from_code($issuecode): ?\stdClass {
        global $DB;
        $record = $DB->get_record('tool_certificate_issues', ['code' => $issuecode]);
        if ($record) {
            $record->customfields = issue_handler::create()->get_instance_data($record->id, true);
        }
        return $record ?: null;
    }

    /**
     * Creates a template.
     *
     * @param \stdClass $formdata Associative array with data to create template.
     * @return \tool_certificate\template the template object
     */
    public static function create($formdata) {
        $template = new \stdClass();
        $template->name = $formdata->name;
        $template->shared = $formdata->shared ?? 0;
        if (!isset($formdata->contextid)) {
            debugging('Context is missing', DEBUG_DEVELOPER);
            $template->contextid = \context_system::instance()->id;
        } else {
            $template->contextid = $formdata->contextid;
        }

        $t = new self();
        $t->persistent = new \tool_certificate\persistent\template(0, $template);
        $t->persistent->save();

        \tool_certificate\event\template_created::create_from_template($t)->trigger();

        return $t;
    }

    /**
     * Finds a certificate template by given name. Used on behat generator.
     *
     * @param string $name Name of the template
     * @return \tool_certificate\template|false
     */
    public static function find_by_name($name) {
        global $DB;
        if ($template = $DB->get_record('tool_certificate_templates', ['name' => $name])) {
            return self::instance(0, $template);
        }
        return false;
    }

    /**
     * Issues a certificate to a user.
     *
     * @uses \tool_tenant\config::push_for_user()
     * @uses \tool_tenant\config::pop()
     *
     * @param int $userid The ID of the user to issue the certificate to
     * @param int $expires The timestamp when the certificate will expiry. Null if do not expires.
     * @param array $data Additional data that will json_encode'd and stored with the issue.
     * @param string $component The component the certificate was issued by.
     * @param int|null $courseid
     * @param \core\lock\lock|null $lock optional lock to release after a record was inserted into the DB
     * @return int The ID of the issue
     */
    public function issue_certificate(
        $userid,
        $expires = null,
        array $data = [],
        $component = 'tool_certificate',
        $courseid = null,
        ?\core\lock\lock $lock = null
    ) {
        global $DB;

        component_class_callback(\tool_tenant\config::class, 'push_for_user', [$userid]);
        // The tenant's configuration is popped however the issue ends, so a failure leaves no tenant pushed for the
        // rest of the request.
        try {
            $issue = new \stdClass();
            $issue->userid = $userid;
            $issue->templateid = $this->get_id();
            $issue->code = \tool_certificate\certificate::generate_code($issue->userid);
            $issue->emailed = 0;
            $issue->timecreated = \core\di::get(\core\clock::class)->time();
            $issue->expires = $expires;
            $issue->component = $component;
            $issue->courseid = $courseid;
            $issue->archived = 0;

            // Store user fullname.
            $data['userfullname'] = fullname($DB->get_record('user', ['id' => $userid]));
            // The course's dates, as a certificate text prints them (see the course_dates class).
            if ($courseid && ($coursedates = \tool_certificate\local\course_dates::snapshot((int) $courseid))) {
                $data[\tool_certificate\local\course_dates::DATA_KEY] = $coursedates;
            }
            $issue->data = json_encode($data);

            // Insert the record into the database.
            $issue->id = $DB->insert_record('tool_certificate_issues', $issue);
            if ($lock) {
                $lock->release();
            }
            issue_handler::create()->save_additional_data($issue, $data);

            // Trigger event.
            \tool_certificate\event\certificate_issued::create_from_issue($issue)->trigger();

            // Reload issue from DB in case the event handlers modified it.
            $issue = $this->get_issue_from_code($issue->code);

            // Create the issue file and send notification.
            try {
                $issuefile = $this->create_issue_file($issue);
                self::send_issue_notification($issue, $issuefile);
            } catch (\dml_missing_record_exception $e) {
                // Revoked or erased while its PDF was drawn: nothing to store or tell. Any other missing record is an error.
                if ($DB->record_exists('tool_certificate_issues', ['id' => $issue->id])) {
                    throw $e;
                }
            }
        } finally {
            component_class_callback(\tool_tenant\config::class, 'pop', []);
        }

        return $issue->id;
    }

    /**
     * Creates stored file for an issue, if the file already exists and $regenerate is false,
     * we return the existing file.
     *
     * An empty file of a template that has pages counts as no file ({@see self::lacks_pdf()}): it is drawn, archived
     * issues included, and as for a missing file that is no regeneration. It takes the issue's lock, since it replaces
     * a file.
     *
     * An issue revoked or erased meanwhile gets no file and no message: its row is looked for again after the PDF is
     * stored, since drawing takes time.
     *
     * Every regeneration, whoever asks for it, holds the issue's lock and records in the issue's data the mark of its
     * drawing and, once a message went out, of the drawing it was about ({@see task\regenerate_certificates::get_mark()}).
     * Under that lock: what a process that started after this one drew is never drawn over, since this one may hold older
     * settings; anything else is drawn again, unless that drawing did all that was asked for, the message included. A
     * message still owed goes out with the PDF there is then.
     *
     * @param \stdClass $issue
     * @param bool $regenerate
     * @param bool $sendnotification
     * @param task\regenerate_certificates|null $request the queued request this regeneration is part of
     * @return \stored_file
     * @throws \dml_missing_record_exception when the issue no longer exists
     * @throws \moodle_exception emptycertificatenotstored when a regeneration would replace the stored PDF with an empty one,
     *     locktimeout when another regeneration of the issue does not end
     */
    public function create_issue_file(
        \stdClass $issue,
        bool $regenerate = false,
        bool $sendnotification = false,
        ?task\regenerate_certificates $request = null
    ): \stored_file {
        global $DB;
        if (!$regenerate) {
            $file = $this->get_stored_issue_file($issue);
            if (!$this->lacks_pdf($file)) {
                return $file;
            }
            $file = $file ? $this->replace_empty_issue_file($issue) : $this->store_issue_file($issue);
            if ($sendnotification) {
                self::send_issue_notification($issue, $file);
            }
            return $file;
        }
        // Read before the wait for the lock and before the template's pages: a request made later is not in this drawing.
        // A queued request's is that of its attempt.
        $mark = $request?->get_attempt_mark() ?? task\regenerate_certificates::get_mark();
        $lock = self::lock_issue_file($issue);
        try {
            // A regeneration task holds rows it read minutes ago: what was written since (an erasure by a privacy
            // request, a value an element froze) is read again, so neither the PDF nor the row brings the old data back.
            $issue->data = $DB->get_field('tool_certificate_issues', 'data', ['id' => $issue->id], MUST_EXIST);
            $marks = json_decode((string) $issue->data, true);
            $drawn = $marks[task\regenerate_certificates::DATA_DRAWN] ?? [0, 0];
            $messaged = $marks[task\regenerate_certificates::DATA_MESSAGED] ?? [0, 0];
            $isnewer = fn(array $other): bool => $other[1] > $mark[1];
            // An action was asked for when its process started, and has no place in the queue: only that time tells.
            $covers = fn(array $other): bool => $request ? $request->is_before($other) : $isnewer($other);
            $owed = $sendnotification && !$covers($messaged);

            $file = $this->get_stored_issue_file($issue);
            if ($this->lacks_pdf($file) || (!$isnewer($drawn) && ($owed || !$covers($drawn)))) {
                $file = $this->store_issue_file($issue, $mark);
                $drawn = $mark;
            }
            if ($owed && self::send_issue_notification($issue, $file)) {
                // The message is about this PDF: a later request that its drawing covers owes none.
                self::write_issue_data($issue, [task\regenerate_certificates::DATA_MESSAGED => $drawn]);
            }
            return $file;
        } finally {
            $lock->release();
        }
    }

    /**
     * The stored PDF of an issue.
     *
     * @param \stdClass $issue
     * @return \stored_file|null
     */
    private function get_stored_issue_file(\stdClass $issue): ?\stored_file {
        return get_file_storage()->get_file(
            \context_system::instance()->id,
            'tool_certificate',
            'issues',
            $issue->id,
            '/',
            $issue->code . '.pdf'
        ) ?: null;
    }

    /**
     * Whether an issue has no PDF to serve and one can be drawn: no stored file, or an empty one although the template
     * has pages.
     *
     * @param \stored_file|null $file the stored file of the issue
     * @return bool
     */
    private function lacks_pdf(?\stored_file $file): bool {
        return !$file || ((int) $file->get_filesize() === 0 && $this->get_pages());
    }

    /**
     * Takes the lock under which the stored file of an issue is replaced.
     *
     * @param \stdClass $issue
     * @return \core\lock\lock
     * @throws \moodle_exception locktimeout when who holds it does not end
     */
    private static function lock_issue_file(\stdClass $issue): \core\lock\lock {
        $lock = \core\lock\lock_config::get_lock_factory('tool_certificate_regenerate')->get_lock("issue{$issue->id}", 30);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        return $lock;
    }

    /**
     * Draws the PDF of an issue whose stored file is empty, unless another request did it while this one waited.
     *
     * @param \stdClass $issue
     * @return \stored_file
     * @throws \dml_missing_record_exception when the issue no longer exists
     */
    private function replace_empty_issue_file(\stdClass $issue): \stored_file {
        global $DB;
        $lock = self::lock_issue_file($issue);
        try {
            // Read after the wait: an issue revoked or erased meanwhile is not drawn from the caller's copy.
            $issue->data = $DB->get_field('tool_certificate_issues', 'data', ['id' => $issue->id], MUST_EXIST);
            $file = $this->get_stored_issue_file($issue);
            return $this->lacks_pdf($file) ? $this->store_issue_file($issue) : $file;
        } finally {
            $lock->release();
        }
    }

    /**
     * Draws an issue's PDF and stores it ({@see self::create_issue_file()}).
     *
     * @param \stdClass $issue
     * @param int[]|null $mark the mark of a regeneration, taken before it began; null to keep a stored PDF
     * @return \stored_file
     */
    private function store_issue_file(\stdClass $issue, ?array $mark = null): \stored_file {
        global $DB;
        // Create a file instance.
        $file = (object) [
            'contextid' => \context_system::instance()->id,
            'component' => 'tool_certificate',
            'filearea'  => 'issues',
            'itemid'    => $issue->id,
            'filepath'  => '/',
            'filename'  => $issue->code . '.pdf',
        ];
        $fs = get_file_storage();
        // Generate issue pdf contents.
        $filecontents = (string) $this->generate_pdf(false, $issue, true);

        $storedfile = $this->get_stored_issue_file($issue);
        if (!$mark && !$this->lacks_pdf($storedfile)) {
            return $storedfile;
        }
        if ($storedfile && $filecontents === '' && $storedfile->get_filesize() > 0) {
            // A template without pages draws nothing: the good PDF stays.
            throw new \moodle_exception('emptycertificatenotstored', 'tool_certificate');
        }
        // The new content is in the file pool before the old file goes: a file store that fails leaves the old one.
        [$contenthash] = $fs->add_string_to_pool($filecontents, $file);
        if ($storedfile) {
            $storedfile->delete();
        }

        try {
            $filecreated = $fs->create_file_from_string($file, $filecontents);
        } catch (\stored_file_creation_exception $e) {
            // No file names the content put in the pool above: it goes, unless another file has the same.
            $fs->get_file_system()->remove_file($contenthash);
            // Another request that draws the same certificate stored its file since the lookup: that is the file.
            $filecreated = $this->get_stored_issue_file($issue);
            if (!$filecreated) {
                throw $e;
            }
        }

        // The row deleted while the PDF was drawn: nobody would find the file again, and its holder is told nothing.
        if (!$DB->record_exists('tool_certificate_issues', ['id' => $issue->id])) {
            $filecreated->delete();
            throw new \dml_missing_record_exception('tool_certificate_issues', '', ['id' => $issue->id]);
        }

        // What a regeneration writes does not depend on a stored file having been there: the PDF has the new name.
        if ($mark && $user = $DB->get_record('user', ['id' => $issue->userid])) {
            self::write_issue_data($issue, [
                'userfullname' => fullname($user),
                task\regenerate_certificates::DATA_DRAWN => $mark,
            ]);

            // Trigger event.
            \tool_certificate\event\certificate_regenerated::create_from_issue($issue)->trigger();
        }

        return $filecreated;
    }

    /**
     * Writes values into an issue's data, read now, and into the caller's copy.
     *
     * Only that column: the rest of the row is the caller's copy, possibly an old one.
     *
     * @param \stdClass $issue
     * @param array $values
     */
    private static function write_issue_data(\stdClass $issue, array $values): void {
        global $DB;
        $data = json_decode((string) $DB->get_field('tool_certificate_issues', 'data', ['id' => $issue->id]), true);
        $issue->data = json_encode(array_replace(is_array($data) ? $data : [], $values));
        $DB->set_field('tool_certificate_issues', 'data', $issue->data, ['id' => $issue->id]);
    }

    /**
     * Gets the stored file for an issue. If issue file doesn't exist, or is empty, new file is created.
     *
     * @param \stdClass $issue
     * @return \stored_file
     */
    public function get_issue_file(\stdClass $issue): \stored_file {
        return $this->create_issue_file($issue);
    }

    /**
     * Gets the stored file url for an issue. If issue file doesn't exist, new file is created first.
     *
     * @param \stdClass $issue
     * @return moodle_url
     */
    public function get_issue_file_url(\stdClass $issue): moodle_url {
        $file = $this->get_issue_file($issue);
        // We add timemodified instead of issue id to prevent caching of changed certificate.
        // The callback tool_certificate_pluginfile() ignores the itemid and only takes the code.
        return moodle_url::make_pluginfile_url(
            $file->get_contextid(),
            $file->get_component(),
            $file->get_filearea(),
            $file->get_timemodified(),
            $file->get_filepath(),
            $issue->code . '.pdf'
        );
    }

    /**
     * Sends a moodle notification of the certificate issued.
     *
     * @param \stdClass $issue
     * @param \stored_file $file
     * @return bool whether the message went out
     */
    private function send_issue_notification(\stdClass $issue, \stored_file $file): bool {
        global $CFG, $DB;

        $user = core_user::get_user($issue->userid);
        if (!$user || $user->deleted) {
            return false;
        }
        $mycertificatesurl = new moodle_url('/admin/tool/certificate/my.php');
        // The message is the recipient's, whoever issues: a teacher, or cron as the administrator.
        $currentlang = force_current_language($user->lang ?: $CFG->lang);
        try {
            $userfullname = fullname($user, true);
            $subject = get_string('notificationsubjectcertificateissued', 'tool_certificate');
            $fullmessage = get_string(
                'notificationmsgcertificateissued',
                'tool_certificate',
                ['fullname' => $userfullname, 'url' => $mycertificatesurl->out(false)]
            );
            $contexturlname = get_string('mycertificates', 'tool_certificate');
        } finally {
            force_current_language($currentlang);
        }

        $message = new message();
        $message->courseid = $issue->courseid ?? SITEID;
        $message->component = 'tool_certificate';
        $message->name = 'certificateissued';
        $message->notification = 1;
        $message->userfrom = core_user::get_noreply_user();
        $message->userto = $user;
        $message->subject = $subject;
        $message->contexturl = $mycertificatesurl;
        $message->contexturlname = $contexturlname;
        $message->fullmessage = html_to_text($fullmessage);
        $message->fullmessagehtml = $fullmessage;
        $message->fullmessageformat = FORMAT_HTML;
        $message->smallmessage = '';
        $message->attachment = $file;
        $message->attachname = $file->get_filename();

        if (!message_send($message)) {
            return false;
        }
        $DB->set_field('tool_certificate_issues', 'emailed', 1, ['id' => $issue->id]);
        return true;
    }

    /**
     * Deletes an issue of a certificate for a user.
     *
     * @param int $issueid
     */
    public function revoke_issue($issueid) {
        global $DB;
        if (!$issue = $DB->get_record('tool_certificate_issues', ['id' => $issueid, 'templateid' => $this->get_id()])) {
            return;
        }
        self::delete_issue($issue);
        \tool_certificate\event\certificate_revoked::create_from_issue($issue)->trigger();
    }

    /**
     * Deletes an issue with everything stored for it: the custom field values saved with it and its PDF.
     *
     * The one removal of an issue: a revocation, the privacy API's deletions and a course's deletion all call it.
     * It raises no event and checks nothing; the caller has decided.
     *
     * @param \stdClass $issue a row of tool_certificate_issues
     */
    public static function delete_issue(\stdClass $issue): void {
        global $DB;
        issue_handler::create()->delete_instance((int) $issue->id);
        get_file_storage()->delete_area_files(\context_system::instance()->id, 'tool_certificate', 'issues', $issue->id);
        $DB->delete_records('tool_certificate_issues', ['id' => $issue->id]);
        // Again: a request that was drawing the PDF may have stored it before the row went ({@see self::create_issue_file()}).
        get_file_storage()->delete_area_files(\context_system::instance()->id, 'tool_certificate', 'issues', $issue->id);
    }

    /**
     * Deletes issues of a templateid. Used when deleting a template.
     */
    protected function revoke_issues() {
        self::for_each_issue(['templateid' => $this->get_id()], fn(\stdClass $issue) => $this->revoke_issue($issue->id));
    }

    /**
     * Deletes the issues made in a course, when the course itself is deleted.
     *
     * @param int $courseid
     */
    public static function delete_course_issues(int $courseid): void {
        self::for_each_issue(['courseid' => $courseid], fn(\stdClass $issue) => self::delete_issue($issue));
    }

    /**
     * Passes every issue that matches to a function, a chunk of rows at a time: a template or a course may have tens of
     * thousands.
     *
     * @param array $conditions the columns the issues match
     * @param callable $callback receives the row of tool_certificate_issues
     */
    private static function for_each_issue(array $conditions, callable $callback): void {
        global $DB;
        $where = implode(' AND ', array_map(fn(string $column) => "{$column} = :{$column}", array_keys($conditions)));
        $lastid = 0;
        do {
            \core_php_time_limit::raise(HOURSECS);
            $issues = $DB->get_records_select(
                'tool_certificate_issues',
                "{$where} AND id > :lastid",
                $conditions + ['lastid' => $lastid],
                'id',
                '*',
                0,
                500
            );
            foreach ($issues as $issue) {
                $callback($issue);
                $lastid = (int) $issue->id;
            }
        } while ($issues);
    }

    /**
     * Export
     *
     * @return output\template
     */
    public function get_exporter(): \tool_certificate\output\template {
        return new \tool_certificate\output\template($this->persistent, ['template' => $this]);
    }

    /**
     * Get a mapped list of templates ids and names, sorted by template name.
     *
     * @return array
     */
    public static function get_visible_templates_list(): array {
        global $DB;

        [$sql, $params] = self::get_visible_categories_contexts_sql();
        $sql = "SELECT tct.id, tct.name, tct.contextid
                  FROM {tool_certificate_templates} tct
                  JOIN {context} ctx
                    ON ctx.id = tct.contextid AND " . $sql .
            " ORDER BY tct.name";

        $templates = $DB->get_records_sql($sql, $params);

        $list = [];
        foreach ($templates as $t) {
            context_helper::preload_from_record($t);
            // A select's options are printed as HTML.
            $list[$t->id] = format_string($t->name, true, ['context' => $t->contextid]);
        }
        return $list;
    }

    /**
     * Subquery for visible contexts for a category/system
     *
     * @return array
     */
    public static function get_visible_categories_contexts_sql() {
        global $DB;
        $contextids = \tool_certificate\permission::get_visible_categories_contexts(false);
        if ($contextids) {
            [$sql, $params] = $DB->get_in_or_equal($contextids, SQL_PARAMS_NAMED, 'catparam2');
            return ['ctx.id ' . $sql, $params];
        } else {
            return ['1=0', []];
        }
    }

    /**
     * Get the certificate url to show
     *
     * @param string $issuecode
     * @return moodle_url|string
     */
    public static function get_shareonlinkedincerturl(string $issuecode): moodle_url|string {
        $showshareonlinkedin = (int)get_config('tool_certificate', 'show_shareonlinkedin');
        return match ($showshareonlinkedin) {
            my_certificates_table::SHOW_LINK_TO_VERIFICATION_PAGE => self::verification_url($issuecode),
            my_certificates_table::SHOW_LINK_TO_CERTIFICATE_PAGE => self::view_url($issuecode),
            default => '',
        };
    }
}
