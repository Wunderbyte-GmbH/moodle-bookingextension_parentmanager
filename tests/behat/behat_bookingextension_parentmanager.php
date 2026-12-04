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
 * Behat steps of bookingextension_parentmanager.
 *
 * @package    bookingextension_parentmanager
 * @category   test
 * @copyright  2026 Wunderbyte GmbH <info@wunderbyte.at>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../../../lib/behat/behat_base.php');

use Behat\Mink\Exception\ExpectationException;
use local_shopping_cart\shopping_cart;
use local_shopping_cart\shopping_cart_credits;
use mod_booking\enrollink;
use mod_booking\local\mobile\customformstore;
use mod_booking\local\mobile\slotbookingstore;
use mod_booking\local\slotbooking\slot_availability;
use mod_booking\local\slotbooking\slot_dto;
use mod_booking\singleton_service;

/**
 * Behat steps of bookingextension_parentmanager.
 *
 * The labels of the slots are built with the same functions the slot booking uses, so the steps
 * do not depend on the date and time format of the site.
 */
class behat_bookingextension_parentmanager extends behat_base {
    /**
     * Switch the extension on with a role (in the user context of a child) that links a parent to a child.
     *
     * @Given /^the role "(?P<shortname>[^"]*)" links parents to their children for booking$/
     * @param string $shortname
     * @return void
     */
    public function the_role_links_parents_to_their_children(string $shortname): void {
        global $DB;

        $roleid = (int)$DB->get_field('role', 'id', ['shortname' => $shortname]);
        if (!$roleid) {
            $roleid = create_role(ucfirst($shortname), $shortname, '');
        }
        set_role_contextlevels($roleid, [CONTEXT_USER]);
        set_config('parentmanagerenabled', 1, 'bookingextension_parentmanager');
        set_config('parentroles', (string)$roleid, 'bookingextension_parentmanager');
    }

    /**
     * Select a slot in the slot list of the open booking dialog, opening its day if needed.
     *
     * @When /^I select the slot at "(?P<time>\d\d:\d\d)" in (?P<days>\d+) days$/
     * @param string $time
     * @param int $days
     * @return void
     */
    public function i_select_the_slot_at(string $time, int $days): void {
        [$start, $end] = $this->slot($time, $days);
        $group = "//div[contains(concat(' ', normalize-space(@class), ' '), ' booking-slot-day-group ')]"
            . "[.//span[contains(@class, 'booking-slot-day-label')][normalize-space(.)="
            . behat_context_helper::escape(slot_dto::day_label($start)) . "]]";
        $toggle = $this->find('xpath', $group . "//button[@data-action='toggle-day']");
        if ($toggle->getAttribute('aria-expanded') !== 'true') {
            $toggle->click();
        }
        $item = $this->find('xpath', $group . "//div[contains(@class, 'booking-slot-list-item')]"
            . "[.//span[contains(@class, 'booking-slot-list-label')][normalize-space(.)="
            . behat_context_helper::escape(slot_dto::time_range_label($start, $end)) . "]]");
        $item->click();
    }

    /**
     * Choose the new slot in the open dialog to move or cancel the slot (a select or the slot list).
     *
     * @When /^I choose the slot at "(?P<time>\d\d:\d\d)" in (?P<days>\d+) days to move to$/
     * @param string $time
     * @param int $days
     * @return void
     */
    public function i_choose_the_slot_to_move_to(string $time, int $days): void {
        [$start, $end] = $this->slot($time, $days);
        $this->ensure_element_exists(
            '.modal.show select[name="slot_selection"], .modal.show .booking-slot-list',
            'css_element'
        );
        $select = $this->getSession()->getPage()->find('css', '.modal.show select[name="slot_selection"]');
        if ($select) {
            $select->selectOption($start . ':' . $end);
            return;
        }
        // The slot list: the new slot replaces the booked one.
        foreach ($this->find_all('css', '.modal.show .booking-slot-list-item--selected') as $selected) {
            $selected->click();
        }
        $this->i_select_the_slot_at($time, $days);
    }

    /**
     * Check that the time of a slot is shown in a container.
     *
     * @Then /^I should see the time of the slot at "(?P<time>\d\d:\d\d)" in (?P<days>\d+) days in "(?P<css>[^"]*)"$/
     * @param string $time
     * @param int $days
     * @param string $css
     * @return void
     */
    public function i_should_see_the_time_of_the_slot(string $time, int $days, string $css): void {
        [$start, $end] = $this->slot($time, $days);
        $label = slot_dto::time_range_label($start, $end);
        $text = $this->find('css', $css)->getText();
        if (strpos($text, $label) === false) {
            throw new ExpectationException("'$label' is not shown in '$css'", $this->getSession());
        }
    }

    /**
     * The parent fills in the booking form of a priced slot option for the children, puts it
     * into the cart and pays with the credit of the cart, as the booking dialog and the checkout do.
     *
     * @Given /^"([^"]*)" has bought "([^"]*)" for "([^"]*)" at "(\d\d:\d\d)" in (\d+) days with (\d+) EUR credit$/
     * @param string $parent username of the parent
     * @param string $option text of the booking option
     * @param string $children usernames of the children, comma separated
     * @param string $time
     * @param int $days
     * @param int $credit credit of the cart the parent gets first
     * @return void
     */
    public function parent_has_bought_option_for_children(
        string $parent,
        string $option,
        string $children,
        string $time,
        int $days,
        int $credit
    ): void {
        global $DB, $USER;

        $buyer = $DB->get_record('user', ['username' => $parent], '*', MUST_EXIST);
        $optionid = (int)$DB->get_field('booking_options', 'id', ['text' => $option], MUST_EXIST);
        $childids = [];
        foreach (array_map('trim', explode(',', $children)) as $username) {
            $childids[] = (int)$DB->get_field('user', 'id', ['username' => $username], MUST_EXIST);
        }
        [$start, $end] = $this->slot($time, $days);

        $previoususer = $USER;
        \core\session\manager::set_user($buyer);
        try {
            $currency = get_config('local_shopping_cart', 'globalcurrency') ?: 'EUR';
            shopping_cart_credits::add_credit((int)$buyer->id, (float)$credit, $currency);
            (new customformstore((int)$buyer->id, $optionid))->set_customform_data((object)[
                'id' => $optionid,
                'userid' => $buyer->id,
                'customform_parentmanagerchildren_1' => implode(',', $childids),
            ]);
            (new slotbookingstore((int)$buyer->id, $optionid))->set_slotbooking_data((object)[
                'slot_selection' => $start . ':' . $end,
                'slot_teacher_selection' => json_encode([]),
            ]);
            shopping_cart::delete_all_items_from_cart((int)$buyer->id);
            $added = shopping_cart::add_item_to_cart('mod_booking', 'option', $optionid, 0);
            if (empty($added['success'])) {
                throw new ExpectationException('The option could not be put into the cart.', $this->getSession());
            }
            $result = shopping_cart::confirm_payment((int)$buyer->id, LOCAL_SHOPPING_CART_PAYMENT_METHOD_CREDITS);
            if (empty($result['status'])) {
                throw new ExpectationException('The cart could not be paid with the credit.', $this->getSession());
            }
        } finally {
            \core\session\manager::set_user($previoususer);
            singleton_service::destroy_instance();
            enrollink::destroy_instances();
            slot_availability::clear_request_cache($optionid);
            \cache_helper::purge_by_definition('local_shopping_cart', 'cacheshopping');
        }
    }

    /**
     * Start and end of the one hour slot at a time of the day in some days, in the time zone of the site.
     *
     * @param string $time HH:MM
     * @param int $days
     * @return int[] [start, end]
     */
    private function slot(string $time, int $days): array {
        [$hour, $minute] = array_map('intval', explode(':', $time));
        $day = usergetdate(time() + $days * DAYSECS);
        $start = make_timestamp((int)$day['year'], (int)$day['mon'], (int)$day['mday'], $hour, $minute);
        return [$start, $start + HOURSECS];
    }
}
