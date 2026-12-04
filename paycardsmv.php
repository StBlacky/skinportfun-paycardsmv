<?php
/*
  Plugin Name: visa/mc/ips payment woocommerce multicurrency GBP/EUR/USD/RUB
  Plugin URI: https://github.com/StBlacky/skinportfun-paycardsmv
  Description: APPEX / Universal API (payment/init, MD5 signatures).
  Version: 1.3.8
  Author: StB
  Author URI:
  Text Domain: paycardsmv
  Domain Path: /languages
  GitHub Plugin URI: https://github.com/StBlacky/skinportfun-paycardsmv
  Primary Branch: main
 */

add_action( 'init', 'mygate_load_textdomain' );

if ( ! function_exists( 'mygate_load_textdomain' ) ) :
	function mygate_load_textdomain() {
		load_plugin_textdomain( 'paycardsmv', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	}
endif;

if ( ! class_exists( 'WC_MYGATEWAY' ) ) {
	add_action( 'plugins_loaded', 'init_mygate' );

	function init_mygate() {
		if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
			return;
		}

		class WC_MYGATEWAY extends WC_Payment_Gateway {
			const CURRENCIES = array( 'KZT', 'EUR', 'USD', 'RUB' );

			public function __construct() {
				$this->id                 = 'mygate';
				$this->has_fields         = true;
				$this->method_title       = 'mygate';
				$this->method_description = 'APPEX Universal API';

				$this->init_form_fields();
				$this->init_settings();

				$this->title       = $this->get_option( 'title' );
				$this->description = $this->get_option( 'description' );

				add_action( 'woocommerce_api_' . $this->id . '_check', array( $this, 'check_order' ) );
				add_action( 'woocommerce_api_' . $this->id . '_pay', array( $this, 'paid_order' ) );
				add_action( 'woocommerce_api_' . $this->id . '_start', array( $this, 'start_payment' ) );
				add_action( 'woocommerce_receipt_' . $this->id, array( $this, 'receipt_page' ) );
				add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
			}

			public function admin_options() {
				?>
				<h3>mygate</h3>
				<p><?php esc_html_e( 'Universal API: set payment URL to …/api/payment/init. This merchant signs with MD5 (cabinet setting; PDF examples show HMAC-SHA256). Email and phone are taken from the WooCommerce order (required by the gateway).', 'paycardsmv' ); ?></p>
				<table class="form-table">
					<?php $this->generate_settings_html(); ?>
				</table>
				<p><?php esc_html_e( 'URL of check payment page', 'paycardsmv' ); ?> (checkURL): <code><?php echo esc_html( home_url( '/wc-api/' . $this->id . '_check' ) ); ?></code></p>
				<p><?php esc_html_e( 'URL of payment confirmation page', 'paycardsmv' ); ?> (payURL): <code><?php echo esc_html( home_url( '/wc-api/' . $this->id . '_pay' ) ); ?></code></p>
				<p><?php esc_html_e( 'Please place 2 shortcodes on the return page (backURL):', 'paycardsmv' ); ?><br/><b>[mygate_return_success]</b><br/><b>[mygate_return_error]</b></p>
				<p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=mygate-selftest' ) ); ?>"><?php esc_html_e( 'Test checkURL / payURL and debug log', 'paycardsmv' ); ?></a></p>
				<?php
			}

			public function init_form_fields() {
				$gateway_hint = __( 'Is set by payment gateway', 'paycardsmv' );

				$fields = array(
					'enabled'                => array(
						'title'   => __( 'On/Off', 'woocommerce' ),
						'type'    => 'checkbox',
						'label'   => __( 'On', 'woocommerce' ),
						'default' => 'yes',
					),
					'title'                  => array(
						'title'       => __( 'Name', 'woocommerce' ),
						'type'        => 'text',
						'description' => __( 'Payment method\'s name displayed on checkout pages', 'paycardsmv' ),
						'default'     => 'VISA/MC/IPS payment',
					),
					'description'            => array(
						'title'       => __( 'Description', 'woocommerce' ),
						'type'        => 'textarea',
						'description' => __( 'Description of payment method displayed to customer', 'paycardsmv' ),
						'default'     => '',
					),
					'mygate_paymenturl'      => array(
						'title'       => __( 'URL of card payment gateway', 'paycardsmv' ),
						'type'        => 'text',
						'description' => __( 'URL of (gateway)/api/payment/init for payment by card', 'paycardsmv' ),
					),
					'mygate_paymenturl_SBP'  => array(
						'title'       => __( 'URL of SBP payment gateway', 'paycardsmv' ),
						'type'        => 'text',
						'description' => __( 'URL of (gateway)/api/payment/init for payment by SBP (optional; falls back to card URL)', 'paycardsmv' ),
					),
					'mygate_paycurrency'     => array(
						'title'       => __( 'Payment method by card', 'paycardsmv' ),
						'type'        => 'text',
						'description' => $gateway_hint,
						'default'     => 'MBC',
					),
					'mygate_paycurrency_SBP' => array(
						'title'       => __( 'Payment method by SBP', 'paycardsmv' ),
						'type'        => 'text',
						'description' => $gateway_hint,
						'default'     => 'EXT',
					),
				);

				$accounts = array_merge( self::CURRENCIES, array( 'SBP' ) );
				foreach ( $accounts as $code ) {
					$fields[ 'mygate_account_' . $code ] = array(
						/* translators: %s: currency code or SBP */
						'title'       => sprintf( __( 'Account of store %s', 'paycardsmv' ), $code ),
						'type'        => 'text',
						'description' => $gateway_hint,
						'default'     => 'ACC' . $code,
					);
				}
				foreach ( $accounts as $code ) {
					foreach ( array( 1, 2 ) as $n ) {
						$fields[ 'mygate_secret_' . $n . '_' . $code ] = array(
							'title'       => 'secret_' . $n . '_' . $code,
							'type'        => 'text',
							'description' => $gateway_hint,
							'default'     => '',
						);
					}
				}

				$fields['mygate_stock'] = array(
					'title'   => __( 'Update order state after payment', 'paycardsmv' ),
					'type'    => 'checkbox',
					'label'   => __( 'Items count in store and order state will be updated automatically', 'paycardsmv' ),
					'default' => 'yes',
				);
				$fields['mygate_debug'] = array(
					'title'       => __( 'Debug mode', 'paycardsmv' ),
					'type'        => 'checkbox',
					'label'       => __( 'Write debug log and show request details when payment fails', 'paycardsmv' ),
					'default'     => 'no',
					'description' => __( 'Turn on only while troubleshooting.', 'paycardsmv' ),
				);

				$this->form_fields = $fields;
			}

			protected function is_debug() {
				return 'yes' === $this->get_option( 'mygate_debug' );
			}

			/**
			 * Merchant cabinet uses MD5 for all Universal API requests (init/check/pay),
			 * not the HMAC-SHA256 shown in the public PDF examples.
			 * Same colon-chain as the docs, then MD5 of "params:key_1:key_2".
			 *
			 * @param string $base Payload ending with a colon after the last business param.
			 */
			protected function make_signature( $base, $key1, $key2 ) {
				$key1 = (string) $key1;
				$key2 = htmlspecialchars_decode( (string) $key2 );
				return strtoupper( md5( $base . $key1 . ':' . $key2 ) );
			}

			protected function make_signature_hmac_md5( $base, $key1, $key2 ) {
				$key1 = (string) $key1;
				$key2 = htmlspecialchars_decode( (string) $key2 );
				return strtoupper( hash_hmac( 'md5', $base . $key1 . ':' . $key2, $key1 . $key2 ) );
			}

			protected function make_signature_hmac_sha256( $base, $key1, $key2 ) {
				$key1 = (string) $key1;
				$key2 = htmlspecialchars_decode( (string) $key2 );
				return strtoupper( hash_hmac( 'sha256', $base . $key1 . ':' . $key2, $key1 . $key2 ) );
			}

			/**
			 * Verify inbound gateway signature. Primary: plain MD5 (cabinet setting).
			 * Also accept HMAC-MD5 / HMAC-SHA256 in case a hop still uses the PDF example.
			 */
			protected function signature_matches( $base, $key1, $key2, $given ) {
				$given = strtoupper( preg_replace( '/\s+/', '', (string) $given ) );
				if ( '' === $given ) {
					return false;
				}
				$candidates = array(
					$this->make_signature( $base, $key1, $key2 ),
					$this->make_signature_hmac_md5( $base, $key1, $key2 ),
					$this->make_signature_hmac_sha256( $base, $key1, $key2 ),
				);
				foreach ( $candidates as $expected ) {
					if ( hash_equals( $expected, $given ) ) {
						return true;
					}
					$given_len = strlen( $given );
					if ( $given_len >= 32 && $given_len < strlen( $expected ) && hash_equals( substr( $expected, 0, $given_len ), $given ) ) {
						return true;
					}
				}
				return false;
			}

			/**
			 * Plugin version from the file header (proves which build is loaded on the site).
			 */
			protected function plugin_version() {
				return '1.3.8';
			}

			/**
			 * Description is signed urlencoded in Universal API, but PHP application/x-www-form-urlencoded
			 * decoding turns "+" into space. Gateway may still have signed the urlencoded form
			 * (e.g. Payment+for+order+%2351837). Prefer the exact string we signed at init (order meta).
			 *
			 * @param string      $description Description from the gateway callback POST.
			 * @param WC_Order|null $order      Order if known (to read _mygate_sign_description).
			 * @return string[]
			 */
			protected function description_signature_variants( $description, $order = null ) {
				$description = (string) $description;
				$plain       = urldecode( str_replace( '+', ' ', $description ) );
				$variants    = array();
				if ( $order ) {
					$stored = (string) $order->get_meta( '_mygate_sign_description' );
					if ( '' !== $stored ) {
						$variants[] = $stored;
					}
				}
				$variants = array_merge(
					$variants,
					array(
						$description,
						urlencode( $plain ),
						rawurlencode( $plain ),
						$plain,
						str_replace( ' ', '+', $plain ),
						urlencode( urlencode( $plain ) ),
					)
				);
				$out = array();
				foreach ( $variants as $variant ) {
					if ( '' === $variant ) {
						continue;
					}
					$out[ $variant ] = $variant;
				}
				return array_values( $out );
			}

			/**
			 * Always persist the last check/pay signature failure (even when debug is off).
			 */
			protected function write_callback_failure( $tag, array $data ) {
				$this->write_debug_log( $tag, $data );
				$path = $this->get_debug_log_path() . '.last-callback.json';
				@file_put_contents(
					$path,
					wp_json_encode(
						array(
							'time' => gmdate( 'c' ),
							'tag'  => $tag,
							'data' => $data,
						),
						JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
					)
				);
			}

			protected function parse_gateway_html_error( $raw ) {
				$err_text   = '';
				$error_code = '';
				if ( preg_match( '/id="errortext">([^<]*)</', $raw, $m ) ) {
					$err_text = trim( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ) );
				}
				if ( preg_match( '/id="errorcode">([^<]*)</', $raw, $m ) ) {
					$error_code = trim( $m[1] );
				}
				return trim( $error_code . ' ' . $err_text );
			}

			protected function respond_plain( $text ) {
				@ini_set( 'display_errors', '0' );
				while ( ob_get_level() > 0 ) {
					ob_end_clean();
				}
				if ( ! headers_sent() ) {
					status_header( 200 );
					header( 'Content-Type: text/plain; charset=UTF-8' );
					header( 'Cache-Control: no-store, no-cache, must-revalidate' );
					header( 'X-Robots-Tag: noindex' );
				}
				echo (string) $text;
				exit;
			}

			public function get_debug_log_path() {
				$upload_dir = wp_upload_dir();
				$base       = ! empty( $upload_dir['basedir'] ) ? $upload_dir['basedir'] : WP_CONTENT_DIR;
				return trailingslashit( $base ) . 'paycardsmv-debug.log';
			}

			protected function write_debug_log( $tag, array $data ) {
				if ( ! $this->is_debug() ) {
					return;
				}
				$line = array(
					'time' => gmdate( 'c' ),
					'tag'  => $tag,
					'data' => $data,
				);
				@file_put_contents( $this->get_debug_log_path(), wp_json_encode( $line, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . PHP_EOL, FILE_APPEND );
			}

			protected function log_incoming( $tag ) {
				$this->write_debug_log(
					$tag,
					array(
						'request_uri' => isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '',
						'remote_addr' => isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '',
						'post'        => $_POST,
					)
				);
			}

			/**
			 * Form body with nested devicedata[...] keys, every value urlencoded once.
			 */
			/**
			 * Rebuild the exact outbound POST as a copy-pasteable curl (secrets stay in --data).
			 */
			protected function build_curl_command( $url, array $headers, $body ) {
				$parts = array( 'curl -v --max-time 45 --location-trusted --path-as-is -X POST ' . escapeshellarg( (string) $url ) );
				foreach ( $headers as $name => $value ) {
					$parts[] = '-H ' . escapeshellarg( $name . ': ' . $value );
				}
				$parts[] = '--data ' . escapeshellarg( (string) $body );
				return implode( " \\\n  ", $parts );
			}

			protected function build_form_body( array $fields ) {
				$pairs = array();
				foreach ( $fields as $key => $value ) {
					if ( is_array( $value ) ) {
						foreach ( $value as $sub_key => $sub_value ) {
							$sub_key = preg_replace( '/[^A-Za-z0-9]/', '', (string) $sub_key );
							if ( '' !== $sub_key ) {
								$pairs[] = urlencode( (string) $key ) . '[' . $sub_key . ']=' . urlencode( (string) $sub_value );
							}
						}
						continue;
					}
					$pairs[] = urlencode( (string) $key ) . '=' . urlencode( (string) $value );
				}
				return implode( '&', $pairs );
			}

			protected function get_secret_pair( $amountcurr, $currency = '' ) {
				if ( 'RUB' === $amountcurr && $currency && $currency === $this->get_option( 'mygate_paycurrency_SBP' ) ) {
					return array( $this->get_option( 'mygate_secret_1_SBP' ), $this->get_option( 'mygate_secret_2_SBP' ) );
				}
				return array( $this->get_option( 'mygate_secret_1_' . $amountcurr ), $this->get_option( 'mygate_secret_2_' . $amountcurr ) );
			}

			/**
			 * Repeat attempts for one order are sent as "<order_id>-<attempt>", because the gateway needs a unique number.
			 */
			protected function order_id_from_number( $number ) {
				return absint( strtok( (string) $number, '-' ) );
			}

			protected function get_payer_user_id( $order ) {
				$customer_id = (int) $order->get_customer_id();
				return $customer_id > 0 ? (string) $customer_id : 'g' . $order->get_id();
			}

			protected function get_order_phone( $order ) {
				return (string) preg_replace( '/\D+/', '', (string) $order->get_billing_phone() );
			}

			protected function get_order_email( $order ) {
				$email = trim( (string) $order->get_billing_email() );
				return is_email( $email ) ? $email : '';
			}

			protected function get_client_ip() {
				foreach ( array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR' ) as $key ) {
					if ( empty( $_SERVER[ $key ] ) ) {
						continue;
					}
					$ip = sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) );
					if ( 'HTTP_X_FORWARDED_FOR' === $key ) {
						$parts = explode( ',', $ip );
						$ip    = trim( $parts[0] );
					}
					if ( $ip && filter_var( $ip, FILTER_VALIDATE_IP ) ) {
						return $ip;
					}
				}
				return '127.0.0.1';
			}

			protected function header_value( $name, $max, $default ) {
				if ( empty( $_SERVER[ $name ] ) ) {
					return $default;
				}
				$value = str_replace( array( "\r", "\n" ), '', sanitize_text_field( wp_unslash( $_SERVER[ $name ] ) ) );
				$value = substr( $value, 0, $max );
				return '' !== $value ? $value : $default;
			}

			/**
			 * SBP is offered for RUB only and only when its account and keys are filled in.
			 */
			protected function get_pay_methods( $currency ) {
				$methods = array( 'card' => __( 'Bank card VISA / MasterCard', 'paycardsmv' ) );
				if ( 'RUB' === $currency && $this->get_option( 'mygate_account_SBP' ) && $this->get_option( 'mygate_secret_1_SBP' ) && $this->get_option( 'mygate_secret_2_SBP' ) ) {
					$methods['sbp'] = __( 'SBP (Faster Payments System)', 'paycardsmv' );
				}
				return $methods;
			}

			protected function get_checkout_currency() {
				$order_id = absint( get_query_var( 'order-pay' ) );
				if ( $order_id ) {
					$order = wc_get_order( $order_id );
					if ( $order ) {
						return $order->get_currency();
					}
				}
				return get_woocommerce_currency();
			}

			public function payment_fields() {
				if ( $this->description ) {
					echo wpautop( wp_kses_post( $this->description ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
				$methods = $this->get_pay_methods( $this->get_checkout_currency() );
				if ( count( $methods ) < 2 ) {
					echo '<input type="hidden" name="mygate_pay_method" value="card" />';
					return;
				}
				echo '<fieldset class="mygate-pay-methods">';
				$first = true;
				foreach ( $methods as $key => $label ) {
					printf(
						'<p class="form-row"><label><input type="radio" class="input-radio" name="mygate_pay_method" value="%1$s"%2$s /> %3$s</label></p>',
						esc_attr( $key ),
						$first ? ' checked="checked"' : '',
						esc_html( $label )
					);
					$first = false;
				}
				echo '</fieldset>';
			}

			protected function get_posted_pay_method( $order ) {
				$method  = isset( $_POST['mygate_pay_method'] ) ? sanitize_key( wp_unslash( $_POST['mygate_pay_method'] ) ) : 'card'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
				$methods = $this->get_pay_methods( $order->get_currency() );
				return isset( $methods[ $method ] ) ? $method : 'card';
			}

			public function process_payment( $order_id ) {
				$order  = wc_get_order( $order_id );
				$result = $this->init_payment( $order, $this->get_posted_pay_method( $order ) );
				if ( is_wp_error( $result ) ) {
					wc_add_notice( $this->format_error( $result ), 'error' );
					return array( 'result' => 'fail' );
				}
				return array(
					'result'   => 'success',
					'redirect' => $result,
				);
			}

			protected function format_error( WP_Error $error ) {
				$message = esc_html( $error->get_error_message() );
				$details = $error->get_error_data();
				$prefix  = 'paycardsmv ' . $this->plugin_version();
				if ( is_array( $details ) && ! empty( $details['sign_base'] ) ) {
					$prefix .= ' | ' . (string) $details['sign_base'];
				}
				$message = esc_html( $prefix ) . '<br>' . $message;
				if ( $this->is_debug() && is_array( $details ) ) {
					$lines = array();
					foreach ( $details as $key => $value ) {
						if ( 'curl' === $key ) {
							continue;
						}
						$lines[] = $key . '=' . ( is_scalar( $value ) ? $value : wp_json_encode( $value ) );
					}
					$message .= '<pre style="white-space:pre-wrap;">' . esc_html( implode( "\n", $lines ) ) . '</pre>';
				}
				return $message;
			}

			/**
			 * Server-side payment/init (section 3.1.1). Returns the gateway redirect URL or WP_Error.
			 */
			public function init_payment( $order, $pay_method ) {
				if ( ! $order ) {
					return new WP_Error( 'mygate', __( 'Order not found', 'paycardsmv' ) );
				}
				if ( $order->is_paid() ) {
					return new WP_Error( 'mygate', __( 'This order is already paid', 'paycardsmv' ) );
				}

				$email = $this->get_order_email( $order );
				$phone = $this->get_order_phone( $order );
				if ( ! $email || ! $phone ) {
					return new WP_Error( 'mygate', __( 'Please enter billing email and phone — required for payment.', 'paycardsmv' ) );
				}

				$amountcurr = (string) $order->get_currency();
				if ( 'sbp' === $pay_method ) {
					$currency = (string) $this->get_option( 'mygate_paycurrency_SBP' );
					$account  = (string) $this->get_option( 'mygate_account_SBP' );
					$init_url = (string) $this->get_option( 'mygate_paymenturl_SBP' );
					if ( '' === trim( $init_url ) ) {
						$init_url = (string) $this->get_option( 'mygate_paymenturl' );
					}
				} else {
					$currency = (string) $this->get_option( 'mygate_paycurrency' );
					$account  = (string) $this->get_option( 'mygate_account_' . $amountcurr );
					$init_url = (string) $this->get_option( 'mygate_paymenturl' );
				}
				$init_url            = trim( $init_url );
				list( $key1, $key2 ) = $this->get_secret_pair( $amountcurr, $currency );

				if ( ! $init_url || ! $account || ! $key1 || ! $key2 ) {
					return new WP_Error( 'mygate', __( 'Payment gateway is not configured', 'paycardsmv' ) );
				}

				$attempt = (int) $order->get_meta( '_mygate_attempt' ) + 1;
				$number  = 1 === $attempt ? (string) $order->get_id() : $order->get_id() . '-' . $attempt;
				$amount  = number_format( (float) $order->get_total(), 2, '.', '' );
				/* translators: %s: order number */
				// Proven wire format: sign and body both use urlencode(description);
				// build_form_body encodes once more on the wire. Signature algorithm is MD5 (cabinet).
				$description = urlencode( sprintf( __( 'Payment for order #%s', 'paycardsmv' ), $order->get_id() ) );
				$trtype      = '1';

				$ip_address      = $this->get_client_ip();
				$user_agent      = $this->header_value( 'HTTP_USER_AGENT', 512, 'Mozilla/5.0' );
				$accept_language = $this->header_value( 'HTTP_ACCEPT_LANGUAGE', 255, 'ru-RU,ru;q=0.9' );
				$browser_accept  = $this->header_value( 'HTTP_ACCEPT', 255, 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8' );
				$browser_lang    = trim( (string) strtok( $accept_language, ',;' ) );

				$base = $amount . ':' . $amountcurr . ':' . $currency . ':' . $number . ':' . $description . ':' . $trtype . ':' . $account . ':';
				$post = array(
					'amount'          => $amount,
					'amountcurr'      => $amountcurr,
					'currency'        => $currency,
					'number'          => $number,
					'description'     => $description,
					'trtype'          => $trtype,
					'account'         => $account,
					'user_id'         => $this->get_payer_user_id( $order ),
					'email'           => $email,
					'phone'           => $phone,
					'ip_address'      => $ip_address,
					'user_agent'      => $user_agent,
					'accept_language' => $accept_language,
					'devicedata'      => array(
						'browserAcceptHeader'      => $browser_accept,
						'browserIP'                => $ip_address,
						'browserJavaEnabled'       => 'false',
						'browserJavascriptEnabled' => 'true',
						'browserLanguage'          => $browser_lang ? $browser_lang : 'ru',
						'browserColorDepth'        => '24',
						'browserScreenHeight'      => '1080',
						'browserScreenWidth'       => '1920',
						'browserTZ'                => '-300',
						'browserTZName'            => 'Asia/Almaty',
						'browserUserAgent'         => $user_agent,
						'challengeWindowSize'      => '05',
						'challengeWindowWidth'     => '1920',
						'challengeWindowHeight'    => '1080',
					),
					'signature'       => $this->make_signature( $base, $key1, $key2 ),
				);
				if ( 0 !== strpos( determine_locale(), 'ru' ) ) {
					$post['lang'] = 'en';
				}

				$body    = $this->build_form_body( $post );
				$headers = array(
					'Content-Type'    => 'application/x-www-form-urlencoded',
					'Accept-Language' => $accept_language,
					'User-Agent'      => $user_agent,
				);
				$details = array(
					'plugin'     => 'paycardsmv ' . $this->plugin_version(),
					'order'      => $number,
					'method'     => $pay_method,
					'init_url'   => $init_url,
					'amount'     => $amount . ' ' . $amountcurr,
					'currency'   => $currency,
					'account'    => $account,
					'sign_base'  => $base . 'key_1:key_2',
					'body_bytes' => strlen( $body ),
					'server_ip'  => $this->get_client_ip(),
					'curl'       => $this->build_curl_command( $init_url, $headers, $body ),
				);

				// Gateway calls checkURL during this POST — store the signed description first.
				$order->update_meta_data( '_mygate_sign_description', $description );
				$order->update_meta_data( '_mygate_attempt', $attempt );
				$order->update_meta_data( '_mygate_init_number', $number );
				$order->save();

				$this->write_debug_log( 'init_request', $details );

				$started  = microtime( true );
				$response = wp_remote_post(
					$init_url,
					array(
						'timeout'     => 45,
						'redirection' => 0,
						'headers'     => $headers,
						'body'        => $body,
					)
				);
				$details['elapsed_ms'] = (int) round( ( microtime( true ) - $started ) * 1000 );

				if ( is_wp_error( $response ) ) {
					$details['transport_error'] = $response->get_error_message();
					$this->write_debug_log( 'init_transport_error', $details );
					return new WP_Error( 'mygate', __( 'Payment gateway connection error', 'paycardsmv' ), $details );
				}

				$raw                 = (string) wp_remote_retrieve_body( $response );
				$data                = json_decode( $raw, true );
				$details['http']     = (int) wp_remote_retrieve_response_code( $response );
				$details['response'] = substr( $raw, 0, 1200 );
				$this->write_debug_log( 'init_response', $details );

				if ( ! is_array( $data ) ) {
					$html_error = $this->parse_gateway_html_error( $raw );
					return new WP_Error( 'mygate', $html_error ? $html_error : __( 'Payment gateway returned an invalid response', 'paycardsmv' ), $details );
				}

				$status = strtolower( trim( (string) ( $data['status'] ?? '' ) ) );
				if ( 'wait' === $status && ! empty( $data['redirect_url'] ) && preg_match( '#^https://#i', $data['redirect_url'] ) ) {
					if ( ! empty( $data['transID'] ) ) {
						$order->update_meta_data( '_transID', sanitize_text_field( $data['transID'] ) );
					}
					$order->update_status( 'pending', __( 'Order directed to payment gateway', 'paycardsmv' ) );
					$order->save();
					return esc_url_raw( $data['redirect_url'] );
				}

				$errortext = isset( $data['errortext'] ) ? urldecode( (string) $data['errortext'] ) : '';
				$errorcode = isset( $data['errorcode'] ) ? (string) $data['errorcode'] : '';
				$message   = trim( $errorcode . ' ' . $errortext );
				return new WP_Error( 'mygate', $message ? $message : __( 'Payment init failed', 'paycardsmv' ), $details );
			}

			/**
			 * Fallback for orders paid from the order-pay page.
			 */
			public function start_payment() {
				$order_id   = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
				$order_key  = isset( $_POST['key'] ) ? wc_clean( wp_unslash( $_POST['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
				$pay_method = isset( $_POST['pay_method'] ) ? sanitize_key( wp_unslash( $_POST['pay_method'] ) ) : 'card'; // phpcs:ignore WordPress.Security.NonceVerification.Missing

				$order = wc_get_order( $order_id );
				if ( ! $order || ! hash_equals( $order->get_order_key(), $order_key ) ) {
					wp_die( esc_html__( 'Invalid order', 'paycardsmv' ), 400 );
				}
				$methods = $this->get_pay_methods( $order->get_currency() );
				$result  = $this->init_payment( $order, isset( $methods[ $pay_method ] ) ? $pay_method : 'card' );
				if ( is_wp_error( $result ) ) {
					wp_die( $this->format_error( $result ), 400 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
				wp_redirect( $result );
				exit;
			}

			public function receipt_page( $order_id ) {
				$order = wc_get_order( $order_id );
				if ( ! $order ) {
					return;
				}
				$start_url = home_url( '/wc-api/' . $this->id . '_start' );
				echo '<p>' . esc_html__( 'To make a payment, please choose a payment method', 'paycardsmv' ) . '</p>';
				foreach ( $this->get_pay_methods( $order->get_currency() ) as $key => $label ) {
					echo '<form method="POST" action="' . esc_url( $start_url ) . '" style="display:inline-block;margin:0 8px 8px 0;">'
						. '<input type="hidden" name="order_id" value="' . esc_attr( $order_id ) . '" />'
						. '<input type="hidden" name="key" value="' . esc_attr( $order->get_order_key() ) . '" />'
						. '<input type="hidden" name="pay_method" value="' . esc_attr( $key ) . '" />'
						. '<button type="submit" class="button alt">' . esc_html( $label ) . '</button>'
						. '</form>';
				}
				echo '<p><a class="button cancel" href="' . esc_url( $order->get_cancel_order_url() ) . '">' . esc_html__( 'Don\'t pay & return to cart', 'paycardsmv' ) . '</a></p>';
			}

			protected function is_selftest_request() {
				if ( empty( $_SERVER['HTTP_X_MYGATE_SELFTEST'] ) ) {
					return false;
				}
				$token = sanitize_key( wp_unslash( $_SERVER['HTTP_X_MYGATE_SELFTEST'] ) );
				return '' !== $token && (bool) get_transient( 'mygate_selftest_' . $token );
			}

			protected function post_value( $key ) {
				return isset( $_POST[ $key ] ) ? (string) wp_unslash( $_POST[ $key ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
			}

			/**
			 * payURL — payment result callback (section 3.4). Expected answer: OK.
			 */
			public function paid_order() {
				$this->log_incoming( 'pay_enter' );

				// checkURL/payURL sometimes swapped in the cabinet — route by payload.
				if ( isset( $_POST['opertype'] ) && ! isset( $_POST['payamount'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
					$this->write_debug_log( 'pay_url_got_check_request', array( 'order' => $this->post_value( 'number' ) ) );
					$this->check_order();
				}

				if ( '' === $this->post_value( 'number' ) || '' === $this->post_value( 'transID' ) || '' === $this->post_value( 'payamount' ) ) {
					$this->respond_plain( 'Unknown request for pay' );
				}

				$p = array();
				foreach ( array( 'amount', 'amountcurr', 'currency', 'number', 'description', 'trtype', 'payamount', 'percentplus', 'percentminus', 'account', 'backURL', 'cf1', 'cf2', 'cf3', 'transID', 'datetime', 'signature' ) as $key ) {
					$p[ $key ] = $this->post_value( $key );
				}

				$order = wc_get_order( $this->order_id_from_number( $p['number'] ) );
				list( $key1, $key2 ) = $this->get_secret_pair( $p['amountcurr'], $p['currency'] );
				$given               = strtoupper( $p['signature'] );
				$signature_ok        = false;
				$base                = '';
				$matched_description = $p['description'];
				$desc_tried          = $this->description_signature_variants( $p['description'], $order ? $order : null );
				$expected_sig        = '';
				foreach ( $desc_tried as $description ) {
					$candidate = $p['amount'] . ':' . $p['amountcurr'] . ':' . $p['currency'] . ':' . $p['number'] . ':' . $description . ':' . $p['trtype'] . ':'
						. $p['payamount'] . ':' . $p['percentplus'] . ':' . $p['percentminus'] . ':' . $p['account'] . ':';
					if ( '' !== $p['backURL'] ) {
						$candidate .= $p['backURL'] . ':';
					}
					if ( '' !== $p['cf1'] || '' !== $p['cf2'] || '' !== $p['cf3'] ) {
						$candidate .= $p['cf1'] . ':' . $p['cf2'] . ':' . $p['cf3'] . ':';
					}
					$candidate .= $p['transID'] . ':' . $p['datetime'] . ':';
					if ( '' === $expected_sig ) {
						$expected_sig = $this->make_signature( $candidate, $key1, $key2 );
						$base         = $candidate;
					}
					if ( $this->signature_matches( $candidate, $key1, $key2, $given ) ) {
						$signature_ok        = true;
						$base                = $candidate;
						$expected_sig        = $this->make_signature( $candidate, $key1, $key2 );
						$matched_description = $description;
						break;
					}
				}
				$selftest = $this->is_selftest_request();
				if ( $selftest ) {
					header( 'X-Mygate-Signature: ' . ( $signature_ok ? 'ok' : 'fail' ) );
				}
				if ( ! $signature_ok ) {
					$this->write_callback_failure(
						'pay_signature_error',
						array(
							'plugin'        => 'paycardsmv ' . $this->plugin_version(),
							'order'         => $p['number'],
							'base'          => $base,
							'description'   => $p['description'],
							'stored_desc'   => $order ? (string) $order->get_meta( '_mygate_sign_description' ) : '',
							'desc_tried'    => $desc_tried,
							'given_sig'     => $given,
							'given_len'     => strlen( $given ),
							'expected_sig'  => $expected_sig,
							'expected_len'  => strlen( $expected_sig ),
							'expected_md5'       => $this->make_signature( $base, $key1, $key2 ),
							'expected_hmac_md5'  => $this->make_signature_hmac_md5( $base, $key1, $key2 ),
							'expected_hmac_sha256' => $this->make_signature_hmac_sha256( $base, $key1, $key2 ),
						)
					);
					$this->respond_plain( 'Signature error' );
				}
				$p['description'] = $matched_description;

				if ( ! $order ) {
					$this->write_callback_failure( 'pay_order_missing', array( 'order' => $p['number'] ) );
					$this->respond_plain( 'Error. Order number=' . $p['number'] . ' not found' );
				}
				if ( $selftest ) {
					$this->respond_plain( 'OK' );
				}

				$saved_trans_id = (string) $order->get_meta( '_transID' );
				if ( $p['transID'] !== $saved_trans_id ) {
					$this->write_callback_failure( 'pay_transid_mismatch', array( 'order' => $p['number'], 'saved' => $saved_trans_id, 'given' => $p['transID'] ) );
					$this->respond_plain( 'Error. Previously set transID=' . $saved_trans_id . ' got ' . $p['transID'] );
				}

				ob_start();
				if ( ! $order->is_paid() ) {
					$order->update_meta_data( 'Paid_amount', $p['payamount'] );
					$order->update_status( 'completed', __( 'Order completed', 'woocommerce' ) );
					if ( 'yes' === $this->get_option( 'mygate_stock' ) ) {
						$order->payment_complete( $p['transID'] );
						wc_reduce_stock_levels( $order->get_id() );
					}
					$order->save();
				}
				ob_end_clean();
				$this->write_debug_log( 'pay_ok', array( 'order' => $p['number'] ) );
				$this->respond_plain( 'OK' );
			}

			/**
			 * checkURL — confirmation before payment (section 3.2.1). Expected answer: transID.
			 */
			public function check_order() {
				$this->log_incoming( 'check_enter' );

				// checkURL/payURL sometimes swapped in the cabinet — route by payload.
				if ( ! isset( $_POST['opertype'] ) && isset( $_POST['payamount'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
					$this->write_debug_log( 'check_url_got_pay_request', array( 'order' => $this->post_value( 'number' ) ) );
					$this->paid_order();
				}

				if ( 'pay' !== $this->post_value( 'opertype' ) || '' === $this->post_value( 'number' ) || '' === $this->post_value( 'transID' ) || '' === $this->post_value( 'datetime' ) ) {
					$this->respond_plain( 'Unknown request for check' );
				}

				$p = array();
				foreach ( array( 'amount', 'amountcurr', 'currency', 'number', 'description', 'trtype', 'account', 'cf1', 'cf2', 'cf3', 'backURL', 'transID', 'datetime', 'signature' ) as $key ) {
					$p[ $key ] = $this->post_value( $key );
				}

				$order = wc_get_order( $this->order_id_from_number( $p['number'] ) );
				list( $key1, $key2 ) = $this->get_secret_pair( $p['amountcurr'], $p['currency'] );
				$given               = strtoupper( $p['signature'] );
				$signature_ok        = false;
				$base                = '';
				$matched_description = $p['description'];
				$desc_tried          = $this->description_signature_variants( $p['description'], $order ? $order : null );
				$expected_sig        = '';
				foreach ( $desc_tried as $description ) {
					// 3.2.1: opertype, amount, amountcurr, currency, number, description, trtype, account, [cf1,cf2,cf3], [backURL], transID, datetime, key_1, key_2
					$candidate = 'pay:' . $p['amount'] . ':' . $p['amountcurr'] . ':' . $p['currency'] . ':' . $p['number'] . ':' . $description . ':' . $p['trtype'] . ':' . $p['account'] . ':';
					if ( '' !== $p['cf1'] || '' !== $p['cf2'] || '' !== $p['cf3'] ) {
						$candidate .= $p['cf1'] . ':' . $p['cf2'] . ':' . $p['cf3'] . ':';
					}
					if ( '' !== $p['backURL'] ) {
						$candidate .= $p['backURL'] . ':';
					}
					$candidate .= $p['transID'] . ':' . $p['datetime'] . ':';
					if ( '' === $expected_sig ) {
						$expected_sig = $this->make_signature( $candidate, $key1, $key2 );
						$base         = $candidate;
					}
					if ( $this->signature_matches( $candidate, $key1, $key2, $given ) ) {
						$signature_ok        = true;
						$base                = $candidate;
						$expected_sig        = $this->make_signature( $candidate, $key1, $key2 );
						$matched_description = $description;
						break;
					}
				}
				$selftest = $this->is_selftest_request();
				if ( $selftest ) {
					header( 'X-Mygate-Signature: ' . ( $signature_ok ? 'ok' : 'fail' ) );
				}
				if ( ! $signature_ok ) {
					$this->write_callback_failure(
						'check_signature_error',
						array(
							'plugin'       => 'paycardsmv ' . $this->plugin_version(),
							'order'        => $p['number'],
							'base'         => $base,
							'description'  => $p['description'],
							'stored_desc'  => $order ? (string) $order->get_meta( '_mygate_sign_description' ) : '',
							'desc_tried'   => $desc_tried,
							'datetime'     => $p['datetime'],
							'transID'      => $p['transID'],
							'given_sig'    => $given,
							'given_len'    => strlen( $given ),
							'expected_sig' => $expected_sig,
							'expected_len' => strlen( $expected_sig ),
							'expected_md5'         => $this->make_signature( $base, $key1, $key2 ),
							'expected_hmac_md5'    => $this->make_signature_hmac_md5( $base, $key1, $key2 ),
							'expected_hmac_sha256' => $this->make_signature_hmac_sha256( $base, $key1, $key2 ),
							'post'         => $_POST, // phpcs:ignore WordPress.Security.NonceVerification.Missing
						)
					);
					$this->respond_plain( 'Signature error' );
				}
				$p['description'] = $matched_description;

				if ( ! $order ) {
					$this->write_callback_failure( 'check_order_missing', array( 'order' => $p['number'] ) );
					$this->respond_plain( 'Error. Order number=' . $p['number'] . ' not found' );
				}
				if ( $selftest ) {
					$this->respond_plain( $p['transID'] );
				}

				ob_start();
				$order->update_meta_data( '_transID', $p['transID'] );
				$order->update_meta_data( '_payment_date', $p['datetime'] );
				$order->update_status( 'pending', __( 'Order directed to payment gateway', 'paycardsmv' ) );
				$order->save();
				ob_end_clean();
				$this->write_debug_log( 'check_ok', array( 'order' => $p['number'], 'transID' => $p['transID'] ) );
				$this->respond_plain( $p['transID'] );
			}

			protected function response_header( $response, $name ) {
				$value = wp_remote_retrieve_header( $response, $name );
				return is_array( $value ) ? implode( ', ', $value ) : (string) $value;
			}

			/**
			 * Sends the request the gateway sends (sections 3.2.1 / 3.4) to our own checkURL or payURL.
			 * Self-test requests carry a one-time token and never modify the order.
			 */
			public function run_selftest( $kind, $order_id ) {
				$order = wc_get_order( $order_id );
				if ( ! $order ) {
					/* translators: %d: order number */
					return array( 'error' => sprintf( __( 'Order #%d not found', 'paycardsmv' ), $order_id ) );
				}

				$amountcurr          = (string) $order->get_currency();
				$currency            = (string) $this->get_option( 'mygate_paycurrency' );
				$account             = (string) $this->get_option( 'mygate_account_' . $amountcurr );
				list( $key1, $key2 ) = $this->get_secret_pair( $amountcurr, $currency );
				if ( ! $account || ! $key1 || ! $key2 ) {
					/* translators: %s: currency code */
					return array( 'error' => sprintf( __( 'Account and keys for %s are not filled in the settings', 'paycardsmv' ), $amountcurr ) );
				}

				$amount = number_format( (float) $order->get_total(), 2, '.', '' );
				$number = (string) $order->get_id();
				/* translators: %s: order number */
				$description = urlencode( sprintf( __( 'Payment for order #%s', 'paycardsmv' ), $number ) );
				$trans_id    = 'TEST' . time();
				$datetime    = gmdate( 'Y-m-d H:i:s' );

				if ( 'pay' === $kind ) {
					$fields   = array(
						'amount'       => $amount,
						'amountcurr'   => $amountcurr,
						'currency'     => $currency,
						'number'       => $number,
						'description'  => $description,
						'trtype'       => '1',
						'payamount'    => $amount,
						'percentplus'  => '0',
						'percentminus' => '0',
						'account'      => $account,
						'transID'      => $trans_id,
						'datetime'     => $datetime,
					);
					$base     = "$amount:$amountcurr:$currency:$number:$description:1:$amount:0:0:$account:$trans_id:$datetime:";
					$expected = 'OK';
				} else {
					$kind     = 'check';
					$fields   = array(
						'opertype'    => 'pay',
						'amount'      => $amount,
						'amountcurr'  => $amountcurr,
						'currency'    => $currency,
						'number'      => $number,
						'description' => $description,
						'trtype'      => '1',
						'account'     => $account,
						'transID'     => $trans_id,
						'datetime'    => $datetime,
					);
					$base     = "pay:$amount:$amountcurr:$currency:$number:$description:1:$account:$trans_id:$datetime:";
					$expected = $trans_id;
				}
				$fields['signature'] = $this->make_signature( $base, $key1, $key2 );

				$token = strtolower( wp_generate_password( 24, false, false ) );
				set_transient( 'mygate_selftest_' . $token, 1, 5 * MINUTE_IN_SECONDS );

				$url      = home_url( '/wc-api/' . $this->id . '_' . $kind );
				$started  = microtime( true );
				$response = wp_remote_post(
					$url,
					array(
						'timeout'     => 30,
						'redirection' => 0,
						'headers'     => array( 'X-Mygate-Selftest' => $token ),
						'body'        => $fields,
					)
				);
				$elapsed  = (int) round( ( microtime( true ) - $started ) * 1000 );
				delete_transient( 'mygate_selftest_' . $token );

				$result = array(
					'url'        => $url,
					'fields'     => $fields,
					'base'       => $base . 'key_1:key_2',
					'expected'   => $expected,
					'elapsed_ms' => $elapsed,
				);
				if ( is_wp_error( $response ) ) {
					/* translators: %s: error message */
					$result['error'] = sprintf( __( 'The request did not reach the site: %s', 'paycardsmv' ), $response->get_error_message() );
					return $result;
				}

				$body                       = (string) wp_remote_retrieve_body( $response );
				$result['http_code']        = (int) wp_remote_retrieve_response_code( $response );
				$result['location']         = $this->response_header( $response, 'location' );
				$result['content_type']     = $this->response_header( $response, 'content-type' );
				$result['signature_header'] = $this->response_header( $response, 'x-mygate-signature' );
				$result['body']             = $body;
				$result['body_length']      = strlen( $body );
				$result['body_hex']         = bin2hex( substr( $body, 0, 64 ) );
				$result['pass']             = 200 === $result['http_code'] && $body === $expected;
				return $result;
			}

			/**
			 * Outbound probe: same POST as payment/init, but does not change the order.
			 * Shows the exact curl the server would run (and the gateway response / timeout).
			 */
			public function run_init_probe( $order_id, $pay_method = 'card' ) {
				$order = wc_get_order( $order_id );
				if ( ! $order ) {
					/* translators: %d: order number */
					return array( 'error' => sprintf( __( 'Order #%d not found', 'paycardsmv' ), $order_id ) );
				}

				$email = $this->get_order_email( $order );
				$phone = $this->get_order_phone( $order );
				if ( ! $email || ! $phone ) {
					return array( 'error' => __( 'Please enter billing email and phone — required for payment.', 'paycardsmv' ) );
				}

				$amountcurr = (string) $order->get_currency();
				if ( 'sbp' === $pay_method ) {
					$currency = (string) $this->get_option( 'mygate_paycurrency_SBP' );
					$account  = (string) $this->get_option( 'mygate_account_SBP' );
					$init_url = (string) $this->get_option( 'mygate_paymenturl_SBP' );
					if ( '' === trim( $init_url ) ) {
						$init_url = (string) $this->get_option( 'mygate_paymenturl' );
					}
				} else {
					$pay_method = 'card';
					$currency   = (string) $this->get_option( 'mygate_paycurrency' );
					$account    = (string) $this->get_option( 'mygate_account_' . $amountcurr );
					$init_url   = (string) $this->get_option( 'mygate_paymenturl' );
				}
				$init_url            = trim( $init_url );
				list( $key1, $key2 ) = $this->get_secret_pair( $amountcurr, $currency );
				if ( ! $init_url || ! $account || ! $key1 || ! $key2 ) {
					return array( 'error' => __( 'Payment gateway is not configured', 'paycardsmv' ) );
				}

				$number = $order->get_id() . '-PROBE' . time();
				$amount = number_format( (float) $order->get_total(), 2, '.', '' );
				/* translators: %s: order number */
				$description = urlencode( sprintf( __( 'Payment for order #%s', 'paycardsmv' ), $order->get_id() ) );
				$trtype      = '1';

				$ip_address      = $this->get_client_ip();
				$user_agent      = $this->header_value( 'HTTP_USER_AGENT', 512, 'Mozilla/5.0' );
				$accept_language = $this->header_value( 'HTTP_ACCEPT_LANGUAGE', 255, 'ru-RU,ru;q=0.9' );
				$browser_accept  = $this->header_value( 'HTTP_ACCEPT', 255, 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8' );
				$browser_lang    = trim( (string) strtok( $accept_language, ',;' ) );

				$base = $amount . ':' . $amountcurr . ':' . $currency . ':' . $number . ':' . $description . ':' . $trtype . ':' . $account . ':';
				$post = array(
					'amount'          => $amount,
					'amountcurr'      => $amountcurr,
					'currency'        => $currency,
					'number'          => $number,
					'description'     => $description,
					'trtype'          => $trtype,
					'account'         => $account,
					'user_id'         => $this->get_payer_user_id( $order ),
					'email'           => $email,
					'phone'           => $phone,
					'ip_address'      => $ip_address,
					'user_agent'      => $user_agent,
					'accept_language' => $accept_language,
					'devicedata'      => array(
						'browserAcceptHeader'      => $browser_accept,
						'browserIP'                => $ip_address,
						'browserJavaEnabled'       => 'false',
						'browserJavascriptEnabled' => 'true',
						'browserLanguage'          => $browser_lang ? $browser_lang : 'ru',
						'browserColorDepth'        => '24',
						'browserScreenHeight'      => '1080',
						'browserScreenWidth'       => '1920',
						'browserTZ'                => '-300',
						'browserTZName'            => 'Asia/Almaty',
						'browserUserAgent'         => $user_agent,
						'challengeWindowSize'      => '05',
						'challengeWindowWidth'     => '1920',
						'challengeWindowHeight'    => '1080',
					),
					'signature'       => $this->make_signature( $base, $key1, $key2 ),
				);
				if ( 0 !== strpos( determine_locale(), 'ru' ) ) {
					$post['lang'] = 'en';
				}

				$body    = $this->build_form_body( $post );
				$headers = array(
					'Content-Type'    => 'application/x-www-form-urlencoded',
					'Accept-Language' => $accept_language,
					'User-Agent'      => $user_agent,
				);

				$result = array(
					'kind'         => 'init',
					'plugin'       => 'paycardsmv ' . $this->plugin_version(),
					'url'          => $init_url,
					'method'       => $pay_method,
					'fields'       => $post,
					'base'         => $base . 'key_1:key_2',
					'expected'     => 'JSON status=wait + redirect_url',
					'curl'         => $this->build_curl_command( $init_url, $headers, $body ),
					'body_bytes'   => strlen( $body ),
					'pass'         => false,
				);

				$this->write_debug_log( 'init_probe_request', $result );

				$started  = microtime( true );
				$response = wp_remote_post(
					$init_url,
					array(
						'timeout'     => 45,
						'redirection' => 0,
						'headers'     => $headers,
						'body'        => $body,
					)
				);
				$result['elapsed_ms'] = (int) round( ( microtime( true ) - $started ) * 1000 );

				if ( is_wp_error( $response ) ) {
					$result['error']            = $response->get_error_message();
					$result['pass']             = false;
					$result['http_code']        = 0;
					$result['body']             = '';
					$result['body_length']      = 0;
					$result['body_hex']         = '';
					$result['location']         = '';
					$result['content_type']     = '';
					$result['signature_header'] = '';
					$this->write_debug_log( 'init_probe_transport_error', $result );
					return $result;
				}

				$raw                        = (string) wp_remote_retrieve_body( $response );
				$result['http_code']        = (int) wp_remote_retrieve_response_code( $response );
				$result['location']         = $this->response_header( $response, 'location' );
				$result['content_type']     = $this->response_header( $response, 'content-type' );
				$result['signature_header'] = '';
				$result['body']             = $raw;
				$result['body_length']      = strlen( $raw );
				$result['body_hex']         = bin2hex( substr( $raw, 0, 64 ) );
				$data                       = json_decode( $raw, true );
				$result['pass']             = is_array( $data ) && isset( $data['status'] ) && 'wait' === strtolower( (string) $data['status'] ) && ! empty( $data['redirect_url'] );
				$this->write_debug_log( 'init_probe_response', $result );
				return $result;
			}

			protected function describe_selftest( array $r ) {
				if ( ! empty( $r['error'] ) ) {
					return array( $r['error'] );
				}
				$problems = array();
				$code     = (int) $r['http_code'];
				if ( $code >= 300 && $code < 400 ) {
					/* translators: 1: HTTP code, 2: redirect target */
					$problems[] = sprintf( __( 'The site answered with a redirect (HTTP %1$d) to %2$s. The answer must be HTTP 200 with a body.', 'paycardsmv' ), $code, $r['location'] );
				} elseif ( 200 !== $code ) {
					/* translators: %d: HTTP code */
					$problems[] = sprintf( __( 'The site answered HTTP %d instead of 200.', 'paycardsmv' ), $code );
				}
				if ( $r['body'] !== $r['expected'] ) {
					if ( trim( $r['body'], " \t\n\r\0\x0B\xEF\xBB\xBF" ) === $r['expected'] ) {
						$problems[] = __( 'The answer is right, but has extra characters around it (space, line break or BOM), see hex.', 'paycardsmv' );
					} elseif ( false !== strpos( $r['body'], '<' ) ) {
						/* translators: %s: expected answer */
						$problems[] = sprintf( __( 'The answer is HTML instead of "%s".', 'paycardsmv' ), $r['expected'] );
					} elseif ( '' === $r['body'] ) {
						$problems[] = __( 'Empty answer.', 'paycardsmv' );
					} else {
						/* translators: 1: actual answer, 2: expected answer */
						$problems[] = sprintf( __( 'The answer is "%1$s" instead of "%2$s".', 'paycardsmv' ), $r['body'], $r['expected'] );
					}
				}
				if ( 'fail' === $r['signature_header'] ) {
					$problems[] = __( 'The signature did not match in the handler.', 'paycardsmv' );
				} elseif ( '' === $r['signature_header'] && 200 === $code ) {
					$problems[] = __( 'The handler did not recognise the test request: the plugin on the site may be outdated or the request did not reach the plugin.', 'paycardsmv' );
				}
				return $problems;
			}

			public function render_selftest_page() {
				if ( ! current_user_can( 'manage_woocommerce' ) ) {
					return;
				}
				$log_path = $this->get_debug_log_path();
				$result   = null;
				$order_id = 0;

				if ( isset( $_POST['mygate_selftest_action'] ) ) {
					check_admin_referer( 'mygate_selftest' );
					$action   = sanitize_key( wp_unslash( $_POST['mygate_selftest_action'] ) );
					$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
					if ( 'clear_log' === $action ) {
						@file_put_contents( $log_path, '' );
					} elseif ( 'init' === $action ) {
						$pay_method = isset( $_POST['pay_method'] ) ? sanitize_key( wp_unslash( $_POST['pay_method'] ) ) : 'card';
						$result     = $this->run_init_probe( $order_id, $pay_method );
					} elseif ( in_array( $action, array( 'check', 'pay' ), true ) ) {
						$result = $this->run_selftest( $action, $order_id );
					}
				}
				if ( ! $order_id ) {
					$ids      = wc_get_orders(
						array(
							'limit'          => 1,
							'payment_method' => $this->id,
							'orderby'        => 'date',
							'order'          => 'DESC',
							'return'         => 'ids',
						)
					);
					$order_id = $ids ? (int) $ids[0] : 0;
				}

				$log_exists   = file_exists( $log_path );
				$log_writable = $log_exists ? is_writable( $log_path ) : is_writable( dirname( $log_path ) );
				$log_lines    = array();
				if ( $log_exists ) {
					$fh = @fopen( $log_path, 'rb' );
					if ( $fh ) {
						if ( filesize( $log_path ) > 65536 ) {
							fseek( $fh, -65536, SEEK_END );
						}
						$chunk = (string) stream_get_contents( $fh );
						fclose( $fh );
						$log_lines = array_slice( array_filter( explode( "\n", $chunk ) ), -30 );
					}
				}
				$yes = __( 'yes', 'paycardsmv' );
				$no  = __( 'no', 'paycardsmv' );
				?>
				<div class="wrap">
					<h1><?php esc_html_e( 'mygate: checkURL / payURL test', 'paycardsmv' ); ?></h1>
					<p><strong>paycardsmv <?php echo esc_html( $this->plugin_version() ); ?></strong>
						— <?php esc_html_e( 'if this is not 1.3.8, the site is still running an old file.', 'paycardsmv' ); ?></p>
					<p><?php esc_html_e( 'Last callback failure dump:', 'paycardsmv' ); ?>
						<code><?php echo esc_html( $this->get_debug_log_path() . '.last-callback.json' ); ?></code></p>
					<p><?php esc_html_e( 'The test sends to checkURL or payURL the same signed request the gateway sends (sections 3.2.1 and 3.4) and shows what the site answered. The order is not changed.', 'paycardsmv' ); ?></p>
					<p>checkURL: <code><?php echo esc_html( home_url( '/wc-api/' . $this->id . '_check' ) ); ?></code><br>
						payURL: <code><?php echo esc_html( home_url( '/wc-api/' . $this->id . '_pay' ) ); ?></code><br>
						payment/init (card): <code><?php echo esc_html( (string) $this->get_option( 'mygate_paymenturl' ) ); ?></code><br>
						payment/init (SBP): <code><?php echo esc_html( (string) $this->get_option( 'mygate_paymenturl_SBP' ) ); ?></code></p>
					<form method="post">
						<?php wp_nonce_field( 'mygate_selftest' ); ?>
						<p><label><?php esc_html_e( 'Order number:', 'paycardsmv' ); ?> <input type="number" min="1" name="order_id" value="<?php echo esc_attr( $order_id ? $order_id : '' ); ?>"></label>
							<label style="margin-left:12px;"><?php esc_html_e( 'Pay method:', 'paycardsmv' ); ?>
								<select name="pay_method">
									<option value="card">card</option>
									<option value="sbp">sbp</option>
								</select>
							</label>
						</p>
						<p>
							<button type="submit" name="mygate_selftest_action" value="init" class="button button-primary"><?php esc_html_e( 'Probe payment/init + curl', 'paycardsmv' ); ?></button>
							<button type="submit" name="mygate_selftest_action" value="check" class="button"><?php esc_html_e( 'Test checkURL', 'paycardsmv' ); ?></button>
							<button type="submit" name="mygate_selftest_action" value="pay" class="button"><?php esc_html_e( 'Test payURL', 'paycardsmv' ); ?></button>
							<button type="submit" name="mygate_selftest_action" value="clear_log" class="button"><?php esc_html_e( 'Clear log', 'paycardsmv' ); ?></button>
						</p>
					</form>

					<?php if ( is_array( $result ) ) : ?>
						<?php
						$is_init  = isset( $result['kind'] ) && 'init' === $result['kind'];
						$problems = $is_init ? array() : $this->describe_selftest( $result );
						if ( $is_init && ! empty( $result['error'] ) ) {
							$problems[] = $result['error'];
						} elseif ( $is_init && empty( $result['pass'] ) ) {
							$problems[] = __( 'Gateway did not return status=wait with redirect_url (see answer below).', 'paycardsmv' );
						}
						$ok = $is_init ? ( ! empty( $result['pass'] ) && empty( $result['error'] ) ) : ( ! empty( $result['pass'] ) && ! $problems );
						?>
						<div class="notice <?php echo $ok ? 'notice-success' : 'notice-error'; ?>" style="padding:12px;">
							<p><strong><?php echo $ok ? esc_html__( 'Passed: the site answered as the protocol requires.', 'paycardsmv' ) : esc_html__( 'Failed.', 'paycardsmv' ); ?></strong></p>
							<?php foreach ( $problems as $problem ) : ?>
								<p><?php echo esc_html( $problem ); ?></p>
							<?php endforeach; ?>
						</div>
						<?php if ( isset( $result['url'] ) ) : ?>
							<table class="widefat striped" style="max-width:1000px;">
								<tbody>
									<?php if ( ! empty( $result['plugin'] ) ) : ?>
										<tr><th>Plugin</th><td><code><?php echo esc_html( $result['plugin'] ); ?></code></td></tr>
									<?php endif; ?>
									<tr><th><?php esc_html_e( 'URL', 'paycardsmv' ); ?></th><td><code><?php echo esc_html( $result['url'] ); ?></code></td></tr>
									<?php if ( ! empty( $result['curl'] ) ) : ?>
										<tr><th>curl</th><td><pre style="white-space:pre-wrap;margin:0;"><?php echo esc_html( $result['curl'] ); ?></pre></td></tr>
									<?php endif; ?>
									<tr><th><?php esc_html_e( 'Sent', 'paycardsmv' ); ?></th><td><pre style="white-space:pre-wrap;margin:0;"><?php echo esc_html( print_r( $result['fields'], true ) ); ?></pre></td></tr>
									<tr><th><?php esc_html_e( 'Signature string', 'paycardsmv' ); ?></th><td><code><?php echo esc_html( $result['base'] ); ?></code></td></tr>
									<tr><th><?php esc_html_e( 'Expected answer', 'paycardsmv' ); ?></th><td><code><?php echo esc_html( $result['expected'] ); ?></code></td></tr>
									<?php if ( isset( $result['http_code'] ) ) : ?>
										<tr><th><?php esc_html_e( 'HTTP code', 'paycardsmv' ); ?></th><td><?php echo esc_html( (string) $result['http_code'] ); ?></td></tr>
										<tr><th>Location</th><td><?php echo esc_html( $result['location'] ); ?></td></tr>
										<tr><th>Content-Type</th><td><?php echo esc_html( $result['content_type'] ); ?></td></tr>
										<?php if ( ! $is_init ) : ?>
											<tr><th><?php esc_html_e( 'Signature in the handler', 'paycardsmv' ); ?></th><td><?php echo esc_html( $result['signature_header'] ? $result['signature_header'] : '—' ); ?></td></tr>
										<?php endif; ?>
										<tr><th>
											<?php
											/* translators: %d: number of bytes */
											echo esc_html( sprintf( __( 'Answer (%d bytes)', 'paycardsmv' ), $result['body_length'] ) );
											?>
										</th><td><pre style="white-space:pre-wrap;margin:0;"><?php echo esc_html( substr( $result['body'], 0, 2000 ) ); ?></pre></td></tr>
										<tr><th><?php esc_html_e( 'Answer in hex (64 bytes)', 'paycardsmv' ); ?></th><td><code><?php echo esc_html( $result['body_hex'] ); ?></code></td></tr>
									<?php endif; ?>
									<tr><th><?php esc_html_e( 'Time', 'paycardsmv' ); ?></th><td><?php echo esc_html( ( isset( $result['elapsed_ms'] ) ? $result['elapsed_ms'] : '—' ) . ' ms' ); ?></td></tr>
								</tbody>
							</table>
						<?php endif; ?>
					<?php endif; ?>

					<h2><?php esc_html_e( 'Debug log', 'paycardsmv' ); ?></h2>
					<?php if ( ! $this->is_debug() ) : ?>
						<div class="notice notice-warning inline"><p><?php esc_html_e( 'Debug mode is off, new entries are not written. Turn it on in the mygate settings.', 'paycardsmv' ); ?></p></div>
					<?php endif; ?>
					<p><?php esc_html_e( 'File:', 'paycardsmv' ); ?> <code><?php echo esc_html( $log_path ); ?></code><br>
						<?php esc_html_e( 'Exists:', 'paycardsmv' ); ?> <?php echo esc_html( $log_exists ? $yes : $no ); ?>,
						<?php esc_html_e( 'writable:', 'paycardsmv' ); ?> <?php echo esc_html( $log_writable ? $yes : $no ); ?></p>
					<pre style="background:#fff;border:1px solid #ccd0d4;padding:10px;max-height:500px;overflow:auto;white-space:pre-wrap;"><?php echo $log_lines ? esc_html( implode( "\n", $log_lines ) ) : esc_html__( 'No entries.', 'paycardsmv' ); ?></pre>
				</div>
				<?php
			}
		}

		function add_my_gateway( $methods ) {
			$methods[] = 'WC_MYGATEWAY';
			return $methods;
		}
		add_filter( 'woocommerce_payment_gateways', 'add_my_gateway' );
	}
}

add_action( 'admin_menu', 'mygate_register_selftest_page' );

if ( ! function_exists( 'mygate_register_selftest_page' ) ) :
	function mygate_register_selftest_page() {
		add_submenu_page( 'woocommerce', __( 'mygate: test', 'paycardsmv' ), __( 'mygate: test', 'paycardsmv' ), 'manage_woocommerce', 'mygate-selftest', 'mygate_render_selftest_page' );
	}

	function mygate_render_selftest_page() {
		$gateways = function_exists( 'WC' ) ? WC()->payment_gateways()->payment_gateways() : array();
		if ( empty( $gateways['mygate'] ) ) {
			echo '<div class="wrap"><p>' . esc_html__( 'The mygate payment gateway is not loaded.', 'paycardsmv' ) . '</p></div>';
			return;
		}
		$gateways['mygate']->render_selftest_page();
	}
endif;

if ( ! function_exists( 'mygate_return_order' ) ) :
	/**
	 * Order from the backURL parameters, only when transID matches the one confirmed via checkURL.
	 */
	function mygate_return_order() {
		$number   = isset( $_REQUEST['number'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['number'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$trans_id = isset( $_REQUEST['transID'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['transID'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $number || '' === $trans_id ) {
			return null;
		}
		$order = wc_get_order( absint( strtok( $number, '-' ) ) );
		if ( ! $order || ! hash_equals( (string) $order->get_meta( '_transID' ), $trans_id ) ) {
			return null;
		}
		return $order;
	}

	function mygate_reload_order( $order_id ) {
		clean_post_cache( $order_id );
		wp_cache_delete( $order_id, 'orders' );
		return wc_get_order( $order_id );
	}

	function mygate_order_course_ids( $order ) {
		$ids = array();
		foreach ( $order->get_items() as $item ) {
			$course_id = (int) $item->get_meta( '_course_id', true );
			if ( $course_id ) {
				$ids[] = $course_id;
				continue;
			}
			$product_id = (int) $item->get_product_id();
			if ( ! $product_id ) {
				continue;
			}
			if ( 'lp_course' === get_post_type( $product_id ) ) {
				$ids[] = $product_id;
				continue;
			}
			$assigned = get_post_meta( $product_id, '_lp_woo_courses_assigned', true );
			if ( is_array( $assigned ) ) {
				$ids = array_merge( $ids, array_map( 'absint', $assigned ) );
			}
		}
		$ids = array_unique( array_filter( $ids ) );
		return array_values(
			array_filter(
				$ids,
				function ( $id ) {
					return 'lp_course' === get_post_type( $id ) && 'publish' === get_post_status( $id );
				}
			)
		);
	}

	function mygate_courses_profile_url( $order ) {
		$user_id = (int) $order->get_customer_id();
		if ( $user_id && function_exists( 'learn_press_user_profile_link' ) ) {
			$url = learn_press_user_profile_link( $user_id, 'courses' );
			if ( $url ) {
				return $url;
			}
		}
		if ( function_exists( 'learn_press_get_page_link' ) ) {
			$url = learn_press_get_page_link( 'profile' );
			if ( $url ) {
				return $url;
			}
		}
		return '';
	}
endif;

add_shortcode( 'mygate_return_success', 'mygate_success_payment' );
add_shortcode( 'mygate_return_error', 'mygate_error_payment' );

if ( ! function_exists( 'mygate_success_payment' ) ) :
	function mygate_success_payment( $atts ) {
		if ( ! empty( $_REQUEST['errorcode'] ) || ! isset( $_REQUEST['number'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return '';
		}

		$order = mygate_return_order();
		if ( ! $order ) {
			return '<div class="woocommerce"><div class="woocommerce-error">'
				. esc_html__( 'We could not find this payment. If money was charged, please contact us and quote the order number.', 'paycardsmv' )
				. '</div></div>';
		}

		// The return page may open before the payURL callback arrives.
		for ( $i = 0; $i < 5 && ! $order->is_paid(); $i++ ) {
			sleep( 1 );
			$order = mygate_reload_order( $order->get_id() );
		}

		$order_no = $order->get_order_number();
		if ( ! $order->is_paid() ) {
			return '<div class="woocommerce"><div class="woocommerce-info">'
				/* translators: %s: order number */
				. esc_html( sprintf( __( 'Payment for order #%s is being processed. Course access will open as soon as the payment is confirmed — refresh this page in a minute.', 'paycardsmv' ), $order_no ) )
				. '</div></div>';
		}

		if ( function_exists( 'WC' ) && WC()->cart ) {
			WC()->cart->empty_cart();
		}

		$html  = '<div class="woocommerce mygate-result">';
		$html .= '<div class="woocommerce-message">'
			/* translators: %s: order number */
			. esc_html( sprintf( __( 'Payment received. Order #%s is paid, thank you!', 'paycardsmv' ), $order_no ) )
			. '</div>';
		$html .= '<p>' . esc_html__( 'Amount:', 'paycardsmv' ) . ' ' . wp_kses_post( $order->get_formatted_order_total() ) . '</p>';

		$course_ids = mygate_order_course_ids( $order );
		if ( $course_ids ) {
			$html .= '<p><strong>' . esc_html( _n( 'Your course:', 'Your courses:', count( $course_ids ), 'paycardsmv' ) ) . '</strong></p><ul class="mygate-courses">';
			foreach ( $course_ids as $course_id ) {
				$html .= '<li><a href="' . esc_url( get_permalink( $course_id ) ) . '">' . esc_html( get_the_title( $course_id ) ) . '</a></li>';
			}
			$html .= '</ul>';
		}

		$profile_url = mygate_courses_profile_url( $order );
		if ( $profile_url ) {
			$html .= '<p><a class="button" href="' . esc_url( $profile_url ) . '">' . esc_html__( 'Go to my courses', 'paycardsmv' ) . '</a></p>';
		}
		$html .= '</div>';
		return $html;
	}
endif;

if ( ! function_exists( 'mygate_error_payment' ) ) :
	function mygate_error_payment( $atts ) {
		if ( empty( $_REQUEST['errorcode'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return '';
		}
		$errorcode = sanitize_text_field( wp_unslash( $_REQUEST['errorcode'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$errortext = isset( $_REQUEST['errortext'] ) ? sanitize_text_field( urldecode( wp_unslash( $_REQUEST['errortext'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$number    = isset( $_REQUEST['number'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['number'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$order = mygate_return_order();
		if ( $order && ! $order->is_paid() ) {
			/* translators: 1: error code, 2: error text */
			$order->update_status( 'cancelled', sprintf( __( 'Payment gateway error %1$s: %2$s', 'paycardsmv' ), $errorcode, $errortext ) );
		}
		$order_no = $order ? $order->get_order_number() : absint( strtok( $number, '-' ) );

		$html  = '<div class="woocommerce mygate-result"><div class="woocommerce-error">';
		$html .= $order_no
			/* translators: %s: order number */
			? esc_html( sprintf( __( 'Payment for order #%s failed.', 'paycardsmv' ), $order_no ) )
			: esc_html__( 'Payment failed.', 'paycardsmv' );
		if ( $errortext || $errorcode ) {
			$html .= '<br>' . esc_html( trim( $errortext . ' (' . $errorcode . ')' ) );
		}
		$html .= '</div>';
		$courses_url = function_exists( 'learn_press_get_page_link' ) ? learn_press_get_page_link( 'courses' ) : '';
		if ( ! $courses_url ) {
			$courses_url = wc_get_page_permalink( 'shop' );
		}
		$html .= '<p><a class="button" href="' . esc_url( $courses_url ) . '">' . esc_html__( 'Back to courses', 'paycardsmv' ) . '</a></p>';
		$html .= '</div>';
		return $html;
	}
endif;
