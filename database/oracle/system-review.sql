-- GUJAJOB - queries for the review of ASS-004 (asset allocation screen)
-- Schema: ASSET on orclpdb
-- 382 = org_id of the logged-in user (Procurement Division)


-- 1. where the user's org sits in the hierarchy
--    -> level 3: Department -> Finance Division -> Procurement Division
SELECT LEVEL AS lvl, org_id, org_code, org_name
FROM   glb_organization
START  WITH org_id = 382
CONNECT BY PRIOR org_org_id = org_id
ORDER  BY LEVEL DESC;


-- 2. direct children vs every descendant of that org
--    -> 3 and 3, so both readings of the rule give the same list here
SELECT (SELECT COUNT(*) FROM glb_organization WHERE org_org_id = 382) AS direct_children,
       (SELECT COUNT(*) FROM glb_organization WHERE org_id <> 382
          START WITH org_id = 382 CONNECT BY PRIOR org_id = org_org_id) AS all_descendants
FROM   dual;


-- 3. the two filters side by side
--    current: 890 rows, 506 of them share a name with another row
--    proposed: 3 rows, no repeated names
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


-- 4. what the proposed filter would give every user
--    -> 6 of 13 users get 0 rows, because their own unit has no children
SELECT u.id, u.user_name, o.org_name, o.zone_flg,
       (SELECT COUNT(*) FROM glb_organization k WHERE k.org_org_id = u.org_id) AS selectable_orgs
FROM   sys_user u
LEFT   JOIN glb_organization o ON o.org_id = u.org_id
ORDER  BY selectable_orgs, u.id;


-- 5. why org_name repeats: three different cases, none of them junk
--    -> 43 groups are the same unit name in different offices
--       77 groups are two import generations of one office
--        7 groups match on name, parent and code as well
SELECT 'same name, different parent' AS kind,
       (SELECT COUNT(*) FROM (SELECT org_name FROM glb_organization
          GROUP BY org_name HAVING COUNT(*) > 1))
     - (SELECT COUNT(*) FROM (SELECT org_name, org_org_id FROM glb_organization
          GROUP BY org_name, org_org_id HAVING COUNT(*) > 1)) AS groups
FROM   dual
UNION ALL
SELECT 'same name and parent, different code',
       (SELECT COUNT(*) FROM (SELECT org_name, org_org_id FROM glb_organization
          GROUP BY org_name, org_org_id HAVING COUNT(*) > 1))
     - (SELECT COUNT(*) FROM (SELECT org_name, org_org_id, org_code FROM glb_organization
          GROUP BY org_name, org_org_id, org_code HAVING COUNT(*) > 1))
FROM   dual
UNION ALL
SELECT 'same name, parent and code',
       (SELECT COUNT(*) FROM (SELECT org_name, org_org_id, org_code FROM glb_organization
          GROUP BY org_name, org_org_id, org_code HAVING COUNT(*) > 1))
FROM   dual;


-- 6. even those 7 groups are not copies: the rows differ in real columns,
--    so there is nothing to delete
SELECT org_id, org_abbr, zone_flg, prov_province_id, center_center_id,
       TO_CHAR(create_date, 'YYYY-MM-DD') AS created, dpis_org_code
FROM   glb_organization
WHERE  org_id IN (1516, 4668)
ORDER  BY org_id;


-- 7. every column that points at an organization, checked for orphans
--    -> 0 everywhere
SELECT 'ASSET.ORG_ID' AS column_checked,
       COUNT(*) AS orphans FROM asset x
  WHERE x.org_id IS NOT NULL AND x.org_id <> 0
    AND NOT EXISTS (SELECT 1 FROM glb_organization g WHERE g.org_id = x.org_id)
UNION ALL
SELECT 'ASSET.SUB_ORG_ID', COUNT(*) FROM asset x
  WHERE x.sub_org_id IS NOT NULL AND x.sub_org_id <> 0
    AND NOT EXISTS (SELECT 1 FROM glb_organization g WHERE g.org_id = x.sub_org_id)
UNION ALL
SELECT 'ASSET_ASSIGNMENT.TARGET_ORG_ID', COUNT(*) FROM asset_assignment x
  WHERE x.target_org_id IS NOT NULL AND x.target_org_id <> 0
    AND NOT EXISTS (SELECT 1 FROM glb_organization g WHERE g.org_id = x.target_org_id)
UNION ALL
SELECT 'ASSET_SELLING.REQ_ORG_ID', COUNT(*) FROM asset_selling x
  WHERE x.req_org_id IS NOT NULL AND x.req_org_id <> 0
    AND NOT EXISTS (SELECT 1 FROM glb_organization g WHERE g.org_id = x.req_org_id)
UNION ALL
SELECT 'MATERIAL_INVENTORY.ORG_ID', COUNT(*) FROM material_inventory x
  WHERE x.org_id IS NOT NULL AND x.org_id <> 0
    AND NOT EXISTS (SELECT 1 FROM glb_organization g WHERE g.org_id = x.org_id)
UNION ALL
SELECT 'SYS_USER.ORG_ID', COUNT(*) FROM sys_user x
  WHERE x.org_id IS NOT NULL AND x.org_id <> 0
    AND NOT EXISTS (SELECT 1 FROM glb_organization g WHERE g.org_id = x.org_id)
UNION ALL
SELECT 'GLB_ORGANIZATION.ORG_ORG_ID', COUNT(*) FROM glb_organization x
  WHERE x.org_org_id IS NOT NULL AND x.org_org_id <> 0
    AND NOT EXISTS (SELECT 1 FROM glb_organization g WHERE g.org_id = x.org_org_id);


-- Open questions for the review
-- 1. direct children only, or every descendant?
-- 2. users whose unit has no children (6 of 13) - can they allocate at all?
-- 3. should the user's own org be selectable as well?
-- 4. same rule on every screen, or only this one?
-- 5. is zone_flg still used for anything after this change?
