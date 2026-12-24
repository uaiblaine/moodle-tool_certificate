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

use tool_certificate_generator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use tool_certificate\scripted_file_system;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/scripted_file_system.php');

/**
 *  Test for regenerate certificates Ad-hoc task
 *
 * @package   tool_certificate
 * @copyright 2025 Moodle Pty Ltd <support@moodle.com>
 * @author    2025 Tasio Bertomeu Gomez <tasio.bertomeu@moodle.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[Group('tool_certificate')]
#[CoversClass(regenerate_certificates::class)]
final class regenerate_certificates_test extends \advanced_testcase {
    /** @var tool_certificate_generator */
    protected $certgenerator;

    /**
     * Test set up.
     */
    public function setUp(): void {
        parent::setUp();
        $this->certgenerator = self::getDataGenerator()->get_plugin_generator('tool_certificate');
    }

    /**
     * The site's file system comes back, whatever a test did to it.
     */
    public function tearDown(): void {
        scripted_file_system::uninstall();
        parent::tearDown();
    }

    /**
     * Test execute() method for bulk certificate regeneration.
     */
    public function test_execute(): void {
        global $DB;
        $this->resetAfterTest();

        // Set current user to admin for required capabilities.
        $this->setAdminUser();

        // Create the certificate.
        $template1 = $this->certgenerator->create_template((object)['name' => 'Certificate 1']);
        $template2 = $this->certgenerator->create_template((object)['name' => 'Certificate 2']);

        // Create some certificate issues for those templates.
        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();
        $user3 = $this->getDataGenerator()->create_user();
        $user4 = $this->getDataGenerator()->create_user();
        $issue1 = $this->certgenerator->issue($template1, $user1);
        $issue2 = $this->certgenerator->issue($template1, $user2);
        $issue3 = $this->certgenerator->issue($template1, $user3);
        $issue4 = $this->certgenerator->issue($template2, $user4);

        // Run the adhoc task data for all users.
        $task = new regenerate_certificates();
        $task->set_custom_data((object)[
            'actiontype' => 'regenerateall',
            'templateid' => $template1->get_id(),
            'issueids' => [],
            'sendnotification' => true,
        ]);
        ob_start();
        $task->execute();
        $out = ob_get_clean();
        $this->assertEquals(
            'Regenerating users certificates. Number of certificates: 3' . PHP_EOL,
            $out
        );

        // Run the adhoc task data for a list of users.
        $task = new regenerate_certificates();
        $task->set_custom_data((object)[
            'actiontype' => 'regenerateselectedusers',
            'templateid' => $template1->get_id(),
            'issueids' => [$issue1->id, $issue2->id],
            'sendnotification' => true,
        ]);
        ob_start();
        $task->execute();
        $out = ob_get_clean();
        $this->assertEquals(
            'Regenerating users certificates. Number of certificates: 2' . PHP_EOL,
            $out
        );

        // Check user without permissions.
        $this->setGuestUser();

        // Run the adhoc task data for a list of users.
        $task = new regenerate_certificates();
        $task->set_custom_data((object)[
            'actiontype' => 'regenerateselectedusers',
            'templateid' => $template1->get_id(),
            'issueids' => [$issue1->id],
            'sendnotification' => true,
        ]);
        ob_start();
        $task->execute();
        $out = ob_get_clean();
        $this->assertEquals(
            'Regenerating users certificates. Number of certificates: 1' . PHP_EOL .
            "Skipping issue $issue1->id: cannot issue certificate." . PHP_EOL,
            $out
        );
    }

    /**
     * Queues a regeneration of every issue of a template, with messages, as the renew form does.
     *
     * @param \tool_certificate\template $template
     */
    private function queue_all(\tool_certificate\template $template): void {
        regenerate_certificates::queue('regenerateall', (int) $template->get_id(), [], true);
    }

    /**
     * What comes next is another process, of cron or of the web, with the site's settings of its start.
     *
     * @param int|null $time when it started; null for a moment after every process before it, and not before now
     */
    private function start_process(?int $time = null): void {
        $_SERVER['REQUEST_TIME'] = $time ?? max(time(), $_SERVER['REQUEST_TIME'] + 1);
    }

    /**
     * Runs the queued task once, as a new process of cron does: a failure puts it back in the queue.
     *
     * @param int|null $processstart when that process started ({@see self::start_process()})
     * @return string|null the failure's error code, null when the task ended well or none is queued
     */
    private function run_queued(?int $processstart = null): ?string {
        $clock = \core\di::get(\core\clock::class);
        $task = \core\task\manager::get_next_adhoc_task($clock->time() + YEARSECS, false, regenerate_certificates::class);
        if (!$task) {
            return null;
        }
        $this->start_process($processstart);
        ob_start();
        try {
            $task->execute();
            \core\task\manager::adhoc_task_complete($task);
            return null;
        } catch (\moodle_exception $e) {
            \core\task\manager::adhoc_task_failed($task);
            return $e->errorcode;
        } finally {
            ob_end_clean();
        }
    }

    /**
     * Runs the queue until nothing in it has an attempt left to make.
     */
    private function run_everything_queued(): void {
        global $DB;
        for ($i = 0; $i < 10; $i++) {
            if (!$DB->record_exists_select('task_adhoc', 'component = ? AND attemptsavailable > 0', ['tool_certificate'])) {
                return;
            }
            $this->run_queued();
        }
        $this->fail('The queue does not empty.');
    }

    /**
     * The holder of a certificate who was deleted, and whose context core cleaned, stops nobody else's: the picture is
     * left out.
     */
    public function test_a_deleted_holder_stops_nobody(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $template = $this->certgenerator->create_template((object) ['name' => 'Picture']);
        $page = $this->certgenerator->create_page($template);
        $this->certgenerator->create_element($page->get_id(), 'userpicture', ['name' => 'Face', 'width' => 10, 'height' => 10]);
        $template = \tool_certificate\template::instance($template->get_id());
        $sink = $this->redirectMessages();
        $users = [];
        $issues = [];
        for ($i = 0; $i < 3; $i++) {
            $users[$i] = $this->getDataGenerator()->create_user();
            $issues[$i] = $this->certgenerator->issue($template, $users[$i]);
        }
        delete_user($users[1]);
        \context_helper::cleanup_instances();
        $this->assertFalse(\context_user::instance($users[1]->id, IGNORE_MISSING));
        $before = array_map(fn($issue) => $this->file_id((int) $issue->id), $issues);
        $sink->clear();

        $this->queue_all($template);
        $this->assertNull($this->run_queued());
        $this->assertSame(0, $DB->count_records('task_adhoc', ['component' => 'tool_certificate']));
        foreach ($issues as $i => $issue) {
            $this->assertNotNull($this->file_id((int) $issue->id));
            $this->assertNotSame($before[$i], $this->file_id((int) $issue->id));
        }
        // The deleted account gets no message, the others one each.
        $this->assertEquals([$users[0]->id, $users[2]->id], array_column($sink->get_messages(), 'useridto'));
    }

    /**
     * The id of an issue's stored PDF, which a regeneration replaces.
     *
     * @param int $issueid
     * @return int|null
     */
    private function file_id(int $issueid): ?int {
        $files = get_file_storage()
            ->get_area_files(\context_system::instance()->id, 'tool_certificate', 'issues', $issueid, 'id', false);
        return $files ? (int) reset($files)->get_id() : null;
    }

    /**
     * An issue that fails does not stop the ones after it, and the next attempt takes that one alone: nobody gets a
     * second message. The failed one keeps its stored PDF meanwhile.
     *
     * The task's own record decides it, not the marks of the certificates: core lets a cron process that started just
     * before the request take it, and what such a process drew does not stand for the request.
     */
    public function test_an_attempt_after_a_failure_repeats_nobody(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $template = $this->certgenerator->create_template((object) ['name' => 'Many']);
        $sink = $this->redirectMessages();
        $users = [];
        $issueids = [];
        for ($i = 0; $i < 3; $i++) {
            $users[$i] = $this->getDataGenerator()->create_user();
            $issueids[$i] = (int) $this->certgenerator->issue($template, $users[$i])->id;
        }
        $sink->clear();
        $this->queue_all($template);

        // The name was corrected since, and the second file cannot be stored: the stored PDF stays.
        $DB->set_field('user', 'lastname', 'Corrected', ['id' => $users[1]->id]);
        $stored = $this->file_id($issueids[1]);
        $this->assertNotNull($stored);
        scripted_file_system::install(
            fn(int $call) => $call === 2 ? throw new \moodle_exception('storedfileproblem', 'error') : null
        );
        $this->assertSame('regenerationfailed', $this->run_queued(time() - MINSECS));
        $this->assertSame($stored, $this->file_id($issueids[1]));
        $this->assertSame(3, scripted_file_system::$calls);
        $this->assertEquals([$users[0]->id, $users[2]->id], array_column($sink->get_messages(), 'useridto'));
        $sink->clear();

        // Core kept the task for another attempt, which regenerates the one left.
        $this->assertSame(1, $DB->count_records('task_adhoc', ['component' => 'tool_certificate']));
        scripted_file_system::install(fn() => null);
        $this->assertNull($this->run_queued());
        $this->assertSame(1, scripted_file_system::$calls);
        $this->assertEquals([$users[1]->id], array_column($sink->get_messages(), 'useridto'));
        $this->assertSame(0, $DB->count_records('task_adhoc', ['component' => 'tool_certificate']));
        scripted_file_system::uninstall();
    }

    /**
     * A certificate whose stored PDF is gone is regenerated as any other: the row takes the name the PDF prints, and the
     * event is logged. Drawing one that is only missing is no regeneration.
     */
    public function test_a_certificate_without_its_pdf_is_regenerated_whole(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $template = $this->certgenerator->create_template((object) ['name' => 'Many']);
        $this->redirectMessages();
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Ana', 'lastname' => 'Old']);
        $issue = $this->certgenerator->issue($template, $user);
        $DB->set_field('user', 'lastname', 'New', ['id' => $user->id]);
        $lose = fn() => get_file_storage()
            ->delete_area_files(\context_system::instance()->id, 'tool_certificate', 'issues', $issue->id);
        $name = fn(): string => json_decode($DB->get_field('tool_certificate_issues', 'data', ['id' => $issue->id]))->userfullname;
        $regenerated = fn(\phpunit_event_sink $sink): array => array_values(array_map(
            fn($event): int => (int) $event->objectid,
            array_filter(
                $sink->get_events(),
                fn($event): bool => $event instanceof \tool_certificate\event\certificate_regenerated
            )
        ));

        $lose();
        $events = $this->redirectEvents();
        $template->get_issue_file($DB->get_record('tool_certificate_issues', ['id' => $issue->id]));
        $this->assertSame([], $regenerated($events));
        $this->assertSame('Ana Old', $name());

        $lose();
        $this->queue_all($template);
        $this->assertNull($this->run_queued());
        $this->assertNotNull($this->file_id((int) $issue->id));
        $this->assertSame([(int) $issue->id], $regenerated($events));
        $this->assertSame('Ana New', $name());
    }

    /**
     * Issues three certificates of a template, and lets one request for all of them, with messages, fail at the second.
     *
     * @return array the template, the issue ids, the holders' ids and the sink of messages, empty
     */
    private function three_certificates_and_a_failed_run(): array {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $template = $this->certgenerator->create_template((object) ['name' => 'Many']);
        $sink = $this->redirectMessages();
        $issueids = [];
        $userids = [];
        for ($i = 0; $i < 3; $i++) {
            $userids[$i] = (int) $this->getDataGenerator()->create_user()->id;
            $issueids[$i] = (int) $this->certgenerator->issue($template, (object) ['id' => $userids[$i]])->id;
        }
        $this->queue_all($template);
        scripted_file_system::install(
            fn(int $call) => $call === 2 ? throw new \moodle_exception('storedfileproblem', 'error') : null
        );
        $this->assertSame('regenerationfailed', $this->run_queued());
        scripted_file_system::uninstall();
        $sink->clear();
        return [$template, $issueids, $userids, $sink];
    }

    /**
     * The holders written to since the sink was cleared, in the order of their ids.
     *
     * @param \phpunit_message_sink $sink
     * @return int[]
     */
    private function written_to(\phpunit_message_sink $sink): array {
        $userids = array_map('intval', array_column($sink->get_messages(), 'useridto'));
        sort($userids);
        return $userids;
    }

    /**
     * Whatever else regenerates certificates while a request waits for its retry, the retry writes to nobody that the
     * other one wrote to, and still does the certificates the other one left.
     *
     * @param string $other what the other request is
     * @param int[] $covered the certificates it does, 0 to 2
     */
    #[DataProvider('overlapping_requests_provider')]
    public function test_overlapping_requests_write_once_to_each_holder(string $other, array $covered): void {
        global $DB;
        [$template, $issueids, $userids, $sink] = $this->three_certificates_and_a_failed_run();
        $first = $DB->get_record('task_adhoc', ['component' => 'tool_certificate'], '*', MUST_EXIST);
        $this->assertSame([$issueids[1]], json_decode($first->customdata)->failedids);
        $before = array_map(fn(int $issueid) => $this->file_id($issueid), $issueids);

        $ids = array_map(fn(int $i): int => $issueids[$i], $covered);
        $this->start_process();
        if ($other === 'single') {
            $issue = $DB->get_record('tool_certificate_issues', ['id' => $ids[0]]);
            \tool_certificate\template::instance($template->get_id())->create_issue_file($issue, true, true);
        } else if ($other === 'selection') {
            regenerate_certificates::queue('regenerateselectedusers', 0, $ids, true);
        } else {
            if ($other === 'another user') {
                $manager = $this->getDataGenerator()->create_user();
                $this->getDataGenerator()->role_assign('manager', $manager->id);
                $this->setUser($manager);
            }
            $this->queue_all($template);
        }
        $this->run_everything_queued();

        $expected = array_unique(array_merge([1], $covered));
        sort($expected);
        $this->assertSame(array_map(fn(int $i): int => $userids[$i], $expected), $this->written_to($sink));
        foreach ($issueids as $i => $issueid) {
            $this->assertNotNull($this->file_id($issueid));
            $this->assertSame(in_array($i, $expected, true), $before[$i] !== $this->file_id($issueid), "certificate {$i}");
        }
        $this->assertSame(0, $DB->count_records('task_adhoc', ['component' => 'tool_certificate']));
    }

    /**
     * What overlaps a request that failed at the second of three certificates.
     *
     * @return array
     */
    public static function overlapping_requests_provider(): array {
        return [
            'the same request' => ['the same', [0, 1, 2]],
            'the same request of another user' => ['another user', [0, 1, 2]],
            'the same certificates, selected' => ['selection', [2, 0, 1]],
            'fewer certificates' => ['selection', [0, 1]],
            'other certificates' => ['selection', [0]],
            'the one that failed, by its own action' => ['single', [1]],
        ];
    }

    /**
     * A regeneration that wrote to nobody does not stand in for a request with messages, and one with messages does for
     * a request without.
     */
    public function test_a_regeneration_without_a_message_leaves_the_message_to_the_request(): void {
        global $DB;
        [$template, $issueids, $userids, $sink] = $this->three_certificates_and_a_failed_run();
        $issue = fn(int $i): \stdClass => $DB->get_record('tool_certificate_issues', ['id' => $issueids[$i]]);
        $failed = $this->file_id($issueids[1]);
        $this->start_process();
        $template->create_issue_file($issue(1), true, false);
        $this->assertSame([], $this->written_to($sink));
        $file = $this->file_id($issueids[1]);
        $this->assertNotSame($failed, $file);
        $this->run_everything_queued();
        $this->assertSame([$userids[1]], $this->written_to($sink));
        // The message goes with a PDF of the process that sends it, which started after that drawing.
        $this->assertNotSame($file, $this->file_id($issueids[1]));

        // The other way round: what was drawn since is left as it is, with a message or without. Control: the third.
        $before = array_map(fn(int $issueid) => $this->file_id($issueid), $issueids);
        regenerate_certificates::queue('regenerateall', (int) $template->get_id(), [], false);
        $this->start_process();
        $template->create_issue_file($issue(0), true, true);
        $template->create_issue_file($issue(1), true, false);
        $drawn = [$this->file_id($issueids[0]), $this->file_id($issueids[1])];
        $this->assertNotSame($before[0], $drawn[0]);
        $this->assertNotSame($before[1], $drawn[1]);
        $this->run_everything_queued();
        $this->assertSame($drawn, [$this->file_id($issueids[0]), $this->file_id($issueids[1])]);
        $this->assertNotSame($before[2], $this->file_id($issueids[2]));
    }

    /**
     * A message that did not go out is still owed: the retry writes to that holder, also when the PDF was drawn since.
     */
    public function test_a_message_that_did_not_go_out_is_sent_by_the_retry(): void {
        global $DB;
        [$template, $issueids, $userids, $sink] = $this->three_certificates_and_a_failed_run();
        // The holder's account is deleted while another regeneration writes to them, and restored afterwards.
        $DB->set_field('user', 'deleted', 1, ['id' => $userids[1]]);
        $issue = $DB->get_record('tool_certificate_issues', ['id' => $issueids[1]]);
        $this->start_process();
        $template->create_issue_file($issue, true, true);
        $this->assertSame([], $this->written_to($sink));
        $DB->set_field('user', 'deleted', 0, ['id' => $userids[1]]);

        $this->run_everything_queued();
        $this->assertSame([$userids[1]], $this->written_to($sink));
    }

    /**
     * A request made while another runs draws again everything that run draws, also what it drew after the request: the
     * process kept the site's settings of its start, and the request may be there because one was corrected.
     */
    public function test_a_request_made_during_a_run_draws_again_all_of_that_run(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $template = $this->certgenerator->create_template((object) ['name' => 'Many']);
        $sink = $this->redirectMessages();
        $issueids = [];
        $userids = [];
        for ($i = 0; $i < 3; $i++) {
            $userids[$i] = (int) $this->getDataGenerator()->create_user()->id;
            $issueids[$i] = (int) $this->certgenerator->issue($template, (object) ['id' => $userids[$i]])->id;
        }
        $sink->clear();
        $this->queue_all($template);
        // The run's process starts at a time no request of this test reaches: only the order in the queue tells.
        $this->start_process(time() + MINSECS);
        scripted_file_system::install(fn(int $call) => $call === 2 ? $this->queue_all($template) : null);
        $this->assertNull($this->run_queued());
        $this->assertSame(1, $DB->count_records('task_adhoc', ['component' => 'tool_certificate']));
        $this->assertSame($userids, $this->written_to($sink));
        $drawn = array_map(fn(int $issueid) => $this->file_id($issueid), $issueids);
        $sink->clear();

        // The third was drawn after the second request, by the run that began before it.
        $this->run_everything_queued();
        $this->assertSame($userids, $this->written_to($sink));
        foreach ($issueids as $i => $issueid) {
            $this->assertNotSame($drawn[$i], $this->file_id($issueid), "certificate {$i}");
        }

        // Control: two requests made before either runs draw each certificate once.
        $sink->clear();
        $this->queue_all($template);
        $this->queue_all($template);
        $this->run_everything_queued();
        $this->assertSame($userids, $this->written_to($sink));
    }

    /**
     * Two requests with messages that wait in the queue together write once to each holder, also to one whose certificate
     * was regenerated between the two without a message: the first draws it again, and its message is about a PDF that
     * the second request asks for too.
     *
     * @param bool $queued whether the regeneration between the two is a queued run, not the action of one certificate
     */
    #[DataProvider('silent_regeneration_provider')]
    public function test_a_silent_regeneration_between_two_requests_repeats_no_message(bool $queued): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $template = $this->certgenerator->create_template((object) ['name' => 'Many']);
        $sink = $this->redirectMessages();
        $issueids = [];
        $userids = [];
        for ($i = 0; $i < 2; $i++) {
            $userids[$i] = (int) $this->getDataGenerator()->create_user()->id;
            $issueids[$i] = (int) $this->certgenerator->issue($template, (object) ['id' => $userids[$i]])->id;
        }
        $sink->clear();
        $this->queue_all($template);
        $first = $DB->get_field('task_adhoc', 'id', ['component' => 'tool_certificate'], MUST_EXIST);

        $before = $this->file_id($issueids[1]);
        if ($queued) {
            $DB->set_field('task_adhoc', 'nextruntime', time() + HOURSECS, ['id' => $first]);
            regenerate_certificates::queue('regenerateselectedusers', 0, [$issueids[1]], false);
            $this->assertNull($this->run_queued());
            $DB->set_field('task_adhoc', 'nextruntime', 1, ['id' => $first]);
        } else {
            $this->start_process();
            $template->create_issue_file($DB->get_record('tool_certificate_issues', ['id' => $issueids[1]]), true);
        }
        $silent = $this->file_id($issueids[1]);
        $this->assertNotSame($before, $silent);
        $this->assertSame([], $this->written_to($sink));

        $this->queue_all($template);
        $this->assertNull($this->run_queued());
        $this->assertFalse($DB->record_exists('task_adhoc', ['id' => $first]));
        $this->assertSame($userids, $this->written_to($sink));
        $sent = array_map(fn(int $issueid) => $this->file_id($issueid), $issueids);

        $sink->clear();
        $this->run_everything_queued();
        $this->assertSame([], $this->written_to($sink));
        $this->assertSame($sent, array_map(fn(int $issueid) => $this->file_id($issueid), $issueids));
        $this->assertNotSame($silent, $sent[1]);

        // Control: a request made after the message writes again.
        $this->queue_all($template);
        $this->run_everything_queued();
        $this->assertSame($userids, $this->written_to($sink));
    }

    /**
     * What regenerates a certificate without a message.
     *
     * @return array
     */
    public static function silent_regeneration_provider(): array {
        return ['the action of one certificate' => [false], 'a queued run' => [true]];
    }

    /**
     * What a process draws after a request does not stand in for it when the process started before: it holds the
     * settings of its start, and the request may follow a correction of one. Control: a process that starts afterwards.
     */
    public function test_an_older_process_does_no_later_request(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $template = $this->certgenerator->create_template((object) ['name' => 'Many']);
        $sink = $this->redirectMessages();
        $userid = (int) $this->getDataGenerator()->create_user()->id;
        $issueid = (int) $this->certgenerator->issue($template, (object) ['id' => $userid])->id;
        $request = function (?int $processstart) use ($DB, $template, $issueid, $sink): array {
            $this->queue_all($template);
            $this->start_process($processstart);
            $template->create_issue_file($DB->get_record('tool_certificate_issues', ['id' => $issueid]), true, true);
            $file = $this->file_id($issueid);
            $sink->clear();
            $this->run_everything_queued();
            return [$file !== $this->file_id($issueid), $this->written_to($sink)];
        };
        $this->assertSame([true, [$userid]], $request(time() - MINSECS));
        $this->assertSame([false, []], $request(null));
    }

    /**
     * A run leaves the PDF of a process that started after its own as it is, and the message it sends about it counts as
     * that drawing's: a later request the drawing already covers writes to nobody again.
     */
    public function test_a_run_sends_the_newer_pdf_and_later_requests_know(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $template = $this->certgenerator->create_template((object) ['name' => 'Many']);
        $sink = $this->redirectMessages();
        $issueids = [];
        $userids = [];
        for ($i = 0; $i < 2; $i++) {
            $userids[$i] = (int) $this->getDataGenerator()->create_user()->id;
            $issueids[$i] = (int) $this->certgenerator->issue($template, (object) ['id' => $userids[$i]])->id;
        }
        $sink->clear();
        $this->queue_all($template);

        // While the run does the first, a second request is made and the other certificate regenerated on its own.
        $file = null;
        scripted_file_system::install(function (int $call) use (&$file, $template, $issueids): void {
            global $DB;
            if ($call === 1) {
                $this->queue_all($template);
                $issue = $DB->get_record('tool_certificate_issues', ['id' => $issueids[1]]);
                $this->start_process();
                $file = (int) $template->create_issue_file($issue, true, false)->get_id();
            }
        });
        $this->assertNull($this->run_queued());
        scripted_file_system::uninstall();
        $this->assertSame($userids, $this->written_to($sink));
        $this->assertNotNull($file);
        $this->assertSame($file, $this->file_id($issueids[1]));

        // Control: the first, drawn by the run that began before the second request, is done again with its message.
        $first = $this->file_id($issueids[0]);
        $sink->clear();
        $this->run_everything_queued();
        $this->assertSame([$userids[0]], $this->written_to($sink));
        $this->assertNotSame($first, $this->file_id($issueids[0]));
        $this->assertSame($file, $this->file_id($issueids[1]));
        $this->assertSame(0, $DB->count_records('task_adhoc', ['component' => 'tool_certificate']));
    }

    /**
     * The action of one certificate that waited for its lock follows the same rule: what a process that started after its
     * own did is neither drawn over nor written about twice. Control: the marks of an earlier process.
     */
    public function test_an_action_that_waited_keeps_what_began_after_it(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $template = $this->certgenerator->create_template((object) ['name' => 'Many']);
        $sink = $this->redirectMessages();
        $userid = (int) $this->getDataGenerator()->create_user()->id;
        $issueid = (int) $this->certgenerator->issue($template, (object) ['id' => $userid])->id;
        // The wait itself needs two processes: the marks another one leaves meanwhile stand for it.
        $regenerate = function (int $drawn, int $messaged) use ($DB, $template, $issueid, $sink): array {
            $DB->set_field('tool_certificate_issues', 'data', json_encode([
                regenerate_certificates::DATA_DRAWN => [0, $drawn],
                regenerate_certificates::DATA_MESSAGED => [0, $messaged],
            ]), ['id' => $issueid]);
            $file = $this->file_id($issueid);
            $sink->clear();
            $template->create_issue_file($DB->get_record('tool_certificate_issues', ['id' => $issueid]), true, true);
            return [$file !== $this->file_id($issueid), $this->written_to($sink)];
        };
        $this->start_process();
        $later = time() + HOURSECS;
        $earlier = time() - HOURSECS;
        $this->assertSame([false, []], $regenerate($later, $later));
        $this->assertSame([false, [$userid]], $regenerate($later, $earlier));
        $this->assertSame([true, [$userid]], $regenerate($earlier, $earlier));
    }

    /**
     * A cron process that was running when the request was made, with the site's settings of its start, leaves the
     * request to a process that starts afterwards.
     */
    public function test_a_request_is_left_to_a_cron_process_that_starts_after_it(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $template = $this->certgenerator->create_template((object) ['name' => 'Many']);
        $sink = $this->redirectMessages();
        $user = $this->getDataGenerator()->create_user();
        $this->certgenerator->issue($template, $user);
        $sink->clear();
        $cron = function (int $processstart): void {
            ob_start();
            try {
                \core\cron::run_adhoc_tasks(time(), 0, false, $processstart, null, regenerate_certificates::class);
            } finally {
                ob_end_clean();
            }
        };

        $this->queue_all($template);
        $cron(time() - MINSECS);
        $this->assertSame([], $this->written_to($sink));
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(regenerate_certificates::class));

        $cron(time());
        $this->assertSame([(int) $user->id], $this->written_to($sink));
        $this->assertCount(0, \core\task\manager::get_adhoc_tasks(regenerate_certificates::class));
    }

    /**
     * A certificate issued after the request is no part of it: its holder was written to when it was issued.
     */
    public function test_a_certificate_issued_after_the_request_is_left_alone(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $template = $this->certgenerator->create_template((object) ['name' => 'Many']);
        $sink = $this->redirectMessages();
        $before = $this->getDataGenerator()->create_user();
        $after = $this->getDataGenerator()->create_user();
        $this->certgenerator->issue($template, $before);
        $this->queue_all($template);
        $issue = $this->certgenerator->issue($template, $after);
        $file = $this->file_id((int) $issue->id);
        $this->assertCount(2, $sink->get_messages());
        $sink->clear();

        $this->run_everything_queued();
        $this->assertSame([(int) $before->id], $this->written_to($sink));
        $this->assertSame($file, $this->file_id((int) $issue->id));
    }

    /**
     * A mark from another sequence of task ids (the database was moved, the issue restored from another site) is older
     * than the request, however high its id: the certificate is drawn. Control: the same mark with today's time.
     */
    public function test_a_mark_of_another_sequence_stops_no_request(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $template = $this->certgenerator->create_template((object) ['name' => 'Many']);
        $sink = $this->redirectMessages();
        $users = [$this->getDataGenerator()->create_user(), $this->getDataGenerator()->create_user()];
        $high = 1000000000;
        foreach ([time() - DAYSECS, time() + DAYSECS] as $i => $time) {
            $issue = $this->certgenerator->issue($template, $users[$i]);
            $data = json_encode(array_fill_keys(
                [regenerate_certificates::DATA_DRAWN, regenerate_certificates::DATA_MESSAGED],
                [$high, $time]
            ));
            $DB->set_field('tool_certificate_issues', 'data', $data, ['id' => $issue->id]);
        }
        $sink->clear();
        $this->queue_all($template);
        $this->run_everything_queued();
        $this->assertSame([(int) $users[0]->id], $this->written_to($sink));
    }

    /**
     * One certificate is regenerated by one request at a time, so what another did is known before it is done again.
     */
    public function test_a_regeneration_holds_the_lock_of_its_certificate(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        // Of the lock types core offers, a file lock is the one the same process cannot take twice.
        $CFG->lock_factory = \core\lock\file_lock_factory::class;
        $template = $this->certgenerator->create_template((object) ['name' => 'Many']);
        $this->redirectMessages();
        $issue = $this->certgenerator->issue($template, $this->getDataGenerator()->create_user());
        $other = $this->certgenerator->issue($template, $this->getDataGenerator()->create_user());
        $isfree = function (int $issueid): bool {
            $lock = \core\lock\lock_config::get_lock_factory('tool_certificate_regenerate')->get_lock("issue{$issueid}", 0);
            if ($lock) {
                $lock->release();
            }
            return (bool) $lock;
        };
        $during = [];
        scripted_file_system::install(function () use (&$during, $isfree, $issue, $other): void {
            $during = [$isfree((int) $issue->id), $isfree((int) $other->id)];
        });
        $template->create_issue_file($DB->get_record('tool_certificate_issues', ['id' => $issue->id]), true);
        $this->assertSame([false, true], $during);
        $this->assertTrue($isfree((int) $issue->id));

        // A regeneration that fails lets it go too.
        scripted_file_system::install(fn() => throw new \moodle_exception('storedfileproblem', 'error'));
        try {
            $template->create_issue_file($DB->get_record('tool_certificate_issues', ['id' => $issue->id]), true);
            $this->fail('The file was stored');
        } catch (\moodle_exception $e) {
            $this->assertSame('storedfileproblem', $e->errorcode);
        }
        $this->assertTrue($isfree((int) $issue->id));
    }

    /**
     * A run that ends without a word (its container replaced) left its progress in the task's row, so the next one goes
     * on after the last issue done, also when the certificates' marks do not stand for the request: the run's process
     * started just before it.
     */
    public function test_an_interrupted_run_goes_on_where_it_stopped(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $template = $this->certgenerator->create_template((object) ['name' => 'Many']);
        $sink = $this->redirectMessages();
        $users = [];
        for ($i = 0; $i < 3; $i++) {
            $users[$i] = $this->getDataGenerator()->create_user();
            $this->certgenerator->issue($template, $users[$i]);
        }
        $sink->clear();
        $this->queue_all($template);

        // What the rows hold while the third certificate is stored is all that a killed run leaves.
        $left = null;
        $data = null;
        scripted_file_system::install(function (int $call) use (&$left, &$data, $users): void {
            global $DB;
            if ($call === 3) {
                $left = $DB->get_record('task_adhoc', ['component' => 'tool_certificate'], '*', MUST_EXIST);
                $data = $DB->get_field('tool_certificate_issues', 'data', ['userid' => $users[2]->id], MUST_EXIST);
            }
        });
        $this->assertNull($this->run_queued(time() - MINSECS));
        scripted_file_system::uninstall();
        $this->assertCount(3, $sink->get_messages());
        $sink->clear();
        $DB->set_field('tool_certificate_issues', 'data', $data, ['userid' => $users[2]->id]);

        $next = \core\task\manager::adhoc_task_from_record($left);
        $this->start_process();
        ob_start();
        $next->execute();
        ob_end_clean();
        $this->assertEquals([$users[2]->id], array_column($sink->get_messages(), 'useridto'));
    }

    /**
     * When certificate after certificate fails, the run ends and says so: a site-wide failure is not taken for a
     * finished task. The next attempt goes on, and reaches the certificates after them also when those fail again.
     */
    public function test_a_failing_site_ends_the_run(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $template = $this->certgenerator->create_template((object) ['name' => 'Many']);
        $user = $this->getDataGenerator()->create_user();
        $limit = 100;
        for ($i = 0; $i < $limit + 2; $i++) {
            $lastid = $DB->insert_record('tool_certificate_issues', (object) ['userid' => $user->id,
                'templateid' => $template->get_id(), 'code' => "CODE{$i}", 'timecreated' => 1,
                'component' => 'tool_certificate', 'data' => '{}']);
        }
        regenerate_certificates::queue('regenerateall', (int) $template->get_id(), [], false);

        scripted_file_system::install(fn() => throw new \moodle_exception('storedfileproblem', 'error'));
        $this->assertSame('regenerationfailed', $this->run_queued());
        $this->assertSame($limit, scripted_file_system::$calls);

        // The same ones fail again: the two never reached are done.
        $this->assertNull($this->file_id($lastid));
        scripted_file_system::install(
            fn(int $call) => $call <= $limit ? throw new \moodle_exception('storedfileproblem', 'error') : null
        );
        $this->assertSame('regenerationfailed', $this->run_queued());
        $this->assertSame($limit + 2, scripted_file_system::$calls);
        $this->assertNotNull($this->file_id($lastid));

        // The file store works again: the failed ones alone.
        scripted_file_system::install(fn() => null);
        $this->assertNull($this->run_queued());
        $this->assertSame($limit, scripted_file_system::$calls);
        $this->assertSame(0, $DB->count_records('task_adhoc', ['component' => 'tool_certificate']));
        scripted_file_system::uninstall();
    }

    /**
     * A certificate revoked while the run goes on is skipped, and is no failure.
     */
    public function test_a_certificate_revoked_during_the_run_is_skipped(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $template = $this->certgenerator->create_template((object) ['name' => 'Many']);
        $sink = $this->redirectMessages();
        $users = [];
        $issues = [];
        for ($i = 0; $i < 3; $i++) {
            $users[$i] = $this->getDataGenerator()->create_user();
            $issues[$i] = $this->certgenerator->issue($template, $users[$i]);
        }
        $sink->clear();
        $this->queue_all($template);

        // While the first is stored, the second is revoked; while the third is stored, itself.
        scripted_file_system::install(fn(int $call) => $template->revoke_issue($issues[$call === 1 ? 1 : 2]->id));
        $this->assertNull($this->run_queued());
        scripted_file_system::uninstall();

        $this->assertEquals([$users[0]->id], array_column($sink->get_messages(), 'useridto'));
        $this->assertNotNull($this->file_id((int) $issues[0]->id));
        $this->assertNull($this->file_id((int) $issues[1]->id));
        $this->assertNull($this->file_id((int) $issues[2]->id));
        $this->assertSame(1, $DB->count_records('tool_certificate_issues'));
    }
}
