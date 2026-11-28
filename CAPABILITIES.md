# MediaShield - Capabilities

What this plugin actually does for a site owner, in their language, verified against code.

**Last verified against code:** 2026-11-28 (1.4.4, 8b845f2)
**Scope:** MediaShield is a **player for cloud video in member-gated courses and lessons**. See [`plan/PRODUCT_SCOPE.md`](plan/PRODUCT_SCOPE.md).
**Pro capabilities:** [`../mediashield-pro/CAPABILITIES.md`](../mediashield-pro/CAPABILITIES.md)

> **Why this file exists.** The manifest counts routes and tables; it never says what the product *does* for a buyer. Without that, copy drifts from reality. **This file is the source of truth for store copy, docs and planning.** A row that says `NO` is a planning input, not an oversight.
>
> Status is verified against code, never against `readme.txt`, `docs/` or `plan/`.

**Status key:** `YES` shipped and verified · `PARTIAL` works with a named limit · `NO` absent · `BROKEN` present in UI or docs but verifiably does not work

Paths are relative to the plugin root (`includes/` unless shown otherwise).

---

## Protecting my videos

| Can I…? | Status | How it works / the catch | Evidence |
|---|---|---|---|
| Choose how strongly each video is protected? | **YES** | Four levels, None, Basic, Standard and Strict, per video with a site default. Basic blocks right-click and download; Standard adds the watermark and tracked playback; Strict adds hidden file address and developer tools detection. | `Player/Protection.php:48-87`, `:177-202` |
| Put a viewer-identifying watermark on my videos? | **YES** | Standard and Strict. Shows the viewer's name; email and IP are each opt-in (email is off on a new install and stays on for an updated site that had it). The position swaps on an interval, or stays at the edges. The viewer's name is sent only in the session response, never in the cacheable page. | `Player/Watermark.php:39-74`; `REST/SessionController.php:333-340`, `:372`; `Core/Settings.php:110-127` |
| Stop right-click / keyboard download shortcuts? | **YES** | From Basic up, plus a site-wide switch that also covers None. Deters casual copying. | `Player/Protection.php:213-246`; `assets/js/protection.js` |
| Detect developer tools? | **YES** | Strict only. The event is reported, rate limited to one per viewer per hour, and can pause the video. | `REST/ProtectionController.php:50-154`; `assets/js/protection.js:249` |
| Hide the video's source URL? | **PARTIAL** | A self-hosted file MediaShield holds always plays through the signed `/stream/{id}` address, and Strict hides any self-hosted address. A Bunny video playing as a direct stream does not print its embed address. **YouTube, Vimeo and Wistia** still serve the video themselves, so an allowed viewer's page carries the provider id; MediaShield only covers the platform's own links. | `Player/Protection.php:281-370`; `Player/Renderer.php:190`, `:529` |
| Keep a video's addresses away from people who may not watch it? | **YES** | For a refused viewer every address (source, provider id, signed stream) is blanked in the page, in auto-wrapped embeds, in playlist items and in the REST API; a self-hosted file name is blanked for everyone. | `Player/Renderer.php:529-555`; `CPT/VideoPostType.php:1214`; `REST/LibraryPostsController.php:37-56` |
| Protect a video I pasted straight into a post? | **PARTIAL** | **Only videos already in the MediaShield library are protected**, but they are protected wherever they appear, including the core YouTube and Vimeo embed blocks. The output-buffer pass matches a platform embed on its video id and a `<video>` tag on its source URL; a miss passes through untouched. | `Player/PlayerWrapper.php:194-250`, `find_video_post_id()` `:506` |
| Stop a self-hosted file being downloaded by its address? | **PARTIAL** | Files sit in `uploads/mediashield/` under random names behind an Apache deny rule, and Media Library files used by protected videos are moved there. **nginx ignores the deny rule**, so on nginx the file is reachable by anyone who has its exact address; the address is never printed, and a Site Health test tells the owner which case applies and gives the nginx rule. | `Upload/Drivers/SelfHosted.php:72`, `:234-253`; `Upload/LibraryFiles.php:186-199`; `Admin/HealthCheck.php:25-46` |
| Stop a determined person keeping a copy? | **NO** | The watermark is an overlay, not burned into the file. Anyone with the source file has a clean copy. This is the honest ceiling of the product. | - |

**The honest summary:** MediaShield **deters casual copying** of videos in its library and identifies the viewer if a recording leaks. It does not prevent a determined copier.

---

## Controlling who can watch

| Can I…? | Status | How it works / the catch | Evidence |
|---|---|---|---|
| Require login before watching? | **YES** | Default on. Administrators always pass. | `Access/AccessControl.php:142-150`, `:321-340`; `Core/Settings.php:84-87` |
| Let one video be a free preview for guests while login stays required? | **YES** | An integration (Learnomy free-preview lessons) or custom code answers `mediashield_guest_can_watch` for that video on that page. Role, domain and LMS checks still apply. | `Access/AccessControl.php:321-340`; `REST/SessionController.php:188-266` |
| Let guests watch by turning "Require login" off? | **YES** | The player skips the login overlay, `/session/start` accepts the guest, and their views and watch time are recorded. | `Player/Renderer.php:603`; `REST/SessionController.php:188-266`; `Access/SessionManager.php:414` |
| Restrict a video to a role? | **YES** | Per-video role. | `Access/AccessControl.php:353-375` |
| Restrict embeds to my domains? | **YES** | Allowed-domain list on the Referer. The site's own pages and a logged-in member's requests always pass; a page framed elsewhere is refused. | `Access/AccessControl.php:387-480` |
| Gate a video by course enrollment? | **PARTIAL** | Free provides the `mediashield_can_watch` gate. Learnomy enforces its own enrollment through it; LearnDash, Tutor LMS and LifterLMS enrollment is **Pro**. | `Access/AccessControl.php:189`; `../mediashield-pro/includes/LMS/LearnDashAdapter.php:42` |
| Tell a refused member why and where to get access? | **YES** | The player names the course and shows a View course button from the integration, or the owner's own membership URL and button text. | `Access/AccessControl.php:189-240`, `:276-310`; `Integrations/Learnomy.php:324`; `Core/Settings.php:213-245` |
| Stop two people sharing one login? | **YES** | Concurrent stream limit (default 2) counts the member's other devices under a row lock. Guests are exempt, and None and Basic videos are not counted. | `Access/SessionManager.php:59-65`, `:190-199`, `:261-276` |
| Stop a member's playback right now? | **YES** | Viewers screen, Stop playback, ends that member's active sessions. | `REST/SessionController.php:142-148`; `Access/SessionManager.php:846-869` |

---

## Knowing what happened

| Can I…? | Status | How it works / the catch | Evidence |
|---|---|---|---|
| See views, sessions, completion rates? | **YES** | Dashboard, per-video and per-viewer drill-down, paged viewer list and history. A view is one viewer per video in the period; a session counts only once it played. | `REST/AnalyticsController.php:48-165`; `Access/SessionManager.php:715`, `:750` |
| Trust completion % on self-hosted video? | **YES** | The stored duration is a floor, not a prerequisite: with none stored, the length the player reports is used. Lengths are read on save and backfilled in the background. | `Access/SessionManager.php:499-524`; `Upload/Drivers/SelfHosted.php:443`, `:507` |
| Fire automation at 25/50/75/100%? | **YES** | Milestone actions and hooks, deduplicated by a unique key. A milestone can also put a tag on the member. | `Milestones/MilestoneTracker.php:40-142` |
| Learn anything about a guest viewer? | **PARTIAL** | Sessions, views and watch time are recorded for guests. **Milestones never fire for guests**, and every guest is user 0, so there is no per-person guest history. | `Access/SessionManager.php:414`; `Milestones/MilestoneTracker.php:41` |
| See where each video is used? | **YES** | Every post, page and Learnomy lesson that plays the video, drafts included, from a stored index. | `CPT/VideoUsage.php:119`, `:332-339`; `REST/VideoListController.php:104-115` |
| Export my watch data? | **PARTIAL** (Pro only) | CSV and PDF export are **Pro**; Free has no export. Pro's session and milestone exports are uncapped; the users aggregate stops at 200,000 rows and says so in the file. | `../mediashield-pro/includes/Export/CsvExporter.php:50`, `:143` |
| Keep more than 2 years of history? | **YES** | Keeps everything by default (retention 0). **If the owner sets a retention period**, archived rows leave every report; only GDPR export and erase read the archive. | `Core/Settings.php:151-157`; `Cron/Cleanup.php:632-641` |
| Honour a GDPR erasure request? | **YES** | Live sessions and the archive are anonymised, milestones and member tags removed; the export includes the archive. | `Privacy/PrivacyEraser.php:111-163`; `Privacy/PrivacyExporter.php:205-220` |

---

## Courses and lessons

| Can I…? | Status | How it works / the catch | Evidence |
|---|---|---|---|
| Require a share of a lesson's video to be watched before Complete? | **YES** (Learnomy) / Pro (LearnDash) | Only time actually watched counts, merged across sittings, so dragging to the end earns nothing. Learnomy: Free supplies the share and, until Learnomy 2.4.1 owns the rule per lesson, the site-wide rule. LearnDash Mark Complete gating is **Pro**. | `Access/WatchedSpans.php:170-300`; `Access/SessionManager.php:774`; `Integrations/Learnomy.php:88`, `:275`, `:381`; `../mediashield-pro/includes/LMS/LearnDashAdapter.php:127`, `:323` |
| Auto-complete a lesson when the video is watched? | **PARTIAL** (Pro only) | Free fires `mediashield_milestone_reached` and `mediashield_watched_share`; the LearnDash, Tutor LMS and LifterLMS adapters that complete lessons are **Pro**. Learnomy completes on its own rules. | `Milestones/MilestoneTracker.php:130`; `Access/SessionManager.php:645` |
| Play a protected video in a native app? | **PARTIAL** | A Learnomy lesson's REST payload carries a signed 15-minute embed link for a viewer who may watch; the page refuses framing by other sites. **The catch:** the page's player runs as the browser's own login, not the viewer named in the link, so a web view without the site's login cookie is treated as a guest. | `Integrations/Learnomy.php:467-510`; `Embed/EmbedPage.php:51-114`; `Embed/EmbedLink.php:55-129` |

---

## Getting video in, and putting it on the page

| Can I…? | Status | How it works / the catch | Evidence |
|---|---|---|---|
| Upload a video file from the admin? | **PARTIAL** | Add New Video has a file picker with progress, size check and the target named. **No chunked upload** in Free, so the server's PHP upload limit is a hard ceiling. Only administrators can upload until the owner grants `upload_mediashield` to another role. | `REST/UploadController.php:46-220`; `Upload/Drivers/SelfHosted.php:72`; `Core/Activator.php:67` |
| Let instructors add their own videos? | **YES** | A role given `upload_mediashield` gets a Videos menu with Add New and sees only its own videos. | `Admin/Menu.php:56-67`, `:107` |
| Use my existing video host? | **YES** | YouTube, Vimeo, Wistia, Bunny Stream embeds, or a direct file URL (MP4, WebM, HLS). Bunny dashboard and CDN addresses are recognised. Direct Bunny HLS playback and cloud uploads are **Pro**. | `Support/Platforms.php:103-200`; `CPT/VideoPostType.php:1011` |
| Place a video on a page? | **YES** | Video block or `[mediashield id=X]`. A wrong, unpublished, trashed or sourceless video explains itself to editors and shows visitors nothing. | `Block/VideoBlock.php:43`; `Block/Shortcode.php:32`; `Player/Renderer.php:207-260` |
| Group videos into a playlist? | **YES** | Playlist block or `[mediashield_playlist id=X]`. Every item plays in the protected player; autoplay with countdown, loop and shuffle per playlist; password-protected playlists are honoured. | `Player/PlaylistRenderer.php:22-73`; `REST/PlaylistController.php:47-120` |
| Give members a "My Videos" page? | **YES** | Block or `[mediashield_my_videos]`, with All, In progress and Completed filters and 12 per page. | `Block/MyVideosBlock.php:28-66`; `src/blocks/my-videos/render.php:81-99` |
| Organise videos with tags? | **YES** | Owner tags, renamable, with a Videos list filter, kept apart from member milestone tags. Renaming or deleting needs Manage categories. | `REST/TagController.php:53-210`; `Tags/TagManager.php` |
| Find a video in a large library? | **YES** | Videos screen pages, searches, filters by status, platform, protection and tag, and bulk trashes, restores or changes protection. | `src/admin/pages/Videos.js`; `REST/VideoListController.php:59-115` |
| Use a page builder (Elementor/Divi)? | **PARTIAL** | **No builder widget or element.** A builder that outputs a normal `<video>` or platform iframe for a library video is picked up by the output-buffer pass and protected. Workable, not integrated. | `Player/PlayerWrapper.php:194-250` |
| Let another plugin add a video? | **YES** | `mediashield_create_video` takes the same path as Add New, with the caller's own rights. | `CPT/VideoCreator.php:20-190` |
| Know when a platform stops playing a video? | **YES** | The player reports a refusal, MediaShield confirms it with the platform, and the Videos list shows it as unavailable; it clears once the video plays again. | `REST/SourceReportController.php:37-80`; `CPT/SourceStatus.php:51`; `Access/SessionManager.php:610` |

---

## The watch experience (what the student gets)

| Can they…? | Status | How it works / the catch | Evidence |
|---|---|---|---|
| Play, pause, seek, fullscreen? | **YES** | One MediaShield control bar; the browser's own controls are off, and fullscreen keeps the watermark. | `assets/js/player-wrapper.js:313-320`, `:1104-1200` |
| Resume where they left off? | **YES** | Default on, per-video override. A "Resume from" chip shows the place before playback starts. | `Access/SessionManager.php:665`; `Player/Renderer.php:450`; `Core/Settings.php:262` |
| Change playback speed? | **YES** | Speed menu in the control bar, site setting and per-video override. | `assets/js/player-wrapper.js:1023-1035`; `Player/FeatureOverrides.php:41-62` |
| Keep the video visible while scrolling? | **YES** | Sticky player, site setting and per-video override. | `Core/Settings.php:254`; `Player/FeatureOverrides.php:41-62` |
| Be stopped from skipping ahead? | **YES** | Seeking past the furthest point watched is blocked; rewinding still works. Site setting and per-video override. | `Core/Settings.php:250`; `Player/FeatureOverrides.php:57` |
| Turn on captions/subtitles? | **PARTIAL** | The control bar shows a captions button when the video carries a subtitle track, such as an HLS stream with subtitles. **There is no field to attach a `.vtt` file** to a video, so an uploaded MP4 has no captions. | `assets/js/player-wrapper.js:1160-1178` |
| Pick a quality / watch on weak mobile data? | **PARTIAL** | A quality menu (with Auto) appears when an HLS stream offers more than one rendition. **No transcoding**: one uploaded file is one bitrate; rungs exist only if the host (Bunny) made them. | `assets/js/player-wrapper.js:1180-1190` |
| Pop the video out (picture-in-picture)? | **NO** | Turned off on purpose: the browser's picture-in-picture window shows the video without the watermark. | `assets/js/player-wrapper.js:319-320` |
| Jump to a chapter? | **NO** | No chapters or markers in either plugin. | - |
| Read the player in their own language? | **YES** | Every viewer-facing string is translated in PHP and handed to the scripts; owner-edited messages are left as written. The plugin ships a `.pot`, so a site needs a language pack. | `Core/Settings.php:522-540`; `assets/js/player-wrapper.js` (`t()`) |
| Watch an HLS/DASH self-hosted video? | **PARTIAL** | **HLS works everywhere** through the bundled `hls.js`. **DASH plays only if the site itself loads Shaka Player**; MediaShield does not ship one. | `Core/Assets.php` (`mediashield-hls`); `assets/js/player-wrapper.js:356`, `:551-560` |
| See the site's brand colour on the player? | **YES** | Brand colour setting with a live preview. | `Core/Settings.php:271`; `Core/Assets.php:184` |
| Sit through in-video ads? | **YES** (with WB Ad Manager) | Pre-roll and mid-roll breaks from WB Ad Manager, with skip delay and markers. No-op without that plugin; per-video ad choice is **Pro**. | `Integrations/AdManagerBridge.php:34-104`; `assets/js/ad-breaks.js` |

---

## What a buyer would reasonably expect and we do NOT have

Ranked by how likely a buyer is to *assume* it already exists.

1. **Captions on uploaded video.** A captions button appears only when the stream carries subtitles; there is no way to attach a `.vtt`. The declared market is **courses**: WCAG 2.1 Level A 1.2.2 requires captions on prerecorded video, and the EAA has applied to EU digital products since June 2025. This fails an institutional procurement checklist before protection is ever discussed. **This is the single largest gap in the product.**
2. **Large uploads.** No chunked upload in Free, so the server's limit (often 64-128 MB on shared hosting) is a hard ceiling that a 20-minute lesson can exceed.
3. **Adaptive streaming for uploads.** No transcoding, so a single 1080p upload has no lower rung on weak mobile data. Owners get rungs only from a host that makes them.
4. **Chapters / markers.** A 40-minute lesson without them is a scrub-hunt.
5. **Page-builder support.** A large share of WP course sites are Elementor or Divi.
6. **Picture-in-picture.** Off by design, to keep the watermark; worth stating plainly in store copy.
