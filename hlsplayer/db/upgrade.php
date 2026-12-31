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
 * Upgrade steps for the HLS Player module.
 *
 * @package    mod_hlsplayer
 * @copyright  2025 hlsplayer contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the HLS Player module database.
 *
 * @param int $oldversion The old version of the plugin.
 * @return bool
 */
function xmldb_hlsplayer_upgrade($oldversion) {
    global $CFG, $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2026123101) {
        $table = new xmldb_table('hlsplayer');
        $field = new xmldb_field('duration', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'grade');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $table = new xmldb_table('hlsplayer_progress');
        $field = new xmldb_field('credit', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'lastposition');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Earlier versions stored any number sent by the browser.
        $DB->set_field_select('hlsplayer_progress', 'percentage', 100, 'percentage > 100');
        foreach (['progress', 'percentage', 'lastposition'] as $column) {
            $DB->set_field_select('hlsplayer_progress', $column, 0, "$column < 0");
        }

        upgrade_mod_savepoint(true, 2026123101, 'hlsplayer');
    }

    if ($oldversion < 2026123102) {
        // Progress of the guest account, which all guests share, is no longer stored.
        $DB->delete_records('hlsplayer_progress', ['userid' => $CFG->siteguest]);

        upgrade_mod_savepoint(true, 2026123102, 'hlsplayer');
    }

    return true;
}
