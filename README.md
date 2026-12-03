# UA MediaManager 2.0.2

WordPress media manager by UA Server. The mainline is based on the 2.0.1 production codebase, not the obsolete 1.2.x prototype.

## Installation and updates

1. Download the installable ZIP from the [latest GitHub Release](https://github.com/portallcomua/UA-Media-Manager/releases/latest).
2. In WordPress, open **Plugins → Add New Plugin → Upload Plugin**.
3. Upload `ua-mediamanager.zip` and install it. Keep the existing plugin folder name `ua-mediamanager`.
4. Updates are checked through the public GitHub Releases API and appear in **Dashboard → Updates**.
5. Every push to `main` with a new plugin version automatically creates a versioned GitHub Release and attaches the correctly structured ZIP.

## Included features

- Media dashboard with search, sorting, pagination and previews.
- Hierarchical physical media folders and bulk file relocation.
- ZIP backup and restore tools.
- Separate quarantine view with restore and permanent deletion.
- Visual review of unused-media candidates, with thumbnails, select-all, selected byte totals and quarantine action.
- SHA-256 duplicate detection with side-by-side previews.
- Duplicate safety: attachments referenced by a parent listing, post content, metadata, featured-image field or WordPress options are protected. If several copies are referenced, all referenced copies are kept. When no copy is referenced, the oldest attachment is retained.
- Quarantine review with bulk restore or permanent deletion and a before/after/freed-space report.
- Lossless optimization only when supported server tools are available. No lossy quality reduction is performed by the optimizer.
- UA Project Manager / Pay Box integration without bundling Freemius SDK or storing product secrets in this plugin.
- Ukrainian/English admin interface and responsive styles.

## Safety notes

The unused-file scanner is heuristic. It checks WordPress content, attachment parent links, post metadata, options and common attachment-ID references, but third-party builders, custom tables, external storage and hard-coded CSS may contain references it cannot discover. Always inspect thumbnails and keep a site backup before bulk cleanup.

Moving a file to quarantine does not free disk space. Disk space is freed only after permanent deletion. Files still referenced by another attachment record are skipped during permanent deletion.

Duplicate matching is exact SHA-256 content matching, not visual similarity. The scanner checks up to 2,000 image attachments and skips individual files larger than 200 MB. The unused-file scan checks up to 5,000 attachments.

## Requirements

- WordPress 6.2+
- PHP 7.4+
- PHP ZipArchive for ZIP backup/restore
- `jpegoptim`, `optipng` and/or `gifsicle` plus PHP `exec` for corresponding lossless optimization formats

## Pay Box

Freemius Product ID, Plan ID, Checkout URL and Product Secret Key are configured centrally in **UA Project Manager → Pay Box → Services**. This plugin does not store those secrets.
