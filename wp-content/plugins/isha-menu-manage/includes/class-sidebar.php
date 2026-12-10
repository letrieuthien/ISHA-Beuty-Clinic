<?php
/**
 * Nhóm thu gọn được trên sidebar admin.
 *
 * Applier in mỗi nhóm thành một mục phân cách (li.isha-menu-group); sidebar-groups.js thay bằng tiêu đề có nút thu gọn/mở,
 * nhớ trạng thái trong trình duyệt của từng người. Không có JS: nhóm hiện như đường phân cách thường, mọi mục vẫn thấy đủ.
 *
 * @package ISHA_Menu_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_Menu_Sidebar {

	const HANDLE = 'isha-menu-sidebar';

	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ), 100 ); // Sau isha-admin.css (ưu tiên 99).
	}

	/**
	 * Nạp CSS/JS khi có ít nhất một nhóm được in.
	 */
	public static function enqueue() {
		$result = ISHA_Menu_Applier::result();
		if ( empty( $result['groups'] ) && empty( $result['soft'] ) && empty( $result['soft_tops'] ) ) {
			return;
		}

		$css = 'assets/css/sidebar-groups.css';
		$js  = 'assets/js/sidebar-groups.js';
		if ( ! is_file( ISHA_MENU_DIR . $css ) || ! is_file( ISHA_MENU_DIR . $js ) ) {
			return;
		}

		// Nạp sau isha-admin.css của isha-core (nếu có) để dùng token màu và thắng các quy tắc menu của nó.
		$deps = wp_style_is( 'isha-admin', 'registered' ) ? array( 'isha-admin' ) : array();
		wp_enqueue_style( self::HANDLE, ISHA_MENU_URL . $css, $deps, (string) filemtime( ISHA_MENU_DIR . $css ) );
		wp_enqueue_script( self::HANDLE, ISHA_MENU_URL . $js, array(), (string) filemtime( ISHA_MENU_DIR . $js ), true );

		$groups = array();
		foreach ( isset( $result['groups'] ) ? (array) $result['groups'] : array() as $gid => $label ) {
			$groups[] = array(
				'id'    => (string) $gid,
				'label' => (string) $label,
			);
		}
		wp_add_inline_script(
			self::HANDLE,
			'window.ishaMenuGroups = ' . wp_json_encode(
				array(
					'groups'      => $groups,
					'soft'        => isset( $result['soft'] ) ? array_values( (array) $result['soft'] ) : array(),
					'storageKey'  => 'isha_menu_collapsed_' . get_current_blog_id(),
					'expandLabel' => __( 'Mở nhóm', 'isha-menu-manage' ),
					'foldLabel'   => __( 'Thu gọn nhóm', 'isha-menu-manage' ),
				)
			) . ';',
			'before'
		);
	}
}
