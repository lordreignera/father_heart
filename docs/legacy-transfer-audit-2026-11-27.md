# Legacy transfer audit — 27 November 2026

This is a read-only check of the current local databases and media files. The old PHP application is in `fathersheart1/`, its source database is `fathersheart`, and the Laravel target database is `fathersheart2`. No source or target records were changed during this audit. Counts are a point-in-time observation; repeat the checks if either database changes.

## What reconciled

| Check | Result |
| --- | ---: |
| Source tables counted | 215 |
| Source rows in all tables | 18,208 |
| Encrypted originals in `legacy_source_records` that matched the current source row and checksum | 18,208 |
| Recipient-shaped source tables | 190 |
| Recipient rows mapped to a person and assessment | 17,768 / 17,768 |
| Mission tables represented by historical distribution events | 189 / 189 |
| Separate `recipients` rows preserved and mapped without an invented event | 8 / 8 |
| Recipient mapping, field, identity, checksum, and event-link errors | 0 |
| Source/archived media files with matching relative path and SHA-256 | 9,751 / 9,751 |
| Missing, extra, or changed files in that archive comparison | 0 |

The source-row comparison covers all columns in all 215 source tables through the encrypted originals. The recipient reconciliation compares the mapped name, phone, selected assessment fields, and event link. These checks show the transfer is intact at the storage and mapped-row level; they do not establish that old answers were accurate or that two old rows refer to different people.

The target currently has 17,770 people: 17,768 imported rows and two later local entries. All 17,768 imported assessments are still marked as historical, and none has a recorded staff verification. The 440 other old rows are preserved as encrypted originals but are not all first-class operational records. They include 187 distribution registry rows, 132 `all_districts` rows, 59 ratings, stock snapshots, team entries, and image references. Historical admin screens expose the preserved registry, location, team, feedback, inventory, and image-reference data.

## Remaining review and mapping work

- **Person identity:** Import deliberately created one person per old recipient row. It did not merge people with similar names. Staff must review duplicates before treating 17,768 rows as 17,768 distinct people.
- **Locations and event dates:** 435 imported assessments have no matched district. Nineteen of 189 historical events have no assigned district: nine have no registry entry, seven have conflicting registry districts, and three have an unmatched or ambiguous district name. Historical source dates may be edit dates; event labels inferred from table names are not confirmed event dates.
- **Old ratings:** All 59 rows are preserved in Historical Feedback, but none was automatically written to `assessments.story_rating`. The old rating uses staff and recipient names, not a stable recipient ID. A name-only check found 47 ratings with one exact person-name match, one with multiple person matches, and 11 without an exact match; three recipient names have multiple ratings. Linking or combining these values needs review. New story ratings are stored separately on assessments.
- **Photos:** The source and private archive contain the same 9,751 files, but old before/after references include 6,273 paths with no source file, 42 existing files that failed the image check, and 17,787 empty slots. There are 11,434 image-found references to 9,573 distinct files. Filename reuse can misidentify a person. Historical images shown to staff are unverified and private; no media consent records were imported.
- **Stock and access:** Sixteen old item types exist in new inventory, but old counters were not used as opening balances or movements. A physical stock count is required. Old staff credentials and password hashes were not imported as Laravel accounts.
- **Backups:** The documented SQL backup and restore checks were done on 16 November 2026. This audit did not make or restore a new backup of either live database. The media archives are local private copies; an off-machine protected backup and preservation of the Laravel encryption key remain important before cutover.

The old `causeofdisability` value is available through the assessment's encrypted original and shown by the current cause display when no reviewed cause has been entered. The full original questionnaire is available on each historical assessment. A staff member can use **Verify old data** on that assessment after comparing the source answers, person, event, location, and any photo match; this records the reviewer, time, and note. It does not confirm a device handover or permission to publish a photo.

## Search examples checked

`Nakamatte Norah` is present as a local person entry without an assessment. `Odong Nes` is present as a migrated recipient from `2017_may`; the longer phrase `Odong Nes Admin` is not a stored recipient name. The recipient page's main **Search recipients across all pages** field searches the full dataset. Search is separate from filters such as distribution event, district, and registration date; those filters still apply when selected.

## Commands used

All database checks below were run without write flags against the current local setup:

```text
php artisan legacy:audit
php artisan legacy:audit-event-coverage
php artisan legacy:reconcile-recipients
php artisan legacy:map-recipients
php artisan legacy:match-locations
php artisan legacy:match-event-locations
php artisan legacy:media-check
php artisan legacy:media-audit
```

The full media comparison used SHA-256 for every relative file path across the main image archive and both alternate archives. `legacy:audit` wrote its aggregate JSON report under `storage/app/private/legacy-audits`; that file contains table metadata and totals, not patient rows. No import, remapping, verification, or cutover was performed.
