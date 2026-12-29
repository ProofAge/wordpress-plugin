<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ProofAge\WordPress\Frontend\Gatekeeper;
use ProofAge\WordPress\Support\Options;
use ProofAge\WordPress\Verification\RulesEngine;
use ProofAge\WordPress\Verification\SessionManager;
use ProofAge\WordPress\Verification\StateRepository;
use ProofAge\WordPress\WooCommerce\CartCheckoutGuard;
use ProofAge\WordPress\Support\Connection;
use ProofAge\WordPress\WooCommerce\OrderVerificationDetails;
use ProofAge\WordPress\WooCommerce\ProductGuard;

/**
 * "Only at checkout": protected products can be viewed and put in the cart, and nobody can pay for
 * them without a verification, whichever way the order is made.
 */
final class CheckoutOnlyTest extends TestCase
{
    private const BLADES = 10;
    private const COMB = 20;
    private const BLADES_CATEGORY = 5;

    protected function setUp(): void
    {
        WpStub::reset();
        ShopStub::reset();
        ShopStub::$productCategories[self::BLADES] = [self::BLADES_CATEGORY];
        $this->useStage('checkout');
    }

    // The setting

    public function testANewInstallationAsksAtCheckout(): void
    {
        self::assertSame('checkout', Options::defaults()['wc_verification_stage']);

        WpStub::$options = [];
        self::assertTrue(Options::isCheckoutOnly());

        WpStub::$options[Options::OPTION_KEY] = Options::defaults();
        self::assertTrue(Options::isCheckoutOnly());
    }

    public function testASiteFromBeforeTheSettingKeepsItsProductPagesGuarded(): void
    {
        $settings = Options::defaults();
        unset($settings['wc_verification_stage']);
        WpStub::$options[Options::OPTION_KEY] = $settings;

        self::assertSame('product', Options::get('wc_verification_stage'));
        self::assertFalse($this->productGuard()->requiresVerificationBeforeCheckout(self::COMB));
        self::assertFalse(Options::isCheckoutOnly());
    }

    public function testUpdatingASiteThatNeverSavedItsSettingsKeepsItsProductPagesGuarded(): void
    {
        // A connected subsite of a network: the settings row was never written there.
        WpStub::$options = [Connection::OPTION_KEY => ['api_key' => 'x']];
        Options::migrate();

        self::assertSame('product', Options::get('wc_verification_stage'));
        self::assertSame(24, WpStub::$options[Options::OPTION_KEY]['session_ttl_hours']);
    }

    public function testUpdatingWritesTheStageIntoOldSettingsOnce(): void
    {
        $settings = Options::defaults();
        unset($settings['wc_verification_stage']);
        $settings['protected_product_ids'] = [self::BLADES];
        WpStub::$options = [Options::OPTION_KEY => $settings];
        Options::migrate();

        self::assertSame('product', WpStub::$options[Options::OPTION_KEY]['wc_verification_stage']);
        self::assertSame([self::BLADES], WpStub::$options[Options::OPTION_KEY]['protected_product_ids']);

        // The owner changes it later; the next request must not undo that.
        WpStub::$options[Options::OPTION_KEY]['wc_verification_stage'] = 'checkout';
        Options::migrate();
        self::assertTrue(Options::isCheckoutOnly());
    }

    public function testUpdatingDoesNotSwitchOffRulesSavedByAnEarlyVersion(): void
    {
        // Early versions had no on/off switch per rule: a list of ids meant "on".
        WpStub::$options = [Options::OPTION_KEY => ['protected_product_ids' => [self::BLADES]]];
        Options::migrate();

        self::assertTrue(Options::get('protect_wc_products_enabled'));
        self::assertSame('product', Options::get('wc_verification_stage'));
    }

    public function testALaterUpdateLeavesAConnectedNewSiteAlone(): void
    {
        WpStub::$options = [Options::VERSION_OPTION_KEY => '0.5.0-older', Connection::OPTION_KEY => ['api_key' => 'x']];
        Options::migrate();

        self::assertTrue(Options::isCheckoutOnly());
    }

    public function testMigratingANewSiteLeavesTheDefault(): void
    {
        WpStub::$options = [];
        Options::migrate();
        self::assertTrue(Options::isCheckoutOnly());

        WpStub::$options = [Options::OPTION_KEY => Options::defaults()];
        Options::migrate();
        self::assertTrue(Options::isCheckoutOnly());
    }

    public function testSavingOtherSettingsKeepsTheStage(): void
    {
        self::assertSame('checkout', Options::sanitize(['launch_mode' => 'iframe'])['wc_verification_stage']);

        $this->useStage('product');
        self::assertSame('product', Options::sanitize(['launch_mode' => 'iframe'])['wc_verification_stage']);
    }

    public function testAnUnknownStageFallsBackToTheStricterOne(): void
    {
        $this->useStage('later');

        self::assertSame('product', Options::get('wc_verification_stage'));
    }

    public function testSiteWideProtectionWinsOverCheckoutOnly(): void
    {
        $this->useStage('checkout', ['site_enabled' => true]);

        self::assertFalse(Options::isCheckoutOnly());
    }

    // Before checkout: the default stage keeps guarding, "only at checkout" does not

    /** @return array<string, array{string, bool}> */
    public static function stages(): array
    {
        return [
            'product page stage' => ['product', false],
            'checkout stage' => ['checkout', true],
        ];
    }

    #[DataProvider('stages')]
    public function testAddToCart(string $stage, bool $allowed): void
    {
        $this->useStage($stage);

        self::assertSame($allowed, $this->productGuard()->validateAddToCart(true, self::BLADES));
        self::assertSame($allowed, $this->productGuard()->filterPurchasable(true, new WC_Product(self::BLADES)));
        self::assertTrue($this->productGuard()->validateAddToCart(true, self::COMB));
    }

    #[DataProvider('stages')]
    public function testLoopButtonAndProductNotice(string $stage, bool $untouched): void
    {
        $this->useStage($stage);
        ShopStub::$queriedId = self::BLADES;

        $link = '<a href="?add-to-cart=10">Add</a>';
        self::assertSame($untouched, $this->productGuard()->decorateLoopAddToCartLink($link, new WC_Product(self::BLADES), []) === $link);

        ob_start();
        $this->productGuard()->renderProductNotice();
        self::assertSame($untouched, ob_get_clean() === '');
    }

    #[DataProvider('stages')]
    public function testCartIsNotBlocked(string $stage, bool $open): void
    {
        $this->useStage($stage);
        $this->putInCart(self::BLADES);

        $this->cartGuard()->validateCart();

        self::assertSame($open, ShopStub::$notices === []);
    }

    #[DataProvider('stages')]
    public function testStoreApiCart(string $stage, bool $open): void
    {
        $this->useStage($stage);
        $threw = 0;

        foreach (['validateStoreApiAddToCart', 'validateStoreApiCartItem'] as $method) {
            try {
                $this->cartGuard()->{$method}(new WC_Product(self::BLADES), []);
            } catch (Exception) {
                $threw++;
            }
        }

        self::assertSame($open ? 0 : 2, $threw);
    }

    // Pages

    /** @return array<string, array{string, string, bool}> */
    public static function pages(): array
    {
        return [
            'default: product page' => ['product', 'product', true],
            'default: category page' => ['product', 'category', true],
            'default: cart' => ['product', 'cart', true],
            'default: checkout' => ['product', 'checkout', true],
            'checkout only: product page' => ['checkout', 'product', false],
            'checkout only: category page' => ['checkout', 'category', false],
            'checkout only: cart' => ['checkout', 'cart', false],
            'checkout only: checkout' => ['checkout', 'checkout', true],
        ];
    }

    #[DataProvider('pages')]
    public function testWhichPagesAreGated(string $stage, string $page, bool $gated): void
    {
        $this->useStage($stage);
        $this->putInCart(self::BLADES);
        ShopStub::$page = $page;
        ShopStub::$queriedId = $page === 'category' ? self::BLADES_CATEGORY : self::BLADES;

        self::assertSame($gated, $this->gatekeeper()->requestRequiresVerification());
    }

    public function testAnOrdinaryOrderIsNotAskedToVerify(): void
    {
        $this->putInCart(self::COMB);
        ShopStub::$page = 'checkout';

        self::assertFalse($this->gatekeeper()->requestRequiresVerification());

        $errors = new CheckoutErrors();
        $this->cartGuard()->validateCheckout([], $errors);
        self::assertSame([], $errors->codes);
    }

    public function testAProtectedPageStaysProtected(): void
    {
        $this->useStage('checkout', ['protect_wp_pages_enabled' => true, 'protected_page_ids' => [77]]);
        ShopStub::$page = 'page';
        ShopStub::$queriedId = 77;

        self::assertTrue($this->gatekeeper()->requestRequiresVerification());
    }

    public function testThePaymentPageOfAnOrderWithAProtectedProductIsGated(): void
    {
        ShopStub::$orders = [1 => new WC_Order([self::COMB, self::BLADES]), 2 => new WC_Order([self::COMB])];
        ShopStub::$page = 'order-pay';

        ShopStub::$queriedId = 1;
        self::assertTrue($this->gatekeeper()->requestRequiresVerification());

        ShopStub::$queriedId = 2;
        self::assertFalse($this->gatekeeper()->requestRequiresVerification());
    }

    public function testAnUnrelatedCartDoesNotGateAnOrdersOwnPages(): void
    {
        $this->putInCart(self::BLADES);
        ShopStub::$orders = [2 => new WC_Order([self::COMB])];
        ShopStub::$queriedId = 2;

        foreach (['order-pay', 'order-received'] as $page) {
            ShopStub::$page = $page;
            self::assertFalse($this->gatekeeper()->requestRequiresVerification(), $page);
        }

        $this->useStage('product');
        ShopStub::$page = 'order-pay';
        self::assertTrue($this->gatekeeper()->requestRequiresVerification(), 'the earlier behaviour is unchanged');
    }

    // Paying

    public function testTheStripePluginsOwnOrderPaymentIsRefused(): void
    {
        self::assertFalse($this->cartGuard()->filterStripeOrderPay(true, new WC_Order([self::BLADES])));
        self::assertTrue($this->cartGuard()->filterStripeOrderPay(true, new WC_Order([self::COMB])));
        self::assertFalse($this->cartGuard()->filterStripeOrderPay(false, new WC_Order([self::COMB])));

        ShopStub::verifyVisitor();
        self::assertTrue($this->cartGuard()->filterStripeOrderPay(true, new WC_Order([self::BLADES])));
    }

    public function testAnAgentCannotBuyWithoutAShopperPresent(): void
    {
        $guard = $this->productGuard();
        self::assertTrue($guard->filterPurchasable(true, new WC_Product(self::BLADES)));

        $guard->refuseUnattendedPurchases();
        self::assertFalse($guard->filterPurchasable(true, new WC_Product(self::BLADES)));
        self::assertTrue($guard->filterPurchasable(true, new WC_Product(self::COMB)));

        self::assertNull($this->cartGuard()->filterStripeAgentOrder(null, new AgentOrder([self::COMB])));
        self::assertSame('proofage_verification_required', $this->cartGuard()->filterStripeAgentOrder(null, new AgentOrder([self::COMB, self::BLADES]))['code']);
    }

    public function testTheRefusalIsNotShownAgainOnceVerified(): void
    {
        $this->cartGuard()->validatePayAction(new WC_Order([self::BLADES]));
        wc_add_notice('Another error', 'error');

        $this->cartGuard()->clearAnsweredNotice();
        self::assertCount(2, ShopStub::$notices);

        ShopStub::verifyVisitor();
        $this->cartGuard()->clearAnsweredNotice();
        self::assertSame(['Another error'], array_column(ShopStub::$notices, 'message'));
    }

    public function testVerifyingOnThePaymentPageIsRecordedOnTheOrder(): void
    {
        $details = new OrderVerificationDetails($this->productGuard(), $this->sessions());
        $order = new WC_Order([self::BLADES]);
        $order->meta['_proofage_verification_status'] = 'not_verified';

        $details->capturePaymentPageMeta($order);
        self::assertSame('not_verified', $order->meta['_proofage_verification_status']);

        ShopStub::verifyVisitor();
        $details->capturePaymentPageMeta($order);
        self::assertSame('approved', $order->meta['_proofage_verification_status']);
    }

    public function testClassicCheckoutIsRefused(): void
    {
        $this->putInCart(self::BLADES);
        $errors = new CheckoutErrors();

        $this->cartGuard()->validateCheckout([], $errors);

        self::assertSame(['proofage_verification_required'], $errors->codes);
    }

    public function testStoreApiCheckoutIsRefused(): void
    {
        $this->cartGuard()->validateStoreApiCheckout(new WC_Order([self::COMB]));

        $this->expectException(Exception::class);
        $this->cartGuard()->validateStoreApiCheckout(new WC_Order([self::BLADES]));
    }

    public function testPayingForAnExistingOrderIsRefused(): void
    {
        $this->cartGuard()->validatePayAction(new WC_Order([self::COMB]));
        self::assertSame([], ShopStub::$notices);

        $this->cartGuard()->validatePayAction(new WC_Order([self::BLADES]));
        self::assertSame('error', ShopStub::$notices[0]['type']);
    }

    public function testPayPalButtonsCannotCreateAnOrder(): void
    {
        $this->putInCart(self::COMB);
        $this->cartGuard()->validatePayPalRequest();

        $this->putInCart(self::BLADES);

        try {
            $this->cartGuard()->validatePayPalRequest();
            self::fail('The PayPal request was let through.');
        } catch (JsonResponseSent $response) {
            self::assertSame(403, $response->status);
            self::assertNotSame('', $response->data['message']);
        }
    }

    public function testAVerifiedShopperPaysNormally(): void
    {
        ShopStub::verifyVisitor();
        $this->putInCart(self::BLADES);
        ShopStub::$page = 'checkout';
        $errors = new CheckoutErrors();

        $this->cartGuard()->validateCheckout([], $errors);
        $this->cartGuard()->validateStoreApiCheckout(new WC_Order([self::BLADES]));
        $this->cartGuard()->validatePayAction(new WC_Order([self::BLADES]));
        $this->cartGuard()->validatePayPalRequest();

        self::assertSame([], $errors->codes);
        self::assertSame([], ShopStub::$notices);
    }

    /** @param  array<string, mixed>  $extra */
    private function useStage(string $stage, array $extra = []): void
    {
        WpStub::$options[Options::OPTION_KEY] = array_replace([
            'protect_wc_categories_enabled' => true,
            'protected_category_ids' => [self::BLADES_CATEGORY],
            'wc_verification_stage' => $stage,
        ], $extra);
    }

    private function putInCart(int ...$productIds): void
    {
        ShopStub::$cart = array_map(static fn (int $id): array => ['product_id' => $id], $productIds);
    }

    private function sessions(): SessionManager
    {
        return new SessionManager(new StateRepository());
    }

    private function productGuard(): ProductGuard
    {
        return new ProductGuard(new RulesEngine(), $this->sessions());
    }

    private function cartGuard(): CartCheckoutGuard
    {
        return new CartCheckoutGuard($this->productGuard(), $this->sessions());
    }

    private function gatekeeper(): Gatekeeper
    {
        return new Gatekeeper(new RulesEngine(), $this->sessions());
    }
}

/** The two calls the plugin makes on the Stripe gateway's finalize event. */
final class AgentOrder
{
    /** @param  array<int, int>  $productIds */
    public function __construct(private array $productIds)
    {
    }

    /** @return array<int, object> */
    public function get_line_items(): array
    {
        return array_map(static fn (int $id): object => new class ($id) {
            public function __construct(private int $id)
            {
            }

            public function get_sku_id(): string
            {
                return (string) $this->id;
            }
        }, $this->productIds);
    }
}

final class CheckoutErrors extends WP_Error
{
    /** @var array<int, string> */
    public array $codes = [];

    public function add(string $code, string $message): void
    {
        $this->codes[] = $code;
    }
}
