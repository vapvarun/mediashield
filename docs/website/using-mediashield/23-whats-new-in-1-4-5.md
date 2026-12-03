# What's New in 1.4.5

**Free + Pro** - MediaShield 1.4.5 and MediaShield Pro 1.4.5 are released together. Install both updates. Pro 1.4.5 needs MediaShield 1.4.5.

Watch progress per lesson, protection that covers every lesson on a file, safer gated embeds and a player that stays readable in dark mode.

## For everyone

- **Each lesson keeps its own watch progress.** When the same video plays on two Learnomy lessons, watching it on one lesson completes that lesson only. My Videos and Analytics still count the video as a whole, and progress recorded before the update is kept. See [Courses with Learnomy](15-courses-with-learnomy.md).
- **Protect a file once, for every lesson.** When Learnomy protects a lesson's video file, every lesson that plays the same file switches to the protected video, and the file then moves into protected storage. This works with Learnomy 2.4.2 and with 2.4.1.
- **Gated embeds stay gated everywhere.** A library video placed as a raw embed was withheld only on its own post. Now a viewer who may not watch it sees "This video is for members." with a link to the post on the home page, archives, search results, the RSS feed and excerpts too. See [Shortcodes and Blocks](../configuration/05-shortcodes-and-blocks.md).
- **Restore from the Trash keeps the status.** A restored video or playlist comes back published (or private) as it was, instead of as a draft that every embed reported as unavailable.
- **Readable buttons in dark mode.** Player and My Videos buttons take their fill and text from your theme's button colours, and a Brand Color you choose gets black or white text, whichever reads better. See [Player Settings](../configuration/03-player-settings.md).
- **A fullscreen button that covers nothing.** On Bunny, Vimeo and Wistia the MediaShield fullscreen button no longer sits on top of the host's own controls. Bunny's picture-in-picture is off, because it showed the video without the watermark.
- **Stop playback stops the video.** On Viewers, Stop playback pauses the member's player within about 30 seconds with a short note, and a protected file stops streaming. Reloading the page starts a new viewing if they still have access. See [Limit Streams and Stop Sharing](09-limit-streams-and-stop-sharing.md).
- **Try again after a failed request.** If Analytics, Viewers, Milestones, Playlists, Tags or Settings cannot load, the message now has a **Try again** button, and the date range buttons work again without reloading the page. After **Stop playback**, the member's Viewers row stops showing "Watching now" straight away.
- **No more "(no title)".** A video added on Add New Video without a title takes the platform's own title, or the file name for an upload.
- **Resume at Basic.** A Basic-protection video with a watch rule now offers Resume at the last position.
- **The same Bunny video twice on one page** records progress from either player.

## For developers

- Every member and owner outcome is a WordPress ability (28 in the free plugin, 19 in Pro), running the same REST routes and permission checks as the screens. See the Abilities table in [REST API Reference](../developer-guide/03-rest-api.md).
- New filters `mediashield_progress_context_valid` and `mediashield_post_shows_video`, and the background job `ms_recheck_library_file`. See [Hooks and Filters](../developer-guide/02-hooks-and-filters.md) and [Background Jobs and WP-CLI](../developer-guide/07-background-jobs-and-wp-cli.md).
- The My Videos route is paged and reports its total in the `X-WP-Total` header.
- Asking for a video that does not exist answers "Video not found." instead of "not allowed".
- Deactivating or uninstalling clears every MediaShield background job.

## MediaShield Pro

- **One connection per platform.** Connecting a platform again updates its connection instead of adding a second one, duplicates left by earlier versions are merged on update, and the Connect list shows only platforms that are not connected yet. See Pro's Connect a Video Platform guide.
- **Per-lesson progress for LearnDash.** A LearnDash lesson or topic keeps its own watch progress when the same video plays on several lessons. See Pro's LMS Integration guide.
- **Rapid-seek alerts flag only real jumps,** checked at every progress report, and never a short clip watched to the end or a rewatch.
- **Realtime** pages through viewers and stays fast on sites with a long viewing history.
- **Bunny webhooks:** a late or replayed "failed" message no longer marks a finished video as failed.
