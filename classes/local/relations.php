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

namespace bookingextension_parentmanager\local;

use core_user\fields;

/**
 * The links between parents and the users linked to them (children).
 *
 * A parent is linked to a child by a role assignment of the parent in the user context of the
 * child, with one of the roles chosen in the settings of this extension.
 *
 * @package     bookingextension_parentmanager
 * @copyright   2026 Wunderbyte GmbH <info@wunderbyte.at>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class relations {
    /**
     * The roles chosen as parent roles.
     *
     * @return int[]
     */
    public static function get_roleids(): array {
        $config = (string)get_config('bookingextension_parentmanager', 'parentroles');
        return array_values(array_filter(array_map('intval', explode(',', $config))));
    }

    /**
     * The children of the parent, ordered by name.
     *
     * @param int $parentid
     * @return \stdClass[] user records with the name fields, keyed by user id
     */
    public static function get_children(int $parentid): array {
        return self::get_related_users('ra.userid = :userid', 'ctx.instanceid', $parentid);
    }

    /**
     * The parents of the child, ordered by name.
     *
     * @param int $childid
     * @return \stdClass[] user records with the name fields, keyed by user id
     */
    public static function get_parents(int $childid): array {
        return self::get_related_users('ctx.instanceid = :userid', 'ra.userid', $childid);
    }

    /**
     * Whether the user is a child of the parent.
     *
     * @param int $childid
     * @param int $parentid
     * @return bool
     */
    public static function is_child_of(int $childid, int $parentid): bool {
        return array_key_exists($childid, self::get_children($parentid));
    }

    /**
     * The users on the other side of the links of the given user.
     *
     * @param string $where condition that binds the given user to one side of the link
     * @param string $otherside column that holds the id of the user on the other side
     * @param int $userid
     * @return \stdClass[]
     */
    private static function get_related_users(string $where, string $otherside, int $userid): array {
        global $DB;

        $roleids = self::get_roleids();
        if (empty($roleids) || empty($userid)) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($roleids, SQL_PARAMS_NAMED, 'role');
        $namefields = fields::for_name()->get_sql('u', false, '', '', false)->selects;

        $sql = "SELECT DISTINCT u.id, $namefields
                  FROM {role_assignments} ra
                  JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = :userlevel
                  JOIN {user} u ON u.id = $otherside AND u.deleted = 0
                 WHERE $where AND ra.roleid $insql
              ORDER BY u.lastname, u.firstname, u.id";
        $params += ['userlevel' => CONTEXT_USER, 'userid' => $userid];

        return $DB->get_records_sql($sql, $params);
    }
}
