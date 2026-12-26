-- Metres between two points. least() ignores a NULL in DuckDB, so a missing point is caught first.
CREATE OR REPLACE MACRO metres(a1,o1,a2,o2) AS CASE WHEN a1 IS NULL OR a2 IS NULL OR o1 IS NULL OR o2 IS NULL THEN NULL ELSE 2*6371008.8*asin(sqrt(least(1,pow(sin(radians(a2-a1)/2),2)+cos(radians(a1))*cos(radians(a2))*pow(sin(radians(o2-o1)/2),2)))) END;
