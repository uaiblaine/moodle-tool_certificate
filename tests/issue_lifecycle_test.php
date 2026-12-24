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

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use tool_certificate\customfield\issue_handler;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/scripted_file_system.php');

/**
 * What happens to an issued certificate while other requests, a deletion or a move of its template go on around it.
 *
 * @package    tool_certificate
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[Group('tool_certificate')]
#[CoversClass(template::class)]
#[CoversClass(issue_handler::class)]
#[CoversClass(persistent\template::class)]
final class issue_lifecycle_test extends \advanced_testcase {
    /** @var string a one-pixel PNG, in base64 */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAADElEQVQImWNgYGAAAAAEAAGjChXj'
        . 'AAAAAElFTkSuQmCC';

    /** @var \tool_certificate_generator */
    private \tool_certificate_generator $certgenerator;

    /**
     * Set up.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        issue_handler::reset_caches();
        $this->certgenerator = self::getDataGenerator()->get_plugin_generator('tool_certificate');
    }

    /**
     * Back to the site's file system.
     */
    protected function tearDown(): void {
        scripted_file_system::uninstall();
        parent::tearDown();
    }

    /**
     * A template with a page that prints a text.
     *
     * @param array $record the template's fields
     * @return template
     */
    private function template_with_page(array $record = []): template {
        $template = $this->certgenerator->create_template((object) ($record + ['name' => 'Diploma']));
        $page = $this->certgenerator->create_page($template);
        $this->certgenerator->create_element($page->get_id(), 'text', ['name' => 'Text', 'text' => 'Congratulations']);
        return template::instance($template->get_id());
    }

    /**
     * The stored PDF of an issue id.
     *
     * @param int $issueid
     * @return \stored_file|null
     */
    private function pdf_of(int $issueid): ?\stored_file {
        $files = get_file_storage()
            ->get_area_files(\context_system::instance()->id, 'tool_certificate', 'issues', $issueid, 'id', false);
        return $files ? reset($files) : null;
    }

    /**
     * An issue revoked before its regeneration starts is not drawn: it gets no file and no message.
     */
    public function test_a_revoked_issue_is_not_drawn_again(): void {
        global $DB;
        $this->preventResetByRollback();
        $template = $this->template_with_page();
        $sink = $this->redirectMessages();
        $gone = $this->certgenerator->issue($template, self::getDataGenerator()->create_user());
        $kept = $this->certgenerator->issue($template, self::getDataGenerator()->create_user());
        $keptfile = $this->pdf_of((int) $kept->id)->get_id();
        $template->revoke_issue($gone->id);
        $sink->clear();

        scripted_file_system::install(fn() => null);
        try {
            $template->create_issue_file($gone, true, true);
            $this->fail('A revoked issue was regenerated');
        } catch (\dml_missing_record_exception $e) {
            $this->assertSame('tool_certificate_issues', $e->tablename);
        }
        $this->assertSame(0, scripted_file_system::$calls);
        $this->assertNull($this->pdf_of((int) $gone->id));
        $this->assertSame(0, $sink->count());
        $this->assertFalse($DB->record_exists('tool_certificate_issues', ['id' => $gone->id]));

        // Control: the same call with the row there replaces the file and tells the holder.
        $template->create_issue_file($kept, true, true);
        $this->assertSame(1, scripted_file_system::$calls);
        $this->assertNotEquals($keptfile, $this->pdf_of((int) $kept->id)->get_id());
        $this->assertSame(1, $sink->count());
    }

    /**
     * An issue revoked while its PDF is drawn or stored leaves no file behind and nobody is written to, whether it is
     * being regenerated or issued.
     */
    public function test_an_issue_revoked_while_it_is_drawn_leaves_no_file(): void {
        global $DB;
        $this->preventResetByRollback();
        $template = $this->template_with_page();
        $sink = $this->redirectMessages();
        $user = self::getDataGenerator()->create_user();
        $issue = $this->certgenerator->issue($template, $user);
        $sink->clear();

        scripted_file_system::install(fn() => $template->revoke_issue($issue->id));
        try {
            $template->create_issue_file($issue, true, true);
            $this->fail('The issue was regenerated after it was revoked');
        } catch (\dml_missing_record_exception $e) {
            $this->assertSame(1, scripted_file_system::$calls);
        }
        $this->assertNull($this->pdf_of((int) $issue->id));
        $this->assertSame(0, $sink->count());

        // The same while it is issued: the caller, which may be issuing to many, goes on.
        scripted_file_system::install(function () use ($template, $user, $DB) {
            $template->revoke_issue($DB->get_field('tool_certificate_issues', 'id', ['userid' => $user->id]));
        });
        $issueid = $template->issue_certificate($user->id);
        $this->assertSame(1, scripted_file_system::$calls);
        $this->assertNull($this->pdf_of($issueid));
        $this->assertSame(0, $sink->count());

        // Control: nothing revoked meanwhile, the certificate is stored and its holder told.
        scripted_file_system::install(fn() => null);
        $issueid = $template->issue_certificate($user->id);
        $this->assertSame(1, scripted_file_system::$calls);
        $this->assertNotNull($this->pdf_of($issueid));
        $this->assertSame(1, $sink->count());
    }

    /**
     * A regeneration draws the certificate from the data the row has now, and what is erased while it is drawn is not
     * written back.
     */
    public function test_data_erased_while_the_certificate_is_drawn_stays_erased(): void {
        global $DB;
        $this->redirectMessages();
        $record = $this->template_with_page();
        $user = self::getDataGenerator()->create_user(['firstname' => 'Ana', 'lastname' => 'Lima']);
        $issue = $this->certgenerator->issue($record, $user, null, ['secret' => 'first']);
        $set = fn(array $data) => $DB->set_field('tool_certificate_issues', 'data', json_encode($data), ['id' => $issue->id]);
        $template = new class extends template {
            /** @var array the data each PDF was drawn from */
            public array $drawn = [];

            /**
             * A template with no row and no page: only its PDFs are asked for.
             */
            public function __construct() {
                parent::__construct();
                $this->pages = [];
            }

            /**
             * Records the data and draws a text.
             *
             * @param bool $preview unused
             * @param \stdClass|null $issue the issue
             * @param bool $return unused
             * @return string
             */
            public function generate_pdf($preview = false, $issue = null, $return = false) {
                $this->drawn[] = json_decode($issue->data, true);
                return 'PDF ' . count($this->drawn);
            }
        };

        $set(['secret' => 'second']);
        scripted_file_system::install(fn() => $set(['erased' => true]));
        $template->create_issue_file(clone $issue, true);
        $this->assertSame([['secret' => 'second']], $template->drawn);
        $stored = json_decode($DB->get_field('tool_certificate_issues', 'data', ['id' => $issue->id]), true);
        // Control: what the regeneration is for, the holder's current name, was written, beside its own mark.
        $this->assertCount(2, $stored[task\regenerate_certificates::DATA_DRAWN]);
        unset($stored[task\regenerate_certificates::DATA_DRAWN]);
        $this->assertSame(['erased' => true, 'userfullname' => 'Ana Lima'], $stored);
    }

    /**
     * A file stored for the issue between the last lookup and the deletion of its row goes with the row.
     */
    public function test_a_file_stored_while_the_issue_is_deleted_goes_too(): void {
        global $DB;
        $template = $this->template_with_page();
        $this->redirectMessages();
        $issue = $this->certgenerator->issue($template, self::getDataGenerator()->create_user());
        $old = $this->pdf_of((int) $issue->id);
        $record = ['contextid' => $old->get_contextid(), 'component' => 'tool_certificate', 'filearea' => 'issues',
            'itemid' => $issue->id, 'filepath' => '/', 'filename' => 'late.pdf'];

        // Another request stores its file just before the row goes: the database is wrapped to do it there.
        $real = $DB;
        $stored = false;
        $DB = new class ($real, function () use (&$stored, $record) {
            $stored = true;
            get_file_storage()->create_file_from_string($record, 'late');
        }) {
            /** @var \moodle_database the database */
            private $real;
            /** @var callable what happens before the row is deleted */
            private $before;

            /**
             * Wraps the database.
             *
             * @param \moodle_database $real
             * @param callable $before
             */
            public function __construct($real, callable $before) {
                $this->real = $real;
                $this->before = $before;
            }

            /**
             * Passes every call on, after the step when an issue's row is about to be deleted.
             *
             * @param string $name
             * @param array $arguments
             * @return mixed
             */
            public function __call(string $name, array $arguments) {
                if ($name === 'delete_records' && $arguments[0] === 'tool_certificate_issues') {
                    ($this->before)();
                }
                return $this->real->$name(...$arguments);
            }
        };
        try {
            template::delete_issue($issue);
        } finally {
            $DB = $real;
        }

        $this->assertTrue($stored);
        $this->assertNull($this->pdf_of((int) $issue->id));
    }

    /**
     * Two requests that draw the same certificate at once end with one stored file, and the holder is told once.
     */
    public function test_a_file_another_request_stored_meanwhile_is_the_file(): void {
        global $DB;
        $this->preventResetByRollback();
        $template = $this->template_with_page();
        $sink = $this->redirectMessages();
        $user = self::getDataGenerator()->create_user();
        $winner = null;
        $store = function () use ($user, $DB, &$winner) {
            $issue = $DB->get_record('tool_certificate_issues', ['userid' => $user->id], '*', MUST_EXIST);
            get_file_storage()->delete_area_files(\context_system::instance()->id, 'tool_certificate', 'issues', $issue->id);
            $winner = (int) get_file_storage()->create_file_from_string([
                'contextid' => \context_system::instance()->id,
                'component' => 'tool_certificate',
                'filearea' => 'issues',
                'itemid' => $issue->id,
                'filepath' => '/',
                'filename' => $issue->code . '.pdf',
            ], 'the other request')->get_id();
        };

        // While it is issued: after the lookup of the stored file, before the insert.
        scripted_file_system::install($store);
        $issueid = $template->issue_certificate($user->id);
        $this->assertNotNull($winner);
        $this->assertEquals($winner, $this->pdf_of($issueid)->get_id());
        $this->assertSame(1, $sink->count());

        // While it is regenerated: the old file went, and somebody who opened the certificate had it drawn.
        $first = $winner;
        $sink->clear();
        $issue = $DB->get_record('tool_certificate_issues', ['id' => $issueid]);
        $file = $template->create_issue_file($issue, true, true);
        $this->assertNotEquals($first, $winner);
        $this->assertEquals($winner, $file->get_id());
        $this->assertSame(1, $sink->count());
        // The content that found no file of its own is not left in the file pool.
        $filesystem = get_file_storage()->get_file_system();
        $this->assertFalse($filesystem->is_file_readable_locally_by_hash(scripted_file_system::$lasthash));
        $this->assertTrue($filesystem->is_file_readable_locally_by_hash($file->get_contenthash()));

        // Control: a file that could not be stored for another reason is still an error.
        scripted_file_system::install(fn() => throw new \moodle_exception('storedfileproblem', 'error'));
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('storedfileproblem', 'error'));
        $template->create_issue_file($issue, true);
    }

    /**
     * A regeneration that draws nothing keeps the good PDF; a template that never had pages is issued and drawn again
     * as before.
     */
    public function test_an_empty_certificate_never_replaces_a_stored_one(): void {
        global $DB;
        $this->redirectMessages();
        $template = $this->template_with_page();
        $issue = $this->certgenerator->issue($template, self::getDataGenerator()->create_user());
        $good = $this->pdf_of((int) $issue->id);
        $this->assertGreaterThan(0, $good->get_filesize());
        $DB->delete_records('tool_certificate_pages', ['templateid' => $template->get_id()]);

        try {
            template::instance($template->get_id())->create_issue_file($issue, true);
            $this->fail('An empty certificate was stored');
        } catch (\moodle_exception $e) {
            $this->assertSame('emptycertificatenotstored', $e->errorcode);
        }
        $this->assertEquals($good->get_id(), $this->pdf_of((int) $issue->id)->get_id());

        // Control: nothing is lost where nothing was drawn before.
        $blank = $this->certgenerator->create_template((object) ['name' => 'Blank']);
        $issue = $this->certgenerator->issue($blank, self::getDataGenerator()->create_user());
        $this->assertEquals(0, $this->pdf_of((int) $issue->id)->get_filesize());
        $this->assertEquals(0, $blank->create_issue_file($issue, true)->get_filesize());
    }

    /**
     * An empty stored file is drawn once the template has pages, when its holder opens it, whether the issue is archived
     * or not. As for a missing file, nobody is written to and nothing is logged as a regeneration. A good PDF stays.
     */
    public function test_an_empty_stored_certificate_is_drawn_when_it_is_opened(): void {
        global $CFG, $DB;
        $this->preventResetByRollback();
        // Of the lock types core offers, a file lock is the one the same process cannot take twice.
        $CFG->lock_factory = \core\lock\file_lock_factory::class;
        $template = $this->certgenerator->create_template((object) ['name' => 'Diploma']);
        $this->redirectMessages();
        $issue = $this->certgenerator->issue($template, self::getDataGenerator()->create_user());
        $archived = $this->certgenerator->issue($template, self::getDataGenerator()->create_user());
        $DB->set_field('tool_certificate_issues', 'archived', 1, ['id' => $archived->id]);
        foreach ([$issue, $archived] as $empty) {
            $this->assertEquals(0, $this->pdf_of((int) $empty->id)->get_filesize());
        }
        $this->certgenerator->create_page($template->get_id());

        $locked = [];
        scripted_file_system::install(function () use (&$locked, $issue): void {
            $lock = \core\lock\lock_config::get_lock_factory('tool_certificate_regenerate')->get_lock("issue{$issue->id}", 0);
            $locked[] = !$lock;
            if ($lock) {
                $lock->release();
            }
        });
        $sink = $this->redirectMessages();
        $events = $this->redirectEvents();
        // What view.php does for each reader.
        $open = fn(\stdClass $issue) => template::instance((int) $issue->templateid)
            ->get_issue_file_url($DB->get_record('tool_certificate_issues', ['id' => $issue->id]));
        $open($issue);
        $drawn = $this->pdf_of((int) $issue->id);
        $this->assertGreaterThan(0, $drawn->get_filesize());
        $this->assertStringStartsWith('%PDF', $drawn->get_content());
        $this->assertSame([true], $locked);
        $open($archived);
        $this->assertGreaterThan(0, $this->pdf_of((int) $archived->id)->get_filesize());
        $this->assertSame(0, $sink->count());
        $this->assertEmpty(array_filter(
            $events->get_events(),
            fn($event): bool => $event instanceof event\certificate_regenerated
        ));

        // Control: the PDF there is now is served as it is.
        $calls = scripted_file_system::$calls;
        $open($issue);
        $this->assertSame($calls, scripted_file_system::$calls);
        $this->assertEquals($drawn->get_id(), $this->pdf_of((int) $issue->id)->get_id());
    }

    /**
     * An issue revoked after the reader's request read it is not drawn over its empty file.
     */
    public function test_an_empty_certificate_of_a_revoked_issue_is_not_drawn(): void {
        global $DB;
        $template = $this->certgenerator->create_template((object) ['name' => 'Diploma']);
        $this->redirectMessages();
        $gone = $this->certgenerator->issue($template, self::getDataGenerator()->create_user());
        $kept = $this->certgenerator->issue($template, self::getDataGenerator()->create_user());
        $this->certgenerator->create_page($template->get_id());
        // The row goes first in the deletion of an issue that another request is in the middle of.
        $DB->delete_records('tool_certificate_issues', ['id' => $gone->id]);

        scripted_file_system::install(fn() => null);
        try {
            template::instance($template->get_id())->get_issue_file($gone);
            $this->fail('A revoked issue was drawn');
        } catch (\dml_missing_record_exception $e) {
            $this->assertSame('tool_certificate_issues', $e->tablename);
        }
        $this->assertSame(0, scripted_file_system::$calls);

        // Control: the same call with the row there draws the file.
        $this->assertGreaterThan(0, template::instance($template->get_id())->get_issue_file($kept)->get_filesize());
        $this->assertSame(1, scripted_file_system::$calls);
    }

    /**
     * A regeneration draws an empty certificate even when a newer drawing left it so: there is no PDF to keep.
     */
    public function test_a_regeneration_does_not_keep_a_newer_empty_certificate(): void {
        global $DB;
        $this->redirectMessages();
        $template = $this->certgenerator->create_template((object) ['name' => 'Diploma']);
        $issue = $this->certgenerator->issue($template, self::getDataGenerator()->create_user());
        $this->certgenerator->create_page($template->get_id());
        $newer = [PHP_INT_MAX, time() + HOURSECS];
        $regenerate = function () use ($DB, $issue, $newer): \stored_file {
            $DB->set_field('tool_certificate_issues', 'data', json_encode([
                task\regenerate_certificates::DATA_DRAWN => $newer,
            ]), ['id' => $issue->id]);
            return template::instance((int) $issue->templateid)
                ->create_issue_file($DB->get_record('tool_certificate_issues', ['id' => $issue->id]), true);
        };

        $file = $regenerate();
        $this->assertGreaterThan(0, $file->get_filesize());

        // Control: the PDF of a newer drawing stays.
        $this->assertEquals($file->get_id(), $regenerate()->get_id());
    }

    /**
     * Certificates issued with the object that made the template have every page saved since it was first read.
     */
    public function test_a_template_draws_the_pages_it_got_after_it_was_read(): void {
        $this->redirectMessages();
        $template = $this->certgenerator->create_template((object) ['name' => 'Diploma']);
        $this->assertCount(0, $template->get_pages());
        // Another object saves the page, as the generator does with an id.
        $first = $this->certgenerator->create_page($template->get_id());
        $issue = $this->certgenerator->issue($template, self::getDataGenerator()->create_user());
        $this->assertGreaterThan(0, $this->pdf_of((int) $issue->id)->get_filesize());

        $this->assertSame([(int) $first->get_id()], array_map('intval', array_keys($template->get_pages())));
        $second = $this->certgenerator->create_page($template);
        $this->assertSame(
            [(int) $first->get_id(), (int) $second->get_id()],
            array_map('intval', array_keys($template->get_pages()))
        );
    }

    /**
     * A deletion of a template that ends midway leaves its pages, so the certificates left can be printed, and
     * deleting it again finishes.
     */
    public function test_an_interrupted_template_deletion_keeps_the_pages(): void {
        global $DB;
        $this->redirectMessages();
        $record = $this->template_with_page();
        $this->certgenerator->issue($record, self::getDataGenerator()->create_user());
        $left = $this->certgenerator->issue($record, self::getDataGenerator()->create_user());
        $template = new class ((int) $record->get_id()) extends template {
            /** @var int the revocations asked */
            public int $revocations = 0;

            /**
             * The stored template.
             *
             * @param int $id
             */
            public function __construct(int $id) {
                parent::__construct();
                $this->persistent = new persistent\template($id);
            }

            /**
             * Ends the request at the second certificate, as a time limit does.
             *
             * @param int $issueid
             */
            public function revoke_issue($issueid) {
                if (++$this->revocations > 1) {
                    throw new \RuntimeException('Time limit');
                }
                parent::revoke_issue($issueid);
            }
        };
        try {
            $template->delete();
            $this->fail('The deletion was not interrupted');
        } catch (\RuntimeException $e) {
            $this->assertSame('Time limit', $e->getMessage());
        }

        $this->assertEquals([$left->id], $DB->get_fieldset_select('tool_certificate_issues', 'id', '1 = 1'));
        $this->assertSame(1, $DB->count_records('tool_certificate_pages', ['templateid' => $record->get_id()]));
        $file = template::instance($record->get_id())->create_issue_file($left, true);
        $this->assertGreaterThan(0, $file->get_filesize());

        // Control: deleting it again finishes.
        template::instance($record->get_id())->delete();
        $this->assertSame(0, $DB->count_records('tool_certificate_issues'));
        $this->assertSame(0, $DB->count_records('tool_certificate_pages'));
        $this->assertSame(0, $DB->count_records('tool_certificate_templates'));
    }

    /**
     * The message is written in the recipient's language, whatever the issuer reads the site in.
     */
    public function test_the_message_is_in_the_recipient_language(): void {
        global $CFG, $DB;
        $this->preventResetByRollback();
        // The test site has one language, and core reads a plugin's own translation only for an installed one: the string
        // manager's caches name a second, with the plugin's strings.
        $string = [];
        include(__DIR__ . '/../lang/pt_br/tool_certificate.php');
        $revision = max(0, (int) ($CFG->langrev ?? 0));
        \cache::make('core', 'langmenu')->set("list_{$revision}", ['en' => 'English', 'pt_br' => 'Portuguese']);
        \cache::make('core', 'string')->set("pt_br_tool_certificate_{$revision}", $string);
        $this->assertTrue(get_string_manager()->translation_exists('pt_br'));
        $template = $this->template_with_page();
        $english = self::getDataGenerator()->create_user(['lang' => 'en']);
        $portuguese = self::getDataGenerator()->create_user();
        $DB->set_field('user', 'lang', 'pt_br', ['id' => $portuguese->id]);
        $strings = get_string_manager();
        $subject = fn(string $lang): string => $strings
            ->get_string('notificationsubjectcertificateissued', 'tool_certificate', null, $lang);
        $this->assertNotSame($subject('en'), $subject('pt_br'));
        $sink = $this->redirectMessages();

        $this->assertSame('en', current_language());
        $issue = $this->certgenerator->issue($template, $portuguese);
        $template->create_issue_file($issue, true, true);
        $this->assertSame('en', current_language());
        $previous = force_current_language('pt_br');
        $this->certgenerator->issue($template, $english);
        $this->assertSame('pt_br', current_language());
        force_current_language($previous);

        $messages = $sink->get_messages();
        $this->assertSame([$subject('pt_br'), $subject('pt_br'), $subject('en')], array_column($messages, 'subject'));
        $linkname = $strings->get_string('mycertificates', 'tool_certificate', null, 'pt_br');
        $this->assertSame($linkname, $messages[0]->contexturlname);
        $this->assertStringContainsString($linkname, $messages[0]->fullmessagehtml);
    }

    /**
     * The values stored with a certificate issued outside a course follow its template, with the files of a text area,
     * so the certificate is still printed and exported once the old category is gone.
     *
     * @param bool $bycategorydeletion whether the category is deleted moving its contents, or the template is moved first
     */
    #[DataProvider('moves_provider')]
    public function test_the_issue_values_follow_the_template(bool $bycategorydeletion): void {
        global $DB;
        $this->setAdminUser();
        $this->redirectMessages();
        $handler = issue_handler::create();
        $handler->ensure_field_exists('programname', 'text', 'Program', true);
        $handler->ensure_field_exists('syllabus', 'textarea', 'Syllabus', true);
        issue_handler::reset_caches();
        $old = self::getDataGenerator()->create_category();
        $new = self::getDataGenerator()->create_category();
        $oldcontext = \context_coursecat::instance($old->id);
        $newcontext = \context_coursecat::instance($new->id);
        $course = self::getDataGenerator()->create_course();
        $template = $this->certgenerator->create_template((object) ['name' => 'Diploma', 'categoryid' => $old->id]);
        $pageid = $this->certgenerator->create_page($template)->get_id();
        $element = $this->certgenerator->create_element($pageid, 'program', ['name' => 'Program', 'display' => 'programname']);
        $user = self::getDataGenerator()->create_user();
        $data = ['programname' => 'Nursing', 'syllabus' => '<p>Anatomy</p>'];
        $issue = $this->certgenerator->issue($template, $user, null, $data, 'local_other');
        $courseissue = $this->certgenerator->issue($template, $user, null, $data, 'local_other', (int) $course->id);
        $syllabusid = $handler->find_field_by_shortname('syllabus')->get('id');
        $valueid = $DB->get_field('customfield_data', 'id', ['fieldid' => $syllabusid, 'instanceid' => $issue->id]);
        $filerecord = ['component' => 'customfield_textarea', 'filearea' => 'value', 'itemid' => $valueid, 'filepath' => '/',
            'filename' => 'plan.txt'];
        get_file_storage()->create_file_from_string($filerecord + ['contextid' => $oldcontext->id], 'plan');
        $contexts = fn($issue): array => array_map('intval', array_unique(
            $DB->get_fieldset_select('customfield_data', 'contextid', 'instanceid = ?', [$issue->id])
        ));
        $this->assertSame([(int) $oldcontext->id], $contexts($issue));

        if ($bycategorydeletion) {
            \core_course_category::get($old->id)->delete_move($new->id);
        } else {
            $_POST['sesskey'] = sesskey();
            $formdata = ['id' => $template->get_id(), 'name' => 'Diploma', 'categoryid' => $new->id, 'shared' => 0,
                'sesskey' => sesskey(), '_qf__tool_certificate_form_details' => 1];
            $answer = \core_form\external\dynamic_form::execute(form\details::class, http_build_query($formdata, '', '&'));
            $this->assertTrue($answer['submitted']);
            \core_course_category::get($old->id)->delete_full(false);
        }

        $this->assertFalse($DB->record_exists('context', ['id' => $oldcontext->id]));
        $this->assertSame([(int) $newcontext->id], $contexts($issue));
        $this->assertTrue(get_file_storage()->file_exists(...array_values(
            ['contextid' => $newcontext->id] + array_diff_key($filerecord, ['contextid' => 0])
        )));
        $this->assertGreaterThan(0, template::instance($template->get_id())->create_issue_file($issue, true)->get_filesize());
        $this->assertSame('Nursing', element::instance($element->get_id())->format_issue_data($issue));
        // Control: the value of a certificate issued in a course stays in the course.
        $this->assertSame([(int) \context_course::instance($course->id)->id], $contexts($courseissue));
    }

    /**
     * A category of shared fields, on for courses and for certificates, keeps the values of both in one field: only the
     * certificate's follow the template, though a course has the certificate's id.
     *
     * @param bool $byupgrade whether the upgrade moves the values, or the template's own move
     */
    #[DataProvider('shared_moves_provider')]
    public function test_the_values_of_a_course_in_a_shared_field_stay(bool $byupgrade): void {
        global $CFG, $DB;
        if (!class_exists(\core_customfield\customfield\shared_handler::class)) {
            $this->markTestSkipped('Core has no shared custom fields.');
        }
        require_once($CFG->dirroot . '/admin/tool/certificate/db/upgradelib.php');
        $this->setAdminUser();
        $this->redirectMessages();
        $shared = \core_customfield\customfield\shared_handler::create();
        $categoryid = $shared->create_category('Shared');
        $cfgenerator = self::getDataGenerator()->get_plugin_generator('core_customfield');
        $field = $cfgenerator->create_field(['categoryid' => $categoryid, 'type' => 'textarea', 'shortname' => 'syllabus']);
        foreach ([['core_course', 'course'], ['tool_certificate', 'issue']] as [$component, $area]) {
            (new \core_customfield\shared(0, (object) [
                'categoryid' => $categoryid, 'component' => $component, 'area' => $area, 'itemid' => 0,
            ]))->create();
        }
        issue_handler::reset_caches();
        \core_course\customfield\course_handler::reset_caches();

        $old = self::getDataGenerator()->create_category();
        $new = self::getDataGenerator()->create_category();
        $template = $this->certgenerator->create_template((object) ['name' => 'Diploma', 'categoryid' => $old->id]);
        $user = self::getDataGenerator()->create_user();
        $issue = $this->certgenerator->issue($template, $user, null, ['syllabus' => '<p>Anatomy</p>'], 'local_other');
        $course = self::getDataGenerator()->create_course();
        \core_course\customfield\course_handler::create()->instance_form_save((object) [
            'id' => $course->id,
            'customfield_syllabus_editor' => ['text' => '<p>Course</p>', 'format' => FORMAT_HTML],
        ]);

        // The two ids are of two tables: one value of each has the same instance.
        $values = $DB->get_records('customfield_data', ['fieldid' => $field->get('id')], '', 'component, id, contextid');
        $this->assertEqualsCanonicalizing(['core_course', 'tool_certificate'], array_keys($values));
        $coursevalue = $values['core_course'];
        $issuevalue = $values['tool_certificate'];
        $DB->set_field('customfield_data', 'instanceid', $issue->id, ['id' => $coursevalue->id]);
        $record = ['component' => 'customfield_textarea', 'filearea' => 'value', 'filepath' => '/', 'filename' => 'a.png'];
        foreach ($values as $value) {
            get_file_storage()->create_file_from_string(
                $record + ['contextid' => $value->contextid, 'itemid' => $value->id],
                'image'
            );
        }

        $newcontextid = (int) \context_coursecat::instance($new->id)->id;
        if ($byupgrade) {
            $DB->set_field('tool_certificate_templates', 'contextid', $newcontextid, ['id' => $template->get_id()]);
            tool_certificate_upgrade_repair_contexts();
        } else {
            \core_course_category::get($old->id)->delete_move($new->id);
        }

        $contextid = fn(\stdClass $value): int => (int) $DB->get_field('customfield_data', 'contextid', ['id' => $value->id]);
        $files = fn(\stdClass $value): array => array_map('intval', array_values($DB->get_fieldset_select(
            'files',
            'contextid',
            "component = 'customfield_textarea' AND itemid = ? AND filename = 'a.png'",
            [$value->id]
        )));
        $this->assertSame((int) $coursevalue->contextid, $contextid($coursevalue));
        $this->assertSame([(int) $coursevalue->contextid], $files($coursevalue));
        // Control: the certificate's own value in the same field.
        $this->assertNotSame($newcontextid, (int) $issuevalue->contextid);
        $this->assertSame($newcontextid, $contextid($issuevalue));
        $this->assertSame([$newcontextid], $files($issuevalue));
    }

    /**
     * What moves the values of a template's certificates.
     *
     * @return array
     */
    public static function shared_moves_provider(): array {
        return ['the category is deleted' => [false], 'the upgrade' => [true]];
    }

    /**
     * The two ways a template leaves a category.
     *
     * @return array
     */
    public static function moves_provider(): array {
        return ['the category is deleted' => [true], 'the template is moved' => [false]];
    }

    /**
     * A template of a deleted course moves to the system context with its files and values, offered to no other course,
     * and the certificates issued from it by hand are listed, verified and printed, also when the course goes with its
     * category.
     *
     * @param bool $withcategory whether the course is deleted with everything in the category above its own
     */
    #[DataProvider('course_deletions_provider')]
    public function test_a_course_template_outlives_its_course(bool $withcategory): void {
        global $DB;
        $this->redirectMessages();
        $handler = issue_handler::create();
        $handler->ensure_field_exists('programname', 'text', 'Program', true);
        issue_handler::reset_caches();
        $this->setAdminUser();
        $parent = self::getDataGenerator()->create_category();
        $category = self::getDataGenerator()->create_category(['parent' => $parent->id]);
        $course = self::getDataGenerator()->create_course(['category' => $category->id]);
        $coursecontext = \context_course::instance($course->id);
        $template = $this->template_with_page(['name' => 'By hand', 'contextid' => $coursecontext->id, 'shared' => 1]);
        $other = $this->template_with_page(['name' => 'Elsewhere', 'shared' => 1]);
        $pageid = array_key_first($template->get_pages());
        $draftid = file_get_unused_draft_itemid();
        $element = $this->certgenerator->create_element($pageid, 'image', ['image' => $draftid, 'width' => 5]);
        $filerecord = ['contextid' => $coursecontext->id, 'component' => 'tool_certificate', 'filearea' => 'element',
            'itemid' => $element->get_id(), 'filepath' => '/', 'filename' => 'a.png'];
        get_file_storage()->create_file_from_string($filerecord, base64_decode(self::PNG));
        $user = self::getDataGenerator()->create_user();
        $issue = $this->certgenerator->issue($template, $user, null, ['programname' => 'Nursing'], 'local_other');
        $otherissue = $this->certgenerator->issue($other, $user);

        ob_start();
        if ($withcategory) {
            \core_course_category::get($parent->id)->delete_full(false);
        } else {
            delete_course($course->id, false, false);
        }
        ob_end_clean();

        $this->assertFalse($DB->record_exists('course', ['id' => $course->id]));
        $this->assertSame(!$withcategory, $DB->record_exists('course_categories', ['id' => $category->id]));
        $systemcontext = \context_system::instance();
        $this->assertEquals($systemcontext->id, $DB->get_field(
            'tool_certificate_templates',
            'contextid',
            ['id' => $template->get_id()],
            MUST_EXIST
        ));
        $moved = template::instance($template->get_id());
        $this->assertEquals(0, $moved->get_shared());
        $this->assertEquals(1, template::instance($other->get_id())->get_shared());
        $this->assertNotNull(element::instance($element->get_id())->get_file());
        $this->assertSame(
            [(string) $systemcontext->id],
            array_map('strval', $DB->get_fieldset_select('customfield_data', 'contextid', 'instanceid = ?', [$issue->id]))
        );
        $this->assertGreaterThan(0, $moved->create_issue_file($issue, true)->get_filesize());
        $this->assertTrue(certificate::verify($issue->code)->success);
        $this->assertTrue($DB->record_exists('tool_certificate_issues', ['id' => $otherissue->id]));
    }

    /**
     * The two ways a course is deleted.
     *
     * @return array
     */
    public static function course_deletions_provider(): array {
        return ['the course alone' => [false], 'with its category' => [true]];
    }

    /**
     * A template whose context is gone, left by an older version, stops no page: its certificate is verified, listed on
     * the web and in the app beside the others, and formatted in a report; only who manages the site manages it.
     */
    public function test_a_template_without_its_context_stops_no_page(): void {
        global $DB, $PAGE;
        $this->redirectMessages();
        $course = self::getDataGenerator()->create_course();
        $teacher = self::getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $user = self::getDataGenerator()->create_user();
        $orphan = $this->template_with_page(['name' => 'Orphan']);
        $issue = $this->certgenerator->issue($orphan, $user);
        $other = $this->certgenerator->issue($this->template_with_page(['name' => 'Elsewhere']), $user);
        $missing = (int) $DB->get_field_sql('SELECT MAX(id) FROM {context}') + 100;
        $DB->set_field('tool_certificate_templates', 'contextid', $missing, ['id' => $orphan->get_id()]);

        $this->setUser($user);
        $verified = certificate::verify($issue->code);
        $this->assertTrue($verified->success);
        $result = (new output\verify_certificate_result($verified->issue))->export_for_template($PAGE->get_renderer('core'));
        $this->assertStringContainsString('Orphan', $result->table);
        $this->assertStringContainsString($issue->code, (string) $result->viewurl);

        $table = new my_certificates_table($user->id);
        $table->define_baseurl(new \moodle_url('/admin/tool/certificate/my.php'));
        ob_start();
        $table->out(20, false);
        $html = ob_get_clean();
        $this->assertStringContainsString('Orphan', $html);
        $this->assertStringContainsString('Elsewhere', $html);
        $app = output\mobile::mobile_my_certificates_data((int) $user->id);
        $this->assertEqualsCanonicalizing(['Orphan', 'Elsewhere'], array_column($app['certificates'], 'name'));
        $this->assertSame('Orphan', reportbuilder\local\formatters\certificate::format_string(
            'Orphan',
            (object) ['contextid' => $missing]
        ));

        $this->setUser($teacher);
        $this->assertFalse(template::instance($orphan->get_id())->can_manage());
        $this->setAdminUser();
        $this->assertTrue(template::instance($orphan->get_id())->can_manage());
        $this->assertNotEquals($other->id, $issue->id);
    }
}
