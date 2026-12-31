<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Functions that Moodle calls.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_lumina\local\feed;
use mod_lumina\local\gallery;
use mod_lumina\local\items;
use mod_lumina\local\media;
use mod_lumina\local\progress;

/**
 * What the activity supports.
 *
 * @param string $feature
 * @return bool|int|string|null Null if it is unknown
 */
function lumina_supports(string $feature): bool|int|string|null {
    return match ($feature) {
        FEATURE_MOD_ARCHETYPE => MOD_ARCHETYPE_OTHER,
        FEATURE_MOD_PURPOSE => MOD_PURPOSE_COLLABORATION,
        FEATURE_GROUPS, FEATURE_GROUPINGS, FEATURE_MOD_INTRO, FEATURE_SHOW_DESCRIPTION, FEATURE_BACKUP_MOODLE2,
        FEATURE_COMPLETION_TRACKS_VIEWS, FEATURE_COMPLETION_HAS_RULES, FEATURE_GRADE_HAS_GRADE => true,
        FEATURE_GRADE_OUTCOMES => false,
        default => null,
    };
}

/**
 * Adds a gallery.
 *
 * @param \stdClass $data
 * @param \mod_lumina_mod_form|null $mform
 * @return int Id
 */
function lumina_add_instance(\stdClass $data, $mform = null): int {
    global $DB;
    $data->timecreated = gallery::now();
    $data->timemodified = $data->timecreated;
    $data->id = $DB->insert_record('lumina', $data);
    $settings = $DB->get_record('lumina', ['id' => $data->id], '*', MUST_EXIST);
    $settings->cmidnumber = $data->cmidnumber ?? null;
    lumina_grade_item_update($settings);
    lumina_update_completion_date($data);
    return $data->id;
}

/**
 * Changes a gallery.
 *
 * @param \stdClass $data
 * @param \mod_lumina_mod_form|null $mform
 * @return bool
 */
function lumina_update_instance(\stdClass $data, $mform = null): bool {
    global $DB;
    $data->id = $data->instance;
    $data->timemodified = gallery::now();
    $DB->update_record('lumina', $data);
    $settings = $DB->get_record('lumina', ['id' => $data->id], '*', MUST_EXIST);
    $settings->cmidnumber = $data->cmidnumber ?? null;
    // The mode, the number of reviews and the way of grading may be new, so all grades are worked out again.
    lumina_update_grades($settings);
    lumina_update_completion_date($data);
    return true;
}

/**
 * Stores the expected date of completion in the calendar.
 *
 * @param \stdClass $data
 */
function lumina_update_completion_date(\stdClass $data): void {
    $date = !empty($data->completionexpected) ? $data->completionexpected : null;
    \core_completion\api::update_completion_date_event($data->coursemodule, 'lumina', $data->id, $date);
}

/**
 * Deletes a gallery with everything in it. Moodle deletes the files.
 *
 * @param int $id
 * @return bool
 */
function lumina_delete_instance(int $id): bool {
    global $DB;
    $settings = $DB->get_record('lumina', ['id' => $id]);
    if (!$settings) {
        return false;
    }
    $items = 'itemid IN (SELECT id FROM {lumina_items} WHERE luminaid = ?)';
    $DB->delete_records_select('lumina_hotspots', $items, [$id]);
    $DB->delete_records_select('lumina_reactions', $items, [$id]);
    $DB->delete_records('lumina_items', ['luminaid' => $id]);
    $DB->delete_records('event', ['modulename' => 'lumina', 'instance' => $id]);
    lumina_grade_item_delete($settings);
    $DB->delete_records('lumina', ['id' => $id]);
    return true;
}

/**
 * Data for the course page and for completion.
 *
 * @param \stdClass $coursemodule
 * @return \cached_cm_info|false
 */
function lumina_get_coursemodule_info(\stdClass $coursemodule): \cached_cm_info|false {
    global $DB;
    $settings = $DB->get_record('lumina', ['id' => $coursemodule->instance]);
    if (!$settings) {
        return false;
    }
    $info = new \cached_cm_info();
    $info->name = $settings->name;
    if ($coursemodule->showdescription) {
        $info->content = format_module_intro('lumina', $settings, $coursemodule->id, false);
    }
    if ((int) $coursemodule->completion === COMPLETION_TRACKING_AUTOMATIC) {
        $info->customdata['customcompletionrules'] = [
            'completionupload' => (int) $settings->completionupload,
            'completioncritique' => $settings->mode === gallery::MODE_STANDARD ? 0 : (int) $settings->completioncritique,
        ];
        $info->customdata['critiquequota'] = (int) $settings->critiquequota;
    }
    return $info;
}

/**
 * Creates or changes the grade item.
 *
 * @param \stdClass $settings Row of the table lumina
 * @param mixed $grades Grades to store, "reset", or null
 * @return int Result of grade_update()
 */
function lumina_grade_item_update(\stdClass $settings, $grades = null): int {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');
    $params = ['itemname' => $settings->name, 'gradetype' => GRADE_TYPE_NONE];
    if (isset($settings->cmidnumber)) {
        $params['idnumber'] = $settings->cmidnumber;
    }
    if ($settings->mode !== gallery::MODE_STANDARD && (int) $settings->grade > 0) {
        $params = ['gradetype' => GRADE_TYPE_VALUE, 'grademax' => $settings->grade, 'grademin' => 0] + $params;
    } else if ($settings->mode !== gallery::MODE_STANDARD && (int) $settings->grade < 0) {
        $params = ['gradetype' => GRADE_TYPE_SCALE, 'scaleid' => -$settings->grade] + $params;
    }
    if ($grades === 'reset') {
        $params['reset'] = true;
        $grades = null;
    }
    return grade_update('mod/lumina', $settings->course, 'mod', 'lumina', $settings->id, 0, $grades, $params);
}

/**
 * Deletes the grade item.
 *
 * @param \stdClass $settings Row of the table lumina
 * @return int Result of grade_update()
 */
function lumina_grade_item_delete(\stdClass $settings): int {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');
    return grade_update('mod/lumina', $settings->course, 'mod', 'lumina', $settings->id, 0, null, ['deleted' => 1]);
}

/**
 * Works out grades and hands them to the gradebook.
 *
 * @param \stdClass $settings Row of the table lumina
 * @param int $userid 0 for everybody who has uploaded or reviewed something
 * @param bool $nullifnone Not needed: a missing grade is always stored as empty
 */
function lumina_update_grades(\stdClass $settings, int $userid = 0, bool $nullifnone = true): void {
    global $DB;
    if ($settings->mode === gallery::MODE_STANDARD || (int) $settings->grade === 0) {
        lumina_grade_item_update($settings);
        return;
    }
    $userids = $userid ? [$userid] : $DB->get_fieldset_sql(
        "SELECT i.userid FROM {lumina_items} i WHERE i.luminaid = :first
          UNION
         SELECT r.userid FROM {lumina_reactions} r JOIN {lumina_items} i2 ON i2.id = r.itemid WHERE i2.luminaid = :second",
        ['first' => $settings->id, 'second' => $settings->id]
    );
    $grades = [];
    foreach ($userids as $id) {
        $grades[$id] = (object) ['userid' => $id, 'rawgrade' => (new progress($settings, (int) $id))->grade()];
    }
    lumina_grade_item_update($settings, $grades ?: null);
}

/**
 * Whether a scale is used by a gallery.
 *
 * @param int $scaleid
 * @return bool
 */
function lumina_scale_used_anywhere(int $scaleid): bool {
    global $DB;
    return $scaleid > 0 && $DB->record_exists('lumina', ['grade' => -$scaleid]);
}

/**
 * Names of the file areas.
 *
 * @param \stdClass $course
 * @param \stdClass $cm
 * @param \context $context
 * @return string[]
 */
function lumina_get_file_areas($course, $cm, $context): array {
    return array_fill_keys(media::AREAS, get_string('pictures', 'mod_lumina'));
}

/**
 * Sends a picture. Whoever may not see the entry does not get its file either, for example while it waits for approval.
 *
 * @param \stdClass $course
 * @param \stdClass $cm
 * @param \context $context
 * @param string $filearea
 * @param array $args
 * @param bool $forcedownload
 * @param array $options
 * @return bool False if there is no such file
 */
function lumina_pluginfile($course, $cm, $context, string $filearea, array $args, bool $forcedownload, array $options = []): bool {
    if ($context->contextlevel != CONTEXT_MODULE || !in_array($filearea, media::AREAS, true) || count($args) !== 2) {
        return false;
    }
    require_login($course, true, $cm);
    require_capability('mod/lumina:view', $context);
    [$itemid, $filename] = $args;
    if (!gallery::from_cmid((int) $cm->id)->access()->find_item((int) $itemid)) {
        return false;
    }
    $file = get_file_storage()->get_file($context->id, 'mod_lumina', $filearea, (int) $itemid, '/', $filename);
    if (!$file || $file->is_directory()) {
        return false;
    }
    // The own code stores pictures only. A backup file from elsewhere could contain something that runs in the browser.
    $forcedownload = $forcedownload || !in_array($file->get_mimetype(), ['image/jpeg', 'image/png', 'image/webp'], true);
    // The files of an entry never change, so the browser of this person may keep them for a day.
    send_stored_file($file, DAYSECS, 0, $forcedownload, ['cacheability' => 'private'] + $options);
    return true;
}

/**
 * Link to the entries that wait for approval, in the menu of the activity.
 *
 * @param \settings_navigation $settings
 * @param \navigation_node $node
 */
function lumina_extend_settings_navigation(\settings_navigation $settings, \navigation_node $node): void {
    $cm = $settings->get_page()->cm;
    if ($cm && has_capability('mod/lumina:moderate', $cm->context)) {
        $url = new \core\url('/mod/lumina/view.php', ['id' => $cm->id, 'filter' => feed::PENDING]);
        $name = get_string('page_pending', 'mod_lumina');
        $node->add($name, $url, \navigation_node::TYPE_SETTING, null, 'mod_lumina_pending');
    }
}

/**
 * Fields for the course reset.
 *
 * @param \MoodleQuickForm $mform
 */
function lumina_reset_course_form_definition(\MoodleQuickForm $mform): void {
    $mform->addElement('header', 'luminaheader', get_string('modulenameplural', 'mod_lumina'));
    $mform->addElement('advcheckbox', 'reset_lumina', get_string('reset_items', 'mod_lumina'));
}

/**
 * Defaults for the course reset.
 *
 * @param \stdClass $course
 * @return array
 */
function lumina_reset_course_form_defaults(\stdClass $course): array {
    return ['reset_lumina' => 1];
}

/**
 * Deletes all pictures of a course with their notes and reviews.
 *
 * @param \stdClass $data
 * @return array
 */
function lumina_reset_userdata(\stdClass $data): array {
    global $DB;
    if (!empty($data->timeshift)) {
        shift_course_mod_dates('lumina', ['blinduntil'], $data->timeshift, $data->courseid);
    }
    if (empty($data->reset_lumina)) {
        return [];
    }
    foreach ($DB->get_records('lumina', ['course' => $data->courseid]) as $settings) {
        $cm = get_coursemodule_from_instance('lumina', $settings->id, $data->courseid);
        if (!$cm) {
            continue;
        }
        $ids = $DB->get_fieldset('lumina_items', 'id', ['luminaid' => $settings->id]);
        items::delete_rows(\core\context\module::instance($cm->id), array_map('intval', $ids));
        lumina_grade_item_update($settings, 'reset');
    }
    return [[
        'component' => get_string('modulenameplural', 'mod_lumina'),
        'item' => get_string('reset_items', 'mod_lumina'),
        'error' => false,
    ]];
}

/**
 * Empties the gradebook during a course reset.
 *
 * @param int $courseid
 * @param string $type
 */
function lumina_reset_gradebook(int $courseid, string $type = ''): void {
    global $DB;
    foreach ($DB->get_records('lumina', ['course' => $courseid]) as $settings) {
        lumina_grade_item_update($settings, 'reset');
    }
}
