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

namespace tool_certificate;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/filestorage/file_system.php');
require_once($CFG->libdir . '/filestorage/file_system_filedir.php');

/**
 * A file system that runs a step of the test each time a content is stored: what another request, or a failing disk,
 * does while a certificate's file is being written.
 *
 * Use with $CFG->alternative_file_system_class and get_file_storage(true).
 *
 * @package    tool_certificate
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scripted_file_system extends \file_system_filedir {
    /** @var callable|null receives the number of the call, from 1, before the content is stored */
    public static $step = null;
    /** @var int the contents stored since the step was set */
    public static int $calls = 0;
    /** @var bool whether the step is running: what it stores itself runs no step */
    private static bool $running = false;

    /**
     * Uses this file system from now on.
     *
     * @param callable $step receives the number of the call, from 1, before the content is stored
     */
    public static function install(callable $step): void {
        global $CFG;
        self::$step = $step;
        self::$calls = 0;
        $CFG->alternative_file_system_class = self::class;
        get_file_storage(true);
    }

    /**
     * Goes back to the site's file system.
     */
    public static function uninstall(): void {
        global $CFG;
        self::$step = null;
        unset($CFG->alternative_file_system_class);
        get_file_storage(true);
    }

    #[\Override]
    public function add_file_from_string($content) {
        if (self::$step && !self::$running) {
            self::$running = true;
            try {
                (self::$step)(++self::$calls);
            } finally {
                self::$running = false;
            }
        }
        return parent::add_file_from_string($content);
    }
}
