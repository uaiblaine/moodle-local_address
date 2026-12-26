<?php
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
 * The form element of an address.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_address\form;

use local_address\address;
use local_address\local\coordinates;
use local_address\local\country;
use local_address\local\settings;
use local_address\location;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');
require_once('HTML/QuickForm/element.php');
require_once($CFG->libdir . '/form/templatable_form_element.php');

// phpcs:disable moodle.NamingConventions.ValidFunctionName.LowercaseMethod -- QuickForm calls these methods by these names.
// phpcs:disable PSR2.Classes.PropertyDeclaration.Underscore -- Formslib sets these properties by name.
// phpcs:disable moodle.NamingConventions.ValidVariableName.MemberNameUnderscore -- Formslib sets these properties by name.

/**
 * An address in parts, as one element of a form.
 *
 * Its value is an array: the parts of {@see address::PARTS} and the keys of
 * CHOICE, which say what the person decided about the location. Every value
 * is posted as text, and only what this element offered is let through.
 *
 * Without JavaScript the parts are typed by hand. The script
 * local_address/address adds the postcode lookup, the search and the notices.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class address_element extends \HTML_QuickForm_element implements \core\output\templatable {
    use \templatable_form_element {
        export_for_template as export_base_for_template;
    }

    /** @var string The name of the element's type. */
    public const TYPE = 'local_address';

    /** @var array What the element's value holds beside the parts, with the type each one is cleaned with. */
    public const CHOICE = [
        'placeid' => PARAM_ALPHANUMEXT,
        'latitude' => PARAM_TEXT,
        'longitude' => PARAM_TEXT,
        'accuracy' => PARAM_ALPHA,
        'locatedfor' => PARAM_RAW_TRIMMED,
        'consent' => PARAM_BOOL,
        'remove' => PARAM_BOOL,
        'restore' => PARAM_BOOL,
    ];

    /** @var string[] The parts in the order they are drawn, with the width class of each. */
    private const LAYOUT = [
        'postcode' => 'third',
        'state' => 'third',
        'city' => 'third',
        'street' => 'wide',
        'number' => 'third',
        'complement' => 'half',
        'district' => 'half',
        'country' => 'full',
    ];

    /** @var int The most text read of a posted "locatedfor". */
    private const MAX_LOCATED_FOR = 4000;

    /** @var string Help button, set by formslib. */
    public $_helpbutton = '';

    /** @var bool Whether the label is hidden, set by formslib. */
    public $_hiddenLabel = false;

    /** @var array Options, see the constructor. */
    protected array $options = [
        'country' => '',
        'google' => false,
        'coordinates' => false,
        'suggestions' => [],
        'location' => null,
        'distancenotice' => false,
    ];

    /** @var address|null The address, null until a value is set. */
    protected ?address $address = null;

    /** @var string|null The value as a line, when it was set as one. */
    protected ?string $line = null;

    /** @var string[] The keys of CHOICE as text. */
    protected array $choice = [];

    /** @var \MoodleQuickForm|null The form the element is in. */
    protected $form = null;

    /** @var bool Whether the value came with the boxes of the coordinates, empty or not. */
    protected bool $hasboxes = false;

    /** @var bool Whether the element is being drawn by a renderer. */
    protected bool $drawing = false;

    /** @var bool Whether the form requires the element, known while it is drawn. */
    protected bool $drawnrequired = false;

    /** @var string The error of the element, known while it is drawn. */
    protected string $drawnerror = '';

    /**
     * Constructor.
     *
     * @param string|null $elementname Name of the element.
     * @param string|null $elementlabel Label, already escaped as formslib prints it.
     * @param array|string|null $attributes HTML attributes.
     * @param array|null $options What the field asks for:
     *     country (string) the country of an empty address, the site's default when absent;
     *     google (bool) offer the search, where the site and the person allow it;
     *     coordinates (bool) let the coordinates be typed, for a place;
     *     suggestions (array[]) known addresses, shown first: label, note, parts, and accuracy, that says what is known
     *         of where it is: one of location::ACCURACIES, 'typed' for typed coordinates, '' for nothing;
     *     location (location|null) what is known now of the stored address;
     *     distancenotice (bool) say that the location is used to measure distances.
     */
    public function __construct($elementname = null, $elementlabel = null, $attributes = null, $options = null) {
        parent::__construct($elementname, $elementlabel, $attributes);
        $this->_type = self::TYPE;
        $this->options = array_intersect_key((array) $options, $this->options) + $this->options;
        $this->choice = array_fill_keys(array_keys(self::CHOICE), '');
    }

    /**
     * Makes the type known to formslib. Call it before addElement('local_address', ...).
     *
     * @return void
     */
    public static function register(): void {
        \MoodleQuickForm::registerElementType(self::TYPE, __FILE__, self::class);
    }

    /**
     * Whether the search in Google may be offered to the person of this request.
     *
     * Each session of the search costs money and is open to whoever sees the
     * form, so a visitor never gets it, whatever the field asks for.
     *
     * @return bool True when it may.
     */
    public static function is_google_available(): bool {
        return settings::is_google_enabled() && settings::get_browser_key() !== '' && isloggedin() && !isguestuser();
    }

    /**
     * Sets the name.
     *
     * @param string $name Name of the element.
     * @return void
     */
    public function setName($name) {
        $this->updateAttributes(['name' => $name]);
    }

    /**
     * Returns the name.
     *
     * @return string|null Name of the element.
     */
    public function getName() {
        return $this->getAttribute('name');
    }

    /**
     * Returns the type.
     *
     * Core draws an element with the template core_form/element-<type>, which a
     * plugin cannot add to: while it is drawn, this one passes for a static
     * element, whose template is the row of a form around any markup.
     *
     * @return string Type of the element.
     */
    public function getType() {
        return $this->drawing ? 'static' : parent::getType();
    }

    /**
     * Returns the template a renderer without Mustache uses.
     *
     * @return string Name of the template.
     */
    public function getElementTemplateType() {
        return 'static';
    }

    /**
     * Returns the help button.
     *
     * @return string HTML.
     */
    public function getHelpButton() {
        return $this->_helpbutton;
    }

    /**
     * Hides or shows the label.
     *
     * @param bool $hiddenlabel True to hide it from sight.
     * @return void
     */
    public function setHiddenLabel($hiddenlabel) {
        $this->_hiddenLabel = $hiddenlabel;
    }

    /**
     * A frozen address posts nothing, so there is nothing to persist.
     *
     * @param bool $persistant Ignored.
     * @return void
     */
    public function setPersistantFreeze($persistant = false) {
        $this->_persistantFreeze = false;
    }

    /**
     * Reacts to an event of the form.
     *
     * @param string $event Name of the event.
     * @param mixed $arg Arguments of the event.
     * @param \MoodleQuickForm $caller The form.
     * @return bool True.
     */
    public function onQuickFormEvent($event, $arg, &$caller) {
        if ($event === 'createElement') {
            foreach (array_keys(address::PARTS) as $part) {
                $caller->setType($arg[0] . '[' . $part . ']', PARAM_TEXT);
            }
            foreach (self::CHOICE as $key => $type) {
                $caller->setType($arg[0] . '[' . $key . ']', $type);
            }
        }
        $this->form = $caller;
        return parent::onQuickFormEvent($event, $arg, $caller);
    }

    /**
     * Sets the value.
     *
     * @param array|string|null $value The parts with the keys of CHOICE, a stored line, or null for none.
     * @return void
     */
    public function setValue($value) {
        $this->choice = array_fill_keys(array_keys(self::CHOICE), '');
        $this->line = null;
        $this->hasboxes = is_array($value) && isset($value['latitude'], $value['longitude']);
        if ($value === null) {
            $this->address = null;
            return;
        }
        $this->address = $this->to_address($value);
        if (!is_array($value)) {
            $this->line = address::clean_line((string) $value);
            return;
        }
        foreach (array_keys($this->choice) as $key) {
            $given = $value[$key] ?? '';
            $this->choice[$key] = is_scalar($given) ? trim((string) $given) : '';
        }
    }

    /**
     * Returns the value.
     *
     * @return array|null The parts and the keys of CHOICE; null when none was set.
     */
    public function getValue() {
        if ($this->address === null) {
            return null;
        }
        return $this->address->get_parts() + $this->get_choice();
    }

    /**
     * Returns the value a form hands on.
     *
     * A value nobody posted is handed on as it was set: a stored line stays the
     * line it was, never one written again from what could be read of it.
     *
     * @param array $submitvalues The posted values.
     * @param bool $assoc Whether to return it under the element's name.
     * @return mixed The value, null when there is none.
     */
    public function exportValue(&$submitvalues, $assoc = false) {
        $posted = $this->_flagFrozen ? null : $this->_findValue($submitvalues);
        if ($posted === null) {
            return $this->_prepareValue($this->line ?? $this->getValue(), $assoc);
        }
        $element = clone $this;
        $element->setValue($posted);
        $value = $element->getValue();
        if ($element->has_emptied_coordinates()) {
            // Without a new address or a new point, the library would keep the coordinates the person took out.
            $value['remove'] = true;
        }
        return $this->_prepareValue($value, $assoc);
    }

    /**
     * What is wrong with a posted value, beyond what the field that stores it checks.
     *
     * Formslib calls it for every element of a posted form. Its own "required"
     * rule accepts an array with anything in it, and the country is preset.
     *
     * @param mixed $value The posted value.
     * @return string The error, '' when there is none.
     */
    public function validateSubmitValue($value): string {
        if ($this->_flagFrozen) {
            return '';
        }
        $element = clone $this;
        $element->setValue($value ?? []);
        if ($this->form && $this->form->isElementRequired($this->getName()) && $element->address->is_empty()) {
            return get_string('required');
        }
        if ($element->get_wrong_point() !== ['', '']) {
            return get_string('errorcoordinates', 'local_address');
        }
        // A point is kept with its address, so one alone would be lost without a word.
        $alone = $element->address->is_empty() && $this->options['coordinates'] && $element->get_coordinates() !== null;
        return $alone ? get_string('errorcoordinatesalone', 'local_address') : '';
    }

    /**
     * Hands the element to a renderer.
     *
     * @param \HTML_QuickForm_Renderer $renderer The renderer.
     * @param bool $required Whether the element is required.
     * @param string|null $error The error of the element.
     * @return void
     */
    public function accept(&$renderer, $required = false, $error = null) {
        $this->drawing = true;
        $this->drawnrequired = (bool) $required;
        $this->drawnerror = (string) $error;
        try {
            parent::accept($renderer, $required, $error);
        } finally {
            $this->drawing = false;
        }
    }

    /**
     * Returns the context of the form's row.
     *
     * @param \renderer_base $output The renderer.
     * @return array Context of core_form/element-static.
     */
    public function export_for_template(\renderer_base $output) {
        $context = $this->export_base_for_template($output);
        $context['html'] = $this->toHtml();
        $context['type'] = self::TYPE;
        $context['staticlabel'] = true;
        $context['extraclasses'] = trim('local_address-item ' . ($context['extraclasses'] ?? ''));
        return $context;
    }

    /**
     * Returns the element, or its text when it is frozen.
     *
     * @return string HTML.
     */
    public function toHtml() {
        global $OUTPUT;
        if ($this->_flagFrozen) {
            return $this->getFrozenHtml();
        }
        return $OUTPUT->render_from_template('local_address/address_element', $this->get_context());
    }

    /**
     * Returns the address as text.
     *
     * @return string HTML.
     */
    public function getFrozenHtml() {
        return s($this->line ?? ($this->address ? $this->address->to_line() : ''));
    }

    /**
     * Reads an address from any value the element accepts.
     *
     * @param mixed $value Parts, or a line.
     * @return address The address.
     */
    private function to_address($value): address {
        // A country chosen as none stays none: only a line that names no country takes the default.
        return is_array($value) ? address::from_parts($value) : address::from_line((string) $value, $this->get_country());
    }

    /**
     * The country an empty address starts with.
     *
     * @return string Two-letter code, '' for none.
     */
    private function get_country(): string {
        $country = strtoupper((string) $this->options['country']) ?: settings::get_default_country();
        return preg_match('/^[A-Z]{2}$/', $country) ? $country : '';
    }

    /**
     * Whether this element offers the search.
     *
     * @return bool True when it does.
     */
    private function has_google(): bool {
        return $this->options['google'] && self::is_google_available();
    }

    /**
     * The coordinates of the value.
     *
     * @return string[]|null Latitude and longitude with three decimals; null when absent, incomplete or out of range.
     */
    private function get_coordinates(): ?array {
        // A person may well type the decimal comma of their language.
        $point = coordinates::read(
            str_replace(',', '.', $this->choice['latitude']),
            str_replace(',', '.', $this->choice['longitude'])
        );
        return $point === null ? null : array_map(
            fn(float $degrees): string => number_format($degrees, location::DECIMALS, '.', ''),
            $point
        );
    }

    /**
     * The stored coordinates, when they were typed and the boxes to type them are here.
     *
     * Only these return to the boxes: Google's, posted back, would pass for typed ones.
     *
     * @return string[]|null Latitude and longitude as they are posted; null for none.
     */
    private function get_stored_point(): ?array {
        $location = $this->options['location'];
        if (!$this->options['coordinates'] || $location?->provider !== 'manual' || $location->latitude === null) {
            return null;
        }
        return array_map(
            fn(float $degrees): string => number_format($degrees, location::DECIMALS, '.', ''),
            [$location->latitude, $location->longitude]
        );
    }

    /**
     * What was typed in the boxes and is no coordinate.
     *
     * @return string[] Latitude and longitude as they were typed, both '' when there is nothing wrong.
     */
    private function get_wrong_point(): array {
        // A place of Google's that was refused is not brought back: without its identifier it would pass for a typed point.
        return $this->options['coordinates'] && $this->choice['placeid'] === '' && $this->get_coordinates() === null
            ? [$this->choice['latitude'], $this->choice['longitude']]
            : ['', ''];
    }

    /**
     * Whether the person took out the coordinates typed before, and left the address.
     *
     * @return bool True when they did.
     */
    private function has_emptied_coordinates(): bool {
        return $this->hasboxes
            && $this->get_stored_point() !== null
            && $this->choice['latitude'] . $this->choice['longitude'] . $this->choice['placeid'] === ''
            && !$this->choice['restore']
            && !$this->address->is_empty()
            && $this->is_stored_address();
    }

    /**
     * The keys of CHOICE, without what this element did not offer to the person.
     *
     * @return array Key => text, or bool for the three answers.
     */
    private function get_choice(): array {
        $choice = array_fill_keys(array_keys(self::CHOICE), '');
        foreach (['consent', 'remove', 'restore'] as $key) {
            $choice[$key] = !empty($this->choice[$key]);
        }
        $coordinates = $this->get_coordinates();
        if ($coordinates === null) {
            $choice['consent'] = false;
            return $choice;
        }
        [$latitude, $longitude] = $coordinates;
        $allowed = $this->choice['placeid'] !== ''
            ? $this->has_google() && $choice['consent']
            : $this->options['coordinates'];
        if (!$allowed) {
            $choice['consent'] = false;
            return $choice;
        }
        return [
            'placeid' => $this->choice['placeid'],
            'latitude' => $latitude,
            'longitude' => $longitude,
            'accuracy' => in_array($this->choice['accuracy'], location::ACCURACIES, true) ? $this->choice['accuracy'] : '',
            'locatedfor' => $this->get_located_for(),
        ] + $choice;
    }

    /**
     * The key of the address the posted location is for.
     *
     * The script posts the parts it saw, and the key is computed here: PHP's
     * transliteration has no equal in a browser, and a key written twice that
     * differs in one letter would lose the location without a word.
     *
     * @return string A key as {@see address::location_key()} returns it.
     */
    private function get_located_for(): string {
        $text = $this->choice['locatedfor'];
        if ($text === '') {
            // Coordinates typed without the script are for the address typed beside them.
            return $this->choice['placeid'] === '' ? $this->address->location_key() : '';
        }
        $parts = strlen($text) <= self::MAX_LOCATED_FOR ? json_decode($text, true) : null;
        return is_array($parts) ? address::from_parts($parts)->location_key() : '';
    }

    /**
     * The suggestions, in the only shape the script reads.
     *
     * Where an address is never goes with it: the library copies the location of
     * the other one with its own dates, and a page that posted it would renew it.
     *
     * @return array[] List of label, note, parts and accuracy.
     */
    private function get_suggestions(): array {
        return array_map(function (array $given): array {
            $address = address::from_parts((array) ($given['parts'] ?? []), $this->get_country());
            $accuracy = (string) ($given['accuracy'] ?? '');
            return [
                'label' => (string) ($given['label'] ?? $address->to_line()),
                'note' => (string) ($given['note'] ?? ''),
                'parts' => $address->get_parts(),
                'accuracy' => in_array($accuracy, [...location::ACCURACIES, 'typed'], true) ? $accuracy : '',
            ];
        }, array_values($this->options['suggestions']));
    }

    /**
     * Whether the location given to the element is of the address it shows.
     *
     * The location is of the stored address. A form shown again after an error
     * may hold another one, which nothing locates yet.
     *
     * @return bool True when it is.
     */
    private function is_stored_address(): bool {
        if (!$this->form) {
            return true;
        }
        $stored = $this->_findValue($this->form->_constantValues) ?? $this->_findValue($this->form->_defaultValues);
        return $stored === null || $this->to_address($stored)->location_key() === $this->address->location_key();
    }

    /**
     * Whether the owner of the stored address removed its location.
     *
     * @return bool True when they did.
     */
    private function is_removed(): bool {
        return $this->options['location'] instanceof location && $this->options['location']->status === location::REMOVED;
    }

    /**
     * Which notice describes the value.
     *
     * The script has the same rules for what the person does afterwards.
     *
     * @return string A key of {@see self::get_notices()}, '' for none.
     */
    private function get_notice(): string {
        if ($this->address === null || $this->address->is_empty()) {
            return '';
        }
        $choice = $this->get_choice();
        if ($choice['remove'] || $this->has_emptied_coordinates()) {
            return 'removed';
        }
        if ($choice['latitude'] !== '' && $choice['placeid'] === '') {
            // Typed coordinates stay whatever the address becomes, so whoever changes it is told to look at them.
            $stored = [$choice['latitude'], $choice['longitude']] === $this->get_stored_point();
            return $stored && !$this->is_stored_address() ? 'moved' : 'manual';
        }
        if ($choice['latitude'] !== '' && $choice['locatedfor'] === $this->address->location_key()) {
            return $this->get_located_notice('google', $choice['accuracy']);
        }
        if ($this->is_removed()) {
            return $choice['restore'] ? 'restored' : 'removed';
        }
        $location = $this->options['location'];
        if ($location instanceof location && $this->is_stored_address() && $this->get_wrong_point() === ['', '']) {
            if ($location->is_located()) {
                return $this->get_located_notice($location->provider, $location->accuracy);
            }
            if ($location->status === location::CITY) {
                return 'city';
            }
        }
        return $location || $this->has_google() ? 'notlocated' : '';
    }

    /**
     * The notice of a location.
     *
     * @param string $provider What located the address.
     * @param string $accuracy How exact it is.
     * @return string A key of {@see self::get_notices()}.
     */
    private function get_located_notice(string $provider, string $accuracy): string {
        if ($provider === 'manual' || !in_array($accuracy, location::ACCURACIES, true)) {
            return 'manual';
        }
        return $accuracy === 'street' && $this->address->get('number') === '' ? 'avenue' : $accuracy;
    }

    /**
     * Whether an address filled in from its postcode may have its distance measured from there.
     *
     * The lookup only knows Brazilian postcodes. One of a country with no table locates nothing.
     *
     * @return bool True when distances are measured and there is a table.
     */
    private function measures_from_postcode(): bool {
        global $DB;
        return $this->options['distancenotice'] && $DB->record_exists('local_address_postcode', ['country' => 'BR']);
    }

    /**
     * Every notice, for the script to show one at a time.
     *
     * @return array[] Key => context of local_address/address_notice.
     */
    private function get_notices(): array {
        $distance = $this->measures_from_postcode() ? get_string('noticefilled_distance', 'local_address') : '';
        $keeps = get_string('noticecomplement', 'local_address');
        $notices = [
            'building' => ['ok', get_string('locatedbuilding', 'local_address'), $keeps, 'remove'],
            'street' => ['ok', get_string('locatedstreet', 'local_address'), $keeps, 'remove'],
            'postcode' => ['ok', get_string('locatedpostcode', 'local_address'), '', 'remove'],
            'manual' => ['ok', get_string('locatedmanual', 'local_address'), '', 'remove'],
            'moved' => ['warn', get_string('noticemoved', 'local_address'), '', 'clear'],
            'city' => [
                'warn',
                get_string('locatedcity', 'local_address'),
                get_string('locatedcity_text', 'local_address'),
                'remove',
            ],
            'avenue' => [
                'warn',
                get_string('noticeavenue', 'local_address'),
                get_string('noticeavenue_text', 'local_address'),
                'remove',
                'again',
            ],
            'numbered' => ['info', get_string('noticenumber', 'local_address'), '', 'again'],
            'filled' => [
                'info',
                get_string('noticefilled', 'local_address'),
                trim(get_string('noticefilled_text', 'local_address') . ' ' . $distance),
            ],
            'searched' => ['info', get_string('noticefilled', 'local_address'), $distance],
            'nopostcode' => ['warn', get_string('noticenopostcode', 'local_address'), get_string('noticetype', 'local_address')],
            'lookupfailed' => [
                'warn', get_string('noticelookupfailed', 'local_address'), get_string('noticetype', 'local_address'),
            ],
            'unavailable' => ['warn', get_string('noticeunavailable', 'local_address'), get_string('noticetype', 'local_address')],
            'dropped' => ['warn', get_string('noticedropped', 'local_address'), ''],
            'removed' => ['info', get_string('noticeremoved', 'local_address'), '', 'restore'],
            'restored' => ['info', get_string('noticerestored', 'local_address'), '', 'remove'],
            'notlocated' => ['info', get_string('noticenotlocated', 'local_address'), ''],
        ];
        $google = $this->has_google();
        $contexts = [];
        foreach ($notices as $kind => $notice) {
            [$tone, $title, $text] = $notice;
            $actions = array_slice($notice, 3);
            $contexts[$kind] = [
                'kind' => $kind,
                'tone' => $tone,
                'title' => $title,
                'text' => $text,
                'hasagain' => $google && in_array('again', $actions),
                'hasclear' => in_array('clear', $actions),
                'hasrestore' => in_array('restore', $actions),
                'hasremove' => in_array('remove', $actions),
            ];
        }
        return $contexts;
    }

    /**
     * The countries of the list, with the chosen one even where the site leaves it out.
     *
     * @param string $chosen Two-letter code, '' for none.
     * @return array[] List of value, text and selected.
     */
    private function get_country_options(string $chosen): array {
        $countries = get_string_manager()->get_list_of_countries();
        if ($chosen !== '' && !isset($countries[$chosen])) {
            $countries[$chosen] = get_string_manager()->get_list_of_countries(true)[$chosen] ?? $chosen;
        }
        $options = [['value' => '', 'text' => get_string('selectacountry'), 'selected' => $chosen === '']];
        foreach ($countries as $code => $name) {
            $options[] = ['value' => $code, 'text' => $name, 'selected' => $code === $chosen];
        }
        return $options;
    }

    /**
     * The parts, as the template draws them.
     *
     * @param string $id Id of the element.
     * @param string[] $values Part => text.
     * @param string[] $wrong Part => the reason.
     * @return array[] List of contexts.
     */
    private function get_fields(string $id, array $values, array $wrong): array {
        // The browser completes the address of whoever types it, so it is not asked for a place.
        $completes = $this->options['coordinates'] ? [] : [
            'postcode' => 'postal-code', 'state' => 'address-level1', 'city' => 'address-level2', 'country' => 'country',
        ];
        $fields = [];
        foreach (self::LAYOUT as $part => $width) {
            $fields[] = [
                'part' => $part,
                'partid' => $id . '_' . $part,
                'partname' => $this->getName() . '[' . $part . ']',
                'partlabel' => address::get_part_name($part),
                'width' => $width,
                'value' => $values[$part],
                'maxlength' => address::PARTS[$part],
                'autocomplete' => $completes[$part] ?? 'off',
                'invalid' => isset($wrong[$part]),
                'describedby' => isset($wrong[$part]) ? preg_replace('/^id_/', 'id_error_', $id) : '',
                'ispostcode' => $part === 'postcode',
                'optional' => $part === 'postcode' && !country::needs_postcode($values['country']),
                'iscountry' => $part === 'country',
                'countries' => $part === 'country' ? $this->get_country_options($values['country']) : [],
                'isstate' => $part === 'state',
            ];
        }
        return $fields;
    }

    /**
     * What the script reads: nothing the page does not show or need.
     *
     * @param string $notice The notice shown.
     * @return array The settings.
     */
    private function get_script_config(string $notice): array {
        $states = [];
        $needpostcode = [];
        foreach (array_keys(get_string_manager()->get_list_of_countries(true)) as $code) {
            if ($list = country::get_states($code)) {
                $states[$code] = $list;
            }
            if (country::needs_postcode($code)) {
                $needpostcode[] = $code;
            }
        }
        $google = $this->has_google();
        return [
            'google' => $google,
            'key' => $google ? settings::get_browser_key() : '',
            'viacep' => settings::is_viacep_enabled(),
            'coordinates' => (bool) $this->options['coordinates'],
            'removed' => $this->is_removed(),
            'tracked' => $google || $this->options['location'] !== null,
            'notice' => $notice,
            // The notices that say there is a location, for the script to tell when an edit loses it.
            'located' => in_array($notice, ['building', 'street', 'postcode', 'manual', 'moved', 'city', 'avenue'], true),
            // Whether the address shown is the stored one, with coordinates that were typed.
            'manual' => $this->get_stored_point() !== null && $this->address !== null && $this->is_stored_address(),
            'states' => (object) $states,
            'needpostcode' => $needpostcode,
            'suggestions' => $this->get_suggestions(),
        ];
    }

    /**
     * The context of the element's own template.
     *
     * @return array Context of local_address/address_element.
     */
    private function get_context(): array {
        $this->_generateId();
        $id = $this->getAttribute('id');
        $empty = $this->address === null || $this->address->is_empty();
        $values = $this->address ? $this->address->get_parts() : array_fill_keys(array_keys(address::PARTS), '');
        if ($empty && $values['country'] === '') {
            $values['country'] = $this->get_country();
        }
        $notice = $this->get_notice();
        $notices = $this->get_notices();
        $choice = $this->get_choice();
        $wrong = $this->get_wrong_point();
        [$latitude, $longitude] = $choice['latitude'] === '' ? $wrong : [$choice['latitude'], $choice['longitude']];
        if ($latitude . $longitude === '' && $notice === 'manual') {
            [$latitude, $longitude] = $this->get_stored_point() ?? ['', ''];
        }
        $removed = $notice === 'removed';
        return [
            'elementid' => $id,
            'elementname' => $this->getName(),
            'elementlabel' => html_entity_decode(strip_tags((string) $this->getLabel()), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'iderror' => preg_replace('/^id_/', 'id_error_', $id),
            'required' => $this->drawnrequired,
            'haserror' => $this->drawnerror !== '',
            'requiredvalue' => $empty ? '' : '1',
            'fields' => $this->get_fields($id, $values, $this->drawnerror !== '' ? (array) $this->address?->validate() : []),
            'google' => $this->has_google(),
            'distancenotice' => (bool) $this->options['distancenotice'],
            'bypostcode' => country::needs_postcode($values['country']),
            'coordinates' => (bool) $this->options['coordinates'],
            'placeid' => $choice['placeid'],
            'latitude' => $latitude,
            'longitude' => $longitude,
            'accuracy' => $choice['accuracy'],
            'locatedfor' => $choice['latitude'] === '' ? '' : $this->choice['locatedfor'],
            'consent' => $choice['consent'] ? 1 : 0,
            'canremove' => $notice !== '',
            'removechecked' => $choice['remove'] || $this->has_emptied_coordinates(),
            'canrestore' => $removed || $choice['restore'],
            'restorechecked' => $choice['restore'],
            'notice' => $notices[$notice] ?? null,
            'notices' => array_values($notices),
            'config' => json_encode($this->get_script_config($notice), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
            'stringresults' => get_string('searchresults', 'local_address', '{count}'),
            'stringsearch' => get_string('searchtext', 'local_address', '{text}'),
        ];
    }
}
