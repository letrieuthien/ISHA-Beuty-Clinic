<?php
/**
 * AJAX của trình chỉnh sửa: lưu, nhập JSON, khôi phục một phiên bản, khôi phục mặc định.
 * Mọi thao tác ghi kiểm tra nonce và quyền manage_options, và lưu cấu hình đang có thành một phiên bản trước khi thay.
 *
 * @package ISHA_Menu_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_Menu_Ajax {

	const NONCE = 'isha_menu_editor';

	public static function init() {
		add_action( 'wp_ajax_isha_menu_save', array( __CLASS__, 'save' ) );
		add_action( 'wp_ajax_isha_menu_import', array( __CLASS__, 'import' ) );
		add_action( 'wp_ajax_isha_menu_restore', array( __CLASS__, 'restore' ) );
		add_action( 'wp_ajax_isha_menu_reset', array( __CLASS__, 'reset' ) );
	}

	/**
	 * Kiểm tra nonce và quyền; dừng với lỗi 403 nếu không đạt.
	 */
	private static function guard() {
		if ( ! check_ajax_referer( self::NONCE, 'nonce', false ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Phiên làm việc đã hết hạn hoặc bạn không có quyền. Tải lại trang rồi thử lại.', 'isha-menu-manage' ) ), 403 );
		}
	}

	/**
	 * Đọc tham số config (JSON). Dừng với lỗi 400 nếu không hợp lệ.
	 *
	 * @return string
	 */
	private static function read_config() {
		$raw = isset( $_POST['config'] ) ? wp_unslash( $_POST['config'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Missing -- đã kiểm tra nonce trong guard(); JSON, làm sạch từng trường trong ISHA_Menu_Config::sanitize().
		if ( ! is_string( $raw ) || '' === $raw || strlen( $raw ) > 500000 || ! is_array( json_decode( $raw, true ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Dữ liệu cấu hình không hợp lệ.', 'isha-menu-manage' ) ), 400 );
		}
		return $raw;
	}

	/**
	 * Thay cấu hình, lưu bản đang có thành phiên bản trước đó.
	 *
	 * @param mixed  $raw  Cấu hình mới.
	 * @param string $kind Lý do.
	 * @return array Cấu hình đã lưu.
	 */
	private static function replace( $raw, $kind ) {
		$current = ISHA_Menu_Config::stored();
		$next    = ISHA_Menu_Config::sanitize( $raw );
		if ( $current !== $next && ISHA_Menu_Config::has_content( $current ) ) {
			ISHA_Menu_Revisions::push( $current, $kind );
		}
		return ISHA_Menu_Config::save( $next );
	}

	/**
	 * Lưu cấu hình từ trình chỉnh sửa.
	 */
	public static function save() {
		self::guard();
		$config = self::replace( self::read_config(), 'save' );
		wp_send_json_success( array( 'config' => $config ) );
	}

	/**
	 * Nhập cấu hình từ tệp JSON (đã đọc ở trình duyệt). Nhận cả tệp xuất đầy đủ ({ plugin, config }) lẫn { version, tree }.
	 */
	public static function import() {
		self::guard();
		$data = json_decode( self::read_config(), true );
		if ( isset( $data['config'] ) && is_array( $data['config'] ) ) {
			$data = $data['config'];
		}
		if ( ! is_array( $data ) || ! ISHA_Menu_Config::has_content( ISHA_Menu_Config::sanitize( $data ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Tệp không chứa cấu hình menu nào.', 'isha-menu-manage' ) ), 400 );
		}
		$config = self::replace( $data, 'import' );
		wp_send_json_success( array( 'config' => $config ) );
	}

	/**
	 * Khôi phục một phiên bản cũ (cấu hình đang có trở thành phiên bản mới nhất, nên khôi phục cũng hoàn tác được).
	 */
	public static function restore() {
		self::guard();
		$index = isset( $_POST['index'] ) ? absint( $_POST['index'] ) : -1; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- đã kiểm tra trong guard().
		$rev   = ISHA_Menu_Revisions::get( $index );
		if ( ! $rev ) {
			wp_send_json_error( array( 'message' => __( 'Không tìm thấy phiên bản này. Tải lại trang rồi thử lại.', 'isha-menu-manage' ) ), 404 );
		}
		$config = self::replace( $rev['config'], 'restore' );
		wp_send_json_success( array( 'config' => $config ) );
	}

	/**
	 * Khôi phục mặc định (xoá cấu hình; bản đang có được giữ trong phiên bản).
	 */
	public static function reset() {
		self::guard();
		$current = ISHA_Menu_Config::stored();
		if ( ISHA_Menu_Config::has_content( $current ) ) {
			ISHA_Menu_Revisions::push( $current, 'reset' );
		}
		ISHA_Menu_Config::reset();
		wp_send_json_success();
	}
}
