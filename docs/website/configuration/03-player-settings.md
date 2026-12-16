# Player Settings

The Player Controls section of **MediaShield > Settings** tunes how the video player behaves for viewers. Each control is a global default that you can override per video on the video edit screen.

## Player Controls settings

**Speed control** - Adds a 0.5x-2x playback speed selector to the player. On by default. Useful for course, training, or lecture content where students commonly adjust playback speed. Applies to self-hosted videos, and to Bunny Stream videos when Pro direct playback is on. YouTube, Vimeo and Wistia embeds, and Bunny's own embedded player, use their own speed control.

**Keyboard shortcuts** - On by default. When the player has focus: Space to play/pause, left/right arrows to seek 5 seconds, up/down for volume, M to mute, F for fullscreen. Play, pause, seek, and fullscreen work on every platform; volume and mute only apply to self-hosted videos and to Bunny videos played through Pro direct playback, since platform iframes own their audio. Turn the whole thing off if your audience is non-technical and you're concerned about accidental key presses.

**Resume playback** - Remembers where each viewer stopped and offers to resume the next time they open the same video. On by default. The offer is a small "Resume from 2:00 · Start over" chip just above the player's controls. Pressing Play (the big Play button, the poster, the Space key or the platform's own play button) continues from the saved place; **Start over** plays from the beginning. The chip stays until the viewer picks one of them. The place is shown as soon as the page loads, before anything plays; the playback session itself (tracking, watermark, the stream count) starts only when the viewer presses Play. It appears only when the viewer stopped between 10 seconds in and 95% of the video, so someone who finished, or stopped in the first seconds, simply starts from the top. The place is exactly where the viewer stopped, as on YouTube or Netflix: someone who watched to 8:00, went back to 3:00 and left is offered 3:00, not 8:00. Opening the page without pressing play does not lose it. This is the single most impactful control for course content - students rarely finish a long lesson in one sitting. It relies on watch sessions, so it does nothing for videos set to None, or Basic without a watch rule. Since 1.4.5 a Basic video that has a watch rule (a lesson's "watch X% to complete") offers Resume too, because MediaShield already measures that video.

**Sticky player** - When a viewer scrolls past the video while it is playing, the player shrinks into a corner overlay so they can keep watching while reading content below. Off by default. Well suited for long-form tutorial pages and webinar replays. Avoid on pages with multiple players or very short videos, where the floating overlay may feel intrusive.

**End screen** - When the video ends, MediaShield shows a short call-to-action overlay with a message and a clickable button. Off by default. Use it to point viewers to the next lesson, an upsell, or a related video.

**End screen message** - The call-to-action text. Used as the global fallback when a video doesn't set its own.

**End screen button URL** - The destination for the call-to-action button. Leave blank to disable the button.

**Prevent skipping ahead** - Stops viewers seeking past the furthest point they have already watched, including with the keyboard. Rewinding is still allowed. Off by default. Use it for compliance and certified training. It also has a per-video On/Off override.

**Brand color** - The accent colour used for the player's buttons, focus outlines and the current playlist item. Leave it unset to follow your theme's colour. A live preview next to the field shows the result before you save. Since 1.4.5 the text on a button in your colour is black or white, whichever reads better on it, so a light colour such as orange never gets white text. With no brand color set, buttons take their fill and text from your theme's button colours, so they stay readable in your theme's dark mode too.

## Per-video overrides

Speed control, Keyboard shortcuts, Resume playback, Sticky player, End screen and Prevent skipping ahead each have a selector on every video, in the "4. Player" box in the main column of the video edit screen. Its first option reads "Site setting (On)" or "Site setting (Off)", showing the current value from Settings > Player. The per-video value wins over the site setting. This lets you keep speed control off site-wide and enable it for one specific course, for example. End screen text and URL can be overridden there too.

Four more options exist only per video, with no global equivalent: **Autoplay**, **Loop**, **Start muted**, and **Show player controls**. Like speed control, they apply to self-hosted videos and to Bunny videos played through Pro direct playback; platform embeds use their own controls.

## Summary table

| Setting | Default | Notes |
|---------|---------|-------|
| Speed control | On | Self-hosted, and Bunny with Pro direct playback |
| Keyboard shortcuts | On | Volume and mute: self-hosted, and Bunny with Pro direct playback |
| Resume playback | On | Needs Standard or Strict protection to have a session to resume from |
| Sticky player | Off | Best for long-form content |
| End screen | Off | Configure message and URL to enable |
| End screen message | Empty | Global fallback |
| End screen button URL | Empty | Global fallback |
| Brand color | Unset | Follows the theme when unset |
| Prevent skipping ahead | Off | Blocks seeking past the furthest point watched; rewinding stays allowed |
