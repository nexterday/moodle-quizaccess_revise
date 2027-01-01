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

namespace quizaccess_revise\local;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/filelib.php');

/**
 * Shows material beside the path, so that nobody gets lost in the course: pages, chapters, entries and films.
 *
 * Everything else opens on its own page. The views count for the log and the completion of Moodle as if the activity had been
 * opened the usual way.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class reader {
    /**
     * The content to show beside the path.
     *
     * @param material $material material the signed-in person can open
     * @param \cm_info $cm its activity
     * @return string|null HTML, or nothing when it needs a page of its own
     */
    public static function content(material $material, \cm_info $cm): ?string {
        return match (true) {
            $cm->modname === 'page' => self::page($cm),
            $cm->modname === 'book' && $material->part > 0 => self::chapter($cm, $material->part),
            $cm->modname === 'glossary' && $material->part > 0 => self::entry($cm, $material->part),
            $cm->modname === 'url' => self::address($cm, $material->start),
            $cm->modname === 'resource' => self::file($cm, $material->start),
            default => null,
        };
    }

    /**
     * A page.
     *
     * @param \cm_info $cm the activity
     * @return string|null
     */
    private static function page(\cm_info $cm): ?string {
        global $CFG, $DB;
        if (!has_capability('mod/page:view', $cm->context)) {
            return null;
        }
        require_once($CFG->dirroot . '/mod/page/lib.php');
        $page = $DB->get_record('page', ['id' => $cm->instance], '*', MUST_EXIST);
        page_view($page, $cm->get_course(), $cm, $cm->context);
        $files = ['mod_page', 'content', (int) $page->revision];
        return self::text($page->content, (int) $page->contentformat, $cm, $files, ['noclean' => true]);
    }

    /**
     * One chapter of a book.
     *
     * @param \cm_info $cm the activity
     * @param int $chapterid the chapter
     * @return string|null
     */
    private static function chapter(\cm_info $cm, int $chapterid): ?string {
        global $CFG, $DB;
        if (!has_capability('mod/book:read', $cm->context)) {
            return null;
        }
        require_once($CFG->dirroot . '/mod/book/lib.php');
        $book = $DB->get_record('book', ['id' => $cm->instance], '*', MUST_EXIST);
        $chapter = $DB->get_record('book_chapters', ['id' => $chapterid, 'bookid' => $book->id], '*', MUST_EXIST);
        $last = $DB->get_field('book_chapters', 'MAX(pagenum)', ['bookid' => $book->id, 'hidden' => 0]);
        book_view($book, $chapter, (int) $chapter->pagenum === (int) $last, $cm->get_course(), $cm, $cm->context);
        $files = ['mod_book', 'chapter', $chapterid];
        return self::text($chapter->content, (int) $chapter->contentformat, $cm, $files, ['noclean' => true]);
    }

    /**
     * One entry of a glossary.
     *
     * @param \cm_info $cm the activity
     * @param int $entryid the entry
     * @return string|null
     */
    private static function entry(\cm_info $cm, int $entryid): ?string {
        global $CFG, $DB;
        if (!has_capability('mod/glossary:view', $cm->context)) {
            return null;
        }
        require_once($CFG->dirroot . '/mod/glossary/lib.php');
        $entry = $DB->get_record('glossary_entries', ['id' => $entryid, 'glossaryid' => $cm->instance], '*', MUST_EXIST);
        glossary_entry_view($entry, $cm->context);
        // Students write entries too, so the text is cleaned unless Moodle has marked it as trusted.
        $files = ['mod_glossary', 'entry', $entryid];
        $options = ['trusted' => $entry->definitiontrust];
        return self::text($entry->definition, (int) $entry->definitionformat, $cm, $files, $options);
    }

    /**
     * A film behind an address, if Moodle has a player for it.
     *
     * @param \cm_info $cm the activity
     * @param int $start seconds
     * @return string|null
     */
    private static function address(\cm_info $cm, int $start): ?string {
        global $CFG, $DB;
        if (!has_capability('mod/url:view', $cm->context)) {
            return null;
        }
        require_once($CFG->dirroot . '/mod/url/lib.php');
        require_once($CFG->dirroot . '/mod/url/locallib.php');
        $url = $DB->get_record('url', ['id' => $cm->instance], '*', MUST_EXIST);
        $address = html_entity_decode(url_get_full_url($url, $cm, $cm->get_course()), ENT_QUOTES);
        if (!preg_match('~^https?://~i', $address)) {
            return null;
        }
        $player = self::player(new \moodle_url($address), $cm, $start);
        if ($player !== null) {
            url_view($url, $cm->get_course(), $cm, $cm->context);
        }
        return $player;
    }

    /**
     * A film or sound that was uploaded as a file.
     *
     * @param \cm_info $cm the activity
     * @param int $start seconds
     * @return string|null
     */
    private static function file(\cm_info $cm, int $start): ?string {
        global $CFG, $DB;
        if (!has_capability('mod/resource:view', $cm->context)) {
            return null;
        }
        $order = 'sortorder DESC, id ASC';
        $files = get_file_storage()->get_area_files($cm->context->id, 'mod_resource', 'content', 0, $order, false);
        $file = reset($files);
        if (!$file || !preg_match('~^(video|audio)/~', (string) $file->get_mimetype())) {
            return null;
        }
        require_once($CFG->dirroot . '/mod/resource/lib.php');
        $resource = $DB->get_record('resource', ['id' => $cm->instance], '*', MUST_EXIST);
        $address = \moodle_url::make_pluginfile_url(
            $cm->context->id,
            'mod_resource',
            'content',
            (int) $resource->revision,
            $file->get_filepath(),
            $file->get_filename(),
        );
        $player = self::player($address, $cm, $start);
        if ($player !== null) {
            resource_view($resource, $cm->get_course(), $cm, $cm->context);
        }
        return $player;
    }

    /**
     * A player that starts at the right moment.
     *
     * @param \moodle_url $address the film
     * @param \cm_info $cm the activity
     * @param int $start seconds
     * @return string|null nothing when Moodle has no player for it
     */
    private static function player(\moodle_url $address, \cm_info $cm, int $start): ?string {
        global $PAGE;
        $manager = \core_media_manager::instance($PAGE);
        $options = [\core_media_manager::OPTION_TRUSTED => true, \core_media_manager::OPTION_BLOCK => true];
        if (!$manager->can_embed_url($address, $options)) {
            return null;
        }
        if ($start) {
            // YouTube reads the parameter, and a browser that plays a file itself reads the part behind "#".
            if (preg_match('~(^|\.)(youtube\.com|youtu\.be|youtube-nocookie\.com)$~i', $address->get_host())) {
                $address->param('t', $start);
            } else {
                $address->set_anchor('t=' . $start);
            }
        }
        return $manager->embed_url($address, $cm->get_formatted_name(['escape' => false]), 0, 0, $options);
    }

    /**
     * Text of an activity with its files.
     *
     * @param string $text the text
     * @param int $format its format
     * @param \cm_info $cm the activity
     * @param array $files component, area and item of the files
     * @param array $options more options of format_text()
     * @return string
     */
    private static function text(string $text, int $format, \cm_info $cm, array $files, array $options): string {
        $text = file_rewrite_pluginfile_urls($text, 'pluginfile.php', $cm->context->id, ...$files);
        return format_text($text, $format, $options + ['overflowdiv' => true, 'context' => $cm->context]);
    }
}
