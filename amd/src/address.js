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
 * The form element of an address: which regions are seen, the postcode lookup, the search and the notices.
 *
 * Every text and every notice is drawn by the server, in local_address/address_element.
 * The rules of the first notice are in address_element::get_notice(), those of what
 * the person does afterwards are here.
 *
 * @module     local_address/address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {markFormChangedFromNode} from 'core_form/changechecker';
import Combobox from 'local_address/combobox';
import * as Google from 'local_address/google';
import {createLookup} from 'local_address/viacep';

/** @type {string[]} The parts a location depends on, the ones address::location_key() reads. */
const KEYED = ['country', 'postcode', 'state', 'city', 'street', 'number'];

/** @type {string[]} The parts a postcode fills in. */
const FILLED = ['state', 'city', 'district', 'street'];

/** @type {string[]} The hidden values that make a location. */
const POINT = ['placeid', 'latitude', 'longitude', 'accuracy', 'locatedfor'];

/** @type {string[]} The notices that tell what became of the postcode that was looked up. */
const LOOKUP = ['filled', 'searched', 'nopostcode', 'lookupfailed'];

/** @type {RegExp} A coordinate, as address_element reads one: the decimal comma of some languages is accepted. */
const DEGREES = /^\s*[+-]?\d{1,3}(?:[.,]\d*)?\s*$/;

/** @type {RegExp} The two coordinates in one text, as maps copy them. */
const PAIR = /^\s*([+-]?\d{1,3}(?:[.,]\d+)?)\s*(?:[,;]|\s)\s*([+-]?\d{1,3}(?:[.,]\d+)?)\s*$/;

/** @type {number} Characters before Google is asked. */
const MIN_TEXT = 4;

/** @type {number} Milliseconds without typing before Google is asked. */
const PAUSE = 300;

/** @type {number} Known addresses drawn at once. */
const MAX_KNOWN = 6;

/** @type {number} Digits of a Brazilian postcode. */
const POSTCODE_DIGITS = 8;

/** @type {boolean} Whether a search in Google was started in this page. */
let searched = false;

/**
 * A text without what does not make it another address: case, Latin accents and spacing.
 *
 * Only decides what the page shows. Whether a location is of the saved address is the server's answer.
 *
 * @param {string} text The text.
 * @returns {string} The simpler text.
 */
const simplify = (text) => text.normalize('NFD').replace(/([a-z])[\u0300-\u036f]+/gi, '$1')
    .toLowerCase().replace(/\s+/g, ' ').trim();

/**
 * Whether two addresses are in the same place.
 *
 * @param {Object} one Parts of an address.
 * @param {Object} other Parts of another.
 * @returns {boolean} True when nothing that locates them differs.
 */
const isSamePlace = (one, other) => KEYED.every((part) => {
    const [first, second] = [one, other].map((parts) => simplify(parts[part] ?? ''));
    return part === 'postcode'
        ? first.replace(/[^a-z0-9]/g, '') === second.replace(/[^a-z0-9]/g, '')
        : first === second;
});

/**
 * Whether two texts are the coordinates of a point.
 *
 * @param {string} latitude The latitude.
 * @param {string} longitude The longitude.
 * @returns {boolean} True when both are numbers in range.
 */
const isPoint = (latitude, longitude) => [[latitude, 90], [longitude, 180]].every(
    ([text, limit]) => DEGREES.test(text) && Math.abs(Number(text.replace(',', '.'))) <= limit
);

/**
 * One address of a form.
 */
class AddressElement {
    /**
     * Constructor.
     *
     * @param {HTMLElement} root The element.
     */
    constructor(root) {
        this.root = root;
        this.config = JSON.parse(root.dataset.config);
        this.lookup = createLookup();
        this.google = null;
        this.token = null;
        this.timer = 0;
        this.turn = 0;
        this.choice = 0;
        this.lookups = 0;
        this.subject = '';
        this.country = this.read('country');
        this.drawCountry();
        this.removed = this.config.notice === 'removed';
        this.undo = null;
        this.asked = this.digits();
        this.typed = new Set();
        this.filled = {};
        this.kind = this.config.notice;
        this.opened = this.snapshot();
        const point = Object.fromEntries(POINT.map((name) => [name, this.field(name).value]));
        // What is known of the location, and of which address. A typed point is seen, so it stays when the address changes.
        this.known = this.config.located ? {
            parts: this.opened,
            point,
            consent: this.field('consent').value,
            notice: this.config.notice,
            typed: point.latitude !== '' && point.placeid === '',
        } : null;
        this.initial = this.known;

        this.box = this.region('searchbox');
        this.list = new Combobox({
            input: this.box,
            panel: this.region('panel'),
            list: this.region('list'),
            attribution: this.region('attribution'),
            none: this.region('none'),
            count: this.region('count'),
        }, (item) => this.choose(item));

        this.listen();
        const typed = this.config.coordinates && this.field('latitude').value + this.field('longitude').value !== '';
        this.show(typed || !this.isEmpty() || !this.config.google);
        root.dataset.ready = '1';
    }

    /**
     * Starts listening to the person.
     */
    listen() {
        this.root.addEventListener('click', (event) => {
            const button = event.target.closest('[data-action]');
            if (button) {
                this.act(button.dataset.action);
            }
        });
        // In the capture phase, so that formslib's own listener finds the value of the "required" box up to date.
        ['input', 'change'].forEach((name) => this.root.addEventListener(name, (event) => {
            const {part, field} = event.target.dataset;
            if (part) {
                this.handlePart(part);
            } else if (field === 'latitude' || field === 'longitude') {
                this.handleCoordinates(event.target, name === 'change' || event.inputType === 'insertFromPaste');
            }
        }, true));
        this.box.addEventListener('input', () => this.search());
        this.box.addEventListener('blur', () => {
            // An answer that comes now would open the list over what the person went on to.
            window.clearTimeout(this.timer);
            this.turn++;
        });
        ['focus', 'click', 'local_address:open'].forEach((name) => this.box.addEventListener(name, () => {
            if (!this.list.isOpen()) {
                this.drawList([]);
            }
        }));
        Google.onRefused(() => this.google && this.failSearch());
    }

    /**
     * One region of the element.
     *
     * @param {string} name Its name.
     * @returns {HTMLElement} The region.
     */
    region(name) {
        return this.root.querySelector(`[data-region="${name}"]`);
    }

    /**
     * One value of the location.
     *
     * @param {string} name Its name.
     * @returns {HTMLInputElement} The input.
     */
    field(name) {
        return this.root.querySelector(`[data-field="${name}"]`);
    }

    /**
     * The control of a part: for the state, the one of the two that the country uses.
     *
     * @param {string} part Name of the part.
     * @returns {HTMLElement} The control.
     */
    control(part) {
        return this.root.querySelector(`[data-part="${part}"]:not([disabled])`);
    }

    /**
     * The text of a part.
     *
     * @param {string} part Name of the part.
     * @returns {string} The text.
     */
    read(part) {
        return this.control(part)?.value.trim() ?? '';
    }

    /**
     * Writes a part.
     *
     * @param {string} part Name of the part.
     * @param {string} text The text.
     */
    write(part, text) {
        const control = this.control(part);
        if (control) {
            control.value = control.maxLength > 0 ? text.slice(0, control.maxLength) : text;
        }
    }

    /**
     * The parts a location depends on, as they are now.
     *
     * @returns {Object} Part => text.
     */
    snapshot() {
        return Object.fromEntries(KEYED.map((part) => [part, this.read(part)]));
    }

    /**
     * The digits of the postcode.
     *
     * @returns {string} The digits.
     */
    digits() {
        return this.read('postcode').replace(/\D/g, '');
    }

    /**
     * Whether nothing was written. The country alone is no address.
     *
     * @returns {boolean} True when empty.
     */
    isEmpty() {
        return [...KEYED, 'district', 'complement'].every((part) => part === 'country' || this.read(part) === '');
    }

    /**
     * Shows the parts, or the two ways to begin. The search may be started from both.
     *
     * @param {boolean} grid Whether the parts are shown.
     */
    show(grid) {
        const offered = this.config.google && !this.google;
        const start = this.region('start');
        this.region('grid').hidden = !grid;
        this.region('search').hidden = !this.google && this.config.suggestions.length === 0;
        start.hidden = grid && !offered;
        start.classList.toggle('local_address-beside', grid);
        start.querySelector('[data-action="type"]').hidden = grid;
        start.querySelectorAll('[data-action="google"], [data-region="consent"]').forEach((node) => {
            node.hidden = !offered;
        });
        const button = start.querySelector('[data-action="google"]');
        button?.classList.toggle('btn-primary', !grid);
        button?.classList.toggle('btn-outline-secondary', grid);
    }

    /**
     * Shows one notice.
     *
     * @param {string} name Name of the notice, '' for none.
     */
    setNotice(name) {
        // The one that says that nothing went to Google is not for whoever started a search.
        const kind = name === 'filled' && searched ? 'searched' : name;
        if (kind === this.kind) {
            return;
        }
        const region = this.region('notice');
        const focused = region.contains(document.activeElement);
        const template = this.root.querySelector(`template[data-notice="${kind}"]`);
        this.kind = kind;
        region.replaceChildren(...(template ? [template.content.cloneNode(true)] : []));
        if (focused) {
            // The button that was pressed is gone: the focus goes to what replaced it.
            (region.querySelector('button') ?? this.root).focus();
        }
    }

    /**
     * Writes the values of a location.
     *
     * @param {?Object} known What is known, null for nothing.
     */
    setPoint(known) {
        POINT.forEach((name) => {
            this.field(name).value = known?.point[name] ?? '';
        });
        this.field('consent').value = known?.consent ?? '0';
    }

    /**
     * The notice of a location.
     *
     * @param {string} accuracy How exact it is, or 'typed' for typed coordinates.
     * @returns {string} Name of the notice.
     */
    getLocatedNotice(accuracy) {
        if (accuracy === 'typed') {
            return 'manual';
        }
        return accuracy === 'street' && this.read('number') === '' ? 'avenue' : accuracy;
    }

    /**
     * The notice that describes the address as it is now.
     *
     * @returns {string} Name of the notice, '' for none.
     */
    getNotice() {
        if (this.removed) {
            return 'removed';
        }
        if (this.isLocated()) {
            const stored = this.config.manual && this.known === this.initial;
            return stored && !isSamePlace(this.known.parts, this.snapshot()) ? 'moved' : this.known.notice;
        }
        if (this.known) {
            const now = this.snapshot();
            // The number a street waited for. The search waits for its button: a list never opens away from the focus.
            const numbered = this.config.google && this.known.notice === 'avenue'
                && isSamePlace({...this.known.parts, number: now.number}, now);
            return numbered ? 'numbered' : 'dropped';
        }
        if (this.field('restore').checked) {
            return 'restored';
        }
        return this.config.tracked && !this.isEmpty() ? 'notlocated' : '';
    }

    /**
     * Forgets a removal: the person located the address after it.
     */
    forgetRemoval() {
        this.removed = false;
        this.undo = null;
        this.field('remove').checked = false;
        // An address whose location was removed is located again only when asked.
        this.field('restore').checked = this.config.removed;
    }

    /**
     * Keeps a location for the address as it is now.
     *
     * @param {Object} point placeid, latitude, longitude and accuracy.
     * @param {boolean} typed Whether the coordinates were typed; else they were chosen in Google's search.
     */
    locate(point, typed) {
        const parts = this.snapshot();
        this.known = {
            parts,
            point: {...point, locatedfor: typed ? '' : JSON.stringify(parts)},
            consent: typed ? '0' : '1',
            notice: this.getLocatedNotice(typed ? 'typed' : point.accuracy),
            typed,
        };
        this.forgetRemoval();
        this.setPoint(this.known);
        this.setNotice(this.known.notice);
    }

    /**
     * Uses what the server knows of a known address. Where it is never leaves the page: the server copies it.
     *
     * @param {string} accuracy How exact its location is, '' when it has none.
     */
    reuse(accuracy) {
        if (accuracy !== '') {
            this.forgetRemoval();
        }
        if (this.removed) {
            return;
        }
        const parts = this.snapshot();
        if (this.initial && isSamePlace(this.initial.parts, parts)) {
            // The stored address again: what it has is kept.
            this.known = this.initial;
        } else {
            const notice = this.getLocatedNotice(accuracy);
            this.known = accuracy === '' ? null : {parts, point: {}, consent: '0', notice, typed: false};
        }
        this.setPoint(this.known);
        this.setNotice(this.getNotice());
    }

    /**
     * Records a change the script made, and what follows from any change.
     */
    touch() {
        this.sync();
        markFormChangedFromNode(this.root);
    }

    /**
     * Tells formslib's rule whether there is an address.
     */
    sync() {
        const required = this.region('required');
        if (required) {
            required.value = this.isEmpty() ? '' : '1';
        }
    }

    /**
     * Answers a change of a part.
     *
     * @param {string} part Name of the part.
     */
    handlePart(part) {
        this.typed.add(part);
        if (part === 'country') {
            this.drawCountry();
        }
        this.sync();
        if (KEYED.includes(part)) {
            this.check();
        }
        if (part === 'postcode' || part === 'country') {
            this.askPostcode();
        }
    }

    /**
     * Whether the known location holds for the address as it is now.
     *
     * @returns {boolean} True when it does. Typed coordinates always do: only the person takes them out.
     */
    isLocated() {
        return this.known !== null && (this.known.typed || isSamePlace(this.known.parts, this.snapshot()));
    }

    /**
     * Whether the stored coordinates were taken out and the stored address was left.
     *
     * The server reads such a form as a removal, in address_element::has_emptied_coordinates().
     *
     * @returns {boolean} True when they were.
     */
    hasEmptiedPoint() {
        return this.config.manual && !this.field('restore').checked
            && this.field('latitude').value.trim() + this.field('longitude').value.trim() === ''
            && isSamePlace(this.opened, this.snapshot());
    }

    /**
     * What a lookup is about. When it changes, the notice of the lookup goes.
     *
     * @returns {string} The country and the digits of the postcode.
     */
    getSubject() {
        return `${this.read('country')} ${this.digits()}`;
    }

    /**
     * Drops the location when the address is another one, takes it back when the change is undone, and says so.
     */
    check() {
        if (this.removed) {
            return;
        }
        if (!this.known && this.hasEmptiedPoint()) {
            this.known = this.initial;
            this.remove();
            return;
        }
        const located = this.isLocated();
        if (this.known && !this.known.typed) {
            this.setPoint(located ? this.known : null);
        }
        // What a lookup said stays while the rest of the address is typed.
        if (located || !LOOKUP.includes(this.kind) || this.subject !== this.getSubject()) {
            this.setNotice(this.getNotice());
        }
    }

    /**
     * Draws what depends on the country: the state's control, and whether the postcode is optional.
     */
    drawCountry() {
        const country = this.read('country');
        const states = this.config.states[country] ?? [];
        const text = this.read('state');
        const list = this.root.querySelector('[data-part="state"][data-list]');
        const box = this.root.querySelector('[data-part="state"]:not([data-list])');
        list.replaceChildren(list.options[0], ...states.map((state) => new Option(state, state)));
        [[list, states.length > 0], [box, states.length === 0]].forEach(([control, used]) => {
            control.disabled = !used;
            control.hidden = !used;
        });
        const control = states.length ? list : box;
        control.closest('.local_address-field').querySelector('label').htmlFor = control.id;
        // A code of one country's list means nothing in another.
        if (states.length) {
            control.value = states.includes(text.toUpperCase()) ? text.toUpperCase() : '';
        } else {
            control.value = this.config.states[this.country]?.includes(text) ? '' : text;
        }
        this.country = country;
        this.region('optional').hidden = this.config.needpostcode.includes(country);
    }

    /**
     * Fills in the address from a Brazilian postcode, once it has all its digits.
     */
    async askPostcode() {
        const digits = this.digits();
        const country = this.read('country');
        if (!this.config.viacep || country !== 'BR' || digits.length !== POSTCODE_DIGITS || digits === this.asked) {
            return;
        }
        this.asked = digits;
        this.typed.clear();
        const turn = ++this.lookups;
        const answer = await this.lookup(digits);
        const current = turn === this.lookups && this.digits() === digits && this.read('country') === country;
        if (!answer || !this.root.isConnected || !current) {
            return;
        }
        this.subject = this.getSubject();
        if (answer.status !== 'found') {
            // The same postcode may be asked again after a failure of the network.
            this.asked = answer.status === 'failed' ? '' : digits;
            if (!this.removed) {
                this.setNotice(answer.status === 'failed' ? 'lookupfailed' : 'nopostcode');
            }
            return;
        }
        FILLED.filter((part) => !this.typed.has(part)).forEach((part) => {
            const text = answer.parts[part];
            // A town's postcode has no street: what an earlier postcode wrote there goes, what the person wrote stays.
            if (text !== '' || this.read(part) === this.filled[part]) {
                this.write(part, text);
                this.filled[part] = this.read(part);
            }
        });
        this.touch();
        this.check();
        if (!this.removed && !this.isLocated()) {
            this.setNotice('filled');
        }
    }

    /**
     * Answers coordinates typed by hand.
     *
     * @param {HTMLInputElement} input The box that changed.
     * @param {boolean} whole Whether its text is whole: while it is typed, the start of a number reads as another.
     */
    handleCoordinates(input, whole) {
        const pair = whole && !DEGREES.test(input.value) ? input.value.match(PAIR) : null;
        if (pair && isPoint(pair[1], pair[2])) {
            this.field('latitude').value = pair[1];
            this.field('longitude').value = pair[2];
        }
        const [latitude, longitude] = ['latitude', 'longitude'].map((name) => this.field(name).value);
        if (isPoint(latitude, longitude)) {
            this.locate({placeid: '', latitude, longitude, accuracy: ''}, true);
            return;
        }
        const emptied = (latitude + longitude).trim() === '';
        // Half a coordinate is no location, and stays in its box.
        ['placeid', 'accuracy', 'locatedfor'].forEach((name) => {
            this.field(name).value = '';
        });
        this.field('consent').value = '0';
        if (this.removed) {
            return;
        }
        // What else located the address counts again without them.
        this.known = emptied && !this.initial?.typed ? this.initial : null;
        if (emptied && this.config.removed) {
            this.remove();
            return;
        }
        if (emptied) {
            this.field('restore').checked = false;
        }
        this.check();
    }

    /**
     * Does what a button says.
     *
     * @param {string} action Name of the action.
     */
    act(action) {
        switch (action) {
            case 'google':
                this.startSearch();
                break;
            case 'again':
                if (this.read('number') === '') {
                    this.control('number').focus();
                } else {
                    this.startSearch();
                }
                break;
            case 'type':
                this.show(true);
                this.control('postcode').focus();
                break;
            case 'clear':
                this.clearPoint();
                break;
            case 'remove':
                this.remove();
                break;
            case 'restore':
                this.restore();
                break;
        }
    }

    /**
     * Takes the typed coordinates out, and waits for others.
     */
    clearPoint() {
        const latitude = this.field('latitude');
        latitude.value = '';
        this.field('longitude').value = '';
        this.handleCoordinates(latitude, true);
        this.touch();
        latitude.focus();
    }

    /**
     * Removes the location.
     */
    remove() {
        this.undo = this.known;
        this.known = null;
        this.removed = true;
        this.setPoint(null);
        this.field('remove').checked = true;
        this.field('restore').checked = false;
        this.setNotice('removed');
        this.touch();
    }

    /**
     * Uses again a location that was removed, now or in an earlier visit.
     */
    restore() {
        this.removed = false;
        this.known = this.undo;
        this.undo = null;
        this.field('remove').checked = false;
        this.field('restore').checked = true;
        if (this.known?.typed) {
            this.setPoint(this.known);
        }
        this.check();
        this.touch();
    }

    /**
     * Searches in Google, whose script loads only now, from the address there is.
     */
    startSearch() {
        searched = true;
        if (!this.google) {
            this.google = Google.load(this.config.key);
            // Handled where the library is used; without this the page would report it twice.
            this.google.catch(() => this.failSearch());
        }
        this.setNotice(this.kind);
        this.show(!this.region('grid').hidden);
        if (!this.isEmpty()) {
            this.box.value = this.describe();
        }
        this.box.focus();
        this.box.select();
        this.search();
    }

    /**
     * The address as a search. The complement is never in it.
     *
     * @returns {string} The text.
     */
    describe() {
        return ['street', 'number', 'city', 'state'].map((part) => this.read(part)).filter((text) => text !== '').join(', ');
    }

    /**
     * Gives the search up: the address can always be typed.
     */
    failSearch() {
        if (!this.google) {
            return;
        }
        const focused = this.box === document.activeElement;
        this.google = null;
        this.config.google = false;
        this.token = null;
        this.turn++;
        this.choice++;
        window.clearTimeout(this.timer);
        this.list.close();
        this.show(true);
        this.root.removeAttribute('aria-busy');
        this.setNotice('unavailable');
        if (focused && this.region('search').hidden) {
            this.control('postcode').focus();
        }
    }

    /**
     * Looks for what is in the box: at once in the known addresses, after a pause in Google.
     */
    search() {
        const text = this.box.value.trim();
        const turn = ++this.turn;
        // Whoever types again gave up the address being read.
        this.choice++;
        this.root.removeAttribute('aria-busy');
        window.clearTimeout(this.timer);
        this.drawList([]);
        if (this.google && text.length >= MIN_TEXT) {
            this.timer = window.setTimeout(() => this.askGoogle(text, turn), PAUSE);
        }
    }

    /**
     * Asks Google, and draws the answer if it is still the last question.
     *
     * @param {string} text What to look for.
     * @param {number} turn Which question this is.
     */
    async askGoogle(text, turn) {
        let found;
        try {
            const places = await this.google;
            this.token = this.token ?? Google.createToken(places);
            found = await Google.suggest(places, {
                input: text,
                country: this.read('country'),
                language: document.documentElement.lang,
                token: this.token,
            });
        } catch (error) {
            if (turn === this.turn) {
                this.failSearch();
            }
            return;
        }
        if (turn === this.turn && this.root.isConnected) {
            this.drawList(found.map((item) => ({...item, google: true})), true);
        }
    }

    /**
     * Draws the list: the known addresses first, then Google's, then what else can be done.
     *
     * @param {Object[]} found What Google answered.
     * @param {boolean} answered Whether it did answer.
     */
    drawList(found, answered = false) {
        const text = this.box.value.trim();
        const words = simplify(text).split(' ');
        const items = this.config.suggestions.filter((item) => {
            const known = simplify(`${item.label} ${item.note} ${Object.values(item.parts).join(' ')}`);
            return words.every((word) => known.includes(word));
        }).slice(0, MAX_KNOWN).concat(found);
        const count = items.length;
        if (this.config.suggestions.length) {
            if (this.config.google && !this.google && text !== '') {
                items.push({action: 'google', label: this.root.dataset.stringSearch.replace('{text}', () => text)});
            }
            if (this.config.coordinates) {
                items.push({action: 'coordinates', label: this.root.dataset.stringCoordinates});
            }
        }
        const message = count ? this.root.dataset.stringResults.replace('{count}', count) : '';
        // While Google may still answer, nothing is said to be missing.
        this.list.draw(items, message, !count && text !== '' && (answered || !this.google));
    }

    /**
     * Uses the item chosen in the list.
     *
     * @param {Object} item A command, a known address or a result of Google's.
     */
    choose(item) {
        if (item.action === 'google') {
            const text = this.box.value;
            this.startSearch();
            this.box.value = text;
            this.search();
        } else if (item.action === 'coordinates') {
            this.show(true);
            this.field('latitude').focus();
        } else if (item.google) {
            this.fetch(item);
        } else {
            this.fill(item.parts, true);
            this.box.value = item.label;
            this.reuse(item.accuracy);
            this.finish();
        }
    }

    /**
     * Reads a result of Google's and uses it.
     *
     * @param {Object} item The item of the list.
     */
    async fetch(item) {
        const choice = ++this.choice;
        let place;
        window.clearTimeout(this.timer);
        this.root.setAttribute('aria-busy', 'true');
        try {
            place = await Google.fetchPlace(item.prediction);
        } catch (error) {
            if (choice === this.choice) {
                this.failSearch();
            }
            return;
        }
        // Reading a place ends the session it was found in.
        this.token = null;
        if (choice !== this.choice || !this.root.isConnected) {
            return;
        }
        this.root.removeAttribute('aria-busy');
        this.box.value = item.label;
        this.fill(place.parts, false);
        const {placeid, latitude, longitude, accuracy} = place;
        this.locate({placeid, latitude, longitude, accuracy}, false);
        this.finish();
    }

    /**
     * Writes the parts of an address that was chosen.
     *
     * @param {Object} parts Part => text.
     * @param {boolean} whole Whether an absent complement is written too: a search knows none.
     */
    fill(parts, whole) {
        if (parts.country) {
            this.write('country', parts.country);
            this.drawCountry();
        }
        // A result without a number keeps the one already typed for the same street.
        const keeps = !parts.number && simplify(parts.street) === simplify(this.read('street'));
        ['postcode', 'state', 'city', 'district', 'street'].forEach((part) => this.write(part, parts[part] ?? ''));
        if (!keeps) {
            this.write('number', parts.number ?? '');
        }
        if (whole) {
            this.write('complement', parts.complement ?? '');
        }
        this.filled = {};
        this.asked = this.digits();
        // An answer about the postcode typed before would write over the address just chosen.
        this.lookups++;
    }

    /**
     * Ends a choice: the parts are shown, and the focus goes to what is missing.
     */
    finish() {
        this.show(true);
        this.touch();
        if (this.read('number') === '') {
            this.control('number').focus();
        }
    }
}

/**
 * Starts the element.
 *
 * @param {string} elementId Its id. Two forms of one page may repeat it, so every element that has it is started.
 */
export const init = (elementId) => {
    document.querySelectorAll('[data-region="local_address-element"]:not([data-ready])').forEach((root) => {
        if (root.id === elementId) {
            new AddressElement(root);
        }
    });
};
