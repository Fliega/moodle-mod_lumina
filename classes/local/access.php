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
 * Decides which pictures and notes a person sees, and what they may do with them.
 *
 * Every list, count, file, web service and embed asks this class, so a rule changed here holds everywhere.
 *
 * Separate groups: a person without the right to access all groups sees the pictures of members of the own groups, and
 * nobody else's when they are in no group. Pictures of teachers carry the mark "foreveryone", set when they are added.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class access {
    /** @var int[]|null Ids of the own groups, null if groups do not limit this person */
    private ?array $groups;

    /** @var bool Whether the person moderates here */
    public readonly bool $moderator;

    /**
     * Rules for the person of a gallery.
     *
     * @param gallery $gallery
     */
    public function __construct(
        /** @var gallery The gallery */
        private readonly gallery $gallery,
    ) {
        $this->moderator = $gallery->can('moderate');
        $this->groups = $this->own_groups();
    }

    /**
     * The groups this person is limited to.
     *
     * @return int[]|null Null without a limit, an empty list for a person in no group
     */
    private function own_groups(): ?array {
        $cm = $this->gallery->cm;
        // The core function can return a string, so the comparison needs the cast.
        if ((int) groups_get_activity_groupmode($cm) !== SEPARATEGROUPS) {
            return null;
        }
        if (has_capability('moodle/site:accessallgroups', $this->gallery->context(), $this->gallery->userid)) {
            return null;
        }
        if ($this->gallery->userid <= 0) {
            return [];
        }
        $groups = groups_get_all_groups($cm->course, $this->gallery->userid, $cm->groupingid, 'g.id', false, true);
        return array_map('intval', array_keys($groups));
    }

    /**
     * Whether groups limit what this person sees.
     *
     * @return bool
     */
    public function is_limited_to_groups(): bool {
        return $this->groups !== null;
    }

    /**
     * Condition for the pictures this person sees.
     *
     * @param string $alias Alias of the table lumina_items
     * @return array SQL and parameters
     */
    public function items_sql(string $alias = 'i'): array {
        $where = ["$alias.luminaid = :accgallery"];
        $params = ['accgallery' => $this->gallery->id];
        if (!$this->moderator) {
            $where[] = "($alias.status = :accstatus OR $alias.userid = :accown)";
            $params += ['accstatus' => items::APPROVED, 'accown' => $this->gallery->userid];
        }
        if ($this->groups !== null) {
            [$sql, $more] = $this->members_sql("$alias.userid", 'accitem');
            $where[] = "($alias.foreveryone = 1 OR $sql)";
            $params += $more;
        }
        return [implode(' AND ', $where), $params];
    }

    /**
     * Condition for the notes this person sees. A picture of a teacher is open to all groups, the notes on it are not.
     *
     * An answer is only seen together with the note it belongs to. Else the answer of a teacher to another group would
     * still be counted, and could be answered by its id.
     *
     * @param string $alias Alias of the table lumina_hotspots
     * @return array SQL and parameters
     */
    public function hotspots_sql(string $alias = 'h'): array {
        if ($this->groups === null) {
            return ['1 = 1', []];
        }
        [$sql, $params] = $this->members_sql("$alias.userid", 'accnote');
        [$first, $more] = $this->members_sql('accfirst.userid', 'accfirst');
        $parent = "$alias.parentid IS NULL OR EXISTS (
            SELECT 1 FROM {lumina_hotspots} accfirst
             WHERE accfirst.id = $alias.parentid AND (accfirst.isinstructorpin = 1 OR $first))";
        return ["(($alias.isinstructorpin = 1 OR $sql) AND ($parent))", $params + $more];
    }

    /**
     * Condition "is this person, or shares a group with them".
     *
     * @param string $field Column with the user id
     * @param string $prefix Prefix of the parameters
     * @return array SQL and parameters
     */
    private function members_sql(string $field, string $prefix): array {
        global $DB;
        $params = [$prefix . 'me' => $this->gallery->userid];
        if (!$this->groups) {
            // In no group means nobody else, never everybody.
            return ["$field = :{$prefix}me", $params];
        }
        [$in, $more] = $DB->get_in_or_equal($this->groups, SQL_PARAMS_NAMED, $prefix . 'g');
        $sql = "($field = :{$prefix}me OR EXISTS (
            SELECT 1 FROM {groups_members} {$prefix}gm WHERE {$prefix}gm.userid = $field AND {$prefix}gm.groupid $in))";
        return [$sql, $params + $more];
    }

    /**
     * Reads a picture this person may see.
     *
     * @param int $itemid
     * @return \stdClass|null
     */
    public function find_item(int $itemid): ?\stdClass {
        global $DB;
        [$where, $params] = $this->items_sql();
        $sql = "SELECT i.* FROM {lumina_items} i WHERE i.id = :itemid AND $where";
        return $DB->get_record_sql($sql, $params + ['itemid' => $itemid]) ?: null;
    }

    /**
     * Reads a picture this person may see, or stops.
     *
     * @param int $itemid
     * @return \stdClass
     */
    public function require_item(int $itemid): \stdClass {
        return $this->find_item($itemid) ?? throw new \moodle_exception('error_noitem', 'mod_lumina');
    }

    /**
     * Whether a picture belongs to this person.
     *
     * @param \stdClass $item
     * @return bool
     */
    public function is_own(\stdClass $item): bool {
        return $this->gallery->userid > 0 && (int) $item->userid === $this->gallery->userid;
    }

    /**
     * Whether this person may change or delete a picture. Authors need the right to upload still.
     *
     * @param \stdClass $item
     * @return bool
     */
    public function can_edit(\stdClass $item): bool {
        return $this->moderator || ($this->is_own($item) && $this->gallery->can_take_part('upload'));
    }

    /**
     * Whether this person may like a picture and pin notes to it. The author may answer notes on the own picture.
     *
     * @param \stdClass $item
     * @return bool
     */
    public function can_respond(\stdClass $item): bool {
        return (int) $item->status === items::APPROVED && $this->gallery->can_take_part('critique');
    }

    /**
     * Whether this person may review a picture: not the own one.
     *
     * @param \stdClass $item
     * @return bool
     */
    public function can_review(\stdClass $item): bool {
        return $this->gallery->has_reviews() && !$this->is_own($item) && $this->can_respond($item);
    }
}
