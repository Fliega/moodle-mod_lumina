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

/**
 * Finds the pictures of a gallery and prepares them for the page, for web services and for the companion plugins.
 *
 * filter_lumina and format_lumina use from_gallery() and page(), so an embed shows a person exactly what the gallery
 * itself would show.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class feed {
    /** @var string All approved pictures */
    public const ALL = 'all';
    /** @var string Own pictures in every state */
    public const MINE = 'mine';
    /** @var string Pictures the person can still review */
    public const TO_REVIEW = 'toreview';
    /** @var string Pictures that wait for approval */
    public const PENDING = 'pending';
    /** @var string Rejected pictures */
    public const REJECTED = 'rejected';

    /** @var string[] Known lists */
    public const FILTERS = [self::ALL, self::MINE, self::TO_REVIEW, self::PENDING, self::REJECTED];
    /** @var string[] Known orders */
    public const SORTS = ['newest', 'oldest', 'likes', 'title'];

    /** @var int Pictures loaded at once */
    public const PAGE_SIZE = 24;
    /** @var int Most pictures loaded at once */
    public const MAX_PAGE = 60;

    /**
     * Prepares the feed.
     *
     * @param gallery $gallery
     */
    public function __construct(
        /** @var gallery The gallery */
        private readonly gallery $gallery,
    ) {
    }

    /**
     * Finds pictures.
     *
     * @param array $options filter, tag, search, sort, groupid, offset and limit; all optional
     * @return array items (see export()), total and hasmore
     */
    public function page(array $options = []): array {
        global $DB;
        $filter = in_array($options['filter'] ?? '', self::FILTERS, true) ? $options['filter'] : self::ALL;
        $limit = min(self::MAX_PAGE, max(1, (int) ($options['limit'] ?? self::PAGE_SIZE)));
        $offset = max(0, (int) ($options['offset'] ?? 0));
        [$where, $params] = $this->where($filter, $options);
        $total = $DB->count_records_sql("SELECT COUNT(i.id) FROM {lumina_items} i WHERE $where", $params);
        $rows = [];
        if ($total > $offset) {
            $likes = "(SELECT COUNT(r.id) FROM {lumina_reactions} r WHERE r.itemid = i.id AND r.reactiontype = :liketype)";
            $reviews = "(SELECT COUNT(c.id) FROM {lumina_reactions} c WHERE c.itemid = i.id AND c.reactiontype = :reviewtype)";
            $sql = "SELECT i.*, $likes AS likes, $reviews AS reviews
                      FROM {lumina_items} i
                     WHERE $where
                  ORDER BY " . $this->order($filter, (string) ($options['sort'] ?? ''));
            $params += ['liketype' => reactions::LIKE, 'reviewtype' => reactions::CRITIQUE];
            $rows = $DB->get_records_sql($sql, $params, $offset, $limit);
        }
        return [
            'items' => $this->export($rows),
            'total' => $total,
            'hasmore' => $offset + count($rows) < $total,
        ];
    }

    /**
     * One picture, prepared like those of a list.
     *
     * @param int $itemid
     * @return array|null Null if the person may not see it
     */
    public function single(int $itemid): ?array {
        global $DB;
        $item = $this->gallery->access()->find_item($itemid);
        if (!$item) {
            return null;
        }
        foreach (['likes' => reactions::LIKE, 'reviews' => reactions::CRITIQUE] as $field => $type) {
            $item->$field = $DB->count_records('lumina_reactions', ['itemid' => $itemid, 'reactiontype' => $type]);
        }
        return $this->export([$item->id => $item])[0];
    }

    /**
     * Condition for a list.
     *
     * @param string $filter
     * @param array $options
     * @return array SQL and parameters
     */
    private function where(string $filter, array $options): array {
        global $DB;
        $access = $this->gallery->access();
        [$sql, $params] = $access->items_sql();
        $where = [$sql];
        $status = [self::PENDING => items::PENDING, self::REJECTED => items::REJECTED][$filter] ?? items::APPROVED;
        if ($filter === self::MINE) {
            $where[] = 'i.userid = :mine';
            $params['mine'] = $this->gallery->userid;
        } else {
            $where[] = 'i.status = :status';
            $params['status'] = $status;
            // The "before" of a pair is shown inside its partner, not a second time beside it.
            $where[] = 'NOT EXISTS (SELECT 1 FROM {lumina_items} pair
                WHERE pair.compareitemid = i.id AND pair.status = :pairstatus)';
            $params['pairstatus'] = items::APPROVED;
        }
        if ($filter === self::TO_REVIEW) {
            $where[] = 'i.userid <> :notmine AND NOT EXISTS (SELECT 1 FROM {lumina_reactions} done
                WHERE done.itemid = i.id AND done.userid = :reviewer AND done.reactiontype = :donetype)';
            $params += [
                'notmine' => $this->gallery->userid,
                'reviewer' => $this->gallery->userid,
                'donetype' => reactions::CRITIQUE,
            ];
        }
        $tag = items::pack_tags((string) ($options['tag'] ?? ''));
        if ($tag !== '') {
            $where[] = $DB->sql_like('i.tags', ':tag');
            $params['tag'] = '%' . $DB->sql_like_escape($tag) . '%';
        }
        $search = trim(\core_text::substr((string) ($options['search'] ?? ''), 0, 100));
        if ($search !== '') {
            $parts = [];
            foreach (['title', 'caption', 'tags'] as $field) {
                $parts[] = $DB->sql_like("i.$field", ":search$field", false, false);
                $params["search$field"] = '%' . $DB->sql_like_escape($search) . '%';
            }
            $where[] = '(' . implode(' OR ', $parts) . ')';
        }
        $groupid = (int) ($options['groupid'] ?? 0);
        // Choosing a group would narrow down who an anonymous entry belongs to. Own pictures are listed in any case.
        if ($groupid && $filter !== self::MINE && !$this->gallery->hides_names() && $this->may_choose_group($groupid)) {
            // With separate groups a learner always has a group chosen. Pictures of teachers must not get lost by that.
            $where[] = ($access->is_limited_to_groups() ? '(i.foreveryone = 1 OR ' : '(') .
                'EXISTS (SELECT 1 FROM {groups_members} chosen WHERE chosen.userid = i.userid AND chosen.groupid = :chosen))';
            $params['chosen'] = $groupid;
        }
        return [implode(' AND ', $where), $params];
    }

    /**
     * Whether this person may list the pictures of one group: only the groups that the menu of the gallery offers.
     *
     * The core function groups_group_visible() accepts every id as long as groups are not separate, also those of groups
     * with hidden members. The list would then tell who is in such a group.
     *
     * @param int $groupid
     * @return bool
     */
    private function may_choose_group(int $groupid): bool {
        $cm = $this->gallery->cm;
        return (int) groups_get_activity_groupmode($cm) !== NOGROUPS
            && array_key_exists($groupid, groups_get_activity_allowed_groups($cm, $this->gallery->userid));
    }

    /**
     * Order of a list. It always ends with a unique column, so pages neither repeat nor miss a picture.
     *
     * @param string $filter
     * @param string $sort
     * @return string
     */
    private function order(string $filter, string $sort): string {
        if ($filter === self::TO_REVIEW) {
            // Pictures with the fewest reviews come first, so that everybody receives some.
            return 'reviews ASC, i.blindcode ASC, i.id ASC';
        }
        if ($this->gallery->hides_names() && $filter !== self::MINE && $sort !== 'likes' && $sort !== 'title') {
            // The order of arrival could give an author away.
            return 'i.blindcode ASC, i.id ASC';
        }
        return match ($sort) {
            'oldest' => 'i.sortorder ASC, i.id ASC',
            'likes' => 'likes DESC, i.id DESC',
            'title' => 'i.title ASC, i.id ASC',
            default => 'i.sortorder DESC, i.id DESC',
        };
    }

    /**
     * Tags used in the gallery, the most frequent first.
     *
     * @param int $limit
     * @return array Each with tag and count
     */
    public function tags(int $limit = 12): array {
        global $DB;
        [$where, $params] = $this->where(self::ALL, []);
        $count = [];
        $rows = $DB->get_recordset_sql("SELECT i.id, i.tags FROM {lumina_items} i WHERE $where AND i.tags <> ''", $params);
        foreach ($rows as $row) {
            foreach (items::unpack_tags($row->tags) as $tag) {
                $count[$tag] = ($count[$tag] ?? 0) + 1;
            }
        }
        $rows->close();
        ksort($count, SORT_STRING);
        arsort($count);
        $result = [];
        foreach (array_slice($count, 0, $limit, true) as $tag => $number) {
            $result[] = ['tag' => (string) $tag, 'count' => $number];
        }
        return $result;
    }

    /**
     * Number of pictures in a list.
     *
     * @param string $filter
     * @return int
     */
    public function count(string $filter): int {
        global $DB;
        [$where, $params] = $this->where($filter, []);
        return $DB->count_records_sql("SELECT COUNT(i.id) FROM {lumina_items} i WHERE $where", $params);
    }

    /**
     * Prepares rows for templates and web services. The texts are plain and have to be escaped.
     *
     * @param \stdClass[] $rows Rows of lumina_items with likes and reviews, by id
     * @return array
     */
    private function export(array $rows): array {
        if (!$rows) {
            return [];
        }
        $ids = array_keys($rows);
        $people = new people($this->gallery, array_column($rows, 'userid'));
        $own = $this->own_reactions($ids);
        $notes = $this->count_notes($ids);
        $pairs = $this->pairs($rows);
        $urls = new urls($this->gallery->context(), array_merge($ids, array_keys($pairs)));
        $result = [];
        foreach ($rows as $row) {
            $id = (int) $row->id;
            $before = $pairs[(int) $row->compareitemid] ?? null;
            $result[] = $this->export_item($row, $people, $own[$id] ?? [], $notes[$id] ?? 0)
                + $urls->export($id)
                + ['before' => $before ? [
                    'title' => $this->title($before),
                    'alt' => $this->alt($before),
                    'width' => (int) $before->width,
                    'height' => (int) $before->height,
                ] + $urls->export((int) $before->id) : null];
        }
        return $result;
    }

    /**
     * Prepares one row without its files.
     *
     * @param \stdClass $row
     * @param people $people
     * @param \stdClass[] $own Own reactions by type
     * @param int $notes
     * @return array
     */
    private function export_item(\stdClass $row, people $people, array $own, int $notes): array {
        $access = $this->gallery->access();
        $isown = $access->is_own($row);
        $insider = $isown || $access->moderator;
        $status = (int) $row->status;
        $review = $own[reactions::CRITIQUE] ?? null;
        return [
            'id' => (int) $row->id,
            'title' => $this->title($row),
            'caption' => (string) $row->caption,
            'alt' => $this->alt($row),
            'needsalt' => $isown && trim((string) $row->alttext) === '',
            'tags' => items::unpack_tags($row->tags),
            'width' => (int) $row->width,
            'height' => (int) $row->height,
            'author' => $people->export((int) $row->userid, (int) $row->blindcode),
            'own' => $isown,
            'pending' => $status === items::PENDING,
            'rejected' => $status === items::REJECTED,
            'moderationnote' => $insider ? (string) $row->moderationnote : '',
            'likes' => (int) $row->likes,
            'liked' => isset($own[reactions::LIKE]),
            'notes' => $notes,
            // How many reviews a picture has is shown to its author and to teachers, so it cannot steer other reviewers.
            'reviews' => $insider ? (int) $row->reviews : 0,
            'exif' => $this->exif($row),
            'canedit' => $access->can_edit($row),
            'canmoderate' => $access->moderator,
            'canrespond' => $access->can_respond($row),
            'canreview' => $access->can_review($row),
            'canseereviews' => $insider && $this->gallery->has_reviews(),
            'reviewed' => $review !== null,
            'myscore' => $review ? (int) $review->scorevalue : 0,
            'myfeedback' => $review ? (string) $review->feedbacktext : '',
            'suggestion' => $isown ? $this->suggestion($row) : null,
        ];
    }

    /**
     * Title of a picture, with a replacement for an empty one.
     *
     * @param \stdClass $row
     * @return string
     */
    private function title(\stdClass $row): string {
        return (string) $row->title !== '' ? $row->title : get_string('untitled', 'mod_lumina');
    }

    /**
     * Text for people who cannot see the picture. The title stands in for a missing description.
     *
     * @param \stdClass $row
     * @return string
     */
    private function alt(\stdClass $row): string {
        return trim((string) $row->alttext) !== '' ? $row->alttext : $this->title($row);
    }

    /**
     * Camera settings with their names.
     *
     * @param \stdClass $row
     * @return array Each with label and value
     */
    private function exif(\stdClass $row): array {
        if (!$this->gallery->settings->enableexif || !$row->exifjson) {
            return [];
        }
        // A blind exhibition hides the camera too: the only owner of an unusual one is easy to recognise.
        if ($this->gallery->hides_names() && !$this->gallery->access()->is_own($row)) {
            return [];
        }
        $result = [];
        foreach (exif_parser::clean(json_decode($row->exifjson, true)) as $field => $value) {
            $result[] = ['label' => get_string("exif_$field", 'mod_lumina'), 'value' => $value];
        }
        return $result;
    }

    /**
     * Suggestion for the author.
     *
     * @param \stdClass $row
     * @return array|null alt and tags as text
     */
    private function suggestion(\stdClass $row): ?array {
        $data = $row->suggestion ? json_decode($row->suggestion, true) : null;
        if (!is_array($data)) {
            return null;
        }
        return [
            'alt' => (string) ($data['alt'] ?? ''),
            'tags' => implode(', ', array_filter((array) ($data['tags'] ?? []), 'is_string')),
        ];
    }

    /**
     * Own likes and reviews of the listed pictures.
     *
     * @param int[] $ids
     * @return array Rows by picture and type
     */
    private function own_reactions(array $ids): array {
        global $DB;
        [$in, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $params['me'] = $this->gallery->userid;
        $result = [];
        foreach ($DB->get_records_select('lumina_reactions', "itemid $in AND userid = :me", $params) as $row) {
            $result[(int) $row->itemid][$row->reactiontype] = $row;
        }
        return $result;
    }

    /**
     * Number of notes this person sees on the listed pictures.
     *
     * @param int[] $ids
     * @return int[] By picture
     */
    private function count_notes(array $ids): array {
        global $DB;
        [$in, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        [$where, $more] = $this->gallery->access()->hotspots_sql();
        $sql = "SELECT h.itemid, COUNT(h.id) FROM {lumina_hotspots} h WHERE h.itemid $in AND $where GROUP BY h.itemid";
        return array_map('intval', $DB->get_records_sql_menu($sql, $params + $more));
    }

    /**
     * The "before" pictures of the listed ones, as far as this person sees them.
     *
     * @param \stdClass[] $rows
     * @return \stdClass[] By id
     */
    private function pairs(array $rows): array {
        global $DB;
        $ids = array_filter(array_map(static fn(\stdClass $row): int => (int) $row->compareitemid, $rows));
        if (!$ids) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        [$where, $more] = $this->gallery->access()->items_sql();
        return $DB->get_records_sql("SELECT i.* FROM {lumina_items} i WHERE i.id $in AND $where", $params + $more);
    }
}
