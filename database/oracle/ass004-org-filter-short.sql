-- ASS-004: organization list for the "receiving unit" dropdown
-- 382 = org_id of the logged-in user (Procurement Division)


-- 1. current filter: every organization in zone C
--    -> 890 rows, 384 distinct names, 506 duplicated names
SELECT COUNT(*) AS total_orgs,
       COUNT(DISTINCT org_name) AS distinct_names,
       COUNT(*) - COUNT(DISTINCT org_name) AS duplicated
FROM   glb_organization
WHERE  UPPER(zone_flg) = 'C';


-- 2. proposed filter: organizations under the user's own org
--    -> 3 rows, no duplicate names
SELECT org_id, org_name
FROM   glb_organization
WHERE  org_org_id = 382
ORDER  BY org_name;


-- 3. the two filters side by side
SELECT 'current (zone_flg = C)' AS filter_used,
       COUNT(*) AS total_orgs,
       COUNT(DISTINCT org_name) AS distinct_names,
       COUNT(*) - COUNT(DISTINCT org_name) AS duplicated
FROM   glb_organization
WHERE  UPPER(zone_flg) = 'C'
UNION ALL
SELECT 'proposed (org_org_id = 382)',
       COUNT(*),
       COUNT(DISTINCT org_name),
       COUNT(*) - COUNT(DISTINCT org_name)
FROM   glb_organization
WHERE  org_org_id = 382;
