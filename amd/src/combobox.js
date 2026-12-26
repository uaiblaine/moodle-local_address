// This file is part of Moodle - http://moodle.org/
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
 * A list of suggestions under a text box, after the ARIA pattern of a combobox.
 *
 * The focus stays in the box. The list belongs to whoever creates it: this
 * module draws what it is given and says what was chosen.
 *
 * @module     local_address/combobox
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * The list of one box.
 */
export default class Combobox {
    /**
     * Constructor.
     *
     * @param {Object} parts Elements of the page.
     * @param {HTMLInputElement} parts.input The box.
     * @param {HTMLElement} parts.panel What opens and closes.
     * @param {HTMLElement} parts.list The list in it.
     * @param {HTMLElement} parts.attribution The name of Google Maps in it.
     * @param {HTMLElement} parts.none What says in it that nothing was found.
     * @param {HTMLElement} parts.count Where a screen reader is told how many were found.
     * @param {Function} onChoose Called with the item chosen.
     */
    constructor({input, panel, list, attribution, none, count}, onChoose) {
        this.input = input;
        this.panel = panel;
        this.list = list;
        this.attribution = attribution;
        this.none = none;
        this.count = count;
        this.onChoose = onChoose;
        this.items = [];
        this.active = -1;

        input.addEventListener('keydown', (event) => this.handleKey(event));
        input.addEventListener('blur', () => this.close());
        // The press would take the focus from the box, and the list would close before the click.
        panel.addEventListener('mousedown', (event) => event.preventDefault());
        list.addEventListener('click', (event) => {
            const option = event.target.closest('[role="option"]');
            if (option) {
                this.choose(Number(option.dataset.index));
            }
        });
    }

    /**
     * Whether the list is open.
     *
     * @returns {boolean} True when it is.
     */
    isOpen() {
        return !this.panel.hidden;
    }

    /**
     * Draws a list, and closes it when there is nothing to draw.
     *
     * @param {Object[]} items label, note and whatever onChoose() needs; "action" for a command, "google" for a result of Google's.
     * @param {string} message What a screen reader is told of it.
     * @param {boolean} none Whether to say that nothing was found.
     */
    draw(items, message = '', none = false) {
        this.items = items;
        this.list.replaceChildren(...items.map((item, index) => this.drawItem(item, index)));
        this.attribution.hidden = !items.some((item) => item.google);
        this.none.hidden = !none;
        this.panel.hidden = items.length === 0 && !none;
        this.input.setAttribute('aria-expanded', String(items.length > 0));
        this.count.textContent = none ? this.none.textContent.trim() : message;
        this.activate(-1);
    }

    /**
     * Draws one item.
     *
     * @param {Object} item The item.
     * @param {number} index Its position.
     * @returns {HTMLElement} The option.
     */
    drawItem(item, index) {
        const option = document.createElement('li');
        option.id = `${this.list.id}_${index}`;
        option.className = 'local_address-option';
        option.classList.toggle('local_address-option-action', Boolean(item.action));
        option.setAttribute('role', 'option');
        option.setAttribute('aria-selected', 'false');
        option.dataset.index = index;
        const label = document.createElement('span');
        label.textContent = item.label;
        option.append(label);
        if (item.note) {
            const note = document.createElement('small');
            note.textContent = item.note;
            option.append(' ', note);
        }
        return option;
    }

    /**
     * Closes the list.
     */
    close() {
        if (this.isOpen()) {
            this.draw([]);
        }
    }

    /**
     * Marks an item as the current one.
     *
     * @param {number} index Its position, -1 for none.
     */
    activate(index) {
        this.active = index;
        Array.from(this.list.children).forEach((option, position) => {
            option.setAttribute('aria-selected', String(position === index));
            option.classList.toggle('active', position === index);
        });
        if (index < 0) {
            this.input.removeAttribute('aria-activedescendant');
            return;
        }
        this.input.setAttribute('aria-activedescendant', this.list.children[index].id);
        this.list.children[index].scrollIntoView({block: 'nearest'});
    }

    /**
     * Chooses an item.
     *
     * @param {number} index Its position.
     */
    choose(index) {
        const item = this.items[index];
        this.close();
        if (item) {
            this.onChoose(item);
        }
    }

    /**
     * Answers the keyboard.
     *
     * @param {KeyboardEvent} event The event.
     */
    handleKey(event) {
        const last = this.items.length - 1;
        if (event.key === 'Enter') {
            // Enter in this box never sends the form.
            event.preventDefault();
            if (this.isOpen() && this.active >= 0) {
                this.choose(this.active);
            }
        } else if (event.key === 'Escape' && this.isOpen()) {
            // Only the list closes, not the dialogue around it.
            event.preventDefault();
            event.stopPropagation();
            this.close();
        } else if (event.key === 'ArrowDown' && this.items.length) {
            event.preventDefault();
            this.activate(this.active < last ? this.active + 1 : 0);
        } else if (event.key === 'ArrowUp' && this.items.length) {
            event.preventDefault();
            this.activate(this.active > 0 ? this.active - 1 : last);
        } else if (event.key === 'ArrowDown') {
            event.preventDefault();
            this.input.dispatchEvent(new CustomEvent('local_address:open'));
        }
    }
}
