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

namespace tool_certificate\local;

use tool_certificate\element_helper;
use tool_certificate\hook\collect_variables;

/**
 * The course's start and end dates, as certificate variables.
 *
 * Both dates are copied into the issue when it is created ({@see \tool_certificate\template::issue_certificate()}),
 * as the course data an activity stores with an issue is, so a later change of the course does not
 * rewrite a certificate already issued. An issue older than the copy reads the course as it is now.
 *
 * @package    tool_certificate
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class course_dates {
    /**
     * @var string the key of the copy in the issue's data; the colon keeps it apart from a custom field's short
     *     name, which {@see \tool_certificate\customfield\issue_handler::save_additional_data()} would fill from it
     */
    public const DATA_KEY = 'tool_certificate:coursedates';

    /**
     * Returns the dates to copy into a new issue of a course.
     *
     * @param int $courseid the course id
     * @return array|null ['startdate' => int, 'enddate' => int], or null for a missing course
     */
    public static function snapshot(int $courseid): ?array {
        global $DB;
        $course = $DB->get_record('course', ['id' => $courseid], 'id, startdate, enddate', IGNORE_MISSING);
        if (!$course) {
            return null;
        }
        return ['startdate' => (int) $course->startdate, 'enddate' => (int) $course->enddate];
    }

    /**
     * Reads the dates of an issue: its copy, or the course as it is now for an issue without one.
     *
     * @param \stdClass $issue the issue
     * @return array ['startdate' => int, 'enddate' => int], zeros when there is no course
     */
    public static function of_issue(\stdClass $issue): array {
        $data = json_decode((string) ($issue->data ?? ''), true);
        if (is_array($data) && isset($data[self::DATA_KEY]) && is_array($data[self::DATA_KEY])) {
            return [
                'startdate' => (int) ($data[self::DATA_KEY]['startdate'] ?? 0),
                'enddate' => (int) ($data[self::DATA_KEY]['enddate'] ?? 0),
            ];
        }
        if (!empty($issue->courseid) && ($dates = self::snapshot((int) $issue->courseid))) {
            return $dates;
        }
        return ['startdate' => 0, 'enddate' => 0];
    }

    /**
     * Declares `course:startdate` and `course:enddate`.
     *
     * @param collect_variables $hook the hook
     */
    public static function collect_variables(collect_variables $hook): void {
        $group = get_string('course');
        $formats = element_helper::get_date_formats();
        foreach (['startdate', 'enddate'] as $which) {
            $hook->add(new variable(
                'course:' . $which,
                get_string($which),
                $group,
                function (\stdClass $user, ?\stdClass $issue, bool $preview, string $format) use ($which): string {
                    if ($preview || $issue === null) {
                        $time = \core\di::get(\core\clock::class)->time();
                    } else {
                        $time = self::of_issue($issue)[$which];
                    }
                    return $time > 0 ? element_helper::format_date($time, $format) : '';
                },
                $formats
            ));
        }
    }
}
