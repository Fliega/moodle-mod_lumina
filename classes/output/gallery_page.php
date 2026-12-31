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

namespace mod_lumina\output;

use mod_lumina\local\ai_tagger;
use mod_lumina\local\feed;
use mod_lumina\local\gallery;
use mod_lumina\local\items;
use mod_lumina\local\media_processor;
use mod_lumina\local\progress;

/**
 * The page of a gallery. The first pictures are part of the page, the script loads the others.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class gallery_page implements \core\output\renderable, \core\output\templatable {
    /** @var string List shown first */
    private readonly string $filter;

    /**
     * Prepares the page.
     *
     * @param gallery $gallery
     * @param string $filter One of feed::FILTERS
     * @param int $itemid Picture to open at once, 0 for none
     */
    public function __construct(
        /** @var gallery The gallery */
        private readonly gallery $gallery,
        string $filter = feed::ALL,
        /** @var int Picture to open at once */
        private readonly int $itemid = 0,
    ) {
        $allowed = array_column($this->filters(), 'filter');
        $this->filter = in_array($filter, $allowed, true) ? $filter : feed::ALL;
    }

    /**
     * Largest file that can be sent.
     *
     * @param gallery $gallery
     * @return int Bytes
     */
    public static function max_bytes(gallery $gallery): int {
        global $CFG;
        $limit = get_user_max_upload_file_size($gallery->context(), $CFG->maxbytes, get_course($gallery->cm->course)->maxbytes);
        return $limit > 0 ? $limit : get_max_upload_file_size();
    }

    /**
     * Lists this person can choose from.
     *
     * @return array Each with filter and name
     */
    private function filters(): array {
        $filters = [feed::ALL];
        if ($this->gallery->has_reviews() && $this->gallery->can_take_part('critique')) {
            $filters[] = feed::TO_REVIEW;
        }
        if ($this->gallery->can_take_part('upload')) {
            $filters[] = feed::MINE;
        }
        if ($this->gallery->access()->moderator) {
            array_push($filters, feed::PENDING, feed::REJECTED);
        }
        return array_map(static fn(string $filter): array => [
            'filter' => $filter,
            'name' => get_string("filter_$filter", 'mod_lumina'),
        ], $filters);
    }

    /**
     * Data for the template.
     *
     * @param \core\output\renderer_base $output
     * @return array
     */
    public function export_for_template(\core\output\renderer_base $output): array {
        $gallery = $this->gallery;
        $feed = new feed($gallery);
        $group = $gallery->hides_names() ? 0 : (int) groups_get_activity_group($gallery->cm, true);
        $page = $feed->page(['filter' => $this->filter, 'groupid' => $group]);
        $counts = [feed::PENDING => $gallery->access()->moderator ? $feed->count(feed::PENDING) : 0];
        $filters = [];
        foreach ($this->filters() as $filter) {
            $filters[] = $filter + [
                'active' => $filter['filter'] === $this->filter,
                'count' => $counts[$filter['filter']] ?? 0,
                'counted' => $filter['filter'] === feed::PENDING,
            ];
        }
        $upload = $gallery->can_take_part('upload');
        $url = new \core\url('/mod/lumina/view.php', ['id' => $gallery->cm->id]);
        return [
            'uniqid' => \core\output\html_writer::random_id('lumina'),
            'cmid' => (int) $gallery->cm->id,
            'items' => $page['items'],
            'itemsjson' => json_encode($page['items'], JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR),
            'total' => $page['total'],
            'hasmore' => $page['hasmore'],
            'filter' => $this->filter,
            'filters' => $filters,
            'hasfilters' => count($filters) > 1,
            'tags' => $feed->tags(),
            'openitem' => $this->open_item($feed, $page['items']),
            'groupid' => $group,
            'groupmenu' => $gallery->hides_names() ? '' : groups_print_activity_menu($gallery->cm, $url, true),
            'ingroup' => !$gallery->access()->is_limited_to_groups() || groups_get_activity_allowed_groups($gallery->cm),
            'blind' => $gallery->is_blind(),
            'blindnote' => $this->blind_note(),
            'sortable' => !$gallery->hides_names(),
            'canupload' => $upload,
            'upload' => $upload ? $this->uploader() : null,
            'progress' => $this->progress(),
            'embedcode' => $this->embed_code(),
        ];
    }

    /**
     * Code that shows these pictures in a text, for people who write texts in the course.
     *
     * @return string Empty if the text filter is not installed or not active here
     */
    private function embed_code(): string {
        global $CFG;
        require_once($CFG->libdir . '/filterlib.php');
        $context = \core\context\course::instance((int) $this->gallery->cm->course);
        $active = isset(filter_get_active_in_context($context)['lumina']);
        if (!$active || !has_capability('moodle/course:manageactivities', $context)) {
            return '';
        }
        return '[lumina activity="' . $this->gallery->cm->id . '" layout="masonry" limit="12"]';
    }

    /**
     * The picture that a link points to, as JSON, if the person may see it.
     *
     * @param feed $feed
     * @param array $items Pictures already on the page
     * @return string
     */
    private function open_item(feed $feed, array $items): string {
        if (!$this->itemid) {
            return '';
        }
        foreach ($items as $item) {
            if ($item['id'] === $this->itemid) {
                return json_encode($item, JSON_INVALID_UTF8_SUBSTITUTE);
            }
        }
        $item = $feed->single($this->itemid);
        return $item ? json_encode($item, JSON_INVALID_UTF8_SUBSTITUTE) : '';
    }

    /**
     * Sentence about hidden names.
     *
     * @return string
     */
    private function blind_note(): string {
        if (!$this->gallery->is_blind()) {
            return '';
        }
        $until = (int) $this->gallery->settings->blinduntil;
        $key = $this->gallery->access()->moderator ? 'blindnote_teacher' : 'blindnote';
        return $until ? get_string($key . '_until', 'mod_lumina', userdate($until)) : get_string($key, 'mod_lumina');
    }

    /**
     * Data for the upload panel.
     *
     * @return array
     */
    private function uploader(): array {
        $settings = $this->gallery->settings;
        return [
            'placesleft' => items::places_left($this->gallery),
            'limited' => $settings->maxitems > 0 && !$this->gallery->access()->moderator,
            'full' => items::places_left($this->gallery) < 1,
            'maxbytes' => self::max_bytes($this->gallery),
            'maxsize' => display_size(self::max_bytes($this->gallery)),
            'types' => implode(',', media_processor::accepted_types()),
            'maxedge' => media_processor::MAX_EDGE,
            'keepsize' => (bool) $settings->keepsize,
            'stripgps' => (bool) $settings->stripgps,
            'exif' => (bool) $settings->enableexif,
            'approval' => $settings->requireapproval && !$this->gallery->access()->moderator,
            'ai' => ai_tagger::is_enabled($this->gallery),
        ];
    }

    /**
     * Steps of a learner in a gallery with reviews.
     *
     * @return array|null Null where there is nothing to do
     */
    private function progress(): ?array {
        $gallery = $this->gallery;
        if (!$gallery->has_reviews() || $gallery->access()->moderator || !$gallery->can_take_part('critique')) {
            return null;
        }
        $progress = new progress($gallery->settings, $gallery->userid);
        return [
            'uploaded' => $progress->uploads > 0,
            'waiting' => $progress->uploads === 0 && $progress->waiting > 0,
            'reviews' => $progress->reviews,
            'quota' => $progress->quota,
            'hasquota' => $progress->quota > 0,
            'reviewsdone' => $progress->reviews >= $progress->quota,
            'complete' => $progress->is_complete(),
            'graded' => (int) $gallery->settings->grade !== 0,
        ];
    }
}
