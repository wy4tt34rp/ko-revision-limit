# KO: Divi Revisions Limiter

Version **1.2.1**. Configurable saved WordPress revision limits for Divi 4 and Divi 5 sites. The initial default is **25 revisions per item**.

## Installation and settings

Upload the ZIP in **Plugins > Add New Plugin > Upload Plugin**, activate it, then open **Settings > KO: Divi Revisions Limiter**.

- Choose a default whole-number limit from 0 to 1000.
- Override the default for any registered content type that supports revisions. Blank fields inherit the default.
- Set 0 to stop new revisions. Existing history stays in place.
- Stricter underlying limits, including disabled revisions, remain in effect.

The OA screen follows the palette and styling of the existing public `oa-client-reports` project: dark teal text and rounded cards, with soft gray tinted backgrounds (#f5f5f5), a darker gray note border (#737373), and modern blue button backgrounds. The cleanup preview button has 16 pixels of spacing above it. Local styles load only on this screen. Users need `manage_options` to open and save settings. WordPress provides nonce and capability protection through the Settings API.

The existing directory and plugin filename remain `ko-revision-limit` to preserve internal identity. The display name and release ZIP use the requested name.

## Retention behavior

The plugin filters `wp_revisions_to_keep` and the post-type-specific revision hooks at `PHP_INT_MAX`. It handles types registered before and after loading. WordPress manages revision creation, storage, autosave protection, and oldest-first pruning.

Excess history is pruned when WordPress creates a new revision. Activation and saving settings do not run a bulk cleanup. Unchanged saves may not create a revision. Autosaves may exist in addition to saved revisions. Divi's editing-session History is separate.

No Divi files, layout content, or revision payloads are modified. Unsupported content types are not enabled for revisions. Other plugins can affect results if they bypass core revision saving, change deletion candidates, or override filters later at the same priority.

Settings use the `ko_revision_limit_settings` option. Invalid submissions retain all previous settings and show an error. Overrides for temporarily unregistered types are retained. Deactivation restores the underlying revision policy. Deactivation and deletion retain saved settings; removed revisions cannot be restored. Multisite settings are per site.

Requires WordPress 5.8+ and PHP 7.4+. Also works with other themes. No custom tables, scheduled tasks, or external requests. The cleanup controls use a small local JavaScript file on this settings screen only.

## Manual cleanup

Under **Settings > KO: Divi Revisions Limiter**, save your limits and click **Preview revision cleanup**. The preview scans existing history without deleting revisions. It shows the deletion count, affected item count, and a warning for items with an effective limit of 0. Click **Delete [count] revisions** and confirm the native confirmation dialog to start. Cancelling leaves history untouched.

Cleanup retains the newest regular revisions within each effective limit, including stricter host or plugin policies. A limit of 0 removes all existing regular revisions only after confirmation. Autosaves, current content, unsupported content types, and orphan revisions are preserved. Only content the administrator can edit and delete is included.

The scan handles ten parent items per request. Reviewed revision IDs are stored in expiring, per-user transient chunks of at most 100 IDs. Deletion handles one chunk per request through WordPress's revision deletion API. A nonce and administrator capability protect the AJAX handler. The server requires a completed preview and explicit confirmation, and an atomic lock prevents overlapping requests for the same preview.

Previews expire 30 minutes after starting. Changing saved limits requires a new preview. Before each deletion batch, current retention rules are checked again, and only reviewed IDs may be removed. Newly created revisions are never added to the deletion plan. Revisions already removed or newly protected are skipped. The final result reports deleted, skipped, and failed counts. If a request fails or the browser closes during cleanup, previously completed deletions remain; create a new preview to check what remains. Cancelled previews are discarded; abandoned preview data expires automatically.

## Divi 5 setting check — November 12, 2026

No built-in saved-revision count limit was found in current official Divi 5 documentation. This is a documentation-based finding, not an inspection of every installed Divi release.

- [Divi 5 Theme Options](https://help.elegantthemes.com/en/articles/12958885-divi-5-theme-options): no revision-retention count setting is listed.
- [Workspaces in Divi 5](https://help.elegantthemes.com/en/articles/15459160-workspaces-in-divi-5): History State Interval controls the frequency of editing-session history entries.
- [Recovering content in Divi 5](https://help.elegantthemes.com/en/articles/16959372-how-to-recover-missing-or-deleted-content-on-a-page-in-divi-5): distinguishes WordPress revisions from browser-session History.
- [WordPress revision retention](https://developer.wordpress.org/reference/functions/wp_revisions_to_keep/) and [revision saving](https://developer.wordpress.org/reference/functions/wp_save_post_revision/): the core APIs used here.

## Validation

Run `tests/integration.php` and `tests/cleanup.php` only in a disposable WordPress installation using WP-CLI. It creates test content: `wp --skip-plugins=ko-revision-limit eval-file /absolute/path/to/tests/integration.php`.

Checks cover default retention, backlog pruning, newest revision retention, unchanged saves, autosave preservation, restoration, late-registered types, stricter policies, disabled and unsupported revisions, configured limits above and below 25, inherited overrides, invalid input, and a nonce-protected admin form.

Validation on November 12, 2026 used WordPress 7.1.4, PHP 8.5.11, and the official SQLite Database Integration drop-in in a temporary local installation. Both revision/settings and cleanup integration suites passed. The 1.2.0 ZIP installed successfully. Browser checks verified an exact preview of 20 excess revisions, disabled preview controls for unsaved settings, the native confirmation dialog, declining confirmation, and cancelling the preview without changing that count. Final modern blue buttons and 16-pixel spacing were visually verified. See [the cleanup preview](docs/cleanup-preview.jpg) and [full settings screen](docs/settings-screen.jpg). Actual deletion was exercised by the disposable-site integration suite. PHP lint, JavaScript syntax, and ZIP/source integrity checks passed. The 1.2.1 styling update was installed and visually verified with soft gray backgrounds and a darker gray note border. No live site was changed.

Divi 4 and Divi 5 Visual Builders have not been directly tested. The implementation uses their shared WordPress revision system; check actual Divi content restoration on staging before deployment. No live site deployment is included.

Cleanup integration checks additionally cover exact counts, multiple scan/deletion batches, confirmation enforcement, cancellation, changed settings, per-user scope, overlapping requests, missing preview data, expiration, concurrent saves, zero limits, autosave protection, unsupported/orphan preservation, and completed-request replay.

## Packaging

The 1.2.1 ZIP includes the main plugin, both files under `includes/`, both files under `assets/`, and `readme.txt` in one `ko-revision-limit/` folder. Tests, screenshots, repository documentation, and Git metadata are excluded. Earlier ZIPs are retained as archived releases.

## License

GPL-2.0-or-later.
