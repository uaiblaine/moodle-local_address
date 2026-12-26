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
 * English strings.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['address:usedistance'] = 'Use the distance to an address without reading it';
$string['browserkey'] = 'Browser key';
$string['browserkey_desc'] = 'The Google Maps key the search box uses. The browser of whoever opens the form receives it, so restrict it in Google Cloud: to the address of this site, to the Maps JavaScript API and the Places API (New), and to a daily quota. Without it the search box is not offered.';
$string['clearcoordinates'] = 'Empty the coordinates';
$string['complement'] = 'Complement';
$string['consentgoogle'] = 'The address in the search goes to Google.';
$string['consentremove'] = 'You can remove the location at any time.';
$string['defaultcountry'] = 'Default country';
$string['defaultcountry_desc'] = 'The country of an address that names none, when its field has no country either. New addresses start with it.';
$string['defaultcountrynone'] = 'None';
$string['deletepostcodesconfirm'] = 'Delete the postcodes of {$a->country} imported from {$a->source}? The addresses they locate will have no location until another table is imported.';
$string['deletepostcodeslabel'] = 'Delete {$a->source} of {$a->country}';
$string['district'] = 'District';
$string['downloadqueued'] = 'The table will be downloaded and imported in the background, usually within a few minutes.';
$string['downloadtable'] = 'Download and import';
$string['downloadtableagain'] = 'Download again';
$string['downloadtableagainlabel'] = 'Download {$a->source} of {$a->country} again';
$string['downloadtablelabel'] = 'Download and import {$a->source} of {$a->country}';
$string['errorcoordinates'] = 'Type a latitude from -90 to 90 and a longitude from -180 to 180, or leave both empty.';
$string['errorcoordinatesalone'] = 'Type the address of these coordinates too.';
$string['errordownloadbusy'] = 'GitHub refused the download for now. It does so after many requests from the same address, and a proxy on the way can do so too.';
$string['errordownloaddamaged'] = 'What was downloaded is not the file this plugin expects, so it was not used. A proxy or a filter on the way may have changed it.';
$string['errordownloadimport'] = 'The file was downloaded, but it could not be imported. The log of the task says why.';
$string['errordownloadmissing'] = 'The file was not found at its address. A newer version of this plugin may have another one.';
$string['errordownloadunreachable'] = 'This server could not get the file from GitHub: there was no answer, or the download did not finish. The cause may be a firewall, a proxy, the list of blocked hosts of this site, a slow connection or a full temporary directory.';
$string['errorimportbroken'] = 'The file breaks off or is damaged, so the import stopped. No postcode was removed. Get the file again and import it again.';
$string['errorimportdisk'] = 'The temporary directory of the server could not hold the file, so the import stopped. No postcode was removed.';
$string['errorimportoptions'] = 'The country, the source or the format of the import is not valid.';
$string['errorpartmissing'] = '{$a}: missing';
$string['errorpostcode'] = 'There is no such postcode.';
$string['errorrefreshunfinished'] = 'Google did not answer for every address. The task will try again with the ones that are left.';
$string['errorstate'] = 'There is no such state.';
$string['errorstatepostcode'] = 'This postcode belongs to another state.';
$string['eventpostcodesdeleted'] = 'Postcode table deleted';
$string['eventpostcodesimported'] = 'Postcode table imported';
$string['google'] = 'Locate addresses with Google Maps';
$string['google_desc'] = 'Lets people search for their address in Google Maps and keep where it is. It is off until you turn it on.<ul><li>Google\'s script is loaded only after the person presses the search button, and the location is kept only if they agree. They can remove it at any time.</li><li>Google allows its coordinates to be kept for 30 days. The library deletes them after 29 and keeps only the identifier of the place, with which they can be asked for again.</li><li>Turned off, no new location comes from Google, and the ones already kept run out.</li><li>Google does not allow this in a service directed to children.</li></ul>The terms of use of your site must say that it uses Google Maps. Text ready to paste:<blockquote>This site includes Google Maps features and content. Their use is subject to the current versions of the <a href="https://maps.google.com/help/terms_maps.html">Google Maps/Google Earth Additional Terms of Service</a> and of the <a href="https://www.google.com/policies/privacy/">Google Privacy Policy</a>.</blockquote>';
$string['googleheading'] = 'Google Maps';
$string['googleheading_desc'] = 'Optional and paid by use, in your own Google Cloud account. Without it, addresses are located by the postcode tables you import.';
$string['importformat'] = 'Format';
$string['importformat_help'] = 'How the file is written.

* **Table**: a CSV file whose first line is country,postcode,latitude,longitude,spread. The separator is a comma or a semicolon. The spread says how far, in metres, an address of the postcode may be from the point: the distance that holds 90 % of them, or a larger one where whoever made the table doubts the point, as when a postcode seen in few addresses is far from the ones with similar numbers. 0 when it is not known.
* **GeoNames**: a postal code file of a country, as downloaded from GeoNames and unpacked.

When to use each one:

* You have a file prepared from a national register, with the spread of each postcode: **Table**.
* Your country has no such file: **GeoNames**, which covers about 120 countries and requires credit to GeoNames.

**Example**: BR,01310-200,-23.561,-46.656,300 is one line of a table.';
$string['importformatgeonames'] = 'GeoNames';
$string['importformattable'] = 'Table';
$string['importpostcodes'] = 'Import postcodes';
$string['importqueued'] = 'The file will be imported in the background. When it ends, the table appears on this page; the lines left out are counted in the log of the task.';
$string['importsource'] = 'Source';
$string['importsource_help'] = 'What to call this data, up to 50 characters.

* Importing again under the same name replaces what that name had for the country.
* A postcode that another source also has takes the place given by the last import.

**Example**: IBGE 2022.';
$string['importswaiting'] = 'Files waiting to be imported: {$a}';
$string['latitude'] = 'Latitude';
$string['locatedbuilding'] = 'Located at the building.';
$string['locatedcity'] = 'Only the city was found.';
$string['locatedcity_text'] = 'It is not enough to measure a distance. Check the street, the number and the postcode.';
$string['locatedmanual'] = 'Located by the coordinates.';
$string['locatedpostcode'] = 'Located at the area of the postcode.';
$string['locatedstreet'] = 'Located at the street.';
$string['longitude'] = 'Longitude';
$string['manualdownload'] = 'Download the file with your browser';
$string['manualheading'] = 'When this server cannot download it';
$string['manualimport'] = 'Import it in the form of this page, with these values. Country: {$a->country}. Format: {$a->format}. Source: {$a->source}.';
$string['maxspread'] = 'Largest spread';
$string['maxspread_desc'] = 'How far apart, in metres, the addresses of a postcode may be for the postcode to say where one of them is. Above it only the town is known, and no distance is measured. A larger number locates more people and less exactly. Example: with 2000, a postcode of one street counts and the single postcode of a whole town does not.';
$string['nopostcodetables'] = 'No postcode table was imported yet.';
$string['noticeavenue'] = 'Only the street was found.';
$string['noticeavenue_text'] = 'Type the number so that the distance is right.';
$string['noticecomplement'] = 'The complement stays in Moodle.';
$string['noticedistance'] = 'The location is used to measure distances, for example to suggest a group near you.';
$string['noticedropped'] = 'The address changed, so its location was removed.';
$string['noticefilled'] = 'Filled in from the postcode.';
$string['noticefilled_distance'] = 'The distance is measured from the area of the postcode.';
$string['noticefilled_text'] = 'Nothing was sent to Google.';
$string['noticelookupfailed'] = 'The postcode could not be looked up now.';
$string['noticemoved'] = 'The address changed. Check that the coordinates are of this address.';
$string['noticenopostcode'] = 'This postcode was not found.';
$string['noticenotlocated'] = 'Not located yet.';
$string['noticenumber'] = 'Search again to locate the number.';
$string['noticeremoved'] = 'Location removed.';
$string['noticerestored'] = 'When you save, this address can be located again by its postcode.';
$string['noticetype'] = 'Type the address.';
$string['noticeunavailable'] = 'The search is not available now.';
$string['number'] = 'Number';
$string['optional'] = '(optional)';
$string['pluginname'] = 'Address library';
$string['postcode'] = 'Postcode';
$string['postcodes'] = 'Postcodes';
$string['postcodesdeleted'] = 'Postcodes deleted: {$a}';
$string['postcodetables'] = 'Postcode tables';
$string['postcodetables_desc'] = 'Where each postcode is, from open data. An address with no location of its own is located by its postcode, without asking any outside service.';
$string['privacy:metadata:core_files'] = 'A postcode file an administrator uploaded waits among the files of the plugin, with the name of who uploaded it, until it is imported.';
$string['privacy:metadata:google'] = 'When a person searches for their address with Google Maps, their browser sends Google what they type. Later the site may ask Google again where the chosen place is.';
$string['privacy:metadata:google:placeid'] = 'The identifier Google gave to the chosen place, sent by the site to renew its location.';
$string['privacy:metadata:google:search'] = 'What the person types in the search box, sent by their browser.';
$string['privacy:metadata:local_address_location'] = 'The parts of each stored address, and where it is.';
$string['privacy:metadata:local_address_location:accuracy'] = 'How exact the location is: building, street, postcode or city.';
$string['privacy:metadata:local_address_location:country'] = 'The country of the address.';
$string['privacy:metadata:local_address_location:latitude'] = 'The latitude, to about 110 metres.';
$string['privacy:metadata:local_address_location:longitude'] = 'The longitude, to about 110 metres.';
$string['privacy:metadata:local_address_location:partsjson'] = 'The address in parts: country, postcode, state, city, district, street, number and complement.';
$string['privacy:metadata:local_address_location:placeid'] = 'The identifier Google gave to the chosen place.';
$string['privacy:metadata:local_address_location:postcode'] = 'The postcode of the address.';
$string['privacy:metadata:local_address_location:provider'] = 'Where the location came from, or that the person removed it.';
$string['privacy:metadata:local_address_location:state'] = 'The state of the address.';
$string['privacy:metadata:local_address_location:texthash'] = 'A digest of the stored address, to know when it changed.';
$string['privacy:metadata:local_address_location:timeconsent'] = 'When the person agreed to their location being kept.';
$string['privacy:metadata:local_address_location:timeexpires'] = 'When the coordinates are deleted.';
$string['privacy:metadata:local_address_location:timelocated'] = 'When the address was located.';
$string['privacy:metadata:local_address_location:timemodified'] = 'When the record was last changed.';
$string['privacy:metadata:local_address_location:timeplace'] = 'When Google last confirmed the identifier of the place.';
$string['privacy:metadata:local_address_location:userid'] = 'The person whose address it is.';
$string['privacy:metadata:viacep'] = 'When a person types a Brazilian postcode, their browser asks ViaCEP for its street, district, city and state.';
$string['privacy:metadata:viacep:postcode'] = 'The postcode.';
$string['readycurrent'] = 'This site uses this table.';
$string['readyfailed'] = '{$a->reason} Last attempt: {$a->time}. No more attempts are planned. Try again later, or import the file by hand.';
$string['readyold'] = 'This site uses an earlier version of this table. The new one is downloaded by itself within a day.';
$string['readyoldfailed'] = '{$a->reason} Last attempt: {$a->time}. This site uses an earlier version of the table and tries again within a day.';
$string['readyretry'] = '{$a->reason} Last attempt: {$a->time}. Next attempt: {$a->next}.';
$string['readytablebr'] = 'Made from the address register of the 2022 census of IBGE.';
$string['readytables'] = 'Ready tables';
$string['readytables_desc'] = 'Tables made for this plugin from open data. The server downloads the file from GitHub, or from jsDelivr when GitHub does not give it, and checks that it is the right one. The request does not say which site makes it. A ready table takes the place of what the site has under the same name.';
$string['readytablesize'] = '{$a->postcodes} postcodes, {$a->size}.';
$string['readywaiting'] = 'Waiting to be downloaded and imported. The cron of the site does it, usually within a few minutes.';
$string['refreshlimit'] = 'Requests a month';
$string['refreshlimit_desc'] = 'How many times a month the server may ask Google where a place is, to renew locations that ran out. Each place counts as one. When the number is reached, the renewals wait for the next month; 0 stops them. Searches made by people in the form are not counted here: limit them in Google Cloud. Example: with 10000, a site with 2,000 located people can renew all of them five times a month.';
$string['removelocation'] = 'Remove location';
$string['restorelocation'] = 'Use it again';
$string['searchaddress'] = 'Search the address';
$string['searchagain'] = 'Search again';
$string['searchgoogle'] = 'Search with Google Maps';
$string['searchnone'] = 'No address found.';
$string['searchresults'] = 'Addresses found: {$a}';
$string['searchtext'] = 'Search "{$a}" with Google Maps';
$string['serverkey'] = 'Server key';
$string['serverkey_desc'] = 'The Google Maps key the server uses to renew locations that ran out. Restrict it in Google Cloud to the IP address of this server and to the Geocoding API. Without it a location that ran out waits for the person to search again.';
$string['settingspage'] = 'Address library settings';
$string['state'] = 'State';
$string['street'] = 'Street';
$string['taskdownloadpostcodes'] = 'Download a postcode table';
$string['taskexpirelocations'] = 'Delete the locations that ran out';
$string['taskimportpostcodes'] = 'Import a postcode table';
$string['taskrefreshlocations'] = 'Renew locations with Google';
$string['taskupdatepostcodes'] = 'Keep the downloaded postcode tables up to date';
$string['timeimported'] = 'Imported on';
$string['typeaddress'] = 'Type the address';
$string['typecoordinates'] = 'Type the coordinates';
$string['typepostcode'] = 'Type the postcode';
$string['viacep'] = 'Fill in Brazilian addresses from the postcode';
$string['viacep_desc'] = 'After a person types a CEP, their browser asks ViaCEP, a free public service, for the street, district, city and state. Only the postcode is sent, and never when the form is saved. Turned off, or when ViaCEP does not answer, people type the address themselves.';
