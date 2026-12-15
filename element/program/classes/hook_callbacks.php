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

namespace certificateelement_program;

use tool_certificate\customfield\issue_handler;
use tool_certificate\hook\collect_variables;
use tool_certificate\local\variable;
use tool_certificate\local\variables;

/**
 * Hook callbacks of the dynamic fields element.
 *
 * @package    certificateelement_program
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class hook_callbacks {
    /**
     * Declares `field:<shortname>` per certificate custom field, read from the issue as the element does.
     *
     * The values are what the issuing component stored with the issue (an activity stores the course's
     * names, completion date and grade). A field not visible on templates is not offered, and still
     * prints where a text already names it, as the element still prints it.
     *
     * @param collect_variables $hook the hook
     */
    public static function collect_variables(collect_variables $hook): void {
        $handler = issue_handler::create();
        $group = get_string('certificate_customfield', 'tool_certificate');
        $context = \context_system::instance();
        foreach ($handler->get_fields() as $field) {
            $shortname = (string) $field->get('shortname');
            $key = 'field:' . $shortname;
            if (!preg_match('/^' . variable::KEY_PATTERN . '$/D', $key)) {
                continue;
            }
            $html = fn(\stdClass $user, ?\stdClass $issue, bool $preview): string => ($preview || $issue === null)
                ? element::get_preview_value($shortname, $issue) : element::get_issue_value($issue, $shortname);
            $hook->add(new variable(
                $key,
                format_string($field->get('name'), true, ['context' => $context, 'escape' => false]),
                $group,
                fn(\stdClass $user, ?\stdClass $issue, bool $preview): string => variables::plain_from_html(
                    $html($user, $issue, $preview)
                ),
                [],
                $handler->can_view($field, 0),
                $field->get('type') === 'textarea' ? $html : null
            ));
        }
    }
}
