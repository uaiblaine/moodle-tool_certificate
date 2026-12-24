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

namespace tool_certificate\task;

use core\task\adhoc_task;
use tool_certificate\template;

/**
 *  Ad-hoc task to regenerate certificates
 *
 * @package   tool_certificate
 * @copyright 2025 Moodle Pty Ltd <support@moodle.com>
 * @author    2025 Tasio Bertomeu Gomez <tasio.bertomeu@moodle.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class regenerate_certificates extends adhoc_task {
    /**
     * @var int The new failures that end a run: past them the site is failing (its file store, its mail), not a
     *     certificate, and the rest waits for the next attempt
     */
    public const MAX_FAILURES = 100;

    /** @var string the key of an issue's data with the mark of the last regeneration that drew it ({@see self::get_mark()}) */
    public const DATA_DRAWN = 'tool_certificate:regenerated';

    /** @var string the key of an issue's data with the mark of the drawing that the last regeneration message was about */
    public const DATA_MESSAGED = 'tool_certificate:regenerationmessaged';

    /** @var int[]|null the mark of the attempt that runs ({@see self::get_mark()}) */
    private ?array $attemptmark = null;

    /**
     * Execute the task
     *
     * Each finished issue is recorded in the task's own data (the last id done, the ids that failed), so an attempt
     * after a failure or an interrupted run goes on from there: nobody is written to twice. An issue that fails does
     * not stop the ones after it; it is tried again, alone, by the next attempts core gives the task. What another
     * regeneration did since the request was made is passed over ({@see self::is_before()}).
     *
     * One mark, read when the attempt starts, goes to every certificate of it: the process keeps the settings, filters
     * and strings it has read, so a request made during the attempt cannot count on what is drawn after it either.
     *
     * @return void
     * @throws \moodle_exception regenerationfailed when an issue failed, so that core tries the task again
     */
    public function execute(): void {
        global $DB;

        $this->attemptmark = self::get_mark();
        $actiontype = $this->get_custom_data()->actiontype;
        $templateid = $this->get_custom_data()->templateid;
        $issueids = $this->get_custom_data()->issueids;
        $lastid = (int) ($this->get_custom_data()->lastid ?? 0);
        $failedids = array_map('intval', (array) ($this->get_custom_data()->failedids ?? []));

        if ($actiontype === 'regenerateall') {
            // A certificate issued after the request was drawn, and its holder written to, when it was issued.
            $maxissueid = (int) ($this->get_custom_data()->maxissueid ?? PHP_INT_MAX);
            $where = "templateid = :templateid AND archived = 0 AND id > :lastid AND id <= :maxissueid";
            $params = ['templateid' => $templateid, 'lastid' => $lastid, 'maxissueid' => $maxissueid];
        } else {
            [$insql, $params] = $DB->get_in_or_equal($issueids, SQL_PARAMS_NAMED);
            $where = "id $insql AND archived = 0 AND id > :lastid";
            $params['lastid'] = $lastid;
        }
        $numofissues = $DB->count_records_select('tool_certificate_issues', $where, $params) + count($failedids);
        mtrace("Regenerating users certificates. Number of certificates: $numofissues");

        foreach ($failedids as $issueid) {
            if ($this->regenerate($issueid)) {
                $failedids = array_values(array_diff($failedids, [$issueid]));
                $this->record_progress($lastid, $failedids);
            }
        }

        $newfailures = 0;
        $issues = $DB->get_recordset_select('tool_certificate_issues', $where, $params, 'id ASC', 'id');
        foreach ($issues as $issue) {
            $lastid = (int) $issue->id;
            if (!$this->regenerate($lastid)) {
                $failedids[] = $lastid;
                $newfailures++;
            }
            $this->record_progress($lastid, $failedids);
            if ($newfailures >= self::MAX_FAILURES) {
                break;
            }
        }
        $issues->close();

        if ($failedids) {
            throw new \moodle_exception('regenerationfailed', 'tool_certificate', '', count($failedids));
        }
    }

    /**
     * Regenerates one issue, read now: the list of a long run is as old as its start.
     *
     * @param int $issueid
     * @return bool false when it failed and is worth another attempt; true when it is done or there is nothing to do
     */
    private function regenerate(int $issueid): bool {
        global $DB;
        try {
            $issue = $DB->get_record('tool_certificate_issues', ['id' => $issueid, 'archived' => 0]);
            if (!$issue) {
                mtrace("Skipping issue $issueid: it no longer exists or is archived.");
                return true;
            }
            // The task runs as the user who queued it (see queue()), and asks again what the form decided for them.
            if (!template::can_regenerate_issue($issue)) {
                mtrace("Skipping issue $issueid: cannot issue certificate.");
                return true;
            }
            template::instance((int) $issue->templateid)
                ->create_issue_file($issue, true, (bool) $this->get_custom_data()->sendnotification, $this);
        } catch (\Throwable $e) {
            if ($e instanceof \dml_missing_record_exception && !$DB->record_exists('tool_certificate_issues', ['id' => $issueid])) {
                mtrace("Skipping issue $issueid: it was removed while its certificate was drawn.");
                return true;
            }
            mtrace("Issue $issueid failed: " . $e->getMessage());
            return false;
        }
        return true;
    }

    /**
     * Records how far the run got: in the task, which core saves when an attempt fails, and in its row, for a run that
     * ends without a word (a cron container replaced).
     *
     * The marks of the certificates do not stand in for it: core lets a process that started just before the request
     * take it, and none of its marks reaches the request ({@see self::is_before()}).
     *
     * @param int $lastid the last issue id done, or tried
     * @param int[] $failedids the ids tried that failed
     */
    private function record_progress(int $lastid, array $failedids): void {
        global $DB;
        $data = $this->get_custom_data();
        $data->lastid = $lastid;
        $data->failedids = $failedids;
        $this->set_custom_data($data);
        if ($this->get_id()) {
            $DB->set_field('task_adhoc', 'customdata', $this->get_custom_data_as_string(), ['id' => $this->get_id()]);
        }
    }

    /**
     * Whether this request was made before a regeneration, by any route: before its process started, and before its mark
     * was read.
     *
     * @param int[] $mark the mark of that regeneration ({@see self::get_mark()})
     * @return bool
     */
    public function is_before(array $mark): bool {
        if (!$this->get_id()) {
            return false;
        }
        [$taskid, $time] = $mark;
        // The time refuses a process that started before the request, whatever it drew since, and a mark whose ids are of
        // another sequence (a database moved to another server, an issue restored from another site). The ids order the
        // two within a second.
        return $taskid >= $this->get_id() && $time >= ($this->get_custom_data()->timerequested ?? 0);
    }

    /**
     * The mark of the attempt that runs, for every certificate it draws.
     *
     * @return int[]|null null when no attempt has begun
     */
    public function get_attempt_mark(): ?array {
        return $this->attemptmark;
    }

    /**
     * The mark of a regeneration by this process: the last task in the queue now, and when the process started.
     *
     * The time is the age of what the process knows: it holds the site's settings as it read them at its start, so it is
     * that, and not the moment of a drawing, that tells which of two drawings is the newer one. A request still to be
     * done is in the queue, so the mark's id reaches the request's only when the request was made before the mark was
     * read. Two times could not tell which came first within a second.
     *
     * @return int[] the task's id and the time
     */
    public static function get_mark(): array {
        global $DB;
        return [(int) $DB->get_field_sql('SELECT MAX(id) FROM {task_adhoc}'), (int) $_SERVER['REQUEST_TIME']];
    }

    /**
     * Queue the task for the next run.
     *
     * Every request is a run of its own, also one that repeats or overlaps another: what does not repeat is decided for
     * each certificate, when its turn comes ({@see self::is_before()}).
     *
     * The cron processes that run now end after their current task, and one that starts later takes the request: they
     * hold the site's settings as they were when they read them, and the request may follow a correction of one.
     *
     * @param string $actiontype
     * @param int $templateid
     * @param array $issueids
     * @param bool $sendnotification
     */
    public static function queue(string $actiontype, int $templateid, array $issueids, bool $sendnotification): void {
        global $DB, $USER;
        $task = new self();
        $task->set_custom_data((object)[
            'actiontype' => $actiontype,
            'templateid' => $templateid,
            'issueids' => $issueids,
            'sendnotification' => $sendnotification,
            'maxissueid' => (int) $DB->get_field_sql('SELECT MAX(id) FROM {tool_certificate_issues}'),
            'timerequested' => time(),
        ]);
        $task->set_component('tool_certificate');
        $task->set_userid((int) $USER->id);
        // Before the task is in the queue, where a process that runs now could take it first.
        \core\task\manager::clear_static_caches();
        \core\task\manager::queue_adhoc_task($task);
    }
}
