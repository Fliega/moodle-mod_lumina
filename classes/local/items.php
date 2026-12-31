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

namespace mod_lumina\local;

use mod_lumina\event\item_created;
use mod_lumina\event\item_deleted;
use mod_lumina\event\item_moderated;
use mod_lumina\event\item_updated;

/**
 * Adds, changes, approves and deletes pictures.
 *
 * The callers check the rights through access first. This class keeps the rows, the files, the grades and the events
 * together, so nothing else writes to the table lumina_items.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class items {
    /** @var int Waits for a teacher */
    public const PENDING = 0;
    /** @var int Everybody sees it */
    public const APPROVED = 1;
    /** @var int Only the author and moderators see it */
    public const REJECTED = 2;

    /** @var int Longest title */
    public const MAX_TITLE = 255;
    /** @var int Longest caption and image description */
    public const MAX_TEXT = 2000;
    /** @var int Most tags of a picture */
    public const MAX_TAGS = 8;
    /** @var int Longest tag */
    public const MAX_TAG = 28;
    /** @var int No gallery takes more pictures of one person, whatever its settings say */
    public const HARD_LIMIT = 500;

    /**
     * Prepares the texts of a picture for storage. They are plain text and are escaped when they are shown.
     *
     * @param array $data title, caption, alttext and tags as typed
     * @return array The same keys, cleaned
     */
    public static function clean(array $data): array {
        $title = trim(preg_replace('/\s+/u', ' ', self::utf8($data['title'] ?? '')));
        return [
            'title' => \core_text::substr($title, 0, self::MAX_TITLE),
            'caption' => \core_text::substr(trim(self::utf8($data['caption'] ?? '')), 0, self::MAX_TEXT),
            'alttext' => \core_text::substr(trim(self::utf8($data['alttext'] ?? '')), 0, self::MAX_TEXT),
            'tags' => self::pack_tags($data['tags'] ?? ''),
        ];
    }

    /**
     * Removes broken characters and control characters except line breaks.
     *
     * @param string|null $text
     * @return string
     */
    private static function utf8(?string $text): string {
        $text = str_replace("\r\n", "\n", fix_utf8((string) $text));
        return (string) preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/u', ' ', $text);
    }

    /**
     * Turns typed tags into the stored form ",street,night,". The commas at both ends make an exact search possible.
     *
     * @param string|string[] $tags Text with commas or a list
     * @return string Empty without tags
     */
    public static function pack_tags(string|array $tags): string {
        $list = is_array($tags) ? $tags : explode(',', $tags);
        $clean = [];
        foreach ($list as $tag) {
            $tag = preg_replace('/[^\p{L}\p{M}\p{N} _.+-]+/u', ' ', self::utf8((string) $tag));
            $tag = trim(\core_text::strtolower(preg_replace('/\s+/u', ' ', $tag)));
            $tag = trim(\core_text::substr($tag, 0, self::MAX_TAG));
            if ($tag !== '') {
                $clean[$tag] = $tag;
            }
        }
        $clean = array_slice($clean, 0, self::MAX_TAGS);
        return $clean ? ',' . implode(',', $clean) . ',' : '';
    }

    /**
     * Turns the stored form of tags into a list.
     *
     * @param string|null $packed
     * @return string[]
     */
    public static function unpack_tags(?string $packed): array {
        return array_values(array_filter(explode(',', (string) $packed), static fn(string $tag): bool => $tag !== ''));
    }

    /**
     * How many more pictures this person may add.
     *
     * @param gallery $gallery
     * @return int
     */
    public static function places_left(gallery $gallery): int {
        global $DB;
        $limit = (int) $gallery->settings->maxitems;
        $limit = $limit > 0 && !$gallery->access()->moderator ? min($limit, self::HARD_LIMIT) : self::HARD_LIMIT;
        $used = $DB->count_records('lumina_items', ['luminaid' => $gallery->id, 'userid' => $gallery->userid]);
        return max(0, $limit - $used);
    }

    /**
     * Adds a picture of the person the gallery was opened for.
     *
     * @param gallery $gallery
     * @param media $media The processed files
     * @param array $data Texts, see clean()
     * @return \stdClass The row
     */
    public static function add(gallery $gallery, media $media, array $data): \stdClass {
        global $DB;
        // Several uploads run at the same time, and without the lock all of them would pass the check of the limit.
        $lock = \core\lock\lock_config::get_lock_factory('mod_lumina')->get_lock("add_{$gallery->id}_{$gallery->userid}", 20);
        if (!$lock) {
            throw new \moodle_exception('error_busy', 'mod_lumina');
        }
        try {
            if (self::places_left($gallery) < 1) {
                throw new \moodle_exception('error_full', 'mod_lumina');
            }
            $now = gallery::now();
            $moderated = $gallery->settings->requireapproval && !$gallery->access()->moderator;
            $everyone = has_capability('moodle/site:accessallgroups', $gallery->context(), $gallery->userid);
            $item = (object) (self::clean($data) + [
                'luminaid' => $gallery->id,
                'userid' => $gallery->userid,
                'foreveryone' => (int) $everyone,
                'exifjson' => $media->exif ? json_encode($media->exif, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null,
                'suggestion' => null,
                'compareitemid' => null,
                'width' => $media->width,
                'height' => $media->height,
                'status' => $moderated ? self::PENDING : self::APPROVED,
                'moderationnote' => null,
                'blindcode' => self::new_blindcode($gallery),
                'sortorder' => 1 + (int) $DB->get_field('lumina_items', 'MAX(sortorder)', ['luminaid' => $gallery->id]),
                'timecreated' => $now,
                'timemodified' => $now,
            ]);
            $transaction = $DB->start_delegated_transaction();
            try {
                $item->id = $DB->insert_record('lumina_items', $item);
                $media->store($gallery->context(), (int) $item->id);
                $transaction->allow_commit();
            } catch (\Throwable $e) {
                $transaction->rollback($e);
            }
        } finally {
            $lock->release();
        }
        item_created::create_from_item($gallery, $item)->trigger();
        progress::changed($gallery, $gallery->userid);
        ai_tagger::queue($gallery, $item);
        return $item;
    }

    /**
     * Number shown as "Anonymous entry #482". It is random, because numbers in order would show who came first.
     *
     * @param gallery $gallery
     * @return int
     */
    private static function new_blindcode(gallery $gallery): int {
        global $DB;
        $used = $DB->count_records('lumina_items', ['luminaid' => $gallery->id]);
        $max = $used < 400 ? 999 : 99999;
        do {
            $code = random_int(100, $max);
        } while ($DB->record_exists('lumina_items', ['luminaid' => $gallery->id, 'blindcode' => $code]));
        return $code;
    }

    /**
     * Changes the texts of a picture and its partner in a comparison.
     *
     * With moderation, a text changed by its author waits for approval again: else a harmless caption could be approved
     * first and replaced afterwards.
     *
     * @param gallery $gallery
     * @param \stdClass $item Row before the change
     * @param array $data Texts, see clean()
     * @param int $before Id of the picture shown as "before", 0 for none
     * @return \stdClass The new row
     */
    public static function update(gallery $gallery, \stdClass $item, array $data, int $before): \stdClass {
        global $DB;
        $new = self::clean($data);
        $changed = false;
        foreach (['title', 'caption', 'alttext', 'tags'] as $field) {
            $changed = $changed || (string) $item->$field !== $new[$field];
        }
        $new['compareitemid'] = $before && self::may_pair($gallery, $item, $before) ? $before : null;
        $changed = $changed || (int) $item->compareitemid !== (int) $new['compareitemid'];
        $new += ['id' => $item->id, 'suggestion' => null, 'timemodified' => gallery::now()];
        if ($changed && $gallery->settings->requireapproval && !$gallery->access()->moderator) {
            $new['status'] = self::PENDING;
            $new['moderationnote'] = null;
        }
        $DB->update_record('lumina_items', (object) $new);
        $item = $DB->get_record('lumina_items', ['id' => $item->id], '*', MUST_EXIST);
        item_updated::create_from_item($gallery, $item)->trigger();
        progress::changed($gallery, (int) $item->userid);
        return $item;
    }

    /**
     * Whether two pictures can be shown as before and after: same gallery and same author, and no chains.
     *
     * @param gallery $gallery
     * @param \stdClass $item The "after" picture
     * @param int $beforeid
     * @return bool
     */
    public static function may_pair(gallery $gallery, \stdClass $item, int $beforeid): bool {
        return array_key_exists($beforeid, self::pair_candidates($gallery, $item));
    }

    /**
     * Pictures that can stand beside another one as "before".
     *
     * @param gallery $gallery
     * @param \stdClass $item The "after" picture
     * @return array Titles by id
     */
    public static function pair_candidates(gallery $gallery, \stdClass $item): array {
        global $DB;
        // A picture that is itself used as "before" cannot get a partner of its own.
        if ($DB->record_exists('lumina_items', ['compareitemid' => $item->id])) {
            return [];
        }
        $sql = "SELECT i.id, i.title
                  FROM {lumina_items} i
                 WHERE i.luminaid = :gallery AND i.userid = :author AND i.id <> :self AND i.compareitemid IS NULL
                       AND NOT EXISTS (SELECT 1 FROM {lumina_items} o WHERE o.compareitemid = i.id AND o.id <> :self2)
              ORDER BY i.id DESC";
        $params = ['gallery' => $gallery->id, 'author' => $item->userid, 'self' => $item->id, 'self2' => $item->id];
        return $DB->get_records_sql_menu($sql, $params, 0, self::HARD_LIMIT);
    }

    /**
     * Approves or rejects a picture.
     *
     * @param gallery $gallery
     * @param \stdClass $item
     * @param int $status APPROVED or REJECTED
     * @param string $note Reason, shown to the author only
     * @return \stdClass The new row
     */
    public static function moderate(gallery $gallery, \stdClass $item, int $status, string $note = ''): \stdClass {
        global $DB;
        if (!in_array($status, [self::APPROVED, self::REJECTED], true)) {
            throw new \coding_exception('A picture can only be approved or rejected.');
        }
        $note = \core_text::substr(trim(self::utf8($note)), 0, self::MAX_TEXT);
        $item->status = $status;
        $item->moderationnote = $status === self::REJECTED && $note !== '' ? $note : null;
        $item->timemodified = gallery::now();
        $DB->update_record('lumina_items', (object) [
            'id' => $item->id,
            'status' => $item->status,
            'moderationnote' => $item->moderationnote,
            'timemodified' => $item->timemodified,
        ]);
        item_moderated::create_from_item($gallery, $item)->trigger();
        progress::changed($gallery, (int) $item->userid);
        // Reviews of a rejected picture no longer count, so the grades of its reviewers can change too.
        foreach (reactions::reviewers_of((int) $item->id) as $userid) {
            progress::changed($gallery, $userid);
        }
        return $item;
    }

    /**
     * Deletes a picture with its files, notes and reviews.
     *
     * @param gallery $gallery
     * @param \stdClass $item
     */
    public static function delete(gallery $gallery, \stdClass $item): void {
        global $DB;
        $reviewers = reactions::reviewers_of((int) $item->id);
        self::delete_rows($gallery->context(), [(int) $item->id]);
        item_deleted::create_from_item($gallery, $item)->trigger();
        progress::changed($gallery, (int) $item->userid);
        foreach ($reviewers as $userid) {
            progress::changed($gallery, $userid);
        }
    }

    /**
     * Deletes rows and files without events and grades. Course reset and privacy requests use it directly.
     *
     * @param \core\context $context
     * @param int[] $itemids
     */
    public static function delete_rows(\core\context $context, array $itemids): void {
        global $DB;
        $fs = get_file_storage();
        foreach (array_chunk($itemids, 500) as $ids) {
            [$in, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
            $transaction = $DB->start_delegated_transaction();
            $DB->delete_records_select('lumina_hotspots', "itemid $in", $params);
            $DB->delete_records_select('lumina_reactions', "itemid $in", $params);
            $DB->set_field_select('lumina_items', 'compareitemid', null, "compareitemid $in", $params);
            $DB->delete_records_select('lumina_items', "id $in", $params);
            $transaction->allow_commit();
            foreach ($ids as $id) {
                foreach (media::AREAS as $area) {
                    $fs->delete_area_files($context->id, 'mod_lumina', $area, $id);
                }
            }
        }
    }
}
