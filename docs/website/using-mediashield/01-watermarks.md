# Watermarks

The watermark is the core forensic tool in MediaShield. It renders the viewer's identity as a text overlay on top of the video while it plays.

![A protected video playing inside a Learnomy lesson, marked Protected by MediaShield](../images/protected-lesson-player.webp)

## Why use it

If a recording of your video turns up online, the name on screen points to the account it came from. Knowing viewers can be identified also discourages casual sharing. It identifies a leaker. It does not stop a determined copier.

## What the watermark shows

In the free plugin, the watermark displays:
- The viewer's WordPress display name
- The viewer's email address, only if you turn on **Email address** (off on a new install; a site updated from before 1.4.4 keeps showing it until you turn it off)
- The viewer's IP address, only if you turn on **Show the viewer's IP address** (off by default)

Details worth knowing:

- **The IP address is opt-in.** An IP address is personal data under privacy laws such as the GDPR, and each viewer sees their own on screen, so MediaShield leaves it out unless you choose to show it. Turn it on only if your privacy policy says you show it. The IP is still recorded against the watch session either way.
- **On narrow players the IP is dropped.** When the player is under 640 px wide - phones, and small columns on desktop - an IP you turned on is left out so the text stays readable.
- **Guests are labelled "Guest".** If you have turned Require Login off, an anonymous viewer's watermark reads "Guest", plus their IP when you show IPs. Only a logged-in viewer can be named.

MediaShield Pro extends the watermark to 7 configurable fields: display name, email, IP address, user ID, timestamp, site name, and custom text. A new Pro install starts with the display name only; Email and IP Address are boxes you tick, with the same privacy note. A site that saved its fields keeps them. With Pro, these fields sit inside the one Watermark card under "Show on the video", with no separate "Watermark fields" card. Custom text is a multi-line box; its help reads "Shown after the viewer's details."

## How to configure the watermark

Go to **MediaShield > Settings > Watermark**:

**Opacity** - How visible the overlay is, on a 0 to 1 scale (not a percentage). Default 0.5. Around 0.3 to 0.5 is visible without being distracting during normal viewing.

**Color** - The watermark text color, default white. Choose a color that is readable against your typical video content. If your videos tend to be dark, white works well. If they tend to be light, a dark color is better.

**Move the watermark every (seconds)** - How many seconds the watermark stays in one position, in whole seconds from 1 up. Default is 30. A decimal such as 1.5 is not saved, and the screen says so. Shorter intervals (10-15 seconds) make the watermark harder to crop out of a recording because it covers more of the frame over time.

**Keep the watermark at the edges** - Off by default. When on, the watermark moves between the corners only, off the centre of the video, which suits lessons where the centre of the frame matters. On a short player, such as a phone, a long watermark can still reach towards the middle.

## How the watermark works technically

The watermark is a canvas element rendered on top of the video player container. It:

- Cycles through five positions - the four corners and the center - at the interval you set, or the four corners only with Keep the watermark at the edges on
- Sits clear of the player's badge, its control bar and the round play button shown while paused, and of the title bar and controls YouTube, Vimeo and Wistia draw inside their own players, and wraps onto more lines when it is wider than the player
- Redraws when the player is resized, and stays visible in fullscreen
- Watches its own element, and reacts if the page tries to remove or hide it

The watermark is entirely client-side. No video re-encoding is required. It does not modify the source video file.

## The watermark and protection levels

The watermark renders on videos at **Standard** or **Strict** protection level only. It does not appear at None or Basic, because those levels never start a watch session, and the watermark is drawn once the session hands the player the viewer's details.

To see the watermark:
- Settings > General > Default Protection level set to Standard or higher, OR
- The individual video's Protection level set to Standard or higher

## What viewers see

Viewers see their display name as text over the video (and their email and IP address if you turned them on), moving to a new position at the interval you set under **Move the watermark every (seconds)**. Guests see "Guest".

## Honest limits

The watermark does not prevent screen recording. Any viewer can record their screen. The watermark makes that recording traceable - not impossible to make.

The watermark can be cropped if a viewer is determined to remove it. Because it moves position every N seconds and covers different areas of the frame, a crop that removes every trace also removes a lot of the video. Most casual leakers don't bother.

If somebody removes the canvas element in browser developer tools, or hides it with CSS, MediaShield notices: it pauses any self-hosted video and hides platform iframes on the page. Playback stops rather than continuing unmarked.

The IP shown in the overlay is the address your web server reports for the request. Behind a reverse proxy or CDN that can be the proxy's own address unless your host forwards the real one. Developers can adjust which headers are trusted for the session record with the `mediashield_trusted_ip_headers` filter.

For the wider picture of what protection can and cannot do, see "What MediaShield does not promise" in the [Introduction](../getting-started/01-introduction.md).

## Revoking access when you catch a leak

If you identify a leak from watermark forensics, go to **MediaShield > Viewers**, click **Stop playback** on that member's row and confirm. It is also an administrator REST call:

```
POST /wp-json/mediashield/v1/session/revoke-user
{ "user_id": 42 }
```

It ends every active watch session for that account: they stop counting toward the stream limit, the player stops recording their progress, and `mediashield_user_access_revoked` fires. A video playing on their screen pauses within about 30 seconds (at the player's next check-in) with a short note, and a protected file stops streaming. Reloading the page starts a new viewing if they still have access. Use the action to log the event. To stop them watching, change what they are allowed to watch - remove the role the video requires, or deactivate the account - then take any further action outside MediaShield.
