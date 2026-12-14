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

namespace certificateelement_legalname;

use tool_certificate\hook\collect_variables;
use tool_certificate\local\variable;

/**
 * Hook callbacks of the legal name element.
 *
 * @package    certificateelement_legalname
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class hook_callbacks {
    /**
     * Declares `user:legalname`, read when the certificate is generated, as the element does.
     *
     * @param collect_variables $hook the hook
     */
    public static function collect_variables(collect_variables $hook): void {
        $hook->add(new variable(
            'user:legalname',
            get_string('pluginname', 'certificateelement_legalname'),
            get_string('user'),
            fn(\stdClass $user): string => element::get_plain_legal_name($user)
        ));
    }
}
