# Viewers, Tags and My Videos

**Included in Free.**

This guide covers the three places where you, and your members, see who watched what.

![The Viewers screen: each member, how many videos they watched, average completion and when they were last active](../images/viewers.webp)

![The Tags screen: Engaged, Finisher, Halfway and Started tags with how many videos use each](../images/tags.webp)

## Why use it

You can see how an individual member is doing, group members by what they have completed, and let members see their own progress, which supports questions such as who has finished the training.

## Before you start

- Watch data exists only for videos at **Standard** or **Strict** protection.
- Guests are recorded as sessions, but have no named history and earn no milestones.

## Find out how one member is doing

1. Go to **MediaShield > Viewers**. Members who watched most recently come first, 20 per page, with **Previous** and **Next** below the list.
2. Type a name or email in the search box.
3. Click the member. You see each video they started, their progress, and when they last watched, 20 sessions per page.

A member who is watching right now (heard from in the last 5 minutes, the same rule as Watching now on the Dashboard) carries a **Watching now** badge and a **Stop playback** button. Stop playback ends every playback session they have in progress after you confirm, for example when an account is shared. Members who are not watching show no button. Click a name to open that member's page; it has its own address (`#/viewers/<user id>`), so you can bookmark it and Back returns to the list. See [Limit Streams and Stop Sharing](09-limit-streams-and-stop-sharing.md).

If a member says their progress is missing, check the video's protection level first.

## Use tags

Tags are labels you can attach to videos, and milestones attach them to members.

1. Go to **MediaShield > Tags**.
2. Type a name and click **Add Tag**. The slug is made for you.
3. Delete a tag with its **Delete** button. The count column shows how many videos use it.

To put tags on a video, open the video and use the **Tags** field in its **Settings** box. Pick tags you already have from the suggestions, or type new names separated by commas (a new name becomes a new tag), and save the video. Untick a tag listed there to take it off.

To award a tag when a viewer reaches a point in a video, use the **Milestone Tags** box on the video edit screen. See [Analytics and Milestones](02-analytics-and-milestones.md).

## Show members their own progress

Place the **MediaShield My Videos** block (search the inserter for "My Videos"), or the shortcode:

```
[mediashield_my_videos]
```

It shows a grid of the videos the signed-in member has watched, with a progress bar and the filters All, In Progress and Completed. Visitors who are not logged in are asked to log in. Only videos that are published and recorded at Standard or Strict appear. Each title and its Resume button link to where the member watches the video: the lesson an integration names, otherwise the first published page or post that shows it, otherwise a page of its own. Full steps are in [Show Members Their Progress with My Videos](20-my-videos-block.md).

## What viewers see

Members see only their own list of watched videos with progress. They never see other members.

## Check it worked

Watch a video for a minute as a member, then reload the page that holds My Videos. The video appears with a percentage.

## Next steps

- [Analytics and Milestones](02-analytics-and-milestones.md)
- [Privacy, Retention and Uninstall](17-privacy-retention-and-uninstall.md)
