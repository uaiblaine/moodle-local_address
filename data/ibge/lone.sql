-- A postcode the census met at fewer than 10 addresses has a spread near zero, right or wrong. Its numeric neighbours tell the
-- two apart: the median point of up to 20 of them (same first five digits, 10 addresses or more, spread of up to 2 km). When
-- there are 5 of them or more and it is more than 5 km from that point, the distance is its spread: whoever reads the table
-- knows the town and claims no place.
CREATE OR REPLACE TABLE neighbours AS
WITH good AS (SELECT cep, lat, lng, row_number() OVER (ORDER BY cep) i FROM point WHERE n >= 10 AND p90 <= 2000),
 few AS (SELECT p.cep, p.lat, p.lng FROM point p WHERE p.n BETWEEN 1 AND 9),
 placed AS (SELECT f.cep, f.lat, f.lng, coalesce(g.i, 0) i FROM few f ASOF LEFT JOIN good g ON f.cep >= g.cep)
SELECT a.cep, count(*) many, metres(a.lat, a.lng, median(g.lat), median(g.lng)) away
FROM placed a JOIN good g ON g.i BETWEEN a.i - 9 AND a.i + 10 AND g.cep // 1000 = a.cep // 1000 GROUP BY a.cep, a.lat, a.lng;
CREATE OR REPLACE TABLE located AS
SELECT p.*, n.many, n.away, CASE WHEN n.many >= 5 AND n.away > 5000 THEN greatest(p.p90, n.away) ELSE p.p90 END spread
FROM point p LEFT JOIN neighbours n USING (cep);
