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

/**
 * English strings for bookingextension_parentmanager.
 *
 * @package     bookingextension_parentmanager
 * @copyright   2026 Wunderbyte GmbH <info@wunderbyte.at>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['choosechild'] = 'Choose at least one person.';
$string['elementchildren'] = 'Book for linked users (children)';
$string['enabled'] = 'Enable bookings by parents';
$string['enabled_desc'] = 'Offers the booking form element "Book for linked users (children)" and the rule condition for children and parents.';
$string['heading'] = 'Bookings by parents';
$string['heading_desc'] = 'Parents book and pay for the users linked to them. Each chosen child gets an own booking and is enrolled in the course. A parent is linked to a child by a role assignment in the user context of the child, as the parent role of Moodle or local_parentmanager create it.';
$string['myself'] = 'Myself';
$string['nochildren'] = 'No users are linked to you.';
$string['notyourchild'] = 'You can only book for users who are linked to you.';
$string['parentroles'] = 'Parent roles';
$string['parentroles_desc'] = 'A user with one of these roles in the user context of another user is a parent of this user. Without a role, nobody is linked.';
$string['pluginname'] = 'Bookings by parents';
$string['privacy:metadata'] = 'The extension stores no personal data. The links between parents and children are role assignments, the bookings are stored by the booking module.';
$string['relateddirection'] = 'Recipients';
$string['relateddirection_children'] = 'Children of the user';
$string['relateddirection_parents'] = 'Parents of the user';
$string['selectrelatedusersofeventuser'] = 'Children or parents of the user of the event';
