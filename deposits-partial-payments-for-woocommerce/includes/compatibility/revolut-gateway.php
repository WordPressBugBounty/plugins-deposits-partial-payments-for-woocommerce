<?php
/**
 * Compatibility with Revolut Gateway for WooCommerce
 * Plugin URI: https://wordpress.org/plugins/revolut-gateway-for-woocommerce/
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'Comp_Revolut_Gateway' ) ) {

class Comp_Revolut_Gateway {

    private static $instance = null;

    /**
     * Deposit amount to restore after Revolut's hook.
     *
     * @var float|null
     */
    private $deposit_total_to_restore = null;

    /**
     * WC order ID being processed (guard against re-entrancy).
     *
     * @var int|null
     */
    private $processing_order_id = null;

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {

        add_filter( 'woocommerce_calculated_total', array( $this, 'return_deposit_as_cart_total' ), 9999999, 2 );

        // Priority 299 — fires BEFORE Revolut's woocommerce_checkout_revolut_order_processed at 300.
        add_action( 'woocommerce_checkout_order_processed', array( $this, 'before_revolut_hook' ), 299, 3 );

        // Priority 301 — fires AFTER Revolut's hook, restores the deposit total.
        add_action( 'woocommerce_checkout_order_processed', array( $this, 'after_revolut_hook' ), 301, 3 );
    }


    public function return_deposit_as_cart_total( $cart_total, $cart ) {

        // Never interfere during the checkout order-creation POST.
        // phpcs:disable WordPress.Security.NonceVerification.Missing
        if ( isset( $_POST['revolut_create_wc_order'] ) || isset( $_POST['woocommerce-process-checkout-nonce'] ) ) {
            return $cart_total;
        }
        // phpcs:enable

        if ( ! $this->deposit_is_active() ) {
            return $cart_total;
        }

        $deposit_amount = floatval( WC()->cart->deposit_info['deposit_amount'] );

        if ( $deposit_amount <= 0 || $deposit_amount >= $cart_total ) {
            return $cart_total;
        }

        return $deposit_amount;
    }


    public function before_revolut_hook( $wc_order_id, $posted_data, $wc_order ) {

        // phpcs:disable WordPress.Security.NonceVerification.Missing
        $is_revolut_cc = isset( $_POST['revolut_create_wc_order'] )
            && (bool) wc_clean( wp_unslash( $_POST['revolut_create_wc_order'] ) )
            && isset( $posted_data['payment_method'] )
            && WC_Gateway_Revolut_CC::GATEWAY_ID === $posted_data['payment_method'];
        // phpcs:enable

        if ( ! $is_revolut_cc ) {
            return;
        }

        if ( $wc_order->get_type() !== AWCDP_POST_TYPE ) {
            return;
        }

        $parent_id    = $wc_order->get_parent_id();
        $parent_order = $parent_id ? wc_get_order( $parent_id ) : null;

        if ( ! $parent_order || ! is_a( $parent_order, 'WC_Order' ) ) {
            return;
        }

        $full_total    = (float) $parent_order->get_total();
        $deposit_total = (float) $wc_order->get_total();

        if ( $this->deposit_is_active() ) {
            return;
        }

        if ( $full_total <= 0 || $full_total <= $deposit_total ) {
            return;
        }

        $this->deposit_total_to_restore = $deposit_total;
        $this->processing_order_id      = $wc_order_id;

        $wc_order->set_total( $full_total );
    }

    /*
    public function before_revolut_hook( $wc_order_id, $posted_data, $wc_order ) {

        // Only applies to revolut_cc standard checkout.
        // phpcs:disable WordPress.Security.NonceVerification.Missing
        $is_revolut_cc = isset( $_POST['revolut_create_wc_order'] )
            && (bool) wc_clean( wp_unslash( $_POST['revolut_create_wc_order'] ) )
            && isset( $posted_data['payment_method'] )
            && WC_Gateway_Revolut_CC::GATEWAY_ID === $posted_data['payment_method'];
        // phpcs:enable

        if ( ! $is_revolut_cc ) {
            return;
        }

        // The $wc_order at this point is the AWCDP deposit partial order (type: awcdp_payment).
        // For standard (non-deposit) orders it is a shop_order — nothing to do.
        if ( ! defined( 'AWCDP_POST_TYPE' ) || $wc_order->get_type() !== AWCDP_POST_TYPE ) {
            return;
        }

        // Get the parent order (main shop_order, total = full cart amount).
        $parent_id    = $wc_order->get_parent_id();
        $parent_order = $parent_id ? wc_get_order( $parent_id ) : null;

        if ( ! $parent_order || ! is_a( $parent_order, 'WC_Order' ) ) {
            return;
        }

        $full_total    = (float) $parent_order->get_total();
        $deposit_total = (float) $wc_order->get_total();

        if ( $full_total <= 0 || $full_total <= $deposit_total ) {
            return;
        }

        // Stash the deposit amount so we can restore it afterwards.
        $this->deposit_total_to_restore = $deposit_total;
        $this->processing_order_id      = $wc_order_id;

        // Temporarily make the partial order look like the full-amount order to Revolut.
        $wc_order->set_total( $full_total );
    }
*/

    public function after_revolut_hook( $wc_order_id, $posted_data, $wc_order ) {

        if ( $this->deposit_total_to_restore === null || $this->processing_order_id !== $wc_order_id ) {
            return;
        }

        $wc_order->set_total( $this->deposit_total_to_restore );

        // Clear state.
        $this->deposit_total_to_restore = null;
        $this->processing_order_id      = null;
    }


    private function deposit_is_active() {
        return (
            ! is_null( WC()->cart )
            && isset( WC()->cart->deposit_info['deposit_enabled'] )
            && true === WC()->cart->deposit_info['deposit_enabled']
            && isset( WC()->cart->deposit_info['deposit_amount'] )
            && floatval( WC()->cart->deposit_info['deposit_amount'] ) > 0
        );
    }



}

}

/*
 * Comp_Revolut_Gateway (above) swaps the cart and order totals for Revolut at
 * classic checkout. It has never been started in this plugin (this file was not
 * loaded until the ticket #37653 fix) and it stays off: starting it would change
 * the cart total.
 */
// Comp_Revolut_Gateway::get_instance();

// false: do not autoload. The plugin autoloader (start.php) would look for includes/class-awcdp-revolut-payment-method.php and fatal.
if ( ! class_exists( 'AWCDP_Revolut_Payment_Method', false ) ) {

/**
 * Records the Revolut gateway on a deposit sub-order that Revolut has paid.
 *
 * On the order-pay page Revolut does not submit the WooCommerce pay form, so
 * WooCommerce never sets the payment method on the paid order. Revolut completes
 * the order itself (its process_payment_result AJAX call, its webhook, or its
 * check on page load) and only sets a method for Apple Pay, Google Pay and Pay by
 * Bank. A deposit sub-order then keeps the gateway copied from the parent order at
 * creation, and a later sub-order keeps none, so refunds go to the wrong gateway or
 * fail with "The payment gateway for this order does not exist." (ticket #37653).
 */
class AWCDP_Revolut_Payment_Method {

    private static $instance = null;

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        // Priority 5: before AWCDP_Front_End::awcdp_payment_complete (10) completes the parent order.
        add_action( 'woocommerce_payment_complete', array( $this, 'record_payment_method' ), 5, 2 );
    }

    /**
     * @param int    $order_id       Order that was just paid.
     * @param string $transaction_id Transaction id passed to payment_complete(); Revolut passes its order id.
     */
    public function record_payment_method( $order_id, $transaction_id = '' ) {
        if ( ! defined( 'AWCDP_POST_TYPE' ) ) {
            return;
        }

        $order = wc_get_order( $order_id );
        if ( ! $order || $order->get_type() !== AWCDP_POST_TYPE ) {
            return;
        }

        $revolut_gateways = $this->revolut_gateway_ids();
        $posted_gateway   = $this->posted_gateway_id( $revolut_gateways );
        $current_gateway  = $order->get_payment_method();
        // Keep a Revolut method already on the order, unless Revolut's request names another one:
        // a sub-order can be pre-filled with the parent's Revolut method at block checkout.
        if ( in_array( $current_gateway, $revolut_gateways, true ) && ( '' === $posted_gateway || $posted_gateway === $current_gateway ) ) {
            return;
        }

        if ( '' === (string) $transaction_id ) {
            $transaction_id = $order->get_transaction_id();
        }

        if ( ! $this->is_paid_by_revolut( $order->get_id(), $transaction_id ) ) {
            return;
        }

        $gateway = $this->get_gateway( '' !== $posted_gateway ? $posted_gateway : 'revolut_cc' );
        if ( ! $gateway ) {
            return;
        }

        $order->set_payment_method( $gateway );
        $order->save();

        // The deposit pays for a parent that has not been paid yet: show the same
        // gateway on the parent, so the deposit emails name the method used.
        if ( 'deposit' !== $order->get_meta( '_awcdp_deposits_payment_type', true ) ) {
            return;
        }

        $parent = wc_get_order( $order->get_parent_id() );
        if ( ! $parent || '' !== (string) $parent->get_transaction_id() || in_array( $parent->get_payment_method(), $revolut_gateways, true ) ) {
            return;
        }

        $parent->set_payment_method( $gateway );
        $parent->save();
    }

    private function revolut_gateway_ids() {
        if ( defined( 'WC_REVOLUT_GATEWAYS' ) && is_array( WC_REVOLUT_GATEWAYS ) ) {
            return WC_REVOLUT_GATEWAYS;
        }
        return array( 'revolut', 'revolut_cc', 'revolut_pay', 'revolut_pay_by_bank', 'revolut_payment_request' );
    }

    /**
     * True when Revolut has an order recorded for this WooCommerce order, or when
     * the transaction id is a Revolut order id.
     */
    private function is_paid_by_revolut( $order_id, $transaction_id ) {
        global $wpdb;

        $table = $wpdb->prefix . 'wc_revolut_orders';
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
            return false;
        }

        $found = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE wc_order_id = %d", $order_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        if ( $found ) {
            return true;
        }

        $uuid = strtolower( (string) $transaction_id );
        if ( ! preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $uuid ) ) {
            return false;
        }

        $found = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE order_id = UNHEX(REPLACE(%s, '-', ''))", $uuid ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        return (bool) $found;
    }

    /**
     * The Revolut gateway named in Revolut's process_payment_result request, or ''.
     * A webhook or page-load completion carries no gateway; the card gateway is recorded then.
     */
    private function posted_gateway_id( $revolut_gateways ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Revolut verified its nonce before completing the payment.
        $posted = isset( $_POST['revolut_gateway'] ) ? wc_clean( wp_unslash( $_POST['revolut_gateway'] ) ) : '';
        return ( '' !== $posted && in_array( $posted, $revolut_gateways, true ) ) ? $posted : '';
    }

    private function get_gateway( $gateway_id ) {
        if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
            return null;
        }
        $gateways = WC()->payment_gateways()->payment_gateways();
        return isset( $gateways[ $gateway_id ] ) ? $gateways[ $gateway_id ] : null;
    }
}

}

AWCDP_Revolut_Payment_Method::get_instance();

// false: do not autoload (see above).
if ( ! class_exists( 'AWCDP_Revolut_Express_Amount', false ) ) {

/**
 * Makes Revolut's express checkout charge the deposit, not the full cart total.
 *
 * Apple Pay / Google Pay and Revolut Pay express buttons create the Revolut order
 * from the cart total (or, for Revolut Pay, the cart subtotal plus shipping) and
 * Revolut skips the step that later sets the amount to the WooCommerce order
 * total. With a deposit in the cart the shopper was charged the full amount, and
 * the deposit order went on-hold with "Difference detected between order and
 * payment total" (ticket #37653).
 *
 * Only Revolut's express AJAX requests are changed, and only what they read:
 * the cart totals themselves are not changed, so the cart, checkout and order
 * creation keep the full total.
 */
class AWCDP_Revolut_Express_Amount {

    private static $instance = null;

    /**
     * Revolut express AJAX endpoints that read the cart total.
     * They create or update the Revolut order, or return the total shown in the payment sheet.
     */
    private $total_endpoints = array(
        'revolut_payment_request_get_express_checkout_params',
        'revolut_payment_request_cancel_order',
        'revolut_payment_request_add_to_cart',
        'revolut_payment_request_get_shipping_options',
        'revolut_payment_request_update_shipping_method',
        'revolut_payment_request_update_payment_total',
    );

    /**
     * True while WC()->cart->calculate_totals() runs: the deposit is being worked out then.
     */
    private $calculating = false;

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        foreach ( $this->total_endpoints as $endpoint ) {
            // Priority 1: before Revolut's own handler (10).
            add_action( 'wc_ajax_' . $endpoint, array( $this, 'start' ), 1 );
        }
        // Revolut Pay express sets its amount from the cart subtotal plus its own shipping.
        add_action( 'wc_ajax_revolut_payment_request_update_payment_total', array( $this, 'start_subtotal' ), 1 );
    }

    public function start() {
        if ( ! function_exists( 'WC' ) || is_null( WC()->cart ) ) {
            return;
        }

        add_action( 'woocommerce_before_calculate_totals', array( $this, 'calculation_started' ), 1 );
        add_action( 'woocommerce_after_calculate_totals', array( $this, 'calculation_ended' ), 9999 );
        add_filter( 'woocommerce_cart_get_total', array( $this, 'deposit_as_total' ), 9999 );

        // The deposit is worked out when the cart totals are calculated.
        if ( ! isset( WC()->cart->deposit_info ) ) {
            WC()->cart->calculate_totals();
        }
    }

    public function start_subtotal() {
        if ( ! function_exists( 'WC' ) || is_null( WC()->cart ) ) {
            return;
        }
        add_filter( 'woocommerce_cart_get_subtotal', array( $this, 'deposit_as_subtotal' ), 9999 );
        add_filter( 'woocommerce_cart_get_subtotal_tax', array( $this, 'zero_subtotal_tax' ), 9999 );
    }

    public function calculation_started() {
        $this->calculating = true;
    }

    public function calculation_ended() {
        $this->calculating = false;
    }

    /**
     * @param float $total Cart total.
     * @return float The deposit when the cart holds one.
     */
    public function deposit_as_total( $total ) {
        $deposit = $this->cart_deposit( $total );
        return null === $deposit ? $total : $deposit;
    }

    /**
     * Revolut Pay express charges subtotal + subtotal tax + the shipping chosen in Revolut.
     * The deposit holds all of the shipping (AWCDP_Front_End::awcdp_calculated_total), so the
     * deposit without its shipping takes the place of subtotal + subtotal tax.
     *
     * @param float $subtotal Cart subtotal.
     * @return float
     */
    public function deposit_as_subtotal( $subtotal ) {
        $deposit = $this->cart_deposit( $this->raw_total() );
        if ( null === $deposit ) {
            return $subtotal;
        }

        $breakdown = isset( WC()->cart->deposit_info['deposit_breakdown'] ) ? (array) WC()->cart->deposit_info['deposit_breakdown'] : array();
        $shipping  = ( isset( $breakdown['shipping'] ) ? (float) $breakdown['shipping'] : 0 ) + ( isset( $breakdown['shipping_taxes'] ) ? (float) $breakdown['shipping_taxes'] : 0 );

        return max( 0, $deposit - $shipping );
    }

    /**
     * @param float $tax Cart subtotal tax.
     * @return float 0 when deposit_as_subtotal() already includes it.
     */
    public function zero_subtotal_tax( $tax ) {
        return null === $this->cart_deposit( $this->raw_total() ) ? $tax : 0;
    }

    /**
     * The stored cart total, without the woocommerce_cart_get_total filter.
     */
    private function raw_total() {
        $totals = WC()->cart->get_totals();
        return isset( $totals['total'] ) ? (float) $totals['total'] : 0;
    }

    /**
     * @param float $total Full cart total.
     * @return float|null The deposit, or null when the cart has no deposit to pay.
     */
    private function cart_deposit( $total ) {
        if ( $this->calculating || is_null( WC()->cart ) ) {
            return null;
        }

        $info = isset( WC()->cart->deposit_info ) ? WC()->cart->deposit_info : array();
        if ( empty( $info['deposit_enabled'] ) || true !== $info['deposit_enabled'] || ! isset( $info['deposit_amount'] ) ) {
            return null;
        }

        $deposit = (float) $info['deposit_amount'];
        if ( $deposit <= 0 || $deposit >= (float) $total ) {
            return null;
        }

        return $deposit;
    }
}

}

AWCDP_Revolut_Express_Amount::get_instance();