// This file is part of the tool_certificate plugin for Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Inserts the variable chosen in "Insert a variable" into the paragraph's text, at the cursor.
 *
 * @module     certificateelement_paragraph/insert_variable
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Puts a variable into a text area, replacing the selection, and leaves the cursor after it.
 *
 * @param {HTMLTextAreaElement} textarea The text area
 * @param {string} variable The variable as the text writes it
 */
const insert = (textarea, variable) => {
    const start = textarea.selectionStart ?? textarea.value.length;
    const end = textarea.selectionEnd ?? start;
    textarea.setRangeText(variable, start, end, 'end');
    textarea.focus();
    // Tells the form its value changed, as typing would.
    textarea.dispatchEvent(new Event('input', {bubbles: true}));
    textarea.dispatchEvent(new Event('change', {bubbles: true}));
};

/** @var {boolean} whether the page listens already */
let listening = false;

/**
 * Listens on the document for a choice in an "Insert a variable" select, once per page.
 *
 * The edit form opens in a modal, possibly several times on a page, and core reloads its markup after a
 * refused submission without loading this module again: one listener on the document serves them all.
 */
export const init = () => {
    if (listening) {
        return;
    }
    listening = true;
    document.addEventListener('change', (event) => {
        const select = event.target;
        if (!(select instanceof HTMLSelectElement) || select.name !== 'insertvariable') {
            return;
        }
        const textarea = select.form ? select.form.querySelector('textarea[name="text"]') : null;
        if (select.value && textarea) {
            insert(textarea, select.value);
        }
        select.value = '';
    });
};
