<?php
// This file is part of Moodle - http://moodle.org/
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

namespace bookingextension_parentmanager;

use advanced_testcase;
use context_user;
use mod_booking\booking_rules\conditions_info;
use mod_booking\output\ruleslist;
use mod_booking\singleton_service;

defined('MOODLE_INTERNAL') || die();
global $CFG;
require_once($CFG->dirroot . '/mod/booking/lib.php');
require_once($CFG->libdir . '/adminlib.php');

/**
 * Tests for the booking rule condition "children or parents of the user of the event".
 *
 * @package     bookingextension_parentmanager
 * @category    test
 * @copyright   2026 Wunderbyte GmbH <info@wunderbyte.at>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \bookingextension_parentmanager\rules\conditions\select_related_users_of_eventuser
 */
final class related_users_condition_test extends advanced_testcase {
    /** @var int id of the parent role */
    private int $roleid = 0;

    /**
     * Setup: the extension is enabled and a parent role in the user context is chosen.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();

        $this->roleid = create_role('Parent', 'parenttest', 'Parent of a user');
        set_role_contextlevels($this->roleid, [CONTEXT_USER]);
        set_config('parentmanagerenabled', 1, 'bookingextension_parentmanager');
        set_config('parentroles', (string)$this->roleid, 'bookingextension_parentmanager');
    }

    /**
     * The condition is found by mod_booking like its own conditions.
     *
     * @return void
     */
    public function test_condition_is_offered_by_mod_booking(): void {
        $condition = conditions_info::get_condition('select_related_users_of_eventuser');
        $this->assertNotNull($condition);
        $this->assertSame('select_related_users_of_eventuser', $condition->get_name_of_condition(false));
    }

    /**
     * A saved rule names the extension as the component of its condition, so the list of the
     * rules shows the localized name of the condition.
     *
     * @return void
     */
    public function test_rules_list_shows_the_name_of_the_condition(): void {
        $condition = conditions_info::get_condition('select_related_users_of_eventuser');
        $data = (object)[
            'rulejson' => json_encode(['name' => 'Family note']),
            'parentmanagerdirection' => 'parents',
            'condition_select_user_from_event_type' => 'relateduserid',
        ];
        $condition->save_condition($data);
        $this->assertSame('bookingextension_parentmanager', json_decode($data->rulejson)->conditioncomponent);

        $list = new ruleslist([(object)[
            'id' => 1,
            'rulename' => 'rule_react_on_event',
            'rulejson' => $data->rulejson,
            'contextid' => 1,
            'isactive' => 1,
            'useastemplate' => 0,
        ]], 1);
        $this->assertSame(
            get_string('selectrelatedusersofeventuser', 'bookingextension_parentmanager'),
            $list->rules[0]['localizedconditionname']
        );
    }

    /**
     * The settings page offers the roles of the user context as parent roles.
     *
     * @return void
     */
    public function test_settings_offer_the_roles_of_the_user_context(): void {
        $roles = parentmanager::get_user_context_roles();
        $this->assertArrayHasKey($this->roleid, $roles);
        $this->assertArrayNotHasKey((int)get_config('core', 'defaultuserroleid'), $roles);

        $adminroot = admin_get_root(true, true);
        $page = $adminroot->locate('bookingextension_parentmanager_settings');
        $this->assertNotNull($page);
        $names = [];
        foreach ($page->settings as $setting) {
            $names[] = $setting->plugin . '/' . $setting->name;
        }
        $this->assertContains('bookingextension_parentmanager/parentroles', $names);
        $this->assertContains('bookingextension_parentmanager/parentmanagerenabled', $names);
    }

    /**
     * A rule on the booking of a parent writes to the children of the parent, not to the parent.
     *
     * @return void
     */
    public function test_rule_writes_to_the_children_of_the_booked_user(): void {
        [$parent, $first, $second, $stranger] = $this->create_family();
        [$optionid, $cmid] = $this->create_option_and_rule('children', [$parent, $first, $second, $stranger]);

        $option = singleton_service::get_instance_of_booking_option($cmid, $optionid);
        $option->user_submit_response($parent, 0, 0, 0, MOD_BOOKING_VERIFIED);

        $this->assertEqualsCanonicalizing([(int)$first->id, (int)$second->id], $this->recipients());
    }

    /**
     * A rule on the booking of a child writes to the parents of the child.
     *
     * @return void
     */
    public function test_rule_writes_to_the_parents_of_the_booked_user(): void {
        [$parent, $first, $second, $stranger] = $this->create_family();
        [$optionid, $cmid] = $this->create_option_and_rule('parents', [$parent, $first, $second, $stranger]);

        $option = singleton_service::get_instance_of_booking_option($cmid, $optionid);
        $option->user_submit_response($first, 0, 0, 0, MOD_BOOKING_VERIFIED);

        $this->assertSame([(int)$parent->id], $this->recipients());

        // A user without parents gets no mail to anybody.
        $this->clear_mail_tasks();
        $option->user_submit_response($stranger, 0, 0, 0, MOD_BOOKING_VERIFIED);
        $this->assertSame([], $this->recipients());
    }

    /**
     * The recipients of the queued rule mails of this test.
     *
     * @return int[]
     */
    private function recipients(): array {
        $userids = [];
        foreach (\core\task\manager::get_adhoc_tasks('\mod_booking\task\send_mail_by_rule_adhoc') as $task) {
            $customdata = $task->get_custom_data();
            if (str_contains(json_encode($customdata), 'Family note')) {
                $userids[] = (int)$customdata->userid;
            }
        }
        sort($userids);
        return $userids;
    }

    /**
     * Remove the queued rule mails.
     *
     * @return void
     */
    private function clear_mail_tasks(): void {
        global $DB;
        $DB->delete_records('task_adhoc', ['classname' => '\mod_booking\task\send_mail_by_rule_adhoc']);
    }

    /**
     * A parent with two children, and a user who is not linked.
     *
     * @return \stdClass[] [parent, first child, second child, stranger]
     */
    private function create_family(): array {
        $generator = $this->getDataGenerator();
        $parent = $generator->create_user();
        $first = $generator->create_user();
        $second = $generator->create_user();
        $stranger = $generator->create_user();
        foreach ([$first, $second] as $child) {
            role_assign($this->roleid, $parent->id, context_user::instance($child->id)->id);
        }
        return [$parent, $first, $second, $stranger];
    }

    /**
     * An option and a rule that writes to the related users of the booked user.
     *
     * @param string $direction children or parents
     * @param \stdClass[] $users users to enrol in the course of the booking instance
     * @return array [optionid, cmid]
     */
    private function create_option_and_rule(string $direction, array $users): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        foreach ($users as $user) {
            $generator->enrol_user($user->id, $course->id, 'student');
        }
        /** @var \mod_booking_generator $plugingenerator */
        $plugingenerator = $generator->get_plugin_generator('mod_booking');
        $booking = $plugingenerator->create_instance(['course' => $course->id]);
        $option = $plugingenerator->create_option((object)[
            'bookingid' => $booking->id,
            'text' => 'Rule test option',
            'courseid' => $course->id,
            'maxanswers' => 10,
            'coursestarttime_0' => strtotime('now + 1 day'),
            'courseendtime_0' => strtotime('now + 2 day'),
        ]);

        $plugingenerator->create_rule([
            'name' => 'Family note',
            'conditionname' => 'select_related_users_of_eventuser',
            'contextid' => 1,
            'conditiondata' => json_encode(['direction' => $direction, 'userfromeventtype' => 'relateduserid']),
            'actionname' => 'send_mail',
            'actiondata' => '{"sendical":0,"sendicalcreateorcancel":"",'
                . '"subject":"Family note {title}","template":"x","templateformat":"1"}',
            'rulename' => 'rule_react_on_event',
            'ruledata' => '{"boevent":"\\\\mod_booking\\\\event\\\\bookingoption_booked",'
                . '"condition":"0","aftercompletion":1,"cancelrules":[]}',
        ]);
        singleton_service::destroy_instance();

        $settings = singleton_service::get_instance_of_booking_option_settings((int)$option->id);
        return [(int)$option->id, (int)$settings->cmid];
    }
}
