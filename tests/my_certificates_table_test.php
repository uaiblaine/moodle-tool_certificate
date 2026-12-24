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

use tool_certificate_generator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for functions in /classes/my_certificates_table.php
 *
 * @package    tool_certificate
 * @copyright  2022 Frederik Pytlick
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[Group('tool_certificate')]
#[CoversClass(my_certificates_table::class)]
final class my_certificates_table_test extends \advanced_testcase {
    /**
     * Test set up.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Test Name column
     */
    public function test_col_name(): void {
        $user = self::getDataGenerator()->create_user();
        $certificate1 = (object)['contextid' => 1, 'name' => 'Certificate 1', 'coursename' => null];
        $certificate2 = (object)['contextid' => 1, 'name' => 'Certificate 2', 'coursename' => 'Test course 1'];
        $table = new my_certificates_table($user->id);
        $this->assertEquals('Certificate 1', $table->col_name($certificate1));
        $this->assertEquals('Certificate 2 - Test course 1', $table->col_name($certificate2));
    }

    /**
     * Test LinkedIn column
     *
     * @param object $issue
     * @param array $params
     * @param ?int $organizationid
     * @param int $showshareonlinkedin
     * @return void
     * @throws \moodle_exception
     */
    #[DataProvider('col_linkedin_provider')]
    public function test_col_linkedin($issue, $params, $organizationid, $showshareonlinkedin): void {
        if ($organizationid) {
            set_config('linkedinorganizationid', $organizationid, 'tool_certificate');
        }

        if ($showshareonlinkedin) {
            set_config('show_shareonlinkedin', $showshareonlinkedin, 'tool_certificate');
        }

        $user = self::getDataGenerator()->create_user();
        $issue->userid = $user->id;

        $table = new my_certificates_table($user->id);

        $anchortag = $table->col_linkedin($issue);

        $link = $this->get_href_value_from_anchor_tag($anchortag);
        $url = new \moodle_url(my_certificates_table::LINKEDIN_ADD_TO_PROFILE_URL, $params);

        self::assertEquals($url->out(false), $link);
    }

    /**
     * Data provider for test_col_linkedin()
     *
     * @return array[]
     */
    public static function col_linkedin_provider(): array {
        return [
            [(object)[
                'id' => '6',
                'expires' => '0',
                'code' => '0123456789SS',
                'timecreated' => 1634376554,
                'templateid' => '1',
                'contextid' => '1',
                'name' => 'Certificate demo template',
            ], [
                'name' => 'Certificate demo template',
                'issueYear' => '2021',
                'issueMonth' => '10',
                'certId' => '0123456789SS',
                'certUrl' => 'https://www.example.com/moodle/admin/tool/certificate/index.php?code=0123456789SS',
            ], null, my_certificates_table::SHOW_LINK_TO_VERIFICATION_PAGE, ],
            [(object)[
                'id' => '6',
                'expires' => '0',
                'code' => '0123456789SS',
                'timecreated' => 1500370154,
                'templateid' => '1',
                'contextid' => '1',
                'name' => 'Certificate demo template',
            ], [
                'name' => 'Certificate demo template',
                'issueYear' => '2017',
                'issueMonth' => '07',
                'certId' => '0123456789SS',
                'certUrl' => 'https://www.example.com/moodle/admin/tool/certificate/index.php?code=0123456789SS',
                'organizationId' => '123',
            ], 123, my_certificates_table::SHOW_LINK_TO_VERIFICATION_PAGE, ],
            [(object)[
                'id' => '6',
                'expires' => '123',
                'code' => '0123456789SS',
                'timecreated' => 1568626154,
                'templateid' => '1',
                'contextid' => '1',
                'name' => 'Certificate demo template',
            ], [
                'name' => 'Certificate demo template',
                'issueYear' => '2019',
                'issueMonth' => '09',
                'certId' => '0123456789SS',
                'certUrl' => 'https://www.example.com/moodle/admin/tool/certificate/index.php?code=0123456789SS',
                'expirationYear' => '1970',
                'expirationMonth' => '01',
            ], null, my_certificates_table::SHOW_LINK_TO_VERIFICATION_PAGE, ],
            [(object)[
                'id' => '6',
                'expires' => '123',
                'code' => '0123456789SS',
                'timecreated' => 1705573754,
                'templateid' => '1',
                'contextid' => '1',
                'name' => 'Certificate demo template',
            ], [
                'name' => 'Certificate demo template',
                'issueYear' => '2024',
                'issueMonth' => '01',
                'certId' => '0123456789SS',
                'certUrl' => 'https://www.example.com/moodle/admin/tool/certificate/index.php?code=0123456789SS',
                'expirationYear' => '1970',
                'expirationMonth' => '01',
                'organizationId' => '123',
            ], 123, my_certificates_table::SHOW_LINK_TO_VERIFICATION_PAGE, ],
            [(object)[
                'id' => '6',
                'expires' => '0',
                'code' => '0123456789SS',
                'timecreated' => 1634376554,
                'templateid' => '1',
                'contextid' => '1',
                'name' => 'Certificate demo template',
            ], [
                'name' => 'Certificate demo template',
                'issueYear' => '2021',
                'issueMonth' => '10',
                'certId' => '0123456789SS',
                'certUrl' => 'https://www.example.com/moodle/admin/tool/certificate/view.php?code=0123456789SS',
            ], null, my_certificates_table::SHOW_LINK_TO_CERTIFICATE_PAGE, ],
            [(object)[
                'id' => '6',
                'expires' => '0',
                'code' => '0123456789SS',
                'timecreated' => 1500370154,
                'templateid' => '1',
                'contextid' => '1',
                'name' => 'Certificate demo template',
            ], [
                'name' => 'Certificate demo template',
                'issueYear' => '2017',
                'issueMonth' => '07',
                'certId' => '0123456789SS',
                'certUrl' => 'https://www.example.com/moodle/admin/tool/certificate/view.php?code=0123456789SS',
                'organizationId' => '123',
            ], 123, my_certificates_table::SHOW_LINK_TO_CERTIFICATE_PAGE, ],
            [(object)[
                'id' => '6',
                'expires' => '123',
                'code' => '0123456789SS',
                'timecreated' => 1568626154,
                'templateid' => '1',
                'contextid' => '1',
                'name' => 'Certificate demo template',
            ], [
                'name' => 'Certificate demo template',
                'issueYear' => '2019',
                'issueMonth' => '09',
                'certId' => '0123456789SS',
                'certUrl' => 'https://www.example.com/moodle/admin/tool/certificate/view.php?code=0123456789SS',
                'expirationYear' => '1970',
                'expirationMonth' => '01',
            ], null, my_certificates_table::SHOW_LINK_TO_CERTIFICATE_PAGE, ],
            [(object)[
                'id' => '6',
                'expires' => '123',
                'code' => '0123456789SS',
                'timecreated' => 1705573754,
                'templateid' => '1',
                'contextid' => '1',
                'name' => 'Certificate demo template',
            ], [
                'name' => 'Certificate demo template',
                'issueYear' => '2024',
                'issueMonth' => '01',
                'certId' => '0123456789SS',
                'certUrl' => 'https://www.example.com/moodle/admin/tool/certificate/view.php?code=0123456789SS',
                'expirationYear' => '1970',
                'expirationMonth' => '01',
                'organizationId' => '123',
            ], 123, my_certificates_table::SHOW_LINK_TO_CERTIFICATE_PAGE, ],
        ];
    }

    /**
     * Gets the href attribute value from an anchor tag
     *
     * @param string $anchortag
     * @return string
     */
    private function get_href_value_from_anchor_tag($anchortag): string {
        $matches = null;

        preg_match('/<a\s+(?:[^>]*?\s+)?href=(["\'])(.*?)\1/', $anchortag, $matches);

        return $matches[2];
    }

    /**
     * A certificate stored without an expiry, as a certification without an end date issues it, is shared as one that
     * never expires; the name is the one the page shows, not its multilang markup. The app's link is the same.
     */
    public function test_the_shared_link_of_a_certificate_that_never_expires(): void {
        global $DB;
        filter_set_global_state('multilang', TEXTFILTER_ON);
        filter_set_applies_to_strings('multilang', true);
        \filter_manager::reset_caches();
        set_config('show_shareonlinkedin', my_certificates_table::SHOW_LINK_TO_VERIFICATION_PAGE, 'tool_certificate');
        $certgenerator = self::getDataGenerator()->get_plugin_generator('tool_certificate');
        $name = '<span lang="en" class="multilang">Tom & Ann</span><span lang="pt_br" class="multilang">Outro</span>';
        $template = $certgenerator->create_template((object) ['name' => 'X']);
        $DB->set_field('tool_certificate_templates', 'name', $name, ['id' => $template->get_id()]);
        $user = self::getDataGenerator()->create_user();
        $this->redirectMessages();
        $template->issue_certificate($user->id, null);
        $template->issue_certificate($user->id, 1893456000);
        $this->setUser($user);

        $table = new my_certificates_table($user->id);
        $issues = array_values(certificate::get_issues_for_user($user->id, 0, 0, 'id ASC'));
        $this->assertNull($issues[0]->expires);
        $app = array_column(output\mobile::mobile_my_certificates_data((int) $user->id)['certificates'], 'shareurl', 'id');
        foreach ($issues as $i => $issue) {
            $web = $this->get_href_value_from_anchor_tag($table->col_linkedin($issue));
            foreach ([html_entity_decode($web), $app[$issue->id]] as $url) {
                parse_str(parse_url($url, PHP_URL_QUERY), $params);
                $this->assertSame('Tom & Ann', $params['name']);
                // Control: the second one expires, and says when.
                $this->assertSame($i === 1, isset($params['expirationYear']), $url);
                $this->assertSame($i === 1, isset($params['expirationMonth']), $url);
            }
        }
    }
}
