-- From the addresses of a range of postcodes (view 'a', see build.sh) to one row per postcode, added to 'point'.
-- The point is the median latitude and longitude, and p90 the distance from it that holds 90 % of the addresses, in metres.
-- An address in another state than its postcode's is counted in 'other' and decides nothing: a postcode of Rio Grande do Sul
-- has 805 of them in Amapa. A postcode with no address in its own state has no point.
INSERT INTO point
WITH b AS MATERIALIZED (SELECT a.*, s.code IS NOT NULL AS own FROM a LEFT JOIN states s ON a.cep BETWEEN s.first AND s.last AND s.code = a.mun // 100000),
 c AS (SELECT cep, median(lat) FILTER (own) lat, median(lng) FILTER (own) lng, count(*) FILTER (own) n, count(*) FILTER (NOT own) other,
         count(DISTINCT mun) FILTER (own) muns, mode(mun) FILTER (own) mun FROM b GROUP BY cep)
SELECT c.*, r.p90 FROM c LEFT JOIN (SELECT b.cep, quantile_cont(metres(b.lat, b.lng, c.lat, c.lng), 0.9) p90 FROM b JOIN c USING (cep) WHERE b.own GROUP BY b.cep) r USING (cep);
