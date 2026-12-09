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
use bookingextension_parentmanager\local\customformelements\children;
use context_course;
use context_user;
use mod_booking\bo_availability\conditions\customform;
use mod_booking\booking_option;
use mod_booking\enrollink;
use mod_booking\local\customform\customformelements;
use mod_booking\local\mobile\customformstore;
use mod_booking\local\mobile\slotbookingstore;
use mod_booking\local\slotbooking\slot_answer;
use mod_booking\local\slotbooking\slot_availability;
use mod_booking\local\slotbooking\slot_update_service;
use mod_booking\singleton_service;
use moodle_exception;
use stdClass;

defined('MOODLE_INTERNAL') || die();
global $CFG;
require_once($CFG->dirroot . '/mod/booking/lib.php');

/**
 * Tests for parents who book slots with the element for the children: for themselves too, moving the
 * slot of the children, and the minimum notice before the slot starts.
 *
 * @package     bookingextension_parentmanager
 * @category    test
 * @copyright   2026 Wunderbyte GmbH <info@wunderbyte.at>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \bookingextension_parentmanager\local\customformelements\children
 * @covers      \mod_booking\local\slotbooking\slot_update_service
 * @covers      \mod_booking\local\slotbooking\slot_notice_policy
 */
final class parent_slot_booking_test extends advanced_testcase {
    /** @var string answer key of the element in the options of these tests */
    private const IDENTIFIER = 'customform_parentmanagerchildren_1';

    /** @var int id of the parent role */
    private int $roleid = 0;

    /** @var stdClass the course of the booking instance */
    private stdClass $course;

    /** @var stdClass the course the option enrols its users in */
    private stdClass $connectedcourse;

    /**
     * Setup: the extension is enabled and a parent role in the user context is chosen.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // The children are booked in an own transaction, which the reset by rollback would hide.
        $this->preventResetByRollback();
        $this->setAdminUser();

        $this->roleid = create_role('Parent', 'parenttest', 'Parent of a user');
        set_role_contextlevels($this->roleid, [CONTEXT_USER]);
        set_config('parentmanagerenabled', 1, 'bookingextension_parentmanager');
        set_config('parentroles', (string)$this->roleid, 'bookingextension_parentmanager');
        customformelements::reset();
    }

    /**
     * Mandatory clean-up after each test.
     */
    public function tearDown(): void {
        parent::tearDown();
        customformelements::reset();
        enrollink::destroy_instances();
    }

    /**
     * The element offers the parent too: the parent books for themselves and both children. Each of
     * them holds one place on the slot and is enrolled, the list shows the three names, and a move
     * of the parent moves all three.
     *
     * @return void
     */
    public function test_parent_books_for_themselves_and_the_children(): void {
        [$parent, $first, $second] = $this->create_family();
        $optionid = $this->create_slot_option('1');
        [$slot, $other] = $this->far_slots($optionid, (int)$first->id);

        // The element of the option accepts the parent as one of the chosen users.
        $settings = singleton_service::get_instance_of_booking_option_settings($optionid);
        $element = customform::find_element_by_id(customform::return_formelements($settings), 1);
        $this->assertSame('', children::validate(
            self::IDENTIFIER,
            $element,
            [self::IDENTIFIER => [(string)$parent->id, (string)$first->id, (string)$second->id]],
            $settings,
            (int)$parent->id
        ));
        $this->assertTrue($this->book($optionid, $parent, [$parent, $first, $second], [$slot]));

        foreach ([$parent, $first, $second] as $user) {
            $answer = $this->answer($optionid, $user);
            $this->assertSame((int)MOD_BOOKING_STATUSPARAM_BOOKED, (int)$answer->waitinglist);
            $this->assertSame(1, (int)$answer->places, 'Every chosen user holds one place.');
            $this->assertSame([$slot], $this->slot_keys($answer));
            $this->assertTrue($this->is_enrolled($user));
        }
        $this->assertSame(3, $this->occupancy($optionid, $slot));

        $settings = singleton_service::get_instance_of_booking_option_settings($optionid);
        $this->assertSame(
            implode(', ', [fullname($parent), fullname($first), fullname($second)]),
            customform::get_customform_field_value($settings, $this->answer($optionid, $parent), 1)
        );

        $this->setUser($parent);
        slot_update_service::apply($optionid, (int)$this->answer($optionid, $parent)->id, (int)$parent->id, [$other]);
        $this->reset_state($optionid);
        foreach ([$parent, $first, $second] as $user) {
            $this->assertSame([$other], $this->slot_keys($this->answer($optionid, $user)));
        }
        $this->assertSame(0, $this->occupancy($optionid, $slot));
        $this->assertSame(3, $this->occupancy($optionid, $other));
    }

    /**
     * The parent moves the slot booked for the children: both children move with it, the parent
     * still holds no place. A child cannot move the slot.
     *
     * @return void
     */
    public function test_parent_moves_the_slot_of_the_children(): void {
        [$parent, $first, $second] = $this->create_family();
        $optionid = $this->create_slot_option('');
        [$slot, $other] = $this->far_slots($optionid, (int)$first->id);
        $this->assertTrue($this->book($optionid, $parent, [$first, $second], [$slot]));

        $this->setUser($first);
        $childbaid = (int)$this->answer($optionid, $first)->id;
        try {
            slot_update_service::plan($optionid, $childbaid, (int)$first->id, [$other]);
            $this->fail('A child must not move the slot the parent booked.');
        } catch (moodle_exception $e) {
            $this->assertSame('slot_rebook_not_allowed', $e->errorcode);
        }

        $this->setUser($parent);
        $parentbaid = (int)$this->answer($optionid, $parent)->id;
        $this->assertSame([], slot_update_service::plan($optionid, $parentbaid, (int)$parent->id, [$other])['errors']);
        slot_update_service::apply($optionid, $parentbaid, (int)$parent->id, [$other]);
        $this->reset_state($optionid);

        foreach ([$first, $second] as $child) {
            $answer = $this->answer($optionid, $child);
            $this->assertSame((int)MOD_BOOKING_STATUSPARAM_BOOKED, (int)$answer->waitinglist);
            $this->assertSame([$other], $this->slot_keys($answer));
            $this->assertTrue($this->is_enrolled($child));
        }
        $this->assertSame(0, (int)$this->answer($optionid, $parent)->places);
        $this->assertFalse($this->is_enrolled($parent));
        $this->assertSame(0, $this->occupancy($optionid, $slot));
        $this->assertSame(2, $this->occupancy($optionid, $other));
    }

    /**
     * With a minimum notice of 24 hours the parent is offered no slot that starts earlier, cannot book
     * such a slot for the children and cannot move their booking into one. Slots later are booked
     * for both children.
     *
     * @return void
     */
    public function test_minimum_notice_of_24_hours_applies_to_the_parent(): void {
        global $DB;

        [$parent, $first, $second] = $this->create_family();
        $optionid = $this->create_slot_option('', ['slot_booking_notice_minutes' => 1440]);
        $near = $this->slot_after($optionid, (int)$first->id, time() + HOURSECS);
        [$far] = $this->far_slots($optionid, (int)$first->id);

        // The slots offered to the parent start 24 hours from now at the earliest.
        $this->setUser($parent);
        $now = time();
        $offered = array_filter(
            slot_availability::get_slots_with_status($optionid, (int)$parent->id),
            fn(array $slot): bool => $slot['status'] === 'open'
        );
        $this->assertNotEmpty($offered);
        $this->assertGreaterThanOrEqual($now + DAYSECS, min(array_map('intval', array_column($offered, 'start'))));
        [$nearstart, $nearend] = array_map('intval', explode(':', $near));
        $this->assertFalse(slot_availability::is_slot_available($optionid, $nearstart, $nearend, (int)$parent->id));

        // A slot inside the notice is not booked, for none of the children.
        try {
            $booked = $this->book($optionid, $parent, [$first, $second], [$near]);
        } catch (moodle_exception $e) {
            $this->assertStringContainsString(format_time(DAYSECS), $e->getMessage());
            $booked = false;
        }
        $this->reset_state($optionid);
        $this->assertFalse($booked, 'A slot inside the notice must not be booked.');
        $this->assertSame(0, $DB->count_records('booking_answers', ['optionid' => $optionid]));

        // A slot after the notice is booked for both children.
        $this->assertTrue($this->book($optionid, $parent, [$first, $second], [$far]));
        foreach ([$first, $second] as $child) {
            $this->assertSame([$far], $this->slot_keys($this->answer($optionid, $child)));
        }

        // The booking cannot be moved into the notice.
        $this->setUser($parent);
        $baid = (int)$this->answer($optionid, $parent)->id;
        $this->assertContains(
            'slot_update_unavailable',
            slot_update_service::plan($optionid, $baid, (int)$parent->id, [$near])['errors']
        );
        try {
            slot_update_service::apply($optionid, $baid, (int)$parent->id, [$near]);
            $this->fail('The move into the notice must be refused.');
        } catch (moodle_exception $e) {
            $this->assertSame('slot_update_unavailable', $e->errorcode);
        }
        $this->reset_state($optionid);
        foreach ([$first, $second] as $child) {
            $this->assertSame([$far], $this->slot_keys($this->answer($optionid, $child)));
        }
        $this->assertSame(0, $this->occupancy($optionid, $near));
    }

    /**
     * The parent fills in the booking form for the chosen users, selects the slots and books.
     *
     * @param int $optionid
     * @param stdClass $parent
     * @param stdClass[] $users
     * @param string[] $keys slots as start:end
     * @return bool whether the booking was made
     */
    private function book(int $optionid, stdClass $parent, array $users, array $keys): bool {
        $this->setUser($parent);
        (new customformstore((int)$parent->id, $optionid))->set_customform_data((object)[
            'id' => $optionid,
            'userid' => $parent->id,
            self::IDENTIFIER => implode(',', array_map(fn(stdClass $user): int => (int)$user->id, $users)),
        ]);
        (new slotbookingstore((int)$parent->id, $optionid))->set_slotbooking_data((object)[
            'slot_selection' => implode(',', $keys),
            'slot_teacher_selection' => json_encode([]),
        ]);
        singleton_service::destroy_instance();

        $settings = singleton_service::get_instance_of_booking_option_settings($optionid);
        $option = singleton_service::get_instance_of_booking_option((int)$settings->cmid, $optionid);
        $booked = (bool)$option->user_submit_response($parent, 0, 0, 0, MOD_BOOKING_VERIFIED);
        $this->reset_state($optionid);
        return $booked;
    }

    /**
     * A parent with two children, all enrolled in the course of the booking instance.
     *
     * @return stdClass[] [parent, first child, second child]
     */
    private function create_family(): array {
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $parent = $generator->create_user(['firstname' => 'Pat', 'lastname' => 'Parent']);
        $first = $generator->create_user(['firstname' => 'Ann', 'lastname' => 'Child']);
        $second = $generator->create_user(['firstname' => 'Ben', 'lastname' => 'Child']);
        foreach ([$parent, $first, $second] as $user) {
            $generator->enrol_user($user->id, $this->course->id, 'student');
        }
        foreach ([$first, $second] as $child) {
            role_assign($this->roleid, $parent->id, context_user::instance($child->id)->id);
        }
        return [$parent, $first, $second];
    }

    /**
     * A fixed slot option with hourly slots all day, whose booking form has the element for the children.
     *
     * @param string $value value of the element: 1 offers the parent too
     * @param array $overrides settings of the option that differ from the defaults of these tests
     * @return int option id
     */
    private function create_slot_option(string $value, array $overrides = []): int {
        $generator = $this->getDataGenerator();
        $this->connectedcourse = $generator->create_course();
        /** @var \mod_booking_generator $plugingenerator */
        $plugingenerator = $generator->get_plugin_generator('mod_booking');
        $booking = $plugingenerator->create_instance(['course' => $this->course->id, 'autoenrol' => 1, 'cancancelbook' => 1]);

        $record = [
            'bookingid' => $booking->id,
            'text' => 'Parent slot test option',
            'chooseorcreatecourse' => 1,
            'courseid' => $this->connectedcourse->id,
            'enrolmentstatus' => 2,
            'optiontype' => MOD_BOOKING_OPTIONTYPE_SLOTBOOKING,
            'maxanswers' => 20,
            'slot_enabled' => 1,
            'slot_type' => 'fixed',
            'slot_duration_minutes' => 60,
            'slot_interval_minutes' => 60,
            'slot_custom_max_duration' => HOURSECS,
            'slot_custom_min_duration' => HOURSECS,
            'slot_custom_max_days' => DAYSECS,
            'slot_custom_start_interval_minutes' => 60,
            'slot_opening_time' => '00:00',
            'slot_closing_time' => '23:59',
            'slot_valid_from' => 0,
            'slot_valid_until' => 0,
            'slot_max_participants_per_slot' => 3,
            'slot_max_slots_per_user' => 1,
            'slot_booking_view_mode' => 'list',
            'slot_add_examiners' => 0,
            'slot_teachers_required' => 0,
            'slot_allow_self_rebooking' => 1,
            'slot_change_deadline_minutes' => '',
            'bo_cond_customform_restrict' => 1,
            'bo_cond_customform_select_1_1' => 'parentmanagerchildren',
            'bo_cond_customform_label_1_1' => 'Who is this booking for?',
            'bo_cond_customform_value_1_1' => $value,
        ];
        for ($day = 1; $day <= 7; $day++) {
            $record['slot_day_' . $day] = 1;
        }

        $option = $plugingenerator->create_option((object)array_merge($record, $overrides));
        singleton_service::destroy_instance();
        return (int)$option->id;
    }

    /**
     * Two open slots two and three days from now, far outside any notice.
     *
     * @param int $optionid
     * @param int $userid a user who is not the admin
     * @return string[] two slots as start:end
     */
    private function far_slots(int $optionid, int $userid): array {
        return [
            $this->slot_after($optionid, $userid, time() + 2 * DAYSECS),
            $this->slot_after($optionid, $userid, time() + 3 * DAYSECS),
        ];
    }

    /**
     * The first open slot that starts at or after the given time.
     *
     * Read by the admin for another user, so no notice applies and the near slots are listed too.
     *
     * @param int $optionid
     * @param int $userid a user who is not the admin
     * @param int $after timestamp
     * @return string slot as start:end
     */
    private function slot_after(int $optionid, int $userid, int $after): string {
        global $USER;

        $previous = $USER;
        $this->setAdminUser();
        foreach (slot_availability::get_slots_with_status($optionid, $userid) as $slot) {
            if ((int)$slot['start'] >= $after && $slot['status'] === 'open') {
                $this->setUser($previous);
                return (int)$slot['start'] . ':' . (int)$slot['end'];
            }
        }
        $this->fail('No open slot found after ' . userdate($after));
    }

    /**
     * The slots of the answer, as start:end.
     *
     * @param stdClass $answer
     * @return string[]
     */
    private function slot_keys(stdClass $answer): array {
        return array_map(
            static fn(array $slot): string => $slot['start'] . ':' . $slot['end'],
            slot_answer::get_slot_data($answer)['slots'] ?? []
        );
    }

    /**
     * The booking answer of the user for the option.
     *
     * @param int $optionid
     * @param stdClass $user
     * @return stdClass
     */
    private function answer(int $optionid, stdClass $user): stdClass {
        global $DB;

        return $DB->get_record('booking_answers', ['optionid' => $optionid, 'userid' => $user->id], '*', MUST_EXIST);
    }

    /**
     * Whether the user is enrolled in the connected course.
     *
     * @param stdClass $user
     * @return bool
     */
    private function is_enrolled(stdClass $user): bool {
        return is_enrolled(context_course::instance($this->connectedcourse->id), (int)$user->id);
    }

    /**
     * Number of places taken on the given slot.
     *
     * @param int $optionid
     * @param string $key slot as start:end
     * @return int
     */
    private function occupancy(int $optionid, string $key): int {
        $this->reset_state($optionid);
        [$start, $end] = array_map('intval', explode(':', $key));
        return slot_availability::count_bookings($optionid, $start, $end);
    }

    /**
     * Drop the request caches, so the next read sees the answers as they are in the database.
     *
     * @param int $optionid
     * @return void
     */
    private function reset_state(int $optionid): void {
        singleton_service::destroy_instance();
        enrollink::destroy_instances();
        slot_availability::clear_request_cache($optionid);
        booking_option::purge_cache_for_answers($optionid);
    }
}
