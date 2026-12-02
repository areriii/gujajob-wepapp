-- ASS-004: organization list for "receiving unit" dropdown
-- Comparing the current filter (zone_flg) with the proposed one (org_org_id)
-- Schema: ASSET, table GLB_ORGANIZATION (2157 rows)
--
-- Replace 382 with another org_id to test a different user (see query 1).
-- 382 = Procurement Division, the account used for the demo.


-- 1. org_id of every user
SELECT u.id, u.user_name, u.org_id, o.org_name, o.zone_flg
FROM   sys_user u
LEFT   JOIN glb_organization o ON o.org_id = u.org_id
ORDER  BY u.id;


-- 2. which zone the user belongs to  -> C
SELECT zone_flg
FROM   glb_organization
WHERE  org_id = 382;


-- 3. current filter: zone C sees every org with zone_flg = 'C'
--    -> 890 rows, 384 distinct names, 506 duplicates
SELECT COUNT(*) AS total_orgs,
       COUNT(DISTINCT org_name) AS distinct_names,
       COUNT(*) - COUNT(DISTINCT org_name) AS duplicated
FROM   glb_organization
WHERE  UPPER(zone_flg) = 'C';


-- 4. the most repeated names in that list
SELECT org_name, COUNT(*) AS times_repeated
FROM   glb_organization
WHERE  UPPER(zone_flg) = 'C'
GROUP  BY org_name
HAVING COUNT(*) > 1
ORDER  BY COUNT(*) DESC
FETCH  FIRST 10 ROWS ONLY;


-- 5. because of that, the dropdown has to join the parent org
--    and show "org_name - parent_name" so the rows can be told apart
SELECT o.org_id, o.org_code, o.org_name, p.org_name AS parent_name
FROM   glb_organization o
LEFT   JOIN glb_organization p ON p.org_id = o.org_org_id
WHERE  UPPER(o.zone_flg) = 'C'
ORDER  BY o.org_name, o.org_id
FETCH  FIRST 20 ROWS ONLY;


-- 6. proposed filter: direct children of the user's own org
--    -> 3 rows, no duplicate names, so org_name alone is enough
SELECT org_id, org_name
FROM   glb_organization
WHERE  org_org_id = 382
ORDER  BY org_name, org_id;


-- 7. side by side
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


-- 8. effect on every user
--    6 of 13 users get 0 because their own unit is a leaf of the tree
SELECT u.id, u.user_name, o.zone_flg,
       (SELECT COUNT(*) FROM glb_organization k WHERE k.org_org_id = u.org_id) AS selectable_orgs
FROM   sys_user u
LEFT   JOIN glb_organization o ON o.org_id = u.org_id
ORDER  BY u.id;


-- 9. fallback currently in the code for those users: their own org
--    214 = a unit with no children
SELECT org_id, org_name
FROM   glb_organization
WHERE  org_id = 214;


-- 10. org_code layout, e.g. 24010000
--     24 = office / province, 01 = unit inside it, 0000 = spare level
SELECT org_id, org_code, org_name
FROM   glb_organization
WHERE  org_code BETWEEN '24000000' AND '25999999'
ORDER  BY org_code;


-- 11. repeated names are different units in different offices, not bad data
SELECT c.org_id, c.org_code, p.org_name AS belongs_to
FROM   glb_organization c
LEFT   JOIN glb_organization p ON p.org_id = c.org_org_id
WHERE  c.org_name = 'งานบริหารทั่วไป'
AND    c.org_code LIKE '13%'
ORDER  BY c.org_code;


-- 12. breakdown of the 886 rows that share a name with another row
--     -> 43 / 77 / 7 groups
SELECT 'same name, different parent' AS kind,
       (SELECT COUNT(*) FROM (SELECT org_name FROM glb_organization
          GROUP BY org_name HAVING COUNT(*) > 1))
     - (SELECT COUNT(*) FROM (SELECT org_name, org_org_id FROM glb_organization
          GROUP BY org_name, org_org_id HAVING COUNT(*) > 1)) AS groups
FROM dual
UNION ALL
SELECT 'same name and parent, different code',
       (SELECT COUNT(*) FROM (SELECT org_name, org_org_id FROM glb_organization
          GROUP BY org_name, org_org_id HAVING COUNT(*) > 1))
     - (SELECT COUNT(*) FROM (SELECT org_name, org_org_id, org_code FROM glb_organization
          GROUP BY org_name, org_org_id, org_code HAVING COUNT(*) > 1))
FROM dual
UNION ALL
SELECT 'same name, parent and code',
       (SELECT COUNT(*) FROM (SELECT org_name, org_org_id, org_code FROM glb_organization
          GROUP BY org_name, org_org_id, org_code HAVING COUNT(*) > 1))
FROM dual;


-- Open questions
-- 1. direct children only, or all descendants (CONNECT BY)?
-- 2. users whose unit has no children (6 of 13) - can they assign at all?
-- 3. should the user's own org be selectable as well?
-- 4. same rule everywhere, or only on this screen?
-- 5. is zone_flg still used for anything after this change?
