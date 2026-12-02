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

namespace bookingextension_parentmanager\rules\conditions;

use bookingextension_parentmanager\local\relations;
use mod_booking\booking_rules\booking_rule_condition;
use mod_booking\booking_rules\conditions\select_user_from_event;
use MoodleQuickForm;
use stdClass;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/booking/lib.php');

/**
 * Booking rule condition: the children or the parents of the user of the event.
 *
 * @package     bookingextension_parentmanager
 * @copyright   2026 Wunderbyte GmbH <info@wunderbyte.at>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class select_related_users_of_eventuser implements booking_rule_condition {
    /** @var string the children of the user of the event */
    public const DIRECTION_CHILDREN = 'children';

    /** @var string the parents of the user of the event */
    public const DIRECTION_PARENTS = 'parents';

    /** @var string $conditionname */
    public $conditionname = 'select_related_users_of_eventuser';

    /** @var string $conditionnamestringid id of the localized name of the condition */
    protected $conditionnamestringid = 'selectrelatedusersofeventuser';

    /** @var string|null $direction children or parents */
    public $direction = null;

    /** @var string|null $userfromeventtype the user of the event: userid or relateduserid */
    public $userfromeventtype = null;

    /** @var string $rulejson a json string for a booking rule */
    public $rulejson = '';

    /**
     * The condition needs an event, so it cannot be combined with the rules that have none.
     *
     * @param string $bookingruletype e.g. "rule_daysbefore" or "rule_react_on_event"
     * @return bool
     */
    public function can_be_combined_with_bookingruletype(string $bookingruletype): bool {
        return !in_array($bookingruletype, ['rule_daysbefore', 'rule_specifictime']);
    }

    /**
     * Load json data from DB into the object.
     *
     * @param stdClass $record a rule condition record from DB
     * @return void
     */
    public function set_conditiondata(stdClass $record) {
        $this->set_conditiondata_from_json($record->rulejson);
    }

    /**
     * Load data directly from JSON.
     *
     * @param string $json a json string for a booking rule
     * @return void
     */
    public function set_conditiondata_from_json(string $json) {
        $this->rulejson = $json;
        $conditiondata = json_decode($json)->conditiondata ?? new stdClass();
        $this->direction = $conditiondata->direction ?? self::DIRECTION_CHILDREN;
        $this->userfromeventtype = $conditiondata->userfromeventtype ?? null;
    }

    /**
     * Adds the choice of the direction and of the user of the event.
     *
     * @param MoodleQuickForm $mform
     * @param ?array $ajaxformdata
     * @return void
     */
    public function add_condition_to_mform(MoodleQuickForm &$mform, ?array &$ajaxformdata = null) {
        $mform->addElement(
            'select',
            'parentmanagerdirection',
            get_string('relateddirection', 'bookingextension_parentmanager'),
            [
                self::DIRECTION_CHILDREN => get_string('relateddirection_children', 'bookingextension_parentmanager'),
                self::DIRECTION_PARENTS => get_string('relateddirection_parents', 'bookingextension_parentmanager'),
            ]
        );
        select_user_from_event::add_userselect_to_mform($mform);
    }

    /**
     * Get the name of the condition.
     *
     * @param bool $localized
     * @return string
     */
    public function get_name_of_condition($localized = true) {
        return $localized
            ? get_string($this->conditionnamestringid, 'bookingextension_parentmanager')
            : $this->conditionname;
    }

    /**
     * Save the condition data of the form to the rule json.
     *
     * @param stdClass $data form data reference
     * @return void
     */
    public function save_condition(stdClass &$data): void {
        $jsonobject = isset($data->rulejson) ? json_decode($data->rulejson) : new stdClass();
        $jsonobject->conditionname = $this->conditionname;
        // The strings of the condition are in this extension, e.g. for the list of the rules.
        $jsonobject->conditioncomponent = 'bookingextension_parentmanager';
        $jsonobject->conditiondata = (object)[
            'direction' => $data->parentmanagerdirection ?? self::DIRECTION_CHILDREN,
            'userfromeventtype' => $data->condition_select_user_from_event_type ?? '',
        ];
        $data->rulejson = json_encode($jsonobject);
    }

    /**
     * Sets the defaults of the form from the stored rule.
     *
     * @param stdClass $data reference to the default values
     * @param stdClass $record a record from booking_rules
     * @return void
     */
    public function set_defaults(stdClass &$data, stdClass $record) {
        $data->bookingruleconditiontype = $this->conditionname;
        $conditiondata = json_decode($record->rulejson)->conditiondata ?? new stdClass();
        $data->parentmanagerdirection = $conditiondata->direction ?? self::DIRECTION_CHILDREN;
        $data->condition_select_user_from_event_type = $conditiondata->userfromeventtype ?? '';
    }

    /**
     * Limit the recipients to the children or the parents of the user of the event.
     *
     * @param stdClass $sql
     * @param array $params
     * @return void
     */
    public function execute(stdClass &$sql, array &$params): void {
        global $DB;

        $data = json_decode($params['json']);
        $usertype = $data->conditiondata->userfromeventtype ?? '';
        $userid = (int)($data->datafromevent->$usertype ?? 0);
        $direction = $data->conditiondata->direction ?? self::DIRECTION_CHILDREN;

        $related = $direction === self::DIRECTION_PARENTS
            ? relations::get_parents($userid)
            : relations::get_children($userid);
        // Without related users the condition selects nobody.
        $userids = empty($related) ? [0] : array_keys($related);

        [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'pmuid');
        $sql->from .= " JOIN {user} u ON u.id $insql";
        // First column is the unique id.
        $sql->select = "CONCAT(bo.id, '_', u.id) AS uniqueid, u.id userid, " . $sql->select;
        $params = array_merge($params, $inparams);
    }
}
