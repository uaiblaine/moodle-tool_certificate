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

namespace certificateelement_code;

use tool_certificate\hook\collect_variables;
use tool_certificate\local\variable;

/**
 * Hook callbacks of the code element.
 *
 * @package    certificateelement_code
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class hook_callbacks {
    /**
     * Declares `issue:code` and `issue:verifyurl`, the code and its verification address.
     *
     * @param collect_variables $hook the hook
     */
    public static function collect_variables(collect_variables $hook): void {
        $group = get_string('certificate', 'tool_certificate');
        $hook->add(new variable(
            'issue:code',
            get_string('displaycode', 'certificateelement_code'),
            $group,
            fn(\stdClass $user, ?\stdClass $issue, bool $preview): string => element::get_code($user, $preview ? null : $issue)
        ));
        $hook->add(new variable(
            'issue:verifyurl',
            get_string('displayurl', 'certificateelement_code'),
            $group,
            fn(\stdClass $user, ?\stdClass $issue, bool $preview): string => \tool_certificate\template::verification_url(
                element::get_code($user, $preview ? null : $issue)
            )->out(false)
        ));
    }
}
