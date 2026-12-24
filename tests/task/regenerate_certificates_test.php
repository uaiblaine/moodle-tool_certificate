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
     * Runs the queued task once, as cron does: a failure puts it back in the queue.
     *
     * @return string|null the failure's error code, null when the task ended well or none is queued
     */
    private function run_queued(): ?string {
        $clock = \core\di::get(\core\clock::class);
        $task = \core\task\manager::get_next_adhoc_task($clock->time() + YEARSECS, false, regenerate_certificates::class);
        if (!$task) {
            return null;
        }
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
     * second message.
     */
    public function test_an_attempt_after_a_failure_repeats_nobody(): void {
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

        // The second file cannot be stored.
        scripted_file_system::install(
            fn(int $call) => $call === 2 ? throw new \moodle_exception('storedfileproblem', 'error') : null
        );
        $this->assertSame('regenerationfailed', $this->run_queued());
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
     * A second request draws every certificate again, whatever the first one left in the queue: a failed attempt that
     * waits for its retry, or one that gave up.
     *
     * @param bool $gaveup whether the first request has no attempt left
     */
    #[DataProvider('unfinished_requests_provider')]
    public function test_a_second_request_starts_from_the_beginning(bool $gaveup): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $template = $this->certgenerator->create_template((object) ['name' => 'Many']);
        $sink = $this->redirectMessages();
        $issueids = [];
        for ($i = 0; $i < 3; $i++) {
            $issueids[$i] = (int) $this->certgenerator->issue($template, $this->getDataGenerator()->create_user())->id;
        }
        $this->queue_all($template);
        scripted_file_system::install(
            fn(int $call) => $call === 2 ? throw new \moodle_exception('storedfileproblem', 'error') : null
        );
        $this->assertSame('regenerationfailed', $this->run_queued());
        scripted_file_system::uninstall();
        $first = $DB->get_record('task_adhoc', ['component' => 'tool_certificate'], '*', MUST_EXIST);
        $this->assertSame([$issueids[1]], json_decode($first->customdata)->failedids);
        if ($gaveup) {
            $DB->set_field('task_adhoc', 'attemptsavailable', 0, ['id' => $first->id]);
            $first = $DB->get_record('task_adhoc', ['id' => $first->id], '*', MUST_EXIST);
        }

        $before = array_map(fn(int $issueid) => $this->file_id($issueid), $issueids);
        $sink->clear();
        $this->queue_all($template);
        $second = $DB->get_records_select('task_adhoc', 'component = ? AND id <> ?', ['tool_certificate', $first->id]);
        $this->assertCount(1, $second);
        $this->assertEquals($first, $DB->get_record('task_adhoc', ['id' => $first->id]));
        $task = \core\task\manager::adhoc_task_from_record(reset($second));
        ob_start();
        $task->execute();
        ob_end_clean();
        foreach ($issueids as $i => $issueid) {
            $this->assertNotNull($this->file_id($issueid));
            $this->assertNotSame($before[$i], $this->file_id($issueid));
        }
        $this->assertCount(3, $sink->get_messages());
    }

    /**
     * What an unfinished request left in the queue.
     *
     * @return array
     */
    public static function unfinished_requests_provider(): array {
        return ['it waits for its next attempt' => [false], 'it gave up' => [true]];
    }

    /**
     * The same request made twice before its run starts is one run. Once the run started, or when it gave up before its
     * first certificate, another request is a run of its own, and so is another user's or another choice of messages.
     */
    public function test_a_request_repeated_before_its_run_is_one_run(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $template = $this->certgenerator->create_template((object) ['name' => 'Many']);
        $count = fn(): int => $DB->count_records('task_adhoc', ['component' => 'tool_certificate']);
        $this->queue_all($template);
        $this->queue_all($template);
        $this->assertSame(1, $count());

        // The first run is at its first certificate: it may have read the template before it was corrected.
        $tasks = \core\task\manager::get_adhoc_tasks(regenerate_certificates::class);
        \core\task\manager::adhoc_task_starting(reset($tasks));
        $this->queue_all($template);
        $this->assertSame(2, $count());
        $this->queue_all($template);
        $this->assertSame(2, $count());

        $DB->set_field('task_adhoc', 'attemptsavailable', 0, ['component' => 'tool_certificate']);
        $this->queue_all($template);
        $this->assertSame(3, $count());

        regenerate_certificates::queue('regenerateall', (int) $template->get_id(), [], false);
        $this->assertSame(4, $count());
        $this->setUser($this->getDataGenerator()->create_user());
        $this->queue_all($template);
        $this->assertSame(5, $count());
    }

    /**
     * A run that ends without a word (its container replaced) left its progress in the task's row, so the next one goes
     * on after the last issue done.
     */
    public function test_an_interrupted_run_goes_on_where_it_stopped(): void {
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

        // What the task's row holds while the third certificate is stored is all that a killed run leaves.
        $left = null;
        scripted_file_system::install(function (int $call) use (&$left): void {
            global $DB;
            if ($call === 3) {
                $left = $DB->get_record('task_adhoc', ['component' => 'tool_certificate'], '*', MUST_EXIST);
            }
        });
        $this->run_queued();
        scripted_file_system::uninstall();
        $this->assertCount(3, $sink->get_messages());
        $sink->clear();

        $next = \core\task\manager::adhoc_task_from_record($left);
        ob_start();
        $next->execute();
        ob_end_clean();
        $this->assertEquals([$users[2]->id], array_column($sink->get_messages(), 'useridto'));
    }

    /**
     * When certificate after certificate fails, the run ends and says so, and the next attempt goes on: a site-wide
     * failure is not taken for a finished task.
     */
    public function test_a_failing_site_ends_the_run(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $template = $this->certgenerator->create_template((object) ['name' => 'Many']);
        $user = $this->getDataGenerator()->create_user();
        $limit = 100;
        for ($i = 0; $i < $limit + 2; $i++) {
            $DB->insert_record('tool_certificate_issues', (object) ['userid' => $user->id, 'templateid' => $template->get_id(),
                'code' => "CODE{$i}", 'timecreated' => 1, 'component' => 'tool_certificate', 'data' => '{}']);
        }
        regenerate_certificates::queue('regenerateall', (int) $template->get_id(), [], false);

        scripted_file_system::install(fn() => throw new \moodle_exception('storedfileproblem', 'error'));
        $this->assertSame('regenerationfailed', $this->run_queued());
        $this->assertSame($limit, scripted_file_system::$calls);

        // The file store works again: the failed ones and the two never reached.
        scripted_file_system::install(fn() => null);
        $this->assertNull($this->run_queued());
        $this->assertSame($limit + 2, scripted_file_system::$calls);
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
