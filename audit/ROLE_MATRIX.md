# MediaShield (Free) - Role Matrix

Generated from the code at 6668d35, 2026-12-16; updated for 1.4.7 at c6d960d, 2027-01-01. Refresh each release with /wp-plugin-onboard --refresh.

Who can see and do what, per role, with the check that enforces it. Roles are WordPress defaults: Administrator, Editor, Author, Subscriber (a member), and Anonymous (logged out). Contributor matches Author in every row except where `edit_post` on a published post or `publish_posts` matters (core rules). Paths are relative to the plugin root.

Legend: C create, R read, U update, D delete, W watch, - no access. "own" means only items that user authored. "gated" means subject to `AccessControl::can_watch()` (`includes/Access/AccessControl.php:140`).

## Custom capability

| Capability | Who has it | Added / removed |
|---|---|---|
| `upload_mediashield` | Administrator only, by default | Added on activation (`includes/Core/Activator.php:67`), removed on uninstall (`uninstall.php:105`). A site can grant it to another role (for example an instructor); that role then gets the classic Videos menu (`includes/Admin/Menu.php:56-67`). |

## The watch gate (`AccessControl::can_watch()`)

Applies to every viewer route and every page render.

| Step | Administrator | Editor | Author | Subscriber | Anonymous | Enforced at |
|---|---|---|---|---|---|---|
| Admin bypass | always allowed | - | - | - | - | `manage_options`, `AccessControl.php:142` |
| Require Login (`ms_require_login`, default on) | n/a | passes | passes | passes | refused, unless `mediashield_guest_can_watch` grants this video in this page context | `login_gate_applies()`, `:321-340` |
| Per-video role (`_ms_access_role`) | n/a | needs the role | needs the role | needs the role | refused | `check_role()`, `:353` |
| Allowed Domains | n/a | Referer checked | Referer checked | Referer checked | Referer checked | `check_domain()`, `:387-429` |
| Integrations (LMS enrollment) | n/a | filter | filter | filter | filter | `mediashield_can_watch`, `:189` |

Note: the bypass checks `manage_options` only. An Editor is gated like any member.

## Front end

| Surface | Administrator | Editor | Author | Subscriber | Anonymous | Check |
|---|---|---|---|---|---|---|
| Video block, `[mediashield]`, auto-wrapped library embed | W | W gated | W gated | W gated | W gated | Addresses withheld for a refused viewer, `Renderer::withhold_addresses()`, `includes/Player/Renderer.php:549` |
| Editor notice for a missing, unpublished or sourceless video | R | R | R if `edit_post` on that video | - | - | `Renderer.php:210-260` (`current_user_can( 'edit_post' )`) |
| Playlist block and `[mediashield_playlist]` | W | W gated | W gated | W gated | W gated per item | `includes/Player/PlaylistRenderer.php:73`; password form `:22` |
| My Videos block and `[mediashield_my_videos]` | R own history | R own | R own | R own | login link | `src/blocks/my-videos/render.php` (current user only) |
| Signed embed page `?mediashield_embed=` | W | W gated | W gated | W gated | W gated | Token read (`EmbedLink::viewer()`: purpose, date, not stopped), then `can_watch()` for the token's viewer; another logged-in account is refused, `includes/Embed/EmbedPage.php:158-196` |
| Developer tools beacon | C | C | C | C | C | REST nonce, `includes/REST/ProtectionController.php:90-97` |

## REST: viewer routes (`mediashield/v1`)

| Route | Administrator | Editor | Author | Subscriber | Anonymous | permission_callback |
|---|---|---|---|---|---|---|
| `POST /session/start` | C | C gated | C gated | C gated | C only when the login gate does not apply or the video has an extension access type; then gated | `session_permissions_check()`, `includes/REST/SessionController.php:188-266`; filter `mediashield_session_allow_anonymous_start`; handler re-checks `can_watch()` at `:301` |
| `POST /session/heartbeat`, `POST /session/end` | U own session | U own | U own | U own | U with a signed session token | logged in, or a non-empty token (`SessionController.php:209-211`); the HMAC token is verified in `SessionManager::validate_token()` (`includes/Access/SessionManager.php:936`) |
| `GET /stream/{video_id}` | R | R gated | R gated | R gated | R gated | `stream_permissions_check()`, `includes/REST/StreamController.php:214-257`: signed `ms_token` names the viewer, `can_watch()` on every request |
| `GET /stream/{video_id}/url` | R | R gated | R gated | R gated | R gated | `stream_url_permissions_check()`, `StreamController.php:139-153` (published video, then `can_watch()`) |
| `GET /playlists/{id}/player/{video_id}` | R | R | R | R | R | `player_permissions_check()`, `includes/REST/PlaylistController.php:146-166`: video is in the playlist, both published, no password; the rendered player is then gated per viewer |
| `POST /videos/{id}/unavailable` | C | C | C | C | C | `report_permissions_check()` returns true (`includes/REST/SourceReportController.php:63-64`); nothing is stored until the platform confirms (`SourceStatus::report()`) |
| `POST /protection/devtools-event` | C | C | C | C | C | `beacon_permission()`: `wp_rest` nonce, `ProtectionController.php:90-97`; one event per user or IP per hour |
| `GET /analytics/my-videos` | R own | R own | R own | R own | - | `logged_in_check()`, `includes/REST/AnalyticsController.php:760-761` |

## REST: editing routes

| Route | Administrator | Editor | Author | Subscriber | Anonymous | permission_callback |
|---|---|---|---|---|---|---|
| `GET /wp/v2/mediashield-videos`, `/wp/v2/mediashield-playlists` (list, one) | R | R | R | - | - | `edit_posts`, `includes/REST/LibraryPostsController.php:37-56`; source and provider meta only for `edit_post` on that video (`includes/CPT/VideoPostType.php:1280`) |
| Create, update, delete through the same `wp/v2` routes | CRUD | CRUD | CRUD own | - | - | core `WP_REST_Posts_Controller` with `capability_type` post and `map_meta_cap` (`VideoPostType.php:141-142`, `includes/CPT/PlaylistPostType.php:198-199`) |
| Video meta written through `wp/v2` (`meta`: platform, provider id, source, level, role, length, stream URL, milestone tags) | U | U | U own | - | - | each `register_post_meta()` `auth_callback` requires `edit_post` on that video (`includes/CPT/VideoPostType.php:1350-1364`, `:1389-1413`) |
| Poster mark `_ms_platform_poster` on an attachment (`wp/v2/media`, 1.4.6) | U | U | U own | - | - | `auth_callback` requires `edit_post` on that attachment (`VideoPostType.php:1372-1383`) |
| `POST /upload/init`, `GET /upload/status/{id}` | C, R | - | - | - | - | `upload_mediashield`, `includes/REST/UploadController.php:97-98`; plus `edit_post` on an attached video (`:163`) |
| `POST /videos/bulk` (trash, restore, protection) | U, D | U, D | U, D own | - | - | `edit_posts` (`includes/REST/VideoListController.php:65-66`), then per id `edit_post` for protection or `delete_post` for trash and restore (`:378-379`) |
| `POST /videos/bulk` with `action: delete` (permanent, 1.4.6) | D | D | D own | - | - | the same checks, `delete_post` per id, and only for a video already in the Trash (`not_in_trash` otherwise, `VideoListController.php:393-402`). See "Permanent delete" below |
| `GET /videos/counts` | R | R | R | - | - | `edit_posts`, `VideoListController.php:97-98` |
| `GET /videos/{id}/used-in` | R | R | R own | - | - | `edit_posts`, then `edit_post` on that video (404 when the id is not a video), `VideoListController.php:112-114` through `VideoPostType::rest_video_gate()` (`includes/CPT/VideoPostType.php:68`) |
| `GET /videos/match`, `GET /videos/{id}/summary` | R | R | R | - | - | `edit_posts` and `read_post`, `includes/REST/VideoSummaryController.php:52-53`, `:88-90` |
| `GET /tags`, `GET /tags/{id}` | R | R | R | - | - | `edit_posts`, `includes/REST/TagController.php:181-182`; `page` and `per_page` clamped to 1-100 a page (`:220-223`) |
| `POST /tags`, `PATCH` and `DELETE /tags/{id}` | C, U, D | C, U, D | - | - | - | `manage_categories`, `TagController.php:193-194` |
| `GET`, `POST /videos/{id}/tags`, `DELETE /videos/{id}/tags/{tag_id}` | CRUD | CRUD | CRUD own video | - | - | `edit_post` on that video, `TagController.php:205-210` |
| `GET /playlists/{id}/items` | R | R | R | - | - | `edit_posts`, `PlaylistController.php:191-192` |
| `POST /playlists/{id}/items`, `DELETE .../items/{item_id}`, `.../items/reorder` | C, U, D | C, U, D | own playlist | - | - | `edit_post` on that playlist (`edit_posts` for an unknown id), `PlaylistController.php:205-210` |

## Permanent delete (1.4.6)

Deleting a video for good is offered only from the Trash. The check is core's `delete_post` on that video (`capability_type` post, `map_meta_cap`), so it follows WordPress roles.

| Who | Can permanently delete | Why |
|---|---|---|
| Administrator | any trashed video | `delete_others_posts`, `delete_published_posts` |
| Editor | any trashed video | same post capabilities as an Administrator |
| Author | own trashed videos | `delete_published_posts` for own videos, no `delete_others_posts` |
| Contributor | own trashed videos that were never published | `delete_posts`; core checks the status the video had before it was trashed (`_wp_trash_meta_status`) |
| Subscriber, Anonymous | - | no `edit_posts`, so the route refuses before any id is checked |

- Route: `POST /videos/bulk` with `action: delete`, gate `edit_posts` (`includes/REST/VideoListController.php:65-66`), then `delete_post` per id (`:378-379`), then trashed only (`:393-402`). Core's `DELETE /wp/v2/mediashield-videos/{id}?force=true` applies the same `delete_post` check.
- Screen: the Videos page Trash view, "Delete permanently" behind a confirmation (`src/admin/pages/Videos.js`), inside the MediaShield SPA (`manage_options`). Editors and Authors have no MediaShield menu; they use REST, or the classic Videos list by direct URL, where core's Trash and Delete Permanently links apply the same `delete_post` check.
- Since 1.4.7 also an ability, `mediashield/delete-videos` (`includes/REST/Abilities.php:173`): administrators only, trashed videos only, `confirm: true` required.
- What goes with the video: `Cleanup::handle_video_delete()` on `before_delete_post` (`includes/Cron/Cleanup.php:39`, `:175`), including the poster MediaShield made when no other post uses it (`:239-258`).

## REST: owner routes

| Route | Administrator | Others | permission_callback |
|---|---|---|---|
| `GET`, `PUT /settings` | R, U | - | `manage_options`, `includes/REST/SettingsController.php:62-63` |
| `GET /analytics/overview`, `/videos/{id}/stats`, `/analytics/milestones`, `/analytics/users`, `/analytics/users/{user_id}` | R | - | `admin_check()` = `manage_options`, `AnalyticsController.php:183-184`; on the paged lists `page` and `per_page` are clamped to 1-100 a page (`:539-540`, `:599-600`, `:684-685`) |
| `POST /session/revoke-user` | U | - | `manage_options`, `SessionController.php:275-276` |
| `POST /wizard/complete` | U | - | `manage_options`, `includes/Admin/SetupWizard.php:48-50` |

## Admin screens

| Screen | Administrator | Editor | Author | Subscriber | Check |
|---|---|---|---|---|---|
| MediaShield SPA (Dashboard, Videos, Playlists, Viewers, Tags, Milestones, Settings) | full | - | - | - | `add_menu_page( ..., 'manage_options' )`, `includes/Admin/Menu.php:42-48` |
| Setup wizard | full | - | - | - | `manage_options`, `SetupWizard.php:88-95` |
| Classic Videos list and Add New | via the SPA links | direct URL only (no menu) | direct URL only, own videos listed | - | Menu only for `upload_mediashield` without `manage_options` (`Menu.php:56-67`); list scoped to own videos without `edit_others_posts` (`Menu.php:107`) |
| Video edit screen: save meta | U | U | U own | - | nonce `mediashield_video_meta` and `edit_post`, `VideoPostType.php:1116-1127` |
| Video edit screen: file uploader | shown | - | - | - | `upload_mediashield`, `VideoPostType.php:448` |
| Playlist edit screen | U | U | U own | - | core `edit_post` |
| New defaults notice and its form | shown, U | - | - | - | `manage_options` and `check_admin_referer( 'mediashield_new_defaults' )`, `includes/Admin/NewDefaultsNotice.php:92`, `:139-142` |
| Library file notice and dismiss | shown, U | - | - | - | `manage_options` and `check_admin_referer( 'ms_library_notice' )`, `includes/Upload/LibraryFiles.php:773`, `:874-877` |
| Pro upsell dismiss (AJAX `ms_dismiss_pro_notice`) | U | - | - | - | nonce `ms_dismiss_pro` and `manage_options`, `Menu.php:258-265` |
| Site Health test | R | - | - | - | `view_site_health_checks`, `includes/Admin/HealthCheck.php:46` |

## Other entry points

| Entry point | Who | Check |
|---|---|---|
| WordPress abilities (WordPress 6.9+, `mediashield/*`) | Administrator only (`manage_options`) since 1.4.7 | `Abilities::CAPABILITY` (`includes/REST/Abilities.php:34`) first, then the matching route's own check (`Abilities::permitted()`, `includes/REST/Abilities.php:904-916`); registered from `includes/Core/Plugin.php:93` |
| WP-CLI `wp mediashield scale`, `wp mediashield repair` | shell access | `mediashield.php:181-185` (WP-CLI only) |
| `mediashield_create_video` filter (another plugin adds a video) | the current user's rights | `create_posts` for the type, or a Media Library video file the user may use (`LibraryFiles::may_use()`), `publish_posts` or the user's own upload to publish, `read_post` to reuse an existing video (`includes/CPT/VideoCreator.php:104-168`, `:279`) |
| Learnomy lesson REST payload (signed embed link) | the caller | link only when the caller passes `can_watch()` and the lesson is not locked (`includes/Integrations/Learnomy.php:541-554`) |
