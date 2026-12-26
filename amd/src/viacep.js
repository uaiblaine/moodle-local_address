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
 * Fills in an address from a Brazilian postcode, asked of ViaCEP by the browser.
 *
 * The browser asks, never the site: each person uses their own connection, and
 * only the postcode leaves the page.
 *
 * @module     local_address/viacep
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** @type {string} The service. */
const SERVICE = 'https://viacep.com.br/ws/';

/** @type {number} Milliseconds to wait for an answer. */
const WAIT = 6000;

/** @type {Object} The key of the answer each part comes from. */
const KEYS = {state: 'uf', city: 'localidade', district: 'bairro', street: 'logradouro'};

/**
 * Asks the service.
 *
 * @param {string} postcode Eight digits.
 * @param {AbortSignal} signal What gives the request up.
 * @returns {Promise<Object>} status, 'found' or 'missing', and the parts found.
 */
const ask = async(postcode, signal) => {
    const response = await fetch(`${SERVICE}${encodeURIComponent(postcode)}/json/`, {
        signal,
        credentials: 'omit',
        referrerPolicy: 'no-referrer',
    });
    if (!response.ok) {
        throw new Error(`ViaCEP answered ${response.status}`);
    }
    const answer = await response.json();
    if (!answer || answer.erro) {
        return {status: 'missing', parts: {}};
    }
    const parts = {};
    Object.entries(KEYS).forEach(([part, key]) => {
        parts[part] = typeof answer[key] === 'string' ? answer[key].trim() : '';
    });
    return {status: 'found', parts};
};

/**
 * Makes a lookup for one form: a new question gives up the one before it.
 *
 * @returns {Function} Takes a postcode and promises status and parts, or null for an answer nobody waits for any more.
 */
export const createLookup = () => {
    let current = null;
    return async(postcode) => {
        current?.abort();
        const request = new AbortController();
        current = request;
        const timer = window.setTimeout(() => request.abort(), WAIT);
        let answer;
        try {
            answer = await ask(postcode, request.signal);
        } catch (error) {
            // Whatever failed, the person types the address.
            answer = {status: 'failed', parts: {}};
        }
        window.clearTimeout(timer);
        return current === request ? answer : null;
    };
};
