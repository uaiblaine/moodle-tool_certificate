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

/**
 * Privacy provider tests.
 *
 * @package    tool_certificate
 * @copyright  2018 Mark Nelson <markn@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_certificate\privacy;

use tool_certificate_generator;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\writer;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Privacy provider tests class.
 *
 * @package    tool_certificate
 * @copyright  2018 Mark Nelson <markn@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[Group('tool_certificate')]
#[CoversClass(provider::class)]
final class provider_test extends \core_privacy\tests\provider_testcase {
    /** @var tool_certificate_generator */
    protected $certgenerator;

    /**
     * Test set up.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        \tool_certificate\customfield\issue_handler::reset_caches();
        $this->certgenerator = self::getDataGenerator()->get_plugin_generator('tool_certificate');
    }

    /**
     * Test provider::get_metadata
     */
    public function test_get_metadata(): void {
        $collection = new collection('tool_certificate');
        $newcollection = provider::get_metadata($collection);
        $itemcollection = $newcollection->get_collection();
        $this->assertCount(3, $itemcollection);
        $this->assertEquals(
            ['tool_certificate_issues', 'core_customfield', 'core_files'],
            array_map(fn($item) => $item->get_name(), $itemcollection)
        );

        $table = reset($itemcollection);
        $this->assertEquals('tool_certificate_issues', $table->get_name());
        $this->assertEquals('privacy:metadata:tool_certificate:issues', $table->get_summary());

        $privacyfields = $table->get_privacy_fields();
        $this->assertArrayHasKey('userid', $privacyfields);
        $this->assertArrayHasKey('templateid', $privacyfields);
        $this->assertArrayHasKey('code', $privacyfields);
        $this->assertArrayHasKey('expires', $privacyfields);
        $this->assertArrayHasKey('timecreated', $privacyfields);
    }

    /**
     * Test for provider::get_contexts_for_userid().
     */
    public function test_get_contexts_for_userid(): void {

        // Add a template to the site.
        $template1 = $this->certgenerator->create_template((object)['name' => 'Site template']);

        // Another template that has no issued certificates.
        $template2 = $this->certgenerator->create_template((object)['name' => 'No issues template']);

        // Create a user who will be issued a certificate.
        $user = $this->getDataGenerator()->create_user();

        // Check there are no contexts with user data before issuing certificates.
        $contextlist = provider::get_contexts_for_userid($user->id);
        $this->assertCount(0, $contextlist);

        // Issue the certificate.
        $template1->issue_certificate($user->id);

        // Check the context supplied is correct.
        $contextlist = provider::get_contexts_for_userid($user->id);
        $this->assertEquals([\context_system::instance()->id], $contextlist->get_contextids());
    }

    /**
     * Test that only users within a context are fetched.
     */
    public function test_get_users_in_context(): void {
        $component = 'tool_certificate';

        $this->setAdminUser();
        $admin = \core_user::get_user_by_username('admin');
        // Create user1.
        $user1 = $this->getDataGenerator()->create_user();
        $usercontext1 = \context_user::instance($user1->id);

        // Add a template to the site.
        $template1 = $this->certgenerator->create_template((object)['name' => 'Site template']);

        // Issue the certificate.
        $template1->issue_certificate($user1->id);

        // The user list for usercontext1 should not return any users.
        $userlist1 = new \core_privacy\local\request\userlist($usercontext1, $component);
        provider::get_users_in_context($userlist1);
        $this->assertCount(0, $userlist1);

        // The user list for systemcontext should have user1.
        $userlist2 = new \core_privacy\local\request\userlist(\context_system::instance(), $component);
        provider::get_users_in_context($userlist2);
        $this->assertCount(1, $userlist2);
    }

    /**
     * Test for provider::export_user_data().
     */
    public function test_export_user_data(): void {
        global $DB;
        /** @var \tool_certificate\template[] $templates */
        $templates = [
            $this->certgenerator->create_template((object) ['name' => 'Site template']),
            $this->certgenerator->create_template((object) ['name' => 'Another one']),
        ];

        // Define courseid issue customfield.
        $handler = \tool_certificate\customfield\issue_handler::create();
        $handler->ensure_field_exists(
            'courseid',
            'numeric',
            'Course id',
            false,
            1
        );

        // Create users who will be issued a certificate.
        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();

        $first = $templates[0]->issue_certificate($user1->id, null, ['courseid' => SITEID]);
        $templates[0]->issue_certificate($user2->id);

        // Issue a second certificate to our test user.
        $second = $templates[1]->issue_certificate($user1->id);
        $codes = $DB->get_records_menu('tool_certificate_issues', null, '', 'id, code');

        // Export all of the data of user 1: the issues are declared in the system context, and written to the user's.
        $context = \context_user::instance($user1->id);
        $this->export_context_data_for_user($user1->id, \context_system::instance(), 'tool_certificate');

        /** @var \core_privacy\tests\request\content_writer $writer */
        $writer = writer::with_context($context);
        $this->assertTrue($writer->has_any_data());

        // First certificate.
        $contextpath = [get_string('certificates', 'tool_certificate'), $templates[0]->get_name(), $codes[$first]];
        $data = $writer->get_data($contextpath);

        $this->assertEquals($data->name, $templates[0]->get_name());

        // Added this new property validation instead of assertObjectHasProperty for
        // now because of the PHPUnit upgrade.
        // Once we have the upgrade in place, we are good to use assertObjectHasProperty.
        $this->assertTrue(property_exists($data, 'code'));
        $this->assertTrue(property_exists($data, 'timecreated'));
        $this->assertEquals(['courseid' => SITEID], $data->data);
        $this->assertNull($data->expires);

        // Second certificate.
        $contextpath = [get_string('certificates', 'tool_certificate'), $templates[1]->get_name(), $codes[$second]];
        $data = $writer->get_data($contextpath);

        $this->assertEquals($data->name, $templates[1]->get_name());

        // Added this new property validation instead of assertObjectHasProperty for
        // now because of the PHPUnit upgrade.
        // Once we have the upgrade in place, we are good to use assertObjectHasProperty.
        $this->assertTrue(property_exists($data, 'code'));
        $this->assertTrue(property_exists($data, 'timecreated'));
        $this->assertEmpty($data->data);
        $this->assertNull($data->expires);
    }

    // The tests below are to be changed (WP-667).

    /**
     * Test for provider::delete_data_for_all_users_in_context().
     */
    public function test_delete_data_for_all_users_in_context(): void {
        global $DB;

        // Add a template to the site.
        $template1 = $this->certgenerator->create_template((object)['name' => 'Site template']);
        $template2 = $this->certgenerator->create_template((object)['name' => 'Second template']);

        // Create users who will be issued a certificate.
        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();

        $template1->issue_certificate($user1->id);
        $template1->issue_certificate($user2->id);

        $template2->issue_certificate($user1->id);
        $template2->issue_certificate($user2->id);

        // Before deletion, we should have 2 issued certificates for the first certificate.
        $count = $DB->count_records('tool_certificate_issues', ['templateid' => $template1->get_id()]);
        $this->assertEquals(2, $count);

        // Delete data on user context will do nothing.
        $usercontext1 = \context_user::instance($user1->id);
        provider::delete_data_for_all_users_in_context($usercontext1);

        $count = $DB->count_records('tool_certificate_issues', ['templateid' => $template1->get_id()]);
        $this->assertEquals(2, $count);

        // Delete data on system context will delete certificate issues.
        $context = \context_system::instance();
        provider::delete_data_for_all_users_in_context($context);

        // After deletion, the issued certificates for all templates should have been deleted.
        $count = $DB->count_records('tool_certificate_issues');
        $this->assertEquals(0, $count);
    }

    /**
     * Test for provider::delete_data_for_user().
     */
    public function test_delete_data_for_user(): void {
        global $DB;

        $template = $this->certgenerator->create_template((object)['name' => 'Site template']);

        // Create users who will be issued a certificate.
        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();
        $usercontext1 = \context_user::instance($user1->id);

        $template->issue_certificate($user1->id);
        $template->issue_certificate($user2->id);

        // Before deletion we should have 2 issued certificates.
        $count = $DB->count_records('tool_certificate_issues', ['templateid' => $template->get_id()]);
        $this->assertEquals(2, $count);

        // Delete data without context will do nothing.
        $context = \context_system::instance();
        $contextlist = new \core_privacy\local\request\approved_contextlist($user1, 'tool_certificate', []);
        provider::delete_data_for_user($contextlist);

        $count = $DB->count_records('tool_certificate_issues', ['templateid' => $template->get_id()]);
        $this->assertEquals(2, $count);

        // Delete data on user context will do nothing.
        $context = \context_system::instance();
        $contextlist = new \core_privacy\local\request\approved_contextlist($user1, 'tool_certificate', [$usercontext1->id]);
        provider::delete_data_for_user($contextlist);

        $count = $DB->count_records('tool_certificate_issues', ['templateid' => $template->get_id()]);
        $this->assertEquals(2, $count);

        $context = \context_system::instance();
        $contextlist = new \core_privacy\local\request\approved_contextlist($user1, 'tool_certificate', [$context->id]);
        provider::delete_data_for_user($contextlist);

        // After deletion, the issued certificates for the first user should have been deleted.
        $count = $DB->count_records('tool_certificate_issues', ['templateid' => $template->get_id(), 'userid' => $user1->id]);
        $this->assertEquals(0, $count);

        // Check the issue for the other user is still there.
        $count = $DB->count_records('tool_certificate_issues', ['templateid' => $template->get_id(), 'userid' => $user2->id]);
        $this->assertEquals(1, $count);
    }

    /**
     * Test for provider::delete_data_for_user().
     */
    public function test_delete_data_for_users(): void {

        $component = 'tool_certificate';

        $template = $this->certgenerator->create_template((object)['name' => 'Site template']);

        // Create users who will be issued a certificate.
        $user1 = $this->getDataGenerator()->create_user();

        $template->issue_certificate($user1->id);
        $user2 = $this->getDataGenerator()->create_user();
        $template->issue_certificate($user2->id);

        $systemcontext = \context_system::instance();
        $userlist1 = new \core_privacy\local\request\userlist($systemcontext, $component);
        provider::get_users_in_context($userlist1);
        $this->assertCount(2, $userlist1);

        // Convert $userlist1 into an approved_contextlist.
        $approvedlist1 = new approved_userlist($systemcontext, $component, $userlist1->get_userids());

        // Delete using delete_data_for_user.
        provider::delete_data_for_users($approvedlist1);
        // Re-fetch users in systemcontext.
        $userlist1 = new \core_privacy\local\request\userlist($systemcontext, $component);
        provider::get_users_in_context($userlist1);
        $this->assertCount(0, $userlist1);
    }

    /**
     * The custom field values stored with a user's issues, as the issue's custom field data.
     *
     * @param int $userid the user
     * @return int the number of stored values
     */
    protected function count_issue_field_data(int $userid): int {
        global $DB;
        return $DB->count_records_sql(
            "SELECT COUNT(1)
               FROM {customfield_data} d
               JOIN {customfield_field} f ON f.id = d.fieldid
               JOIN {customfield_category} c ON c.id = f.categoryid
               JOIN {tool_certificate_issues} i ON i.id = d.instanceid
              WHERE c.component = :component AND c.area = :area AND i.userid = :userid",
            ['component' => 'tool_certificate', 'area' => 'issue', 'userid' => $userid]
        );
    }

    /**
     * The custom field values of the issues no longer kept, by issue id.
     *
     * @param array $issueids the ids of issues already deleted
     * @return int the number of their stored values left behind
     */
    protected function count_orphan_field_data(array $issueids): int {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal($issueids, SQL_PARAMS_NAMED);
        return $DB->count_records_sql(
            "SELECT COUNT(1)
               FROM {customfield_data} d
               JOIN {customfield_field} f ON f.id = d.fieldid
               JOIN {customfield_category} c ON c.id = f.categoryid
              WHERE c.component = :component AND c.area = :area AND d.instanceid $insql",
            ['component' => 'tool_certificate', 'area' => 'issue'] + $params
        );
    }

    /**
     * The stored PDFs of a user's issues.
     *
     * @param array $issueids the issue ids
     * @return int the number of files
     */
    protected function count_issue_files(array $issueids): int {
        $fs = get_file_storage();
        $count = 0;
        foreach ($issueids as $issueid) {
            $files = $fs->get_area_files(\context_system::instance()->id, 'tool_certificate', 'issues', $issueid, '', false);
            $count += count($files);
        }
        return $count;
    }

    /**
     * Every deletion of the privacy API removes the custom field values stored with the issues and their PDFs, and
     * only those of the users it was asked about.
     */
    public function test_deletion_removes_the_issue_field_data_and_files(): void {
        \tool_certificate\customfield\issue_handler::create()->ensure_field_exists('coursefullname', 'text', 'Course', true);
        \tool_certificate\customfield\issue_handler::reset_caches();
        $template = $this->certgenerator->create_template((object) ['name' => 'Site template']);
        $users = [];
        $issueids = [];
        foreach (['one', 'two', 'three', 'four'] as $name) {
            $users[$name] = $this->getDataGenerator()->create_user();
            $issueids[$name] = $template->issue_certificate($users[$name]->id, null, ['coursefullname' => 'Course ' . $name]);
            // The precondition: each issue stored its value and its PDF.
            $this->assertEquals(1, $this->count_issue_field_data((int) $users[$name]->id));
            $this->assertEquals(1, $this->count_issue_files([$issueids[$name]]));
        }
        $system = \context_system::instance();

        provider::delete_data_for_user(
            new \core_privacy\local\request\approved_contextlist($users['one'], 'tool_certificate', [$system->id])
        );
        $this->assertEquals(0, $this->count_orphan_field_data([$issueids['one']]));
        $this->assertEquals(0, $this->count_issue_files([$issueids['one']]));
        // Control: the other users' values and files stay.
        $this->assertEquals(1, $this->count_issue_field_data((int) $users['two']->id));
        $this->assertEquals(1, $this->count_issue_files([$issueids['two']]));

        provider::delete_data_for_users(
            new approved_userlist($system, 'tool_certificate', [$users['two']->id])
        );
        $this->assertEquals(0, $this->count_orphan_field_data([$issueids['two']]));
        $this->assertEquals(0, $this->count_issue_files([$issueids['two']]));
        $this->assertEquals(1, $this->count_issue_field_data((int) $users['three']->id));

        provider::delete_data_for_all_users_in_context($system);
        $this->assertEquals(0, $this->count_orphan_field_data(array_values($issueids)));
        $this->assertEquals(0, $this->count_issue_files(array_values($issueids)));
        // The fields themselves are the site's configuration, not personal data: they stay.
        $this->assertNotNull(\tool_certificate\customfield\issue_handler::create()->find_field_by_shortname('coursefullname'));
    }

    /**
     * The export carries the PDF of each issue beside its data.
     */
    public function test_export_includes_the_issue_pdf(): void {
        global $DB;
        $template = $this->certgenerator->create_template((object) ['name' => 'Site template']);
        // A page, so the issue's PDF has content; read again, as the template remembers the pages it had.
        $this->certgenerator->create_page($template);
        $template = \tool_certificate\template::instance($template->get_id());
        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $issueid = $template->issue_certificate($user->id);
        $template->issue_certificate($other->id);
        $issue = $DB->get_record('tool_certificate_issues', ['id' => $issueid]);

        $context = \context_user::instance($user->id);
        $this->export_context_data_for_user($user->id, \context_system::instance(), 'tool_certificate');

        /** @var \core_privacy\tests\request\content_writer $writer */
        $writer = writer::with_context($context);
        $path = [get_string('certificates', 'tool_certificate'), $template->get_name(), $issue->code];
        $this->assertEquals($issue->code, $writer->get_data($path)->code);
        $files = $writer->get_files($path);
        $this->assertSame([$issue->code . '.pdf'], array_keys($files));
        $this->assertStringStartsWith('%PDF', reset($files)->get_content());
    }

    /**
     * Issues one template twice to one user, the template with a page so each PDF has content.
     *
     * @return array [\tool_certificate\template, \stdClass the user, string[] the two codes]
     */
    protected function issue_twice(): array {
        global $DB;
        $template = $this->certgenerator->create_template((object) ['name' => 'Site template']);
        $this->certgenerator->create_page($template);
        $template = \tool_certificate\template::instance($template->get_id());
        $user = $this->getDataGenerator()->create_user();
        $codes = [];
        foreach ([$template->issue_certificate($user->id), $template->issue_certificate($user->id)] as $issueid) {
            $codes[] = $DB->get_field('tool_certificate_issues', 'code', ['id' => $issueid]);
        }
        return [$template, $user, $codes];
    }

    /**
     * Two issues of one template are exported apart, each with its own data and PDF.
     */
    public function test_two_issues_of_one_template_are_exported_apart(): void {
        [$template, $user, $codes] = $this->issue_twice();

        $this->export_context_data_for_user($user->id, \context_system::instance(), 'tool_certificate');
        $writer = writer::with_context(\context_user::instance($user->id));
        foreach ($codes as $code) {
            $path = [get_string('certificates', 'tool_certificate'), $template->get_name(), $code];
            $this->assertEquals($code, $writer->get_data($path)->code);
            $this->assertSame([$code . '.pdf'], array_keys($writer->get_files($path)));
        }
    }

    /**
     * Nothing is exported when the approved list lacks the system context the issues are declared in.
     */
    public function test_an_approved_list_without_the_system_context_exports_nothing(): void {
        [, $user] = $this->issue_twice();
        $context = \context_user::instance($user->id);

        $this->export_context_data_for_user($user->id, $context, 'tool_certificate');
        $this->assertFalse(writer::with_context($context)->has_any_data());

        // Control: the system context approved, the issues are exported.
        writer::reset();
        $this->export_context_data_for_user($user->id, \context_system::instance(), 'tool_certificate');
        $this->assertTrue(writer::with_context($context)->has_any_data());
    }

    /**
     * Every column of the issues table is declared, and the export carries what the row keeps about the person: the name
     * printed and what the issuing plugin stored, the course, the component, and the two marks.
     */
    public function test_the_whole_issue_is_declared_and_exported(): void {
        global $DB;
        $items = provider::get_metadata(new collection('tool_certificate'))->get_collection();
        $fields = reset($items)->get_privacy_fields();
        $columns = array_keys($DB->get_columns('tool_certificate_issues'));
        $this->assertEqualsCanonicalizing(array_diff($columns, ['id']), array_keys($fields));

        $course = $this->getDataGenerator()->create_course(['fullname' => 'Anatomy']);
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Ana', 'lastname' => 'Lima']);
        $template = $this->certgenerator->create_template((object) ['name' => 'Diploma']);
        $stored = ['certificationname' => 'Nursing', 'certificationassignmentid' => 42];
        $issue = $this->certgenerator->issue($template, $user, null, $stored, 'tool_other', (int) $course->id);
        $DB->set_field('tool_certificate_issues', 'archived', 1, ['id' => $issue->id]);
        $DB->set_field('tool_certificate_issues', 'emailed', 0, ['id' => $issue->id]);
        // The name printed is the one stored, not the account's of today.
        $DB->set_field('user', 'lastname', 'Souza', ['id' => $user->id]);

        $this->export_context_data_for_user($user->id, \context_system::instance(), 'tool_certificate');
        $data = writer::with_context(\context_user::instance($user->id))
            ->get_data([get_string('certificates', 'tool_certificate'), 'Diploma', $issue->code]);
        $this->assertSame('Ana Lima', $data->storeddata->userfullname);
        $this->assertSame('Nursing', $data->storeddata->certificationname);
        $this->assertSame(42, $data->storeddata->certificationassignmentid);
        $this->assertSame('Anatomy', $data->course);
        $this->assertSame('tool_other', $data->component);
        $this->assertSame(get_string('yes'), $data->archived);
        $this->assertSame(get_string('no'), $data->emailed);
        // The custom field values keep their own key.
        $this->assertNull($data->data);
    }
}
