<?php
/**
 * Tìm nhanh menu admin: Ctrl+K (Cmd+K trên Mac) hoặc nút "Tìm menu" trên thanh admin.
 *
 * Danh sách lấy từ chính sidebar đang hiển thị (assets/js/quick-search.js đọc #adminmenu), nên tự đúng với quyền, menu bị
 * ẩn theo vai trò, tên đã đổi và nhóm. Không truy vấn máy chủ.
 * Tắt: add_filter( 'isha_menu_quick_search_enabled', '__return_false' ).
 *
 * @package ISHA_Menu_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_Menu_Quick_Search {

	const HANDLE = 'isha-menu-quick-search';

	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ), 100 );
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 999 );
	}

	/**
	 * Có bật không.
	 *
	 * @return bool
	 */
	public static function enabled() {
		return is_admin() && is_user_logged_in() && (bool) apply_filters( 'isha_menu_quick_search_enabled', true );
	}

	public static function enqueue() {
		if ( ! self::enabled() ) {
			return;
		}
		$css = 'assets/css/quick-search.css';
		$js  = 'assets/js/quick-search.js';
		if ( ! is_file( ISHA_MENU_DIR . $css ) || ! is_file( ISHA_MENU_DIR . $js ) ) {
			return;
		}
		$deps = wp_style_is( 'isha-admin', 'registered' ) ? array( 'isha-admin' ) : array();
		wp_enqueue_style( self::HANDLE, ISHA_MENU_URL . $css, $deps, (string) filemtime( ISHA_MENU_DIR . $css ) );
		wp_enqueue_script( self::HANDLE, ISHA_MENU_URL . $js, array(), (string) filemtime( ISHA_MENU_DIR . $js ), true );
		wp_add_inline_script(
			self::HANDLE,
			'window.ishaMenuSearch = ' . wp_json_encode(
				array(
					'title'       => __( 'Tìm menu', 'isha-menu-manage' ),
					'placeholder' => __( 'Gõ tên menu, ví dụ: đặt lịch, liệu trình…', 'isha-menu-manage' ),
					'empty'       => __( 'Không có menu nào khớp.', 'isha-menu-manage' ),
					'hint'        => __( '↑ ↓ để chọn · Enter để mở · Esc để đóng', 'isha-menu-manage' ),
					'close'       => __( 'Đóng', 'isha-menu-manage' ),
					'results'     => __( '%d kết quả', 'isha-menu-manage' ),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Nút "Tìm menu" trên thanh admin (chỉ trong wp-admin), để người không dùng phím tắt và trên điện thoại vẫn mở được.
	 *
	 * @param WP_Admin_Bar $bar Thanh admin.
	 */
	public static function admin_bar( $bar ) {
		if ( ! self::enabled() ) {
			return;
		}
		$mac = isset( $_SERVER['HTTP_USER_AGENT'] ) && false !== stripos( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 'Mac' );
		$bar->add_node(
			array(
				'id'     => 'isha-menu-search',
				'parent' => 'top-secondary',
				'title'  => '<span class="ab-icon" aria-hidden="true"></span><span class="ab-label">' . esc_html__( 'Tìm menu', 'isha-menu-manage' ) . '</span><kbd class="isha-qs-kbd">' . ( $mac ? '⌘K' : 'Ctrl K' ) . '</kbd>',
				'href'   => '#isha-menu-search',
				'meta'   => array(
					'class' => 'isha-qs-trigger',
					'title' => __( 'Tìm menu (Ctrl+K)', 'isha-menu-manage' ),
				),
			)
		);
	}
}
