# What's New in 1.4.7

**Free + Pro** - MediaShield 1.4.7 and MediaShield Pro 1.4.7 are released together. Install both updates. Pro 1.4.7 needs MediaShield 1.4.7.

A seek bar that is easy to use on a phone, still pictures that follow the video file, and setup, settings and reports that an AI assistant can handle for an administrator.

## For everyone

- **An easier seek bar on phones.** The seek bar has its own row, so a tap lands where you aim. The time beside it changes the moment you jump to another part, also while the stream is still loading. See [Customise the Player](12-customise-the-player.md).
- **Every speed and quality in reach.** On phones each playback speed and video quality can be seen and tapped.
- **A new file gets a new still picture.** Upload a new file for a video and MediaShield makes a new still picture and removes the old one. A picture you chose yourself is never replaced. The Featured image box shows the picture right after the upload. See [Video Edit Screen](../configuration/06-video-edit-screen.md).
- **Old files no longer fill the disk.** When you upload a new file for a saved video, the uploaded file it replaces is deleted. The edit screen says so before you upload, and there is no undo.
- **Signed embed links in an app.** A signed embed link plays for the member it was made for.
- **Demo content.** Four open films with a playlist and watch reports, so you can look around before you add your own videos. Add and remove them through an AI assistant or with WP-CLI. See [Background Jobs and WP-CLI](../developer-guide/07-background-jobs-and-wp-cli.md).

## AI assistants

On WordPress 6.9 or later, an AI assistant connected to your site can manage the video library, playlists, tags, settings, setup and reports. Only administrators can use this, and deleting asks for a confirmation first. The full list is under Abilities in the [REST API](../developer-guide/03-rest-api.md) guide.

## For developers

- The ability `mediashield/list-my-videos` is gone. Members and apps use the REST route `/analytics/my-videos`.
- The ability `mediashield/read-settings` is now `mediashield/get-settings`, and `update-settings` takes `{ settings: { id: value } }`.
- All abilities share the category `mediashield`.

## MediaShield Pro

- **Failed uploads explain themselves.** The Upload Queue shows the whole reason under the file name.
- **A clean change of Bunny library.** Disconnecting Bunny also removes its CDN token key and switches Direct playback off. When Bunny refuses a connection, the message names the Library ID as well as the API key.
- **A clearer License screen.** It shows the expiry date in your site's date format, and how many sites use the key and how many are left. The site no longer stores or shows the license holder's name and email, and the update removes what was stored.
- **Nothing half saved.** When one setting is refused, no setting is saved, and the message says what to change.
- **Nothing left behind.** Deleting the plugin removes all its saved keys and options.
- **AI assistants** can also read Pro reports and import videos from connected platforms, for administrators only.
