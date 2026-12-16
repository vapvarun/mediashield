# Video ads

**Free + Pro.** Everything on this page is in Free. Pro only adds a choice of which ads play on which video, described in [Video Ads (Pro)](https://wpmediashield.com/docs/pro/features/11-video-ads/).

MediaShield can play ad breaks inside the protected player. It does not supply ads. The ads come from video creatives you make in the WB Ad Manager plugin. Without that plugin and at least one video creative, no break plays and these settings have no effect.

## Why use it

If you sell sponsorship or show house promotions, ads can play inside the same protected player as the video, so they cannot be skipped past by scrolling and they are counted in your ad plugin's statistics. You decide how many breaks there are and whether viewers may skip.

## Before you start

- Install and activate WB Ad Manager and create at least one video ad creative.
- The video must play in the MediaShield player. A video in a platform's own embedded player (YouTube, or Bunny without Pro direct playback) cannot carry in-video ads.
- Mid-roll breaks need a known video length. Set **Duration** on the video, or let the player report it.

## Steps

1. Go to **MediaShield > Settings > Video ads**. Ads come from **Ad Manager > Ads**, the ones with the Video ad type.
2. Leave **Enable in-video ads** on. Turning it off stops all ads everywhere.
3. Choose **Pre-roll** to play one ad before the video.
4. Set **Mid-roll count**, 0 to 10. The help reads "Up to 10 ad breaks, spaced evenly across the middle 10-90% of the video".
5. Choose how viewers may leave an ad:
   - **Require full view** on: no Skip button, the ad must finish. Use it for compliance viewing.
   - **Require full view** off: set **Skip delay (seconds)**, from 0 to 60. 0 lets viewers skip at once. An ad that has its own skip delay in WB Ad Manager keeps it; an ad whose own delay is blank or 0 uses this setting, because WB Ad Manager saves a blank field as 0. To let viewers skip every ad at once, set this setting to 0.
6. Turn on **Post-roll** to play one ad after the video ends. It is off by default.
7. Leave **Show break markers** on to show ad positions on the seek bar.

## Settings and defaults

| Setting | Default | What it does |
|---------|---------|--------------|
| Enable in-video ads | On | Master switch. Off means no ads anywhere |
| Pre-roll | On | One ad before the video |
| Mid-roll count | 3 | Breaks spread across the middle of the video (0 to 10) |
| Post-roll | Off | Play one ad after the video ends |
| Require full view | Off | Viewer must watch each ad to the end. No Skip button |
| Skip delay (seconds) | 5 | Seconds before Skip appears (0 to 60). Used for every ad whose own skip delay is blank or 0. Ignored when Require full view is on |
| Show break markers | On | Marks on the seek bar for upcoming ad breaks |

## How many breaks you get

MediaShield plans one slot for the pre-roll, one for each mid-roll and one for the post-roll when it is on. If you have fewer creatives than slots, the remaining slots stay empty.

## Keep an ad to one kind of break

With WB Ad Manager Pro 3.2.1 or later, each video ad has **Plays in** (under **Allow skip after** on the ad's edit screen): **Any ad break**, **Pre-roll only** or **Mid-roll only**. A pre-roll slot takes an ad set to Pre-roll only first, then one set to Any ad break; mid-roll slots work the same way. A break no ad may fill is skipped, and the other breaks stay where they are. With an older WB Ad Manager Pro, every ad can play in any break.

## What viewers see

"Advertisement", an "Ad - Ns" countdown and a Skip Ad button (or "Skip in Ns") on the player. Ads count through WB Ad Manager's own tracking.

## Add an end screen after the video

The end screen is separate from ads. It shows a message and a button when the video finishes, for example to point to the next lesson. It plays after the last ad break and the video, not instead of them.

1. Go to **MediaShield > Settings > Player Controls** and turn on **End screen**.
2. Fill **End screen message** and **End screen button URL**. Leave the URL empty to hide the button.
3. To use different wording on one video, open the video and fill **End screen Text** and **End screen URL** in its "4. Player" box. Blank fields use the site-wide ones.

It works in the MediaShield player, so like ads it needs a self-hosted video or Bunny with Pro direct playback. More controls are in [Customise the Player](12-customise-the-player.md).

## Per-video overrides

Pro adds a "5. Video ads" box on the video edit screen, so one video can use its own ads, no ads, or its own break pattern. A video's "Use site default ads" follows the site settings above, and the box summary shows the site-wide pre-roll, mid-roll count and post-roll. See [Video Ads (Pro)](https://wpmediashield.com/docs/pro/features/11-video-ads/).

## Check it worked

Watch a video as a member. A pre-roll should play before the video, and markers should appear on the seek bar.

## Next steps

- [Customise the Player](12-customise-the-player.md)
- [Settings Overview](../configuration/01-settings-overview.md)
- [Integrations](18-integrations.md)

If no ads appear, see [Troubleshooting](../troubleshooting/01-common-problems.md).
