# Data Model

**Decision:** the review itself is stored as a WordPress **comment** with `comment_type = 'review'` (same as native WooCommerce) for maximum compatibility and trivial migration. Everything extra lives in custom tables prefixed `{$wpdb->prefix}ndv_reviews_`.

## Custom tables (12)

| Table | Purpose | Phase |
|---|---|---|
| `ndv_reviews_criteria` | Criteria definitions (global / category / product) | 1 |
| `ndv_reviews_review_criteria` | Per-review criteria scores (→ comment_id) | 1 |
| `ndv_reviews_review_media` | Review photos/videos | 1 (photo), 5 (video) |
| `ndv_reviews_review_votes` | Helpful votes (1 per user/IP) | 2 |
| `ndv_reviews_requests` | Review-request queue + log | 3 |
| `ndv_reviews_questions` | Product Q&A questions | 7 (Pro) |
| `ndv_reviews_answers` | Product Q&A answers | 7 (Pro) |
| `ndv_reviews_ai_meta` | AI enrichment cache | 7 (Pro) |
| `ndv_reviews_forms` | Standalone collection forms | 4 |
| `ndv_reviews_connections` | External OAuth/marketing connections (encrypted) | 6 (Pro) |
| `ndv_reviews_campaigns` | Bulk request / social-post jobs | 6/8 (Pro) |
| `ndv_reviews_review_tokens` | Tokenized review-collection links | 3 |

All 12 are created in Phase 0 so later phases need migrations only for schema changes.

## Comment meta keys

On the review comment: `_ndv_reviews_recommend` (yes\|neutral\|no), `_ndv_reviews_verified`, `_ndv_reviews_anonymous`, `_ndv_reviews_highlight`, `_ndv_reviews_country`, `_ndv_reviews_helpful_up`, `_ndv_reviews_helpful_down`, `_ndv_reviews_overall_rating` (cached mean of criteria), `_ndv_reviews_order_id`, `_ndv_reviews_source` (`onsite`/`qr`/`form`/`google`/`facebook`/`import`/`magic_link`). Native Woo `rating` meta is kept in sync.

## Options

A single autoloaded option `ndv_reviews_settings` (versioned array) holds all free settings. Pro uses `ndv_reviews_pro_settings`. Schema version tracked in `ndv_reviews_db_version`.

## Security notes

- OAuth tokens in `ndv_reviews_connections` are encrypted at rest (libsodium), never plaintext.
- Review-collection tokens store only **hashes** (`token_hash`, `email_hash`); the signing secret lives in `wp-config.php`, not the DB.
- User IP is treated as PII and stored hashed.
