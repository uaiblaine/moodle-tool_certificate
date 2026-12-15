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

use tool_certificate\hook\collect_variables;
use tool_certificate\local\variable;
use tool_certificate\local\variables;

/**
 * Hook callbacks of the user field element.
 *
 * @package    certificateelement_userfield
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class hook_callbacks {
    /**
     * Declares a variable per field the element prints: `user:<column>` and `user:profile_<shortname>`.
     *
     * Each reads the user when the certificate is generated, as the element does, and is offered to the authors who
     * may choose the field in the element: in the template's context when the hook carries one
     * ({@see element::author_can_choose()}), else in any context where they manage templates
     * ({@see element::author_can_choose_somewhere()}). Every field is declared, so a text an administrator wrote
     * prints whoever generates the certificate.
     *
     * @param collect_variables $hook the hook
     */
    public static function collect_variables(collect_variables $hook): void {
        global $DB;

        $group = get_string('user');
        $context = $hook->get_context();
        $chosen = fn(string $field): bool => $context
            ? element::author_can_choose($field, $context)
            : element::author_can_choose_somewhere($field);
        foreach (element::get_user_columns() as $column => $label) {
            $hook->add(new variable(
                'user:' . $column,
                $label,
                $group,
                fn(\stdClass $user): string => element::get_field_value($user, $column),
                [],
                $chosen((string) $column)
            ));
        }

        $fields = $DB->get_records('user_info_field', null, 'sortorder, id', 'id, shortname, name');
        foreach ($fields as $field) {
            $key = 'user:profile_' . $field->shortname;
            if (!preg_match('/^' . variable::KEY_PATTERN . '$/D', $key)) {
                continue;
            }
            $id = (string) $field->id;
            $hook->add(new variable(
                $key,
                format_string($field->name, true, ['context' => \context_system::instance(), 'escape' => false]),
                $group,
                fn(\stdClass $user): string => variables::plain_from_html(element::get_field_value($user, $id)),
                [],
                $chosen($id)
            ));
        }
    }
}
