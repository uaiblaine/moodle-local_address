-- The table against buildings of OpenStreetMap that carry a postcode: osm.csv, from openstreetmap.overpass. Only a check:
-- nothing of OpenStreetMap enters the table. On the database that build.sh leaves, in the folder with osm.csv:
--   cat lib.sql check.sql | duckdb -no-agent -readonly build-<number>.db
CREATE OR REPLACE TEMP TABLE osm AS SELECT lat, lng, regexp_replace(cep, '\D', '', 'g') cep, kind FROM (
  SELECT column2::DOUBLE lat, column3::DOUBLE lng, column4 cep, column6 kind FROM read_csv('osm.csv', delim='|', header=false, all_varchar=true, quote='', strict_mode=false, ignore_errors=true, null_padding=true))
  WHERE length(regexp_replace(cep, '\D', '', 'g')) = 8;
CREATE OR REPLACE TEMP TABLE pair AS SELECT o.*, p.n, p.p90, p.spread, p.away, metres(o.lat, o.lng, round(p.lat,3), round(p.lng,3)) d FROM osm o LEFT JOIN located p ON p.cep = o.cep::INT;
SELECT count(*) buildings, count(DISTINCT cep) postcodes, count(*) FILTER (n IS NULL) not_in_table, round(100*avg((n IS NULL)::INT),1) pct FROM pair;
SELECT CASE WHEN spread <= 1000 THEN '1 up to 1 km' WHEN spread <= 2000 THEN '2 up to 2 km' WHEN spread <= 5000 THEN '3 up to 5 km' ELSE '4 more' END spread, count(*) buildings,
  round(median(d)) med, round(quantile_cont(d,.9)) p90, round(100*avg((d<=1000)::INT),1) km1, round(100*avg((d<=2000)::INT),1) km2, round(100*avg((d<=5000)::INT),1) km5, round(100*avg((d>20000)::INT),1) over20 FROM pair WHERE n IS NOT NULL GROUP BY 1 ORDER BY 1;
SELECT CASE WHEN n<10 THEN 'fewer than 10' WHEN n<50 THEN '10 to 49' ELSE '50 or more' END addresses, p90 <= 2000 AND spread > 2000 AS marked_by_neighbours, count(*) buildings, round(median(d)) med, round(100*avg((d<=2000)::INT),1) km2, round(100*avg((d>5000)::INT),1) over5 FROM pair WHERE p90<=2000 GROUP BY 1,2 ORDER BY min(n),2;
