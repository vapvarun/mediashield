---
journey: admin-lists
plugin: mediashield
priority: high
roles: [administrator]
covers: [admin-playlists, admin-tags, admin-videos, card:10526587425, card:10530930295, card:10598119587, card:10598118790, card:10598142631, card:10598152220]
prerequisites:
  - "Site reachable at $SITE_URL, Free active"
  - "25 or more published playlists (wp post generate --post_type=mediashield_playlist --count=25)"
estimated_runtime_minutes: 5
---

# Admin list screens show every row, a page at a time

A site with many playlists, tags or videos must reach every one from the
admin screens, not only the first page the REST API returns by default.

## Steps

1. card:10526587425 - Open MediaShield > Playlists. **Expect** the header counts every playlist (25+), 20 rows on page 1, a "Page 1 of 2" pager with Previous disabled; Next shows the remaining rows and Previous returns. Check at 1440px and 390px.

2. card:10530930295 - With 30+ videos (Bunny imports, a YouTube and a Vimeo video, two pages embedding a video), open MediaShield > Videos. **Expect** columns Video (thumbnail + title), Platform, Duration, Status (Ready / Encoding / Failed), Protection, Used in (links to the pages that embed it), Actions; "Page 1 of N" with 20 rows; no badge or platform name clipped or wrapped at 1440px (`scrollWidth <= clientWidth`), stacked cards and no horizontal scroll at 390px. At 1440 and 1280 all 8 header cells have a width above zero and line up with their row cells (left edges within 2px), the table is not wider than its card, and titles take one or two lines; at 1024 Duration and Used in step aside and nothing else is cut (bounce: the shared five-column nth-child widths zeroed Protection, Used in and Actions).
3. card:10530930295 - Set Platform = YouTube, then Protection = Strict. **Expect** only matching videos and the header count follows the filter. Clear both.
4. card:10530930295 - Search a few test videos, tick "Select all on this page", choose "Set protection: Basic", Apply. **Expect** "N updated." and every row now shows Basic. Tick two test drafts, choose "Move to Trash", Apply. **Expect** they leave the list; the Trash view lists them and "Restore" brings them back. Nothing is deleted at the video platform.
5. card:10530930295 - With Pro and a Bunny connection, the header shows "Import from Bunny" next to "Add New Video" and it opens the Bunny Library.
6. card:10598119587 - Trash one video, open Videos > Trash. **Expect** the row actions Restore and Delete permanently (no Edit), the same two in Bulk actions, and Delete permanently opening the plugin modal ("Delete permanently? ... This cannot be undone."). Confirming removes the row and the post. **On fail**: `src/admin/pages/Videos.js` (trash view actions), the videos REST delete with `force`.
7. card:10598118790 - Preview any video on Videos at 1440 and 390. **Expect** the modal title has the admin token padding (not flush to the edge), and the footer shows Platform and Duration as a spaced row. **On fail**: `src/admin/admin.css` (`.ms-preview-modal`).
8. card:10598142631 - Create a draft playlist (`wp post create --post_type=mediashield_playlist --post_status=draft`). Open Videos > Playlists. **Expect** it is listed with a Draft badge. **On fail**: `src/admin/pages/Playlists.js` (status list sent to REST).
9. card:10598152220 - Add a tag on Tags. **Expect** the "Tag created." toast is sized to its text (about 115px wide), not a 520px bar; a long error toast still wraps inside 520px. **On fail**: `src/admin/admin.css` (`.mediashield-toast .components-snackbar` width).

## Pass criteria
Every step's Expect holds.
