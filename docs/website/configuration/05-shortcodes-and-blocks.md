# Shortcodes and Blocks

MediaShield provides three shortcodes and three Gutenberg blocks for embedding video content. Each shortcode has a matching block.

## Why use it

You place a protected video, a playlist or a member's own progress list on any page or post, in the block editor or with a shortcode, and the protection comes with it.

## Shortcodes

### [mediashield] - Embed a single video

Renders a protected video player.

```
[mediashield id=42]
```

| Attribute | Required | Description |
|-----------|----------|-------------|
| `id` | Yes | The ID number of the video from your MediaShield video library |

`id` is the only attribute. Find the video ID in the URL when editing the video (`post=42`), or use the copy-shortcode button in the Videos list.

If the ID is missing, invalid, the video is unpublished, or the video has no source URL yet, visitors see nothing at all and no player assets are loaded. Anyone who can edit posts sees a one-line message naming which of those it was, so a blank space in a page is never a mystery for the site owner.

### [mediashield_playlist] - Embed a playlist

Renders a protected playlist player: the current video, plus a sidebar list of the queue.

```
[mediashield_playlist id=15]
```

| Attribute | Required | Description |
|-----------|----------|-------------|
| `id` | Yes | The ID number of the playlist from your MediaShield library |

Access control, session tracking, milestones, the watermark and Strict's hidden file address all apply per video as the queue advances, using each video's own protection level.

### [mediashield_my_videos] - User's watched videos

Renders a grid of every video the current logged-in user has watched, with completion progress bars.

```
[mediashield_my_videos]
```

One optional attribute, `browse_url`: where a member with no videos yet can find some, shown as a **Browse videos** button (the block has the same setting, **Browse videos link**). Without it the empty list has no button. Visitors who are not logged in see "Please log in to see your video history." with a **Log in** button. Use this on a member dashboard or course completion page.

```
[mediashield_my_videos browse_url="https://example.com/courses/"]
```

Only videos at Standard or Strict protection appear here, because those are the levels that record watch sessions.

## Gutenberg Blocks

All three blocks are available in the block inserter by searching for "MediaShield".

### MediaShield Video block

Embeds a single protected video. Paste a video link into the block, or click **Choose from library**. The library picker lists only published videos that can play (never a draft or a video with "No source"), searches as you type and shows 20 videos at a time with **Show more**; each row shows the poster, the title, and the platform, length and protection, for example "YouTube · 12:04 · Site default (Standard)".

- **A link already in your library.** The block says "This link is already in your library" with the video's title, platform, length and protection, and offers **Use this video** first. Choose **Add as a new video** only when you really want a second copy, for example to give it different protection. A YouTube link matches however it is written (`youtu.be/...`, `watch?v=...`, with or without a start time).
- **A new link.** The video is added to your library and placed in the block.
- **A link that is not a video.** The block says so and adds nothing.

Once a video is chosen, the block shows its poster, title, platform and length. The block sidebar shows the same, the video's protection level with a **Change on the video** link, and the other pages that show the video. Protection is set once, on the video, so every page that shows it is protected the same way. **Pick a different video** and **Remove video** are at the bottom of the sidebar.

Frontend output includes the player, watermark, session tracking, and the login overlay when required.

### MediaShield Playlist block

Embeds a playlist. The block opens a playlist picker. Playback options (autoplay, countdown, loop, shuffle) are stored on the playlist itself - see [Playlists](../using-mediashield/03-playlists.md).

### MediaShield My Videos block

Displays the current logged-in user's watched video history with completion progress. No configuration options. Use it anywhere you want to show a viewer their watch history. Titles link to the page an integration supplies through the `mediashield_video_watch_url` filter, for example a Learnomy lesson, and are plain text otherwise. See [Show Members Their Progress with My Videos](../using-mediashield/20-my-videos-block.md).

## A retired Pro shortcode

MediaShield Pro has a retired shortcode, `[mediashield_upload]`,.

The shortcode is still registered so it does not print as literal text on pages that still contain it. It now shows visitors nothing, and shows editors a note explaining the retirement. Remove it from your content when convenient. Uploading is done from **Videos > Add New** in the admin.

## Using shortcodes in page builders

See also [Integrations](../using-mediashield/18-integrations.md).

MediaShield has no Elementor or Divi widget of its own. It works inside any builder that supports shortcodes or a raw HTML widget. Place `[mediashield id=X]` in a text or shortcode widget.

For builders that render video via JavaScript after the page loads (which can run after MediaShield's output buffer has already finished), use the block or shortcode rather than pasting a raw video URL. That guarantees the protection wrapper is applied.

## Automatic detection of embeds

Besides shortcodes and blocks, MediaShield scans page output for video embeds: `<video>` elements, YouTube and YouTube-nocookie iframes, Vimeo iframes, Bunny Stream iframes, and Wistia inline embeds.

Two rules govern what it does with them:

- **Only videos in your MediaShield library are wrapped.** An embed MediaShield does not recognise is left exactly as your theme or another plugin emitted it. Wrapping a video you do not own would burn a viewer's watermark onto somebody else's embed.
- **Auto-wrapped players use the video's own protection level**, falling back to the site-wide default when it has none - the same answer the shortcode and block give.
- **The scan only runs on pages whose content contains an embed.** MediaShield checks the page's own content first and skips the scan entirely when there is nothing to find, which keeps it off pages with no video. The trade-off is that a video printed by your theme or page builder, rather than saved in the page content, is not detected - use the block or shortcode for those, or have a developer switch the `mediashield_force_output_buffer` filter on.

To exclude a specific embed from the scan, add `data-ms-skip` or the class `ms-skip` to it.

### Embeds outside their own page

A post's content also appears in other places: the blog home page, category and tag archives, search results, the RSS feed, excerpts and the REST API. Since 1.4.5, when a library video is placed as a raw embed and the viewer may not watch it, MediaShield replaces the embed in those places with "This video is for members." and a **Watch it on the site** link to the post, so the playable video never reaches someone who would be refused on the post itself. Viewers who may watch it, and embeds that are not library videos, are left as they are. When the **Protect videos** switch in Settings is off, nothing is replaced.

On the post's own page the gated player shows its usual login or access message. If your site turns the output buffer off (the `mediashield_enable_output_buffer` filter, common on block-only sites), the embed is withheld on the post's own page too, without the link back to the same page.

## Asset loading

MediaShield's CSS and JavaScript are registered on every frontend page but only loaded when there is something to play. They are enqueued when:

1. A MediaShield shortcode renders output
2. A MediaShield block renders output
3. The page's content contains a video embed, which is what starts the output-buffer scan

Deciding before the page is built means MediaShield only ever replaces an embed on a page where it can also load the code to play it.

Note the third case is deliberately broad: the scan enqueues on any page carrying a video or iframe element, including iframes that have nothing to do with MediaShield. Pages with no video and no iframe at all load nothing. Developers who want tighter control can use the `mediashield_enable_output_buffer` and `mediashield_enqueue_frontend` filters.
