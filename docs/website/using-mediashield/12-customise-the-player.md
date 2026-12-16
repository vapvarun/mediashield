# Customise the Player

**Included in Free.**

Set the player's behaviour for the whole site, then override single videos.

## Why use it

The player matches how your viewers learn: resume where they left off, a speed selector, a sticky mini view, an end screen that points to the next step, and wording in your own voice.

## Before you start

- Several controls apply only to self-hosted videos and to Bunny videos played through Pro direct playback. YouTube, Vimeo, Wistia and Bunny's own embedded player use their own controls.
- Settings take effect when the page is built, so clear any page cache after changing them.

## Change the site-wide behaviour

1. Go to **MediaShield > Settings > Player Controls**.
2. Turn on the controls you want: Speed control, Keyboard shortcuts, Resume playback, Prevent skipping ahead, Sticky player, End screen.
3. If you turn on End screen, fill **End screen message** and **End screen button URL**.
4. Pick a **Brand color** with the colour picker. Choose **Use the theme color** to go back to your theme.

Every option and default is in [Player Settings](../configuration/03-player-settings.md).

## Change one video

1. Open the video.
2. In the **4. Player** box, choose On or Off under **Feature overrides**. "Site setting (On)" or "Site setting (Off)" follows Settings > Player and shows its current value.
3. Set **Autoplay**, **Loop**, **Start muted** and **Show player controls** as needed. These exist only per video.
4. Click **Update**.

## Change the words viewers read

Under **Settings > Login and Access Messages** edit the login message, login button and access denied text. Every other player word (resume prompt, Skip Ad, Replay and so on) is translated through WordPress language files. MediaShield ships a translation template only, so your language needs a language pack or your own `.po` file.

## Common recipes

| Goal | Do this |
|------|---------|
| Course lessons students cannot skip | Turn on Prevent skipping ahead. |
| Let students continue later | Keep Resume playback on. It needs Standard or Strict, or Basic when the video has a watch rule (since 1.4.5). |
| Point to the next lesson at the end | Turn on End screen, set the message and the next lesson URL for each video. |
| Keep reading while watching | Turn on Sticky player. |
| A background loop on a landing page | Per video: Autoplay, Loop, Start muted on, Show player controls off, protection level None. |

## What is not available

MediaShield cannot add a captions file to a video yet and has no chapters. Picture-in-picture is switched off on purpose: a floating window shows the video without its watermark.

## What viewers see

Self-hosted videos, and Bunny videos played through Pro direct playback, show one MediaShield control bar: play and pause, a scrubber, the time, mute, the speed menu when Speed control is on, and one fullscreen button. A round play button sits in the middle while the video is paused. The bar fades while the video plays and comes back when the viewer moves the pointer, taps or uses the keyboard. Captions and a quality menu appear in the bar only when the video carries captions or more than one quality. The browser's own controls and its picture-in-picture menu are never shown.

Controls the host's own player provides (YouTube, Vimeo, Wistia, and Bunny's own player) are the host's. On those, MediaShield adds its own fullscreen button so fullscreen keeps the watermark. Since 1.4.5 it sits where it covers none of the host's controls: on Bunny it lies exactly over Bunny's own fullscreen icon, and on Vimeo and Wistia it sits above their control bars, on desktop and phones.

## Check it worked

Open the page logged in and use the control. The fullscreen button and the controls you enabled should be visible.

## Next steps

- [Playlists](03-playlists.md)
- [Video ads](13-video-ads.md)
