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
 * Unit tests for the HLS Player external API.
 *
 * @package    mod_hlsplayer
 * @copyright  2025 hlsplayer contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_hlsplayer\tests;

use mod_hlsplayer\external;

/**
 * Unit tests for mod_hlsplayer\external.
 *
 * @package    mod_hlsplayer
 * @copyright  2025 hlsplayer contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_hlsplayer\external::submit_progress
 */
class external_test extends \advanced_testcase {
    /**
     * Test submit_progress records progress correctly.
     */
    public function test_submit_progress(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        // Create course and activity via generator.
        $course    = $this->getDataGenerator()->create_course();
        $module    = $this->getDataGenerator()->create_module('hlsplayer', [
            'course'           => $course->id,
            'name'             => 'Test HLS',
            'grade'            => 100,
            'completionminview' => 95,
        ]);

        // Enrol user.
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);

        $clock = $this->mock_clock_with_frozen();

        // Initial progress submission.
        $result = external::submit_progress($module->id, 10, 10, 100);
        $result = \core_external\external_api::clean_returnvalue(external::submit_progress_returns(), $result);
        $this->assertEquals('ok', $result['status']);

        // Verify DB record.
        $progress = $DB->get_record('hlsplayer_progress', ['hlsplayerid' => $module->id, 'userid' => $user->id]);
        $this->assertNotFalse($progress);
        $this->assertEquals(10, $progress->progress);
        $this->assertEquals(10, $progress->percentage);
        $this->assertEquals(100, $progress->lastposition);

        // Update with higher progress.
        $clock->bump(40);
        external::submit_progress($module->id, 50, 50, 500);
        $progress = $DB->get_record('hlsplayer_progress', ['hlsplayerid' => $module->id, 'userid' => $user->id]);
        $this->assertEquals(50, $progress->progress);
        $this->assertEquals(50, $progress->percentage);
        $this->assertEquals(500, $progress->lastposition);

        // Update with same progress, different position.
        external::submit_progress($module->id, 50, 50, 200);
        $progress = $DB->get_record('hlsplayer_progress', ['hlsplayerid' => $module->id, 'userid' => $user->id]);
        $this->assertEquals(50, $progress->progress); // Max unchanged.
        $this->assertEquals(200, $progress->lastposition); // Last position updated.
    }

    /**
     * Test that completion and grading trigger at threshold.
     */
    public function test_submit_progress_completion_and_grading(): void {
        global $CFG;
        $this->resetAfterTest();
        $this->setAdminUser();

        require_once($CFG->libdir . '/completionlib.php');

        // Create course with completion enabled.
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $module = $this->getDataGenerator()->create_module('hlsplayer', [
            'course'            => $course->id,
            'name'              => 'Test HLS',
            'completion'        => COMPLETION_TRACKING_AUTOMATIC,
            'completionminview' => 95,
            'grade'             => 100,
        ]);

        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);

        // Submit progress below threshold.
        $clock = $this->mock_clock_with_frozen();
        external::submit_progress($module->id, 0, 0, 0);
        $clock->bump(50);
        external::submit_progress($module->id, 50, 50, 50);

        $cm         = get_coursemodule_from_instance('hlsplayer', $module->id);
        $completion = new \completion_info($course);
        $data       = $completion->get_data($cm, false, $user->id);
        $this->assertNotEquals(COMPLETION_COMPLETE, $data->completionstate);

        // Submit progress meeting the threshold.
        $clock->bump(50);
        external::submit_progress($module->id, 100, 95, 100);

        $data = $completion->get_data($cm, false, $user->id);
        $this->assertEquals(COMPLETION_COMPLETE, $data->completionstate);

        // Verify grade.
        require_once($CFG->libdir . '/gradelib.php');
        $gradeitem = \grade_item::fetch([
            'courseid'     => $course->id,
            'itemtype'     => 'mod',
            'itemmodule'   => 'hlsplayer',
            'iteminstance' => $module->id,
        ]);
        if ($gradeitem) {
            $grade = $gradeitem->get_grade($user->id);
            $this->assertEquals(100, $grade->finalgrade);
        }
    }

    /**
     * Create an activity with a known video length and log in as an enrolled student.
     *
     * @param int $duration The video length in seconds.
     * @param int $allowspeeds Whether faster playback is allowed.
     * @return \stdClass The activity.
     */
    private function create_activity_as_student(int $duration, int $allowspeeds = 0): \stdClass {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $module = $this->getDataGenerator()->create_module('hlsplayer', [
            'course'            => $course->id,
            'allowspeeds'       => $allowspeeds,
            'completionminview' => 95,
        ]);
        $DB->set_field('hlsplayer', 'duration', $duration, ['id' => $module->id]);
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));
        return $module;
    }

    /**
     * Get the stored progress of the current user.
     *
     * @param \stdClass $module The activity.
     * @return \stdClass
     */
    private function get_stored_progress(\stdClass $module): \stdClass {
        global $DB, $USER;
        return $DB->get_record('hlsplayer_progress', ['hlsplayerid' => $module->id, 'userid' => $USER->id], '*', MUST_EXIST);
    }

    /**
     * Test that a video cannot be reported as watched without the time for it passing.
     */
    public function test_submit_progress_faster_than_real_time(): void {
        $this->resetAfterTest();
        $module = $this->create_activity_as_student(600);
        $clock  = $this->mock_clock_with_frozen();

        // The whole video at once, also when repeated.
        for ($i = 0; $i < 5; $i++) {
            $result = external::submit_progress($module->id, 600, 100, 600);
        }
        $this->assertEquals(2, $result['percentage']);
        $this->assertEquals(15, $this->get_stored_progress($module)->progress);

        // Waiting for a long time without saving counts only up to the longest gap.
        $clock->bump(DAYSECS);
        external::submit_progress($module->id, 600, 100, 600);
        $this->assertEquals(135, $this->get_stored_progress($module)->progress);
    }

    /**
     * Test that watching normally reaches 100%.
     *
     * @dataProvider playback_speed_provider
     * @param int $allowspeeds Whether faster playback is allowed.
     * @param int $speed The playback speed.
     */
    public function test_submit_progress_normal_playback(int $allowspeeds, int $speed): void {
        $this->resetAfterTest();
        $module = $this->create_activity_as_student(600, $allowspeeds);
        $clock  = $this->mock_clock_with_frozen();

        for ($position = 0; $position <= 600; $position += 10 * $speed) {
            external::submit_progress($module->id, $position, 0, $position);
            $this->assertEquals($position, $this->get_stored_progress($module)->progress);
            $clock->bump(10);
        }
        $this->assertEquals(100, $this->get_stored_progress($module)->percentage);
    }

    /**
     * Playback speeds.
     *
     * @return array
     */
    public static function playback_speed_provider(): array {
        return [
            'normal speed' => [0, 1],
            'double speed' => [1, 2],
        ];
    }

    /**
     * Test that values out of range are not stored.
     */
    public function test_submit_progress_out_of_range(): void {
        $this->resetAfterTest();

        $module = $this->create_activity_as_student(0);
        external::submit_progress($module->id, -5, -5, -5);
        $progress = $this->get_stored_progress($module);
        $this->assertEquals([0, 0, 0], [$progress->progress, $progress->percentage, $progress->lastposition]);

        external::submit_progress($module->id, 10, 9999, 10);
        $this->assertEquals(100, $this->get_stored_progress($module)->percentage);

        $module = $this->create_activity_as_student(600);
        external::submit_progress($module->id, 10, 100, 99999);
        $progress = $this->get_stored_progress($module);
        $this->assertEquals([1, 600], [$progress->percentage, $progress->lastposition]);
    }

    /**
     * Test that only users who can manage the activity set the video length.
     */
    public function test_submit_progress_duration(): void {
        global $DB;
        $this->resetAfterTest();
        $module = $this->create_activity_as_student(0);

        external::submit_progress($module->id, 10, 10, 10, 10);
        $this->assertEquals(0, $DB->get_field('hlsplayer', 'duration', ['id' => $module->id]));

        $this->setAdminUser();
        external::submit_progress($module->id, 0, 0, 0, 600);
        $this->assertEquals(600, $DB->get_field('hlsplayer', 'duration', ['id' => $module->id]));
    }

    /**
     * Test that progress of guests is not stored.
     */
    public function test_submit_progress_guest(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $module = $this->getDataGenerator()->create_module('hlsplayer', ['course' => $course->id]);
        $DB->set_field('enrol', 'status', ENROL_INSTANCE_ENABLED, ['courseid' => $course->id, 'enrol' => 'guest']);
        $this->setGuestUser();

        $result = external::submit_progress($module->id, 10, 10, 10);
        $this->assertEquals(['status' => 'ok', 'percentage' => 0], $result);
        $this->assertFalse($DB->record_exists('hlsplayer_progress', ['hlsplayerid' => $module->id]));
    }
}
