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

namespace local_address\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_address\local\store;

/**
 * Privacy provider.
 *
 * A row with a user is that person's, whichever field wrote it, and is
 * exported and deleted in their own context. The line of the address belongs
 * to the field plugin, which answers for it. Rows of things (a group, a
 * course) have no user and are nobody's personal data.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /** @var string The table. */
    private const TABLE = 'local_address_location';

    /**
     * Describe the personal data.
     *
     * @param collection $collection The metadata.
     * @return collection The metadata, with this plugin's.
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(self::TABLE, [
            'userid' => 'privacy:metadata:local_address_location:userid',
            'texthash' => 'privacy:metadata:local_address_location:texthash',
            'country' => 'privacy:metadata:local_address_location:country',
            'postcode' => 'privacy:metadata:local_address_location:postcode',
            'state' => 'privacy:metadata:local_address_location:state',
            'partsjson' => 'privacy:metadata:local_address_location:partsjson',
            'placeid' => 'privacy:metadata:local_address_location:placeid',
            'timeplace' => 'privacy:metadata:local_address_location:timeplace',
            'latitude' => 'privacy:metadata:local_address_location:latitude',
            'longitude' => 'privacy:metadata:local_address_location:longitude',
            'accuracy' => 'privacy:metadata:local_address_location:accuracy',
            'provider' => 'privacy:metadata:local_address_location:provider',
            'timelocated' => 'privacy:metadata:local_address_location:timelocated',
            'timeexpires' => 'privacy:metadata:local_address_location:timeexpires',
            'timeconsent' => 'privacy:metadata:local_address_location:timeconsent',
            'timemodified' => 'privacy:metadata:local_address_location:timemodified',
        ], 'privacy:metadata:local_address_location');

        $collection->add_external_location_link('google', [
            'search' => 'privacy:metadata:google:search',
            'placeid' => 'privacy:metadata:google:placeid',
        ], 'privacy:metadata:google');
        $collection->add_external_location_link('viacep', [
            'postcode' => 'privacy:metadata:viacep:postcode',
        ], 'privacy:metadata:viacep');
        // A postcode file waits in the plugin's file area with the name of the administrator who uploaded it.
        $collection->add_subsystem_link('core_files', [], 'privacy:metadata:core_files');
        return $collection;
    }

    /**
     * The contexts with data of a user.
     *
     * @param int $userid The user.
     * @return contextlist Their own context, or none.
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $contextlist->add_from_sql(
            'SELECT ctx.id
               FROM {context} ctx
               JOIN {' . self::TABLE . '} l ON l.userid = ctx.instanceid
              WHERE ctx.contextlevel = :level AND l.userid = :userid',
            ['level' => CONTEXT_USER, 'userid' => $userid]
        );
        return $contextlist;
    }

    /**
     * The users with data in a context.
     *
     * @param userlist $userlist The list to fill.
     * @return void
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context instanceof \core\context\user) {
            $userlist->add_from_sql(
                'userid',
                'SELECT userid FROM {' . self::TABLE . '} WHERE userid = :userid',
                ['userid' => $context->instanceid]
            );
        }
    }

    /**
     * Export the data of a user.
     *
     * @param approved_contextlist $contextlist The approved contexts.
     * @return void
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \core\context\user || (int) $context->instanceid !== $userid) {
                continue;
            }
            $addresses = [];
            foreach ($DB->get_records(self::TABLE, ['userid' => $userid], 'id') as $row) {
                $time = fn($time): ?string => $time ? transform::datetime($time) : null;
                $addresses[] = (object) [
                    'component' => $row->component,
                    'fieldid' => (int) $row->fieldid,
                    'parts' => json_decode((string) $row->partsjson),
                    'placeid' => $row->placeid,
                    'timeplace' => $time($row->timeplace),
                    'latitude' => $row->latitude,
                    'longitude' => $row->longitude,
                    'accuracy' => $row->accuracy,
                    'provider' => $row->provider,
                    'timelocated' => $time($row->timelocated),
                    'timeexpires' => $time($row->timeexpires),
                    'timeconsent' => $time($row->timeconsent),
                    'timemodified' => $time($row->timemodified),
                ];
            }
            if ($addresses) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_address')],
                    (object) ['addresses' => $addresses]
                );
            }
        }
    }

    /**
     * Delete everything in a context.
     *
     * @param \context $context The context.
     * @return void
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        if ($context instanceof \core\context\user) {
            store::forget_users([(int) $context->instanceid]);
        }
    }

    /**
     * Delete the data of a user.
     *
     * @param approved_contextlist $contextlist The approved contexts.
     * @return void
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \core\context\user && (int) $context->instanceid === $userid) {
                store::forget_users([$userid]);
            }
        }
    }

    /**
     * Delete the data of some users in a context.
     *
     * @param approved_userlist $userlist The approved users.
     * @return void
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context instanceof \core\context\user) {
            store::forget_users(array_intersect($userlist->get_userids(), [(int) $context->instanceid]));
        }
    }
}
