# CLAUDE.md — Rosette Reviews (free; formerly NDV Reviews) system constraints

> **This is the constraint set, not background reading.** Read it before touching code. `AGENTS.md` defines
> *how the team works*; this file defines *what already exists* and *what you must not break*.

## Project intent (original brief — preserved)
Private git for Pro, public repo for the free plugin; a cool readme. Do **not** implement licensing on the
Pro plugin during testing — licensing comes after the build is complete. Build phase by phase and keep
context/docs alongside so nothing is missed (md for LLM-readability). **The UI must be modern — not the old
WordPress look.**

---

## 1. What this plugin is
`rosette-reviews` — a self-hosted WooCommerce reviews plugin (multi-criteria ratings, photo reviews, verified-
buyer badge, working reminder queue, rich schema). Free tier is fully functional with **zero external
calls** by default. Destined for the WordPress.org directory. The paid add-on lives in the separate private
repo `rosette-reviews-pro` and extends this plugin **only through documented hooks**.

## 2. Architecture (how it boots)
- Entry `rosette-reviews.php`: defines the `ROSETTE_REVIEWS_*` constants, registers a PSR-4 autoloader
  (`RosetteReviews\ → includes/`), activation/deactivation hooks at file scope, the `before_woocommerce_init`
  HPOS + cart/checkout-blocks compat declaration, then boots `RosetteReviews\Plugin` on `plugins_loaded` (only
  when WooCommerce is present; otherwise an admin notice, no fatal).
- `RosetteReviews\Plugin` is a **DI container + service registry**. Services are pulled with
  `Plugin::instance()->container()->get('<id>')` — key ids: `review_query`, `widgets`, `settings`,
  `mailer`, `scheduler`, `token_repository`, `elementor_module`. Services implement
  `Support\Registerable::register()`. The registry is filterable via `rosette_reviews_services`.
- Pro boots on the `do_action('rosette_reviews_loaded', $plugin)` at the end of `Plugin::boot()`.

## 3. Shared layer (touch = auto-escalate, notify Pro)
- **Reviews:** `Reviews\ReviewRepository` (create/validate/save media — fires `review_created`,
  `should_approve`, `validate_review`, `review_media_status`), `Reviews\ReviewQuery` (`paginate()` +
  `to_view()` view-model + `review_items`/`review_author`/`review_query_args`), `Reviews\RatingCache` +
  `Reviews\AggregateStore` (Woo aggregate sync — the single source of truth for the product average),
  `Reviews\Pool` (`review_pool_id`), `Reviews\Criteria`/`CriteriaRepository`, `Reviews\PostTypes`
  (`reviewable_post_types`), `Reviews\Votes` (helpful vote + dedup), `Reviews\ReviewTags`,
  `Reviews\Sources` (the customer-written source allowlist; never use an "import" denylist).
- **Forms:** `Forms\ReviewForm`, `Forms\TestimonialForm`, `Forms\AntiSpam` (nonce + honeypot + per-IP
  rate-limit + opt-in reCAPTCHA), `Forms\Upload`.
- **Display:** `Display\Renderer` (Woo reviews tab + AJAX list `rosette_reviews_list_reviews`), `Display\Widgets`
  (shared render used by shortcodes/blocks/classic widgets/Elementor — `stars`/`summary`/`reviews`/
  `marquee`), `Display\Html::stars()` (`stars_html` filter — Pro swaps hearts/emoji), `Display\Summary`,
  `Display\Design` (accent/rating-icon/typography inline CSS).
- **Support:** `Support\Db::table()` (the ONLY way to name a `rosette_reviews_` table), `Support\View` (theme-
  overridable templates in `templates/`, `yourtheme/rosette-reviews/*`), `Support\Autoloader`, `Support\Settings`.
- **Integrations:** `Integrations\Shortcodes`, `Integrations\Blocks`, `Integrations\ClassicWidgets`,
  `Integrations\Elementor\Module` (registers the `rosette-reviews` category, widgets, dynamic tags, and the
  loop-safe `Module::current_product_id()`/`is_edit_mode()` statics Pro reuses).
- **Other:** `Schema\JsonLd` (Product/AggregateRating/Review + duplicate-avoidance), `Requests\*` +
  `Collection\*` (reminder queue on Action Scheduler group `rosette-reviews`, tokenized no-login collection
  landing), `Moderation\*` (F4 views/columns/row and bulk actions via filters), `Privacy\Privacy` (GDPR
  export/erase), `Installer` (locked upgrades, `steps()`, `is_current( Installer::V_* )`)/`Activator`/`Deactivator`,
  `Uninstall` (`registry()` of everything stored; `uninstall.php` loads it without the plugin), `Admin\SettingsFields`
  (settings keys features register, each owned by one page), `Requests\Mailer::send_notice()` (branded notice email).

The full public surface (hooks, options, meta, tables, AJAX, shortcodes, handles, constants) is enumerated
in `/.agents/CONTRACTS.md` — **that file is canonical.**

## 4. Landmines (things that look like cleanups but are data loss / breakage)
- **The internal prefix is `rosette_reviews` — don't rename it again.** The old `ndv`/`ndvr` names were renamed in full on
  2026-10-16 (owner decision, before the first release): hooks `rosette_reviews_*` (Pro `rosette_reviews_pro_*`); options/transients/tables/meta/AJAX/nonces `rosette_reviews_*` (meta `_rosette_reviews_*`); constants `ROSETTE_REVIEWS_*`; namespace `RosetteReviews\`; CSS classes, script/style handles, shortcodes and Elementor widgets `rosette-reviews-*` (the main reviews element/shortcode/widget is just `rosette-reviews`); blocks, REST namespace and theme-override dir `rosette-reviews/…`. Existing installs are migrated once by
  `Support\LegacyMigration` (runs before boot and before `Installer`); never add new code that reads the old names.
- **Never persist a 0-rating review.** `ReviewRepository::create()` is the single gate: it keeps only scores
  for active criteria in 0.5–5 (`valid_scores()`), or a plain `rating` 1–5, and otherwise returns
  `rosette_reviews_missing_rating`. Every entry path (AJAX form, testimonial, magic link, CSV, Pro importers) relies on
  it; a no-JS native post of an unrated review is blocked in `preprocess_comment`. Don't add a bypass.
- **Reviews are `WP_Comment`s**, not posts — Elementor's post-query Loop Grid can't iterate them; Pro
  renders review loops itself via its own context.
- **`extract()` is banned** (WP.org) — `Support\View::render()` expands vars manually. Don't reintroduce it.
- **Reminder actions are Action Scheduler** (`rosette_reviews_send_request`, group `rosette-reviews`), not `wp_schedule_
  event`. Unschedule with the hook only — passing empty args exact-matches nothing.
- **Upgrades are locked with raw `INSERT IGNORE`** (`Installer::acquire_lock()`), never `add_option()`, which
  reads then upserts and lets two requests both "win". Schema versions only go up; a downgrade never lowers
  `rosette_reviews_db_version`. Activation goes through `maybe_upgrade()`; never stamp the version directly.
- **Every new option, transient, meta key or Action Scheduler hook goes into `Uninstall::registry()`.**
  `Installer.php` and `Uninstall.php` must stay loadable without the autoloader: `uninstall.php` requires them directly.
- **Add-ons gate on `ROSETTE_REVIEWS_API`** (raise it when you add API an add-on may use), never on `method_exists()`.
- **Uninstall keeps native WooCommerce reviews.** Only reviews with `_rosette_reviews_recommend` or a `_rosette_reviews_source`
  other than `import`/`erased` are deleted (opt-in). `RatingCache` writes `_rosette_reviews_*` meta onto native reviews,
  so never select by `_rosette_reviews_overall_rating`.
- **Admin capability is `Support\Caps::manage()`** (filter `rosette_reviews_manage_capability`, default
  `manage_woocommerce`); moderation stays on `moderate_comments`. Don't hardcode `manage_woocommerce`.
- **The `rosette-reviews` menu slug renders the Overview** (`Admin\DashboardPage`, which also owns submenu
  order). Rating Criteria lives at `rosette-reviews-criteria`.
- **Schema enriches WooCommerce's own Product node** (`woocommerce_structured_data_product`); a standalone
  Product is output only when Woo's isn't. Never print a second Product.
- Woo-compat duplicate meta is intentional: `rating`/`verified` alongside `_rosette_reviews_overall_rating`/
  `_rosette_reviews_verified`. Don't "dedupe" them.
- **WordPress.org review (Oct 2026): nothing locked, nothing dormant for an add-on.** No caps that an add-on lifts,
  no tables, privacy tools, shortcodes, menu slugs or CSS that only an add-on uses ("code kept in case the user
  upgrades" is trialware). Add-ons bring their own (Pro: `Pro\Installer`, `QandA\Privacy`, `pro.css`). Hooks are fine.
- **Escape at output.** HTML goes out through `wp_kses( $html, Display\Html::allowed_html() )` (echo sites and every
  shortcode/block/widget return); attributes through `esc_attr()` (see `ReviewLength::print_textarea_attrs()`). Don't
  add `phpcs:ignore …OutputNotEscaped`; the only two left are the JSON export and the tracking GIF bytes. Input is
  sanitized as it arrives (`map_deep( wp_unslash( $_POST ), 'sanitize_textarea_field' )`), never handed on raw.
- **CSS/JS only through the enqueue API**, also on standalone pages (`wp_print_styles()` of a registered handle,
  `wp_add_inline_style()`, `wp_print_inline_script_tag()`); never a literal `<style>`/`<script>`.
- **Assets load conditionally (page-speed).** Register handles on load if needed, but only `wp_enqueue_*`
  inside a render path (shortcode/block/classic-widget/Elementor callback) or behind a feature-context
  guard (`is_product()`, an empty-data early return). **Never `wp_enqueue_*` on `wp_enqueue_scripts`
  without a guard** — nothing should load on a page where the feature isn't used. Production serves the
  built `assets/**/*.min.*` via `Support\Assets` (loader-src filter, off under `SCRIPT_DEBUG`); the source
  files stay alongside. Run `npm run build:assets` after editing any CSS/JS.

## 5. Conventions
- `rosette_reviews_` table prefix via `Db::table()`; PSR-4 `RosetteReviews\`; DI container for services; `Registerable`
  interface; `phpcs:ignore` only with a stated reason; text domain literal `'rosette-reviews'`, Domain Path
  `/languages`; every file guarded by `defined('ABSPATH')`. Match the numbered/section style of neighbours.
- Version lives in **two places that must match**: the plugin header `Version:` and `ROSETTE_REVIEWS_VERSION`.

## 6. Where work is tracked
`/.agents/TASKS.md` (board), `/.agents/CONTRACTS.md` (canonical contracts), `/.agents/CONTEXT.md`
(decisions), `/.agents/LOG.md` (append-only). Standing backlog + audit findings live in `PRODUCTION-PLAN.md`.
These dev docs are `export-ignore`d from the WP.org zip.
