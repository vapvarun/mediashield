# Protection Settings

The Protection section of **MediaShield > Settings** governs the technical layer that runs in the browser while a video is playing.

![The Protection section of MediaShield Settings with the four protection levels and the right-click and save-shortcut switches](../images/settings-protection.webp)

## Protection levels

Settings, the video edit screen, the setup wizard, the Videos list and the block use the same four levels in the same words. Each level includes the one above it:

| Level | What the viewer gets |
|-------|-------------|
| None | The video plays as the platform shows it. When **Block right-click on every video** is on (the default), the screen adds "Right-click is still blocked, because Block right-click is on for every video in Settings." Player features (speed, resume, sticky, end screen) still work. |
| Basic | Right-click and download blocked. No watermark, and no tracked playback or milestones, because no watch session is started (except to measure a lesson's "Watch X% to complete", below). |
| Standard | Basic, plus a watermark with the viewer's name and tracked playback (milestones, resume, analytics, the stream limit). |
| Strict | Standard, plus the file address kept out of the page, and the video paused when developer tools open. The summary reads "Everything in Standard, plus the video file's address is kept out of the page, and the video pauses when a viewer opens the browser's developer tools." |

Login is not part of a level. **Require login** is one site setting, under **Settings > Who can watch**, and applies at every level, None included.

Basic protects the player but records nothing. If you want analytics for a video, use Standard or Strict.

**YouTube, Vimeo and Wistia videos.** These platforms serve the video from their own sites, so there is no file address for MediaShield to hide. At Standard and Strict MediaShield covers the platform's own links instead: the title and share buttons, the "Watch on YouTube" and Vimeo logos, Vimeo's like, watch later and share buttons, the related videos shown on pause and the end screen. Clicking them plays or pauses the video. YouTube videos also load from YouTube's privacy-enhanced domain, with annotations off and related videos limited to the same channel. Someone determined can still find the video on the platform; for files only your members can reach, upload them or use Bunny Stream.

**A lesson's watch rule works at every level.** When a lesson asks the member to watch a share of the video ("Watch 70% to complete", set on the lesson or by **Lesson Completion** in Settings), MediaShield measures how much a logged-in member watches even at None or Basic, so Complete unlocks when they reach it. Nothing else is added at those levels: no watermark, no stream limit and no developer-tools detection. The site-wide **Lesson Completion** percentage is measured only on lesson screens: LearnDash lessons and topics (with Pro), or a Learnomy lesson that sets its own percentage. The same video in a blog post or on a landing page records nothing. Without a watch rule, None and Basic record nothing, as before. Guests are never measured. At None and Basic the video starts playing at once; the measuring starts alongside it and never holds the video.

Pick the site's level on the Protection card. A video can set its own on its edit screen.

### Sites updated from 1.4.3 or earlier

Before 1.4.4, **Hide Video Source URL**, **Detect Developer Tools** and **Pause Video When Detected** were site-wide switches that applied at every protected level. They now belong to Strict.

An update changes nothing for your members: on a site that ran 1.4.3 or earlier, the switches that were on keep working for every protected video, whether you ever changed them or not. The Protection card names them, with a **Use the levels** button. Picking a level (or pressing that button) moves the site onto the levels, and from then on Standard videos no longer hide a pasted file's address or watch for developer tools; Strict videos do. A new install starts on the levels.

## Protection controls

**Block right-click on every video** - Basic, Standard and Strict always block the browser's context menu over the player. On by default, so a video set to None blocks it too; turn it off to leave None videos untouched.

**Block the save shortcut (Ctrl+S / Cmd+S)** - Intercepts the save shortcut when the keypress happens inside a protected player. Off by default. This is the only shortcut it blocks; it does not intercept View Source, print, or developer-tools shortcuts, because browsers do not let a page do that reliably.

**File address (Strict)** - Self-hosted video only. MediaShield stops printing the file's own address in the page and points the player at `/wp-json/mediashield/v1/stream/<id>` instead. That endpoint runs the same access check as the player on every request, including every seek, so a URL copied out of the page is useless to somebody without access. The URL carries a signed token naming the viewer, because a `<video>` element cannot send an authentication header.

Videos you upload to MediaShield, and files it moved into its protected folder, always play through that signed address, at every level. A file you pasted from elsewhere in your Media Library plays through it on Strict.

It does nothing for YouTube, Vimeo, Wistia, or Bunny embeds. Those play in the provider's iframe, whose address has to contain the provider's video ID for playback to work at all.

**Developer tools (Strict)** - Detects when a viewer opens browser developer tools while watching a Strict video, using a debugger-timing check, which browser zoom does not affect, and pauses the video with an overlay until they close.

**Developer tools title (Strict)** and **Developer tools message (Strict)**, under **Settings > Messages** - The heading and body of that overlay. Defaults: "Developer Tools Detected" and "Please close developer tools to continue watching this video."

## What detection does and does not do

A detection sends a beacon to `POST /mediashield/v1/protection/devtools-event`, which fires the `mediashield_devtools_detected` action. Free does not store it anywhere: hook the action if you want your own logging. Pro records each detection as a suspicious-activity entry. There is no devtools report in the free admin.

The beacon is rate limited to one event per user per hour per IP, so a viewer who opens and closes devtools repeatedly does not flood your log.

Detection is skipped on touch devices and on screens narrower than 1024 px, to avoid false positives from on-screen keyboards and orientation changes.

No combination of these settings blocks screen recording. A viewer can always record the screen with a phone camera or a system screen recorder. The watermark makes any recording traceable - that is the correct deterrence model. See [Watermarks](../using-mediashield/01-watermarks.md) and "What MediaShield does not promise" in the [Introduction](../getting-started/01-introduction.md).

## Per-video overrides

Protection level and the player controls can be set per video on the video edit screen, and the per-video value wins over the global default.

This also holds for video embeds MediaShield finds in your page output and wraps automatically: they use the video's own protection level, falling back to the site-wide default when the video has none, the same as the `[mediashield id=X]` shortcode and the MediaShield Video block.
