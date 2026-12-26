# Claude instructions for `local_address`

This file is auto-loaded as context whenever Claude works in this plugin's
directory tree. **Fleet-wide standards live in `~/dev/CLAUDE.md`** (coding
style, CI gates, lang-string rules, the `mdl` environment, git rules) — do not
repeat them here. This file keeps only what is true for this plugin, as rules
with a one-line reason each; keep it under ~250 lines, because every session
and every subagent pays for it on every cache write. Measurements, incidents
and the long version of a gotcha go to `docs/` (export-ignored) with a pointer
from the rule.

Plugin context: a Moodle **local** plugin ("Address library") that keeps where
stored addresses are, measures between them and draws the form element that
asks for one. It owns three tables and depends on nothing; `profilefield_address`
and `customfield_address` store the text and depend on it, and `local_groupdist`
reads it behind `class_exists()`. Supports Moodle **5.3 only**
(`$plugin->requires = 2026100500`, `$plugin->supported = [503, 503]`). The contract
with those plugins is `local_groupdist`'s `docs/designs/local-address.md`: a
signature, a column or a status changes there first.

## Agent orchestration budget (fleet rule, repeated here on purpose)

Section 6 of `~/dev/CLAUDE.md` (`moodle-dev/CLAUDE.fleet.md`) is the authority and says why.
This short copy reaches sessions that do not load that file: cloud sessions and checkouts
outside `~/dev`. Every subagent gets the model and effort of its role from its agent
definition, and none runs on the session model.

| Role | model | effort | agent |
|---|---|---|---|
| Mechanical sweeps, greps, renames, counts, log reading | `haiku` | `medium` | `fleet-sweeper` |
| Checklists against evidence (handoff counts, spec lines against a sweep log, lang lockstep) | `haiku` | `high` | `fleet-checker` |
| Readers, measurers, graders | `sonnet` | `medium` | `fleet-reader` |
| Refuters and verifiers of a blocking finding | `sonnet` | `high` | `fleet-verifier` |
| Well-scoped implementation (established cause, settled design, written recipe) | `sonnet` | `medium` | `fleet-fixer` |
| Non-trivial implementation (open design, several files, long tasks) | `opus` | `medium`, `high` for tier 3 | `fleet-implementer` |
| Consolidators, critics, estimators, ADR and documentation drafters | `opus` | `medium` | `fleet-synthesist` |

- Launch the `Agent` tool with `subagent_type: "fleet-*"`; the definition carries the role's
  model and effort (`mdl claude-setup` installs them). Where they are not installed, pass
  `model` and `effort`. Aliases only; never `fable`; raise an implementer to `high` for a tier-3
  change (SQL, upgrade steps, privacy, web services, authentication, capabilities, file serving),
  to `xhigh` only for a long-horizon task whose prompt says why; never `xhigh`/`max` on Sonnet or
  Haiku.
- No long command inside a subagent: `mdl ci --matrix`, `mdl mutate` and Behat run from the
  main session in a background Bash command; a subagent runs the fast gate its prompt names and
  reports the command with its counts.
- Workflows only on the user's opt-in, every `agent()` with `agentType: 'fleet-*'`, under 10
  agents. Advisor off by default.
- Check once, in proportion: the tests of what you changed once, the tier's gate once on the
  final head, no benchmark or re-run of a passing test unless asked. Checks a rule requires
  (refusal tests, mutation sweep) stay, and a tier-3 change or a bug that is hard to reproduce
  gets as much checking as it needs.
- Do what was asked; list other work worth doing at the end and leave it alone. The same defect
  at a sibling is part of the fix.
- Think independently: another agent's finding or objection is a claim to check against the
  source, not an order, and only the owner authorises a commit, a push or a merge.

## Commands

```sh
mdl ci moodle-local_address              # full CI locally before any push
mdl phpunit m503 local_address           # targeted tests
mdl grunt m503 local/address             # rebuild amd/build (commit with src)
```

In a Claude Code cloud session none of `mdl`, the stacks or `~/dev/CLAUDE.md` exist. The cloud
environment's setup script (`moodle-dev/cloud/setup.sh`) installs `moodle-plugin-ci` and the `mpci`
runner instead: `mpci` runs every gate on the highest branch in `ci.yml`, `mpci --branch <branch>`
another one, `mpci --reuse --only phpunit --filter <test>` iterates. It cannot run Behat, PHP 8.4 or
MariaDB, so the owner runs the gate the change's tier asks (fleet `CLAUDE.md` section 4; the
matrix, `mdl ci moodle-local_address --matrix --behat`, for a tier-3 change) before merging: push a branch,
open the pull request, leave the merge to them. If `which mpci` prints nothing, the session was resumed on
a container that skipped the setup script: attach `moodle-dev` and run `bash cloud/setup.sh` from it.
See `moodle-dev/cloud/README.md`.

## Code layout

```
classes/api.php               the one public class; thin, answers any caller
classes/address.php           parts, line, hash, location key, validation
classes/location.php          read-only answer; snap() for who may not read the address
classes/source.php            what a field plugin implements as \<component>\address_source
classes/local/store.php       every rule about a row: what a save keeps, what a read is worth
classes/local/postcodes.php   the open data tables: import, lookup, delete
classes/local/ready_table.php the tables a site can download: address, size, SHA-256, and what became of it
classes/local/table_download.php the one that fetches them
classes/local/coordinates.php the one reader of coordinates from outside, and the haversine
classes/local/settings.php    the one reader of each setting
classes/local/usage.php       the monthly budget
classes/local/provider/       Google, from the server, by place ID
classes/form/address_element  the element fields use (with amd/src and styles.css)
classes/task/                 expire and update (daily); refresh, import and download (ad hoc)
data/                         the table files and how they are made; export-ignored, served by GitHub from main
```

## Versions

One branch, for Moodle 5.3: `20261005XX`, counting up from `$plugin->requires`.

## Releases

None yet, and the CAMP listing (`.camp/listing.yml`, its screenshots and `camp-release.yml`) is still to be added
before the first tag. A tag is `v<major>.<minor>.0.<N>`. Before tagging: `mdl shots
moodle-local_address` if the UI changed, then `mdl release-check moodle-local_address` on every release branch.
No tag without the owner's word (fleet file, "Plugins directory readiness").

## Architecture gotchas

- **The text is the truth.** A row whose `texthash` is not the hash of the stored line is ignored, never
  repaired while reading. So no event of a CSV upload or a web service has to be caught.
- **Only `store::decide()` says what a save does to a location**, and only `store::locate_chunk()` what a row is
  worth. The form, the task and the API call them; none has a copy of the rule.
- **Coordinates of Google's may not outlive 30 days.** Four things would do it quietly and each has a test:
  a form that posts back what the row has (does not extend; once it ran out, the same choice is a new answer), the
  same without its place ID (is not "typed", for as long as the row holds the point), a Google row with
  `timeexpires` 0 (counts as expired), and an address used again: a suggestion carries no coordinates, and
  `copy_place()` gives the twin's with its own dates.
- **A thing with no location, or whose location ran out, takes its twin's on every save**, the unchanged ones too.
- **Typed coordinates stay with the row whatever happens to the address**: only `remove`, a new point, or both boxes
  posted empty beside another address take them out. A choice without those keys (a line) says nothing of them.
- **`none` is a refusal of the person**, not an absence: it wins over the postcode table, outlives an edit, and is
  read whatever the hash of its row: core's LDAP and database synchronisations write the text past the field.
- **`to_line(from_line($x))` is `$x` for the line of every valid address**, held by a test over parts that hold
  separators, states and digits. So what is recognised leaves the street, and a city only leaves it when " - " and a
  state follow, as `to_line()` writes them. A text longer than a street is parted where `to_line()` would join it.
- **The hash decides whether a row is read, `location_key()` whether a save keeps the location**: a new flat
  number changes the line and not the place.
- **`api::save()` cannot know whether a field lets people type coordinates**: the field drops them when it does
  not (`address_element` does), because a posted latitude without a place ID is stored as typed.
- **Google answers 400 to a key it does not know**, as it does to a place that is none. Only the reason
  `API_KEY_*` tells them apart, and reading the first as the second would forget every place of the site.
  A 404 without Google's JSON is a proxy's and says nothing. Ten places gone with none found stop the run.
- **The answer is written only over the row as it was asked about** (hash, place, expiry in the `UPDATE`).
- **The budget is claimed before the request**: raise, read back, compare. Two tasks may leave the last
  request unused and never spend one too many. A run asks once for each place ID.
- **A renewal keeps the accuracy of the same place ID**: the server's `granularity` has no "postcode" and says less
  than the types of the place the browser saw. So the daily task leaves `accuracy` in the row.
- **A postcode of digits is a number as a PHP array key.** Cast it back to text before a query: MariaDB ignores
  the index of a text column compared with a number.
- **An import writes over the table and removes the leftovers at its end** (`timeimported`), so that a distance
  measured meanwhile finds a location. A file with no good line removes nothing.
- **PHP reads a gzip file that was cut as if it had ended**, with no error from `gzopen()`: `read_blocks()` inflates
  it itself and asks for the end of the stream. Open a file with `fopen()` for it. A full disk shows only in what
  `fwrite()` returns.
- **The name of a source is kept without accents and matched with `sql_equal(..., false)`**, in the spelling the table
  has: `=` and `GROUP BY` ignore case and accents on MariaDB and neither on PostgreSQL.
- **GeoNames has a line for each place, anywhere in the file**: the lines are parted by postcode into temporary
  files on the node, and no country has to fit in memory. A postcode keeps 1,000 places at most, and beyond them its
  spread is measured to the corner of their box. A national table in the CSV format is 930,000 lines.
- **A ready table is what `ready_table::TABLES` says, to the byte.** A new version gets a new file name in `data/` (jsDelivr
  and proxies cache a name for days) and stays beside the old one, which the installed versions of the plugin still ask
  for. The file reaches `main` before, or with, the version that names it.
- **The mark `ready_<country>` says that the site's table is the ready one.** `postcodes::note_file()` sets it after an import
  by hand of the same bytes, removes it after a deletion or another file under the same name, and cancels a download that
  waits for its next attempt. So no task brings back or writes over what an administrator decided.
- **What the site has comes before how the last attempt went** (`get_state()`): an update that failed stays `OLD`, and the
  daily task asks for it again.
- The download throws and core repeats it (12 attempts, 1 minute doubling to a day). Never queue it at install: a site asks
  for it, and Behat's installation runs the queue and dies on a task that throws.
- Core's `\curl` names the site in its user agent and asks for compressed answers, which would unpack the file on the way.
- `$CFG->country` is `'0'` when the site names no country: read it through `settings::get_site_country()`.
- Coordinates are read by the shape of the text, not by `(float)`: `1e400` is infinity and `NAN` is 0 to PHP.
  0,0 is refused: it is what programs write for "unknown".

## Testing notes

- `tests/fixtures/test_source.php` is a field plugin that does not exist, `local_addressfake`: loading the file
  aliases the class to the name the library looks for.
- `fake_curl` gives the HTTP statuses core's `\curl::mock_response()` cannot (it always says 200), and keeps the
  options of each request. `$meanwhile` runs during a request, as another process would.
- `fake_lock_factory` holds locks for "another process": those of PostgreSQL let one session take a lock twice.
- `late_db` makes the first reads of a table find nothing, so that the real unique index refuses the insert.
- `postcodes.php` returns after the confirmation instead of `die`, which would end the PHPUnit run with no count.
- Never call an outside service from a test.

## When in doubt

Follow the patterns in existing files. The codebase is internally
consistent — if a new file feels like it matches no existing shape,
re-examine the approach.
