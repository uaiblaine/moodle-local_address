#!/bin/bash
# build.sh OUT.csv.gz: one row per postcode of the country, from the addresses of every state in addresses/ (reduce.sh).
# By the first two digits, so that the medians of 107 million addresses fit in memory. Ends in an error when a count
# differs from the one IBGE publishes for that postcode (aggregates.csv).
case "$1" in *.csv.gz) ;; *) echo "usage: build.sh OUT.csv.gz" >&2; exit 2 ;; esac
here=$(cd "$(dirname "$0")" && pwd)
out=$(cd "$(dirname "$1")" && pwd)/$(basename "$1")
cd "${IBGE_DIR:?set it to the folder with addresses/ and aggregates.csv}" || exit 1
set -e
db="build-$$.db"
duckdb -no-agent "$db" -c "CREATE TABLE point(cep INT, lat DOUBLE, lng DOUBLE, n BIGINT, other BIGINT, muns BIGINT, mun INT, p90 DOUBLE)"
for digits in $(seq -w 1 99); do
  duckdb -no-agent -bail "$db" <<SQL
SET memory_limit='4GB'; SET threads=4; SET temp_directory='tmp';
$(cat "$here/lib.sql" "$here/states.sql")
CREATE OR REPLACE TEMP VIEW a AS SELECT cep::INT cep, mun, lat, lng FROM read_parquet('addresses/*.parquet') WHERE cep >= '$digits' AND cep < '$digits:';
$(cat "$here/point.sql")
SQL
done
duckdb -no-agent -bail "$db" -csv -noheader <<SQL
$(cat "$here/lib.sql" "$here/lone.sql")
CREATE TABLE official AS SELECT CEP::INT cep, TOT_END::BIGINT n FROM read_csv('aggregates.csv', delim=';', header=true, all_varchar=true);
SELECT 'official ' || count(o.cep) || ' postcodes, ' || sum(o.n) || ' addresses; here ' || count(p.cep) || ' and ' || sum(p.n + p.other) || '; different ' || count(*) FILTER (o.n IS DISTINCT FROM p.n + p.other)
  FROM official o FULL JOIN point p USING (cep);
SELECT printf('%08d: IBGE counts %s, here %s', coalesce(o.cep, p.cep), o.n, p.n + p.other) FROM official o FULL JOIN point p USING (cep) WHERE o.n IS DISTINCT FROM p.n + p.other LIMIT 20;
SELECT error('a postcode does not have the addresses IBGE counts') FROM official o FULL JOIN point p USING (cep) WHERE o.n IS DISTINCT FROM p.n + p.other LIMIT 1;
COPY (SELECT 'BR' country, printf('%08d', cep) postcode, printf('%.3f', lat) latitude, printf('%.3f', lng) longitude, greatest(1, round(spread))::INT spread
  FROM located WHERE lat IS NOT NULL ORDER BY cep) TO '${out%.gz}' (HEADER);
SQL
gzip -9 -n -f "${out%.gz}"
echo "$(($(gzip -dc "$out" | wc -l) - 1)) postcodes, $(wc -c < "$out" | tr -d ' ') bytes; the CSV inside: sha256 $(gzip -dc "$out" | openssl dgst -sha256 | sed 's/.* //'); for check.sql: $db"
