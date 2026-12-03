# Video Hosts

**Free + Pro.** Free plays videos from every host listed here. Connecting a host account to browse, import and upload is Pro.

MediaShield does not host your videos by default. You keep the host you already use, and MediaShield wraps the player in its protection layer. You can also store files on your own server.

## Why use it

You keep the host you already pay for and its delivery, and still get MediaShield's protected player, access rules and watch data.

## Before you start

- Open the video's own page on the host, not your account dashboard, to copy its address.
- Decide how much protection you need. The host decides what happens inside its own player.

## Add a video from a host

1. Go to **MediaShield > Videos > Add New Video**.
2. Paste the address into **Video URL**.
3. Look at **Detected Platform** under the field. It must name your host.
4. Add a title and click **Publish**.

## What each host gives you

| Host | Address to paste | Speed selector and volume keys | Source hiding | Notes |
|------|------------------|-------------------------------|---------------|-------|
| YouTube | A watch or share link | Host player's own | No | Plays in the YouTube iframe. The address carries the video ID. |
| Vimeo | `https://vimeo.com/...` | Host player's own | No | Same as YouTube. |
| Wistia | Your Wistia embed address | Host player's own | No | Same as YouTube. |
| Bunny Stream | The video's embed address, or its address from the Bunny video page | Yes | No | See below. |
| Self-hosted | A direct `.mp4`, `.webm`, `.mov` or `.m4v` address, or an uploaded file | Yes | Yes | Served through a permission-checked address. |
| HLS stream | A direct `.m3u8` address | Yes | n/a | Plays in every browser. DASH is not supported. |

"Source hiding" is the Hide Video Source URL setting. It works for self-hosted video only, because embeds from other hosts must carry their own video ID to play.

## Bunny Stream

- Paste the video's embed address (`iframe.mediadelivery.net/embed/...`) for the most reliable result.
- A Bunny **collection** address is a folder of videos, not a video. MediaShield tells you and does not save it.
- A Bunny dashboard address cannot be read. Open the video in Bunny and copy the video's own address, or its embed address.
- A Bunny stream file from a library your site is not connected to is saved as a direct stream. That plays only when token authentication is off for that library.
- To repair videos saved earlier from a wrong Bunny address, run `wp mediashield repair bunny-urls --dry-run` first, then `--execute`.

## What the host controls

- **Encryption and DRM.** MediaShield controls who can start playback. It does not encrypt your videos. Use your video host's own DRM, such as Bunny Stream's.
- **Quality and bitrate.** MediaShield does not convert video. If the host offers several qualities, viewers get what the host's player offers.
- **Captions.** MediaShield cannot show captions from a file you supply. Use a host that provides captions in its own player.

## With MediaShield Pro

Pro connects your Bunny, YouTube, Vimeo and Wistia accounts so you can browse their libraries and bulk-import videos, and send uploads to a connected platform. See [Connect a Video Platform](https://wpmediashield.com/docs/pro/features/01-platform-connections/). Every integration, with its edition, is listed in [Integrations](18-integrations.md).

## What viewers see

Viewers see the video in the host's player, wrapped in MediaShield's protection, or in the MediaShield player for self-hosted and HLS video.

## Check it worked

Open the page that holds the video. It should play with the "Protected by MediaShield" badge if the badge setting is on.

## Next steps

- [Upload a Video File](11-upload-a-video-file.md)
- [Troubleshooting](../troubleshooting/01-common-problems.md)

## Manage a long list of videos

**MediaShield > Videos** lists 20 videos a page. For each video you see its thumbnail, platform, length, status (**Ready**, **Encoding** while a platform is still processing it, or **Failed**), protection level, and **Used in**: the pages, posts or lessons that show it, including Learnomy lessons that play it as a protected video (linked to the lesson editor).

- Narrow the list with the search box and the **Platform** and **Protection** filters.
- Tick videos (or **Select all on this page**), choose a bulk action and click **Apply**: **Set protection** to a level or to the site default, or **Move to Trash**. Open **Trash** to restore a video.
- Moving a video to the Trash removes it from your site only. The file on Bunny, YouTube, Vimeo or Wistia is never deleted.
- Restoring a video or playlist from the Trash brings it back with the status it had before (published, draft or private), so a published video plays again on every page straight away. Before 1.4.5 it came back as a draft and every embed of it said the video was unavailable.
- With Pro and a Bunny connection, **Import from Bunny** next to **Add New Video** opens the Bunny Library.

