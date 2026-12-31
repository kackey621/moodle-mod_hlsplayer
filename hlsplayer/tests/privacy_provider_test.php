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
 * Unit tests for the HLS Player privacy provider.
 *
 * @package    mod_hlsplayer
 * @copyright  2025 hlsplayer contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_hlsplayer\tests;

use core_privacy\local\request\approved_contextlist;
use mod_hlsplayer\privacy\provider;

/**
 * Unit tests for mod_hlsplayer\privacy\provider.
 *
 * @package    mod_hlsplayer
 * @copyright  2025 hlsplayer contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_hlsplayer\privacy\provider
 */
class privacy_provider_test extends \advanced_testcase {
    /**
     * Test that deleting data only affects the activity of the given context.
     */
    public function test_delete_data_only_in_own_activity(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course    = $generator->create_course();
        $module    = $generator->create_module('hlsplayer', ['course' => $course->id]);
        $users     = [$generator->create_user(), $generator->create_user()];
        foreach ($users as $user) {
            $DB->insert_record('hlsplayer_progress', [
                'hlsplayerid'  => $module->id,
                'userid'       => $user->id,
                'timemodified' => 1,
            ]);
        }

        // Another activity type whose instance has the same id.
        $page = $generator->create_module('page', ['course' => $course->id]);
        $DB->set_field('course_modules', 'instance', $module->id, ['id' => $page->cmid]);
        $pagecontext = \context_module::instance($page->cmid);
        $context     = \context_module::instance($module->cmid);
        $conditions  = ['hlsplayerid' => $module->id];

        provider::delete_data_for_all_users_in_context($pagecontext);
        provider::delete_data_for_user(new approved_contextlist($users[0], 'mod_hlsplayer', [$pagecontext->id]));
        $this->assertEquals(2, $DB->count_records('hlsplayer_progress', $conditions));

        provider::delete_data_for_user(new approved_contextlist($users[0], 'mod_hlsplayer', [$context->id]));
        $this->assertEquals([$users[1]->id], $DB->get_fieldset('hlsplayer_progress', 'userid', $conditions));

        provider::delete_data_for_all_users_in_context($context);
        $this->assertEquals(0, $DB->count_records('hlsplayer_progress', $conditions));
    }
}
