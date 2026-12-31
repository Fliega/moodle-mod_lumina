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
 * One gallery activity with the person who looks at it.
 *
 * Pages, web services, tasks and the companion plugins start here. The class answers what the settings mean at this
 * moment (is the exhibition still blind, are reviews part of it). Who sees which picture is decided in access.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class gallery {
    /** @var string Pictures, likes and notes */
    public const MODE_STANDARD = 'standard';
    /** @var string Learners also review each other */
    public const MODE_CRITIQUE = 'critique';
    /** @var string Reviews, with the names of authors hidden */
    public const MODE_BLIND = 'blind';

    /** @var string Full marks for everybody who has uploaded and reviewed enough */
    public const GRADING_PARTICIPATION = 'participation';
    /** @var string Average of the stars received */
    public const GRADING_PEER = 'peer';

    /** @var int Id */
    public readonly int $id;

    /** @var access|null Rules for this person */
    private ?access $access = null;

    /**
     * Use the from_* functions instead.
     *
     * @param \stdClass $settings Row of the table lumina
     * @param \cm_info $cm
     * @param int $userid The person the gallery is shown to
     */
    private function __construct(
        /** @var \stdClass Row of the table lumina */
        public readonly \stdClass $settings,
        /** @var \cm_info Course module, seen by this person */
        public readonly \cm_info $cm,
        /** @var int The person the gallery is shown to */
        public readonly int $userid,
    ) {
        $this->id = (int) $settings->id;
    }

    /**
     * Gallery of a course module.
     *
     * @param int $cmid
     * @param int|null $userid Null for the current user
     * @return self
     */
    public static function from_cmid(int $cmid, ?int $userid = null): self {
        global $DB, $USER;
        $userid ??= (int) $USER->id;
        [$course, $record] = get_course_and_cm_from_cmid($cmid, 'lumina', 0, $userid);
        $settings = $DB->get_record('lumina', ['id' => $record->instance], '*', MUST_EXIST);
        return new self($settings, $record, $userid);
    }

    /**
     * Gallery with an id.
     *
     * @param int $id
     * @param int|null $userid Null for the current user
     * @return self
     */
    public static function from_id(int $id, ?int $userid = null): self {
        global $DB, $USER;
        $userid ??= (int) $USER->id;
        $settings = $DB->get_record('lumina', ['id' => $id], '*', MUST_EXIST);
        [$course, $cm] = get_course_and_cm_from_instance($id, 'lumina', (int) $settings->course, $userid);
        return new self($settings, $cm, $userid);
    }

    /**
     * Context of the activity.
     *
     * @return \core\context\module
     */
    public function context(): \core\context\module {
        return \core\context\module::instance((int) $this->cm->id);
    }

    /**
     * Whether the person holds a capability of the plugin.
     *
     * @param string $capability Name without the plugin, for example "upload"
     * @return bool
     */
    public function can(string $capability): bool {
        return has_capability('mod/lumina:' . $capability, $this->context(), $this->userid);
    }

    /**
     * Whether the person can add something of their own. Guests hold no account that a picture could belong to.
     *
     * @param string $capability "upload" or "critique"
     * @return bool
     */
    public function can_take_part(string $capability): bool {
        return $this->userid > 0 && !isguestuser($this->userid) && $this->can($capability);
    }

    /**
     * Rules for this person.
     *
     * @return access
     */
    public function access(): access {
        return $this->access ??= new access($this);
    }

    /**
     * Whether learners review each other here.
     *
     * @return bool
     */
    public function has_reviews(): bool {
        return in_array($this->settings->mode, [self::MODE_CRITIQUE, self::MODE_BLIND], true);
    }

    /**
     * Whether names are hidden at this moment. Without a date they stay hidden until the mode is changed.
     *
     * @return bool
     */
    public function is_blind(): bool {
        if ($this->settings->mode !== self::MODE_BLIND) {
            return false;
        }
        $until = (int) $this->settings->blinduntil;
        return $until === 0 || self::now() < $until;
    }

    /**
     * Whether names are hidden from this person.
     *
     * @return bool
     */
    public function hides_names(): bool {
        return $this->is_blind() && !$this->can('moderate');
    }

    /**
     * Number of reviews a learner has to write.
     *
     * @return int
     */
    public function quota(): int {
        return $this->has_reviews() ? max(0, (int) $this->settings->critiquequota) : 0;
    }

    /**
     * The present time. Tests can freeze it.
     *
     * @return int
     */
    public static function now(): int {
        return \core\di::get(\core\clock::class)->time();
    }
}
