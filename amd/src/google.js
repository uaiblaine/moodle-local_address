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
 * The address search of Google, loaded only after the person asked for it.
 *
 * To look at the search without a key, define window.google before pressing
 * the button: {maps: {importLibrary: async() => ({AutocompleteSuggestion, AutocompleteSessionToken})}}.
 *
 * @module     local_address/google
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** @type {string} The script. */
const SCRIPT = 'https://maps.googleapis.com/maps/api/js';

/** @type {string} The function the script calls when it is ready. */
const READY = 'localAddressGoogleReady';

/** @type {number} Milliseconds to wait for the script. */
const WAIT = 15000;

/** @type {number} Decimals of a coordinate that leaves the page, the same as location::DECIMALS. */
const DECIMALS = 3;

/** @type {string[]} The only fields asked of a place: each of the others may cost more. */
const FIELDS = ['addressComponents', 'location', 'types', 'id'];

/** @type {string[]} Types of a result that is a building. */
const BUILDING = ['street_address', 'premise', 'subpremise'];

/** @type {?Promise} The library, asked for once in the page. */
let library = null;

/** @type {Set<Function>} Who wants to know that Google refused the key. */
const refusals = new Set();

/**
 * Calls a function when Google refuses the site's key, which it may do long after the script loaded.
 *
 * @param {Function} callback The function.
 */
export const onRefused = (callback) => {
    refusals.add(callback);
};

/**
 * Makes Google's report of a refused key reach every form.
 */
const watchKey = () => {
    const previous = window.gm_authFailure;
    // eslint-disable-next-line camelcase
    window.gm_authFailure = () => {
        library = null;
        refusals.forEach((callback) => callback());
        if (typeof previous === 'function') {
            previous();
        }
    };
};

/**
 * Adds the script to the page.
 *
 * @param {string} key The browser key.
 * @returns {Promise<void>} Resolved when Google says it is ready.
 */
const addScript = (key) => new Promise((resolve, reject) => {
    const script = document.createElement('script');
    const timer = window.setTimeout(() => reject(new Error('Google Maps took too long')), WAIT);
    window[READY] = () => {
        window.clearTimeout(timer);
        resolve();
    };
    script.addEventListener('error', () => {
        window.clearTimeout(timer);
        script.remove();
        reject(new Error('Google Maps did not load'));
    });
    const query = new URLSearchParams({
        key,
        loading: 'async',
        callback: READY,
        // eslint-disable-next-line camelcase
        auth_referrer_policy: 'origin',
    });
    script.async = true;
    script.src = `${SCRIPT}?${query}`;
    document.head.append(script);
});

/**
 * Loads the library, once however many forms ask.
 *
 * @param {string} key The browser key.
 * @returns {Promise<Object>} The library of places.
 */
export const load = (key) => {
    if (!library) {
        library = (async() => {
            if (!window.google?.maps?.importLibrary) {
                watchKey();
                await addScript(key);
            }
            return window.google.maps.importLibrary('places');
        })();
        library.catch(() => {
            // The next press of the button tries again.
            library = null;
        });
    }
    return library;
};

/**
 * Starts a session: what is typed until a choice is charged as one search.
 *
 * @param {Object} places The library.
 * @returns {Object} The session's token.
 */
export const createToken = (places) => new places.AutocompleteSessionToken();

/**
 * Asks for the addresses that continue a text.
 *
 * @param {Object} places The library.
 * @param {Object} request What to ask.
 * @param {string} request.input The text.
 * @param {string} request.country Two-letter code of the only country to look in, '' for any.
 * @param {string} request.language Language of the answer.
 * @param {Object} request.token The session's token.
 * @returns {Promise<Object[]>} label, note and prediction of each.
 */
export const suggest = async(places, {input, country, language, token}) => {
    const request = {input, sessionToken: token};
    if (country) {
        request.includedRegionCodes = [country.toLowerCase()];
    }
    if (language) {
        request.language = language;
    }
    const {suggestions} = await places.AutocompleteSuggestion.fetchAutocompleteSuggestions(request);
    return (suggestions ?? []).filter(({placePrediction}) => placePrediction).map(({placePrediction}) => ({
        label: String(placePrediction.mainText?.text ?? placePrediction.text?.text ?? ''),
        note: String(placePrediction.secondaryText?.text ?? ''),
        prediction: placePrediction,
    }));
};

/**
 * Turns the components of a place into the parts of an address.
 *
 * @param {Object[]} components longText, shortText and types of each.
 * @returns {Object} Part => text, '' for what the place does not say.
 */
export const toParts = (components) => {
    const find = (field, ...types) => {
        for (const type of types) {
            const found = components.find((component) => component.types?.includes(type));
            if (found?.[field]) {
                return String(found[field]);
            }
        }
        return '';
    };
    return {
        country: find('shortText', 'country'),
        postcode: find('longText', 'postal_code'),
        state: find('shortText', 'administrative_area_level_1'),
        // In Brazil the city often comes only as the second level.
        city: find('longText', 'locality', 'postal_town', 'administrative_area_level_2'),
        district: find('longText', 'sublocality_level_1', 'sublocality', 'neighborhood'),
        street: find('longText', 'route'),
        number: find('longText', 'street_number'),
    };
};

/**
 * How exact the location of a place is.
 *
 * @param {string[]} types Types of the place.
 * @param {Object} parts The parts of its address.
 * @returns {string} One of location::ACCURACIES.
 */
export const toAccuracy = (types, parts) => {
    if (types.some((type) => BUILDING.includes(type))) {
        return 'building';
    }
    if (types.includes('route')) {
        return 'street';
    }
    if (types.includes('postal_code')) {
        return 'postcode';
    }
    // A campus or a hospital found by its name: a point of its own, on a street.
    return types.includes('establishment') && parts.street !== '' ? 'building' : 'city';
};

/**
 * Reads one coordinate, that Google gives as a function or as a number.
 *
 * @param {Function|number} value The coordinate.
 * @param {Object} owner The point it belongs to.
 * @returns {string} The number with three decimals.
 */
const toCoordinate = (value, owner) => Number(typeof value === 'function' ? value.call(owner) : value).toFixed(DECIMALS);

/**
 * Reads the place somebody chose.
 *
 * @param {Object} prediction A prediction of suggest().
 * @returns {Promise<Object>} parts, placeid, latitude, longitude and accuracy.
 */
export const fetchPlace = async(prediction) => {
    const place = prediction.toPlace();
    await place.fetchFields({fields: FIELDS});
    if (!place.location || !place.id) {
        throw new Error('The place has no location');
    }
    const parts = toParts(place.addressComponents ?? []);
    return {
        parts,
        placeid: String(place.id),
        latitude: toCoordinate(place.location.lat, place.location),
        longitude: toCoordinate(place.location.lng, place.location),
        accuracy: toAccuracy(place.types ?? [], parts),
    };
};
