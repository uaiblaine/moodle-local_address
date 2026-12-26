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

namespace local_address;

use local_address\local\country;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests of an address, its line and its rules.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(address::class)]
#[CoversClass(country::class)]
final class address_test extends \advanced_testcase {
    /** @var string[] A Brazilian address. */
    private const HOME = [
        'country' => 'BR',
        'postcode' => '01310-200',
        'state' => 'SP',
        'city' => 'São Paulo',
        'district' => 'Bela Vista',
        'street' => 'Avenida Paulista',
        'number' => '1578',
        'complement' => 'Flat 42',
    ];

    /**
     * The line of an address, with every part and with the optional ones absent.
     *
     * @return void
     */
    public function test_the_line_of_an_address(): void {
        $this->assertSame(
            'Avenida Paulista, 1578, Flat 42 - Bela Vista, São Paulo - SP, 01310-200, BR',
            address::from_parts(self::HOME)->to_line()
        );
        $this->assertSame(
            'Avenida Paulista, 1578, São Paulo - SP, 01310-200, BR',
            address::from_parts(['district' => '', 'complement' => ''] + self::HOME)->to_line()
        );
        $this->assertSame(
            'Rua do Carmo, 5, Lisboa, 1200-093, PT',
            address::from_parts([
                'country' => 'pt', 'postcode' => '1200-093', 'city' => 'Lisboa', 'street' => 'Rua do Carmo', 'number' => '5',
            ])->to_line()
        );
        // The country a form starts with is no address.
        $this->assertSame('', address::from_parts(['country' => 'BR'])->to_line());
        $this->assertTrue(address::from_parts([], 'BR')->is_empty());
    }

    /**
     * What is recognised in a line that came with nothing else.
     *
     * @param string $line The line.
     * @param string $country The country of the field.
     * @param string[] $expected Country, postcode, state, city and street.
     * @return void
     */
    #[DataProvider('lines')]
    public function test_reading_a_line(string $line, string $country, array $expected): void {
        $address = address::from_line($line, $country);
        $this->assertSame($expected, [
            $address->get('country'), $address->get('postcode'), $address->get('state'), $address->get('city'),
            $address->get('street'),
        ]);
    }

    /**
     * Lines and what they say.
     *
     * @return array[] Name => line, country, expected parts.
     */
    public static function lines(): array {
        return [
            'whole' => [
                'Avenida Paulista, 1578, Flat 42 - Bela Vista, São Paulo - SP, 01310-200, BR', '',
                ['BR', '01310-200', 'SP', 'São Paulo', 'Avenida Paulista, 1578, Flat 42 - Bela Vista'],
            ],
            'a state that is also a country, in Brazil' => [
                'Avenida Beira Mar, 10, Aracaju, SE', 'BR',
                ['BR', '', 'SE', '', 'Avenida Beira Mar, 10, Aracaju'],
            ],
            'a country that is also a state, in Brazil' => [
                'Calle Mayor, 5, Barcelona, ES', 'BR',
                ['BR', '', 'ES', '', 'Calle Mayor, 5, Barcelona'],
            ],
            'the same letters elsewhere' => ['Storgatan 10, Lund, SE', 'PT', ['SE', '', '', '', 'Storgatan 10, Lund']],
            'a state after a dash, with no postcode' => [
                'Rua das Flores, 10 - Centro, Belém - PA, BR', '',
                ['BR', '', 'PA', 'Belém', 'Rua das Flores, 10 - Centro'],
            ],
            'a city after a dash' => [
                'Rua das Flores, 10 - Centro - Belém - PA', 'BR',
                ['BR', '', 'PA', 'Belém', 'Rua das Flores, 10 - Centro'],
            ],
            'a line with no comma' => [
                'Rua das Flores 10 - Centro - Belém - PA', 'BR',
                ['BR', '', 'PA', 'Belém', 'Rua das Flores 10 - Centro'],
            ],
            'a number before the state' => ['Rua das Flores, 10 - PA', 'BR', ['BR', '', 'PA', '', 'Rua das Flores, 10']],
            'letters that are no state' => [
                'Rua das Flores, 10, Belém - XX', 'BR',
                ['BR', '', '', '', 'Rua das Flores, 10, Belém - XX'],
            ],
            'the postcode in the middle' => [
                'Rua A, 10, 49010-020, Aracaju - SE', 'BR',
                ['BR', '49010-020', 'SE', 'Aracaju', 'Rua A, 10'],
            ],
            'the postcode among words' => [
                'Rua A 10 01310-200 fundos', 'BR',
                ['BR', '01310-200', 'SP', '', 'Rua A 10 fundos'],
            ],
            'the postcode in digits' => ['Rua A, 10, 49010020', 'BR', ['BR', '49010-020', 'SE', '', 'Rua A, 10']],
            'the state of the line, not the one of its postcode' => [
                'Rua A, 10, Santos - SP, 20040-002', 'BR',
                ['BR', '20040-002', 'SP', 'Santos', 'Rua A, 10'],
            ],
            'a number as long as a postcode before it' => [
                'Lote 12345678, Rua A, 49010-020', 'BR',
                ['BR', '49010-020', 'SE', '', 'Lote 12345678, Rua A'],
            ],
            'digits that are longer than a postcode' => ['Conta 123456789', 'BR', ['BR', '', '', '', 'Conta 123456789']],
            'another country' => [
                'Rua do Carmo, 5, Lisboa, 1200-093, PT', 'BR',
                ['PT', '1200-093', '', '', 'Rua do Carmo, 5, Lisboa'],
            ],
            'letters that are no country' => ['Rua A, 10, XX', 'BR', ['BR', '', '', '', 'Rua A, 10, XX']],
            'nothing known' => ['Perto da praça', '', ['', '', '', '', 'Perto da praça']],
            'the United States' => [
                '123 Main St, Springfield, IL 62704', 'US',
                ['US', '62704', 'IL', '', '123 Main St, Springfield'],
            ],
            'the United States, no comma before the state' => [
                '123 Main St, Springfield IL 62704-1234, US', 'BR',
                ['US', '62704-1234', 'IL', '', '123 Main St, Springfield'],
            ],
            'a city that ends like a state' => [
                '1 Main St, Camp IL, 62704, US', '',
                ['US', '62704', '', '', '1 Main St, Camp IL'],
            ],
            'a state that is also a country, in the United States' => [
                '500 Oak Ave, Los Angeles, CA', 'US',
                ['US', '', 'CA', '', '500 Oak Ave, Los Angeles'],
            ],
            'that state with its country' => [
                '500 Oak Ave, Los Angeles, CA, US', 'BR',
                ['US', '', 'CA', '', '500 Oak Ave, Los Angeles'],
            ],
            'the same letters where they are no state' => [
                '10 King St, Toronto, M5V 2T6, CA', 'BR',
                ['CA', 'M5V 2T6', '', '', '10 King St, Toronto'],
            ],
            'Canada, the province before the postcode' => [
                '10 King St, Toronto ON M5V2T6', 'CA',
                ['CA', 'M5V2T6', '', '', '10 King St, Toronto ON'],
            ],
            'the United Kingdom' => ['10 Downing St, London SW1A 2AA', 'GB', ['GB', 'SW1A 2AA', '', '', '10 Downing St, London']],
            'Portugal' => ['Rua do Carmo 5, Lisboa 1200-093', 'PT', ['PT', '1200-093', '', '', 'Rua do Carmo 5, Lisboa']],
            'Argentina' => ['Av. Corrientes 1234, CABA C1043AAZ', 'AR', ['AR', 'C1043AAZ', '', '', 'Av. Corrientes 1234, CABA']],
            'Argentina, the old way' => ['Av. Colón 55, Córdoba, 5000', 'AR', ['AR', '5000', '', '', 'Av. Colón 55, Córdoba']],
            'Australia' => ['1 George St, Sydney NSW 2000', 'AU', ['AU', '2000', '', '', '1 George St, Sydney NSW']],
            'a country with no shape' => [
                '10 Rue de la Paix, Paris 75002', 'FR',
                ['FR', '75002', '', '', '10 Rue de la Paix, Paris'],
            ],
            'letters before the digits' => [
                'Triq A, 5, Valletta, VLT 1117', 'MT',
                ['MT', 'VLT 1117', '', '', 'Triq A, 5, Valletta'],
            ],
            'a building that is no postcode' => ['Main Street, Building 4', 'FR', ['FR', '', '', '', 'Main Street, Building 4']],
            'a building where postcodes have a shape' => [
                'Main Street, Building 4000A', 'US',
                ['US', '', '', '', 'Main Street, Building 4000A'],
            ],
        ];
    }

    /**
     * The line of a valid address comes back from the parts that are read in it, letter by letter.
     *
     * The parts are the ones that make a reader stumble: separators, letters and digits where another part has them.
     *
     * @return void
     */
    public function test_a_line_goes_both_ways(): void {
        $long = fn(int $length): string => \core_text::substr(str_repeat('Rua São João, 5 - ', 20), 0, $length - 1) . 'x';
        $name = str_repeat('Vila Nova - ', 8) . 'Bela';
        $region = str_repeat('Alta e Baixa ', 4) . 'Bela';
        $shared = [
            'street' => ['Avenida Paulista', 'Rua A - B, C', 'Lote 12345678', 'Rua,', $long(150), $long(255)],
            'number' => ['1578', 's/n', '12 - 14'],
            'complement' => ['', 'Flat 42', 'Bloco SP, 3', $long(100)],
            'district' => ['', 'Bela Vista', 'Vila A - B', $long(100)],
        ];
        $towns = [
            'BR' => [['São Paulo', 'SP', '01310-200'], ['Embu - Guaçu', 'SP', '06900-000'], [$name, 'SE', '49010-020']],
            'US' => [['Los Angeles', 'CA', '90012'], ['Camp IL', '', '62704'], ['Washington', 'DC', ''], [$name, 'IL', '62704']],
            'CA' => [['Toronto', 'ON', 'M5V 2T6'], [$name, $region, '']],
            'PT' => [['Lisboa', '', '1200-093'], ['Lisboa', 'Lisboa', '']],
            'GB' => [['London', '', 'SW1A 2AA']],
            'MT' => [['Valletta', '', 'VLT 1117']],
            'NL' => [['Amsterdam', 'Noord-Holland', '1012 AB']],
            'FR' => [['Paris', '', '75002'], ['Embu - Guaçu', '', ''], [$name, $region, '75002']],
        ];
        $count = 0;
        foreach ($towns as $country => $list) {
            foreach ($list as [$city, $state, $postcode]) {
                foreach ($shared['street'] as $street) {
                    foreach ($shared['number'] as $number) {
                        foreach ($shared['complement'] as $complement) {
                            foreach ($shared['district'] as $district) {
                                $address = address::from_parts(compact(array_keys(address::PARTS)));
                                $this->assertSame([], $address->validate());
                                $line = $address->to_line();
                                $this->assertSame($line, address::from_line($line, $count % 2 ? $country : '')->to_line());
                                $count++;
                            }
                        }
                    }
                }
            }
        }
        $this->assertSame(17 * 6 * 3 * 4 * 4, $count);
        // A comma in the name of a city moves its beginning to the street, and the line stays.
        $line = address::from_parts(['city' => 'A, SP'] + self::HOME)->to_line();
        $this->assertSame($line, address::from_line($line)->to_line());
        $read = address::from_line(address::from_parts(self::HOME)->to_line());
        $this->assertSame(['São Paulo', 'SP', '01310-200'], [$read->get('city'), $read->get('state'), $read->get('postcode')]);
    }

    /**
     * A line longer than a street is parted, and one with nowhere to part it keeps its first 255 letters.
     *
     * @return void
     */
    public function test_a_long_line(): void {
        $parts = [
            'country' => 'FR', 'city' => str_repeat('c', 100), 'district' => str_repeat('d', 100),
            'street' => str_repeat('s', 100), 'number' => '5', 'postcode' => '75002',
        ];
        $address = address::from_parts($parts);
        $this->assertSame($address->to_line(), address::from_line($address->to_line())->to_line());
        $this->assertSame($parts['city'], address::from_line($address->to_line())->get('city'));

        $this->assertSame(str_repeat('é', 255), address::from_line(str_repeat('é', 255))->get('street'));
        $this->assertSame(str_repeat('é', 255), address::from_line(str_repeat('é', 256))->get('street'));
        // Separators everywhere, and too long for every part together.
        $this->assertStringStartsWith(
            address::from_line(str_repeat('a, b - ', 300))->get('street'),
            str_repeat('a, b - ', 300)
        );
    }

    /**
     * What is posted is text on one line, bounded, whatever it was.
     *
     * @return void
     */
    public function test_parts_are_clean(): void {
        $address = address::from_parts([
            'street' => "  Rua\r\n\tdas\x00 Flores\x07 ",
            'number' => ['10'],
            'complement' => str_repeat('é', 150),
            'district' => new \stdClass(),
            'city' => "Bel\xE9m",
            'country' => 'BRA',
            'unknown' => 'x',
        ]);
        $this->assertSame('Rua das Flores', $address->get('street'));
        $this->assertSame('', $address->get('number'));
        $this->assertSame(str_repeat('é', 100), $address->get('complement'));
        $this->assertSame('', $address->get('district'));
        $this->assertTrue(mb_check_encoding($address->to_line(), 'UTF-8'));
        // Cut to two letters, as a code is.
        $this->assertSame('BR', $address->get('country'));
        $this->assertSame(array_keys(address::PARTS), array_keys($address->get_parts()));
        $this->assertSame('Rua A Rua B', address::clean_line(" Rua A\nRua B\0"));
    }

    /**
     * A postcode is checked against its country and its state.
     *
     * @return void
     */
    public function test_validation(): void {
        $errors = fn(array $changes): array => array_keys(address::from_parts($changes + self::HOME)->validate());
        $this->assertSame([], $errors([]));
        $this->assertSame([], address::from_parts([])->validate());
        $this->assertSame(['state'], $errors(['state' => 'RJ']));
        $this->assertSame(['state'], $errors(['state' => 'XX']));
        $this->assertSame(['state'], $errors(['state' => '']));
        $this->assertSame([], $errors(['state' => 'sp']));
        $this->assertSame(['postcode'], $errors(['postcode' => '00999-999']));
        $this->assertSame(['postcode'], $errors(['postcode' => '1310-200']));
        $this->assertSame(['postcode'], $errors(['postcode' => '']));
        $this->assertSame(['city', 'street', 'number'], $errors(['city' => '', 'street' => '', 'number' => '']));
        $this->assertSame([], $errors(['number' => address::NO_NUMBER]));
        // A country without rules asks for less.
        $this->assertSame([], $errors(['country' => 'IE', 'postcode' => '', 'state' => '']));
        $this->assertContains('country', $errors(['country' => '']));
    }

    /**
     * Every Brazilian postcode belongs to one state at most.
     *
     * @return void
     */
    public function test_the_states_of_brazil_do_not_overlap(): void {
        $this->assertCount(27, country::get_states('BR'));
        $ranges = [];
        foreach ((new \ReflectionClassConstant(country::class, 'BRAZIL'))->getValue() as $state => $list) {
            foreach ($list as [$first, $last]) {
                $this->assertLessThanOrEqual($last, $first, $state);
                $ranges[$first] = $last;
            }
        }
        ksort($ranges);
        $previous = 0;
        foreach ($ranges as $first => $last) {
            $this->assertGreaterThan($previous, $first);
            $previous = $last;
        }
    }

    /**
     * The hash follows the line, letter by letter; the key follows what moves an address.
     *
     * @return void
     */
    public function test_the_hash_and_the_key(): void {
        $address = address::from_parts(self::HOME);
        $this->assertSame(hash('sha256', $address->to_line()), address::hash($address->to_line()));
        $this->assertNotSame(address::hash('Rua A'), address::hash('Rua a'));

        $key = fn(array $changes): string => address::from_parts($changes + self::HOME)->location_key();
        $same = $key([]);
        $this->assertSame($same, $key(['complement' => 'Flat 1', 'district' => 'Centro']));
        $this->assertSame($same, $key(['city' => 'sao paulo', 'postcode' => '01310200']));
        foreach (['number' => '1', 'street' => 'Rua A', 'postcode' => '01310-100', 'city' => 'Santos'] as $name => $value) {
            $this->assertNotSame($same, $key([$name => $value]), $name);
        }
    }
}
