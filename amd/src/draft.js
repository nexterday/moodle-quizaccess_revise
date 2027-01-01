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

/**
 * Keeps a sentence that was typed but not sent yet, for example when the login has ended or the network is gone.
 *
 * @module     quizaccess_revise/draft
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const PREFIX = 'quizaccess_revise-';

/**
 * Brings the sentence back and keeps every change.
 *
 * It stays in this window of this browser. The key holds the person and the stop, so a shared computer shows nobody the
 * words of somebody else.
 */
export const init = () => {
    const field = document.querySelector('[data-revise-draft]');
    const key = field ? field.dataset.reviseDraft : '';
    try {
        // Sentences of stops that are done are not needed any more.
        Object.keys(window.sessionStorage)
            .filter((name) => name.startsWith(PREFIX) && name !== key)
            .forEach((name) => window.sessionStorage.removeItem(name));
        if (!field) {
            return;
        }
        if (field.value === '') {
            field.value = window.sessionStorage.getItem(key) || '';
        }
        field.addEventListener('input', () => window.sessionStorage.setItem(key, field.value));
    } catch (e) {
        // A browser without storage only loses this extra, so nobody has to hear of it.
        return;
    }
};
