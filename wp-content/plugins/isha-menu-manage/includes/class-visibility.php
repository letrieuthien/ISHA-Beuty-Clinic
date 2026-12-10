<?php
/**
 * Ẩn menu theo vai trò.
 *
 * Quy tắc:
 * - Một mục bị ẩn với người dùng khi MỌI vai trò của người đó đều nằm trong danh sách 'hidden' của mục (người có thêm một
 *   vai trò không bị ẩn thì vẫn thấy). Người dùng không có vai trò nào thì không bị ẩn.
 * - 'hidden' chứa "*" (Tất cả) thì mục bị ẩn với mọi người dùng, kể cả người không có vai trò.
 * - Ẩn nhóm = ẩn mọi menu trong nhóm; ẩn menu = ẩn mọi menu con đang đặt dưới nó.
 * - Với người có quyền manage_options: trang ISHA Menu, menu đang chứa nó và nhóm chứa menu đó không bao giờ bị ẩn,
 *   để không tự khoá mình khỏi trình chỉnh sửa.
 * - Mục bị ẩn cũng bị chặn khi mở thẳng bằng URL (ISHA_Menu_Access), trừ mục đặt cờ 'soft' ("chỉ ẩn trên menu").
 *   Giá trị trong kết quả hidden_ids: true = ẩn và chặn, 'soft' = chỉ ẩn trên menu.
 *
 * @package ISHA_Menu_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_Menu_Visibility {

	/**
	 * Vai trò của người dùng hiện tại.
	 *
	 * @return string[]
	 */
	public static function current_roles() {
		$user = wp_get_current_user();
		return ( $user && $user->exists() ) ? array_values( (array) $user->roles ) : array();
	}

	/**
	 * Một nút có bị ẩn với tập vai trò này không.
	 *
	 * @param array    $node  Nút cấu hình.
	 * @param string[] $roles Vai trò của người dùng.
	 * @return bool
	 */
	public static function node_hidden( array $node, array $roles ) {
		if ( empty( $node['hidden'] ) || ! is_array( $node['hidden'] ) ) {
			return false;
		}
		if ( in_array( ISHA_Menu_Config::ALL_ROLES, $node['hidden'], true ) ) {
			return true;
		}
		return $roles && ! array_diff( $roles, $node['hidden'] );
	}

	/**
	 * id các mục bị ẩn với tập vai trò.
	 *
	 * @param array    $tree     Cây cấu hình.
	 * @param string[] $roles    Vai trò của người dùng.
	 * @param string   $protect  id mục không bao giờ ẩn cùng chuỗi cha của nó ('' = không bảo vệ).
	 * @return array id => true (ẩn và chặn) | 'soft' (chỉ ẩn trên menu)
	 */
	public static function hidden_ids( array $tree, array $roles, $protect = '' ) {
		$hidden = array();
		foreach ( $tree as $node ) {
			if ( ! is_array( $node ) || empty( $node['type'] ) ) {
				continue;
			}
			if ( 'group' === $node['type'] ) {
				$keep_group = '' !== $protect && self::group_contains( $node, $protect );
				$group_mode = ( ! $keep_group && self::node_hidden( $node, $roles ) ) ? self::mode( $node ) : false;
				foreach ( isset( $node['children'] ) ? (array) $node['children'] : array() as $menu ) {
					self::collect_menu( $menu, $roles, $protect, $group_mode, $hidden );
				}
			} elseif ( 'menu' === $node['type'] ) {
				self::collect_menu( $node, $roles, $protect, false, $hidden );
			}
		}
		return $hidden;
	}

	/**
	 * Thu thập id bị ẩn của một menu và các menu con.
	 *
	 * @param array    $menu    Nút menu.
	 * @param string[] $roles   Vai trò.
	 * @param string   $protect id được bảo vệ.
	 * @param mixed    $forced  Chế độ ẩn do nhóm cha: false | true | 'soft'.
	 * @param array    $hidden  Kết quả (tham chiếu).
	 */
	private static function collect_menu( $menu, array $roles, $protect, $forced, array &$hidden ) {
		if ( ! is_array( $menu ) || empty( $menu['id'] ) ) {
			return;
		}
		$keep_menu = '' !== $protect && self::menu_contains( $menu, $protect );
		$menu_mode = false;
		if ( ! $keep_menu ) {
			$menu_mode = self::merge( $forced, self::node_hidden( $menu, $roles ) ? self::mode( $menu ) : false );
		}
		if ( $menu_mode ) {
			$hidden[ $menu['id'] ] = $menu_mode;
		}
		foreach ( isset( $menu['children'] ) ? (array) $menu['children'] : array() as $sub ) {
			if ( ! is_array( $sub ) || empty( $sub['id'] ) || $sub['id'] === $protect ) {
				continue;
			}
			$sub_mode = self::merge( $menu_mode, self::node_hidden( $sub, $roles ) ? self::mode( $sub ) : false );
			if ( $sub_mode ) {
				$hidden[ $sub['id'] ] = $sub_mode;
			}
		}
	}

	/**
	 * Chế độ ẩn của một nút đang bị ẩn: 'soft' nếu đặt cờ, ngược lại true.
	 *
	 * @param array $node Nút.
	 * @return mixed
	 */
	private static function mode( array $node ) {
		return ! empty( $node['soft'] ) ? 'soft' : true;
	}

	/**
	 * Gộp hai chế độ ẩn: ẩn thật (true) thắng 'soft', 'soft' thắng false.
	 *
	 * @param mixed $a Chế độ a.
	 * @param mixed $b Chế độ b.
	 * @return mixed
	 */
	private static function merge( $a, $b ) {
		if ( true === $a || true === $b ) {
			return true;
		}
		return ( 'soft' === $a || 'soft' === $b ) ? 'soft' : false;
	}

	/**
	 * Menu là (hoặc chứa) mục được bảo vệ.
	 *
	 * @param array  $menu    Nút menu.
	 * @param string $protect id.
	 * @return bool
	 */
	private static function menu_contains( array $menu, $protect ) {
		if ( isset( $menu['id'] ) && $menu['id'] === $protect ) {
			return true;
		}
		foreach ( isset( $menu['children'] ) ? (array) $menu['children'] : array() as $sub ) {
			if ( is_array( $sub ) && isset( $sub['id'] ) && $sub['id'] === $protect ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Nhóm chứa mục được bảo vệ.
	 *
	 * @param array  $group   Nút nhóm.
	 * @param string $protect id.
	 * @return bool
	 */
	private static function group_contains( array $group, $protect ) {
		foreach ( isset( $group['children'] ) ? (array) $group['children'] : array() as $menu ) {
			if ( is_array( $menu ) && self::menu_contains( $menu, $protect ) ) {
				return true;
			}
		}
		return false;
	}
}
