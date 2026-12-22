<?php
/**
 * Customer balance payment received email (HTML).
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/emails/customer-order-balance-paid.php.
 *
 * @var WC_Order   $order
 * @var WC_Order[] $balance_orders
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

do_action( 'woocommerce_email_header', $email_heading, $email );
?>

<?php echo wp_kses_post( wpautop( wptexturize( $email_text ) ) ); ?>

<?php if ( ! empty( $balance_orders ) ) : ?>
	<ul>
		<?php foreach ( $balance_orders as $balance_order ) : ?>
			<li>
				<?php
				$balance_method = $balance_order->get_payment_method_title();
				echo wp_kses_post(
					sprintf(
						/* translators: 1: payment number, 2: amount */
						__( 'Payment %1$s: %2$s', 'deposits-partial-payments-for-woocommerce' ),
						esc_html( $balance_order->get_order_number() ),
						wc_price( $balance_order->get_total(), array( 'currency' => $balance_order->get_currency() ) )
					)
				);
				if ( $balance_method ) {
					echo ' &ndash; ' . esc_html( $balance_method );
				}
				?>
			</li>
		<?php endforeach; ?>
	</ul>
<?php endif; ?>

<?php
do_action( 'woocommerce_email_order_details', $order, $sent_to_admin, $plain_text, $email );

do_action( 'woocommerce_email_order_meta', $order, $sent_to_admin, $plain_text, $email );

do_action( 'woocommerce_email_customer_details', $order, $sent_to_admin, $plain_text, $email );

if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

do_action( 'woocommerce_email_footer', $email );
