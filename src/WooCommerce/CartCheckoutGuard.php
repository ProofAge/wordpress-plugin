<?php

namespace ProofAge\WordPress\WooCommerce;

use ProofAge\WordPress\Support\LocalizedGateTexts;
use ProofAge\WordPress\Support\Options;
use ProofAge\WordPress\Verification\SessionManager;
use WP_Error;

if (! defined('ABSPATH')) {
    exit;
}

final class CartCheckoutGuard
{
    public function __construct(
        private readonly ProductGuard $productGuard,
        private readonly SessionManager $sessionManager,
    ) {
    }

    public function registerHooks(): void
    {
        add_action('woocommerce_check_cart_items', [$this, 'validateCart']);
        add_action('woocommerce_after_checkout_validation', [$this, 'validateCheckout'], 10, 2);
        add_action('woocommerce_store_api_validate_add_to_cart', [$this, 'validateStoreApiAddToCart'], 10, 2);
        add_action('woocommerce_store_api_validate_cart_item', [$this, 'validateStoreApiCartItem'], 10, 2);
        add_action('woocommerce_store_api_checkout_update_order_from_request', [$this, 'validateStoreApiCheckout'], 1);
        add_action('woocommerce_before_pay_action', [$this, 'validatePayAction'], 1);
        add_action('template_redirect', [$this, 'clearAnsweredNotice'], 2);
        // Payment Plugins for Stripe pays an existing order over its own route.
        add_filter('wc_stripe_order_pay_can_process', [$this, 'filterStripeOrderPay'], 20, 2);
        // The Stripe gateway asks here before an AI agent's purchase is charged.
        add_filter('wc_stripe_agentic_approve_order', [$this, 'filterStripeAgentOrder'], 20, 2);
        // PayPal Payments can create an order without WooCommerce's checkout validation, so its
        // buttons are stopped at the first request they make.
        add_action('wc_ajax_ppc-create-order', [$this, 'validatePayPalRequest'], 1);
        add_action('wc_ajax_ppc-approve-order', [$this, 'validatePayPalRequest'], 1);
        add_filter('woocommerce_cart_item_is_purchasable', [$this, 'keepProtectedItemsInCart'], 10, 4);
    }

    public function validateCart(): void
    {
        if (Options::isCheckoutOnly() || $this->sessionManager->isVerified() || ! $this->cartRequiresVerification()) {
            return;
        }

        wc_add_notice(LocalizedGateTexts::get('gate_description', __('Age verification is required before continuing to the cart.', 'proofage-age-verification')), 'error');
    }

    public function validateCheckout(array $data, WP_Error $errors): void
    {
        if ($this->sessionManager->isVerified() || ! $this->cartRequiresVerification()) {
            return;
        }

        $errors->add(
            'proofage_verification_required',
            Options::isCheckoutOnly()
                ? $this->checkoutMessage()
                : LocalizedGateTexts::get('gate_description', __('Age verification is required before checkout.', 'proofage-age-verification'))
        );
    }

    /**
     * The block checkout and the express buttons that use the Store API. With the default stage the
     * cart itself is refused earlier, so this only decides for "Only at checkout".
     *
     * @throws \Exception when the order needs a verification the shopper has not passed.
     */
    public function validateStoreApiCheckout(\WC_Order $order): void
    {
        if (! $this->mustRefuseOrder($order)) {
            return;
        }

        $routeException = \Automattic\WooCommerce\StoreApi\Exceptions\RouteException::class;

        if (class_exists($routeException)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the Store API returns the message as JSON.
            throw new $routeException('proofage_verification_required', $this->checkoutMessage(), 403);
        }

        throw new \Exception(esc_html($this->checkoutMessage()));
    }

    /** Paying for an order that already exists, from its payment link. */
    public function validatePayAction(\WC_Order $order): void
    {
        if ($this->mustRefuseOrder($order)) {
            wc_add_notice($this->checkoutMessage(), 'error');
        }
    }

    public function filterStripeOrderPay(mixed $canPay, mixed $order): mixed
    {
        return $order instanceof \WC_Order && $this->mustRefuseOrder($order) ? false : $canPay;
    }

    /**
     * No shopper is present when an agent buys, so a protected product cannot be verified and the
     * purchase is declined.
     *
     * @param  mixed  $decline  null when the purchase is approved so far.
     */
    public function filterStripeAgentOrder(mixed $decline, mixed $event): mixed
    {
        $resolver = \WC_Stripe_Agentic_Commerce_Product_Resolver::class;

        if ($decline !== null || ! Options::isCheckoutOnly() || ! is_object($event) || ! method_exists($event, 'get_line_items') || ! class_exists($resolver)) {
            return $decline;
        }

        foreach ($event->get_line_items() as $lineItem) {
            $productId = (int) $resolver::resolve_product_id_by_external_reference($lineItem->get_sku_id());

            if ($productId > 0 && $this->productGuard->evaluateProduct($productId)->requiresVerification) {
                return [
                    'code' => 'proofage_verification_required',
                    'reason' => __('This product is age-restricted and can only be bought on the store\'s own checkout.', 'proofage-age-verification'),
                ];
            }
        }

        return $decline;
    }

    /** A refusal left in the session is no longer true once the shopper has verified. */
    public function clearAnsweredNotice(): void
    {
        if (! function_exists('wc_get_notices') || ! isset(WC()->session) || ! Options::isCheckoutOnly() || ! $this->sessionManager->isVerified()) {
            return;
        }

        $notices = wc_get_notices();
        $errors = $notices['error'] ?? [];
        $kept = array_values(array_filter(
            $errors,
            fn (mixed $notice): bool => ! str_contains((string) (is_array($notice) ? ($notice['notice'] ?? '') : $notice), $this->checkoutMessage())
        ));

        if (count($kept) === count($errors)) {
            return;
        }

        $notices['error'] = $kept;
        wc_set_notices(array_filter($notices));
    }

    public function validatePayPalRequest(): void
    {
        if (! Options::isCheckoutOnly() || $this->sessionManager->isVerified() || ! $this->cartRequiresVerification()) {
            return;
        }

        wp_send_json_error([
            'name' => 'proofage_verification_required',
            'message' => $this->checkoutMessage(),
        ], 403);
    }

    public function validateStoreApiAddToCart($product, array $request): void
    {
        if ($this->sessionManager->isVerified() || ! is_object($product) || ! method_exists($product, 'get_id')) {
            return;
        }

        if ($this->productGuard->requiresVerificationBeforeCheckout((int) $product->get_id())) {
            throw new \Exception(esc_html(LocalizedGateTexts::get('gate_description', __('Age verification is required before adding this product to the cart.', 'proofage-age-verification'))));
        }
    }

    public function validateStoreApiCartItem($product, array $item): void
    {
        if ($this->sessionManager->isVerified() || ! is_object($product) || ! method_exists($product, 'get_id')) {
            return;
        }

        if ($this->productGuard->requiresVerificationBeforeCheckout((int) $product->get_id())) {
            throw new \Exception(esc_html(LocalizedGateTexts::get('gate_description', __('Age verification is required before continuing.', 'proofage-age-verification'))));
        }
    }

    public function keepProtectedItemsInCart(bool $isPurchasable, string $cartItemKey, array $cartItem, $product): bool
    {
        if ($this->sessionManager->isVerified()) {
            return $isPurchasable;
        }

        return $this->itemRequiresVerification($cartItem) ? true : $isPurchasable;
    }

    private function mustRefuseOrder(\WC_Order $order): bool
    {
        return Options::isCheckoutOnly()
            && ! $this->sessionManager->isVerified()
            && $this->productGuard->orderRequiresVerification($order);
    }

    private function checkoutMessage(): string
    {
        return __('Your order contains an age-restricted product. Verify your age at checkout before you pay. If you are already there, reload the page.', 'proofage-age-verification');
    }

    private function cartRequiresVerification(): bool
    {
        if (! function_exists('WC')) {
            return false;
        }

        foreach (WC()->cart?->get_cart() ?? [] as $cartItem) {
            if ($this->itemRequiresVerification($cartItem)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $cartItem
     */
    private function itemRequiresVerification(array $cartItem): bool
    {
        $productId = (int) ($cartItem['product_id'] ?? 0);

        if ($productId <= 0) {
            return false;
        }

        return $this->productGuard->evaluateProduct($productId)->requiresVerification;
    }
}
