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
use bookingextension_parentmanager\local\relations;
use context_course;
use context_user;
use mod_booking\booking_bookit;
use mod_booking\enrollink;
use mod_booking\form\condition\customform_form;
use mod_booking\local\customform\customformelements;
use mod_booking\singleton_service;
use stdClass;

defined('MOODLE_INTERNAL') || die();
global $CFG;
require_once($CFG->dirroot . '/mod/booking/lib.php');

/**
 * Tests for the links between parents and children and the booking form element for the children.
 *
 * @package     bookingextension_parentmanager
 * @category    test
 * @copyright   2026 Wunderbyte GmbH <info@wunderbyte.at>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \bookingextension_parentmanager\local\relations
 * @covers      \bookingextension_parentmanager\local\customformelements\children
 */
final class children_element_test extends advanced_testcase {
    /** @var string answer key of the element in the options of these tests */
    private const IDENTIFIER = 'customform_parentmanagerchildren_1';

    /** @var int id of the parent role */
    private int $roleid = 0;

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
        $_POST = [];
    }

    /**
     * Children and parents are read from the role assignments in the user context, only for the chosen roles.
     *
     * @return void
     */
    public function test_relations_follow_the_chosen_roles(): void {
        [$parent, $first, $second, $stranger] = $this->create_family();

        $this->assertEqualsCanonicalizing(
            [(int)$first->id, (int)$second->id],
            array_keys(relations::get_children((int)$parent->id))
        );
        $this->assertSame([(int)$parent->id], array_keys(relations::get_parents((int)$first->id)));
        $this->assertTrue(relations::is_child_of((int)$first->id, (int)$parent->id));
        $this->assertFalse(relations::is_child_of((int)$stranger->id, (int)$parent->id));

        // Another role in the user context does not link.
        $otherrole = create_role('Mentor', 'mentortest', 'Mentor of a user');
        set_role_contextlevels($otherrole, [CONTEXT_USER]);
        role_assign($otherrole, $parent->id, context_user::instance($stranger->id)->id);
        $this->assertArrayNotHasKey((int)$stranger->id, relations::get_children((int)$parent->id));

        // Without a chosen role nobody is linked.
        set_config('parentroles', '', 'bookingextension_parentmanager');
        $this->assertSame([], relations::get_children((int)$parent->id));
    }

    /**
     * The element is offered while the extension is enabled.
     *
     * @return void
     */
    public function test_element_is_offered_while_enabled(): void {
        $this->assertSame(children::class, customformelements::get_class('parentmanagerchildren'));

        set_config('parentmanagerenabled', 0, 'bookingextension_parentmanager');
        customformelements::reset();
        $this->assertNull(customformelements::get_class('parentmanagerchildren'));
    }

    /**
     * The parent has to choose at least one user and only their own children; themselves only if the element allows it.
     *
     * @return void
     */
    public function test_validation_accepts_only_own_children(): void {
        [$parent, $first, $second, $stranger] = $this->create_family();
        $settings = $this->create_option()[0];
        $element = (object)['value' => ''];
        $validate = fn($value, $element) => children::validate(
            self::IDENTIFIER,
            $element,
            [self::IDENTIFIER => $value],
            $settings,
            (int)$parent->id
        );

        $this->assertSame('', $validate([(string)$first->id, (string)$second->id], $element));
        $this->assertNotSame('', $validate([], $element), 'Nobody chosen.');
        $this->assertNotSame('', $validate([(string)$first->id, (string)$stranger->id], $element), 'Not a child.');
        $this->assertNotSame('', $validate([(string)$parent->id], $element), 'The element does not offer the parent.');
        $this->assertSame('', $validate([(string)$parent->id, (string)$first->id], (object)['value' => '1']));

        $this->assertSame(2, children::get_places($first->id . ',' . $second->id, $element));
        $this->assertSame(
            [(int)$first->id, (int)$second->id],
            children::get_users([$first->id, $second->id, $first->id], $element)
        );
    }

    /**
     * The parent chooses two children in the booking form and books: each child gets an own booking
     * and is enrolled in the course, the parent holds no place and is not enrolled.
     *
     * @return void
     */
    public function test_parent_books_two_children_through_the_booking_form(): void {
        global $DB;

        [$parent, $first, $second] = $this->create_family();
        [$settings, $course] = $this->create_option([$parent]);

        $this->setUser($parent);
        $_POST = [
            'id' => (string)$settings->id,
            'userid' => (string)$parent->id,
            self::IDENTIFIER => [(string)$first->id, (string)$second->id],
            'sesskey' => sesskey(),
            '_qf__mod_booking_form_condition_customform_form' => '1',
        ];
        $form = new customform_form(null, null, 'post', '', [], true, $_POST, true);
        $this->assertTrue($form->is_validated(), 'The booking form must validate.');
        $form->process_dynamic_submission();
        $_POST = [];

        booking_bookit::bookit('option', (int)$settings->id, (int)$parent->id);
        booking_bookit::bookit('option', (int)$settings->id, (int)$parent->id);
        singleton_service::destroy_instance();

        $parentanswer = $DB->get_record('booking_answers', ['optionid' => $settings->id, 'userid' => $parent->id], '*', MUST_EXIST);
        $this->assertSame(0, (int)$parentanswer->places);
        $this->assertSame(
            $first->id . ',' . $second->id,
            json_decode($parentanswer->json)->condition_customform->{self::IDENTIFIER}
        );
        $this->assertFalse(is_enrolled(context_course::instance($course->id), (int)$parent->id));
        foreach ([$first, $second] as $child) {
            $answer = $DB->get_record('booking_answers', ['optionid' => $settings->id, 'userid' => $child->id], '*', MUST_EXIST);
            $this->assertSame((int)MOD_BOOKING_STATUSPARAM_BOOKED, (int)$answer->waitinglist);
            $this->assertTrue(is_enrolled(context_course::instance($course->id), (int)$child->id));
        }
    }

    /**
     * A parent with two children, and a user who is not linked.
     *
     * @return stdClass[] [parent, first child, second child, stranger]
     */
    private function create_family(): array {
        $generator = $this->getDataGenerator();
        $parent = $generator->create_user(['firstname' => 'Pat', 'lastname' => 'Parent']);
        $first = $generator->create_user(['firstname' => 'Ann', 'lastname' => 'Child']);
        $second = $generator->create_user(['firstname' => 'Ben', 'lastname' => 'Child']);
        $stranger = $generator->create_user(['firstname' => 'Sam', 'lastname' => 'Stranger']);
        foreach ([$first, $second] as $child) {
            role_assign($this->roleid, $parent->id, context_user::instance($child->id)->id);
        }
        return [$parent, $first, $second, $stranger];
    }

    /**
     * An option whose booking form has the element, with autoenrol into a connected course.
     *
     * @param stdClass[] $students users to enrol in the course of the booking instance
     * @return array [settings, connected course]
     */
    private function create_option(array $students = []): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        foreach ($students as $student) {
            $generator->enrol_user($student->id, $course->id, 'student');
        }
        $connectedcourse = $generator->create_course();
        /** @var \mod_booking_generator $plugingenerator */
        $plugingenerator = $generator->get_plugin_generator('mod_booking');
        $booking = $plugingenerator->create_instance(['course' => $course->id, 'autoenrol' => 1]);

        $option = $plugingenerator->create_option((object)[
            'bookingid' => $booking->id,
            'text' => 'Parent booking test option',
            'chooseorcreatecourse' => 1,
            'courseid' => $connectedcourse->id,
            'enrolmentstatus' => 2,
            'maxanswers' => 10,
            'importing' => 1,
            'bo_cond_customform_restrict' => 1,
            'bo_cond_customform_select_1_1' => 'parentmanagerchildren',
            'bo_cond_customform_label_1_1' => 'For whom',
            'bo_cond_customform_value_1_1' => '',
        ]);
        singleton_service::destroy_instance();

        return [singleton_service::get_instance_of_booking_option_settings((int)$option->id), $connectedcourse];
    }
}
