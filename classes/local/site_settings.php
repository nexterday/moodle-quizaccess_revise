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
 * What the administrator has set for all quizzes: the starting point, own values, and which of them are fixed.
 *
 * @package    quizaccess_revise
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class site_settings {
    /** @var string[] Values of a quiz an administrator can set, mark as advanced, or fix. */
    public const NAMES = ['gate', 'threshold', 'topicshare', 'maxstops', 'proof', 'opensafter', 'startafter', 'tellstaff'];

    /**
     * The values of the site, as the preset "site".
     *
     * @return array name => value of the right type
     */
    public static function values(): array {
        $config = (array) get_config('quizaccess_revise');
        $workfirst = get_object_vars(settings::from_preset(settings::WORKFIRST));
        // Passed through the same checks as every other source, then the name of the preset is put back.
        $clean = get_object_vars(settings::from_array(array_intersect_key($config, array_flip(self::NAMES)) + $workfirst));
        return ['preset' => settings::SITE] + $clean;
    }

    /**
     * The preset for quizzes where nobody has chosen yet.
     *
     * @return string
     */
    public static function preset(): string {
        $preset = get_config('quizaccess_revise', 'preset');
        return in_array($preset, settings::presets(), true) ? $preset : settings::WORKFIRST;
    }

    /**
     * Whether a setting is fixed for all quizzes.
     *
     * @param string $name its name, one of NAMES or "preset"
     * @return bool
     */
    public static function is_locked(string $name): bool {
        return (bool) get_config('quizaccess_revise', $name . '_locked');
    }

    /**
     * Whether a setting stands below "Show more".
     *
     * @param string $name its name, one of NAMES or "preset"
     * @return bool
     */
    public static function is_advanced(string $name): bool {
        return (bool) get_config('quizaccess_revise', $name . '_adv');
    }

    /**
     * Settings of a quiz with everything that is fixed for the site.
     *
     * @param settings $settings what the quiz has stored
     * @return settings
     */
    public static function apply(settings $settings): settings {
        if (self::is_locked('preset') && $settings->preset !== self::preset()) {
            $settings = settings::from_preset(self::preset())->with([
                'topicsource' => $settings->topicsource,
                'intro' => $settings->intro,
                'hiddenintro' => $settings->hiddenintro,
            ]);
        }
        $locked = array_flip(array_filter(self::NAMES, self::is_locked(...)));
        return $locked ? $settings->with(array_intersect_key(self::values(), $locked)) : $settings;
    }
}
