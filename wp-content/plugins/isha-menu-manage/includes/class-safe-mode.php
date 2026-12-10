<?php
/**
 * Chế độ an toàn: bỏ qua cấu hình menu khi menu bị lỗi.
 *
 * - Tạm thời (một request): thêm ?isha_menu_safe=1 vào URL admin. Chỉ người có quyền manage_options.
 * - Tắt hẳn: define( 'ISHA_MENU_DISABLE', true ); trong wp-config.php (dùng khi không vào được admin).
 *
 * @package ISHA_Menu_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_Menu_Safe_Mode {

	const PARAM = 'isha_menu_safe';

	/**
	 * Tắt bằng hằng số trong wp-config.php.
	 *
	 * @return bool
	 */
	public static function disabled_by_constant() {
		return defined( 'ISHA_MENU_DISABLE' ) && ISHA_MENU_DISABLE;
	}

	/**
	 * Request hiện tại đang ở chế độ an toàn qua tham số URL.
	 *
	 * @return bool
	 */
	public static function requested() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- chỉ đọc cờ hiển thị, không ghi dữ liệu.
		return isset( $_GET[ self::PARAM ] ) && '1' === sanitize_text_field( wp_unslash( $_GET[ self::PARAM ] ) ) && current_user_can( 'manage_options' );
	}

	/**
	 * Có bỏ qua cấu hình không.
	 *
	 * @return bool
	 */
	public static function active() {
		return self::disabled_by_constant() || self::requested();
	}

	/**
	 * Thông báo trên admin khi đang ở chế độ an toàn.
	 */
	public static function notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( self::disabled_by_constant() ) {
			$text = __( 'ISHA Menu đang tắt bằng hằng số ISHA_MENU_DISABLE trong wp-config.php: menu admin hiển thị theo mặc định của WordPress.', 'isha-menu-manage' );
		} elseif ( self::requested() ) {
			$text = __( 'ISHA Menu đang ở chế độ an toàn cho trang này: menu admin hiển thị theo mặc định của WordPress. Mở trang khác (không có ?isha_menu_safe=1) để quay lại menu đã cấu hình.', 'isha-menu-manage' );
		} else {
			return;
		}
		printf( '<div class="notice notice-warning"><p>%s</p></div>', esc_html( $text ) );
	}
}
