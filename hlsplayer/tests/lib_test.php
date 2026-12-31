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
 * Unit tests for lib.php functions of the HLS Player module.
 *
 * @package    mod_hlsplayer
 * @copyright  2025 hlsplayer contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_hlsplayer\tests;

/**
 * Unit tests for hlsplayer lib functions.
 *
 * @package    mod_hlsplayer
 * @copyright  2025 hlsplayer contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::hlsplayer_supports
 * @covers     ::hlsplayer_add_instance
 * @covers     ::hlsplayer_update_instance
 * @covers     ::hlsplayer_delete_instance
 * @covers     ::hlsplayer_pluginfile
 * @covers     ::hlsplayer_get_report_users
 */
class lib_test extends \advanced_testcase {
    /**
     * Set up test environment.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/mod/hlsplayer/lib.php');
    }

    /**
     * Test that hlsplayer_supports returns correct values.
     */
    public function test_hlsplayer_supports(): void {
        $this->assertSame(MOD_ARCHETYPE_RESOURCE, hlsplayer_supports(FEATURE_MOD_ARCHETYPE));
        $this->assertFalse(hlsplayer_supports(FEATURE_GROUPS));
        $this->assertTrue(hlsplayer_supports(FEATURE_COMPLETION_TRACKS_VIEWS));
        $this->assertTrue(hlsplayer_supports(FEATURE_GRADE_HAS_GRADE));
        $this->assertTrue(hlsplayer_supports(FEATURE_SHOW_DESCRIPTION));
        $this->assertTrue(hlsplayer_supports(FEATURE_COMPLETION_HAS_RULES));
        $this->assertNull(hlsplayer_supports('unknown_feature'));
    }

    /**
     * Test that hlsplayer_add_instance creates a record.
     */
    public function test_hlsplayer_add_instance(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $course              = $this->getDataGenerator()->create_course();
        $hlsplayer           = new \stdClass();
        $hlsplayer->course   = $course->id;
        $hlsplayer->name     = 'Test HLS Player';
        $hlsplayer->intro    = 'Intro';
        $hlsplayer->introformat = FORMAT_MOODLE;
        $hlsplayer->sourcetype = 'url';
        $hlsplayer->videourl = 'https://example.com/video.m3u8';
        $hlsplayer->allowspeeds = 1;
        $hlsplayer->allowseeking = 0;
        $hlsplayer->completionminview = 0;

        $id = hlsplayer_add_instance($hlsplayer);
        $this->assertNotEmpty($id);

        $record = $DB->get_record('hlsplayer', ['id' => $id]);
        $this->assertEquals('Test HLS Player', $record->name);
        $this->assertEquals(1, $record->allowspeeds);
    }

    /**
     * Test that hlsplayer_update_instance updates a record.
     */
    public function test_hlsplayer_update_instance(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $course              = $this->getDataGenerator()->create_course();
        $hlsplayer           = new \stdClass();
        $hlsplayer->course   = $course->id;
        $hlsplayer->name     = 'Test HLS Player';
        $hlsplayer->sourcetype = 'url';
        $hlsplayer->videourl = 'https://example.com/video.m3u8';
        $hlsplayer->completionminview = 0;
        $id = hlsplayer_add_instance($hlsplayer);

        $hlsplayer->instance = $id;
        $hlsplayer->name     = 'Updated HLS Player';
        $hlsplayer->id       = $id;

        $result = hlsplayer_update_instance($hlsplayer);
        $this->assertTrue($result);

        $record = $DB->get_record('hlsplayer', ['id' => $id]);
        $this->assertEquals('Updated HLS Player', $record->name);
    }

    /**
     * Test that hlsplayer_delete_instance removes the record.
     */
    public function test_hlsplayer_delete_instance(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $course              = $this->getDataGenerator()->create_course();
        $hlsplayer           = new \stdClass();
        $hlsplayer->course   = $course->id;
        $hlsplayer->name     = 'Test HLS Player';
        $hlsplayer->sourcetype = 'url';
        $hlsplayer->videourl = 'https://example.com/video.m3u8';
        $hlsplayer->completionminview = 0;
        $id = hlsplayer_add_instance($hlsplayer);

        $result = hlsplayer_delete_instance($id);
        $this->assertTrue($result);

        $this->assertFalse($DB->record_exists('hlsplayer', ['id' => $id]));
    }

    /**
     * Create an activity with an uploaded playlist.
     *
     * @return array The course, course module and module context.
     */
    private function create_activity_with_file(): array {
        $course  = $this->getDataGenerator()->create_course();
        $module  = $this->getDataGenerator()->create_module('hlsplayer', [
            'course'     => $course->id,
            'sourcetype' => 'file',
        ]);
        $cm      = get_coursemodule_from_instance('hlsplayer', $module->id, $course->id, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);

        get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_hlsplayer',
            'filearea'  => 'content',
            'itemid'    => 0,
            'filepath'  => '/',
            'filename'  => 'index.m3u8',
        ], '#EXTM3U');

        return [$course, $cm, $context];
    }

    /**
     * Request a file from the content area.
     *
     * @param \stdClass $course The course.
     * @param \stdClass $cm The course module.
     * @param \context $context The module context.
     * @param array $args The path components after the file area.
     * @return bool|null False if the file was not found.
     */
    private function request_file($course, $cm, $context, array $args) {
        return hlsplayer_pluginfile($course, $cm, $context, 'content', $args, false, ['dontdie' => true]);
    }

    /**
     * Test that anonymous visitors cannot fetch uploaded files.
     */
    public function test_hlsplayer_pluginfile_not_logged_in(): void {
        $this->resetAfterTest();
        [$course, $cm, $context] = $this->create_activity_with_file();
        $this->setUser(null);

        $this->expectException(\moodle_exception::class);
        $this->request_file($course, $cm, $context, ['0', 'index.m3u8']);
    }

    /**
     * Test that users who are not enrolled cannot fetch uploaded files.
     */
    public function test_hlsplayer_pluginfile_not_enrolled(): void {
        $this->resetAfterTest();
        [$course, $cm, $context] = $this->create_activity_with_file();
        $this->setUser($this->getDataGenerator()->create_user());

        $this->expectException(\moodle_exception::class);
        $this->request_file($course, $cm, $context, ['0', 'index.m3u8']);
    }

    /**
     * Test that enrolled users without the view capability cannot fetch uploaded files.
     */
    public function test_hlsplayer_pluginfile_without_capability(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $cm, $context] = $this->create_activity_with_file();
        $user   = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        assign_capability('mod/hlsplayer:view', CAP_PROHIBIT, $roleid, $context->id, true);
        $this->setUser($user);

        $this->expectException(\moodle_exception::class);
        $this->request_file($course, $cm, $context, ['0', 'index.m3u8']);
    }

    /**
     * Test that enrolled users pass the access checks, and that unknown paths are reported as not found.
     */
    public function test_hlsplayer_pluginfile_not_found(): void {
        $this->resetAfterTest();
        [$course, $cm, $context] = $this->create_activity_with_file();
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));

        $this->assertFalse($this->request_file($course, $cm, $context, ['0', 'missing.m3u8']));
        $this->assertFalse($this->request_file($course, $cm, $context, ['1', 'index.m3u8']));
        $this->assertFalse($this->request_file($course, $cm, $context, ['index.m3u8']));
    }

    /**
     * Test that the stored video length is kept until the video changes.
     */
    public function test_hlsplayer_update_instance_duration(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $module = $this->getDataGenerator()->create_module('hlsplayer', ['course' => $course->id]);
        $DB->set_field('hlsplayer', 'duration', 600, ['id' => $module->id]);

        $data = (object) [
            'instance'     => $module->id,
            'coursemodule' => $module->cmid,
            'course'       => $course->id,
            'name'         => 'Renamed',
            'sourcetype'   => 'url',
            'videourl'     => $module->videourl,
        ];
        hlsplayer_update_instance(clone $data);
        $this->assertEquals(600, $DB->get_field('hlsplayer', 'duration', ['id' => $module->id]));

        $data->videourl = 'https://example.com/other.m3u8';
        hlsplayer_update_instance(clone $data);
        $this->assertEquals(0, $DB->get_field('hlsplayer', 'duration', ['id' => $module->id]));
    }

    /**
     * Test that the report respects separate groups.
     */
    public function test_hlsplayer_get_report_users(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course    = $generator->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $module    = $generator->create_module('hlsplayer', ['course' => $course->id]);
        $cm        = get_coursemodule_from_instance('hlsplayer', $module->id, $course->id, false, MUST_EXIST);
        $context   = \context_module::instance($cm->id);

        $student      = $generator->create_and_enrol($course, 'student');
        $otherstudent = $generator->create_and_enrol($course, 'student');
        $groupteacher = $generator->create_and_enrol($course, 'teacher');
        $teacher      = $generator->create_and_enrol($course, 'teacher');
        $editor       = $generator->create_and_enrol($course, 'editingteacher');
        $group        = $generator->create_group(['courseid' => $course->id]);
        groups_add_member($group, $student);
        groups_add_member($group, $groupteacher);

        $this->setUser($teacher);
        $this->assertSame([], hlsplayer_get_report_users($cm, $context));

        $this->setUser($groupteacher);
        $this->assertEqualsCanonicalizing(
            [$student->id, $groupteacher->id],
            array_keys(hlsplayer_get_report_users($cm, $context))
        );

        $this->setUser($editor);
        $this->assertArrayHasKey($otherstudent->id, hlsplayer_get_report_users($cm, $context));
    }
}
