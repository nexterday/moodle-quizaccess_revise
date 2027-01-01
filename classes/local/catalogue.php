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

/**
 * The activities of a course as material, seen by one person.
 *
 * Moodle decides whether that person may open an activity. Chapters of a book and entries of a glossary can be hidden on
 * their own, which is checked here on top of it.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class catalogue {
    /** @var string The person can open it. */
    public const OPEN = 'open';

    /** @var string It exists, but the person cannot open it now. */
    public const CLOSED = 'closed';

    /** @var string It was deleted or never came along with a copy. */
    public const MISSING = 'missing';

    /** @var int Entries of one glossary in the list to choose from. */
    private const MAX_ENTRIES = 500;

    /** @var array module name => list of parts by activity, read once */
    private array $parts = [];

    /**
     * The catalogue for one person.
     *
     * @param \course_modinfo $modinfo activities of the course as this person sees them
     * @param int $quizcmid the quiz itself, which is never its own material
     */
    public function __construct(
        /** @var \course_modinfo activities of the course as this person sees them */
        private readonly \course_modinfo $modinfo,
        /** @var int the quiz itself, which is never its own material */
        private readonly int $quizcmid,
    ) {
    }

    /**
     * Everything that can be chosen, grouped by section.
     *
     * @return array name of the section => [value => name], both as plain text
     */
    public function options(): array {
        $options = [];
        foreach ($this->modinfo->get_cms() as $cm) {
            if (!$this->is_choosable($cm)) {
                continue;
            }
            $section = $this->plain(get_section_name($cm->course, $cm->get_section_info()), $cm);
            $title = $this->activity_title($cm);
            $options[$section][$cm->id . '-0'] = $title;
            foreach ($this->parts_of($cm) as $id => $part) {
                if (!$part->hidden) {
                    $options[$section][$cm->id . '-' . $id] = $title . ' > ' . $part->name;
                }
            }
        }
        return $options;
    }

    /**
     * Activity and part behind a chosen value, or nothing when this person may not choose it.
     *
     * @param string $value such as "12-0" or "12-345"
     * @return int[]|null [activity, part]
     */
    public function parse(string $value): ?array {
        if (!preg_match('/^(\d{1,10})-(\d{1,10})$/', $value, $match)) {
            return null;
        }
        [$cmid, $part] = [(int) $match[1], (int) $match[2]];
        $cm = $this->modinfo->cms[$cmid] ?? null;
        if (!$cm || !$this->is_choosable($cm) || $this->state($cmid, $part) !== self::OPEN) {
            return null;
        }
        return [$cmid, $part];
    }

    /**
     * Whether this person can open the material now.
     *
     * @param int $cmid the activity
     * @param int $part chapter or entry, or 0
     * @return string one of the constants
     */
    public function state(int $cmid, int $part): string {
        $cm = $this->modinfo->cms[$cmid] ?? null;
        // The form offers no activity without a page and not the quiz itself, but a changed backup can name them.
        if (!$cm || $cm->deletioninprogress || !$cm->url || (int) $cm->id === $this->quizcmid) {
            return self::MISSING;
        }
        $chosen = $part ? $this->parts_of($cm)[$part] ?? null : null;
        if ($part && !$chosen) {
            return self::MISSING;
        }
        return $cm->uservisible && !($chosen->hidden ?? false) ? self::OPEN : self::CLOSED;
    }

    /**
     * Title, kind and address of material that exists.
     *
     * @param int $cmid the activity
     * @param int $part chapter or entry, or 0
     * @return \stdClass|null title as plain text, kind and url
     */
    public function describe(int $cmid, int $part): ?\stdClass {
        if ($this->state($cmid, $part) === self::MISSING) {
            return null;
        }
        $cm = $this->modinfo->get_cm($cmid);
        $url = match (true) {
            $part && $cm->modname === 'book' => new \moodle_url('/mod/book/view.php', ['id' => $cmid, 'chapterid' => $part]),
            $part && $cm->modname === 'glossary' => new \moodle_url('/mod/glossary/showentry.php', ['eid' => $part]),
            default => $cm->url,
        };
        return (object) [
            'title' => $this->title($cmid, $part),
            'kind' => $cm->get_module_type_name()->out(),
            'url' => $url,
        ];
    }

    /**
     * Title of an activity with its chapter or entry, plain text.
     *
     * @param int $cmid the activity
     * @param int $part chapter or entry, or 0
     * @return string
     */
    public function title(int $cmid, int $part): string {
        $cm = $this->modinfo->get_cm($cmid);
        $chapter = $part ? $this->parts_of($cm)[$part]->name ?? '' : '';
        return $this->activity_title($cm) . ($chapter === '' ? '' : ' > ' . $chapter);
    }

    /**
     * What keeps people from opening it, in the eyes of somebody who sees everything: hidden, or only for some.
     *
     * @param int $cmid the activity
     * @param int $part chapter or entry, or 0
     * @return string "hidden", "restricted" or ""
     */
    public function limits(int $cmid, int $part): string {
        $cm = $this->modinfo->get_cm($cmid);
        $section = $cm->get_section_info();
        if (!$cm->visible || !$section->visible || ($part && $this->parts_of($cm)[$part]->hidden)) {
            return 'hidden';
        }
        return $cm->availability || $section->availability ? 'restricted' : '';
    }

    /**
     * Whether an activity has a page of its own that this person can open.
     *
     * @param \cm_info $cm the activity
     * @return bool
     */
    private function is_choosable(\cm_info $cm): bool {
        return (int) $cm->id !== $this->quizcmid && $cm->url && $cm->uservisible && !$cm->deletioninprogress;
    }

    /**
     * Name of an activity as plain text.
     *
     * @param \cm_info $cm the activity
     * @return string
     */
    private function activity_title(\cm_info $cm): string {
        return $cm->get_formatted_name(['escape' => false]);
    }

    /**
     * A name through the filters, not escaped.
     *
     * @param string $text the name
     * @param \cm_info $cm the activity it belongs to
     * @return string
     */
    private function plain(string $text, \cm_info $cm): string {
        return format_string($text, true, ['context' => $cm->context, 'escape' => false]);
    }

    /**
     * Chapters of a book or entries of a glossary.
     *
     * @param \cm_info $cm the activity
     * @return \stdClass[] id => object with name as plain text and hidden
     */
    private function parts_of(\cm_info $cm): array {
        return $this->parts[$cm->id] ??= match ($cm->modname) {
            'book' => $this->chapters($cm),
            'glossary' => $this->entries($cm),
            default => [],
        };
    }

    /**
     * Chapters in the order of the book. What lies below a hidden chapter is hidden too, as the book itself does it.
     *
     * @param \cm_info $cm the book
     * @return \stdClass[]
     */
    private function chapters(\cm_info $cm): array {
        global $DB;
        $chapters = [];
        $parenthidden = false;
        $rows = $DB->get_records('book_chapters', ['bookid' => $cm->instance], 'pagenum', 'id, title, subchapter, hidden');
        foreach ($rows as $row) {
            if (!$row->subchapter) {
                $parenthidden = (bool) $row->hidden;
            }
            $chapters[(int) $row->id] = (object) [
                'name' => $this->plain($row->title, $cm),
                'hidden' => $row->hidden || $parenthidden,
            ];
        }
        return $chapters;
    }

    /**
     * Entries of a glossary by name. Those nobody has approved yet count as hidden.
     *
     * @param \cm_info $cm the glossary
     * @return \stdClass[]
     */
    private function entries(\cm_info $cm): array {
        global $DB;
        $rows = $DB->get_records(
            'glossary_entries',
            ['glossaryid' => $cm->instance],
            'concept, id',
            'id, concept, approved',
            0,
            self::MAX_ENTRIES,
        );
        return array_map(fn($row) => (object) [
            'name' => $this->plain($row->concept, $cm),
            'hidden' => !$row->approved,
        ], $rows);
    }
}
