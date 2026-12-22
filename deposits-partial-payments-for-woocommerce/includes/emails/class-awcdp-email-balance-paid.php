<?php
/**
 * Customer Balance Payment email
 *
 * Receipt sent to the customer when the balance (second payment) of a deposit
 * order is paid and the parent order becomes fully paid.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'AWCDP_Email_Balance_Paid' ) ) {

	class AWCDP_Email_Balance_Paid extends WC_Email {

		/**
		 * The balance sub-orders paid, set by trigger().
		 *
		 * @var WC_Order[]
		 */
		public $balance_orders = array();

		public function __construct() {
			$this->id             = 'awcdp_balance_paid';
			$this->title          = __( 'Acowebs balance payment received', 'deposits-partial-payments-for-woocommerce' );
			$this->description    = __( 'This email is sent to the customer when the remaining balance of a deposit order is paid', 'deposits-partial-payments-for-woocommerce' );
			$this->customer_email = true;

			$this->template_html  = 'emails/customer-order-balance-paid.php';
			$this->template_plain = 'emails/plain/customer-order-balance-paid.php';

			$this->placeholders = array(
				'{order_date}'     => '',
				'{order_number}'   => '',
				'{balance_amount}' => '',
			);

			// The parent order becomes fully paid when the balance is paid.
			add_action( 'woocommerce_order_status_partially-paid_to_processing_notification', array( $this, 'trigger' ), 10, 2 );
			add_action( 'woocommerce_order_status_partially-paid_to_completed_notification', array( $this, 'trigger' ), 10, 2 );

			parent::__construct();
			$this->template_base = AWCDP_PLUGIN_PATH . '/templates/';
		}

		/**
		 * Returns the balance sub-orders of a parent order when all of them are paid,
		 * otherwise an empty array. When the admin moves the parent out of
		 * partially-paid by hand, the balance sub-order is still unpaid at this
		 * point, so no receipt is sent for a payment that did not happen.
		 */
		function get_paid_balance_orders( $order ) {
			if ( $order->get_meta( '_awcdp_deposits_order_has_deposit', true ) !== 'yes' ) {
				return array();
			}
			$schedule = $order->get_meta( '_awcdp_deposits_payment_schedule', true );
			if ( ! is_array( $schedule ) ) {
				return array();
			}
			$balance_orders = array();
			foreach ( $schedule as $payment ) {
				if ( ! isset( $payment['type'], $payment['id'] ) || $payment['type'] === 'deposit' ) {
					continue;
				}
				$balance = wc_get_order( $payment['id'] );
				if ( ! $balance || ! $balance->has_status( 'completed' ) ) {
					return array();
				}
				$balance_orders[] = $balance;
			}
			return $balance_orders;
		}

		function trigger( $order_id, $order = false ) {

			$this->setup_locale();

			if ( $order_id && ! is_a( $order, 'WC_Order' ) ) {
				$order = wc_get_order( $order_id );
			}

			if ( is_a( $order, 'WC_Order' ) && $order->get_type() !== AWCDP_POST_TYPE ) {
				$this->balance_orders = $this->get_paid_balance_orders( $order );

				if ( ! empty( $this->balance_orders ) ) {
					$this->object    = $order;
					$this->recipient = $order->get_billing_email();

					$amount = 0;
					foreach ( $this->balance_orders as $balance ) {
						$amount += floatval( $balance->get_total() );
					}

					$this->placeholders['{order_date}']     = wc_format_datetime( $order->get_date_created() );
					$this->placeholders['{order_number}']   = $order->get_order_number();
					$this->placeholders['{balance_amount}'] = wp_strip_all_tags( wc_price( $amount, array( 'currency' => $order->get_currency() ) ) );

					if ( $this->is_enabled() && $this->get_recipient() ) {
						$this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
					}
				}
			}

			$this->restore_locale();
		}

		/**
		 * Translate one of this email's own settings into the order language with WPML.
		 * WooCommerce Multilingual only translates the subject and the heading, so
		 * email_text is translated here. Without WPML, or when the order has no
		 * language, the text is returned unchanged.
		 */
		function translate_option_text( $text, $key ) {
			if ( empty( $text ) || ! is_a( $this->object, 'WC_Order' ) ) {
				return $text;
			}
			$lang = $this->object->get_meta( 'wpml_language', true );
			if ( ! $lang ) {
				return $text;
			}
			return apply_filters(
				'wpml_translate_single_string',
				$text,
				'admin_texts_woocommerce_' . $this->id . '_settings',
				'[woocommerce_' . $this->id . '_settings]' . $key,
				$lang
			);
		}

		function get_email_text() {
			$text = $this->get_option( 'email_text', $this->get_default_email_text() );
			$text = $this->translate_option_text( $text, 'email_text' );
			return $this->format_string( $text );
		}

		public function get_default_heading() {
			return esc_html__( 'Thank you for your payment', 'deposits-partial-payments-for-woocommerce' );
		}

		public function get_default_subject() {
			return esc_html__( 'Your {site_title} balance payment for order {order_number} has been received', 'deposits-partial-payments-for-woocommerce' );
		}

		public function get_default_email_text() {
			return esc_html__( 'We have received your balance payment of {balance_amount}. Your order is now fully paid.', 'deposits-partial-payments-for-woocommerce' );
		}

		function get_template_args( $plain_text ) {
			return array(
				'order'              => $this->object,
				'balance_orders'     => $this->balance_orders,
				'email_heading'      => $this->get_heading(),
				'additional_content' => version_compare( WOOCOMMERCE_VERSION, '3.7.0', '<' ) ? '' : $this->get_additional_content(),
				'email_text'         => $this->get_email_text(),
				'plain_text'         => $plain_text,
				'sent_to_admin'      => false,
				'email'              => $this,
			);
		}

		function get_content_html() {
			ob_start();
			wc_get_template( $this->template_html, $this->get_template_args( false ), '', $this->template_base );
			return ob_get_clean();
		}

		function get_content_plain() {
			ob_start();
			wc_get_template( $this->template_plain, $this->get_template_args( true ), '', $this->template_base );
			return ob_get_clean();
		}

		function init_form_fields() {

			$placeholder_text = sprintf( wp_kses( __( 'Placeholders available : %s', 'deposits-partial-payments-for-woocommerce' ), array( 'code' => array() ) ), '<code>' . esc_html( implode( ', ', array_keys( $this->placeholders ) ) ) . '</code>' );

			$this->form_fields = array(
				'enabled'            => array(
					'title'   => esc_html__( 'Enable/disable', 'deposits-partial-payments-for-woocommerce' ),
					'type'    => 'checkbox',
					'label'   => esc_html__( 'Enable this email notification', 'deposits-partial-payments-for-woocommerce' ),
					'default' => 'yes',
				),
				'subject'            => array(
					'title'       => esc_html__( 'Subject', 'deposits-partial-payments-for-woocommerce' ),
					'type'        => 'text',
					'description' => $placeholder_text,
					'placeholder' => $this->get_default_subject(),
					'default'     => $this->get_default_subject(),
				),
				'heading'            => array(
					'title'       => esc_html__( 'Email heading', 'deposits-partial-payments-for-woocommerce' ),
					'type'        => 'text',
					'description' => $placeholder_text,
					'placeholder' => $this->get_default_heading(),
					'default'     => $this->get_default_heading(),
				),
				'email_text'         => array(
					'title'       => esc_html__( 'Email text', 'deposits-partial-payments-for-woocommerce' ),
					'type'        => 'textarea',
					'description' => $placeholder_text,
					'placeholder' => $this->get_default_email_text(),
					'default'     => $this->get_default_email_text(),
					'css'         => 'width:400px; height: 50px;',
				),
				'additional_content' => array(
					'title'       => esc_html__( 'Additional content', 'deposits-partial-payments-for-woocommerce' ),
					'type'        => 'textarea',
					'description' => esc_html__( 'Text to appear below the main email content.', 'deposits-partial-payments-for-woocommerce' ) . ' ' . $placeholder_text,
					'placeholder' => esc_html__( 'N/A', 'woocommerce' ),
					'default'     => $this->get_default_additional_content(),
					'css'         => 'width:400px; height: 50px;',
				),
				'email_type'         => array(
					'title'   => esc_html__( 'Email type', 'deposits-partial-payments-for-woocommerce' ),
					'type'    => 'select',
					'default' => 'html',
					'class'   => 'email_type',
					'options' => array(
						'plain'     => esc_html__( 'Plain text', 'deposits-partial-payments-for-woocommerce' ),
						'html'      => esc_html__( 'HTML', 'deposits-partial-payments-for-woocommerce' ),
						'multipart' => esc_html__( 'Multipart', 'deposits-partial-payments-for-woocommerce' ),
					),
				),
			);
		}
	}
}

return new AWCDP_Email_Balance_Paid();
