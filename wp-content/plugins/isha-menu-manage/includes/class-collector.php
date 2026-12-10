<?php
/**
 * Đọc menu admin gốc (sau khi mọi plugin đã đăng ký, trước khi áp cấu hình).
 *
 * - index(): lập chỉ mục mục menu theo id ổn định (dùng chung cho Applier, viết thuần để kiểm thử được).
 * - capture(): gọi từ ISHA_Menu_Applier::apply() (admin_menu, PHP_INT_MAX), giữ bản gốc cho request hiện tại và lưu ảnh chụp
 *   (option isha_menu_snapshot, không autoload) cho trình chỉnh sửa khi người quản trị mở admin. Chỉ ghi khi menu đổi.
 *
 * @package ISHA_Menu_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_Menu_Collector {

	const SNAPSHOT_OPTION = 'isha_menu_snapshot';

	/**
	 * Menu gốc của request hiện tại.
	 *
	 * @var array|null array( 'menu' => array, 'submenu' => array )
	 */
	private static $original = null;

	/**
	 * Bộ nhớ đệm id đã chuẩn hoá.
	 *
	 * @var array
	 */
	private static $id_cache = array();

	/**
	 * Hook admin_menu: giữ bản gốc và cập nhật ảnh chụp.
	 */
	public static function capture() {
		global $menu, $submenu;

		self::$original = array(
			'menu'    => is_array( $menu ) ? $menu : array(),
			'submenu' => is_array( $submenu ) ? $submenu : array(),
		);

		if ( current_user_can( 'manage_options' ) ) {
			self::maybe_save_snapshot( self::$original['menu'], self::$original['submenu'] );
		}
	}

	/**
	 * Menu gốc của request hiện tại (null nếu chưa chạy capture).
	 *
	 * @return array|null
	 */
	public static function original() {
		return self::$original;
	}

	/**
	 * id ổn định của một slug menu.
	 *
	 * Slug dạng post.php?post=<ID>… (ví dụ mục "Trang chủ", "Giới thiệu" của isha-core) đổi theo ID giữa máy dev và production,
	 * nên được đổi thành "post:<post_type>/<post_name>" để cấu hình xuất/nhập giữa hai nơi vẫn khớp.
	 *
	 * @param string $slug Slug trong $menu / $submenu.
	 * @return string
	 */
	public static function item_id( $slug ) {
		$slug = html_entity_decode( (string) $slug, ENT_QUOTES, 'UTF-8' );
		if ( isset( self::$id_cache[ $slug ] ) ) {
			return self::$id_cache[ $slug ];
		}
		$id = $slug;
		if ( preg_match( '/^post\.php\?post=(\d+)(?:&|$)/', $slug, $m ) && function_exists( 'get_post' ) ) {
			$post = get_post( (int) $m[1] );
			if ( $post && '' !== $post->post_name ) {
				$id = 'post:' . $post->post_type . '/' . $post->post_name;
			}
		}
		$id                       = ISHA_Menu_Config::clean_id( $id );
		self::$id_cache[ $slug ] = $id;
		return $id;
	}

	/**
	 * Tách tên menu thành phần chữ và phần đuôi HTML (số đếm, bong bóng thông báo…).
	 * "Đặt lịch <span class="awaiting-mod">3</span>" → array( 'Đặt lịch', '<span class="awaiting-mod">3</span>' ).
	 *
	 * @param string $raw Tên gốc (HTML).
	 * @return array array( chữ, đuôi )
	 */
	public static function split_label( $raw ) {
		$raw = (string) $raw;
		$pos = strpos( $raw, '<' );
		if ( false === $pos || 0 === $pos ) {
			return array( trim( wp_strip_all_tags( $raw ) ), '' );
		}
		return array( trim( wp_strip_all_tags( substr( $raw, 0, $pos ) ) ), trim( substr( $raw, $pos ) ) );
	}

	/**
	 * Mục có phải đường phân cách không.
	 *
	 * @param array $item Mục của $menu.
	 * @return bool
	 */
	public static function is_separator( array $item ) {
		return isset( $item[4] ) && false !== strpos( (string) $item[4], 'wp-menu-separator' );
	}

	/**
	 * Lập chỉ mục menu.
	 *
	 * @param array $menu    $menu.
	 * @param array $submenu $submenu.
	 * @return array array(
	 *   'tops'  => array( id, ... ) theo thứ tự gốc (không có đường phân cách),
	 *   'items' => array( id => array( 'kind' => 'top'|'sub', 'raw' => array, 'slug', 'parent_slug', 'parent_id', 'children' => ids ) ),
	 *   'subs'  => array( id, ... ) theo thứ tự gốc,
	 * )
	 */
	public static function index( array $menu, array $submenu ) {
		ksort( $menu, SORT_NATURAL );

		$out = array(
			'tops'  => array(),
			'items' => array(),
			'subs'  => array(),
		);

		foreach ( $menu as $item ) {
			if ( ! is_array( $item ) || ! isset( $item[2] ) || self::is_separator( $item ) ) {
				continue;
			}
			$slug = (string) $item[2];
			$id   = self::item_id( $slug );
			if ( '' === $id || isset( $out['items'][ $id ] ) ) {
				continue;
			}
			$out['tops'][]        = $id;
			$out['items'][ $id ] = array(
				'kind'        => 'top',
				'raw'         => $item,
				'slug'        => $slug,
				'parent_slug' => '',
				'parent_id'   => '',
				'children'    => array(),
			);

			if ( empty( $submenu[ $slug ] ) || ! is_array( $submenu[ $slug ] ) ) {
				continue;
			}
			$subs = $submenu[ $slug ];
			ksort( $subs, SORT_NATURAL );
			foreach ( $subs as $sub ) {
				if ( ! is_array( $sub ) || ! isset( $sub[2] ) ) {
					continue;
				}
				$sid = $id . '|' . self::item_id( $sub[2] );
				if ( isset( $out['items'][ $sid ] ) ) {
					continue;
				}
				$out['items'][ $sid ]           = array(
					'kind'        => 'sub',
					'raw'         => array_slice( array_values( $sub ), 0, 4 ) + array( '', 'read', '', '' ),
					'slug'        => (string) $sub[2],
					'parent_slug' => $slug,
					'parent_id'   => $id,
					'children'    => array(),
				);
				$out['items'][ $id ]['children'][] = $sid;
				$out['subs'][]                     = $sid;
			}
		}
		return $out;
	}

	/**
	 * Ảnh chụp gọn cho trình chỉnh sửa (tên đã bỏ số đếm nên không đổi theo số thông báo).
	 *
	 * @param array $menu    $menu.
	 * @param array $submenu $submenu.
	 * @return array
	 */
	public static function snapshot( array $menu, array $submenu ) {
		$index = self::index( $menu, $submenu );
		$items = array();
		foreach ( $index['tops'] as $id ) {
			$top      = $index['items'][ $id ];
			$label    = self::split_label( isset( $top['raw'][0] ) ? $top['raw'][0] : '' );
			$children = array();
			foreach ( $top['children'] as $sid ) {
				$sub        = $index['items'][ $sid ];
				$sub_label  = self::split_label( isset( $sub['raw'][0] ) ? $sub['raw'][0] : '' );
				$children[] = array(
					'id'    => $sid,
					'slug'  => $sub['slug'],
					'label' => $sub_label[0],
					'cap'   => (string) $sub['raw'][1],
				);
			}
			$items[] = array(
				'id'       => $id,
				'slug'     => $top['slug'],
				'label'    => $label[0],
				'cap'      => isset( $top['raw'][1] ) ? (string) $top['raw'][1] : '',
				'icon'     => isset( $top['raw'][6] ) ? (string) $top['raw'][6] : '',
				'children' => $children,
			);
		}
		return $items;
	}

	/**
	 * Lưu ảnh chụp nếu menu đã đổi so với lần trước.
	 *
	 * @param array $menu    $menu.
	 * @param array $submenu $submenu.
	 */
	private static function maybe_save_snapshot( array $menu, array $submenu ) {
		$items  = self::snapshot( $menu, $submenu );
		$hash   = md5( (string) wp_json_encode( $items ) );
		$stored = get_option( self::SNAPSHOT_OPTION );
		if ( is_array( $stored ) && isset( $stored['hash'] ) && $stored['hash'] === $hash ) {
			return;
		}
		update_option(
			self::SNAPSHOT_OPTION,
			array(
				'hash'  => $hash,
				'time'  => time(),
				'items' => $items,
			),
			false
		);
	}
}
