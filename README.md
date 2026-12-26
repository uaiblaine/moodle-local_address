moodle-local_address
====================

[![Moodle Plugin CI](https://github.com/uaiblaine/moodle-local_address/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/uaiblaine/moodle-local_address/actions/workflows/ci.yml?query=branch%3Amain)

Addresses that know where they are: the library behind the address fields of
profiles, groups and courses, and the distance between two of them.

The library gives other plugins a postal address in parts, one line of plain
text to store, a form element to type it in, and the place on the map it
stands for. A plugin that lets people choose a venue, or that suggests the
nearest group, asks the library for the locations and for the distance in a
straight line. By itself it adds nothing to a course.

An address is located in one of three ways, in this order:

1. **Coordinates typed by hand**, where the field allows it. They never expire,
   and stay beside the address when it is edited, until somebody empties them.
2. **Google Maps**, when the site turns it on, the person searches for their
   address and agrees to the location being kept. Its coordinates are deleted
   after 29 days. A group or a course at an address another one already has
   takes its location, which ends on the same day.
3. **A postcode table** the site imports from open data. No request leaves the
   site, and it also serves addresses that came by CSV or web service.

The person can remove the location at any time; then nothing locates that
address, not even the table, until they ask for it again. That holds when the
text of the address is changed by an import or a synchronisation too.


Requirements
------------

- Moodle 5.3
- No other plugin. To store addresses, install a field that uses the library:
  `profilefield_address` for profiles, `customfield_address` for groups,
  courses and every other place with custom fields.


Installation
------------

Install the plugin like any other plugin to folder `/local/address`.

See http://docs.moodle.org/en/Installing_plugins for details on installing
Moodle plugins.

It works without configuration, but locates nothing until you import a
postcode table or turn Google Maps on. Both are in *Site administration ->
Plugins -> Local plugins -> Address library*.


Postcode tables
---------------

*Site administration -> Plugins -> Local plugins -> Address library -> Postcode
tables* lists the tables of the site, downloads a ready one, imports a file in
the background and deletes a table.

### The ready table of Brazil

931,493 postcodes made from the address register of the 2022 census of IBGE, a
file of 6.6 MB. It is in the `data` directory of this repository, with how it
was made, and not in the package of the plugin.

- **Download and import** queues a task. The server gets the file from GitHub,
  or from jsDelivr when GitHub does not give it, and uses it only when its size
  and its SHA-256 are the ones this version of the plugin knows.
- When neither gives it, the task tries again after one minute, two, four and
  so on, twelve times in about a day and a half, and the page says why it failed
  and when the next attempt is. The table the site has answers meanwhile.
- **When the server cannot download it**, the page links to the file: get it
  with a browser and import it in the form below, with the values the page
  gives. From the command line, `--download` does what the button does:

      sudo -u www-data php local/address/cli/import_postcodes.php --country=BR --download

- A site that downloaded the table gets a new version of it by itself, within a
  day of the plugin's upgrade, and keeps asking until it comes. A table deleted,
  or imported from another file under the same name, is left alone, and a
  download that was waiting is cancelled.

A postcode shared by a whole town, or spread over more than the *Largest spread*
setting, says only which town. In the census that is 44 % of the addresses of
Brazil: from 9 % in the Federal District to 81 % in Maranhão.

### A file of yours

A file too big to upload is imported from the server's disk, plain or
compressed with gzip:

    sudo -u www-data php local/address/cli/import_postcodes.php --file=/tmp/br.csv.gz --country=BR --source="IBGE 2022"

Two formats are read:

**Table** (`table`): a CSV file with these columns, separated by a comma or a
semicolon. The first line names them, in any order.

    country,postcode,latitude,longitude,spread
    BR,01310-200,-23.561,-46.656,300

| Column | Is |
|---|---|
| `country` | Two-letter code. May be left out of a file of one country |
| `postcode` | In any spelling; only letters and digits are kept |
| `latitude`, `longitude` | Degrees, the middle of the addresses of the postcode. A decimal comma is read when the separator is a semicolon |
| `spread` | How far, in metres, an address of the postcode may be from the point: the distance that holds 90 % of them, or a larger one where whoever made the table doubts the point. The table of Brazil does so for a postcode met at fewer than 10 addresses and more than 5 km from the ones with similar numbers. Optional; 0 or empty when unknown |

**GeoNames** (`geonames`): the file of a country from
https://download.geonames.org/export/zip/, unpacked. A postcode with several
places becomes the point in their middle, and its spread the distance to the
farthest one. Of a postcode with more than a thousand places the spread is
measured to the corner of the box around them. The data is under the Creative
Commons Attribution licence: a site that uses it must credit GeoNames.

A postcode has one location for each country. Importing again under the same
source name, in any case, replaces what that source had, and a postcode that two
sources have keeps the location of the last import. A line that is no postcode
of the country is counted and left out, and a file with no good line changes
nothing. The old table answers until the new one is in. A compressed file that
was cut short, or a temporary directory that is full, ends the import in an
error, and no old postcode is removed.

The spread decides what a postcode is worth: up to the *Largest spread* setting
it locates the address, above it only the town is known. Where the table does
not say, a Brazilian postcode that ends in 000 counts as the one of a town.


Google Maps
-----------

Off by default, and paid by use in your own Google Cloud account.

1. Create a key for the browser, restricted to the address of your site, to the
   Maps JavaScript API and to the Places API (New), with a daily quota. Whoever
   opens the form can read this key: the restriction is what protects it.
2. Create a key for the server, restricted to its IP address and to the
   Geocoding API. It is optional, and renews the locations that ran out.
   It is kept in the site's configuration as any Moodle password setting, and
   shown masked.
3. Fill in both, set the requests a month, and turn on *Locate addresses with
   Google Maps*.
4. Add this to the terms of use of your site, as Google requires:

   > This site includes Google Maps features and content. Their use is subject
   > to the current versions of the
   > [Google Maps/Google Earth Additional Terms of Service](https://maps.google.com/help/terms_maps.html)
   > and of the [Google Privacy Policy](https://www.google.com/policies/privacy/).

Google's terms do not allow this in a service directed to children.


Outside services
----------------

| Service | Called by | Receives | When |
|---|---|---|---|
| [ViaCEP](https://viacep.com.br) | The person's browser | The postcode | They typed a Brazilian postcode. Never when the form is saved |
| Google Maps, Places | The person's browser | What they type in the search box | After they press the search button |
| GitHub, then [jsDelivr](https://www.jsdelivr.com) | The server | The name of the file. Not which site asks | An administrator asked for a ready table, or its new version came with an upgrade |
| Google Geocoding | The server | The identifier of a place, and the server key | A plugin asks to renew locations that ran out. No address and nothing about the person is sent |

With *Fill in Brazilian addresses from the postcode* and *Locate addresses with
Google Maps* off, and no ready table downloaded, nothing leaves the site.


Capabilities
------------

- `local/address:usedistance`: use the distance to somebody's address without
  being allowed to read it. No role has it by default. The library does not
  check it by itself: a plugin that measures for its holders does so from
  locations moved to a grid of about one kilometre, so that no number of
  attempts tells more than the neighbourhood.

The settings and the postcode tables need `moodle/site:config`.


Settings
--------

- `local_address/defaultcountry`: the country of an address that names none.
  Default: the country of the site, or none when the site names none.
- `local_address/maxspread`: metres of spread up to which a postcode locates an
  address. Default: 2000.
- `local_address/viacep`: fill in Brazilian addresses from the postcode.
  Default: on.
- `local_address/google`: let people locate their address with Google Maps.
  Default: off.
- `local_address/browserkey`: the Google Maps key of the search box.
- `local_address/serverkey`: the Google Maps key the server renews locations
  with.
- `local_address/refreshlimit`: requests a month the server may make to Google.
  Default: 10000; 0 for none.


Tasks
-----

- *Delete the locations that ran out*, every day at 4: deletes the coordinates
  of Google's older than 29 days, and import files left behind for 35 days.
- *Keep the downloaded postcode tables up to date*, every day: queues the
  download of a table the site has in an earlier version. It asks no service.
- *Download a postcode table*, *Renew locations with Google* and *Import a
  postcode table* run in the
  background when they are asked for. Their results are in the task logs. A
  place that several addresses share is asked about once.


Data stored
-----------

- `local_address_location`: one row for each stored address, with its parts, a
  digest of the stored text and, when it was located, the coordinates to about
  110 metres, how exact they are, where they came from, Google's identifier of
  the place, and the time of the consent, of the location and of its end. Kept
  while the address is. Coordinates of Google's are deleted after 29 days; the
  identifier stays, as its terms allow, with how exact the location was. The row of a person goes when the
  address is emptied, with their account, or with the field.
- `local_address_postcode`: the location and the spread of each postcode, its
  source and the time of its import. No personal data. Kept until an
  administrator deletes the table.
- `local_address_usage`: how many requests the server made to Google in each
  month. No personal data. Kept for good, a row a month.
- A postcode file that was uploaded waits in the plugin's file area, with the
  name of the administrator who uploaded it, until it is imported, and nothing
  serves it.

A data request exports every row of the person: the parts of each address, its
location and its times. A deletion request deletes them. The line of the
address belongs to the field that stores it, which exports and deletes it. The
address of a group or of a course is nobody's personal data and has no user.


For other plugins
-----------------

`\local_address\api` is the only class to use, behind `class_exists()`:

    $locations = \local_address\api::get_locations('profilefield_address', $fieldid, $userids);
    if ($locations[$a]->is_located() && $locations[$b]->is_located()) {
        $metres = \local_address\api::distance($locations[$a], $locations[$b]);
    }

It answers any caller. Who may read an address, or a distance to it, is for the
caller to decide before asking. A plugin that stores addresses implements
`\local_address\source` in a class called `address_source`, and calls `save()`
after each save. It checks before that call who may type coordinates, and lets
only the person of an address take back the removal of its location.

An address that came as a line with nothing else is read by the shape of its
country: the postcode at its end, and the state of Brazil and of the United
States. Where a field is of one of these two, a line that ends in the code of a
state is of that state, though a country has the same letters: write the country
after it, as in `Los Angeles, CA, US`.


Troubleshooting
---------------

- **Nobody is located.** No postcode table was imported and Google Maps is off.
- **People with an address are "only the town is known".** Their postcode is
  the one of a whole town, or its spread is above *Largest spread*. Only
  the search or typed coordinates locate them better.
- **An import ends and the table is not in the list.** No line could be read:
  the log of the task *Import a postcode table* says how many were left out.
  Check the format, the country and the names of the columns.
- **The task *Import a postcode table* fails.** The file is damaged, or the
  temporary directory of the server is full: the message says which. The table
  that was there still answers.
- **Locations that ran out are not renewed.** The log of the task *Renew
  locations with Google* says why: the key was refused, the budget of the
  month is spent, or Google did not answer.
- **Google refuses the server key.** The Geocoding API is not enabled in the
  project, or the requests leave from another IP address, such as a proxy's.


Credits
-------

The ready table of Brazil is made from the address register of the 2022 census
(Cadastro Nacional de Endereços para Fins Estatísticos) of
[IBGE](https://www.ibge.gov.br), open data of the Brazilian federal government.
IBGE did not make or check the table. Tables can also be made from
[GeoNames](https://www.geonames.org). Neither ships with the plugin.


Translations
------------

The English strings and the Brazilian Portuguese translation (`lang/pt_br`) are
maintained in this repository and ship in its downloads and release zips. The
package in the Moodle plugins directory carries English only, as the directory
requires; sites that install from there get the translation through
[AMOS](https://lang.moodle.org/).


License
-------

This plugin is licensed under the [GNU GPL v3 or later](http://www.gnu.org/copyleft/gpl.html).

Copyright: 2026 Anderson Blaine
