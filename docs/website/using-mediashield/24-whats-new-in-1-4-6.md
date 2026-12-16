# What's New in 1.4.6

**Free + Pro** - MediaShield 1.4.6 and MediaShield Pro 1.4.6 are released together. Install both updates. Pro 1.4.6 needs MediaShield 1.4.6.

A player that fits phones and themes, a sharper watermark, cleaner admin screens and video ads that play in the break you chose.

## For everyone

- **A player that fits phones.** Held sideways, the player stays inside the visible screen with its controls in reach, and fullscreen uses the visible area. On iPhone, where a browser cannot put a single element in fullscreen, the player fills the window instead. See [Customise the Player](12-customise-the-player.md).
- **Fullscreen fills the screen for YouTube.** Some themes, Reign among them, size YouTube frames themselves; the video no longer sits in a strip at the top of the screen in fullscreen.
- **A sharp watermark.** The watermark is drawn for the screen's pixel density, so it no longer blurs on phones and high-density laptops, and a long watermark text wraps inside the player. See [Watermarks](01-watermarks.md).
- **Login and no-access messages fit a phone,** down to a 320px screen, and the **Log in** button always stays visible. The line under the login message now reads "Already a member? Log in to continue." on every video. See [Access Control](../configuration/04-access-control.md).
- **No black strip under the player** on themes that add paragraphs after shortcodes.
- **The mini player** keeps its close button above the player and a slim control bar on phones, and the **Resume** chip no longer covers an embed's own controls.
- **Video ads play in their break.** With WB Ad Manager Pro 3.2.1 or later, an ad plays only in the break its **Plays in** setting allows. Settings also has a site-wide **Post-roll** switch. See [Video Ads](13-video-ads.md).
- **Videos Trash.** A trashed video shows **In Trash**, and the Trash view can delete videos permanently, one at a time or in bulk. Deleting a video also removes the poster MediaShield made for it, unless something else still uses it. **Preview** plays a self-hosted file link again. See [Admin Screens](../configuration/07-admin-screens.md).
- **Playlists** lists drafts, pending and private playlists with a status badge, like Videos.
- **Protection settings fold away** while **Protect videos** is off. See [Protection Settings](../configuration/02-protection-settings.md).
- **One milestone badge.** Dashboard and Milestones show the same badge, and a deleted member shows as "Deleted member" on every analytics screen. See [Analytics and Milestones](02-analytics-and-milestones.md).
- **The video edit screen** shows the Player box in the main column, and each override shows the site value it replaces. See [Video Edit Screen](../configuration/06-video-edit-screen.md).
- **The setup wizard** keeps its place while you upload a video in another tab.
- **Plain wording** and sentence case on every label, and notices size to their message.

## For developers

- Paged analytics and tag routes accept only a page of 1 or more and a page size from 1 to 100.
- Player markup is printed in one block, so `wpautop` running after shortcodes cannot split it.

## MediaShield Pro

- **Milestone Actions at any percentage.** Type a custom percentage beside 25, 50, 75 and 100, and an action saved at that percentage fires. See Pro's Milestone Actions guide.
- **A Bunny card that explains missing webhook calls.** It says when a call reached the site but was refused, and why, and when new uploads are waiting on Bunny's first webhook call. It also explains how to show one fullscreen icon on phones. See Pro's Connect a Video Platform guide.
- **Settings in one place.** Default video ads sit in Settings, and connecting a platform starts from choice cards.
- **Watermark fields on first activation** keep the Email and IP choices made in the free plugin.
- The heatmap counts **Times watched**, and finished uploads read **Uploaded**.
