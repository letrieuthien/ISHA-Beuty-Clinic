<?php
/**
 * Phiên bản cấu hình: giữ 5 bản gần nhất trước mỗi lần thay đổi (lưu, nhập JSON, khôi phục mặc định, khôi phục một bản cũ),
 * để mọi thao tác ghi đều hoàn tác được.
 *
 * Option isha_menu_config_revisions (không autoload): danh sách mới nhất trước, mỗi phần tử
 * array( 'time' => int, 'user' => int, 'kind' => save|import|reset|restore, 'config' => cấu hình đã làm sạch ).
 *
 * @package ISHA_Menu_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_Menu_Revisions {

	const OPTION = 'isha_menu_config_revisions';
	const MAX    = 5;

	/**
	 * Danh sách phiên bản (mới nhất trước).
	 *
	 * @return array
	 */
	public static function all() {
		$list = get_option( self::OPTION, array() );
		if ( ! is_array( $list ) ) {
			return array();
		}
		$out = array();
		foreach ( $list as $rev ) {
			if ( is_array( $rev ) && isset( $rev['config'] ) && is_array( $rev['config'] ) ) {
				$out[] = array(
					'time'   => isset( $rev['time'] ) ? (int) $rev['time'] : 0,
					'user'   => isset( $rev['user'] ) ? (int) $rev['user'] : 0,
					'kind'   => isset( $rev['kind'] ) ? sanitize_key( $rev['kind'] ) : 'save',
					'config' => ISHA_Menu_Config::sanitize( $rev['config'] ),
				);
			}
		}
		return array_slice( $out, 0, self::MAX );
	}

	/**
	 * Lưu một bản (thường là cấu hình đang có, ngay trước khi bị thay). Bỏ qua nếu trùng bản mới nhất.
	 *
	 * @param array  $config Cấu hình.
	 * @param string $kind   Lý do: save | import | reset | restore.
	 */
	public static function push( array $config, $kind ) {
		$config = ISHA_Menu_Config::sanitize( $config );
		$list   = self::all();
		if ( $list && $list[0]['config'] === $config ) {
			return;
		}
		array_unshift(
			$list,
			array(
				'time'   => time(),
				'user'   => get_current_user_id(),
				'kind'   => sanitize_key( $kind ),
				'config' => $config,
			)
		);
		update_option( self::OPTION, array_slice( $list, 0, self::MAX ), false );
	}

	/**
	 * Một phiên bản theo vị trí.
	 *
	 * @param int $index Vị trí (0 = mới nhất).
	 * @return array|null
	 */
	public static function get( $index ) {
		$list = self::all();
		return isset( $list[ $index ] ) ? $list[ $index ] : null;
	}

	/**
	 * Số mục menu (menu + menu con) trong một cấu hình, để hiển thị.
	 *
	 * @param array $config Cấu hình.
	 * @return array array( 'groups' => int, 'items' => int )
	 */
	public static function stats( array $config ) {
		$groups = 0;
		$items  = 0;
		$count  = function ( $menu ) use ( &$items ) {
			++$items;
			$items += isset( $menu['children'] ) ? count( (array) $menu['children'] ) : 0;
		};
		foreach ( isset( $config['tree'] ) ? (array) $config['tree'] : array() as $node ) {
			if ( isset( $node['type'] ) && 'sep' === $node['type'] ) {
				continue; // Đường kẻ không phải là mục menu.
			}
			if ( isset( $node['type'] ) && 'group' === $node['type'] ) {
				++$groups;
				foreach ( isset( $node['children'] ) ? (array) $node['children'] : array() as $menu ) {
					$count( $menu );
				}
			} else {
				$count( $node );
			}
		}
		return array(
			'groups'   => $groups,
			'items'    => $items,
			'adminbar' => isset( $config['adminbar'] ) ? count( (array) $config['adminbar'] ) : 0,
		);
	}
}
