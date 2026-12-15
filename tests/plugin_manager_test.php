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

declare(strict_types=1);

namespace tool_certificate;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The element types page's actions, as adminmanageplugins.php runs them.
 *
 * @package    tool_certificate
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[Group('tool_certificate')]
#[CoversClass(plugin_manager::class)]
final class plugin_manager_test extends \advanced_testcase {
    /**
     * Runs an action as the page does; the page redirects after an action, which PHPUnit reports as an exception.
     *
     * @param string $action
     * @param string $plugin
     * @return string the error code of the exception the action ended with
     */
    protected function execute(string $action, string $plugin): string {
        try {
            (new plugin_manager())->execute($action, $plugin);
        } catch (\moodle_exception $e) {
            return $e->errorcode;
        }
        $this->fail('The action ended without a redirect');
    }

    /**
     * The configuration rows of the element types.
     *
     * @return array
     */
    protected function config(): array {
        global $DB;
        return $DB->get_records_select_menu(
            'config_plugins',
            $DB->sql_like('plugin', ':prefix') . " AND name IN ('disabled', 'sortorder')",
            ['prefix' => 'certificateelement\\_%'],
            'plugin, name',
            $DB->sql_concat('plugin', "'/'", 'name') . ' AS pluginname, value'
        );
    }

    /**
     * A name that is no installed element type is refused, and no configuration is written for it nor for another type.
     */
    public function test_a_name_that_is_no_element_type_changes_nothing(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $before = $this->config();

        foreach (['hide', 'show', 'moveup', 'movedown'] as $action) {
            $this->assertSame('invalidparameter', $this->execute($action, 'nosuchelement'), $action);
            $this->assertSame($before, $this->config(), $action);
        }

        // Control: an installed type is hidden.
        $this->assertNotSame('invalidparameter', $this->execute('hide', 'text'));
        $this->assertSame('1', get_config('certificateelement_text', 'disabled'));
    }
}
