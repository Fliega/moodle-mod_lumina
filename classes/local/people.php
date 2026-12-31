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
 * Names and pictures of people, or "Anonymous" while an exhibition is blind.
 *
 * All names of a gallery come from here, so a blind exhibition cannot leak one through a forgotten place.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class people {
    /** @var \stdClass[] User records by id */
    private array $users = [];
    /** @var bool Whether names lead to the profile */
    private readonly bool $linked;

    /**
     * Loads the people of a list in one query.
     *
     * @param gallery $gallery
     * @param int[] $userids
     */
    public function __construct(
        /** @var gallery The gallery */
        private readonly gallery $gallery,
        array $userids,
    ) {
        global $DB;
        $userids = array_unique(array_map('intval', $userids));
        if ($userids) {
            $fields = \core_user\fields::for_userpic()->including('deleted')->get_sql('', false, '', '', false)->selects;
            $this->users = $DB->get_records_list('user', 'id', $userids, '', $fields);
        }
        // The profile page checks the access to each person itself. Asking here would cost several queries per picture.
        $context = \core\context\course::instance($gallery->cm->course);
        $this->linked = has_capability('moodle/user:viewdetails', $context, $gallery->userid);
    }

    /**
     * What may be shown of a person.
     *
     * @param int $userid
     * @param int $blindcode Number of the entry if the person is shown as its author, else 0
     * @param bool $teacher Whether the person speaks as a teacher
     * @return array name, initials, picture, profile, anonymous, own. The name is plain text
     */
    public function export(int $userid, int $blindcode = 0, bool $teacher = false): array {
        global $PAGE;
        $own = $userid === $this->gallery->userid && $userid > 0;
        $user = $this->users[$userid] ?? null;
        if (!$own && $this->gallery->hides_names()) {
            $name = match (true) {
                $teacher => get_string('teacher', 'mod_lumina'),
                $blindcode > 0 => get_string('anonymousentry', 'mod_lumina', $blindcode),
                default => get_string('anonymous', 'mod_lumina'),
            };
            return self::plain($name, true, false);
        }
        if (!$user || $user->deleted) {
            return self::plain(get_string('formerparticipant', 'mod_lumina'), true, false);
        }
        $picture = new \core\output\user_picture($user);
        $picture->size = 64;
        $context = $this->gallery->context();
        return [
            'name' => fullname($user, has_capability('moodle/site:viewfullnames', $context, $this->gallery->userid)),
            'picture' => $user->picture ? $picture->get_url($PAGE)->out(false) : '',
            'initials' => \core_user::get_initials($user),
            'profile' => $this->linked ? (new \core\url('/user/view.php', [
                'id' => $userid,
                'course' => $this->gallery->cm->course,
            ]))->out(false) : '',
            'anonymous' => false,
            'own' => $own,
        ];
    }

    /**
     * A person without details.
     *
     * @param string $name
     * @param bool $anonymous
     * @param bool $own
     * @return array
     */
    private static function plain(string $name, bool $anonymous, bool $own): array {
        return ['name' => $name, 'picture' => '', 'initials' => '', 'profile' => '', 'anonymous' => $anonymous, 'own' => $own];
    }
}
