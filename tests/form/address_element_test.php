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

namespace local_address\form;

use local_address\address;
use local_address\fixtures\address_element_form;
use local_address\location;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests of the form element of an address.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(address_element::class)]
final class address_element_test extends \advanced_testcase {
    /** @var string[] An address, as a field keeps its parts. */
    private const PARTS = [
        'country' => 'BR',
        'postcode' => '01310-200',
        'state' => 'SP',
        'city' => 'São Paulo',
        'district' => 'Bela Vista',
        'street' => 'Avenida Paulista',
        'number' => '1578',
        'complement' => 'Flat 42',
    ];

    /** @var string The same address, as a field stores it. */
    private const LINE = 'Avenida Paulista, 1578, Flat 42 - Bela Vista, São Paulo - SP, 01310-200, BR';

    /** @var string[] A place of Google's, as the script posts it. */
    private const PLACE = [
        'placeid' => 'ChIJ_test-place',
        'latitude' => '-23.561',
        'longitude' => '-46.656',
        'accuracy' => 'building',
        'consent' => '1',
    ];

    #[\Override]
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        require_once(__DIR__ . '/../fixtures/address_element_form.php');
    }

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('defaultcountry', 'BR', 'local_address');
    }

    /**
     * Switches the search on for a person who may use it.
     *
     * @return void
     */
    private function allow_google(): void {
        set_config('google', 1, 'local_address');
        set_config('browserkey', 'test-browser-key', 'local_address');
        $this->setUser($this->getDataGenerator()->create_user());
    }

    /**
     * Draws a form.
     *
     * @param array $data Custom data of the form.
     * @param array|null $posted What is posted, null for a form just opened.
     * @param array $attributes Attributes of the form.
     * @return array The form and its page, as a DOMXPath.
     */
    private function draw(array $data, ?array $posted = null, array $attributes = []): array {
        global $PAGE;
        $PAGE->set_url('/');
        $form = $this->create_form($data, $posted, $attributes);
        if ($posted !== null) {
            $form->is_validated();
        }
        return [$form, $this->read_page($form->render())];
    }

    /**
     * Makes a form.
     *
     * @param array $data Custom data of the form.
     * @param array|null $posted What is posted, null for a form just opened.
     * @param array $attributes Attributes of the form.
     * @return address_element_form The form.
     */
    private function create_form(array $data, ?array $posted = null, array $attributes = []): address_element_form {
        $submitted = $posted === null ? null : address_element_form::mock_ajax_submit($posted);
        return new address_element_form(null, $data, 'post', '', $attributes, true, $submitted);
    }

    /**
     * Reads HTML.
     *
     * @param string $html The HTML.
     * @return \DOMXPath The page.
     */
    private function read_page(string $html): \DOMXPath {
        $document = new \DOMDocument();
        // Libxml knows no HTML 5 element.
        $before = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>');
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        return new \DOMXPath($document);
    }

    /**
     * What a browser without JavaScript posts of a page.
     *
     * @param \DOMXPath $page The page.
     * @return array Element => value.
     */
    private function get_posted(\DOMXPath $page): array {
        $pairs = [];
        $controls = '//*[(self::input or self::select) and starts-with(@name, "home") and not(@disabled)]';
        foreach ($page->query($controls . '[not(ancestor::template)]') as $control) {
            if ($control->nodeName === 'select') {
                $chosen = $page->query('.//option[@selected]', $control)->item(0) ?? $page->query('.//option', $control)->item(0);
                $value = $chosen->getAttribute('value');
            } else if ($control->getAttribute('type') === 'checkbox' && !$control->hasAttribute('checked')) {
                continue;
            } else {
                $value = $control->getAttribute('value');
            }
            $pairs[] = urlencode($control->getAttribute('name')) . '=' . urlencode($value);
        }
        parse_str(implode('&', $pairs), $posted);
        return $posted;
    }

    /**
     * Posts a form as it is drawn, with changes.
     *
     * @param array $data Custom data of the form.
     * @param array $changes Key of the element's value => text; null for one that is not posted.
     * @return address_element_form The posted form.
     */
    private function post(array $data, array $changes = []): address_element_form {
        [, $page] = $this->draw($data);
        $posted = $this->get_posted($page);
        $posted['home'] = array_filter(array_merge($posted['home'], $changes), fn($value): bool => $value !== null);
        return $this->create_form($data, $posted);
    }

    /**
     * What the script posts to say of which address a place is.
     *
     * @param array $changes Parts that differ from PARTS.
     * @return string JSON.
     */
    private function located_for(array $changes = []): string {
        $parts = array_intersect_key(self::PARTS, array_flip(['country', 'postcode', 'state', 'city', 'street', 'number']));
        return json_encode($changes + $parts);
    }

    /**
     * The attribute of the first node of a query.
     *
     * @param \DOMXPath $page The page.
     * @param string $query The query.
     * @param string $attribute The attribute.
     * @return string Its text.
     */
    private function attribute(\DOMXPath $page, string $query, string $attribute): string {
        $node = $page->query($query)->item(0);
        $this->assertNotNull($node, $query);
        return $node->getAttribute($attribute);
    }

    /**
     * The notice of a page.
     *
     * @param \DOMXPath $page The page.
     * @return string Its name, '' for none.
     */
    private function get_notice(\DOMXPath $page): string {
        $notices = $page->query('//*[@data-region="notice"]//*[@data-kind]');
        $this->assertLessThanOrEqual(1, $notices->length);
        return $notices->length ? $notices->item(0)->getAttribute('data-kind') : '';
    }

    /**
     * What a page tells the script.
     *
     * @param \DOMXPath $page The page.
     * @return array The settings.
     */
    private function get_script_config(\DOMXPath $page): array {
        return json_decode($this->attribute($page, '//*[@data-region="local_address-element"]', 'data-config'), true);
    }

    /**
     * An address typed without JavaScript arrives in parts.
     */
    public function test_typed_address_is_exported(): void {
        $form = $this->post([], ['postcode' => ' 01310200'] + self::PARTS);
        $value = $form->get_data()->home;
        $this->assertSame(self::PARTS, array_intersect_key($value, self::PARTS));
        $this->assertSame(
            ['placeid', 'latitude', 'longitude', 'accuracy', 'locatedfor', 'consent', 'remove', 'restore'],
            array_keys(array_diff_key($value, self::PARTS))
        );
        $this->assertSame(['', '', '', '', '', false, false, false], array_values(array_diff_key($value, self::PARTS)));
        $this->assertSame(self::LINE, address::from_parts($value)->to_line());
    }

    /**
     * A posted text in place of the parts, and a part that is a list, do no harm.
     */
    public function test_odd_shapes_are_read_as_addresses(): void {
        $form = $this->create_form([], ['home' => 'Rua A, 1, 01310-200, BR']);
        $this->assertSame('01310-200', $form->get_data()->home['postcode']);
        $form = $this->create_form([], ['home' => ['city' => ['a', 'b'], 'street' => 'Rua A', 'placeid' => ['x']]]);
        $value = $form->get_data()->home;
        $this->assertSame(['', 'Rua A', ''], [$value['city'], $value['street'], $value['placeid']]);
    }

    /**
     * The value may be set as parts, as the stored line, or as nothing.
     *
     * @param mixed $value The value.
     * @param string[] $expected Some of the parts drawn.
     */
    #[DataProvider('value_provider')]
    public function test_value_is_drawn(mixed $value, array $expected): void {
        [, $page] = $this->draw(['value' => $value]);
        $posted = $this->get_posted($page)['home'];
        // The order is the one of the form.
        $this->assertEquals($expected, array_intersect_key($posted, $expected));
        // Core's row of a form is around it, and no notice says what nobody asked.
        $this->assertSame(1, $page->query(
            '//*[contains(@class, "fitem")]//*[@data-fieldtype="local_address"]//*[@id="id_home" and @role="group"]'
        )->length);
        $this->assertSame('Home address', $this->attribute($page, '//*[@id="id_home"]', 'aria-label'));
        $this->assertSame('', $this->get_notice($page));
    }

    /**
     * Data for {@see self::test_value_is_drawn()}.
     *
     * @return array[] The value and some of the parts.
     */
    public static function value_provider(): array {
        return [
            'parts' => [self::PARTS, self::PARTS],
            'line' => ['Rua A, 1, 1000-205, PT', ['country' => 'PT', 'postcode' => '1000-205', 'street' => 'Rua A, 1']],
            'line of the default country' => [
                'Rua A, 1, 01310200', ['country' => 'BR', 'state' => 'SP', 'postcode' => '01310-200'],
            ],
            'null' => [null, ['country' => 'BR', 'postcode' => '', 'state' => '', 'street' => '']],
            'empty line' => ['', ['country' => 'BR', 'street' => '']],
        ];
    }

    /**
     * A stored line nobody posted is handed on as it was.
     */
    public function test_line_not_posted_stays_the_same_line(): void {
        $line = 'Rua A, 01310-200, bloco B';
        $form = $this->create_form(['value' => $line], ['submitbutton' => 'Save']);
        $this->assertSame($line, $form->get_data()->home);
        // The control: once posted, it is an address in parts.
        $this->assertSame('01310-200', $this->post(['value' => $line])->get_data()->home['postcode']);
    }

    /**
     * A frozen address is a text, and posts nothing.
     */
    public function test_frozen_address_is_text(): void {
        $line = 'Rua A & <b>B</b>, 1, BR';
        [, $page] = $this->draw(['value' => $line, 'freeze' => true]);
        $row = $page->query('//*[@data-fieldtype="local_address"]')->item(0);
        $this->assertStringContainsString($line, $row->textContent);
        $this->assertSame(0, $page->query('//*[starts-with(@name, "home")]')->length);

        $form = $this->create_form(['value' => $line, 'freeze' => true], ['home' => self::PARTS]);
        $this->assertSame($line, $form->get_data()->home);
        // The control: the same post to the same address, not frozen.
        $form = $this->create_form(['value' => $line], ['home' => self::PARTS]);
        $this->assertSame('São Paulo', $form->get_data()->home['city']);

        [, $page] = $this->draw(['value' => self::PARTS, 'freeze' => true]);
        $this->assertStringContainsString(self::LINE, $page->query('//*[@data-fieldtype="local_address"]')->item(0)->textContent);
    }

    /**
     * A required address is not the country alone, which is preset.
     */
    public function test_required_address(): void {
        $form = $this->post(['required' => true]);
        $this->assertFalse($form->is_validated());
        $this->assertSame(get_string('required'), $form->get_error());
        $this->assertTrue($this->post(['required' => true], ['street' => 'Rua A'])->is_validated());
        $this->assertTrue($this->post([])->is_validated());

        // Formslib's rule in the browser reads the box that has the element's name for id.
        [, $page] = $this->draw(['required' => true]);
        $this->assertSame('', $this->attribute($page, '//input[@id="home"]', 'value'));
        $this->assertFalse($page->query('//input[@id="home"]')->item(0)->hasAttribute('name'));
        [, $page] = $this->draw(['required' => true, 'value' => self::PARTS]);
        $this->assertSame('1', $this->attribute($page, '//input[@id="home"]', 'value'));
    }

    /**
     * The search needs the field, the site, the key and a person.
     *
     * @param bool $field Whether the field asks for it.
     * @param int $site Whether the site has it on.
     * @param string $key The browser key.
     * @param string $who 'user', 'guest' or 'nobody'.
     * @param bool $expected Whether it is offered.
     */
    #[DataProvider('google_provider')]
    public function test_google_is_offered(bool $field, int $site, string $key, string $who, bool $expected): void {
        $this->allow_google();
        set_config('google', $site, 'local_address');
        set_config('browserkey', $key, 'local_address');
        if ($who === 'guest') {
            $this->setGuestUser();
        } else if ($who === 'nobody') {
            $this->setUser(null);
        }
        $options = ['google' => $field];
        [, $page] = $this->draw(['options' => $options]);
        $this->assertSame($expected, $page->query('//button[@data-action="google"]')->length > 0);
        $config = $this->get_script_config($page);
        $this->assertSame([$expected, $expected ? 'test-browser-key' : ''], [$config['google'], $config['key']]);

        // A place is kept only from a form that offered the search.
        $place = self::PLACE + ['locatedfor' => $this->located_for()] + self::PARTS;
        $value = $this->post(['options' => $options], $place)->get_data()->home;
        $this->assertSame(
            $expected ? ['ChIJ_test-place', '-23.561', true] : ['', '', false],
            [$value['placeid'], $value['latitude'], $value['consent']]
        );
        $this->assertSame('Avenida Paulista', $value['street']);
    }

    /**
     * Data for {@see self::test_google_is_offered()}.
     *
     * @return array[] Field, site, key, who and the answer.
     */
    public static function google_provider(): array {
        return [
            'everything' => [true, 1, 'test-browser-key', 'user', true],
            'field without it' => [false, 1, 'test-browser-key', 'user', false],
            'site without it' => [true, 0, 'test-browser-key', 'user', false],
            'no key' => [true, 1, ' ', 'user', false],
            'guest' => [true, 1, 'test-browser-key', 'guest', false],
            'sign-up page' => [true, 1, 'test-browser-key', 'nobody', false],
        ];
    }

    /**
     * A place without the person's agreement, or without a point on Earth, is dropped.
     *
     * @param array $changes What differs from a good choice.
     */
    #[DataProvider('bad_place_provider')]
    public function test_bad_place_is_dropped(array $changes): void {
        $this->allow_google();
        $data = ['options' => ['google' => true]];
        $place = self::PLACE + ['locatedfor' => $this->located_for()] + self::PARTS;
        $this->assertSame('ChIJ_test-place', $this->post($data, $place)->get_data()->home['placeid']);
        $value = $this->post($data, $changes + $place)->get_data()->home;
        $this->assertSame(['', '', '', '', false], [
            $value['placeid'], $value['latitude'], $value['longitude'], $value['locatedfor'], $value['consent'],
        ]);
        $this->assertSame('1578', $value['number']);
    }

    /**
     * A place of Google's that is refused does not come back to the boxes, from where it would be posted as typed.
     */
    public function test_refused_place_does_not_become_typed(): void {
        $this->allow_google();
        $data = ['options' => ['google' => true, 'coordinates' => true], 'error' => 'Wrong'];
        $place = self::PLACE + ['locatedfor' => $this->located_for()] + self::PARTS;
        $latitude = '//*[@data-field="latitude"]';
        [, $page] = $this->draw($data, ['home' => ['consent' => '0'] + $place]);
        $this->assertSame('', $this->attribute($page, $latitude, 'value'));
        // The controls: the same place with its consent, and the same point typed.
        [, $page] = $this->draw($data, ['home' => $place]);
        $this->assertSame('-23.561', $this->attribute($page, $latitude, 'value'));
        [, $page] = $this->draw($data, ['home' => ['consent' => '0', 'placeid' => ''] + $place]);
        $this->assertSame('-23.561', $this->attribute($page, $latitude, 'value'));
    }

    /**
     * Data for {@see self::test_bad_place_is_dropped()}.
     *
     * @return array[] What differs.
     */
    public static function bad_place_provider(): array {
        return [
            'no consent' => [['consent' => '0']],
            'latitude out of range' => [['latitude' => '91']],
            'longitude is no number' => [['longitude' => '1e2']],
            'no longitude' => [['longitude' => '']],
        ];
    }

    /**
     * The key of the address a place is for is written by the server, from the parts the script saw.
     *
     * @param array $seen Parts the script saw that differ from the posted ones.
     * @param bool $same Whether the place is of the posted address.
     */
    #[DataProvider('located_for_provider')]
    public function test_located_for_is_the_key_of_what_the_script_saw(array $seen, bool $same): void {
        $this->allow_google();
        $changes = ['locatedfor' => $this->located_for($seen)] + self::PLACE + self::PARTS;
        $data = ['options' => ['google' => true]];
        $value = $this->post($data, $changes)->get_data()->home;
        $this->assertSame(address::from_parts($seen + self::PARTS)->location_key(), $value['locatedfor']);
        $this->assertSame($same, $value['locatedfor'] === address::from_parts($value)->location_key());

        // Shown again after an error, the notice says the same.
        [, $page] = $this->draw($data + ['error' => 'Wrong'], ['home' => $changes]);
        $this->assertSame($same ? 'building' : 'notlocated', $this->get_notice($page));
        $this->assertSame($changes['locatedfor'], $this->attribute($page, '//*[@data-field="locatedfor"]', 'value'));
    }

    /**
     * Data for {@see self::test_located_for_is_the_key_of_what_the_script_saw()}.
     *
     * @return array[] The parts and the answer.
     */
    public static function located_for_provider(): array {
        return [
            'the same' => [[], true],
            'case, accents and spelling' => [['city' => 'SAO PAULO', 'postcode' => '01310200'], true],
            'another number' => [['number' => '1'], false],
            'another street, in another script' => [['street' => 'улица Йошкина'], false],
        ];
    }

    /**
     * What the script did not write is no key.
     */
    public function test_malformed_located_for_is_no_key(): void {
        $this->allow_google();
        $data = ['options' => ['google' => true]];
        foreach (['', '{', '"text"', '{"city":"' . str_repeat('a', 5000) . '"}'] as $text) {
            $value = $this->post($data, ['locatedfor' => $text] + self::PLACE + self::PARTS)->get_data()->home;
            $this->assertSame(['ChIJ_test-place', ''], [$value['placeid'], $value['locatedfor']], $text);
        }
    }

    /**
     * Coordinates are typed only where the field lets them.
     */
    public function test_typed_coordinates(): void {
        $typed = ['latitude' => '-23,5612', 'longitude' => ' -46.6564 '] + self::PARTS;
        [, $page] = $this->draw(['options' => ['coordinates' => true]]);
        $this->assertSame(2, $page->query('//input[@type="text" and (@data-field="latitude" or @data-field="longitude")]')->length);
        $value = $this->post(['options' => ['coordinates' => true]], $typed)->get_data()->home;
        $this->assertSame(['-23.561', '-46.656', '', false], [
            $value['latitude'], $value['longitude'], $value['placeid'], $value['consent'],
        ]);
        $this->assertSame(address::from_parts(self::PARTS)->location_key(), $value['locatedfor']);

        [, $page] = $this->draw([]);
        $this->assertSame(0, $page->query('//input[@type="text" and @data-field]')->length);
        $value = $this->post([], $typed)->get_data()->home;
        $this->assertSame(['', ''], [$value['latitude'], $value['longitude']]);
    }

    /**
     * Wrong coordinates are an error, and come back as they were typed.
     */
    public function test_wrong_coordinates_are_an_error(): void {
        $data = ['options' => ['coordinates' => true]];
        $good = ['latitude' => '-23.5', 'longitude' => '-46.6'] + self::PARTS;
        $this->assertTrue($this->post($data, $good)->is_validated());
        foreach ([['latitude' => '100'], ['longitude' => ''], ['latitude' => 'south']] as $changes) {
            $form = $this->post($data, $changes + $good);
            $this->assertFalse($form->is_validated());
            $this->assertSame(get_string('errorcoordinates', 'local_address'), $form->get_error());
        }
        // Alone they would be lost: the point is kept with its address.
        $form = $this->post($data, ['country' => 'BR', 'latitude' => '-23.5', 'longitude' => '-46.6']);
        $this->assertFalse($form->is_validated());
        $this->assertSame(get_string('errorcoordinatesalone', 'local_address'), $form->get_error());
        $this->assertTrue($this->post($data, ['country' => 'BR', 'latitude' => '', 'longitude' => ''])->is_validated());
        $data += ['value' => self::PARTS];
        $data['options']['location'] = new location(location::LOCATED, -23.561, -46.656, 'building', 'manual');
        [, $page] = $this->draw($data, ['home' => ['latitude' => 'south'] + $good]);
        $this->assertSame('south', $this->attribute($page, '//*[@data-field="latitude"]', 'value'));
        // What is in the boxes is not where the address is.
        $this->assertSame('notlocated', $this->get_notice($page));
        [, $page] = $this->draw($data + ['error' => 'Wrong'], ['home' => $good]);
        $this->assertSame('manual', $this->get_notice($page));
    }

    /**
     * A known address says how well it is located, never where: the library copies that with its own dates.
     */
    public function test_suggestions_carry_no_location(): void {
        $known = [
            'label' => 'West <campus>',
            'note' => 'Used by 14 groups',
            'parts' => self::PARTS + ['secret' => 'x'],
            'accuracy' => 'building',
            'secret' => 'x',
        ] + self::PLACE;
        $data = ['options' => ['suggestions' => [
            'west' => $known,
            'typed' => ['accuracy' => 'typed'] + $known,
            'odd' => ['accuracy' => 'odd', 'label' => null, 'note' => null] + $known,
        ]]];
        [, $page] = $this->draw($data);
        $suggestions = $this->get_script_config($page)['suggestions'];
        $expected = ['label' => 'West <campus>', 'note' => 'Used by 14 groups', 'parts' => self::PARTS, 'accuracy' => 'building'];
        $this->assertSame([
            $expected,
            array_merge($expected, ['accuracy' => 'typed']),
            array_merge($expected, ['label' => self::LINE, 'note' => '', 'accuracy' => '']),
        ], $suggestions);
        $this->assertStringNotContainsString('-23.561', $page->document->saveHTML());
        $this->assertStringNotContainsString('ChIJ_test-place', $page->document->saveHTML());
    }

    /**
     * The point of a known address, posted by hand, is not taken: neither as typed nor as Google's.
     */
    public function test_point_of_a_suggestion_is_refused(): void {
        $suggestion = ['label' => 'West campus', 'parts' => self::PARTS, 'accuracy' => 'building'];
        $data = ['options' => ['suggestions' => [$suggestion + self::PLACE]]];
        $place = self::PLACE + ['locatedfor' => $this->located_for()] + self::PARTS;
        $nowhere = ['', '', '', '', false];
        $read = fn(array $data, array $post): array => array_values(array_intersect_key(
            $this->post($data, $post)->get_data()->home,
            array_flip(['placeid', 'latitude', 'longitude', 'locatedfor', 'consent'])
        ));
        $this->assertSame($nowhere, $read($data, $place));
        $this->assertSame($nowhere, $read($data, ['placeid' => ''] + $place));

        // The controls: the same posts where the field offers the search, and where it lets coordinates be typed.
        $this->allow_google();
        $data['options'] += ['google' => true, 'coordinates' => true];
        $this->assertSame(['ChIJ_test-place', '-23.561'], array_slice($read($data, $place), 0, 2));
        $this->assertSame(['', '-23.561'], array_slice($read($data, ['placeid' => ''] + $place), 0, 2));
    }

    /**
     * What the first notice says.
     *
     * @param array $options Options of the element.
     * @param array $parts Parts that differ from PARTS.
     * @param string $expected Name of the notice.
     */
    #[DataProvider('notice_provider')]
    public function test_first_notice(array $options, array $parts, string $expected): void {
        [, $page] = $this->draw(['value' => $parts + self::PARTS, 'options' => $options]);
        $this->assertSame($expected, $this->get_notice($page));
        $config = $this->get_script_config($page);
        $this->assertSame($expected, $config['notice']);
        $located = !in_array($expected, ['notlocated', 'removed', ''], true);
        $this->assertSame($located, $config['located']);
        // Whatever there is may be removed.
        $remove = $page->query('//*[@data-region="notice"]//button[@data-action="remove"]')->length;
        $this->assertSame($located ? 1 : 0, $remove);
    }

    /**
     * Data for {@see self::test_first_notice()}.
     *
     * @return array[] Options, parts and the notice.
     */
    public static function notice_provider(): array {
        $located = fn(string $accuracy, string $provider): array => [
            'location' => new location(location::LOCATED, -23.561, -46.656, $accuracy, $provider),
        ];
        return [
            'building' => [$located('building', 'google'), [], 'building'],
            'street' => [$located('street', 'google'), [], 'street'],
            'street without a number' => [$located('street', 'google'), ['number' => ''], 'avenue'],
            'postcode' => [$located('postcode', 'table'), [], 'postcode'],
            'coordinates' => [$located('building', 'manual'), [], 'manual'],
            'city' => [['location' => new location(location::CITY, -23.5, -46.6, 'city', 'table')], [], 'city'],
            'expired' => [['location' => new location(location::EXPIRED)], [], 'notlocated'],
            'not located' => [['location' => new location(location::NOT_LOCATED)], [], 'notlocated'],
            'removed' => [['location' => new location(location::REMOVED)], [], 'removed'],
            'nothing known' => [[], [], ''],
        ];
    }

    /**
     * After an error, the stored location is not claimed for another address.
     */
    public function test_stored_location_is_not_of_an_edited_address(): void {
        $data = [
            'value' => self::PARTS,
            'error' => 'Wrong',
            'options' => ['location' => new location(location::LOCATED, -23.561, -46.656, 'building', 'google')],
        ];
        [, $page] = $this->draw($data, ['home' => ['complement' => 'Flat 1'] + self::PARTS]);
        $this->assertSame('building', $this->get_notice($page));
        [, $page] = $this->draw($data, ['home' => ['street' => 'Rua Augusta'] + self::PARTS]);
        $this->assertSame('notlocated', $this->get_notice($page));
    }

    /**
     * Without JavaScript a location is removed, and used again, with a check box.
     */
    public function test_remove_and_restore(): void {
        $located = ['location' => new location(location::LOCATED, -23.561, -46.656, 'building', 'google')];
        $data = ['value' => self::PARTS, 'options' => $located];
        [, $page] = $this->draw($data);
        $this->assertSame(1, $page->query('//label[@for="id_home_remove"]')->length);
        $this->assertSame(0, $page->query('//label[@for="id_home_restore"]')->length);
        $value = $this->post($data)->get_data()->home;
        $this->assertSame([false, false], [$value['remove'], $value['restore']]);
        $value = $this->post($data, ['remove' => '1'])->get_data()->home;
        $this->assertSame([true, false], [$value['remove'], $value['restore']]);
        [, $page] = $this->draw($data + ['error' => 'Wrong'], ['home' => ['remove' => '1'] + self::PARTS]);
        $this->assertSame('removed', $this->get_notice($page));

        $data['options'] = ['location' => new location(location::REMOVED)];
        [, $page] = $this->draw($data);
        $this->assertSame(1, $page->query('//label[@for="id_home_restore"]')->length);
        $value = $this->post($data, ['restore' => '1'])->get_data()->home;
        $this->assertSame([false, true], [$value['remove'], $value['restore']]);
        [, $page] = $this->draw($data + ['error' => 'Wrong'], ['home' => ['restore' => '1'] + self::PARTS]);
        $this->assertSame('restored', $this->get_notice($page));

        // Removed and taken back in the same visit, the stored location was never lost.
        $data['options'] = $located;
        [, $page] = $this->draw($data + ['error' => 'Wrong'], ['home' => ['restore' => '1'] + self::PARTS]);
        $this->assertSame('building', $this->get_notice($page));
    }

    /**
     * Only typed coordinates come back to the boxes, and emptying them removes them.
     */
    public function test_stored_coordinates_in_the_boxes(): void {
        $data = ['value' => self::PARTS, 'options' => ['coordinates' => true]];
        $data['options']['location'] = new location(location::LOCATED, -23.561, -46.656, 'building', 'google');
        $value = $this->post($data)->get_data()->home;
        $this->assertSame(['', '', false], [$value['latitude'], $value['longitude'], $value['remove']]);

        $data['options']['location'] = new location(location::LOCATED, -23.561, -46.656, 'building', 'manual');
        $value = $this->post($data)->get_data()->home;
        $this->assertSame(['-23.561', '-46.656', false], [$value['latitude'], $value['longitude'], $value['remove']]);
        $emptied = ['latitude' => '', 'longitude' => ''];
        $this->assertTrue($this->post($data, $emptied)->get_data()->home['remove']);
        // A new address loses the old point without being told never to be located.
        $this->assertFalse($this->post($data, $emptied + ['street' => 'Rua Augusta'])->get_data()->home['remove']);
        // Whoever asks for the location again has not removed it, and a form without the boxes says nothing of them.
        $this->assertFalse($this->post($data, $emptied + ['restore' => '1'])->get_data()->home['remove']);
        $this->assertFalse($this->post($data, ['latitude' => null, 'longitude' => null])->get_data()->home['remove']);

        // After an error elsewhere the boxes are still empty, and the page says what that does.
        $data['error'] = 'Wrong';
        [, $page] = $this->draw($data, ['home' => $emptied + self::PARTS]);
        $this->assertSame('removed', $this->get_notice($page));
        $posted = $this->get_posted($page)['home'];
        $this->assertSame(['', '', '1'], [$posted['latitude'], $posted['longitude'], $posted['remove']]);
        [, $page] = $this->draw($data, ['home' => $emptied + ['restore' => '1'] + self::PARTS]);
        $this->assertSame('manual', $this->get_notice($page));
        $this->assertSame('-23.561', $this->get_posted($page)['home']['latitude']);
    }

    /**
     * Typed coordinates stay when the address changes, and the page asks to look at them.
     */
    public function test_typed_coordinates_outlive_the_address(): void {
        $data = ['value' => self::PARTS, 'options' => [
            'coordinates' => true,
            'location' => new location(location::LOCATED, -23.561, -46.656, 'building', 'manual'),
        ]];
        $value = $this->post($data, ['street' => 'Rua Augusta'])->get_data()->home;
        $this->assertSame(['-23.561', '-46.656', false], [$value['latitude'], $value['longitude'], $value['remove']]);

        $data['error'] = 'Wrong';
        $point = ['latitude' => '-23.561', 'longitude' => '-46.656'];
        $moved = ['street' => 'Rua Augusta'] + $point + self::PARTS;
        [, $page] = $this->draw($data, ['home' => $moved]);
        $this->assertSame('moved', $this->get_notice($page));
        $this->assertSame(1, $page->query('//*[@data-region="notice"]//button[@data-action="clear"]')->length);
        $this->assertSame('-23.561', $this->get_posted($page)['home']['latitude']);
        $config = $this->get_script_config($page);
        $this->assertSame([true, false], [$config['located'], $config['manual']]);
        // The controls: the stored address, and other coordinates for the new one.
        [, $page] = $this->draw($data, ['home' => $point + self::PARTS]);
        $this->assertSame('manual', $this->get_notice($page));
        $this->assertTrue($this->get_script_config($page)['manual']);
        [, $page] = $this->draw($data, ['home' => ['latitude' => '-23.5'] + $moved]);
        $this->assertSame('manual', $this->get_notice($page));
    }

    /**
     * The search is offered beside the parts, whatever is known of the address.
     */
    public function test_search_is_offered_in_every_state(): void {
        $this->allow_google();
        $offer = '//*[@data-region="start"]//button[@data-action="google"]';
        $statuses = [location::LOCATED, location::CITY, location::EXPIRED, location::NOT_LOCATED, location::REMOVED];
        foreach ($statuses as $status) {
            $known = in_array($status, [location::LOCATED, location::CITY], true);
            $location = $known ? new location($status, -23.5, -46.6, 'postcode', 'table') : new location($status);
            $data = ['value' => self::PARTS, 'options' => ['google' => true, 'location' => $location]];
            [, $page] = $this->draw($data);
            $this->assertSame(1, $page->query($offer)->length, $status);
            $data['options']['google'] = false;
            [, $page] = $this->draw($data);
            $this->assertSame(0, $page->query('//button[@data-action="google"]')->length, $status);
        }
    }

    /**
     * A distance is said to be measured from the postcode only where a table locates postcodes.
     */
    public function test_notice_of_the_postcode_promises_no_distance_without_a_table(): void {
        global $DB;
        $promise = get_string('noticefilled_distance', 'local_address');
        $nothing = get_string('noticefilled_text', 'local_address');
        $read = function (bool $distance): array {
            [, $page] = $this->draw(['options' => ['distancenotice' => $distance]]);
            return array_map(
                fn(string $kind): string => $page->query('//template[@data-notice="' . $kind . '"]')->item(0)->textContent,
                ['filled', 'searched']
            );
        };
        $postcode = [
            'country' => 'PT', 'postcode' => '1000001', 'latitude' => 38.7, 'longitude' => -9.1, 'spread' => 0,
            'source' => 'Test', 'timeimported' => 1,
        ];
        $DB->insert_record('local_address_postcode', (object) $postcode);
        [$filled, $searched] = $read(true);
        $this->assertStringNotContainsString($promise, $filled . $searched);
        $this->assertStringContainsString($nothing, $filled);
        $this->assertStringNotContainsString($nothing, $searched);

        $DB->insert_record('local_address_postcode', (object) (['country' => 'BR', 'postcode' => '01310200'] + $postcode));
        [$filled, $searched] = $read(true);
        $this->assertStringContainsString($promise, $filled);
        $this->assertStringContainsString($promise, $searched);
        // A field that measures nothing says nothing of it.
        $this->assertStringNotContainsString($promise, implode($read(false)));
    }

    /**
     * Without JavaScript the state is typed, so that it can be one of the country chosen in the same form.
     */
    public function test_state_takes_any_country(): void {
        $used = '//*[@data-part="state" and not(@disabled) and not(@hidden)]';
        $optional = '//*[@data-region="optional" and not(@hidden)]';
        [, $page] = $this->draw(['value' => self::PARTS]);
        $this->assertSame(1, $page->query($used)->length);
        $this->assertSame('input', $page->query($used)->item(0)->nodeName);
        $this->assertSame('SP', $this->get_posted($page)['home']['state']);
        $this->assertSame(0, $page->query($optional)->length);
        $value = $this->post(['value' => self::PARTS], ['country' => 'US', 'state' => 'California'])->get_data()->home;
        $this->assertSame('California', $value['state']);

        [, $page] = $this->draw(['value' => ['country' => 'PT', 'state' => 'Lisboa'] + self::PARTS]);
        $this->assertSame('Lisboa', $this->get_posted($page)['home']['state']);
        $this->assertSame(1, $page->query($optional)->length);

        // The script has what it needs to use the list instead.
        $this->assertSame(1, $page->query('//select[@data-part="state" and @data-list]')->length);
        $config = $this->get_script_config($page);
        $this->assertContains('SP', $config['states']['BR']);
        $this->assertSame(['BR'], $config['needpostcode']);
    }

    /**
     * A country the site left out of its list is not lost by whoever has it.
     */
    public function test_country_out_of_the_list_is_kept(): void {
        set_config('allcountrycodes', 'BR,US');
        get_string_manager()->reset_caches();
        [, $page] = $this->draw(['value' => ['country' => 'PT', 'state' => ''] + self::PARTS]);
        $this->assertSame(0, $page->query('//select[@data-part="country"]/option[@value="FR"]')->length);
        $this->assertSame('PT', $this->get_posted($page)['home']['country']);
    }

    /**
     * Two addresses of one page, and one in a dialogue, share no id, and every label has its control.
     *
     * @param array $attributes Attributes of the form.
     */
    #[DataProvider('attributes_provider')]
    public function test_ids_and_labels(array $attributes): void {
        $options = ['coordinates' => true, 'location' => new location(location::REMOVED)];
        [, $page] = $this->draw(['names' => ['home', 'work'], 'value' => self::PARTS, 'options' => $options], null, $attributes);
        $this->assertSame(2, $page->query('//*[@data-region="local_address-element"]')->length);
        $ids = [];
        foreach ($page->query('//*[@id]') as $node) {
            $ids[] = $node->getAttribute('id');
        }
        $this->assertSame([], array_diff_assoc($ids, array_unique($ids)));
        $labels = $page->query('//*[@data-region="local_address-element"]//label');
        $this->assertGreaterThan(20, $labels->length);
        foreach ($labels as $label) {
            $this->assertContains($label->getAttribute('for'), $ids);
        }
        foreach ($page->query('//*[@data-part and not(@disabled)]') as $control) {
            $this->assertSame(1, $page->query('//label[@for="' . $control->getAttribute('id') . '"]')->length);
        }
    }

    /**
     * Data for {@see self::test_ids_and_labels()}.
     *
     * @return array[] The attributes.
     */
    public static function attributes_provider(): array {
        return ['page' => [[]], 'dialogue' => [['data-random-ids' => 1]]];
    }

    /**
     * An error marks the parts that caused it.
     */
    public function test_error_marks_the_parts(): void {
        $wrong = ['home' => ['state' => 'RJ', 'number' => ''] + self::PARTS];
        [, $page] = $this->draw(['error' => 'Number: missing'], $wrong);
        $marked = [];
        foreach ($page->query('//*[@aria-invalid="true" and not(@disabled)]') as $control) {
            $marked[] = $control->getAttribute('data-part');
            $this->assertSame('id_error_home', $control->getAttribute('aria-describedby'));
        }
        $this->assertSame(['state', 'number'], $marked);
        $this->assertStringContainsString('Number: missing', $page->query('//*[@id="id_error_home"]')->item(0)->textContent);
        $this->assertSame('id_error_home', $this->attribute($page, '//*[@id="id_home"]', 'aria-describedby'));

        [, $page] = $this->draw([], $wrong);
        $this->assertSame(0, $page->query('//*[@aria-invalid]')->length);
    }

    /**
     * What people write is text everywhere.
     */
    public function test_values_and_label_are_escaped(): void {
        $text = '"><i data-bad="1">&';
        $suggestion = ['label' => $text, 'note' => $text, 'parts' => ['street' => $text]];
        [, $page] = $this->draw([
            // Formslib's labels arrive escaped.
            'label' => s('Q&A < 3'),
            'value' => ['street' => $text, 'city' => $text] + self::PARTS,
            'options' => ['suggestions' => [$suggestion]],
        ]);
        $this->assertSame(0, $page->query('//*[@data-bad]')->length);
        $this->assertSame('Q&A < 3', $this->attribute($page, '//*[@id="id_home"]', 'aria-label'));
        $this->assertSame($text, $this->get_posted($page)['home']['street']);
        $this->assertSame($text, $this->get_script_config($page)['suggestions'][0]['label']);
    }

    /**
     * The page tells the script nothing beyond what it reads.
     */
    public function test_script_config_is_a_closed_list(): void {
        $this->allow_google();
        set_config('serverkey', 'test-server-key', 'local_address');
        [$form, $page] = $this->draw(['options' => ['google' => true]]);
        $config = $this->get_script_config($page);
        $source = file_get_contents(__DIR__ . '/../../amd/src/address.js');
        foreach (array_keys($config) as $key) {
            $this->assertMatchesRegularExpression('/\bconfig\.' . $key . '\b/', $source, $key);
        }
        $this->assertStringNotContainsString('test-server-key', $form->render());
        $this->assertTrue($config['viacep']);
        set_config('viacep', 0, 'local_address');
        [, $page] = $this->draw([]);
        $this->assertFalse($this->get_script_config($page)['viacep']);
    }

    /**
     * Every notice and button the script names is drawn by the server, and the reverse.
     */
    public function test_script_and_templates_agree(): void {
        $this->allow_google();
        $options = ['google' => true, 'coordinates' => true];
        [, $page] = $this->draw(['options' => $options]);
        $source = file_get_contents(__DIR__ . '/../../amd/src/address.js');

        $notices = [];
        foreach ($page->query('//template[@data-notice]') as $template) {
            $notices[] = $template->getAttribute('data-notice');
        }
        preg_match_all("/setNotice\\(([^;]*)\\);/", $source, $calls);
        preg_match_all("/^    (?:setNotice|getNotice|getLocatedNotice)\\([a-z]*\\) \\{\\n(.*?)^    \\}/ms", $source, $methods);
        $this->assertCount(3, $methods[1]);
        preg_match_all("/'([a-z]+)'/", implode(' ', [...$calls[1], ...$methods[1]]), $named);
        // What is only compared there: a status of the lookup, an accuracy, a part, a field and regions.
        $named = array_diff(array_unique($named[1]), ['failed', 'typed', 'number', 'restore', 'button', 'notice']);
        $this->assertSame([], array_values(array_diff($named, $notices)));
        // The others are named by how exact a location is, or by the server alone.
        $this->assertEqualsCanonicalizing(['building', 'postcode', 'city'], array_values(array_diff($notices, $named)));

        $actions = [];
        foreach ($page->query('//button[@data-action]') as $button) {
            $actions[] = $button->getAttribute('data-action');
        }
        preg_match_all("/case '([a-z]+)':/", $source, $handled);
        $this->assertEqualsCanonicalizing(array_values(array_unique($actions)), $handled[1]);
    }

    /**
     * Google's name is never translated.
     */
    public function test_google_attribution(): void {
        $this->allow_google();
        [, $page] = $this->draw(['options' => ['google' => true]]);
        $attribution = $page->query('//*[@data-region="panel"]//*[@translate="no"]');
        $this->assertSame(1, $attribution->length);
        $this->assertSame('Google Maps', trim($attribution->item(0)->textContent));
    }
}
