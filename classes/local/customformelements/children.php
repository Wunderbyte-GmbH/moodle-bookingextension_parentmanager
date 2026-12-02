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

namespace bookingextension_parentmanager\local\customformelements;

use bookingextension_parentmanager\local\relations;
use mod_booking\booking_option_settings;
use mod_booking\local\interfaces\bookingextension\customformelement_users_interface;
use MoodleQuickForm;
use stdClass;

/**
 * Booking form element: the parent chooses the children the booking is for.
 *
 * Each chosen child takes one place: the price is multiplied by the number of children, and each
 * child gets an own booking (on a slot booking option with the slots of the parent) and is enrolled
 * in the course. If the value configured on the element is 1, the parent may choose themselves too.
 *
 * @package     bookingextension_parentmanager
 * @copyright   2026 Wunderbyte GmbH <info@wunderbyte.at>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class children implements customformelement_users_interface {
    /**
     * The key of the type.
     *
     * @return string
     */
    public static function get_type(): string {
        return 'parentmanagerchildren';
    }

    /**
     * The name of the type.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('elementchildren', 'bookingextension_parentmanager');
    }

    /**
     * Adds the selection of the children to the booking form.
     *
     * @param MoodleQuickForm $mform
     * @param string $identifier
     * @param stdClass $formelement
     * @param booking_option_settings $settings
     * @param int $userid the parent
     * @return void
     */
    public static function add_to_form(
        MoodleQuickForm $mform,
        string $identifier,
        stdClass $formelement,
        booking_option_settings $settings,
        int $userid
    ): void {
        $choices = self::get_choices($formelement, $userid);
        $label = format_string($formelement->label ?? '') ?: get_string('elementchildren', 'bookingextension_parentmanager');

        if (empty($choices)) {
            $mform->addElement(
                'static',
                $identifier . '_none',
                $label,
                get_string('nochildren', 'bookingextension_parentmanager')
            );
            return;
        }

        $mform->addElement('autocomplete', $identifier, $label, $choices, ['multiple' => true]);
        $mform->setType($identifier, PARAM_INT);
    }

    /**
     * The parent has to choose at least one user, and only their own children (or themselves, if allowed).
     *
     * @param string $identifier
     * @param stdClass $formelement
     * @param array $data
     * @param booking_option_settings $settings
     * @param int $userid the parent
     * @return string
     */
    public static function validate(
        string $identifier,
        stdClass $formelement,
        array $data,
        booking_option_settings $settings,
        int $userid
    ): string {
        $chosen = self::get_users($data[$identifier] ?? '', $formelement);
        if (empty($chosen)) {
            return get_string('choosechild', 'bookingextension_parentmanager');
        }
        $choices = self::get_choices($formelement, $userid);
        foreach ($chosen as $chosenid) {
            if (!array_key_exists($chosenid, $choices)) {
                return get_string('notyourchild', 'bookingextension_parentmanager');
            }
        }
        return '';
    }

    /**
     * One place per chosen user.
     *
     * @param mixed $value
     * @param stdClass $formelement
     * @return int
     */
    public static function get_places($value, stdClass $formelement): int {
        return count(self::get_users($value, $formelement));
    }

    /**
     * The chosen users. The value is a list of user ids, as array or comma separated.
     *
     * @param mixed $value
     * @param stdClass $formelement
     * @return int[]
     */
    public static function get_users($value, stdClass $formelement): array {
        $ids = is_array($value) ? $value : explode(',', (string)$value);
        return array_values(array_unique(array_filter(array_map('intval', $ids))));
    }

    /**
     * The users the parent can choose: their children, and themselves if the element allows it.
     *
     * @param stdClass $formelement
     * @param int $userid the parent
     * @return array<int, string> full name per user id
     */
    private static function get_choices(stdClass $formelement, int $userid): array {
        $choices = [];
        if (trim((string)($formelement->value ?? '')) === '1') {
            $choices[$userid] = get_string('myself', 'bookingextension_parentmanager');
        }
        foreach (relations::get_children($userid) as $child) {
            $choices[(int)$child->id] = fullname($child);
        }
        return $choices;
    }
}
