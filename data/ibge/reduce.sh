#!/bin/bash
# reduce.sh UF...: what the postcode table needs of each state's file (postcode, municipality, position), one row per
# address, into addresses/<UF>.parquet. The file has one line per use of an address, so a house with a shop comes twice.
# Every line is accounted for: the lines read are counted before and after they are parsed. A state that fails says so, leaves
# no file behind and makes the script end in an error.
cd "${IBGE_DIR:?set it to the folder with zip/}" || exit 1
mkdir -p addresses tmp
status=0
for uf in "$@"; do
  out="addresses/$uf"
  rm -f "$out.parquet"
  [ -p "$out.pipe" ] || mkfifo "$out.pipe"
  (unzip -p "zip/$uf.zip" | tee "$out.pipe" | wc -l | tr -d ' ' > "$out.lines") &
  columns=$(unzip -p "zip/$uf.zip" 2>/dev/null | head -1 | tr -d '\r' | sed "s/[^;]*/'&':'VARCHAR'/g; s/;/,/g")
  duckdb -no-agent :memory: -csv -noheader > "$out.log" 2>&1 <<SQL
SET memory_limit='3GB'; SET threads=3; SET preserve_insertion_order=false; SET temp_directory='tmp';
CREATE TEMP TABLE r AS SELECT COD_UNICO_ENDERECO::BIGINT id, any_value(trim(CEP)) cep, any_value(COD_MUNICIPIO::INT) mun,
    any_value(LATITUDE::DOUBLE) lat, any_value(LONGITUDE::DOUBLE) lng, count(*)::INT uses,
    (min(CEP) = max(CEP) AND min(LATITUDE) = max(LATITUDE) AND min(LONGITUDE) = max(LONGITUDE))::INT same
  FROM read_csv('$out.pipe', delim=';', header=true, quote='', escape='', strict_mode=false, auto_detect=false, columns={$columns})
  GROUP BY 1;
COPY (SELECT cep, mun, lat, lng FROM r) TO '$out.tmp' (FORMAT parquet, COMPRESSION zstd);
SELECT sum(uses) || ' ' || count(*) || ' ' || min(same) FROM r;
SQL
  # When duckdb never opened the pipe (a broken file, a missing column), let go of the writer that waits for it.
  while kill -0 $! 2>/dev/null; do exec 3<>"$out.pipe"; sleep 1; exec 3<&-; done
  wait
  lines=$(($(cat "$out.lines") - 1))
  read -r uses addresses same < <(tail -1 "$out.log")
  if [ "$lines" = "$uses" ] && [ "$same" = 1 ]; then
    mv "$out.tmp" "$out.parquet"
    echo "$uf $lines lines $addresses addresses"
  else
    echo "$uf FAILED lines=$lines $(tail -c 300 "$out.log")"
    status=1
  fi
done
exit $status
