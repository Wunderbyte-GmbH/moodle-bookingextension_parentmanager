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

use admin_setting_configcheckbox;
use admin_setting_configmultiselect;
use admin_setting_heading;
use admin_settingpage;
use mod_booking\plugininfo\bookingextension;
use mod_booking\plugininfo\bookingextension_interface;

/**
 * Booking extension: parents book for the users linked to them (e.g. their children).
 *
 * The link is a role assignment of the parent in the user context of the child, as Moodle's
 * parent role and local_parentmanager create it. The roles that count as such a link are chosen
 * in the settings of this extension.
 *
 * @package     bookingextension_parentmanager
 * @copyright   2026 Wunderbyte GmbH <info@wunderbyte.at>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class parentmanager extends bookingextension implements bookingextension_interface {
    /**
     * Get the plugin name.
     *
     * @return string
     */
    public function get_plugin_name(): string {
        return get_string('pluginname', 'bookingextension_parentmanager');
    }

    /**
     * The extension adds no option fields.
     *
     * @return bool
     */
    public function contains_option_fields(): bool {
        return false;
    }

    /**
     * The extension adds no option fields.
     *
     * @return array
     */
    public function get_option_fields_info_array(): array {
        return [];
    }

    /**
     * Loads the settings of the extension to the settings tree.
     *
     * @param \part_of_admin_tree $adminroot
     * @param string $parentnodename
     * @param bool $hassiteconfig whether the current user has moodle/site:config capability
     * @return void
     */
    public function load_settings(\part_of_admin_tree $adminroot, $parentnodename, $hassiteconfig): void {
        $settings = new admin_settingpage(
            'bookingextension_parentmanager_settings',
            get_string('pluginname', 'bookingextension_parentmanager'),
            'moodle/site:config',
            $this->is_enabled() === false
        );

        // The navigation tree needs the page only; its settings are built for the full tree alone.
        if ($adminroot->fulltree) {
            $settings->add(new admin_setting_heading(
                'bookingextension_parentmanager',
                get_string('heading', 'bookingextension_parentmanager'),
                get_string('heading_desc', 'bookingextension_parentmanager')
            ));

            $settings->add(new admin_setting_configcheckbox(
                'bookingextension_parentmanager/parentmanagerenabled',
                get_string('enabled', 'bookingextension_parentmanager'),
                get_string('enabled_desc', 'bookingextension_parentmanager'),
                0
            ));

            $settings->add(new admin_setting_configmultiselect(
                'bookingextension_parentmanager/parentroles',
                get_string('parentroles', 'bookingextension_parentmanager'),
                get_string('parentroles_desc', 'bookingextension_parentmanager'),
                [],
                self::get_user_context_roles()
            ));
        }

        $adminroot->add('modbookingfolder', $settings);
    }

    /**
     * The roles that can be assigned in the user context, to choose the parent roles from.
     *
     * @return array<int, string> role name per role id
     */
    public static function get_user_context_roles(): array {
        $userlevelroles = get_roles_for_contextlevels(CONTEXT_USER);
        $roles = [];
        foreach (role_fix_names(get_all_roles(), \context_system::instance(), ROLENAME_ORIGINAL) as $role) {
            if (in_array($role->id, $userlevelroles)) {
                $roles[(int)$role->id] = $role->localname;
            }
        }
        return $roles;
    }

    /**
     * No data for the settings singleton.
     *
     * @param int $optionid
     * @return object
     */
    public static function load_data_for_settings_singleton(int $optionid): object {
        return (object)[];
    }

    /**
     * No data for the description of the option.
     *
     * @param object $settings
     * @return array
     */
    public static function set_template_data_for_optionview(object $settings): array {
        return [];
    }
}
