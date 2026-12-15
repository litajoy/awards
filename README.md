# Member Awards for XenForo 2.3

Manually granted member awards. XenForo's built-in trophies are automatic; these are given by staff.

## Features (v1.0.0)

- **Award types** (Admin CP > Users > User customization > Member awards): title, description, Font Awesome icon or image, optional points, display order, enabled toggle.
  - **Permanent**: stays until revoked.
  - **Expiring**: has a default duration in days. Staff can override per grant (never, N days, or a specific date). Expired awards stop displaying right away and the hourly cron marks them inactive.
- **Granting and revoking**
  - Admin CP > Users > User customization > Member award grants: grant by username with a reason, filter by award/user/status, revoke.
  - On the front end, members with the *Grant and revoke awards* permission get a **Grant award** button and **Revoke** links on a member's **Awards** profile tab.
- **Display**
  - Award icons under the avatar in posts (the limit is set in Options > Member awards, and 0 hides them). An award won more than once shows a count badge.
  - **Awards** tab on member profiles with reason, date, giver, expiry and total points. Staff also see expired grants, dimmed.
  - The member gets an alert when they receive an award. They can opt out in their alert preferences.
- **Public awards page** at `/awards` (Members > Awards in the navigation): recent winners, then every award with its holder count. Each award has its own page listing current holders.

## Permissions

| Permission | Default |
| --- | --- |
| Member awards > View awards | Every group that can view the forum |
| Member awards > Grant and revoke awards | Administrators and Moderators groups |
| Admin CP pages | Any admin with "Manage trophies" or "Manage member awards" |

## Install

1. Admin CP > Add-ons > **Install/upgrade from archive** and upload `MemberAwards-x.y.z.zip`.
   You can also extract the zip and copy `upload/*` to your forum root, then install *Member Awards* from the add-on list.
2. Create awards under Users > Member awards.

## Planned later (schema is ready)

Community nominations and a review queue. `xf_ma_user_award.source` records how a grant was made (`manual` now) and `xf_ma_award.allow_nominations` is reserved. The `MemberAwards\Service\UserAward\Granter` service is the single path for creating grants, so a nomination approval can call it.

## Development

- PHP source: `src/addons/MemberAwards/`
- Templates are authored in `dev/templates/{admin,public}/`, phrases in `dev/phrases.php` and other data in `dev/data/`.
- `php dev/build.php` regenerates `src/addons/MemberAwards/_data/*.xml`. Add `--zip` to also write `releases/MemberAwards-<version>.zip`.
- For a new version, bump `version_id`/`version_string` in `addon.json`, add any `upgradeXXXXXXXStepN()` methods to `Setup.php`, then rebuild.

## Translations

Russian text for every phrase lives in `src/addons/MemberAwards/Translations/ru.php`. On install and every upgrade (and when you click **Rebuild award caches**), the add-on writes these phrases into each installed Russian language. Only this add-on's phrases are touched.

Do **not** import a partial language XML with "Overwrite language": XenForo replaces the whole language with the file's contents, so every other phrase falls back to English.
