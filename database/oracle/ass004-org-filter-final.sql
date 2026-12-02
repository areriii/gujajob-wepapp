-- ASS-004: organization list for the "receiving unit" dropdown
-- The two rules agreed with the supervisor, one per zone.


-- 1. CENTRAL (zone_flg = 'C')  -> 99 rows
--    Top-level central organizations, i.e. direct children of the department.
--    org_code <> '00000000' drops the second department row: the department
--    exists twice, as org_id 0 (code '0') and org_id 3643 (code '00000000'),
--    and the second one is a child of the first.
select org_id, org_code, org_name
from   glb_organization
where  zone_flg = 'C'
and    org_flg = 1
and    org_org_id = 0
and    org_code <> '00000000'
order  by org_code;


-- 2. REGIONAL - find the provincial office first
--    A regional user may sit one level below the provincial office (e.g. a
--    "งาน" unit), so the parent to filter on is not always their own org_id.
--    This walks up the tree to the first ancestor that is a direct child of
--    the department. Replace 1557 with the user's org_id.
--    1557 = งานธุรการ under สกจ.พระนครศรีอยุธยา  ->  returns 1514
select org_id, org_code, org_name
from   glb_organization
where  nvl(org_org_id, -1) = 0
start  with org_id = 1557
connect by prior org_org_id = org_id;


-- 3. REGIONAL (zone_flg = 'R')  -> 20 rows for 1514
--    Units under that provincial office.
select org_id, org_code, org_name
from   glb_organization
where  zone_flg = 'R'
and    org_flg = 1
and    org_org_id = 1514
order  by org_code;


-- 4. what both rules give every user  -> nobody gets 0 any more
--    Before this change, 6 of 13 users got 0 because their own unit is a leaf.
select u.id,
       o.org_name as user_org,
       o.zone_flg,
       case
         when upper(o.zone_flg) = 'C' then
           (select count(*) from glb_organization
             where zone_flg = 'C' and org_flg = 1
               and org_org_id = 0 and org_code <> '00000000')
         else
           (select count(*) from glb_organization k
             where k.zone_flg = 'R' and k.org_flg = 1
               and k.org_org_id = (select p.org_id from glb_organization p
                                    where nvl(p.org_org_id, -1) = 0
                                    start with p.org_id = u.org_id
                                    connect by prior p.org_org_id = p.org_id))
       end as selectable_orgs
from   sys_user u
left   join glb_organization o on o.org_id = u.org_id
order  by u.id;


-- 5. names that still repeat inside the central list  -> 4 pairs out of 99
--    Two import generations of the same office; org_code tells them apart.
select org_name, count(*) as times_repeated,
       listagg(org_code, ' / ') within group (order by org_code) as codes
from   glb_organization
where  zone_flg = 'C'
and    org_flg = 1
and    org_org_id = 0
and    org_code <> '00000000'
group  by org_name
having count(*) > 1
order  by org_name;
