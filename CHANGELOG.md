# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses
[Semantic Versioning](https://semver.org/). Reason codes, hooks and the PHP
functions are the public interface.

## [Unreleased]

### Fixed

- Per-post lock: taking a free lock is now one `INSERT IGNORE`, taking over
  an expired one is one `UPDATE` that matches the exact expired value, and
  release deletes the row only if it still holds this run's value (expiry
  plus a random token). Before, the lock used `add_option()`, which checks
  and then upserts, so two racing processes could both hold it, and a run
  that overran the expiry could delete the next holder's lock (#19).
- README: the Composer install now works while the Packagist listing is
  pending. It adds the GitHub repository as a `vcs` source with
  `"no-api": true`, so no GitHub token is needed, and gives the steps that
  put the plugin in the site's plugins folder rather than `vendor/`:
  allowing and requiring `composer/installers`, and `installer-paths` when
  `composer.json` is not in the WordPress root (#7).
- On PHP 8.1, an AVIF candidate on a server whose Imagick has no AVIF coder
  is now skipped as `avif_unsupported`, as documented, instead of
  `unreadable` (#4).

### Security

- The address check refuses a host whose last label is a number, the other
  spellings of an IPv4 address (hex such as `0x7f.0.0.1`, octal, one
  integer such as `2130706433`, fewer than four parts such as `127.1`).
  They were looked up as names, so a resolver that answered for them let
  them through, and cURL then connected to the address they spell. Core's
  `wp_safe_remote_request` refuses them in the usual setup, so this is
  defence in depth.

### Tests

- Real AVIF fixtures (1200 by 675 and 1200 by 152) and tests for the
  Imagick dimension path that PHP 8.1 takes, run directly on every PHP
  version, plus an end-to-end download test through the size and shape
  checks. The Imagick tests skip when Imagick or its AVIF coder is missing
  (#4).

## [0.1.1] - 2026-12-03

### Security

- The address check now uses explicit tables matched on the packed address
  instead of PHP's private and reserved range flags, so the result no longer
  depends on the PHP version. Refused IPv4 ranges: 0.0.0.0/8, 10.0.0.0/8,
  100.64.0.0/10, 127.0.0.0/8, 169.254.0.0/16, 172.16.0.0/12, 192.0.0.0/24,
  192.0.2.0/24, 192.88.99.0/24 (6to4 relay, newly refused), 192.168.0.0/16,
  198.18.0.0/15, 198.51.100.0/24, 203.0.113.0/24, 224.0.0.0/4 and
  240.0.0.0/4. Refused IPv6 ranges: ::/128, ::1/128, 64:ff9b:1::/48,
  100::/64, 2001::/23 (including Teredo), 2001:db8::/32, 2002::/16 (6to4,
  which could wrap the cloud metadata address), 3fff::/20, 5f00::/16,
  fc00::/7, fe80::/10, fec0::/10 and ff00::/8. IPv4-mapped (::ffff:0:0/96),
  IPv4-compatible (::/96) and NAT64 (64:ff9b::/96) addresses are checked
  against the IPv4 table.

## [0.1.0] - 2026-11-14

### Added

- Featured image from the post's source page, in a fixed order: `og:image`,
  `twitter:image`, then the article body (lazy-load attributes and `srcset`
  before `src`, `<picture>` sources, `<noscript>` fallbacks).
- Rights acknowledgement: nothing runs until the operator accepts
  responsibility for licences. Source URL and credit required per post.
- Host policy: allow-list or deny-list mode, deny list always wins, whole
  host or registrable domain matching, IDN hosts, image host rule with an
  image CDN map.
- `robots.txt` support with a 24 hour cache per origin.
- Checks before download: bad URLs, the site's own images, spacer and
  tracker names, logos and icons, labelled size hints, the page's own
  logos, an outlet's default card.
- Checks after download: byte cap, content type and magic bytes agree, real
  dimensions from the header (with a built-in WebP reader), tracker pixels,
  decompression bombs, aspect window, minimum size, reuse policy.
- Sideload through `media_handle_sideload()` with title, alt text, a credit
  caption from a template, and provenance meta; the copy is deleted if
  provenance cannot be written.
- Placeholder fallback, upgraded later when a real picture appears. An
  editor's own featured image is never replaced.
- Queue on one WP-Cron event with batches, per-post locks, retries at 15
  minutes, 2 hours and 12 hours, per-host backoff from `Retry-After`, and a
  kill switch (setting, constant, filter).
- Edit-screen box (both editors) with a "Find image now" button over REST.
- Settings screen with notices, recent runs and daily counters per reason.
- WP-CLI: `run`, `backfill`, `inspect`, `status`, `queue`, `hosts`.
- Importer handover: meta at insert, the `ffs_item_imported` action, the
  `ffs_source` filter, an adapter interface with a reference adapter over
  core `fetch_feed()` that creates drafts only.
- Uninstall that keeps editorial meta and every copied image with its credit.

[Unreleased]: https://github.com/IndianOpinion/featured-from-source/compare/v0.1.1...HEAD
[0.1.1]: https://github.com/IndianOpinion/featured-from-source/releases/tag/v0.1.1
[0.1.0]: https://github.com/IndianOpinion/featured-from-source/releases/tag/v0.1.0
