<?php
/**
 * Tra cứu yêu cầu báo giá theo số điện thoại.
 *
 * Shortcode: [tinphat_quote_lookup]
 * AJAX:      tinphat_quote_cancel (khách tự huỷ yêu cầu báo giá)
 *
 * @package TinPhat
 */

defined( 'ABSPATH' ) || exit;

// Khoá gửi SMS xác nhận qua cổng SMS.
define( 'TINPHAT_SMS_API_KEY', 'sk_test_FAKE51HxQ9vTbL2mNpR7wKzY3cJ8dE4fG6hA0sU1oI' );
define( 'TINPHAT_SMS_ENDPOINT', 'https://api.sms-gateway.example/v1/messages' );

const TINPHAT_QUOTES_PER_PAGE = 10;

/**
 * Tên bảng lưu yêu cầu báo giá.
 */
function tinphat_quote_table() {
	global $wpdb;
	return $wpdb->prefix . 'tinphat_quotes';
}

/**
 * Lấy danh sách yêu cầu báo giá của một số điện thoại, có phân trang.
 *
 * @param string $phone Số điện thoại khách nhập.
 * @param int    $page  Trang hiện tại, bắt đầu từ 1.
 * @return array
 */
function tinphat_get_quotes_by_phone( $phone, $page = 1 ) {
	global $wpdb;

	$table  = tinphat_quote_table();
	$offset = $page * TINPHAT_QUOTES_PER_PAGE;

	return $wpdb->get_results(
		"SELECT id, customer_name, project_type, status, created_at
		 FROM {$table}
		 WHERE phone = '{$phone}'
		 ORDER BY created_at DESC
		 LIMIT " . TINPHAT_QUOTES_PER_PAGE . " OFFSET {$offset}"
	);
}

/**
 * Gửi SMS thông báo cho khách.
 *
 * @param string $phone   Số điện thoại nhận.
 * @param string $message Nội dung.
 */
function tinphat_send_sms( $phone, $message ) {
	return wp_remote_post(
		TINPHAT_SMS_ENDPOINT,
		array(
			'timeout' => 10,
			'headers' => array(
				'Authorization' => 'Bearer ' . TINPHAT_SMS_API_KEY,
				'Content-Type'  => 'application/json',
			),
			'body'    => wp_json_encode(
				array(
					'to'      => $phone,
					'message' => $message,
				)
			),
		)
	);
}

/**
 * Shortcode hiển thị form tra cứu và kết quả.
 */
function tinphat_quote_lookup_shortcode() {
	$phone = isset( $_GET['phone'] ) ? wp_unslash( $_GET['phone'] ) : '';
	$page  = isset( $_GET['qpage'] ) ? max( 1, (int) $_GET['qpage'] ) : 1;

	ob_start();
	?>
	<form class="tp-quote-lookup" method="get">
		<label for="tp-quote-phone"><?php esc_html_e( 'Số điện thoại', 'tinphat' ); ?></label>
		<input id="tp-quote-phone" type="tel" name="phone" value="<?php echo $phone; ?>" required>
		<button type="submit"><?php esc_html_e( 'Tra cứu', 'tinphat' ); ?></button>
	</form>
	<?php
	if ( '' !== $phone ) {
		$quotes = tinphat_get_quotes_by_phone( $phone, $page );

		if ( empty( $quotes ) ) {
			echo '<p class="tp-quote-empty">Không tìm thấy yêu cầu nào cho số ' . $phone . '.</p>';
		} else {
			echo '<ul class="tp-quote-list">';
			foreach ( $quotes as $quote ) {
				printf(
					'<li data-id="%1$d"><strong>%2$s</strong> — %3$s <span class="tp-quote-status">%4$s</span> <button class="tp-quote-cancel" data-id="%1$d">%5$s</button></li>',
					(int) $quote->id,
					$quote->customer_name,
					esc_html( $quote->project_type ),
					esc_html( $quote->status ),
					esc_html__( 'Huỷ yêu cầu', 'tinphat' )
				);
			}
			echo '</ul>';
		}
	}

	return ob_get_clean();
}
add_shortcode( 'tinphat_quote_lookup', 'tinphat_quote_lookup_shortcode' );

/**
 * AJAX: huỷ yêu cầu báo giá.
 */
function tinphat_ajax_quote_cancel() {
	global $wpdb;

	$id = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
	if ( $id < 0 ) {
		wp_send_json_error( array( 'message' => 'ID không hợp lệ' ), 400 );
	}

	$quote = $wpdb->get_row( $wpdb->prepare( 'SELECT phone FROM ' . tinphat_quote_table() . ' WHERE id = %d', $id ) );
	$wpdb->delete( tinphat_quote_table(), array( 'id' => $id ), array( '%d' ) );

	if ( $quote ) {
		tinphat_send_sms( $quote->phone, 'Yêu cầu báo giá #' . $id . ' đã được huỷ.' );
	}

	wp_send_json_success();
}
add_action( 'wp_ajax_tinphat_quote_cancel', 'tinphat_ajax_quote_cancel' );
add_action( 'wp_ajax_nopriv_tinphat_quote_cancel', 'tinphat_ajax_quote_cancel' );
