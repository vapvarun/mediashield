# MediaShield (Free) - Code Flows

Generated from the code at 6668d35, 2026-12-16; updated for 1.4.7 at c6d960d, 2027-01-01 (line references moved, changed flows rewritten). Refresh each release with /wp-plugin-onboard --refresh.

How the main flows run through the code, end to end. Every anchor below was read at this commit. Paths are relative to the plugin root unless they start with `mediashield-pro/`. What each feature is, and its routes, is in [`FEATURE_AUDIT.md`](FEATURE_AUDIT.md); who may call what is in [`ROLE_MATRIX.md`](ROLE_MATRIX.md).

---

## 1. Bootstrap

1. `mediashield.php:24-30` defines the version, DB version, paths and licence host.
2. `mediashield.php:36-48`: without `vendor/autoload.php` the plugin shows an admin notice and stops; otherwise it loads the autoloader and the bundled Action Scheduler (`:58-60`).
3. `mediashield.php:63-64` registers activation (`Core\Activator::activate()`, `includes/Core/Activator.php:27`) and deactivation. Activation runs the migrator, seeds settings defaults (`Settings::seed_defaults()`), grants `upload_mediashield` to administrators (`Activator.php:67`) and flags the wizard redirect.
4. `mediashield.php:75-81`, on `plugins_loaded`: `Core\Migrator::run()` (`includes/Core/Migrator.php:33`, creates or upgrades tables through `DB\Schema::create_tables()`, `includes/DB/Schema.php:26`, and queues one-off upgrade jobs), then `Core\Plugin::instance()`.
5. `Plugin::__construct()` (`includes/Core/Plugin.php:71-152`) registers, in order: post types and their helpers (`:73-87`), REST routes on `rest_api_init` (`:90`, list in `register_rest_routes()` `:158-173`) and the `no-store` response filter (`:91`), the WordPress abilities (`REST\Abilities::register()`, `:93`), blocks and shortcodes (`:96-99`), the output-buffer wrapper (`:102`), front-end assets (`:105`), the WB Ad Manager bridge (`:109`), the admin menu and notices (`:112-113`), the setup wizard (`:116`), Site Health (`:121`), cron and delete cascade (`:124`), library file protection, privacy, My Videos, the embed page (`:141`) and the Learnomy integration (`:145`). It ends with `do_action( 'mediashield_loaded' )` (`:152`).
6. Licensing and updates: EDD SL SDK registry (`mediashield.php:103-118`), SDK load (`:141-153`), package signatures in warn mode (`:159-178`), one-time free licence activation on `admin_init` skipped for AJAX, cron and REST (`:199-261`).
7. WP-CLI commands are added when `WP_CLI` is defined (`mediashield.php:181-185`).

Pro boots on `plugins_loaded` priority 20 and checks `MEDIASHIELD_VERSION` against its minimum Free version (`mediashield-pro/mediashield-pro.php:90-111`). It does not wait for `mediashield_loaded`.

## 2. Adding a video and choosing its protection level

**Entry points:** Add New Video (`post-new.php?post_type=mediashield_video`), the setup wizard, the Video block, and the `mediashield_create_video` filter for other plugins.

### From a link

1. The owner pastes a link in the source box (`VideoPostType::render_source_meta_box()`, `includes/CPT/VideoPostType.php:298`) and picks a level in the settings box (`:536`; the list passes `mediashield_protection_levels` at `:571`).
2. On save, `save_meta_box()` (`VideoPostType.php:1116`) checks the nonce `mediashield_video_meta` and `edit_post`, then saves `_ms_platform`, `_ms_platform_video_id`, `_ms_source_url`, `_ms_protection_level`, `_ms_access_role`, `_ms_duration`. An empty value deletes the key, so a video with no level follows the site default.
3. A link `Platforms::recognise()` cannot play (`includes/Support/Platforms.php:150`) is not saved; `flag_refused_source()` and `render_refused_source_notice()` tell the owner why (`VideoPostType.php:1039`, `:1051`). REST saves are refused in `refuse_unplayable_source()` (`:1009`).
4. `normalize_platform()` (`VideoPostType.php:1077`, priority 20) rewrites platform and id from the link, and turns a Bunny dashboard or CDN address into the embed URL.
5. Later `save_post_mediashield_video` hooks: duration (`includes/CPT/SourceStatus.php:54`), poster fetch (`includes/CPT/Thumbnail.php:59`), library status (`includes/CPT/VideoStatus.php:77`), Media Library file move (`includes/Upload/LibraryFiles.php:201`).

### From a file upload

1. The edit-screen uploader (`assets/js/admin-video.js`) posts the file to `POST /mediashield/v1/upload/init` (`includes/REST/UploadController.php:46`).
2. Permission: `upload_mediashield` (`UploadController.php:97-98`). With `video_id`, the handler also requires `edit_post` on that video (`:141-170`).
3. The driver comes from the request or `UploadManager::resolve_default_driver()` (`includes/Upload/UploadManager.php:81-94`). Free registers only `self_hosted` (`:34-48`).
4. `UploadManager::upload()` (`:134`) takes a lock per file, fires `mediashield_upload_started` (`:192`), runs the driver, then `mediashield_upload_failed` or `mediashield_upload_complete` (`:206`, `:217`).
5. `SelfHosted::upload()` (`includes/Upload/Drivers/SelfHosted.php:72`) validates the type, moves the file into `uploads/mediashield/` under a random name (`:237-256`), records `_ms_owned_file`, and reads the length (`:478`). The response returns the video id and file name (`UploadController.php:198-213`).

### How the level is resolved at render time

`Protection::resolve_level()` (`includes/Player/Protection.php:177`): the per-video `_ms_protection_level`, else `Protection::default_level()` (`:199`, option `ms_default_protection`), else `standard`. The same call is used by the renderer, the auto-wrapper, the session start response and the playlist renderer, so a video plays at one level wherever it appears.

## 3. Playback: render, token, session, heartbeat, watermark

**Entry points:** the `mediashield/video` block, `[mediashield id=""]` (`includes/Block/Shortcode.php:32`), a playlist item, a library video found in page output (`includes/Player/PlayerWrapper.php:212`), and the embed page (`includes/Embed/EmbedPage.php:158`).

### Server render

1. `Renderer::render()` (`includes/Player/Renderer.php:207`) returns an editor-only notice for a missing, unpublished, trashed or sourceless video (`:210-260`).
2. `Renderer::addresses()` (`:164`) reads platform, provider id, source URL and stream URL; `stream_url()` passes `mediashield_video_stream_url` (`:151`), which is where Pro supplies a direct Bunny HLS URL.
3. With MediaShield switched off (`ms_enabled`), the video renders unprotected (`render_unprotected()`, `:82`; filter `mediashield_unprotected_player_html`).
4. `protect_addresses()` (`:190`): `Protection::filter_player_urls()` (`Protection.php:281`) replaces a self-hosted file address with a signed `/stream/{id}?ms_token=` URL (`StreamController::signed_url()`, `includes/REST/StreamController.php:118-130`) and marks the page not cacheable; then `withhold_addresses()` (`Renderer.php:549`) blanks every address when `AccessControl::can_watch()` refuses this viewer.
5. Assets are enqueued only now (`Assets::enqueue()`, `includes/Core/Assets.php:332`); HLS players get `hls.js` through `mediashield_needs_shaka` (`Renderer.php:290`).
6. The markup (`Renderer.php:343-460`) carries `data-video-id`, `data-platform`, `data-protection-level`, ad breaks (`mediashield_video_ad_breaks`, `:338`), `data-guest-allowed` (`guest_allowed_attr()`, `:623`), the refusal for a refused member (`:362-373`), `data-watch-track` (`measures_watch()`, `:586-606`), `data-resume-position` (`SessionManager::resume_position()`, `includes/Access/SessionManager.php:671`) and per-video overrides. Hooks `mediashield_before_player` and `mediashield_after_player` wrap it (`:300`, `:493`).

### Client and REST

1. `player-wrapper.js` builds the player. At the first play it calls `POST /session/start` (`assets/js/player-wrapper.js:1732`).
2. Permission: `SessionController::session_permissions_check()` (`includes/REST/SessionController.php:188-266`). A logged-in user passes; a guest reaches the handler only when the login gate does not apply or the video has an extension access type (filter `mediashield_session_allow_anonymous_start`).
3. `start_session()` (`SessionController.php:285`): published video check (`:295-298`), `AccessControl::can_watch()` (`:301`, the refusal is `AccessControl::refusal()`), then `SessionManager::start()` (`SessionManager.php:55`).
4. `SessionManager::start()`: at None and Basic there is no stream limit (`:67-68`). A guest gets its own row (`start_guest_session()`, `:417`). A member's start runs in a transaction that counts the member's other active devices with `FOR UPDATE` (`:193-202`) and refuses at `ms_max_concurrent_streams` (`:264`, action `mediashield_concurrent_limit_reached` `:279`), retrying on deadlock. Success fires `mediashield_session_started` (`:347`, `:450`) and returns an HMAC token over session, video, user and time (`generate_token()`, `:909`).
5. The start response (`SessionController.php:358-386`) carries the token, resume position, the member's watched share and required share, and the watermark config: site settings from `Watermark::get_config()` (`includes/Player/Watermark.php:39`) plus the viewer's text from `Watermark::viewer_text()` (`:63`, name, and email when `ms_watermark_show_email` is on) and IP when `ms_watermark_show_ip` is on (`SessionController.php:332-340`), through `mediashield_watermark_config` (`:353`). At None and Basic the watermark is off (`:373`). The page itself never carries the viewer's name or IP, so it stays cacheable.
6. `watermark.js` paints the canvas and swaps position every `ms_watermark_swap_interval` seconds.
7. `tracker.js` sends `POST /session/heartbeat` every 30 seconds (`assets/js/tracker.js:28`, `:221`) with position, duration, playing, focused and the watched spans.
8. `heartbeat()` (`SessionController.php:426`): at most 4 beats a minute per signed token, with unsigned tokens sharing one bucket per caller (`:439-450`); then `SessionManager::heartbeat()` (`SessionManager.php:541`): validates the token (`validate_token()`, `:936`, 24 hours), floors duration at the stored `_ms_duration` (`effective_duration()`, `:524`), records watched spans for a member (`WatchedSpans::record()`, `:579`), updates the session row in one `UPDATE ... WHERE is_active = 1` (`:592`), clears a recorded platform refusal (`:614`), checks milestones (`:619`) and fires `mediashield_watched_share` when the share grew (`:651`). The response adds the watched and required shares (`SessionController.php:468-486`).
9. `POST /session/end` (`SessionController.php:495`, `SessionManager::end()` `:806`) records the last position and closes the row; `mediashield_session_ended` fires (`:841`).
10. An admin's `POST /session/revoke-user` (`SessionController.php:142-148`, `manage_options`) sets every active row of that member inactive (`SessionManager::revoke_user()`, `:853-880`); later heartbeats match no row and fail.

### Self-hosted stream

1. The `<video>` element requests `GET /stream/{id}?ms_token=` (`StreamController.php:63`). The browser cannot send a REST nonce, so the signed token names the viewer (`stream_permissions_check()`, `:214-257`; `EmbedLink::viewer()` with the stream purpose, `includes/Embed/EmbedLink.php:202`) and `can_watch()` runs for that viewer on every range request.
2. When a token expires on a page left open, the player asks `GET /stream/{id}/url` (`player-wrapper.js:489`; route `StreamController.php:90`, check `:139-153`) for a new signed address built the same way as the page (`stream_url()`, `:162`).

### Auto-wrapped embeds

`PlayerWrapper::start_buffer()` (`PlayerWrapper.php:58`, on `template_redirect`) buffers pages whose content holds an embed. `process_buffer()` (`:212`) matches YouTube, Vimeo, Bunny, Wistia and `<video>` markup and looks each up in the library (`find_video_post_id()`, `:563`). A match is wrapped in the same player with the same level and address withholding; a miss is left untouched.

### Embed page

A Learnomy lesson's REST payload carries a signed `?mediashield_embed=` link for a viewer who may watch (`includes/Integrations/Learnomy.php:529-572`). `EmbedPage::maybe_render()` (`EmbedPage.php:158`) reads the token with `EmbedLink::viewer()` and the embed purpose (a stream token is refused, and so is a token issued before Viewers > Stop playback), runs `can_watch()` for the token's viewer (`:181`), acts as that viewer when nobody is logged in and refuses a different logged-in account (`become_viewer()`, `:88`), renders `Renderer::render()` and sends a bare page framed same-origin only (`:221-232`).

### Ad breaks (WB Ad Manager)

1. With WB Ad Manager active, `AdManagerBridge::register()` (`includes/Integrations/AdManagerBridge.php:33`) answers `mediashield_video_ad_breaks` (`Renderer.php:338`) with `supply_breaks()` (`:82`). Nothing is added while `ms_ads_enabled` is off.
2. The break plan (filter `mediashield_ad_break_plan`, `:123-133`) is a pre-roll (`ms_ads_preroll`), a number of mid-rolls (`ms_ads_midroll_count`) and, since 1.4.6, a post-roll (`ms_ads_postroll`, default off, `includes/Core/Settings.php:315`).
3. `fill_slots()` (`:197`) passes the kind of each slot (pre, mid or post) to WB Ad Manager Pro's resolver when it supports slot kinds, and only the slot count to an older one (`:209-211`). So a pre-roll-only ad plays only as the pre-roll. A slot nothing may fill is skipped and the later breaks keep their place (`:166-173`).
4. Each break carries the ad's view key `k` (`:320`); `ad-breaks.js` sends it with the impression claim and sends a click to `countAction` (`wbam_viewed`, `:63`) with the key; a break with no key (older WB Ad Manager) still uses `wbam_track_event`.

## 4. Watch-to-complete

### Shared measure (Free)

- Watched time is the merged spans the player reports, checked against the time since the last report and stored per member (`includes/Access/WatchedSpans.php:187-347`). Skipping ahead earns nothing and a rewatch counts once. `WatchedSpans::percent()` (`:397`) gives the share.
- `SessionManager::watch_requirement()` (`SessionManager.php:792`) answers "has this member watched enough" against `ms_lms_require_watch_pct`.
- `Renderer::measures_watch()` (`Renderer.php:586`) decides whether None and Basic players still measure, through `mediashield_measure_watch` (`:606`).

### Learnomy (Free, `includes/Integrations/Learnomy.php`)

Hooks are registered at `:46-63`.

1. `learnomy_rest_lesson_payload` -> `add_embed_to_payload()` (`:529`): for a protected video lesson that is not locked, and only when the caller may watch, adds `mediashield.embed_url` (signed, 15 minutes), `expires_in` and `poster_url`.
2. `learnomy_lesson_watched_pct` -> `watched_pct()` (`:339`): the member's watched share for the lesson's video.
3. `learnomy_lesson_completion_rules` -> `require_watch()` (`:446`): until Learnomy owns the rule, adds a "Watch X% to complete" requirement from the site setting and blocks completion when it is not met, unless enforcement is off or advisory.
4. `Learnomy::owns_watch_rule()` (`:92`): true once Learnomy 2.4.1 has moved the site % onto each lesson, or when the site % is 0. From then on each lesson's own % decides and MediaShield only reports the share.
5. `learnomy_protected_video_default_watch_pct` -> `default_watch_pct()` (`:361`): the starting % for new lessons from `ms_learnomy_new_lesson_pct`.
6. `mediashield_video_access_link` -> `course_link()` (`:389`): the course to name on a refusal.
7. The player is placed by Learnomy with `[mediashield id="" watch_required=""]` (`includes/Block/Shortcode.php:41-50`); `watch_required` only drives the early report.

Enrollment itself (who may watch a lesson's video) is decided by the Learnomy plugin through `mediashield_can_watch` and `mediashield_guest_can_watch`.

### LearnDash (Pro, `mediashield-pro/includes/LMS/LearnDashAdapter.php`)

Free supplies the measure and the seams; Pro does the LearnDash work.

1. `mediashield_milestone_reached` (Free `MilestoneTracker.php:130`) -> `on_milestone()` (`LearnDashAdapter.php:368`): completes the linked lesson once the video reaches its completion threshold.
2. `mediashield_watched_share` (Free `SessionManager.php:651`) -> `on_watched_share()` (`:408`): with `ms_lms_require_watch_pct` set, completes the lesson on the report that crosses the required share.
3. `learndash_process_mark_complete` and `learndash_mark_complete_input_button_html` (`:53-54`, `:132`, `:149`) hold Mark Complete until `watch_requirement()` is met (`watch_still_required()`, `:107-115`).
4. `mediashield_measure_watch` (`:58`, `:93`) makes lesson and topic players measure at every level; `mediashield_can_watch` (`:47`, `:499`) adds the enrollment gate.

## 5. Milestones

1. Every heartbeat with progress calls `MilestoneTracker::check()` (`SessionManager.php:619` -> `includes/Milestones/MilestoneTracker.php:40`).
2. Guests, and calls with no progress, return at once (`:41`).
3. Thresholds: 25, 50, 75, 100 through `mediashield_milestone_thresholds` (`:53`, where Pro's `LMSManager` adds the lesson completion threshold), plus the video's own `_ms_milestone_tags` keys (`:56-63`).
4. Completion is the furthest point over the effective duration (`SessionManager::completion()`, `SessionManager.php:502`); the end of a video counts as 100.
5. Each reached threshold is an `INSERT IGNORE` into `ms_milestones` on a unique key (`MilestoneTracker.php:79-92`). Only a new row puts the configured tag on the member (`_ms_video_tags` user meta, `:110-128`) and fires `mediashield_milestone_reached` and `mediashield_milestone_{pct}` (`:130`, `:142`).
6. Pro's `AdvancedActions::handle_milestone()` (`mediashield-pro/includes/Milestones/AdvancedActions.php:64`) runs webhook and email actions; the LMS adapters complete lessons.
7. The Milestones screen reads `GET /analytics/milestones` (`includes/REST/AnalyticsController.php:77`, `:536`). `page` and `per_page` are clamped to at least 1 and at most 100 a page (`:539-540`; the same on `/analytics/users` `:599-600` and `GET /tags`, `includes/REST/TagController.php:220-223`). A member whose account was deleted keeps the history and is shown as "Deleted member", a guest as "Guest" (`Support\Text::viewer_name()`, `includes/Support/Text.php:44`).

## 6. Trash and permanent delete

**Entry points:** the Videos screen (Trash view, "Delete permanently" with a confirmation, `src/admin/pages/Videos.js`), `POST /videos/bulk` with `action: delete`, and core's `DELETE /wp/v2/mediashield-videos/{id}?force=true`.

1. `VideoListController::bulk()` (`includes/REST/VideoListController.php:352`) checks each id on its own: `delete_post` on that video for trash, restore and delete, `edit_post` for protection (`:378-379`). `delete` is refused with `not_in_trash` for a video that is not in the Trash, so a live video is never one click from gone; a trashed one goes through `wp_delete_post( $id, true )` (`:393-402`). Skipped ids come back with a reason, they do not fail the batch.
2. In the list, `VideoStatus::of()` (`includes/CPT/VideoStatus.php:296`) reports `trash` before any other state.
3. `before_delete_post` runs `Cleanup::handle_video_delete()` (`includes/Cron/Cleanup.php:39`, `:175`): it moves a protected Media Library file back, deletes the uploaded file when no other video owns it, then the poster (below), then the video's tag links, watch sessions and archive, milestones, playlist items and the member milestone tags.
4. Since 1.4.6 the poster goes with the video when MediaShield made it (`Thumbnail::is_platform_poster()`, `includes/CPT/Thumbnail.php:535`) and no other post uses it as its featured image (`Thumbnail::delete_unused_poster()`, `:545`; called from `Cleanup.php:223`). A poster the owner picked stays. A poster the upload screen draws in the browser is marked through the attachment meta `_ms_platform_poster` (`assets/js/admin-video.js:284`), registered for REST with an `edit_post` check (`includes/CPT/VideoPostType.php:1372-1383`).

Trash and restore are also WordPress abilities (`mediashield/trash-videos`, `mediashield/restore-videos`, `includes/REST/Abilities.php:150`, `:162`). Since 1.4.7 permanent delete is one too (`mediashield/delete-videos`, `:173`): trashed videos only, administrators only, and it asks for `confirm: true`.

Since 1.4.7 a new upload for the same video deletes the upload it replaces, unless another video, trashed ones included, uses that file (`SelfHosted::delete_owned()`, `includes/Upload/Drivers/SelfHosted.php:332`; the same call serves permanent delete). A picture MediaShield made for the old file goes too (`Thumbnail::drop_replaced_poster()`).

## 7. Pro-owned flows (pointers)

| Flow | Pro side | Free seam it attaches to |
|---|---|---|
| Playback events and heatmap aggregation | `mediashield-pro/includes/Analytics/PlaybackRecorder.php:45` records an event per successful heartbeat; `Analytics/Heatmap.php:185` aggregates hourly | Core `rest_request_after_callbacks` on Free's `/mediashield/v1/session/heartbeat` route (`includes/REST/SessionController.php:69`); there is no Free action on heartbeat |
| Suspicious activity and VPN detection | `Analytics/SuspiciousActivity.php:53`, `Analytics/VpnDetection.php:74` | `mediashield_session_started` (`SessionManager.php:347`, `:450`), `mediashield_devtools_detected` (`ProtectionController.php:154`), `mediashield_dashboard_protection` (`AnalyticsController.php:418`) |
| Pro admin screens (analytics, export, licence, platforms) | `mediashield-pro/src/admin/index.js:113` | JS filter `mediashield_admin_routes` (`src/admin/App.js:122`) |
| Pro settings | `Admin/ProSettings.php:29`, `Watermark/AdvancedConfig.php:39-40` | `mediashield_settings_response`, `mediashield_settings_update` (`SettingsController.php:88`, `:189`), `mediashield_settings_refused` (`:130`, 1.4.7: Pro names values that cannot be saved before anything is), `mediashield_watermark_config` (`SessionController.php:353`) |
| Bunny and other platform connection | `REST/PlatformController.php` (`mediashield-pro/v1/platforms`), `Platform/BunnyUrls.php:50` | `mediashield_video_stream_url` (`Renderer.php:151`), `mediashield_plays_bunny` (`Platforms.php:210`), `mediashield_upload_drivers` (`UploadManager.php:48`), `mediashield_default_upload_driver` (`:94`), `mediashield_video_status` (`VideoStatus.php`) |
| Upload queue | `Upload/UploadQueue.php` | `mediashield_upload_started`, `_complete`, `_failed` (`UploadManager.php:192-217`) |
| LMS gates for LearnDash, Tutor LMS, LifterLMS | `LMS/*Adapter.php`, `LMS/LMSManager.php:51-62` | `mediashield_can_watch` (`AccessControl.php:189`), `mediashield_video_access_link` (`:231`), `mediashield_video_watch_url`, `mediashield_video_used_in` (`VideoUsage.php:119`), `mediashield_milestone_thresholds` |
| Ads per video | `Ads/AdResolver.php` | `mediashield_video_ads` (`AdManagerBridge.php:108`) and the break plan filter |
| Privacy for Pro tables | `Privacy/ProPrivacyEraser.php` | `mediashield_privacy_before_erase` (`PrivacyEraser.php:83`) |
