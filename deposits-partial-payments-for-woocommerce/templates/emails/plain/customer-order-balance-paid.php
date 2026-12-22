<?php
/**
 * Customer balance payment received email (plain text).
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/emails/plain/customer-order-balance-paid.php.
 *
 * @var WC_Order   $order
 * @var WC_Order[] $balance_orders
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo '= ' . esc_html( wp_strip_all_tags( $email_heading ) ) . " =\n\n";

echo esc_html( wp_strip_all_tags( wptexturize( $email_text ) ) ) . "\n\n";

if ( ! empty( $balance_orders ) ) {
	foreach ( $balance_orders as $balance_order ) {
		$balance_method = $balance_order->get_payment_method_title();
		echo esc_html(
			sprintf(
				/* translators: 1: payment number, 2: amount */
				__( 'Payment %1$s: %2$s', 'deposits-partial-payments-for-woocommerce' ),
				$balance_order->get_order_number(),
				wp_strip_all_tags( wc_price( $balance_order->get_total(), array( 'currency' => $balance_order->get_currency() ) ) )
			)
		);
		if ( $balance_method ) {
			echo ' - ' . esc_html( $balance_method );
		}
		echo "\n";
	}
	echo "\n";
}

echo "****************************************************\n\n";

do_action( 'woocommerce_email_order_details', $order, $sent_to_admin, $plain_text, $email );

echo "\n****************************************************\n\n";

do_action( 'woocommerce_email_order_meta', $order, $sent_to_admin, $plain_text, $email );

do_action( 'woocommerce_email_customer_details', $order, $sent_to_admin, $plain_text, $email );

echo "\n****************************************************\n\n";

if ( $additional_content ) {
	echo esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) );
	echo "\n\n----------------------------------------\n\n";
}

echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) );
