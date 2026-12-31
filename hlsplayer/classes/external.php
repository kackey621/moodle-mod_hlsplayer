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
 * External API functions for HLS Player.
 *
 * @package    mod_hlsplayer
 * @copyright  2025 hlsplayer contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_hlsplayer;

use completion_info;
use context_module;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_value;
use core_external\external_single_structure;
use stdClass;

/**
 * External functions for the HLS Player module.
 *
 * @package    mod_hlsplayer
 * @copyright  2025 hlsplayer contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class external extends external_api {
    /** @var int Watching seconds a new viewer may report at once (page loading and rounding). */
    private const INITIAL_CREDIT = 15;

    /** @var int Longest gap between two saves, in seconds, that counts as watching. The player saves every 10 seconds. */
    private const MAX_GAP = 120;

    /** @var int Seconds the reported position may be short of the real one, because the player reports whole seconds. */
    private const ROUNDING = 1;

    /** @var int Largest value of the integer columns that hold seconds. */
    private const MAX_SECONDS = 2147483647;

    /**
     * Returns description of submit_progress() parameters.
     *
     * @return external_function_parameters
     */
    public static function submit_progress_parameters() {
        return new external_function_parameters([
            'hlsplayerid'  => new external_value(PARAM_INT, 'The HLS Player instance ID'),
            'progress'     => new external_value(PARAM_INT, 'The progress in seconds (max viewed)'),
            'percentage'   => new external_value(PARAM_INT, 'The progress viewed percentage', VALUE_DEFAULT, 0),
            'lastposition' => new external_value(PARAM_INT, 'The current playback position', VALUE_DEFAULT, 0),
            'duration'     => new external_value(
                PARAM_INT,
                'The video length in seconds. Only stored when sent by a user who can manage the activity',
                VALUE_DEFAULT,
                0
            ),
        ]);
    }

    /**
     * Submit user progress for an HLS Player activity.
     *
     * The values come from the browser, so they are checked before they are stored: the viewed time cannot grow faster than
     * real time allows, and the percentage is worked out here once the length of the video is known.
     *
     * @param int $hlsplayerid The HLS player instance ID.
     * @param int $progress The max viewed time in seconds.
     * @param int $percentage The max viewed percentage.
     * @param int $lastposition The current playback position.
     * @param int $duration The video length in seconds, 0 if unknown.
     * @return array Status result.
     */
    public static function submit_progress($hlsplayerid, $progress, $percentage = 0, $lastposition = 0, $duration = 0) {
        global $DB, $USER, $CFG;
        require_once($CFG->libdir . '/completionlib.php');

        $params = self::validate_parameters(self::submit_progress_parameters(), [
            'hlsplayerid'  => $hlsplayerid,
            'progress'     => $progress,
            'percentage'   => $percentage,
            'lastposition' => $lastposition,
            'duration'     => $duration,
        ]);

        $cm      = get_coursemodule_from_instance('hlsplayer', $params['hlsplayerid'], 0, false, MUST_EXIST);
        $context = context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/hlsplayer:view', $context);

        // All guests share one account, so there is no progress of a person to store.
        if (isguestuser()) {
            return ['status' => 'ok', 'percentage' => 0];
        }

        $hlsplayer = $DB->get_record('hlsplayer', ['id' => $params['hlsplayerid']], '*', MUST_EXIST);

        // Only trust the video length from someone who can edit the activity anyway.
        if (
            $params['duration'] > 0 && $params['duration'] <= self::MAX_SECONDS
            && $params['duration'] != $hlsplayer->duration
            && has_capability('moodle/course:manageactivities', $context)
        ) {
            $hlsplayer->duration = $params['duration'];
            $DB->set_field('hlsplayer', 'duration', $hlsplayer->duration, ['id' => $hlsplayer->id]);
        }

        $now    = \core\di::get(\core\clock::class)->time();
        $record = $DB->get_record('hlsplayer_progress', [
            'hlsplayerid' => $params['hlsplayerid'],
            'userid'      => $USER->id,
        ]);
        if (!$record) {
            $record               = new stdClass();
            $record->hlsplayerid  = $params['hlsplayerid'];
            $record->userid       = $USER->id;
            $record->progress     = 0;
            $record->percentage   = 0;
            $record->lastposition = 0;
            $record->credit       = self::INITIAL_CREDIT;
            $record->timemodified = $now;
        }

        // Earn watching time for the real time since the last save, and spend it on the newly viewed part.
        $rate              = $hlsplayer->allowspeeds ? 2 : 1; // Fastest speed offered by view.php.
        $elapsed           = min(max($now - $record->timemodified, 0), self::MAX_GAP);
        $credit            = min($record->credit + $elapsed * $rate, self::MAX_GAP * $rate);
        $viewed            = min(max($params['progress'] - $record->progress, 0), $credit);
        $record->progress += $viewed;
        $record->credit    = $credit - $viewed;

        $percentage         = self::get_percentage($hlsplayer, $record->progress, $params['percentage']);
        $record->percentage = max($record->percentage, $percentage);

        if ($params['lastposition'] > 0) {
            $record->lastposition = min($params['lastposition'], $hlsplayer->duration ?: self::MAX_SECONDS);
        }

        $record->timemodified = $now;
        if (isset($record->id)) {
            $DB->update_record('hlsplayer_progress', $record);
        } else {
            $DB->insert_record('hlsplayer_progress', $record);
        }

        // Check completion and grading.
        if ($hlsplayer->completionminview > 0) {
            if ($record->percentage >= $hlsplayer->completionminview) {
                $completion = new completion_info($DB->get_record('course', ['id' => $cm->course]));
                if ($completion->is_enabled($cm)) {
                    $completion->update_state($cm, COMPLETION_COMPLETE, $USER->id);
                }

                // Trigger grade update.
                require_once($CFG->dirroot . '/mod/hlsplayer/lib.php');
                hlsplayer_update_grades($hlsplayer, $USER->id);
            }
        }

        return ['status' => 'ok', 'percentage' => $record->percentage];
    }

    /**
     * Work out the viewed percentage, between 0 and 100.
     *
     * @param stdClass $hlsplayer The activity record.
     * @param int $progress The accepted viewed time in seconds.
     * @param int $reported The percentage reported by the browser, used only while the video length is unknown.
     * @return int
     */
    private static function get_percentage(stdClass $hlsplayer, int $progress, int $reported): int {
        if ($progress <= 0) {
            return 0;
        }
        if ($hlsplayer->duration > 0) {
            $reported = intdiv(($progress + self::ROUNDING) * 100, $hlsplayer->duration);
        }
        return min(max($reported, 0), 100);
    }

    /**
     * Returns description of submit_progress() result value.
     *
     * @return external_single_structure
     */
    public static function submit_progress_returns() {
        return new external_single_structure([
            'status'     => new external_value(PARAM_TEXT, 'Status of the operation'),
            'percentage' => new external_value(PARAM_INT, 'The viewed percentage stored for the user'),
        ]);
    }
}
