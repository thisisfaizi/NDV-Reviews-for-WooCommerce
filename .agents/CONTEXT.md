# CONTEXT.md — decisions, constraints, rejected approaches

Append durable decisions here (with the reason). If an approach was tried and rejected, record it so no one
re-proposes it.

## Standing decisions
- **Public name is NDV Reviews (2026-10-09, was NDV Reviews).** Display name, WP.org slug and text
  domain are now `ndv-reviews` (Pro: `ndv-reviews-pro`, `Requires Plugins: ndv-reviews`); main
  files are `ndv-reviews.php` / `ndv-reviews-pro.php`; release zips/folders use the new slug.
  **2026-10-16: the internal names followed (owner decision, full rebrand, no aliases).** hooks `ndv_reviews_*` (Pro `ndv_reviews_pro_*`); options/transients/tables/meta/AJAX/nonces `ndv_reviews_*` (meta `_ndv_reviews_*`); constants `NDV_REVIEWS_*`; namespace `NdvReviews\`; CSS classes, script/style handles, shortcodes and Elementor widgets `ndv-reviews-*` (the main reviews element/shortcode/widget is just `ndv-reviews`); blocks, REST namespace and theme-override dir `ndv-reviews/…`; admin
  slugs `ndv-reviews[-*]`, Action Scheduler group `ndv-reviews`, WP-CLI `wp ndv-reviews`. 
  **2026-11-26: renamed again, Rosette Reviews → NDV Reviews for WooCommerce** (WordPress.org rejected "Rosette":
  a text-analytics product owns that trademark). Internal names are now the `ndv_reviews` / `ndv-reviews` / `NDV_REVIEWS` /
  `NdvReviews` forms above. Only test sites ran the older builds, so `Support\LegacyMigration` was deleted and nothing
  is migrated. Plugin URI: https://nowdigiverse.com/products/ndv-reviews/. Pro coupon prefix `NDV-`, webhook headers
  `X-NDV-Reviews-*`. The Freemius product slug must be changed to `ndv-reviews-pro` in the Freemius dashboard.
- **Brand colours (2026-10-09).** Rose `#D6334F` = brand accent, Prize Gold `#F6A93B` = the star (on ink only),
  Ink `#181A1F` = primary actions. Rose is never a status colour (errors `--ndv-reviews-danger`, success `--ndv-reviews-verdant`)
  and ratings on light surfaces use amber `#D97706`. Only the wp-admin skin is branded; the storefront stays
  neutral (accent defaults to ink) because it belongs to the merchant. Source of truth: `../brand/palette.json`
  (outside the repo, with the logo kit and generators).
- **Nothing is published yet** (not free on WP.org, not Pro). All versions are internal/pre-release —
  reserve **1.0.0** for first public launch, don't inflate. Pro was realigned 1.9.1 → 0.9.9 (2026-07) to
  pair with free; both march to a shared 1.0.0. Next feature bump: prefer `0.9.9 → 0.10.0` over `0.9.10`.
- **The `ndv_reviews` prefix is frozen** (since the 2026-10-16 rename). Options, tables, meta, nonces, hooks, CSS classes
  and Pro all key off it. Renaming again = data loss + Pro breakage. Not a cleanup.
- **Reviews are `WP_Comment` rows** (type `review`/`comment`), not a CPT. Aggregates are Woo product meta
  (`_wc_average_rating`/`_wc_review_count`) synced by `RatingCache`/`AggregateStore`.
- **Free ↔ Pro:** Pro boots on `ndv_reviews_loaded`, extends via documented hooks only, never edits free
  files; removing Pro leaves free fully working. New Pro needs = new free hooks in `CONTRACTS.md`.
- **Licensing deferred by user brief.** The gate is a single choke point (`License::is_pro_active()`
  defaults `true`; `License::can()` + `FeatureFlags`). Do not wire license checks into feature code —
  flipping those two methods is the entire enforcement surface later.
- **Elementor grid/loop is folded into the free `ndv-reviews` (Review Section) widget**, NOT a separate
  widget — per user (2026-07). Pro injects controls + filters `render_content`. The standalone `ReviewGrid`
  widget was built then **removed**; don't reintroduce it.
- **Google review TEXT cannot be fetched server-side from just a link** — the review endpoint needs a
  per-session token minted by JS (verified live: `listugcposts` returns empty; `listentitiesreviews` 404s).
  Link-only mode returns the **aggregate** (rating + count) badge only; individual review cards require the
  Places API key or a proxy (that's how "no-key" plugins do it — their server runs the session).

## Rejected approaches (don't re-try)
- Scraping Google review text via `wp_remote_get` with the feature id / `kEI` token — returns an empty
  envelope; abandoned in favour of the aggregate badge + optional API key. (Pro 1.8.x.)
- A standalone "NDV Review Grid" Elementor widget — replaced by folding into the Review Section widget.

## Known open defects (tracked in PRODUCTION-PLAN.md)
Phase 1 (C1–C5, B1–B2), Phase 3 (B3/B4/B6 free; C4/C6/C7 Pro), Phase 4 (T-A1 accessibility; T-UI1 UI
polish), and Phase 5 (T-M3b marquee data gaps — category filter, min-rating starvation, speed
normalization, double-row variant; T-UI2 remaining UI polish — CriteriaPage/RequestsPage/ToolsPage card
migration, Pro QandA Moderation hex colors, the `external_target_post` setting given a real field) are all
shipped — see TASKS.md. Remaining backlog: **T-L1** licensing system only (deferred by design — per the
original brief, do not implement until the rest of the build is complete).
