# MediaShield (Free) - Feature Audit

Generated from the code at 8b845f2, 2026-11-28; updated for 1.4.7 at c6d960d, 2027-01-01. Refresh each release with /wp-plugin-onboard --refresh.

Version 1.4.7 (`MEDIASHIELD_VERSION`, `mediashield.php:24`), DB version 20 (`mediashield.php:25`). Namespace `MediaShield\`, REST namespace `mediashield/v1`, text domain `mediashield`. The machine-readable map is [`manifest.json`](manifest.json); this file says what each feature does and where it lives. Pro is the separate `mediashield-pro` plugin; where Pro extends or overrides a Free feature, the Pro class is named.

Removed and not in this code (checked by grep of `includes/`, `src/` and `assets/js/`): DRM encryption, the PWA, the email gate and a Free upload shortcode. Pro keeps a `[mediashield_upload]` stub that renders nothing for visitors (`mediashield-pro/includes/Upload/FrontendUpload.php:58`).

---

## 1. Video library

Each video is a `mediashield_video` post holding a source (an uploaded file, a pasted direct file URL, or a YouTube, Vimeo, Wistia or Bunny Stream link), a protection level, an optional role gate, a duration, player overrides and milestone tags.

| Part | Where |
|---|---|
| Post type `mediashield_video` (not public, `show_in_menu` false, REST base `mediashield-videos`) | `includes/CPT/VideoPostType.php:104-147` |
| REST reads of the library need `edit_posts` | `includes/REST/LibraryPostsController.php:37-56`, set as `rest_controller_class` at `VideoPostType.php:135` |
| Viewer-safe REST payload (source, provider id and access meta removed for people who cannot edit the video) | `VideoPostType::hide_meta_from_viewers()`, `VideoPostType.php:1280` |
| Edit screen meta boxes: source, settings (protection level, role), tags, embed code, milestones, player overrides, LMS and Pro teasers | `VideoPostType.php:150`; renderers at `:298`, `:536`, `:660`, `:730`, `:792`, `:853`, `:957`, `:976` |
| Save (nonce `mediashield_video_meta`, `edit_post`) | `VideoPostType::save_meta_box()`, `VideoPostType.php:1116` |
| Platform and id normalised from the pasted link | `VideoPostType::normalize_platform()`, `VideoPostType.php:1077`; recogniser `includes/Support/Platforms.php:150` |
| A link MediaShield cannot play is refused, with a notice | `VideoPostType.php:1009`, `:1039`, `:1051` |
| Poster from the platform thumbnail, set as featured image; old posters named after the platform id are renamed in the background | `includes/CPT/Thumbnail.php:54-69` |
| Duration filled on save | `includes/CPT/SourceStatus.php:54-55` |
| Library status for the Videos list (unavailable, length needed) | `includes/CPT/VideoStatus.php:77-115`; filter `mediashield_video_status` |
| "Used in": every post, page and Learnomy lesson that plays the video, from a stored index | `includes/CPT/VideoUsage.php:119`, `:332-339`; filter `mediashield_video_used_in` |
| A video the platform refuses is recorded once the platform confirms it | `includes/CPT/SourceStatus.php:51`; route `POST /videos/{id}/unavailable` |
| One door for other plugins to add a video | filter `mediashield_create_video`, `includes/CPT/VideoCreator.php:47-76` |
| Admin SPA Videos screen: thumbnail, duration, status, used in, protection, search, tag filter, bulk trash, restore and protection | `src/admin/pages/Videos.js`; routes `/videos/bulk`, `/videos/counts`, `/videos/{id}/used-in` in `includes/REST/VideoListController.php:59-114` |
| Creators with `upload_mediashield` but not `manage_options` get the classic Videos list and Add New, scoped to their own videos | `includes/Admin/Menu.php:56-67`, `:107` |

**Pro** adds cloud platform connection and browsers (`mediashield-pro/includes/REST/PlatformController.php`, `BunnyBrowserController.php`, `VimeoBrowserController.php`, `WistiaBrowserController.php`, `YouTubeBrowserController.php`), Bunny encode status in the list (`Platform/BunnyEncodeStatus.php`, on `mediashield_video_status`) and per-video ad control (`Ads/VideoAdsMetaBox.php`).

## 2. Uploading a video file

| Part | Where |
|---|---|
| `POST /upload/init` (multipart `file`, optional `title`, `driver`, `video_id` to attach to an existing video) | `includes/REST/UploadController.php:46-107`; `upload_mediashield` at `:97-98`, plus `edit_post` on an attached video at `:163` |
| `GET /upload/status/{upload_id}` | `UploadController.php:80-90`, `:229` |
| Driver registry and default target | `includes/Upload/UploadManager.php:34-48` (filter `mediashield_upload_drivers`), `:81-94` (option `ms_default_upload_target`, filter `mediashield_default_upload_driver`) |
| Self-hosted driver: stores under `uploads/mediashield/` with an unguessable name, writes an Apache deny rule, reads the length | `includes/Upload/Drivers/SelfHosted.php:72`, `:237-256` (filter `mediashield_stored_filename`), `:478` |
| Upload lifecycle actions | `mediashield_upload_started`, `mediashield_upload_failed`, `mediashield_upload_complete` at `UploadManager.php:192`, `:206`, `:217` |
| Media Library files used by protected videos move into the protected folder in batches, with an owner notice and undo | `includes/Upload/LibraryFiles.php:196-210`; filter `mediashield_library_file_in_use` at `:616` |
| Edit-screen uploader | `assets/js/admin-video.js`, `assets/css/admin-video.css` |

Free has no chunked upload: the server's PHP upload limit is the ceiling. `upload_mediashield` is granted to administrators only (`includes/Core/Activator.php:67`).

**Pro** adds Bunny and other cloud drivers through `mediashield_upload_drivers` and `mediashield_default_upload_driver` (`mediashield-pro/includes/Core/Plugin.php:46-47`) and a background upload queue (`Upload/UploadQueue.php`).

## 3. Protection levels

Four levels, set per video, with a site default (`ms_default_protection`, default `standard`).

| Level | Effect |
|---|---|
| None | The video plays as the platform shows it. When Block right-click is on for every video, the screen adds that right-click is still blocked. |
| Basic | Right-click and download blocked. No watermark. |
| Standard | Basic plus a watermark and tracked playback. |
| Strict | Plus the file address kept out of the page, and the video paused when developer tools open. |

- Level labels and promises: `Protection::levels()`, `includes/Player/Protection.php:48-87`.
- Resolution (per video, then site default, then `standard`): `Protection::resolve_level()` `:177`, `default_level()` `:199`.
- At None and Basic the session is tracking only: no stream limit and no watermark (`SessionManager::tracking_only()`, `includes/Access/SessionManager.php:749`; used at `:67-68` and `includes/REST/SessionController.php:373`).
- Source hiding: `Protection::filter_player_urls()` `:281`; a self-hosted file MediaShield holds always plays through the signed `/stream/{id}` URL (`must_gate()`, `:373`).
- Extra levels from extensions: filter `mediashield_protection_levels` (`VideoPostType.php:571`).
- Client config (right-click, keyboard, pre-1.4.4 site switches, devtools messages): `Protection::get_config()` `:253-287`, filter `mediashield_protection_config`; script `assets/js/protection.js`.
- Developer tools detection reports to `POST /protection/devtools-event` (REST nonce only, one event per user or IP per hour) and fires `mediashield_devtools_detected` (`includes/REST/ProtectionController.php:50-154`).
- Site Health test asks the web server whether it serves files in the protected folder directly, as nginx does (`includes/Admin/HealthCheck.php:25-46`).

## 4. Access control

`AccessControl::can_watch( $video_id, $user_id )` is the one gate (`includes/Access/AccessControl.php:140`). In order:

1. `manage_options` always passes (`:142`).
2. Require Login (`ms_require_login`, default on), unless `mediashield_guest_can_watch` lets this guest in for this page context (`login_gate_applies()`, `:321-340`).
3. Per-video role `_ms_access_role` (`check_role()`, `:353`).
4. Allowed Domains (`ms_allowed_domains`) checked on the Referer; own-site pages and logged-in REST calls pass; filter `mediashield_allow_empty_referer` (`check_domain()`, `:387-429`).
5. Filter `mediashield_can_watch` for integrations (`:189`). A refusal gets an access link from `mediashield_video_access_link` (`:221-231`).

Every address printed into a page is withheld from a viewer who may not watch (`Renderer::withhold_addresses()`, `includes/Player/Renderer.php:549`), and a refused member gets the reason and link in the markup (`Renderer.php:362-373`).

**Pro**: LearnDash, Tutor LMS and LifterLMS enrollment gates hook `mediashield_can_watch` (`mediashield-pro/includes/LMS/LearnDashAdapter.php:47`, `TutorLMSAdapter.php`, `LifterLMSAdapter.php`). Learnomy's enrollment gate lives in the Learnomy plugin.

## 5. Playback

| Part | Where |
|---|---|
| Player markup (block, shortcode, playlist item, embed page) | `Renderer::render()`, `includes/Player/Renderer.php:207` |
| Auto-wrap of library videos found in page output (YouTube, Vimeo, Bunny, Wistia embeds and `<video>` tags), matched by platform id or source URL; anything not in the library passes through | `includes/Player/PlayerWrapper.php:47`, `process_buffer()` `:212-238`, `find_video_post_id()` `:563`; filters `mediashield_enable_output_buffer`, `mediashield_force_output_buffer` |
| Signed stream for self-hosted files, with byte ranges and `can_watch()` on every request | `GET /stream/{video_id}`, `includes/REST/StreamController.php:63`, check `:214-257` |
| Fresh signed stream URL for a page left open | `GET /stream/{video_id}/url`, `StreamController.php:90`, check `:139-153`, handler `:161` |
| Session start, heartbeat (30 s), end, admin revoke | `includes/REST/SessionController.php:51-160`; `includes/Access/SessionManager.php` |
| Concurrent stream limit per member (`ms_max_concurrent_streams`, default 2) under a row lock; guests are exempt | `SessionManager.php:62`, `:193-202`, `:264-279`; guests `:417` |
| Watermark: name; email and IP opt-in; position swap; edges only | `includes/Player/Watermark.php:39-74`; `assets/js/watermark.js`; filter `mediashield_watermark_config` (`SessionController.php:353`) |
| Control bar: one MediaShield bar, speed menu, HLS quality menu when the stream has renditions, captions button when the video carries a text track, fullscreen that keeps the watermark; browser controls and picture-in-picture off | `assets/js/player-wrapper.js:319-326`, `:1122-1218` |
| Player options (site-wide, with per-video override): speed, keyboard, resume, sticky, end screen, prevent skipping ahead | `ms_player_*` in `includes/Core/Settings.php:246-285`; per-video map `includes/Player/FeatureOverrides.php:41-62`, filter `mediashield_player_overrides` |
| Brand colour | `ms_player_accent_color`; inline CSS from `Assets::register_frontend()`, `includes/Core/Assets.php:184` |
| HLS through bundled `hls.js`; DASH only when the site itself loads Shaka Player | handle `mediashield-hls` in `Assets.php`; `player-wrapper.js:362`, `:557-566` |
| Player text translated in PHP and passed as `mediashieldConfig.messages` | `Settings::frontend_config()`, `Settings.php:545` |
| Signed embed page for clients that cannot run PHP (a native app web view); same-origin framing only | `includes/Embed/EmbedPage.php:45-232`; signer and reader `includes/Embed/EmbedLink.php:61-218`; `POST /session/start` from that page takes the token in place of a login (`EmbedPage::rest_as_viewer()`, `:122`) |
| `/mediashield*` REST responses marked `no-store` | `Plugin::no_store_rest_response()`, `includes/Core/Plugin.php:191` |

Front-end scripts: `player-wrapper.js`, `watermark.js`, `tracker.js`, `protection.js`, `ad-breaks.js`, `request.js` (shared request-error reader `window.mediashieldRequest`), vendor `hls.min.js`. Styles: `assets/css/player.css`, `embed.css`, `embed-player.css`. Registered in `Assets::register_frontend()` and enqueued only when a player is on the page (`Assets::enqueue()`, `Assets.php:332`).

**Pro**: watermark fields, timestamp and custom text (`mediashield-pro/includes/Watermark/AdvancedConfig.php:39`, on `mediashield_watermark_config`); direct Bunny HLS URLs (`Platform/BunnyUrls.php:50`, on `mediashield_video_stream_url`).

## 6. Watch time and lesson completion

| Part | Where |
|---|---|
| Seconds really watched, as merged spans per member and video | `includes/Access/WatchedSpans.php:187` (`record()`), `:397` (`percent()`) |
| "Require X% watched" rule (`ms_lms_require_watch_pct`, 0 = off) | `SessionManager::watch_requirement()`, `SessionManager.php:792` |
| Action when the watched share grows | `mediashield_watched_share`, `SessionManager.php:651` |
| Which players measure at None and Basic | filter `mediashield_measure_watch`, `Renderer.php:586-606` |
| Learnomy: watched share for a lesson, the site rule until Learnomy owns it, the default % for new protected video lessons, a signed embed link in the lesson REST payload, the course link on refusal, lessons in "Used in" | `includes/Integrations/Learnomy.php:46-59` |

**Pro**: LearnDash lesson completion and the Mark Complete gate (`mediashield-pro/includes/LMS/LearnDashAdapter.php:31-60`); Tutor LMS and LifterLMS complete on milestones.

## 7. Milestones

Thresholds 25, 50, 75 and 100 percent of the furthest point reached, plus any per-video threshold in `_ms_milestone_tags`, deduplicated by a unique key (`includes/Milestones/MilestoneTracker.php:40-142`). A milestone can put a tag on the member (user meta `_ms_video_tags`). Fires `mediashield_milestone_reached` and `mediashield_milestone_{pct}`. Members only: guests never reach milestones (`:41`). Filter `mediashield_milestone_thresholds` (`:53`).

**Pro**: webhook, email and LMS actions on milestones (`mediashield-pro/includes/Milestones/AdvancedActions.php:28`; `REST/MilestoneConfigController.php`).

## 8. Tags

Owner tags for organising videos, kept apart from member milestone tags.

| Route | Method | Permission |
|---|---|---|
| `/tags` | GET | `edit_posts` (`includes/REST/TagController.php:181`) |
| `/tags` | POST | `manage_categories` (`:193`) |
| `/tags/{id}` | GET | `edit_posts` |
| `/tags/{id}` | PATCH, DELETE | `manage_categories` |
| `/videos/{video_id}/tags` | GET, POST | `edit_post` on that video (`:205-210`) |
| `/videos/{video_id}/tags/{tag_id}` | DELETE | `edit_post` on that video |

Model `includes/Tags/TagManager.php` (tables `ms_tags`, `ms_video_tags`). A background job separates member milestone tags that older versions linked to videos (`TagManager::separate_member_tags()`, `:403`). Screen `src/admin/pages/Tags.js`.

## 9. Playlists

| Part | Where |
|---|---|
| Post type `mediashield_playlist` (not public; old `/playlist/<slug>/` addresses lead to the page that places the playlist) | `includes/CPT/PlaylistPostType.php:175-200`, `old_address_target()` `:203` |
| Items in `ms_playlist_items`, edited in a classic-screen box and the SPA | `PlaylistPostType.php:29-39`; `src/admin/pages/Playlists.js`, `src/admin/components/PlaylistItems*.js` |
| Rendering: every item plays in the protected player, items the viewer may not watch are marked, a password-protected playlist shows only the form | `includes/Player/PlaylistRenderer.php:22`, `:33-73` |
| Playback options per playlist (autoplay, countdown, loop, shuffle) | meta read at `PlaylistRenderer.php:49-62` |
| Routes | `GET /playlists/{id}/player/{video_id}`, `GET` and `POST /playlists/{id}/items`, `DELETE /playlists/{id}/items/{item_id}`, `POST/PUT/PATCH /playlists/{id}/items/reorder` (`includes/REST/PlaylistController.php:47-120`) |

## 10. Blocks and shortcodes

| Block or shortcode | Where |
|---|---|
| Block `mediashield/video` | `src/blocks/video/`, `includes/Block/VideoBlock.php:43` |
| Block `mediashield/playlist` | `src/blocks/playlist/`, `includes/Block/PlaylistBlock.php:41` |
| Block `mediashield/my-videos` (All, In progress, Completed; 12 per page, filter `mediashield_my_videos_per_page`) | `src/blocks/my-videos/render.php:81-99`, `includes/Block/MyVideosBlock.php:44` |
| `[mediashield id="" watch_required=""]` (`watch_required` is a hint from an LMS for the early report) | `includes/Block/Shortcode.php:32-50`; filter `mediashield_shortcode_source_url` |
| `[mediashield_playlist id=""]` | `includes/Block/PlaylistShortcode.php:26-42` |
| `[mediashield_my_videos browse_url=""]` | `MyVideosBlock.php:28`, `:60` |

Block editor helpers: `GET /videos/match` (is this link already a library video) and `GET /videos/{id}/summary` (`includes/REST/VideoSummaryController.php:46-90`).

## 11. Analytics (Free)

| Route | Permission | What |
|---|---|---|
| `GET /analytics/overview` | `manage_options` | Views, watch time, completion, chart, top videos, protection card, first-run state (`includes/REST/AnalyticsController.php:48`, `:193`) |
| `GET /videos/{id}/stats` | `manage_options` | One video (`:65`, `:478`) |
| `GET /analytics/milestones` | `manage_options` | Paged milestone log (`:77`, `:536`) |
| `GET /analytics/users` | `manage_options` | Paged viewers (`:104`, `:596`) |
| `GET /analytics/users/{user_id}` | `manage_options` | One viewer with paged history (`:131`, `:680`) |
| `GET /analytics/my-videos` | logged in | The caller's own videos (`:153`, `:774`) |

A view is one viewer per video in the period (`SessionManager::viewer_sql()`, `SessionManager.php:768`); only sessions that played count (`played_sql()`, `:722`). Screens: `src/admin/pages/Dashboard.js`, `Students.js` (Viewers), `Milestones.js`, with first-run steps (`src/admin/components/FirstRunSteps.js`). Viewers can stop a member's active playback (`POST /session/revoke-user`, `manage_options`).

**Pro**: heatmaps, realtime, suspicious activity, VPN detection, CSV and PDF export and the weekly digest. Pro adds its screens through the JS filter `mediashield_admin_routes` (`src/admin/App.js:122`) and its dashboard card through `mediashield_dashboard_protection` (`AnalyticsController.php:418`).

## 12. In-video ads

Bridge to WB Ad Manager: when that plugin has video ads, MediaShield builds the break plan and the player plays them (`includes/Integrations/AdManagerBridge.php:34-108`, filters `mediashield_video_ad_breaks`, `mediashield_video_ads`; script `assets/js/ad-breaks.js`). Settings `ms_ads_*` (`Settings.php:289-333`), including `ms_ads_postroll` (default off). No-op without WB Ad Manager.

**Pro**: per-video ad choice and site defaults (`mediashield-pro/includes/Ads/AdResolver.php`, `Admin/VideoAdDefaults.php`).

## 13. Admin screens

| Screen | Address | Capability |
|---|---|---|
| MediaShield SPA: Dashboard, Videos, Playlists, Viewers, Tags, Milestones, Settings | `admin.php?page=mediashield`, hash routes `src/admin/App.js:37-73` | `manage_options` (`includes/Admin/Menu.php:42-48`) |
| Setup wizard (hidden page, first-activation redirect) | `admin.php?page=mediashield-wizard`; `POST /wizard/complete` | `manage_options` (`includes/Admin/SetupWizard.php:39-52`, `:88-95`) |
| Classic Videos list and Add New for creators | `edit.php?post_type=mediashield_video` | `upload_mediashield` (`Menu.php:56-67`) |
| Video and playlist edit screens | `post.php` | `edit_post` (core `map_meta_cap`) |
| New defaults notice (offers the newer watermark and badge defaults once) | `admin_post_mediashield_new_defaults` | `manage_options` (`includes/Admin/NewDefaultsNotice.php:49-50`, `:139-142`) |
| Site Health test | Tools > Site Health | `view_site_health_checks` (`HealthCheck.php:46`) |

AJAX: `ms_dismiss_pro_notice` (nonce `ms_dismiss_pro`, `manage_options`; `Menu.php:35`, `:257-263`) and `health-check-mediashield-upload-dir-protected` (`HealthCheck.php:32`).

## 14. Settings

46 keys in `Settings::schema()` (`includes/Core/Settings.php:45-365`), read with `Settings::get()` and written through `GET` and `PUT /settings` (`includes/REST/SettingsController.php:38-63`, `manage_options`).

- General: `ms_enabled`, `ms_default_protection`, `ms_require_login`.
- Watermark: `ms_watermark_opacity`, `_color`, `_swap_interval`, `_show_email` (off on a new install, kept on for an updated site), `_show_ip` (off), `_edges_only`.
- Access: `ms_allowed_domains`, `ms_max_concurrent_streams`.
- Retention: `ms_session_retention_months` (0 = keep everything).
- Lesson completion: `ms_lms_require_watch_pct`, `ms_learnomy_new_lesson_pct`.
- Badge: `ms_show_badge` (off).
- Messages: `ms_login_overlay_text`, `ms_login_button_text`, `ms_access_denied_text`, `ms_course_denied_text`, `ms_view_course_text`, `ms_unavailable_text`, `ms_access_denied_url`, `ms_access_denied_button_text`.
- Player: `ms_player_*`. Ads: `ms_ads_*`.
- Protection switches: `ms_block_right_click`, `ms_block_keyboard`, `ms_hide_source`, `ms_detect_devtools`, `ms_pause_on_devtools`, `ms_devtools_title`, `ms_devtools_message`.

Pro merges its settings through `mediashield_settings_response` and `mediashield_settings_update` (`SettingsController.php:88`, `:189`), and names values it cannot save through `mediashield_settings_refused` (`:130`). A save is all or nothing across both plugins.

### AI tools, setup and demo content (1.4.7)

WordPress abilities under `mediashield/*` (WordPress 6.9+), administrators only: the video library, playlists, tags and reports; `get-settings` and `update-settings` (`includes/Core/SettingsCatalog.php`); `get-setup-state` and `run-setup` (`includes/Core/Setup.php`); `get-demo-state`, `seed-demo` and `remove-demo` (`includes/Demo/DemoContent.php`, also `wp mediashield demo`). Definitions: `includes/REST/Abilities.php`. Every write has a dry run or says that it has none, and a permanent delete asks for `confirm: true`.

## 15. Database tables

Created in `includes/DB/Schema.php:26-121`; allowed list in [`tables.lock`](tables.lock).

| Table | Holds |
|---|---|
| `ms_tags` | Owner tags |
| `ms_video_tags` | Tag to video links |
| `ms_watch_sessions` | One row per playback session: user, video, IP, user agent, device, total seconds, furthest position, completion, active flag |
| `ms_watch_sessions_archive` | Same columns, filled only when the owner sets a retention period (built from the sessions schema, `Schema.php:86-89`) |
| `ms_milestones` | Milestones reached, unique on video, user and percent |
| `ms_playlist_items` | Playlist order |

## 16. Background jobs

Bundled Action Scheduler first, WP-Cron as fallback (`includes/Cron/Cleanup.php:135-163`; one-off jobs through `Cleanup::schedule_single()`).

| Hook | When | What |
|---|---|---|
| `ms_cleanup_inactive_sessions` | hourly | Close sessions with no heartbeat (`Cleanup.php:399`) |
| `ms_archive_old_sessions` | monthly | Move sessions older than the retention setting to the archive; nothing at 0 (`:655-664`) |
| `ms_restore_archived_sessions` | one-off after upgrade | Put back rows an older automatic archive moved (`:444`; queued at `includes/Core/Migrator.php:256`) |
| `ms_claim_uploaded_files` | one-off | Assign each uploaded file to its video (`Cleanup.php:542`) |
| `ms_backfill_lengths` | one-off | Read missing lengths (`SelfHosted.php:526`, `:542`) |
| `ms_separate_member_tags` | one-off | Separate member milestone tags from video tags (`Cleanup.php:51`) |
| `ms_index_usage` | after upgrade and on change | Build the "Used in" index (`VideoUsage.php:335`) |
| `ms_rename_id_posters`, `ms_fetch_poster` | after upgrade, on save | Poster rename and fetch (`Thumbnail.php:54-60`) |
| `ms_protect_library_files`, `ms_repair_library_files` | after upgrade, on save | Library file moves (`LibraryFiles.php:196-198`) |

Deleting a video or playlist removes its tags, sessions, milestones and items (`Cleanup.php:39-40`, `handle_video_delete()`); it never deletes the video from a cloud platform.

## 17. Privacy, WP-CLI, integrations, licensing

- GDPR exporter and eraser cover the live sessions table, the archive, milestones and member tags (`includes/Privacy/PrivacyExporter.php:37`, `:210-225`, `:302`, `:358`; `includes/Privacy/PrivacyEraser.php:31`, `:83`, `:122`, `:150-163`). Pro hooks `mediashield_privacy_before_erase` for its own tables.
- WP-CLI: `wp mediashield scale seed|teardown|benchmark` (`includes/CLI/ScaleCommand.php:96`, `:251`, `:298`) and `wp mediashield repair bunny-urls|restore-library-files` (`includes/CLI/RepairCommand.php:62-67`, `:220-225`), registered at `mediashield.php:181-185`.
- Integrations: Learnomy (`includes/Integrations/Learnomy.php`), WB Ad Manager (`includes/Integrations/AdManagerBridge.php`). LearnDash, Tutor LMS and LifterLMS are Pro (`mediashield-pro/includes/LMS/`).
- Licensing and updates: EDD SL SDK (`mediashield.php:103-153`); update package signatures checked in warn mode (`mediashield.php:159-178`).

## 18. Custom capabilities

| Capability | Granted to | Gates |
|---|---|---|
| `upload_mediashield` | Administrator on activation (`Activator.php:67`); removed on uninstall (`uninstall.php:105`) | `POST /upload/init`, `GET /upload/status`, the edit-screen uploader (`VideoPostType.php:448`), the creator Videos menu (`Menu.php:56`) |

Everything else uses core capabilities: `manage_options`, `edit_posts`, `edit_post`, `delete_post`, `read_post`, `manage_categories`, `edit_others_posts`, `upload_files`, `view_site_health_checks`.
