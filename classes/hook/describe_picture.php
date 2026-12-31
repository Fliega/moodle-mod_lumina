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

namespace mod_lumina\hook;

use core\hook\described_hook;

/**
 * Asks other plugins for tags and a description of a new picture.
 *
 * It is dispatched in a background task, so a slow service holds up nobody. The first answer is taken. The author of the
 * picture has to confirm it before anybody else sees it.
 *
 * @package    mod_lumina
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class describe_picture implements described_hook {
    /** @var string|null JSON with "alt" and "tags" */
    private ?string $answer = null;

    /**
     * Describes the picture that needs a description.
     *
     * @param \core\context\module $context
     * @param \stdClass $item Row of the table lumina_items
     * @param \stored_file|null $file The picture, 1600 pixels wide, without hidden data
     */
    public function __construct(
        /** @var \core\context\module Context of the gallery */
        public readonly \core\context\module $context,
        /** @var \stdClass Row of the table lumina_items */
        public readonly \stdClass $item,
        /** @var \stored_file|null The picture */
        public readonly ?\stored_file $file,
    ) {
    }

    /**
     * Gives an answer. If several plugins do, the first one counts.
     *
     * @param string $alt Description for people who cannot see the picture
     * @param string[] $tags
     */
    public function set_answer(string $alt, array $tags = []): void {
        $this->answer ??= json_encode(['alt' => $alt, 'tags' => array_values($tags)], JSON_INVALID_UTF8_SUBSTITUTE) ?: null;
    }

    /**
     * The answer.
     *
     * @return string|null
     */
    public function get_answer(): ?string {
        return $this->answer;
    }

    /**
     * Purpose of the hook.
     *
     * @return string
     */
    public static function get_hook_description(): string {
        return 'Asks other plugins for tags and a description of a new picture in a Lumina gallery.';
    }

    /**
     * Tags of the hook.
     *
     * @return string[]
     */
    public static function get_hook_tags(): array {
        return ['mod_lumina', 'ai'];
    }
}
