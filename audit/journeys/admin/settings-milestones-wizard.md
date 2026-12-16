---
journey: settings-milestones-wizard
plugin: mediashield
priority: medium
roles: [administrator]
covers: [admin-settings, admin-milestones, admin-dashboard, setup-wizard, card:10585812528, card:10585812849, card:10610279555, card:10584935525, card:10584892092]
prerequisites:
  - "Site reachable at $SITE_URL, Free active (Pro on for step 1, off for step 2)"
  - "One viewer has reached a custom 90% milestone (Pro: Milestone actions > Custom milestone 90)"
estimated_runtime_minutes: 8
---

Owner screens that read the same data, use one word for one thing, and never imply a switched-off setting still applies.

1. card:10585812528 - Open Dashboard > Recent milestones and MediaShield > Milestones. **Expect** the 90% row has the same coloured badge on both screens, readable text, no white-on-white. **On fail**: `src/admin/components/MilestoneBadge.js` (one badge for both screens).
2. card:10585812849 - With Pro off, open Milestones. **Expect** the upsell says Pro adds emails and CRM webhooks and that Free already adds the video's tags; tagging is not listed as Pro-only. **On fail**: `src/admin/pages/Milestones.js` (upsell string).
3. card:10610279555 - Open every Settings tab (Ads with mid-roll count 1 and 3) and the Plugins screen. **Expect** sentence-case labels, "1 mid-roll" / "3 mid-rolls", and no em dash in any label, help text or plugin description; `bin/coding-rules-check.sh` passes. **On fail**: the string's file; Rule 4 in `bin/coding-rules-check.sh`.
4. card:10584935525 - Settings > Protection: turn Protect videos off, then on (this screen saves on toggle). **Expect** off hides the protection level, Block right-click and Block the save shortcut behind one note; on shows them again with the saved values. Leave it on. **On fail**: `src/admin/pages/Settings.js` (Protection section).
5. card:10584892092 - Open the Setup Wizard, First video step, click "Upload a file instead", upload a video in the new tab, return to the wizard tab. **Expect** the wizard kept its place and the step shows the new video as done. **On fail**: `src/admin/wizard/steps/FirstVideoStep.js`.

## Pass criteria
Every step's Expect holds.
