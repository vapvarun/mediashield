# MediaShield

**Protect the paid video on your WordPress site and see who actually watches it.**

MediaShield is for course creators and membership sites that sell video. It puts a protected player around the videos you already host, stamps each viewer's identity on screen, limits account sharing, and shows you how far members get. You keep your video host. MediaShield handles who can watch and what happened.

MediaShield is free. [MediaShield Pro](https://wbcomdesigns.com/downloads/mediashield-pro/) adds deeper analytics, platform import and LMS tools.

![MediaShield dashboard](docs/website/images/dashboard.webp)

## What you get

### Protection for your videos

- **Viewer watermark.** Each viewer's name and email show on the video, and you can add their IP address. The position moves on a timer, so a leaked recording points back to one account.
- **Download deterrents.** Right-click blocking, keyboard shortcut blocking, developer tools detection and source URL hiding for self-hosted files.
- **Limits on shared logins.** Set how many videos one account can stream at once. The default is 2.
- **Control over who can watch.** Require login, restrict a video to a WordPress role, or allow only approved domains. You can also let guests watch, and their views still count.
- **Protection levels.** Choose how strict a video is, site-wide or per video.

MediaShield deters casual copying and identifies the viewer if a recording leaks. It does not stop someone who has the original file. If you need encryption, use your video host's own DRM.

### Bring your own video host

- YouTube, Vimeo, Bunny Stream and Wistia links.
- Self-hosted MP4, WebM, MOV and M4V files, uploaded from Videos, Add New. They play through a permission-checked address, so the file path stays out of the page.
- Videos from your library are protected wherever they appear, including pages built with Elementor, Beaver Builder, Divi and WPBakery.
- Place a video with the Video, Playlist or My Videos block, or with a shortcode.

### Built for courses

- **Watch-to-complete for Learnomy.** A lesson can require a percentage of its video to be watched before Complete unlocks. Only time spent watching counts, so dragging to the end does not unlock it.
- **Free-preview lessons.** Guests can watch lessons that your LMS integration opens to them.
- **Works alongside other LMS plugins.** Use the `mediashield_milestone_reached` action to connect LearnDash, LifterLMS, Tutor LMS and Sensei completion.
- **Milestones and tags.** Track 25, 50, 75 and 100 percent completion and tag members when they reach them, for LMS and CRM use.
- **My Videos.** Members see their own watch history and can resume where they stopped.

![A protected lesson player](docs/website/images/protected-lesson-player.webp)

### Know what happens

- A dashboard with views, sessions, completion rates, active viewers and top videos.
- Per-user drill-down on the Viewers screen, with the option to end a member's active sessions.
- Analytics retention you control. The default keeps everything.

### Player and admin

- One MediaShield control bar, speed control, keyboard shortcuts, resume, sticky player, end screen call to action and a brand color.
- Per-video overrides for player settings.
- A four-step setup wizard and a Videos list with thumbnails, filters, bulk actions and tags.

### Privacy

- Built-in personal data exporter and eraser for the WordPress privacy tools.
- Erasure anonymizes watch sessions and keeps aggregate totals.

## Free and Pro

| | Free | Pro |
|---|:---:|:---:|
| Watermark with name, email and optional IP | Yes | Yes |
| Seven watermark fields (adds user ID, timestamp, site name, custom text) | | Yes |
| Download deterrents, stream limits, login, role and domain rules | Yes | Yes |
| YouTube, Vimeo, Bunny Stream, Wistia and self-hosted playback | Yes | Yes |
| Browse and bulk import from Bunny, YouTube, Vimeo and Wistia | | Yes |
| Upload to Bunny, YouTube, Vimeo and Wistia from WordPress | | Yes |
| Dashboard, per-video stats, per-user history | Yes | Yes |
| Milestone tracking and member tags | Yes | Yes |
| Watch-to-complete for Learnomy lessons | Yes | Yes |
| Link videos to LearnDash, LifterLMS and Tutor LMS lessons, with auto-complete | | Yes |
| Playback heatmaps and realtime viewers | | Yes |
| Suspicious activity alerts | | Yes |
| Milestone actions: tag, email, webhook | | Yes |
| CSV and PDF export, weekly digest email | | Yes |

## Requirements

- WordPress 6.5 or higher
- PHP 8.1 or higher

## Install

1. Upload the `mediashield` folder to `/wp-content/plugins/`.
2. Activate MediaShield from the Plugins menu.
3. Follow the setup wizard.
4. Add your first video under MediaShield, Videos.
5. Optional: install and activate MediaShield Pro, matching the free plugin's version.

## Links

- Free download: [wbcomdesigns.com/downloads/mediashield](https://wbcomdesigns.com/downloads/mediashield/)
- MediaShield Pro: [wbcomdesigns.com/downloads/mediashield-pro](https://wbcomdesigns.com/downloads/mediashield-pro/)
- Docs: [docs.wbcomdesigns.com/wordpress-family/mediashield](https://docs.wbcomdesigns.com/wordpress-family/mediashield/)
- Release notes: [wbcomdesigns.com/release-notes/mediashield](https://wbcomdesigns.com/release-notes/mediashield/)
- Support: [wbcomdesigns.com/support](https://wbcomdesigns.com/support/)
- Bug reports and feature requests: [GitHub issues](https://github.com/vapvarun/mediashield/issues)

## For developers

- **REST API.** 23 routes under `mediashield/v1` for tags, sessions, playlists, uploads, streaming, settings and analytics. See [REST API](docs/website/developer-guide/03-rest-api.md).
- **Hooks.** 15 actions and 29 filters. See [Hooks and filters](docs/website/developer-guide/02-hooks-and-filters.md).
- **More.** [Overview](docs/website/developer-guide/01-overview.md), [extension architecture](docs/website/developer-guide/05-extension-architecture.md), [background jobs and WP-CLI](docs/website/developer-guide/07-background-jobs-and-wp-cli.md) and [JavaScript events](docs/website/developer-guide/08-javascript-events-and-config.md).

```php
// Custom access logic.
add_filter( 'mediashield_can_watch', function ( $allowed, $video_id, $user_id ) {
    return $allowed;
}, 10, 3 );

// Turn off automatic video detection on a page.
add_filter( 'mediashield_enable_output_buffer', function ( $enabled ) {
    return is_checkout() ? false : $enabled;
} );

// React when a member reaches a milestone.
add_action( 'mediashield_milestone_reached', function ( $user_id, $video_id, $pct, $session_id ) {
    // Connect your LMS or CRM.
}, 10, 4 );
```

Local setup:

```bash
composer install   # PHP dev dependencies
npm install        # admin app dependencies
composer check     # lint, WordPress Coding Standards, PHPStan
npm run build      # production bundle to build/
npm run start      # dev watch mode
```

See [DEVELOPING.md](DEVELOPING.md) for the full workflow.

## License

GPL v2 or later. See https://www.gnu.org/licenses/gpl-2.0.html.
