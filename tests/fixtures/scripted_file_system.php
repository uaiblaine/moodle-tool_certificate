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
 * A file system that runs a step of the test each time a certificate is stored: what another request, or a failing disk,
 * does while its file is being written.
 *
 * A certificate's content is stored twice in a row, in the pool and then with its file: that is one step.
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
    /** @var int the certificates stored since the step was set */
    public static int $calls = 0;
    /** @var bool whether the step is running: what it stores itself runs no step */
    private static bool $running = false;
    /** @var string|null the content put in the pool whose file is still to come */
    private static ?string $pooled = null;
    /** @var string|null the hash of the last content of a certificate */
    public static ?string $lasthash = null;

    /**
     * Uses this file system from now on.
     *
     * @param callable $step receives the number of the call, from 1, before the content is stored
     */
    public static function install(callable $step): void {
        global $CFG;
        // Core stores the empty content of directories once in a process, with the first directory: it is no certificate.
        get_file_storage()->create_directory(\context_system::instance()->id, 'tool_certificate', 'scripted', 0, '/');
        self::$step = $step;
        self::$calls = 0;
        self::$pooled = null;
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
        if (self::$step && !self::$running && self::$pooled === $content) {
            self::$pooled = null;
        } else if (self::$step && !self::$running) {
            self::$running = true;
            try {
                (self::$step)(++self::$calls);
            } finally {
                self::$running = false;
            }
            self::$pooled = $content;
            self::$lasthash = \file_storage::hash_from_string($content);
        }
        return parent::add_file_from_string($content);
    }
}
