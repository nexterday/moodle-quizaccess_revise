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
 * Settings of one quiz.
 *
 * Stored as one JSON text with a version number, because nothing searches for single values. Everything that comes in, from
 * the form, a preset or a backup file, goes through the same cleaning, so the rest of the plugin can trust the types and
 * the limits.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class settings {
    /** @var int Version of the stored format. */
    public const FORMAT = 1;

    /** @var int A path never has more stops than this. */
    public const MAX_STOPS = 5;

    /** @var string Everyday practice. */
    public const GENTLE = 'gentle';

    /** @var string Practice before an exam. */
    public const WORKFIRST = 'workfirst';

    /** @var string Basics that everybody has to know. */
    public const MASTERY = 'mastery';

    /** @var string What the administrator of the site has set. */
    public const SITE = 'site';

    /** @var string[] Values that belong to one quiz and are no part of a preset. */
    public const OF_QUIZ = ['topicsource', 'help'];

    /** @var string A path for everybody below the passing grade. */
    public const FROM_PASS = 'pass';

    /** @var string A path as soon as any mark was lost. */
    public const FROM_LOSS = 'loss';

    /** @var string A topic counts only when too few of its marks were reached. */
    public const FROM_TOPIC = 'topic';

    /** @var int Characters of a text for students. */
    public const MAX_TEXT = 500;

    /** @var string A stop is done when the material was open for some time. */
    public const PROOF_OPENED = 'opened';

    /** @var string A stop is done when Moodle counts the activity as complete. */
    public const PROOF_COMPLETION = 'completion';

    /** @var string A stop is done when its check was answered. */
    public const PROOF_CHECK = 'check';

    /** @var string Topics are the tags of the questions. */
    public const TOPICS_TAG = 'tag';

    /** @var string Topics are the categories of the questions in the question bank. */
    public const TOPICS_CATEGORY = 'category';

    /** @var string The teacher names the topics and chooses their places in the quiz. */
    public const TOPICS_HAND = 'hand';

    /**
     * Private: use one of the named constructors, which clean the values.
     *
     * @param string $preset the preset these values started from
     * @param bool $gate whether the next attempt waits for the path
     * @param string $threshold one of the FROM constants
     * @param int $maxstops number of stops, 1 to MAX_STOPS
     * @param string $proof one of the PROOF constants
     * @param int $opensafter days after which the next attempt opens anyway, 0 for never
     * @param int $startafter number of the attempt after which the first path is made
     * @param int $tellstaff rounds after which staff are told, 0 for never
     * @param string $topicsource one of the TOPICS constants
     * @param int $topicshare percent of the marks of a topic that are enough, for FROM_TOPIC
     * @param int $help activity behind "Ask for help", 0 for none
     * @param string $intro own text above the path
     * @param string $hiddenintro own text above it when right and wrong may not be shown
     */
    private function __construct(
        /** @var string the preset these values started from */
        public readonly string $preset,
        /** @var bool whether the next attempt waits for the path */
        public readonly bool $gate,
        /** @var string one of the FROM constants */
        public readonly string $threshold,
        /** @var int number of stops, 1 to MAX_STOPS */
        public readonly int $maxstops,
        /** @var string one of the PROOF constants */
        public readonly string $proof,
        /** @var int days after which the next attempt opens anyway, 0 for never */
        public readonly int $opensafter,
        /** @var int number of the attempt after which the first path is made */
        public readonly int $startafter,
        /** @var int rounds after which staff are told, 0 for never */
        public readonly int $tellstaff,
        /** @var string one of the TOPICS constants */
        public readonly string $topicsource = self::TOPICS_CATEGORY,
        /** @var int percent of the marks of a topic that are enough, for FROM_TOPIC */
        public readonly int $topicshare = 50,
        /** @var int activity behind "Ask for help", 0 for none */
        public readonly int $help = 0,
        /** @var string own text above the path */
        public readonly string $intro = '',
        /** @var string own text above it when right and wrong may not be shown */
        public readonly string $hiddenintro = '',
    ) {
    }

    /**
     * Names of all presets, the gentlest first.
     *
     * @return string[]
     */
    public static function presets(): array {
        return [self::GENTLE, self::WORKFIRST, self::MASTERY, self::SITE];
    }

    /**
     * Settings of a preset.
     *
     * @param string $name name of the preset; an unknown one gives the gentle one
     * @return self
     */
    public static function from_preset(string $name): self {
        return match ($name) {
            self::WORKFIRST => new self($name, true, self::FROM_PASS, 5, self::PROOF_OPENED, 3, 1, 0),
            self::MASTERY => new self($name, true, self::FROM_PASS, 5, self::PROOF_CHECK, 0, 1, 2),
            self::SITE => new self(...(site_settings::values() + get_object_vars(self::from_preset(self::WORKFIRST)))),
            default => new self(self::GENTLE, false, self::FROM_LOSS, 3, self::PROOF_OPENED, 0, 1, 0),
        };
    }

    /**
     * Settings from values nobody has checked yet. What is missing or out of range takes the value of the preset.
     *
     * @param array $values name of the setting => value
     * @return self
     */
    public static function from_array(array $values): self {
        $preset = $values['preset'] ?? '';
        $base = self::from_preset(is_string($preset) ? $preset : '');
        return new self(
            $base->preset,
            self::whole($values, 'gate', (int) $base->gate, 0, 1) === 1,
            self::choice($values, 'threshold', $base->threshold, self::thresholds()),
            self::whole($values, 'maxstops', $base->maxstops, 1, self::MAX_STOPS),
            self::choice($values, 'proof', $base->proof, self::proofs()),
            self::whole($values, 'opensafter', $base->opensafter, 0, 365),
            self::whole($values, 'startafter', $base->startafter, 1, 10),
            self::whole($values, 'tellstaff', $base->tellstaff, 0, 20),
            self::choice($values, 'topicsource', $base->topicsource, self::topic_sources()),
            self::whole($values, 'topicshare', $base->topicshare, 1, 100),
            self::whole($values, 'help', 0, 0, PHP_INT_MAX),
            self::text($values, 'intro'),
            self::text($values, 'hiddenintro'),
        );
    }

    /**
     * From which result on there is a path.
     *
     * @return string[]
     */
    public static function thresholds(): array {
        return [self::FROM_PASS, self::FROM_LOSS, self::FROM_TOPIC];
    }

    /**
     * How a stop can be done.
     *
     * @return string[]
     */
    public static function proofs(): array {
        return [self::PROOF_OPENED, self::PROOF_COMPLETION, self::PROOF_CHECK];
    }

    /**
     * Whether single values differ from the preset they started from.
     *
     * @return bool
     */
    public function is_changed(): bool {
        $plain = get_object_vars(self::from_preset($this->preset));
        $single = array_flip(self::OF_QUIZ);
        return array_diff_key(get_object_vars($this), $single) != array_diff_key($plain, $single);
    }

    /**
     * Where topics can come from.
     *
     * @return string[]
     */
    public static function topic_sources(): array {
        return [self::TOPICS_CATEGORY, self::TOPICS_TAG, self::TOPICS_HAND];
    }

    /**
     * The values that stay when another preset is chosen.
     *
     * @return array name of the setting => value
     */
    public function of_quiz(): array {
        return array_intersect_key(get_object_vars($this), array_flip(self::OF_QUIZ));
    }

    /**
     * The same settings with some values changed.
     *
     * @param array $changes name of the setting => value
     * @return self
     */
    public function with(array $changes): self {
        return self::from_array($changes + get_object_vars($this));
    }

    /**
     * Settings from the stored text. A text that cannot be read gives the gentle preset: it locks nobody out.
     *
     * @param string|null $json the stored text
     * @return self
     */
    public static function from_json(?string $json): self {
        $values = json_decode((string) $json, true);
        if (!is_array($values) || ($values['format'] ?? 0) !== self::FORMAT) {
            return self::from_preset(self::GENTLE);
        }
        return self::from_array($values);
    }

    /**
     * The text to store.
     *
     * @return string
     */
    public function to_json(): string {
        return json_encode(['format' => self::FORMAT] + get_object_vars($this), JSON_THROW_ON_ERROR);
    }

    /**
     * A whole number within its limits, else the default.
     *
     * @param array $values all values
     * @param string $name the one to read
     * @param int $default used when the value is missing, no number or out of range
     * @param int $min smallest allowed value
     * @param int $max largest allowed value
     * @return int
     */
    private static function whole(array $values, string $name, int $default, int $min, int $max): int {
        $value = $values[$name] ?? $default;
        if (is_bool($value)) {
            $value = (int) $value;
        }
        $checked = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
        return $checked === false ? $default : $checked;
    }

    /**
     * One of several known words, else the default.
     *
     * @param array $values all values
     * @param string $name the one to read
     * @param string $default used when the value is missing or unknown
     * @param string[] $allowed the known words
     * @return string
     */
    private static function choice(array $values, string $name, string $default, array $allowed): string {
        $value = $values[$name] ?? $default;
        return in_array($value, $allowed, true) ? $value : $default;
    }

    /**
     * A text for students, without tags and cut to its limit.
     *
     * @param array $values all values
     * @param string $name the one to read
     * @return string
     */
    private static function text(array $values, string $name): string {
        $value = $values[$name] ?? '';
        return is_string($value) ? trim(\core_text::substr(clean_param($value, PARAM_RAW_TRIMMED), 0, self::MAX_TEXT)) : '';
    }
}
