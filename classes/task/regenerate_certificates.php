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

    /**
     * Execute the task
     *
     * Each finished issue is recorded in the task's own data (the last id done, the ids that failed), so an attempt
     * after a failure or an interrupted run goes on from there: nobody is written to twice. An issue that fails does
     * not stop the ones after it; it is tried again, alone, by the next attempts core gives the task.
     *
     * @return void
     * @throws \moodle_exception regenerationfailed when an issue failed, so that core tries the task again
     */
    public function execute(): void {
        global $DB;

        $actiontype = $this->get_custom_data()->actiontype;
        $templateid = $this->get_custom_data()->templateid;
        $issueids = $this->get_custom_data()->issueids;
        $lastid = (int) ($this->get_custom_data()->lastid ?? 0);
        $failedids = array_map('intval', (array) ($this->get_custom_data()->failedids ?? []));

        if ($actiontype === 'regenerateall') {
            $where = "templateid = :templateid AND archived = 0 AND id > :lastid";
            $params = ['templateid' => $templateid, 'lastid' => $lastid];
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
            if ($this->is_requested_again()) {
                mtrace(count($failedids) . " certificates failed: they are left to a later request for the same certificates.");
                return;
            }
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
                ->create_issue_file($issue, true, (bool) $this->get_custom_data()->sendnotification);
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
     * Queue the task for the next run.
     *
     * The same request waiting for its first run is not queued again. Any other request is a run of its own: core would
     * answer it with the row of an earlier one, which goes on from the progress recorded there (it finds the row by what
     * was first queued) and leaves the certificates already done as they are. The new run does all that an unfinished
     * run of the same request has left, so that one is withdrawn: its next attempt would write to its holders again.
     *
     * @param string $actiontype
     * @param int $templateid
     * @param array $issueids
     * @param bool $sendnotification
     */
    public static function queue(string $actiontype, int $templateid, array $issueids, bool $sendnotification): void {
        global $USER;
        $task = new self();
        $task->set_custom_data((object)[
            'actiontype' => $actiontype,
            'templateid' => $templateid,
            'issueids' => $issueids,
            'sendnotification' => $sendnotification,
        ]);
        $task->set_component('tool_certificate');
        $task->set_userid((int) $USER->id);
        $waits = false;
        $unfinished = [];
        foreach ($task->get_same_requests() as $earlier) {
            $started = $earlier->get_timestarted() || isset($earlier->get_custom_data()->lastid);
            if (!$started && $earlier->get_attempts_available() > 0) {
                $waits = true;
            } else {
                $unfinished[] = (int) $earlier->get_id();
            }
        }
        if (!$waits) {
            \core\task\manager::queue_adhoc_task($task);
        }
        array_map([self::class, 'withdraw'], $unfinished);
    }

    /**
     * The queued tasks of this task's user that ask for the same as this one, itself included when it is queued.
     *
     * The order of the issue ids is no part of the request: the renew form sends them as the database returns the rows.
     *
     * @return self[]
     */
    private function get_same_requests(): array {
        $request = function (self $task): string {
            $data = $task->get_custom_data();
            $issueids = $data->issueids;
            sort($issueids);
            return json_encode([$data->actiontype, $data->templateid, $issueids, $data->sendnotification]);
        };
        return array_filter(
            \core\task\manager::get_adhoc_tasks(self::class),
            fn(self $task): bool => (int) $task->get_userid() === (int) $this->get_userid() && $request($task) === $request($this)
        );
    }

    /**
     * Whether the same request was made again while this one ran, and its run is still to end: it does every certificate
     * from the beginning, the ones that failed here too.
     *
     * @return bool
     */
    private function is_requested_again(): bool {
        if (!$this->get_id()) {
            return false;
        }
        foreach ($this->get_same_requests() as $later) {
            if ((int) $later->get_id() > (int) $this->get_id() && $later->get_attempts_available() > 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * Takes an unfinished run out of the queue, unless it is running: cron holds the task's lock from before it reads
     * the row until the attempt ends. {@see self::is_requested_again()} answers for one that runs.
     *
     * @param int $taskid
     */
    private static function withdraw(int $taskid): void {
        $lock = \core\lock\lock_config::get_lock_factory('cron')->get_lock('adhoc_' . $taskid, 0);
        if (!$lock) {
            return;
        }
        try {
            \core\task\manager::delete_adhoc_task($taskid);
        } finally {
            $lock->release();
        }
    }
}
