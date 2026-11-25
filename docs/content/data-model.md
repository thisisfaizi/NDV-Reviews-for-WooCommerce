# Data Model

**Decision:** the review itself is stored as a WordPress **comment** with `comment_type = 'review'` (same as native WooCommerce) for maximum compatibility and trivial migration. Everything extra lives in custom tables prefixed `{$wpdb->prefix}rosette_reviews_`.

## Custom tables (12)

| Table | Purpose | Phase |
|---|---|---|
| `rosette_reviews_criteria` | Criteria definitions (global / category / product) | 1 |
| `rosette_reviews_review_criteria` | Per-review criteria scores (→ comment_id) | 1 |
| `rosette_reviews_review_media` | Review photos/videos | 1 (photo), 5 (video) |
| `rosette_reviews_review_votes` | Helpful votes (1 per user/IP) | 2 |
| `rosette_reviews_requests` | Review-request queue + log | 3 |
| `rosette_reviews_questions` | Product Q&A questions | 7 (Pro) |
| `rosette_reviews_answers` | Product Q&A answers | 7 (Pro) |
| `rosette_reviews_ai_meta` | AI enrichment cache | 7 (Pro) |
| `rosette_reviews_forms` | Standalone collection forms | 4 |
| `rosette_reviews_connections` | External OAuth/marketing connections (encrypted) | 6 (Pro) |
| `rosette_reviews_campaigns` | Bulk request / social-post jobs | 6/8 (Pro) |
| `rosette_reviews_review_tokens` | Tokenized review-collection links | 3 |

All 12 are created in Phase 0 so later phases need migrations only for schema changes.

## Comment meta keys

On the review comment: `_rosette_reviews_recommend` (yes\|neutral\|no), `_rosette_reviews_verified`, `_rosette_reviews_anonymous`, `_rosette_reviews_highlight`, `_rosette_reviews_country`, `_rosette_reviews_helpful_up`, `_rosette_reviews_helpful_down`, `_rosette_reviews_overall_rating` (cached mean of criteria), `_rosette_reviews_order_id`, `_rosette_reviews_source` (`onsite`/`qr`/`form`/`google`/`facebook`/`import`/`magic_link`). Native Woo `rating` meta is kept in sync.

## Options

A single autoloaded option `rosette_reviews_settings` (versioned array) holds all free settings. Pro uses `rosette_reviews_pro_settings`. Schema version tracked in `rosette_reviews_db_version`.

## Security notes

- OAuth tokens in `rosette_reviews_connections` are encrypted at rest (libsodium), never plaintext.
- Review-collection tokens store only **hashes** (`token_hash`, `email_hash`); the signing secret lives in `wp-config.php`, not the DB.
- User IP is treated as PII and stored hashed.
