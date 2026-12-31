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

namespace mod_lumina\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\helper;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_lumina\local\items;
use mod_lumina\local\media;

/**
 * Personal data of the activity: pictures, notes, likes and reviews.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /** @var string All people with data in a gallery, as SQL with the parameter names first, second and third */
    private const PEOPLE = "SELECT i1.userid, i1.luminaid FROM {lumina_items} i1
         UNION SELECT h.userid, i2.luminaid FROM {lumina_hotspots} h JOIN {lumina_items} i2 ON i2.id = h.itemid
         UNION SELECT r.userid, i3.luminaid FROM {lumina_reactions} r JOIN {lumina_items} i3 ON i3.id = r.itemid";

    /**
     * What is stored.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $tables = [
            'lumina_items' => ['userid', 'title', 'caption', 'alttext', 'tags', 'exifjson', 'suggestion', 'moderationnote',
                'blindcode', 'timecreated', 'timemodified'],
            'lumina_hotspots' => ['userid', 'xpercent', 'ypercent', 'message', 'timecreated', 'timemodified'],
            'lumina_reactions' => ['userid', 'reactiontype', 'scorevalue', 'feedbacktext', 'timecreated', 'timemodified'],
        ];
        foreach ($tables as $table => $fields) {
            $names = [];
            foreach ($fields as $field) {
                $names[$field] = "privacy:metadata:$table:$field";
            }
            $collection->add_database_table($table, $names, "privacy:metadata:$table");
        }
        $collection->add_subsystem_link('core_files', [], 'privacy:metadata:files');
        $collection->add_subsystem_link('core_ai', [], 'privacy:metadata:ai');
        return $collection;
    }

    /**
     * Galleries with data of a person.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        $list->add_from_sql(
            "SELECT ctx.id
               FROM {context} ctx
               JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :level
               JOIN {modules} m ON m.id = cm.module AND m.name = :name
               JOIN (" . self::PEOPLE . ") p ON p.luminaid = cm.instance
              WHERE p.userid = :userid",
            ['level' => CONTEXT_MODULE, 'name' => 'lumina', 'userid' => $userid]
        );
        return $list;
    }

    /**
     * People with data in a gallery.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context instanceof \core\context\module) {
            $userlist->add_from_sql(
                'userid',
                "SELECT p.userid
                   FROM {course_modules} cm
                   JOIN {modules} m ON m.id = cm.module AND m.name = :name
                   JOIN (" . self::PEOPLE . ") p ON p.luminaid = cm.instance
                  WHERE cm.id = :cmid",
                ['name' => 'lumina', 'cmid' => $context->instanceid]
            );
        }
    }

    /**
     * Exports the data of a person.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        $user = $contextlist->get_user();
        foreach ($contextlist->get_contexts() as $context) {
            $luminaid = self::gallery_id($context);
            if ($luminaid) {
                $data = helper::get_context_data($context, $user);
                writer::with_context($context)->export_data([], $data);
                helper::export_context_files($context, $user);
                self::export_pictures($context, $luminaid, (int) $user->id);
                self::export_responses($context, $luminaid, (int) $user->id);
            }
        }
    }

    /**
     * Exports the pictures of a person.
     *
     * @param \core\context $context
     * @param int $luminaid
     * @param int $userid
     */
    private static function export_pictures(\core\context $context, int $luminaid, int $userid): void {
        global $DB;
        foreach ($DB->get_records('lumina_items', ['luminaid' => $luminaid, 'userid' => $userid], 'id') as $item) {
            $path = [get_string('pictures', 'mod_lumina'), (string) $item->id];
            // The number of an anonymous entry stays out: together with a screenshot it would name the author.
            writer::with_context($context)->export_data($path, (object) [
                'title' => $item->title,
                'caption' => $item->caption,
                'alttext' => $item->alttext,
                'tags' => items::unpack_tags($item->tags),
                'camera' => json_decode((string) $item->exifjson, true),
                'suggestion' => json_decode((string) $item->suggestion, true),
                'moderationnote' => $item->moderationnote,
                'timecreated' => transform::datetime($item->timecreated),
                'timemodified' => transform::datetime($item->timemodified),
            ]);
            // The other sizes show the same picture.
            writer::with_context($context)->export_area_files($path, 'mod_lumina', media::IMAGE, $item->id);
        }
    }

    /**
     * Exports the notes, likes and reviews of a person.
     *
     * @param \core\context $context
     * @param int $luminaid
     * @param int $userid
     */
    private static function export_responses(\core\context $context, int $luminaid, int $userid): void {
        global $DB;
        $params = ['luminaid' => $luminaid, 'userid' => $userid];
        $notes = $DB->get_records_sql(
            "SELECT h.*, i.title FROM {lumina_hotspots} h JOIN {lumina_items} i ON i.id = h.itemid
              WHERE i.luminaid = :luminaid AND h.userid = :userid ORDER BY h.id",
            $params
        );
        if ($notes) {
            writer::with_context($context)->export_data([get_string('privacy:notes', 'mod_lumina')], (object) [
                'notes' => array_values(array_map(static fn(\stdClass $note): array => [
                    'picture' => $note->title,
                    'message' => $note->message,
                    'xpercent' => $note->xpercent,
                    'ypercent' => $note->ypercent,
                    'timecreated' => transform::datetime($note->timecreated),
                    'timemodified' => transform::datetime($note->timemodified),
                ], $notes)),
            ]);
        }
        $reactions = $DB->get_records_sql(
            "SELECT r.*, i.title FROM {lumina_reactions} r JOIN {lumina_items} i ON i.id = r.itemid
              WHERE i.luminaid = :luminaid AND r.userid = :userid ORDER BY r.id",
            $params
        );
        if ($reactions) {
            writer::with_context($context)->export_data([get_string('privacy:reactions', 'mod_lumina')], (object) [
                'reactions' => array_values(array_map(static fn(\stdClass $reaction): array => [
                    'picture' => $reaction->title,
                    'type' => $reaction->reactiontype,
                    'stars' => $reaction->scorevalue,
                    'text' => $reaction->feedbacktext,
                    'timecreated' => transform::datetime($reaction->timecreated),
                    'timemodified' => transform::datetime($reaction->timemodified),
                ], $reactions)),
            ]);
        }
    }

    /**
     * Deletes everything in a gallery.
     *
     * @param \core\context $context
     */
    public static function delete_data_for_all_users_in_context(\core\context $context): void {
        global $DB;
        $luminaid = self::gallery_id($context);
        if ($luminaid) {
            items::delete_rows($context, array_map('intval', $DB->get_fieldset('lumina_items', 'id', ['luminaid' => $luminaid])));
        }
    }

    /**
     * Deletes the data of a person.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        foreach ($contextlist->get_contexts() as $context) {
            self::delete_people($context, [(int) $contextlist->get_user()->id]);
        }
    }

    /**
     * Deletes the data of several people.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        self::delete_people($userlist->get_context(), array_map('intval', $userlist->get_userids()));
    }

    /**
     * Deletes the pictures of these people with all responses, and their responses to pictures of others.
     *
     * @param \core\context $context
     * @param int[] $userids
     */
    private static function delete_people(\core\context $context, array $userids): void {
        global $DB;
        $luminaid = self::gallery_id($context);
        if (!$luminaid || !$userids) {
            return;
        }
        [$in, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['luminaid'] = $luminaid;
        $ids = $DB->get_fieldset_select('lumina_items', 'id', "luminaid = :luminaid AND userid $in", $params);
        items::delete_rows($context, array_map('intval', $ids));
        $pictures = 'itemid IN (SELECT id FROM {lumina_items} WHERE luminaid = :luminaid)';
        $notes = $DB->get_fieldset_select('lumina_hotspots', 'id', "userid $in AND $pictures", $params);
        foreach (array_chunk($notes, 500) as $chunk) {
            // Answers make no sense without the note they belong to, and often quote it.
            [$parents, $more] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
            $DB->delete_records_select('lumina_hotspots', "parentid $parents", $more);
            $DB->delete_records_select('lumina_hotspots', "id $parents", $more);
        }
        $DB->delete_records_select('lumina_reactions', "userid $in AND $pictures", $params);
    }

    /**
     * Gallery of a context.
     *
     * @param \core\context $context
     * @return int 0 if the context belongs to something else
     */
    private static function gallery_id(\core\context $context): int {
        if (!$context instanceof \core\context\module) {
            return 0;
        }
        return (int) (get_coursemodule_from_id('lumina', $context->instanceid)->instance ?? 0);
    }
}
