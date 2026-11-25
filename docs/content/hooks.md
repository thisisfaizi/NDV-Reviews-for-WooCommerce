# Hooks & Filters

The free plugin exposes a stable internal API that the Pro add-on (and third parties) extend. Pro **never** edits free files.

## Actions

| Hook | Fired | Args |
|---|---|---|
| `rosette_reviews_loaded` | After the free plugin finishes booting (WooCommerce active). The Pro add-on boots here, checks its license, and registers modules. | `RosetteReviews\Plugin $plugin` |
| `rosette_reviews_review_created` | After a review is saved (Phase 1). | `int $comment_id`, `array $data` |
| `rosette_reviews_review_item_after` | Inside each rendered review, after its content (Pro renders video, admin reply, highlight badge). | `array $review` |
| `rosette_reviews_review_form_fields` | Inside the review form before the consent field (Pro adds the video field, etc.). | `Criteria[] $criteria` |

## Filters

| Hook | Purpose | Args |
|---|---|---|
| `rosette_reviews_services` | Add/replace core service modules (each implements `Registerable`) before their hooks register. | `Registerable[] $services`, `RosetteReviews\Plugin $plugin` |
| `rosette_reviews_max_criteria` | Max active criteria. Free = 3; Pro raises it. | `int $max` |
| `rosette_reviews_stars_html` | The rendered star markup (Pro swaps in hearts/emoji/thumbs). | `string $html`, `float $rating` |
| `rosette_reviews_review_items` | A page of review view-models before render (Pro pins highlighted reviews). | `array $items`, `array $args` |
| `rosette_reviews_is_verified_buyer` | Override verified-buyer detection. | `bool $verified`, `string $email`, `int $user_id`, `int $product_id` |
| `rosette_reviews_rate_limit_per_hour` | Review submissions allowed per IP per hour. | `int $max` (default 5) |
| `rosette_reviews_recaptcha_threshold` | Minimum reCAPTCHA v3 score. | `float $threshold` (default 0.5) |
| `rosette_reviews_max_photo_bytes` | Max review photo size in bytes. | `int $bytes` (default 5 MB) |

## The service container

`$plugin->container()` returns the shared `Container`. Register a lazy service:

```
add_action( 'rosette_reviews_loaded', function ( $plugin ) {
    $plugin->container()->set( 'my_service', function ( $c ) {
        return new My_Service( $c->get( 'settings' ) );
    } );
} );
```

Core-bound services: `settings` → `RosetteReviews\Support\Settings`.

## Conventions

- Action/filter names use the `rosette_reviews_` prefix (Pro: `rosette_reviews_pro_`), e.g. `rosette_reviews_review_created`.
- Every documented hook lists its arguments; new hooks are added here as phases land.

> More hooks (review lifecycle, request scheduling, schema output, display filters) are documented as Phases 1–4 introduce them.
