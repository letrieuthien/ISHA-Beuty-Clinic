<?php
/**
 * Nút "Sửa menu" trên thanh admin: mở Cài đặt › ISHA Menu và chọn sẵn mục menu của trang đang xem.
 *
 * Mục đang xem lấy từ $parent_file / $submenu_file (WordPress đã tính khi in sidebar; thanh admin in sau sidebar),
 * tra ra id qua ISHA_Menu_Applier::lookup(), gửi sang trình chỉnh sửa bằng tham số ?focus=<id>.
 * Chỉ hiện với người có quyền manage_options, trong wp-admin, trừ chính trang ISHA Menu.
 *
 * @package ISHA_Menu_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_Menu_Edit_Link {

	const PARAM = 'focus';

	public static function init() {
		add_action( 'admin_bar_menu', array( __CLASS__, 'node' ), 998 );
	}

	/**
	 * Thêm nút.
	 *
	 * @param WP_Admin_Bar $bar Thanh admin.
	 */
	public static function node( $bar ) {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		global $parent_file, $submenu_file, $plugin_page;
		if ( ISHA_Menu_Admin_Page::SLUG === $plugin_page ) {
			return;
		}

		$id   = ISHA_Menu_Applier::lookup( (string) $parent_file, (string) $submenu_file );
		$args = '' !== $id ? array( self::PARAM => rawurlencode( $id ) ) : array();

		$bar->add_node(
			array(
				'id'     => 'isha-menu-edit',
				'parent' => 'top-secondary',
				'title'  => '<span class="ab-icon" aria-hidden="true"></span><span class="ab-label">' . esc_html__( 'Sửa menu', 'isha-menu-manage' ) . '</span>',
				'href'   => ISHA_Menu_Admin_Page::url( $args ),
				'meta'   => array(
					'class' => 'isha-menu-edit-link',
					'title' => '' !== $id
						? __( 'Mở ISHA Menu và chọn sẵn mục menu của trang này', 'isha-menu-manage' )
						: __( 'Mở ISHA Menu', 'isha-menu-manage' ),
				),
			)
		);
	}
}
