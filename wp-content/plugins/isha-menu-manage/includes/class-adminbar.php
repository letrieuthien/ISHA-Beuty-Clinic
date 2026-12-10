<?php
/**
 * Ẩn mục của thanh admin (admin bar) theo vai trò, cả trong wp-admin lẫn ngoài site.
 *
 * - Cấu hình nằm trong isha_menu_config['adminbar'] (cùng Lưu, Xuất/Nhập, Phiên bản với menu).
 * - Danh sách mục để chọn: ảnh chụp các mục cấp 1 của thanh admin mỗi khi người quản trị (manage_options) mở một trang
 *   có thanh admin (option isha_menu_adminbar_nodes, không autoload, chỉ ghi khi đổi). Mục chỉ có ngoài site (Tuỳ biến,
 *   Sửa trang…) xuất hiện sau khi người quản trị xem site ít nhất một lần.
 * - Áp ở wp_before_admin_bar_render (sau mọi plugin thêm mục). Bản nhẹ: chỉ ẩn mục cấp 1 (ẩn mục cha là ẩn cả mục con).
 * - Không bao giờ ẩn: tài khoản / đăng xuất, nút mở menu trên điện thoại, các nút của ISHA Menu.
 *
 * @package ISHA_Menu_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_Menu_Adminbar {

	const SNAPSHOT = 'isha_menu_adminbar_nodes';

	/** Mục không bao giờ ẩn được. */
	const PROTECTED_NODES = array( 'my-account', 'user-actions', 'user-info', 'edit-profile', 'logout', 'top-secondary', 'root-default', 'menu-toggle', 'isha-menu-search', 'isha-menu-edit' );

	public static function init() {
		add_action( 'wp_before_admin_bar_render', array( __CLASS__, 'apply' ), PHP_INT_MAX );
	}

	/**
	 * Gỡ mục bị ẩn với người dùng hiện tại (và chụp danh sách mục cho người quản trị).
	 */
	public static function apply() {
		global $wp_admin_bar;
		if ( ! is_object( $wp_admin_bar ) || ! method_exists( $wp_admin_bar, 'get_nodes' ) ) {
			return;
		}
		if ( current_user_can( 'manage_options' ) ) {
			self::snapshot( $wp_admin_bar );
		}
		if ( ISHA_Menu_Safe_Mode::active() ) {
			return;
		}
		$config = ISHA_Menu_Config::get();
		if ( empty( $config['adminbar'] ) ) {
			return;
		}
		foreach ( self::hidden_nodes( $config['adminbar'], ISHA_Menu_Visibility::current_roles() ) as $node ) {
			$wp_admin_bar->remove_node( $node );
		}
	}

	/**
	 * id mục bị ẩn với tập vai trò. Thuần, kiểm thử được.
	 *
	 * @param array    $map   id mục => vai trò bị ẩn.
	 * @param string[] $roles Vai trò của người dùng.
	 * @return string[]
	 */
	public static function hidden_nodes( array $map, array $roles ) {
		$out = array();
		foreach ( $map as $node => $hidden ) {
			if ( in_array( (string) $node, self::PROTECTED_NODES, true ) ) {
				continue;
			}
			if ( ISHA_Menu_Visibility::node_hidden( array( 'hidden' => (array) $hidden ), $roles ) ) {
				$out[] = (string) $node;
			}
		}
		return $out;
	}

	/**
	 * Tên dễ hiểu cho các mục có sẵn của WordPress (mục của plugin dùng tên hiển thị của chính nó).
	 *
	 * @return array
	 */
	public static function known_labels() {
		return array(
			'wp-logo'     => __( 'Logo WordPress (giới thiệu, tài liệu WordPress)', 'isha-menu-manage' ),
			'site-name'   => __( 'Tên website (xem trang / về Bảng tin)', 'isha-menu-manage' ),
			'updates'     => __( 'Cập nhật', 'isha-menu-manage' ),
			'comments'    => __( 'Bình luận', 'isha-menu-manage' ),
			'new-content' => __( '+ Mới (viết bài, thêm trang…)', 'isha-menu-manage' ),
			'customize'   => __( 'Tuỳ biến giao diện', 'isha-menu-manage' ),
			'edit'        => __( 'Sửa trang đang xem', 'isha-menu-manage' ),
			'view'        => __( 'Xem trang', 'isha-menu-manage' ),
			'search'      => __( 'Tìm kiếm (ngoài site)', 'isha-menu-manage' ),
			'archive'     => __( 'Xem danh sách', 'isha-menu-manage' ),
			'site-editor' => __( 'Sửa giao diện (trình sửa site)', 'isha-menu-manage' ),
		);
	}

	/**
	 * Chữ hiển thị của một mục (bỏ thẻ, bỏ chữ cho trình đọc màn hình, bỏ số đếm).
	 *
	 * @param string $title Tiêu đề HTML.
	 * @return string
	 */
	public static function plain_title( $title ) {
		$title = preg_replace( '#<span[^>]*class="[^"]*screen-reader-text[^"]*"[^>]*>.*?</span>#is', '', (string) $title );
		$title = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $title ) ) );
		$title = trim( preg_replace( array( '/^(\d+\s*)+/u', '/(\s*\d+)+$/u' ), '', $title ) ); // Số đếm đầu/cuối.
		return function_exists( 'mb_substr' ) ? mb_substr( $title, 0, 60 ) : substr( $title, 0, 60 );
	}

	/**
	 * Ghi lại các mục cấp 1 đang có (gộp trong admin và ngoài site).
	 *
	 * @param WP_Admin_Bar $bar Thanh admin.
	 */
	private static function snapshot( $bar ) {
		$nodes = $bar->get_nodes();
		if ( ! is_array( $nodes ) ) {
			return;
		}
		$where  = is_admin() ? 'admin' : 'front';
		$stored = get_option( self::SNAPSHOT, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$next   = $stored;

		foreach ( $nodes as $id => $node ) {
			$parent = isset( $node->parent ) ? (string) $node->parent : '';
			if ( ( '' !== $parent && 'top-secondary' !== $parent && 'root-default' !== $parent ) || in_array( (string) $id, self::PROTECTED_NODES, true ) || ! empty( $node->group ) ) {
				continue;
			}
			$label = self::plain_title( isset( $node->title ) ? $node->title : '' );
			$prev  = isset( $next[ $id ] ) && is_array( $next[ $id ] ) ? $next[ $id ] : array( 'where' => array() );

			$next[ $id ] = array(
				'label' => '' !== $label ? $label : ( isset( $prev['label'] ) ? $prev['label'] : (string) $id ),
				'where' => array_values( array_unique( array_merge( (array) $prev['where'], array( $where ) ) ) ),
			);
		}
		if ( count( $next ) > 60 ) {
			$next = array_slice( $next, 0, 60, true );
		}
		if ( $next !== $stored ) {
			update_option( self::SNAPSHOT, $next, false );
		}
	}

	/**
	 * Danh sách mục cho trình chỉnh sửa.
	 *
	 * @param array $config_map Cấu hình adminbar đang lưu (để liệt kê cả mục đã cấu hình nhưng chưa chụp được).
	 * @return array array( array( 'id', 'label', 'where' => string[] ) )
	 */
	public static function editor_nodes( array $config_map ) {
		$stored = get_option( self::SNAPSHOT, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$known  = self::known_labels();
		$out    = array();
		foreach ( $stored as $id => $info ) {
			$out[ $id ] = array(
				'id'    => (string) $id,
				'label' => isset( $known[ $id ] ) ? $known[ $id ] : ( isset( $info['label'] ) ? (string) $info['label'] : (string) $id ),
				'where' => isset( $info['where'] ) ? array_values( (array) $info['where'] ) : array(),
			);
		}
		foreach ( array_keys( $config_map ) as $id ) {
			if ( ! isset( $out[ $id ] ) ) {
				$out[ $id ] = array(
					'id'    => (string) $id,
					'label' => isset( $known[ $id ] ) ? $known[ $id ] : (string) $id,
					'where' => array(),
				);
			}
		}
		return array_values( $out );
	}
}
