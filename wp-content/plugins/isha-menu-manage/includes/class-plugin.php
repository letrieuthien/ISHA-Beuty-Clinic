<?php
/**
 * Khởi động plugin: đăng ký hook.
 *
 * Thứ tự trên admin_menu: mọi plugin đăng ký menu → Applier (PHP_INT_MAX) đọc bản gốc (Collector) rồi áp cấu hình.
 * Plugin thêm mục ở PHP_INT_MAX mà nạp sau plugin này (theo thứ tự tên thư mục) sẽ nối mục vào sau khi áp; mục đó vẫn hiện,
 * chỉ không có trong trình chỉnh sửa.
 *
 * @package ISHA_Menu_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_Menu_Plugin {

	/**
	 * Plugin menu cũ cần tắt khi dùng ISHA Menu (cùng sửa $menu nên chạy song song sẽ cho kết quả khó đoán).
	 */
	const LEGACY = array(
		'remenu/remenu.php'                           => 'ReMenu',
		'maestro-menu-editor/maestro-menu-editor.php' => 'Maestro',
	);

	public static function init() {
		load_plugin_textdomain( 'isha-menu-manage', false, dirname( plugin_basename( ISHA_MENU_FILE ) ) . '/languages' );

		// Thanh admin hiện cả ngoài site nên phần ẩn mục thanh admin chạy ở mọi nơi.
		ISHA_Menu_Adminbar::init();

		if ( ! is_admin() ) {
			return;
		}

		// Đọc menu gốc rồi áp cấu hình trong cùng một callback, sau mọi plugin khác.
		add_action( 'admin_menu', array( 'ISHA_Menu_Applier', 'apply' ), PHP_INT_MAX );

		ISHA_Menu_Sidebar::init();
		ISHA_Menu_Admin_Page::init();
		ISHA_Menu_Ajax::init();
		ISHA_Menu_Access::init();
		ISHA_Menu_Quick_Search::init();
		ISHA_Menu_Edit_Link::init();

		add_action( 'admin_notices', array( 'ISHA_Menu_Safe_Mode', 'notice' ) );
		add_action( 'admin_notices', array( __CLASS__, 'legacy_notice' ) );
	}

	/**
	 * Nhắc tắt ReMenu / Maestro.
	 */
	public static function legacy_notice() {
		if ( ! current_user_can( 'activate_plugins' ) || ! function_exists( 'is_plugin_active' ) ) {
			return;
		}
		$active = array();
		foreach ( self::LEGACY as $file => $name ) {
			if ( is_plugin_active( $file ) ) {
				$active[] = $name;
			}
		}
		if ( ! $active ) {
			return;
		}
		printf(
			'<div class="notice notice-warning"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: %s: tên plugin, ngăn bằng dấu phẩy. */
					__( 'ISHA Menu thay thế %s. Hãy tắt các plugin này trước khi cấu hình menu: chúng cùng sửa menu admin nên chạy song song sẽ cho kết quả khó đoán, và mục bị chúng ẩn sẽ không hiện trong ISHA Menu.', 'isha-menu-manage' ),
					implode( ', ', $active )
				)
			)
		);
	}
}
