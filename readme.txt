=== MediaShield ===
Contributors: wbcomdesigns
Tags: video protection, watermark, video analytics, video player, video security
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.4.7
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Protect your video content with dynamic watermarking, session tracking, multi-platform support, engagement analytics, and milestone automation.

== Description ==

MediaShield protects your video content on WordPress with dynamic watermarking, session-based access control, engagement analytics, and milestone tracking. It supports self-hosted videos, YouTube, Vimeo, Bunny Stream, and Wistia embeds, so you keep your existing video hosting.

= Video Protection =

* **Dynamic Watermarking.** User-specific watermarks (name plus IP) overlaid on every video to deter unauthorized screen recording. Watermark position swaps at configurable intervals.
* **Anti-Download Protection.** Right-click blocking, keyboard shortcut prevention, devtools detection, and source URL hiding for self-hosted videos.
* **Domain Whitelisting.** Restrict video embeds to approved domains only.

= Session Tracking and Access Control =

* **HMAC Session Tokens.** Cryptographic session validation, so the token itself proves who started the session. Good performance even on busy sites.
* **Concurrent Stream Limits.** Configurable max simultaneous streams per logged-in user. Default is 2.
* **Login-Gated Playback.** Require users to log in before watching videos, or turn it off and let guests watch with their views still recorded.
* **Role-Based Restriction.** Restrict specific videos to certain WordPress roles.
* **30-Second Heartbeat.** Continuous progress tracking with automatic session cleanup.

= Analytics and Milestones =

* **Analytics Dashboard.** Views, sessions, completion rates, active viewers, top videos, and per-user drill-down.
* **Milestone Tracking.** Fires actions at 25%, 50%, 75%, and 100% completion thresholds.
* **Per-Video Tags.** Assign tags to users at milestone completion for LMS and CRM integration.

= Multi-Platform Support =

* **YouTube.** Protect YouTube embeds with watermark overlay and session tracking.
* **Vimeo.** Protect Vimeo embeds with the full protection suite.
* **Bunny Stream.** Native support for Bunny.net video hosting.
* **Wistia.** Protect Wistia inline embeds.
* **Self-Hosted.** Upload and protect MP4, WebM, MOV, and M4V files from Videos, Add New.

= Player Controls =

* **Speed Control.** Playback speed adjustment for self-hosted videos.
* **Keyboard Shortcuts.** Space, arrow keys, M (mute), F (fullscreen) when the player is focused.
* **Sticky Player.** Player sticks to a corner when scrolling past a playing video.
* **End Screen CTA.** Configurable call-to-action after video completion.
* **Per-Video Overrides.** Override global settings on individual videos.

= Developer Friendly =

* **Gutenberg Blocks.** Video, Playlist, and My Videos blocks with full block editor integration.
* **Shortcodes.** `[mediashield id=X]` for protected videos. `[mediashield_my_videos]` for watch history.
* **REST API.** 23 REST routes for tags, sessions, playlists, uploads, streaming, settings, and analytics.
* **Hooks and Filters.** 15 actions and 29 filters for custom integrations (LMS, CRM, etc.).
* **Output Buffer Detection.** Finds videos from your MediaShield library anywhere on the page, whatever wrote the markup, and wraps them. Videos MediaShield does not manage are left alone.

= Privacy and Compliance =

* **GDPR Compliant.** Built-in personal data exporter and eraser for WordPress privacy tools.
* **Data Anonymization.** PII is anonymized during erasure while aggregate analytics are retained.

= Pro Features =

[MediaShield Pro](https://wbcomdesigns.com/downloads/mediashield-pro/) extends the free plugin with:

* **Platform Connections.** Browse and bulk import videos from Bunny, YouTube, Vimeo, and Wistia.
* **Advanced Watermark.** 7 configurable fields: username, email, IP, user ID, timestamp, site name, custom text.
* **Heatmap Analytics.** Per-video playback heatmaps with 10-second position buckets and retention curves.
* **Realtime Dashboard.** Live active viewer count with 15-second auto-refresh.
* **Suspicious Activity Detection.** Multi-IP, devtools, and rapid seek detection with alert management. Optional VPN and proxy detection needs your own lookup API key.
* **Milestone Actions.** Tag user, send email, or fire webhook at completion milestones.
* **Weekly Digest.** Automated analytics summary email to site admins.
* **CSV and PDF Export.** Export watch sessions, milestones, and per-user summaries as CSV, or generate async PDF reports.

== Installation ==

1. Upload the `mediashield` folder to `/wp-content/plugins/`.
2. Activate the plugin through the Plugins menu in WordPress.
3. Follow the setup wizard to configure your initial settings.
4. Create your first video under MediaShield, Videos.
5. For Pro features, install and activate MediaShield Pro separately.

= Requirements =

* WordPress 6.5 or higher
* PHP 8.1 or higher

== Frequently Asked Questions ==

= Which video platforms are supported? =

MediaShield supports self-hosted videos (MP4, WebM, MOV, M4V), YouTube, Vimeo, Bunny Stream, and Wistia. The free plugin detects and protects embeds from all platforms. Pro adds direct API connections for browsing, importing, and uploading.

= Does MediaShield work with page builders? =

Yes, for videos you have added to MediaShield. There is no builder widget to drag in, but MediaShield scans the finished page and wraps any video that matches one in your library, matched on its platform video ID or its file URL. That works with Elementor, Beaver Builder, Divi, WPBakery, and any builder that outputs standard video or iframe elements. A video you never added to MediaShield is left exactly as the builder wrote it.

= Does it work with LMS plugins? =

Yes. MediaShield works alongside LearnDash, LifterLMS, Tutor LMS, Sensei, and other LMS plugins. Use the `mediashield_milestone_reached` action to integrate with LMS completion tracking.

= Does Hide Video Source URL work on YouTube and Vimeo? =

No, and it cannot. It applies to self-hosted files only: those play through a permission-checked address, and the file path never appears in the page. A YouTube, Vimeo, Wistia, or Bunny embed has to hand the browser its own video ID for the platform's player to work, so there is nothing to hide.

= Can guests watch without logging in? =

Yes. Turn off Require Login and logged-out visitors can watch, with their views and watch time recorded. Milestones still need a logged-in user, because there is no account to attach them to.

= How does the watermark work? =

MediaShield renders a dynamic canvas overlay on top of the video player showing the viewer's display name and IP address. The watermark position changes at configurable intervals to prevent easy removal. Pro extends this with 7 configurable fields.

= How are concurrent streams limited? =

Each logged-in user is allowed a configurable number of simultaneous video streams. Default is 2. When the limit is reached, the user must close another video before starting a new one. Sessions are tracked via HMAC tokens with 30-second heartbeats. Logged-out visitors are not limited, because there is no account for them to share.

= Will MediaShield slow down my site? =

No. MediaShield only loads its CSS and JavaScript on pages that contain video content. Pages without videos have zero performance impact. Session validation uses HMAC cryptography with no database lookups.

= Is it GDPR compliant? =

Yes. MediaShield registers personal data exporters and erasers with the WordPress privacy tools. Erasure anonymizes watch sessions: the IP address and user agent are cleared and each session is unlinked from the account, while aggregate analytics are retained. Archived sessions are covered too, in both the export and the erasure.

= Can I customize the access control logic? =

Yes. Use the `mediashield_can_watch` filter to implement custom access logic:

`add_filter( 'mediashield_can_watch', function( $allowed, $video_id, $user_id ) {`
`    // Your custom logic here`
`    return $allowed;`
`}, 10, 3 );`

= Does it support multisite? =

Yes. MediaShield is multisite-aware with per-site tables using `$wpdb->prefix`. Pro adds network-wide platform connections.

== Screenshots ==

1. Admin dashboard with video analytics overview
2. Video protection settings with per-video overrides
3. Dynamic watermark overlay on video player
4. Setup wizard for first-time configuration
5. Gutenberg Video block in the editor
6. Session tracking with concurrent stream management

== Changelog ==

= 1.4.7 - January 2027 =

* New      - AI assistants can manage the video library, playlists, tags and reports through the WordPress Abilities API (WordPress 6.9+), for administrators only. Deleting asks for a confirmation first.
* New      - AI assistants can also read and change the settings, finish the setup and show what is on the site.
* New      - Demo content: four open films with a playlist and watch reports, added and removed with one ability or with wp mediashield demo.
* Improve  - On phones the seek bar has its own row, so a tap lands where the member aims.
* Fix      - The time beside the seek bar changes the moment a member jumps to another part, also while the stream is still loading.
* Fix      - Replacing a video's file makes a new still picture and removes the old one. A picture you chose yourself is never replaced.
* Fix      - The Featured image box shows the still picture right after an upload, without a reload.
* Fix      - A signed embed link plays in an app for the member it was made for.
* Fix      - A file replaced by a new upload is deleted, so old video files no longer fill the disk. The edit screen says so before you upload.
* Fix      - On phones every playback speed and video quality can be seen and tapped.
* Fix      - The Get started card on the Dashboard and Analytics screens has the same inner spacing as the other cards.
* Fix      - Deleting a video permanently leaves no stray row behind in the database.
* Fix      - Deleting a video also removes the still picture MediaShield made for it when you had replaced it with your own. Your picture stays.
* Fix      - Uninstalling the plugin no longer logs database errors about missing tables.
* Fix      - On older WordPress versions a video gets its still picture from YouTube, Vimeo, Bunny or Wistia again.
* Fix      - Deleting the plugin also removes its license data and its weekly license check.
* Dev      - The ability mediashield/list-my-videos is gone; members and apps use the REST route /analytics/my-videos. All abilities now share the category mediashield.
* Dev      - The ability mediashield/read-settings is now get-settings, and update-settings takes { settings: { id: value } }.
* Compat   - Aligned with MediaShield Pro 1.4.7. Install both updates together.

= 1.4.6 - December 2026 =

A player that fits phones and themes, a sharper watermark, cleaner admin screens and video ads that respect their break. Released with MediaShield Pro 1.4.6.

* New      - The Videos Trash view can delete videos permanently, one at a time or in bulk, and a trashed video shows "In Trash".
* New      - Settings has a Post-roll switch for the whole site.
* Improve  - With WB Ad Manager, a video ad plays only in the break its "Plays in" setting allows.
* Improve  - The player fits a phone held sideways, and fullscreen uses the visible screen area.
* Improve  - The watermark is sharp on high-density screens, and long watermark text wraps inside the player.
* Improve  - The login and no-access messages fit a phone player down to 320px, and a guest is asked to log in with an account that has access.
* Improve  - The sticky mini player keeps its close button above the player and a slim control bar on phones.
* Improve  - Protection settings fold away while Protect videos is off.
* Improve  - Playlists lists drafts, pending and private playlists with a status badge, like Videos.
* Improve  - Dashboard and Milestones show the same milestone badge, and the upgrade note says what Pro adds.
* Improve  - A deleted member shows as "Deleted member" on every analytics screen.
* Improve  - The video edit screen shows the Player box in the main column, and each override shows the site value it replaces.
* Improve  - The setup wizard keeps its place while a video uploads.
* Improve  - Plain wording and sentence case on every label, with no em dashes.
* Fix      - Fullscreen fills the screen for YouTube videos on themes that size YouTube frames, such as Reign.
* Fix      - No black strip under the player on themes that add paragraphs after shortcodes.
* Fix      - Preview plays a self-hosted file link again.
* Fix      - The Resume chip no longer covers an embed's own controls.
* Fix      - Deleting a video removes the poster MediaShield made for it, unless something else still uses it.
* Fix      - Notices size to their message instead of a fixed width.
* Fix      - Paged analytics and tag lists accept only a valid page and page size.
* Compat   - Ad break placement needs WB Ad Manager Pro 3.2.1 or later; older versions fill breaks in turn as before.
* Compat   - Aligned with MediaShield Pro 1.4.6. Install both updates together.

= 1.4.5 - December 2026 =

Per-lesson watch progress, protection that covers every lesson on a file, and safer gated embeds. Released with MediaShield Pro 1.4.5.

* New      - Every member and owner outcome runs as a WordPress ability, so AI agents and automations can list, protect, tag and report on videos through the same permission checks as the screens.
* New      - Protecting a file that several Learnomy lessons use moves it into protected storage once every lesson on it plays the protected video.
* Improve  - The same video on two lessons keeps a separate watch record for each lesson, so watching one never completes the other. My Videos and analytics still count the video as a whole.
* Improve  - The same Bunny video placed twice on one page records progress from either player.
* Improve  - A Basic-protection video with a watch rule offers Resume at the last position.
* Improve  - Buttons in the player and My Videos take their fill and text from the theme's button colours, so they stay readable in dark mode, and an owner's player accent gets the text colour that contrasts with it.
* Improve  - The fullscreen button no longer covers Bunny, Vimeo or Wistia controls, and Bunny videos no longer offer picture-in-picture, which showed the video without its watermark.
* Improve  - The My Videos route is paged and reports totals.
* Fix      - Viewers > Stop playback now stops the video: the member's player pauses within about 30 seconds with a short note, and a protected file stops streaming.
* Fix      - A video added on the classic Add New Video screen with no title takes the platform's title or the file name, instead of saving as "(no title)".
* Fix      - The Videos screen's protection filter and bulk action show the current site default right after it changes in Settings.
* Fix      - The personal data export no longer lists an empty "Time Watched" row for a member with no watch history.
* Fix      - My Videos titles are 40px tap targets on phones, like the filters and Resume.
* Fix      - Analytics, Viewers, Milestones, Playlists, Tags and Settings offer Try again after a failed request, and the range buttons work again without a reload.
* Fix      - After Stop playback, the member's Viewers row stops showing "Watching now" straight away.
* Fix      - Restoring a video or playlist from the Trash brings it back with the status it had, instead of as a draft that every embed reported as unavailable.
* Fix      - Deactivating or uninstalling clears every MediaShield background job.
* Fix      - Asking for a video that does not exist answers "Video not found." instead of "not allowed".
* Security - A gated video placed as a raw embed is withheld from viewers who may not watch it on archives, search, feeds, excerpts and REST responses, not only on its own post.
* Security - A watch record is kept only for a lesson its integration confirms plays the video, with at most 50 lesson records per member and video.
* Dev      - New filters mediashield_progress_context_valid and mediashield_post_shows_video, and the background job ms_recheck_library_file.
* Compat   - Learnomy 2.4.1 and 2.4.2: per-lesson watch progress and protect-everywhere work with both. With Learnomy 2.4.1 the file moves once the lesson is saved.
* Compat   - Aligned with MediaShield Pro 1.4.5. Install both updates together.

= 1.4.4 - November 2026 =

A guided first run, a calmer player, clearer video and tag lists, and a safer update for member tags. Released with MediaShield Pro 1.4.4.

* New      - First run is four steps built from your own content, on the Dashboard and every Analytics screen.
* New      - The setup wizard asks who can watch in two plain choices, and Save & Continue adds the video link you pasted once.
* New      - The Videos list shows a thumbnail for platform videos and uploads, and a "Length needed" chip when a watch-rule video has no known length.
* New      - Used in lists every post, page and Learnomy lesson (drafts included) that plays a video: the Videos list shows the first five and Show all places lists the rest.
* New      - Video tags and member milestone tags are kept apart. Tags can be renamed, and the Videos list can be filtered by tag.
* New      - Viewers shows Stop playback only for members who are watching now.
* Improve  - Adding or editing a video from a link needs no account, an upload shows its file name, and a removed video is easy to find.
* Improve  - The end of a video counts as 100 percent, short clips resume, and watched time counts from the first second to the pause.
* Improve  - Vimeo shows one fullscreen button, and a platform video's own picture sits under a clear cover.
* Improve  - Unavailable videos, playlist start, My Videos and the watermark read clearly in every state.
* Improve  - A lesson's watch rule is measured at None and Basic protection without turning on anything else from Standard.
* Improve  - Used in, My Videos and old playlist links read a stored index instead of scanning post content on every view.
* Improve  - A video's length is read when you save a Vimeo link, and existing lengths are read in the background after the update.
* Improve  - The playlist editor counts exactly what the page plays.
* Improve  - Admin and block strings translate, and small admin wording, colour and count fixes are applied across the screens.
* Fix      - Links that 1.4.3 saved with a platform keep playing after the update.
* Fix      - The ad timeline shows an ad's own progress while the ad plays.
* Fix      - A double press on Save & Continue no longer adds the first video twice.
* Fix      - The member tag clean-up runs in the background and removes only tags a milestone created, never your own.
* Fix      - Dashboard Views count each member once per video in the period, however often they replay it, and Top Videos and the chart use the same count.
* Fix      - The admin says Views for the count, playback sessions for single plays and watch history for what is kept, instead of "viewings".
* Fix      - A Bunny Stream embed shows one fullscreen button, MediaShield's, and when the browser refuses fullscreen the player fills the window instead of doing nothing.
* Fix      - The Video block's editor preview shows its placeholder when the video's thumbnail cannot load, instead of a broken image.
* Fix      - An instructor who may upload files but not edit posts can add their own uploaded video to MediaShield and it plays straight away, never someone else's file.
* Security - Hardened playback checks for members who may not watch and for guest access grants.
* Security - Tag routes now check that you can edit the video, and renaming or deleting a tag needs the Manage categories capability.
* Dev      - New filter mediashield_create_video adds a video the way Add New does, for other plugins to call.
* Dev      - New action mediashield_watched_share fires when a member's watched share of a video grows, with the share before and after.
* Compat   - Aligned with MediaShield Pro 1.4.4. Install both updates together.

= 1.4.3 - November 2026 =

Bunny Stream, the player, the admin menu and the dashboard get a round of work, and lesson videos can require a watched percentage before Complete. Released with MediaShield Pro 1.4.3.

* New      - Learnomy lessons can require a percentage of the video to be watched before Complete unlocks. Only time actually spent watching counts, so dragging to the end does not unlock it.
* New      - The player shows one MediaShield control bar. The browser's own controls and picture-in-picture are off, so there is no second fullscreen icon.
* New      - A small "Resume from" chip appears above the controls at the exact place the member stopped, even after rewinding. It shows only between 10 seconds and 95 percent of the video.
* New      - A member who may not watch a video sees why, with the course named and a View course button. Learnomy and other integrations can supply their own wording and link.
* New      - Settings has a section list, search, a Saved message, and links straight to a section, for example #/settings/integrations.
* New      - The admin menu groups its screens into six groups instead of 15 flat items.
* New      - The dashboard shows every day on the chart, one milestone line per viewer, a Protection card and a first-run checklist.
* New      - The Videos list shows thumbnail, duration, status and where each video is used, with filters, bulk actions and trash.
* New      - Uploads check the file size before sending, show progress, lock the picker while uploading and name the target.
* New      - A Tags field on the video edit screen: pick existing tags or type a new one.
* New      - A video's featured image shows as a click-to-play cover on YouTube, Vimeo, Wistia and Bunny embeds.
* Improve  - The watermark shows name and email by default on new installs. The IP address is opt-in, with a privacy note.
* Improve  - The "Protected by MediaShield" badge is off on new installs, and is a clear pill when you turn it on.
* Improve  - Sites updating from 1.4.2 are offered the new watermark and badge defaults once, and nothing changes until you choose.
* Improve  - A stalled stream reconnects once, then offers Try again, and Safari no longer freezes silently at 0:00.
* Improve  - The Playlists screen pages through every playlist, and the Tags list shows how many videos use each tag.
* Improve  - The watermark keeps clear of the YouTube, Vimeo and Wistia title and control bars.
* Improve  - Times in the admin follow one site timezone and one date format.
* Improve  - The protection level descriptions say that the site-wide Require Login setting still applies at None.
* Improve  - Help for Block Save Shortcut and Skip Delay now describes what they really do.
* Fix      - Uploaded videos play again when Hide Video Source URL is off.
* Fix      - Only Media Library files are moved into the protected folder. Files from other plugins, such as WPMediaVerse, stay where they are, and files 1.4.2 moved are put back after the update.
* Fix      - A video set to Any role plays for every allowed viewer.
* Fix      - Allowed Domains lets a signed-in student in when they open a lesson from a link on another site. Embeds on other sites are still refused.
* Fix      - The Basic protection level blocks right-click on its videos, and the Strict level always keeps the video file address out of the page.
* Fix      - Turning off Show Break Markers hides the ad-break markers on the timeline.
* Fix      - Developer tools detection and its full-page message run only on pages that show a protected video.
* Fix      - Watch progress can no longer be sent below zero.
* Fix      - A member who left a video without pressing play keeps their resume point.
* Fix      - Choosing a second file mid-upload no longer starts a second upload.
* Security - A Learnomy lesson gives a logged-in viewer a playback link only when that viewer may watch the video.
* Compat   - Aligned with MediaShield Pro 1.4.3. Install both updates together.

= 1.4.2 - November 2026 =

Security release: self-hosted videos picked from the Media Library are now protected like uploaded ones.

* New      - Watermark setting Keep the watermark at the edges keeps the watermark in the corners, off the centre of the video. Off by default.
* New      - A Revoke session button on each Viewers row ends that member's active watch sessions after you confirm on the screen.
* Improve  - Existing Media Library videos move to the protected folder in the background after the update, and playback keeps working throughout.
* Improve  - A file also used elsewhere, such as in a post, an Elementor page, an ACF field, a widget or a Learnomy lesson, stays where it is, and a notice lists those videos with how to protect them.
* Improve  - Deleting a video or uninstalling MediaShield puts a moved file back in its Media Library place instead of deleting it.
* Improve  - A viewer's watch history on the Viewers screen is paged, 20 sessions at a time with Previous and Next, instead of stopping at the 100 most recent.
* Improve  - The Viewers list is paged, 20 viewers at a time with Previous and Next, so a site with thousands of viewers can reach every one instead of the 20 most recent.
* Fix      - Allowed Domains no longer blocks your own students who open a lesson from a bookmark, an email link or after logging in; embeds on other sites are still checked.
* Fix      - A role given the upload permission gets a Videos menu with Add New, and sees only its own videos unless it can edit others' posts.
* Fix      - For that role, the All, Published, Drafts and Trash counts above the Videos list count only its own videos, the ones the list shows.
* Fix      - A video whose watch session cannot start stays stopped with a message and a retry, instead of playing without its watermark.
* Fix      - Watch progress, completion, resume, milestones and lesson auto-complete keep recording past the first two minutes of a video.
* Fix      - Videos added from the setup wizard or the Video block follow Settings > Default Protection Level instead of always being saved as Standard, so on a site whose default is not Standard they now play at that default.
* Fix      - The Videos list shows "Default" with the site's level, such as "Default (Standard)", for a video that follows the site default, instead of "None".
* Fix      - The Video block's Protection Level list has a Site default choice, and the block preview in the editor shows the video's featured image.
* Fix      - The LMS Integration upsell and the video screen no longer list Learnomy for lesson linking and auto-complete, which work with LearnDash, Tutor LMS and LifterLMS.
* Fix      - A YouTube or Vimeo video pasted in the setup wizard or the Video block takes its real title instead of "youtube - VIDEO_ID".
* Fix      - Leaving a video before the first progress save keeps the place reached, so the member can resume.
* Fix      - A number setting sent as text, such as watermark opacity "abc", is refused instead of saved as 0.
* Fix      - Analytics count a session only once the video played, so page loads no longer inflate sessions and the Dashboard average matches Top Videos.
* Fix      - On a site that never saved the watermark settings, the player uses the opacity and swap interval the Settings screen shows.
* Fix      - YouTube and Vimeo videos fill the screen in fullscreen, also inside a YouTube or Vimeo embed block.
* Fix      - Pressing Publish or Update with a video file chosen but not yet uploaded uploads it first, instead of saving a video with no file.
* Fix      - Self-hosted videos answer byte-range requests for the end of the file correctly, so players that ask for the last part of a video can play it.
* Fix      - Erasing a member's personal data also unlinks their watch sessions from their account, so the sessions kept for your totals are anonymous.
* Fix      - Double-clicking a protected video, or using the browser's own fullscreen, no longer shows the video without its watermark; fullscreen always keeps the watermark, and on iPhone the player fills the screen instead.
* Fix      - HLS videos, such as Bunny Stream in the full player, play in Chrome, Firefox and Edge on block themes; the streaming library was never loaded there.
* Fix      - A video that is not 16:9, such as 4:3 or portrait, is letterboxed in the player instead of being stretched, cropped or overflowing when a theme or LMS styles videos.
* Fix      - A watermark opacity of 0 is drawn at 0 instead of 30%, so students see what the settings preview shows.
* Fix      - The watermark is no longer hidden under the MediaShield badge, the speed button, the fullscreen button or the video's control bar.
* Fix      - A long watermark wraps onto more lines, or gets smaller, to fit the player, so every field the owner chose is visible on phones.
* Fix      - A guest's watermark reads Guest and their IP, as documented, without a stray separator in front.
* Fix      - Settings changed quickly one after another are all saved; before, only the last one was kept while the screen still said Settings saved. Saving... shows while a save is in progress, and leaving the screen straight after a change also saves it.
* Fix      - Number settings such as Position Swap Interval take whole numbers only, can be cleared and retyped, and say why a value was not saved, a decimal such as 1.5 included; before, an emptied field put its default back (typing 8 saved 308) and 1.5 saved 15.
* Fix      - A browser zoomed to 125% or more is no longer mistaken for open developer tools, so students are not flagged or paused for zooming.
* Fix      - Erasing a member's personal data no longer reports that some data was not erased, and next to MediaShield Pro 1.4.1 it also removes their playback events and exports their activity alerts first.
* Fix      - When the server cannot be reached or answers with an error page, MediaShield screens say so in one plain sentence instead of browser or parser errors: settings say Not saved and offer Retry, the Videos list offers Try again instead of showing 0 videos, and the setup wizard's first video no longer fails silently.
* Fix      - An upload that gets an error page back, such as a 502, says the server could not be reached instead of Upload failed: 502, and an upload the server refused shows the server's own reason, such as Chunk upload failed with status 500.
* Fix      - Signed HLS streams, such as Bunny with CDN token authentication, renew their address before it expires and after a long pause, so playback keeps its place instead of resetting to a blank player; if a renewal fails while the video still plays, the player retries quietly, says so with Try again only when the address is about to run out, and clears that message as soon as a renewal works.
* Fix      - Uploads from Videos, Add New go to the Default Upload Target, such as Bunny Stream; they always went to this site.
* Fix      - Names and video titles with an ampersand, apostrophe or dash show as written in the watermark and on the Viewers, Milestones and Dashboard screens, instead of as HTML entities such as &amp;amp; or &#8211;.
* Fix      - Activating MediaShield with WP-CLI or the Plugins screen's bulk Activate no longer jumps to the setup wizard on the next admin page you open.
* Security - Poster images no longer reveal a video's YouTube, Vimeo, Wistia or Bunny ID to visitors; new posters carry no ID, and the update renames existing posters and their sizes, titles and addresses in the background.
* Security - A playlist's video list no longer shows a visitor who may not watch a poster that is still named after the video ID.
* Security - Video titles and addresses no longer carry the platform video ID; a pasted video with no title is named "Video 123", and the update cleans old "youtube - ID" titles and addresses in the background. A poster address pasted by hand before the update stops working.
* Security - A visitor who had not bought a course could download a self-hosted video that came from the Media Library; the file is now moved to the protected folder and plays only through the protected player.
* Security - Contributors, authors and instructors could read every video's file and stream address through the REST API; now only people who can edit a video receive them, playlist items included.
* Security - Saving a video moves its Media Library file only when the person saving may edit that file.
* Security - The player page no longer prints a self-hosted video's stored file name or a direct address into the protected folder.
* Security - The stream address refresh only answers for a published MediaShield video, and gives exactly the address the page itself would show the viewer; it used to sign an address for any id the viewer could name.
* Security - An unpublished video answers Video not found, exactly like an ID that does not exist, on the stream, stream refresh and session start, so visitors cannot discover which IDs are drafts.
* Dev      - New command wp mediashield repair restore-library-files and new filter mediashield_library_file_in_use.
* Dev      - New shared reader window.mediashieldRequest (message and readJSON) for request failures, and the bin/request-error-check.php guard in local CI.
* Compat   - Aligned with MediaShield Pro 1.4.2. Install both updates together.

= 1.4.1 - November 2026 =

Playlist pages, My Videos and the admin lists work properly on every screen size, and guests can watch free-preview lessons.

* New      - Guests can watch a video when an LMS integration opens it to them, such as a Learnomy free-preview lesson, even with Require Login on. Developers can use the mediashield_guest_can_watch filter.
* New      - My Videos has All, In Progress and Completed filters and pages of 12 videos. Developers can change the page size with the mediashield_my_videos_per_page filter.
* New      - Logged-out visitors on My Videos see a link to log in.
* Improve  - A playlist's own page shows the player and its list of videos.
* Improve  - A password-protected playlist shows only the password form until the password is entered.
* Improve  - My Videos titles and Resume buttons open the page where the video is watched. Developers can change the address with the mediashield_video_watch_url filter.
* Improve  - The Playlist block uses the standard editor sidebar and shows the playlist's playback settings.
* Improve  - On tablets the admin sidebar becomes an icon rail and list columns fit their content. On phones every admin list stacks into labelled cards.
* Improve  - Admin icons always render, and the mobile sidebar gives every link a readable name.
* Improve  - The setup wizard and settings no longer mention DRM encryption or an email gate.
* Improve  - Updates and licence checks use updates.wbcomdesigns.com and fall back to wbcomdesigns.com when it cannot be reached.
* Fix      - Playlist pages no longer return "Page not found" right after the plugin is activated, or on sites that were activated on an earlier version and then updated.
* Fix      - Updating by deactivating, replacing and reactivating the plugin runs the same upgrade steps as a normal update.
* Fix      - Opening a viewer under Viewers shows their name, email and watch history instead of "Unknown User", and the name is easier to tap on phones.
* Fix      - The My Videos shortcode no longer renders empty.
* Fix      - The Actions buttons in the Videos and Playlists lists no longer get cut off.
* Fix      - The watermark uses the Font Size setting.
* Fix      - Deleting a video no longer queries the old DRM tables, which new installs do not have.
* Fix      - The scale and repair WP-CLI commands are included in the plugin download.
* Fix      - A password-protected playlist placed with the Playlist block or shortcode asks for its password before showing its videos.
* Fix      - A Learnomy lesson that is still locked by its drip or sequence rules no longer includes a playable video link in its REST data.
* Security - A visitor or member who may not watch a video no longer receives its YouTube, Vimeo or Bunny id, its source address or a stream address in the page, including embeds MediaShield wraps. The player shows the login or access message instead (1.4.0 and earlier).
* Security - The WordPress REST API no longer returns a video's source address, provider id and access settings to visitors and members. People who can edit content still get them for the Video block (1.4.0 and earlier).
* Security - Only people who can edit content can read a playlist's item list. Any logged-in subscriber could read it before, including each video's source address and the items of a password-protected playlist (1.4.0 and earlier).
* Security - Every MediaShield and MediaShield Pro update package is checked against its release signature before it installs. For now a failed check is logged and the update still installs.
* Security - REST responses are marked no-store, so a page cache cannot keep one viewer's response and serve it to someone else.
* Dev      - The bundled licensing SDK is updated to 1.0.4-wbcom.3. Define MEDIASHIELD_NO_LICENSE_PHONE_HOME to skip the free licence activation call.
* Dev      - wp mediashield scale teardown removes only the rows it seeded and keeps those of real members with high user ids.
* Compat   - Aligned with MediaShield Pro 1.4.1. Install both updates together.

= 1.4.0 - October 2026 =

Playback fixes for cached pages, playlists and the core embed block, plus a player brand colour.

* New      - Brand colour setting for the player, with a live preview of the watermark, badge and button in Settings.
* New      - Playback options (autoplay, loop, muted, controls) can be set on a playlist.
* New      - A video's featured image is used as its poster.
* Improve  - A playlist now plays through the same protected player as a single video, so its videos are watermarked, tracked and counted. Moving to another item swaps the player in without reloading the page.
* Improve  - The playlist shortcode loads its script, so clicking or pressing Enter on an item switches the video.
* Improve  - Videos added with the standard Vimeo or YouTube embed block are protected. Only the plain link is stored in the post, so they were not detected before.
* Improve  - Vimeo videos show only MediaShield's full screen button. Vimeo's own button took only the picture full screen and left the watermark behind.
* Improve  - The stream limit counts the other devices an account is watching on, not its players, so a page with several videos no longer shows "Too many active streams".
* Improve  - The player's text is translatable.
* Fix      - A protected self-hosted video no longer returns access denied to logged-in members, administrators included, when the page was cached or left open for hours. The player asks for a fresh address and resumes where it stopped.
* Fix      - Pages that print a protected player are marked not cacheable, so a cached copy can no longer carry one viewer's access to another.
* Fix      - The empty gap above a video added with the embed block is gone.
* Fix      - A YouTube video added with the embed block keeps its full size instead of collapsing to nothing.
* Fix      - Uploaded video files play for logged-in viewers when Hide Video Source URL is off and Require Login is on.
* Fix      - Video addresses keep encoded characters such as %20 when saved.
* Fix      - The video folder warning now appears on the Site Health screen, and the nginx rule uses the site's real uploads path.
* Fix      - Pasted self-hosted URLs play when Hide Video Source URL is on.
* Fix      - Bunny addresses are recognised the same way on every screen, including video.bunnycdn.com links.
* Fix      - Licence and update screen assets load on hosts with a symlinked or non-standard document root, and a failed update check no longer breaks the plugin list on PHP 8.
* Fix      - The licence key that ships with the plugin is no longer sent to the licence server on every admin request. A refused or unreachable server is retried once a day, and admin-ajax, cron and REST requests skip it.
* Security - The page no longer prints the visitor's name or IP address in the watermark settings, so a page cache cannot show one visitor's details to the next. The watermark still shows both while a video plays.
* Security - Playback heartbeats with an invalid session token are rate limited per visitor instead of per token, so a flood of made-up tokens is refused.
* Security - A self-hosted video file now plays, and is deleted, only for the video that uploaded it. Naming another video's file in your own no longer streams or removes it. Existing videos are assigned their file automatically after the update.
* Dev      - GET /mediashield/v1/stream/{id}/url returns a freshly signed stream address for the current viewer.
* Dev      - StreamController::signed_url() is the one place a stream address is signed.
* Compat   - Aligned with MediaShield Pro 1.4.0. Install both updates together.

= 1.3.0 - August 2026 =

* New      - Added a "Prevent Skipping Ahead" setting. Viewers cannot seek past the furthest point they have watched; rewinding still works. The feature was already built and shipped with no way to switch it on.
* New      - Self-hosted videos are matched to their MediaShield entry by source URL, so automatic detection protects them instead of skipping them.
* New      - Upload a video file directly from Add New Video, instead of uploading through the Media Library and pasting the URL back.
* New      - Bunny dashboard URLs are recognised. Pasting the address bar from Bunny Stream now detects the video instead of silently saving it as self-hosted with no ID.
* New      - The video editor says when a URL was not recognised, rather than quietly falling back to "Self-hosted".
* New      - Analytics Retention setting controls how long watch history stays in reports. Default is to keep everything.
* New      - wp mediashield repair bunny-urls repairs videos already saved from a Bunny dashboard URL. Dry-run by default.
* New      - Site Health check that asks your web server whether it will serve video files directly, and warns if it does. The folder rule MediaShield ships only works on Apache; on nginx it is ignored.
* New      - "Prevent Skipping Ahead" can now be set per video, on the video edit screen, like every other player feature. It was the only one with a global setting and no per-video control.
* Improve  - The Allowed Domains list now accepts one domain per line or comma-separated, and a pasted web address works too. Following the on-screen instruction produced a list nothing matched, which blocked playback on every other site instead of allowing it.
* Improve  - A video's protection level is now the same wherever it appears. A video set to Strict was served at the site default when it was picked up automatically on a page rather than added with the block or shortcode, and playlists ignored the site default entirely.
* Improve  - Changing the default protection level now applies to videos you already have. Every video was saved with a copy of whatever the default was on the day it was added, so changing it later moved nothing.
* Improve  - The "Require enrollment" and "Default Upload Target" settings now do something. Both saved and were read by nothing: enrollment was decided per video whatever the site setting said, and uploads ignored the chosen destination.
* Improve  - Uploaded video files are stored under unguessable names, so a file address cannot be worked out from the video title.
* Improve  - A video that cannot load now says so after 15 seconds instead of showing a player that never starts.
* Improve  - Analytics history is no longer archived automatically. Sessions older than 24 months used to be moved out of every report with no warning; anything already moved is restored on upgrade.
* Improve  - Ad rotation for in-video breaks is decided by WB Ad Manager instead of MediaShield, so the site's configured rotation model applies to video ads the same way it applies to banners.
* Improve  - Removed the Pro email gate coupling. The gate itself is gone from MediaShield Pro 1.3.0; the generic access-type extension point it used remains for other integrations.
* Improve  - Removed the Max Upload Size setting. WordPress already enforces the server upload limit before MediaShield sees the file, so the setting could only ever restrict uploads further, never allow more. Uploads now use whatever the site accepts, with no configuration.
* Improve  - An upload that exceeds the server limit now names the actual limit instead of reporting a size nobody configured.
* Improve  - A shortcode or block pointing at a missing, unpublished, or sourceless video now explains itself to anyone who can edit content, instead of rendering blank space. Visitors still see nothing.
* Improve  - Corrected the setup wizard, which said embeds pasted into a post are protected automatically. Only videos added to MediaShield are protected.
* Improve  - Removed the Custom URL Patterns setting. It asked for a regular expression, silently ignored any pattern containing a slash, and could not match a video in the first place.
* Improve  - The watermark Position Swap Interval no longer offers "0 = static", which was never honoured and produced a watermark that moved every second. The field now explains what the interval is for.
* Improve  - The Upload and Storage settings card is hidden when no cloud platform is connected, instead of rendering empty, and no longer claims that connecting a platform stops files being stored locally.
* Fix      - The Dashboard and Milestones screens now load on sites using plain permalinks, WordPress's default setting. They requested an address the site could not match and showed an error instead of your figures. Every other screen was unaffected.
* Fix      - Deleting a video no longer deletes it from Bunny, Vimeo, YouTube or Wistia. Tidying a video list could destroy the original on a service you pay for, with no warning and no way to get it back. The video is now left in place, so you can add it again whenever you want.
* Fix      - Videos placed on a page as a plain Bunny embed are now protected. They were not recognised, so they played with no watermark, no protection and no viewing figures.
* Fix      - Deleting the plugin no longer removes your videos while the Pro version is still installed, and no longer leaves the video files behind on your server.
* Fix      - Repairing videos added from a Bunny dashboard address now makes them playable. The repair corrected the record but left it pointing at a page that cannot be played.
* Fix      - Require Login now works when turned off. Logged-out visitors can watch, and their views are recorded, instead of always seeing the login overlay.
* Fix      - Hide Video Source URL now hides the source URL. Self-hosted videos play through a permission-checked address; the file path no longer appears in the page. Does not apply to YouTube, Vimeo, Wistia or Bunny embeds, which expose their own IDs.
* Fix      - Two logged-out visitors watching the same video no longer share a session, which could hand one viewer another's playback position.
* Fix      - Logged-out visitors are no longer counted against each other's concurrent stream limit, which blocked the third simultaneous viewer of a public video.
* Fix      - Per-ad "Allow skip after" is honoured. Setting a skip delay on an individual video ad previously had no effect and the site default was always used.
* Fix      - Erasing a person's data now also clears IP addresses and user agents from archived sessions, and a data export now includes them.
* Fix      - Uploading a video file through the API works. Uploads were rejected as an invalid file type regardless of the file, which also affected the front-end upload form in Pro.
* Fix      - The plugin no longer fails to load from a fresh clone or a package built with development dependencies.
* Fix      - In-video ads no longer play past their Total Impressions limit. The break plan is now filled by WB Ad Manager, and the player checks with it immediately before each break, so a creative that runs out mid-video stops there instead of at the next page load.
* Fix      - In-video ads now count toward a visitor's per-ad Session Limit. That limit previously had no effect on this surface at any value.
* Fix      - A DRM-protected video now hands the encrypted player its playback address. The address was removed from the session response by an earlier security fix and never restored, so the encrypted player never started and the video played through the standard player unencrypted. Needs MediaShield Pro.
* Fix      - Videos that MediaShield does not manage are no longer wrapped in the protection player. Regular YouTube, Vimeo, Bunny and Wistia embeds now pass through untouched instead of receiving a watermark and protection overlay.
* Fix      - Plain self-hosted video tags no longer lose their source and stop playing on pages where MediaShield is active.
* Fix      - Turning off Enable MediaShield now renders videos unprotected instead of an empty player. Shortcodes, blocks and playlists all play normally with protection off.
* Fix      - Self-hosted uploads no longer fail on a default install. The Max Upload Size setting was measured in megabytes everywhere except the check that enforced it, so a default install advertised a 500 MB limit and rejected anything over 500 bytes.
* Fix      - Removed a WordPress 6.7 "translation loaded too early" notice that appeared when the monthly cron schedule was registered or the plugin was activated before the init hook.
* Fix      - Videos detected automatically on a page now load the streaming library they need. A Bunny video set to play directly, rather than through Bunny's own player, would not start outside Safari.
* Dev      - Added the mediashield_protection_levels filter so extensions can register additional protection levels.
* Dev      - Added the mediashield_stored_filename filter for the on-disk name given to an uploaded video file.
* Dev      - /upload/init accepts a video_id to attach an upload to an existing video.
* Dev      - /stream/{id} accepts a signed ms_token, so media elements that cannot send an auth header can play.
* Dev      - Added EmbedLink::token() and EmbedLink::STREAM_TTL for signing playback URLs.
* Dev      - Test suite now runs. It required PHPUnit 10, which WordPress's own test suite does not support.
* Dev      - Added the mediashield_unprotected_player_html filter for the markup used while MediaShield is switched off.
* Dev      - Removed the unused data-ms-untracked attribute, which was written but never read.

= 1.2.0 - July 2026 =

* New      - Self-hosted videos are matched to their MediaShield entry by source URL, so automatic detection protects them instead of skipping them.
* Improve  - Ad rotation for in-video breaks is decided by WB Ad Manager instead of MediaShield, so the site's configured rotation model applies to video ads the same way it applies to banners.
* Improve  - Removed the Pro email gate coupling. The gate itself is gone from MediaShield Pro 1.2.0; the generic access-type extension point it used remains for other integrations.
* Improve  - Removed the Max Upload Size setting. WordPress already enforces the server upload limit before MediaShield sees the file, so the setting could only ever restrict uploads further, never allow more. Uploads now use whatever the site accepts, with no configuration.
* Improve  - An upload that exceeds the server limit now names the actual limit instead of reporting a size nobody configured.
* Improve  - A shortcode or block pointing at a missing, unpublished, or sourceless video now explains itself to anyone who can edit content, instead of rendering blank space. Visitors still see nothing.
* Improve  - Corrected the setup wizard, which said embeds pasted into a post are protected automatically. Only videos added to MediaShield are protected.
* Improve  - Removed the Custom URL Patterns setting. It asked for a regular expression, silently ignored any pattern containing a slash, and could not match a video in the first place.
* Improve  - The watermark Position Swap Interval no longer offers "0 = static", which was never honoured and produced a watermark that moved every second. The field now explains what the interval is for.
* Improve  - The Upload and Storage settings card is hidden when no cloud platform is connected, instead of rendering empty, and no longer claims that connecting a platform stops files being stored locally.
* Fix      - In-video ads no longer play past their Total Impressions limit. The break plan is now filled by WB Ad Manager, and the player checks with it immediately before each break, so a creative that runs out mid-video stops there instead of at the next page load.
* Fix      - In-video ads now count toward a visitor's per-ad Session Limit. That limit previously had no effect on this surface at any value.
* Fix      - Videos that MediaShield does not manage are no longer wrapped in the protection player. Regular YouTube, Vimeo, Bunny and Wistia embeds now pass through untouched instead of receiving a watermark and protection overlay.
* Fix      - Plain self-hosted video tags no longer lose their source and stop playing on pages where MediaShield is active.
* Fix      - Turning off Enable MediaShield now renders videos unprotected instead of an empty player. Shortcodes, blocks and playlists all play normally with protection off.
* Fix      - Self-hosted uploads no longer fail on a default install. The Max Upload Size setting was measured in megabytes everywhere except the check that enforced it, so a default install advertised a 500 MB limit and rejected anything over 500 bytes.
* Fix      - Removed a WordPress 6.7 "translation loaded too early" notice that appeared when the monthly cron schedule was registered or the plugin was activated before the init hook.
* Dev      - Added the mediashield_unprotected_player_html filter for the markup used while MediaShield is switched off.
* Dev      - Removed the unused data-ms-untracked attribute, which was written but never read.

= 1.1.0 - June 2026 =

Bug fixes, accessibility and UX polish, a complete documentation set, and new developer extension points. Safe upgrade with no schema change beyond the v3 migration shipped in 1.0.0.

* New      - Search and filter the Videos admin list by title.
* New      - Complete customer and developer documentation set covering getting started, configuration, everyday use, and the developer guide.
* New      - Player container honors a data-access-type attribute so extensions can declare alternative gate flows, which powers the Pro email gate.
* Improve  - Login overlay aria-label now reads the configured Login Overlay Text so screen readers announce the visible message.
* Improve  - Migrated all admin SPA, block, and meta-box icons from Dashicons to inline Lucide SVGs.
* Improve  - Videos admin table is responsive at 782px and below so action buttons no longer clip.
* Improve  - Copy-shortcode and sticky-player close buttons now meet the 40px tap-target minimum.
* Improve  - Duration field has an honest "leave 0 if unknown" label with server-side validation.
* Improve  - Admin success and error toasts render above the WordPress admin bar instead of behind it.
* Fix      - Unknown-platform embed URLs now route through an iframe adapter instead of rendering a broken video element.
* Fix      - Per-video email gate now works end to end for anonymous visitors: the toggle saves, the gate fires, captures the email, sets the cookie, and unlocks playback.
* Fix      - Resume Playback per-video override is now honored on the frontend.
* Fix      - "Last Active" and "Reached At" relative times use UTC consistently so they no longer drift with the site timezone.
* Fix      - Protection Level tiers behave distinctly again: basic skips session, watermark, and tracker, while strict forces devtools detection and source hiding.
* Fix      - Recent Milestones no longer renders the username and video title as one concatenated string.
* Fix      - Thumbnail sideload now handles extensionless CDN URLs from Vimeo, Wistia, and self-hosted sources.
* Fix      - Creating a video through the REST API now attaches the platform thumbnail on the first save instead of the second.
* Fix      - Thumbnail attachment now surfaces a WP_Error on failure instead of silently continuing.
* Fix      - Permanent video delete drops orphan tag rows and purges per-user milestone-tag meta for the deleted video.
* Fix      - Trashed videos are excluded from Top Videos, Milestones, and User Detail analytics.
* Fix      - The dashboard period selector now also filters the Recent Milestones panel.
* Dev      - New filters mediashield_player_access_type and mediashield_session_allow_anonymous_start, plus new hooks for frontend config, empty-referer policy, privacy erase, and the upload lifecycle.
* Dev      - The mediashield:access-denied DOM event is now cancelable so listeners can suppress the default overlay and render their own gate.
* Dev      - Registered _ms_milestone_tags in the REST schema so the admin SPA can save milestone-tag configuration.
* Dev      - Cleared all PHPStan level 5 errors and reduced WPCS to zero errors; the bundled EDD licensing SDK is excluded from linting.
* Dev      - Bundled the Action Scheduler and symfony/yaml runtime dependencies so a fresh clone activates without composer install.
* Dev      - Added three critical regression journeys for playlist rendering, video-delete cascade, and GDPR export and erase.

= 1.0.0 =
* Initial release.
* Video and Playlist custom post types with REST API support.
* Dynamic watermark overlay with configurable opacity, color, and swap interval.
* HMAC-based watch session tracking with concurrent stream limits.
* Engagement analytics dashboard with charts and user drill-down.
* Milestone tracking at 25%, 50%, 75%, and 100% completion.
* Multi-platform video detection (YouTube, Vimeo, Bunny Stream, Wistia, self-hosted).
* Anti-download protection (right-click blocking, devtools detection, source hiding).
* Player controls: speed, keyboard shortcuts, sticky player, end screen CTA.
* Gutenberg blocks for Video, Playlist, and My Videos.
* Shortcodes: `[mediashield]` and `[mediashield_my_videos]`.
* Self-hosted video upload with .htaccess protection and streaming proxy.
* Tag management system for video organization.
* Login overlay, domain restriction, and role-based access control.
* Setup wizard for first-time configuration.
* GDPR personal data exporter and eraser.
* Action Scheduler-based cron for session cleanup and archival.
* Full REST API with 22 routes across 6 controllers.
* Output buffer video detection for automatic embed wrapping.
* 8 actions and 8 filters for developer integrations.

== Credits ==

The demo content uses stills of open films by the Blender Foundation (https://studio.blender.org/films/): Big Buck Bunny, Sintel and Tears of Steel under CC BY 3.0, Spring under CC BY 4.0. The films play from YouTube.

== Upgrade Notice ==

= 1.4.6 =
The player fits phones and themes better, the watermark is sharper, and video ads respect their break. Update Pro to 1.4.6 at the same time.

= 1.4.5 =
Protected videos stay protected wherever they are embedded, restoring from the Trash keeps a video live, and Learnomy lessons keep their own watch progress. Update Pro to 1.4.5 at the same time.

= 1.4.4 =
A guided first run, a calmer player, clearer video and tag lists, and a safer update for member tags. Update Pro to 1.4.4 at the same time.

= 1.4.3 =
A new player, admin menu, dashboard and lesson watch rule, plus fixes so uploaded videos play with Hide Video Source URL off and other plugins' files stay put. Updated sites are offered the new watermark defaults once. Update Pro to 1.4.3 at the same time.

= 1.4.2 =
Security release: self-hosted videos picked from the Media Library move into the protected folder so non-buyers cannot download them. A notice lists what moved. Update Pro to 1.4.2 at the same time.

= 1.4.0 =
Protected video no longer returns access denied after a cached page goes stale, embed-block videos are protected, and playlists play through the protected player. Update Pro to 1.4.0 at the same time.

= 1.3.0 =
Require Login and Hide Video Source URL both work now, guests can watch with their views recorded, and analytics history is no longer archived out of your reports without asking. Videos are uploaded from Videos, Add New. Run Tools, Site Health after updating: on nginx your video files are directly downloadable and the new check tells you the rule to add. Install MediaShield Pro 1.3.0 at the same time.

= 1.1.0 =
Bug fixes, accessibility and UX polish, and a complete documentation set. Safe upgrade with no schema change beyond the v3 milestone-tags migration shipped in 1.0.0.

= 1.0.0 =
Initial release of MediaShield.
