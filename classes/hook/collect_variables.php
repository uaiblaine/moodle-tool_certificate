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

namespace tool_certificate\hook;

use tool_certificate\local\variable;

/**
 * Collects the variables that a certificate text may print, such as `{{user:fullname}}`.
 *
 * Each element plugin that prints a value declares it here, with the same code its element
 * renders with, so a variable and its element always print the same thing; any other plugin may
 * add its own. Read the result through {@see \tool_certificate\local\variables::get_all()}.
 *
 * When the variables are collected for one template (its element form), the hook carries the template's context, so
 * a listener decides in it whether an author may choose a variable; without one, it decides as it would for any
 * template of the current user.
 *
 * @package    tool_certificate
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\label('Collects the variables that certificate elements may print inside a text.')]
#[\core\attribute\tags('tool_certificate')]
final class collect_variables {
    /** @var variable[] the variables, keyed by their key */
    private array $variables = [];

    /** @var \context|null the context of the template the variables are offered for, if any */
    private ?\context $context;

    /**
     * Constructor.
     *
     * @param \context|null $context the context of the template the variables are offered for, if any
     */
    public function __construct(?\context $context = null) {
        $this->context = $context;
    }

    /**
     * The context of the template the variables are offered for.
     *
     * @return \context|null null when they are collected for no one template (printing a certificate, a list)
     */
    public function get_context(): ?\context {
        return $this->context;
    }

    /**
     * Adds a variable. A key declared twice keeps its first declaration.
     *
     * @param variable $variable the variable
     */
    public function add(variable $variable): void {
        $key = $variable->get_key();
        if (isset($this->variables[$key])) {
            debugging("The certificate variable '{$key}' is declared twice; the first declaration is kept.", DEBUG_DEVELOPER);
            return;
        }
        $this->variables[$key] = $variable;
    }

    /**
     * Returns the variables collected so far.
     *
     * @return variable[] keyed by their key
     */
    public function get_variables(): array {
        return $this->variables;
    }
}
