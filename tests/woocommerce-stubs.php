<?php

/**
 * The few WordPress and WooCommerce functions and classes the storefront guards call, so their
 * decisions can be tested without a shop. ShopStub holds what they read and records what they do.
 */

final class ShopStub
{
    /** @var array<int, array<string, mixed>> product id => post meta */
    public static array $productMeta = [];

    /** @var array<int, array<int, int>> product id => category ids */
    public static array $productCategories = [];

    /** @var array<int, array{product_id: int}> */
    public static array $cart = [];

    /** @var array<int, array{message: string, type: string}> */
    public static array $notices = [];

    /** @var array<int, WC_Order> */
    public static array $orders = [];

    /** One of: product, category, cart, checkout, order-pay, order-received, page, home. */
    public static string $page = 'home';

    public static int $queriedId = 0;

    public static function reset(): void
    {
        self::$productMeta = [];
        self::$productCategories = [];
        self::$cart = [];
        self::$notices = [];
        self::$orders = [];
        self::$page = 'home';
        self::$queriedId = 0;
        unset($_COOKIE['proofage_verification_state']);
    }

    public static function protectProduct(int $productId): void
    {
        self::$productMeta[$productId]['_proofage_requires_verification'] = '1';
    }

    /** Signs the state cookie the way StateRepository reads it. */
    public static function verifyVisitor(): void
    {
        $encoded = base64_encode((string) json_encode([
            'status' => 'approved',
            'verification_id' => '',
            'session_token' => 'token',
            'expires_at' => time() + 3600,
        ]));
        $_COOKIE['proofage_verification_state'] = $encoded . '.' . hash_hmac('sha256', $encoded, wp_salt('auth'));
    }
}

/** Thrown by the wp_send_json_error() stub, which ends the request in WordPress. */
final class JsonResponseSent extends RuntimeException
{
    public function __construct(public readonly mixed $data, public readonly int $status)
    {
        parent::__construct('json response sent');
    }
}

class WC_Product
{
    public function __construct(private int $id)
    {
    }

    public function get_id(): int
    {
        return $this->id;
    }

    public function is_type(string $type): bool
    {
        return false;
    }
}

class WC_Order_Item_Product
{
    public function __construct(private int $productId)
    {
    }

    public function get_product_id(): int
    {
        return $this->productId;
    }

    public function get_variation_id(): int
    {
        return 0;
    }
}

class WC_Order
{
    /** @var array<string, mixed> */
    public array $meta = [];

    /** @param  array<int, int>  $productIds */
    public function __construct(private array $productIds)
    {
    }

    public function update_meta_data(string $key, mixed $value): void
    {
        $this->meta[$key] = $value;
    }

    public function delete_meta_data(string $key): void
    {
        unset($this->meta[$key]);
    }

    public function save_meta_data(): void
    {
    }

    /** @return array<int, WC_Order_Item_Product> */
    public function get_items(string $type = 'line_item'): array
    {
        return array_map(static fn (int $id): WC_Order_Item_Product => new WC_Order_Item_Product($id), $this->productIds);
    }
}


function WC(): object
{
    return (object) [
        'session' => new stdClass(),
        'cart' => new class {
            /** @return array<int, array{product_id: int}> */
            public function get_cart(): array
            {
                return ShopStub::$cart;
            }
        },
    ];
}

function wc_get_product(mixed $id): WC_Product
{
    return new WC_Product((int) $id);
}

function wc_get_order(mixed $id): WC_Order|false
{
    return ShopStub::$orders[(int) $id] ?? false;
}

function wc_add_notice(string $message, string $type = 'success'): void
{
    ShopStub::$notices[] = ['message' => $message, 'type' => $type];
}

/** @return array<string, array<int, array{notice: string, data: array<string, mixed>}>> */
function wc_get_notices(): array
{
    $all = [];

    foreach (ShopStub::$notices as $notice) {
        $all[$notice['type']][] = ['notice' => $notice['message'], 'data' => []];
    }

    return $all;
}

/** @param  array<string, array<int, array{notice: string}>>  $notices */
function wc_set_notices(array $notices): void
{
    ShopStub::$notices = [];

    foreach ($notices as $type => $list) {
        foreach ($list as $notice) {
            ShopStub::$notices[] = ['message' => $notice['notice'], 'type' => $type];
        }
    }
}

/** Stands in for the Stripe gateway's resolver: the tests use the product id as the reference. */
final class WC_Stripe_Agentic_Commerce_Product_Resolver
{
    public static function resolve_product_id_by_external_reference(string $reference): int
    {
        return (int) $reference;
    }
}

function get_post_meta(int $id, string $key, bool $single = false): mixed
{
    return ShopStub::$productMeta[$id][$key] ?? '';
}

function get_term_meta(int $id, string $key, bool $single = false): mixed
{
    return '';
}

/** @return array<int, int> */
function wp_get_post_terms(int $id, string $taxonomy, array $args = []): array
{
    return ShopStub::$productCategories[$id] ?? [];
}

function wp_send_json_error(mixed $data = null, int $status = 0): never
{
    throw new JsonResponseSent($data, $status);
}

function is_product(): bool
{
    return ShopStub::$page === 'product';
}

function is_singular(string $type = ''): bool
{
    return ShopStub::$page === 'product' && $type === 'product';
}

function is_tax(string $taxonomy = ''): bool
{
    return ShopStub::$page === 'category' && $taxonomy === 'product_cat';
}

function is_page(): bool
{
    return in_array(ShopStub::$page, ['page', 'cart', 'checkout', 'order-pay', 'order-received'], true);
}

function is_category(): bool
{
    return false;
}

function is_cart(): bool
{
    return ShopStub::$page === 'cart';
}

function is_checkout(): bool
{
    return in_array(ShopStub::$page, ['checkout', 'order-pay', 'order-received'], true);
}

function is_wc_endpoint_url(string $endpoint = ''): bool
{
    return ShopStub::$page === $endpoint;
}

function get_query_var(string $name, mixed $default = ''): mixed
{
    return $name === 'order-pay' && ShopStub::$page === 'order-pay' ? ShopStub::$queriedId : $default;
}

function get_the_ID(): int
{
    return ShopStub::$queriedId;
}

function get_queried_object_id(): int
{
    return ShopStub::$queriedId;
}

function get_queried_object(): object
{
    $term = new WP_Term();
    $term->term_id = ShopStub::$queriedId;

    return $term;
}

final class WP_Term
{
    public int $term_id = 0;
}

function wp_salt(string $scheme = 'auth'): string
{
    return 'test-salt';
}

function wp_unslash(mixed $value): mixed
{
    return $value;
}

function absint(mixed $value): int
{
    return abs((int) $value);
}

function sanitize_text_field(string $value): string
{
    return trim(strip_tags($value));
}

function sanitize_textarea_field(string $value): string
{
    return trim(strip_tags($value));
}

function esc_html(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES);
}
