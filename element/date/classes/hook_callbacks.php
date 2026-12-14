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

namespace certificateelement_date;

use tool_certificate\element_helper;
use tool_certificate\hook\collect_variables;
use tool_certificate\local\variable;

/**
 * Hook callbacks of the date element.
 *
 * @package    certificateelement_date
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class hook_callbacks {
    /**
     * Declares `issue:date` and `issue:expiry`, the two dates of the element, read from the issue as it does.
     *
     * @param collect_variables $hook the hook
     */
    public static function collect_variables(collect_variables $hook): void {
        $group = get_string('certificate', 'tool_certificate');
        $formats = element_helper::get_date_formats();
        $items = [
            'date' => [element::CUSTOMCERT_DATE_ISSUE, get_string('issueddate', 'certificateelement_date')],
            'expiry' => [element::CUSTOMCERT_DATE_EXPIRY, get_string('expirydate', 'certificateelement_date')],
        ];
        foreach ($items as $name => [$item, $label]) {
            $hook->add(new variable(
                'issue:' . $name,
                $label,
                $group,
                function (\stdClass $user, ?\stdClass $issue, bool $preview, string $format) use ($item): string {
                    $date = element::get_issue_date($item, $preview ? null : $issue);
                    return $date ? element_helper::format_date($date, $format) : '';
                },
                $formats
            ));
        }
    }
}
