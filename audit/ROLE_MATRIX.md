# MediaShield (Free) - Role Matrix

Generated from the code at 8b845f2, 2026-11-28. Refresh each release with /wp-plugin-onboard --refresh.

Who can see and do what, per role, with the check that enforces it. Roles are WordPress defaults: Administrator, Editor, Author, Subscriber (a member), and Anonymous (logged out). Contributor matches Author in every row except where `edit_post` on a published post or `publish_posts` matters (core rules). Paths are relative to the plugin root.

Legend: C create, R read, U update, D delete, W watch, - no access. "own" means only items that user authored. "gated" means subject to `AccessControl::can_watch()` (`includes/Access/AccessControl.php:140`).

## Custom capability

| Capability | Who has it | Added / removed |
|---|---|---|
| `upload_mediashield` | Administrator only, by default | Added on activation (`includes/Core/Activator.php:67`), removed on uninstall (`uninstall.php:100`). A site can grant it to another role (for example an instructor); that role then gets the classic Videos menu (`includes/Admin/Menu.php:56-67`). |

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
| Video block, `[mediashield]`, auto-wrapped library embed | W | W gated | W gated | W gated | W gated | Addresses withheld for a refused viewer, `Renderer::withhold_addresses()`, `includes/Player/Renderer.php:529` |
| Editor notice for a missing, unpublished or sourceless video | R | R | R if `edit_post` on that video | - | - | `Renderer.php:210-260` (`current_user_can( 'edit_post' )`) |
| Playlist block and `[mediashield_playlist]` | W | W gated | W gated | W gated | W gated per item | `includes/Player/PlaylistRenderer.php:73`; password form `:22` |
| My Videos block and `[mediashield_my_videos]` | R own history | R own | R own | R own | login link | `src/blocks/my-videos/render.php` (current user only) |
| Signed embed page `?mediashield_embed=` | W | W gated | W gated | W gated | W gated | Token verify then `can_watch()` for the token's viewer, `includes/Embed/EmbedPage.php:58-71` |
| Developer tools beacon | C | C | C | C | C | REST nonce, `includes/REST/ProtectionController.php:90-97` |

## REST: viewer routes (`mediashield/v1`)

| Route | Administrator | Editor | Author | Subscriber | Anonymous | permission_callback |
|---|---|---|---|---|---|---|
| `POST /session/start` | C | C gated | C gated | C gated | C only when the login gate does not apply or the video has an extension access type; then gated | `session_permissions_check()`, `includes/REST/SessionController.php:188-266`; filter `mediashield_session_allow_anonymous_start`; handler re-checks `can_watch()` at `:301` |
| `POST /session/heartbeat`, `POST /session/end` | U own session | U own | U own | U own | U with a signed session token | logged in, or a non-empty token (`SessionController.php:209-211`); the HMAC token is verified in `SessionManager::validate_token()` (`includes/Access/SessionManager.php:902`) |
| `GET /stream/{video_id}` | R | R gated | R gated | R gated | R gated | `stream_permissions_check()`, `includes/REST/StreamController.php:191-226`: signed `ms_token` names the viewer, `can_watch()` on every request |
| `GET /stream/{video_id}/url` | R | R gated | R gated | R gated | R gated | `stream_url_permissions_check()`, `StreamController.php:139-153` (published video, then `can_watch()`) |
| `GET /playlists/{id}/player/{video_id}` | R | R | R | R | R | `player_permissions_check()`, `includes/REST/PlaylistController.php:146-166`: video is in the playlist, both published, no password; the rendered player is then gated per viewer |
| `POST /videos/{id}/unavailable` | C | C | C | C | C | `report_permissions_check()` returns true (`includes/REST/SourceReportController.php:63-64`); nothing is stored until the platform confirms (`SourceStatus::report()`) |
| `POST /protection/devtools-event` | C | C | C | C | C | `beacon_permission()`: `wp_rest` nonce, `ProtectionController.php:90-97`; one event per user or IP per hour |
| `GET /analytics/my-videos` | R own | R own | R own | R own | - | `logged_in_check()`, `includes/REST/AnalyticsController.php:745-746` |

## REST: editing routes

| Route | Administrator | Editor | Author | Subscriber | Anonymous | permission_callback |
|---|---|---|---|---|---|---|
| `GET /wp/v2/mediashield-videos`, `/wp/v2/mediashield-playlists` (list, one) | R | R | R | - | - | `edit_posts`, `includes/REST/LibraryPostsController.php:37-56`; source and provider meta only for `edit_post` on that video (`includes/CPT/VideoPostType.php:1214`) |
| Create, update, delete through the same `wp/v2` routes | CRUD | CRUD | CRUD own | - | - | core `WP_REST_Posts_Controller` with `capability_type` post and `map_meta_cap` (`VideoPostType.php:104-105`, `includes/CPT/PlaylistPostType.php:198-199`) |
| `POST /upload/init`, `GET /upload/status/{id}` | C, R | - | - | - | - | `upload_mediashield`, `includes/REST/UploadController.php:97-98`; plus `edit_post` on an attached video (`:163`) |
| `POST /videos/bulk` (trash, restore, protection) | U, D | U, D | U, D own | - | - | `edit_posts` (`includes/REST/VideoListController.php:65-66`), then per id `edit_post` or `delete_post` (`:402`) |
| `GET /videos/counts` | R | R | R | - | - | `edit_posts`, `VideoListController.php:97-98` |
| `GET /videos/{id}/used-in` | R | R | R own | - | - | `edit_post` on that video, `VideoListController.php:112-114` |
| `GET /videos/match`, `GET /videos/{id}/summary` | R | R | R | - | - | `edit_posts` and `read_post`, `includes/REST/VideoSummaryController.php:52-53`, `:88-89` |
| `GET /tags`, `GET /tags/{id}` | R | R | R | - | - | `edit_posts`, `includes/REST/TagController.php:181-182` |
| `POST /tags`, `PATCH` and `DELETE /tags/{id}` | C, U, D | C, U, D | - | - | - | `manage_categories`, `TagController.php:193-194` |
| `GET`, `POST /videos/{id}/tags`, `DELETE /videos/{id}/tags/{tag_id}` | CRUD | CRUD | CRUD own video | - | - | `edit_post` on that video, `TagController.php:205-210` |
| `GET /playlists/{id}/items` | R | R | R | - | - | `edit_posts`, `PlaylistController.php:191-192` |
| `POST /playlists/{id}/items`, `DELETE .../items/{item_id}`, `.../items/reorder` | C, U, D | C, U, D | own playlist | - | - | `edit_post` on that playlist (`edit_posts` for an unknown id), `PlaylistController.php:205-210` |

## REST: owner routes

| Route | Administrator | Others | permission_callback |
|---|---|---|---|
| `GET`, `PUT /settings` | R, U | - | `manage_options`, `includes/REST/SettingsController.php:62-63` |
| `GET /analytics/overview`, `/videos/{id}/stats`, `/analytics/milestones`, `/analytics/users`, `/analytics/users/{user_id}` | R | - | `admin_check()` = `manage_options`, `AnalyticsController.php:168-169` |
| `POST /session/revoke-user` | U | - | `manage_options`, `SessionController.php:275-276` |
| `POST /wizard/complete` | U | - | `manage_options`, `includes/Admin/SetupWizard.php:48-50` |

## Admin screens

| Screen | Administrator | Editor | Author | Subscriber | Check |
|---|---|---|---|---|---|
| MediaShield SPA (Dashboard, Videos, Playlists, Viewers, Tags, Milestones, Settings) | full | - | - | - | `add_menu_page( ..., 'manage_options' )`, `includes/Admin/Menu.php:42-48` |
| Setup wizard | full | - | - | - | `manage_options`, `SetupWizard.php:88-95` |
| Classic Videos list and Add New | via the SPA links | direct URL only (no menu) | direct URL only, own videos listed | - | Menu only for `upload_mediashield` without `manage_options` (`Menu.php:56-67`); list scoped to own videos without `edit_others_posts` (`Menu.php:107`) |
| Video edit screen: save meta | U | U | U own | - | nonce `mediashield_video_meta` and `edit_post`, `VideoPostType.php:1050-1061` |
| Video edit screen: file uploader | shown | - | - | - | `upload_mediashield`, `VideoPostType.php:407` |
| Playlist edit screen | U | U | U own | - | core `edit_post` |
| New defaults notice and its form | shown, U | - | - | - | `manage_options` and `check_admin_referer( 'mediashield_new_defaults' )`, `includes/Admin/NewDefaultsNotice.php:92`, `:139-142` |
| Library file notice and dismiss | shown, U | - | - | - | `manage_options` and `check_admin_referer( 'ms_library_notice' )`, `includes/Upload/LibraryFiles.php:776`, `:877-880` |
| Pro upsell dismiss (AJAX `ms_dismiss_pro_notice`) | U | - | - | - | nonce `ms_dismiss_pro` and `manage_options`, `Menu.php:255-261` |
| Site Health test | R | - | - | - | `view_site_health_checks`, `includes/Admin/HealthCheck.php:46` |

## Other entry points

| Entry point | Who | Check |
|---|---|---|
| WP-CLI `wp mediashield scale`, `wp mediashield repair` | shell access | `mediashield.php:181-184` (WP-CLI only) |
| `mediashield_create_video` filter (another plugin adds a video) | the current user's rights | `create_posts` for the type, `upload_files` for a file, `publish_posts` or the user's own upload to publish, `read_post` to reuse an existing video (`includes/CPT/VideoCreator.php:133-189`, `:296`) |
| Learnomy lesson REST payload (signed embed link) | the caller | link only when the caller passes `can_watch()` and the lesson is not locked (`includes/Integrations/Learnomy.php:479-492`) |
