=== KO: Divi Revisions Limiter ===
Tags: revisions, revision limit, divi, database
Requires at least: 5.8
Requires PHP: 7.4
Stable tag: 1.2.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Set saved revision limits for Divi 4 and Divi 5 sites. Defaults to 25, with optional limits by content type.

== Description ==

KO: Divi Revisions Limiter adds an Ocular Acumen styled administrator screen under Settings > KO: Divi Revisions Limiter.

Choose a default revision limit and optional limits for individual content types. Each limit applies per item, not across the entire site. The initial default is 25 saved revisions.

Features:
* Default revision limit from 0 to 1000.
* Separate limits for posts, pages, and other registered types that support revisions.
* Blank content type fields inherit the default.
* Set 0 to stop saving new revisions for that content type.
* Preserves stricter existing limits, including disabled revisions.
* Administrator-only settings protected by the WordPress Settings API.
* Local styles and cleanup controls load only on this plugin's settings screen.
* Preview existing revisions above the saved limits, then confirm before deletion.
* Batched cleanup preserves autosaves and the newest revisions within each limit.

WordPress removes oldest excess revisions when it creates a new revision for an item. Saving settings does not bulk-delete existing history. Unchanged saves may not create a revision or trigger cleanup. Setting a limit to 0 stops new revisions and leaves existing history in place.

Autosaves remain managed and protected by WordPress separately and may appear in addition to saved revisions. Divi's editing-session History panel is separate and is not limited by this plugin.

The plugin uses WordPress core revision APIs. It does not modify Divi files, layout content, or revision payloads, and does not enable revision support on unsupported types. Other themes can also use it.

== Installation ==

1. Upload the ZIP through Plugins > Add New Plugin > Upload Plugin.
2. Install and activate KO: Divi Revisions Limiter.
3. Open Settings > KO: Divi Revisions Limiter.
4. Choose the default and any content type limits, then click Save revision limits.
5. To clean old history, click Preview revision cleanup. Review the count, click Delete revisions, and confirm the deletion dialog.

== Frequently Asked Questions ==

= Is 25 the maximum setting? =

No. It is the initial default. Administrators can choose any whole number from 0 to 1000. Stricter host or plugin limits still apply.

= Does this limit Divi's undo/redo history? =

No. It controls saved WordPress revisions. Divi's History State Interval controls how frequently editing-session history entries are created.

= Does it immediately clean old revisions? =

Activation and saving settings do not delete old revisions. Use Preview revision cleanup to count revisions above your saved limits, then confirm deletion. Cleanup runs in batches and reports deleted, skipped, and failed counts. WordPress also continues pruning revisions on changed saves.

= Does setting 0 delete all saved history? =

Saving a limit of 0 stops new revisions and does not delete existing history. A confirmed manual cleanup with an effective limit of 0 removes all existing regular revisions for those items. The preview highlights this. Autosaves are preserved.

= Does this work with Divi templates and library layouts? =

Registered Divi content types appear when they support WordPress revisions. The plugin does not enable revision support on unsupported types or manage custom history stored outside the WordPress revision system.

= What happens on deactivation or deletion? =

The site's underlying revision policy resumes. Removed revisions cannot be recovered by this plugin. Saved settings are retained on deactivation or deletion. On multisite, configure each site's Settings screen separately.

= Can another plugin interfere? =

Yes. Code that bypasses WordPress revision saving, changes deletion candidates, or overrides retention filters later can change results.

= Can I cancel cleanup? =

You can cancel the preview or decline the confirmation dialog without deleting revisions. Once confirmed, deletion is permanent. If cleanup is interrupted, completed deletions remain. Generate a new preview to check remaining revisions. Previews expire after 30 minutes, and changed saved settings require a new preview.

= What does cleanup include? =

Revision-enabled content you can edit and delete, using the saved limits and any stricter current policies. Autosaves, current content, orphan revisions, and unsupported content types are preserved. Only IDs included in your preview can be deleted; later edits may reduce the final deletion count.

== Changelog ==

= 1.2.1 =
* Use soft gray panel and badge backgrounds with a darker gray note border.
* Retain modern blue buttons and the preview button spacing.

= 1.2.0 =
* Added preview and confirmation for manual cleanup using saved revision limits.
* Show deletion and affected item counts before confirmation.
* Preserve autosaves and newest revisions, with explicit zero-limit warnings.
* Batch scanning and deletion, recheck current policies, and report final results.
* Reject stale, expired, unauthorized, and unconfirmed cleanup requests.

= 1.1.0 =
* Renamed the plugin KO: Divi Revisions Limiter.
* Added an Ocular Acumen styled screen under Settings.
* Added configurable default and content type revision limits.
* Added validated administrator settings and a plugin-list Settings link.

= 1.0.0 =
* Initial fixed 25-revision cap.
