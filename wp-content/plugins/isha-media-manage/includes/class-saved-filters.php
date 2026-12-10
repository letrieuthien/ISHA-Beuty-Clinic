<?php
/**
 * Bộ lọc đã lưu (bảng isha_imm_filters), ghim lên cột trái, lịch sử tìm kiếm.
 *
 * - Mỗi bộ lọc lưu nguyên cây truy vấn (ISHA_IMM_Filter_Tree) kèm phạm vi thư mục. Người tạo thấy bộ của mình;
 *   bật "Chia sẻ" thì mọi tài khoản dùng thư viện đều thấy. Chỉ người tạo hoặc quản trị viên sửa/xoá được.
 * - Ghim: mỗi tài khoản tự chọn bộ nào hiện ở cột trái (user meta), gồm cả bộ lọc có sẵn. Chưa chọn lần nào thì
 *   ghim sẵn các bộ có sẵn.
 * - Lịch sử tìm kiếm: 10 từ khoá gần nhất của riêng từng tài khoản (user meta).
 *
 * @package ISHA_Media_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_IMM_Saved_Filters {

	const META_PINS    = 'isha_imm_pins';
	const META_HISTORY = 'isha_imm_search_history';
	const HISTORY_MAX  = 10;

	/**
	 * Bộ lọc người dùng hiện tại thấy được: có sẵn + của mình + được chia sẻ.
	 *
	 * @return array<int,array>
	 */
	public static function visible() {
		global $wpdb;
		$table = ISHA_IMM_Installer::table( 'filters' );
		$user  = get_current_user_id();
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE owner = %d OR shared = 1 ORDER BY name ASC", $user ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$out = ISHA_IMM_Filter_Tree::presets();
		foreach ( $rows as $row ) {
			$item = self::format( $row );
			if ( $item ) {
				$out[] = $item;
			}
		}
		return $out;
	}

	/**
	 * Dòng DB thành dữ liệu cho màn hình. Bộ lọc có cây không còn hợp lệ (trường đã bỏ) vẫn hiện, kèm cờ broken.
	 *
	 * @param object $row Dòng.
	 * @return array
	 */
	private static function format( $row ) {
		$tree   = json_decode( (string) $row->tree, true );
		$clean  = is_array( $tree ) ? ISHA_IMM_Filter_Tree::sanitize( $tree ) : null;
		$owner  = get_userdata( (int) $row->owner );
		return array(
			'id'       => (string) (int) $row->id,
			'name'     => (string) $row->name,
			'tree'     => is_array( $clean ) ? $clean : null,
			'broken'   => ! is_array( $clean ),
			'scope'    => (string) $row->scope,
			'shared'   => (bool) $row->shared,
			'owner'    => $owner ? (string) $owner->display_name : '',
			'mine'     => (int) $row->owner === get_current_user_id(),
			'can_edit' => self::can_edit( $row ),
			'preset'   => false,
		);
	}

	/**
	 * @param object $row Dòng.
	 * @return bool
	 */
	private static function can_edit( $row ) {
		return (int) $row->owner === get_current_user_id() || current_user_can( 'manage_options' );
	}

	/**
	 * @param int $id ID.
	 * @return object|null
	 */
	private static function row( $id ) {
		global $wpdb;
		$table = ISHA_IMM_Installer::table( 'filters' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $row ? $row : null;
	}

	/**
	 * Tạo bộ lọc.
	 *
	 * @param array $data name, tree, scope, shared.
	 * @return int|WP_Error ID mới.
	 */
	public static function create( array $data ) {
		global $wpdb;
		$clean = self::clean( $data );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		$now = current_time( 'mysql' );
		$wpdb->insert(
			ISHA_IMM_Installer::table( 'filters' ),
			array(
				'name'       => $clean['name'],
				'tree'       => wp_json_encode( $clean['tree'] ),
				'scope'      => $clean['scope'],
				'owner'      => get_current_user_id(),
				'shared'     => $clean['shared'] ? 1 : 0,
				'created_at' => $now,
				'updated_at' => $now,
			),
			array( '%s', '%s', '%s', '%d', '%d', '%s', '%s' )
		);
		$id = (int) $wpdb->insert_id;
		if ( $id ) {
			self::pin( (string) $id, true );
		}
		return $id;
	}

	/**
	 * Sửa bộ lọc (chỉ các trường được gửi).
	 *
	 * @param int   $id   ID.
	 * @param array $data name, tree, scope, shared.
	 * @return true|WP_Error
	 */
	public static function update( $id, array $data ) {
		global $wpdb;
		$row = self::row( $id );
		if ( ! $row ) {
			return self::missing();
		}
		if ( ! self::can_edit( $row ) ) {
			return new WP_Error( 'isha_imm_forbidden', __( 'Chỉ người tạo bộ lọc hoặc quản trị viên được sửa.', 'isha-media-manage' ), array( 'status' => 403 ) );
		}
		$current = array(
			'name'   => (string) $row->name,
			'tree'   => json_decode( (string) $row->tree, true ),
			'scope'  => (string) $row->scope,
			'shared' => (bool) $row->shared,
		);
		$clean   = self::clean( array_merge( $current, array_intersect_key( $data, $current ) ) );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		$wpdb->update(
			ISHA_IMM_Installer::table( 'filters' ),
			array(
				'name'       => $clean['name'],
				'tree'       => wp_json_encode( $clean['tree'] ),
				'scope'      => $clean['scope'],
				'shared'     => $clean['shared'] ? 1 : 0,
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => (int) $id ),
			array( '%s', '%s', '%s', '%d', '%s' ),
			array( '%d' )
		);
		return true;
	}

	/**
	 * Xoá bộ lọc.
	 *
	 * @param int $id ID.
	 * @return true|WP_Error
	 */
	public static function delete( $id ) {
		global $wpdb;
		$row = self::row( $id );
		if ( ! $row ) {
			return self::missing();
		}
		if ( ! self::can_edit( $row ) ) {
			return new WP_Error( 'isha_imm_forbidden', __( 'Chỉ người tạo bộ lọc hoặc quản trị viên được xoá.', 'isha-media-manage' ), array( 'status' => 403 ) );
		}
		$wpdb->delete( ISHA_IMM_Installer::table( 'filters' ), array( 'id' => (int) $id ), array( '%d' ) );
		self::pin( (string) (int) $id, false );
		return true;
	}

	/**
	 * Kiểm tra dữ liệu bộ lọc.
	 *
	 * @param array $data Dữ liệu thô.
	 * @return array|WP_Error
	 */
	private static function clean( array $data ) {
		$name = isset( $data['name'] ) ? trim( sanitize_text_field( (string) $data['name'] ) ) : '';
		if ( '' === $name ) {
			return new WP_Error( 'isha_imm_filter_name', __( 'Hãy đặt tên cho bộ lọc.', 'isha-media-manage' ), array( 'status' => 400 ) );
		}
		$tree = isset( $data['tree'] ) && is_array( $data['tree'] ) ? ISHA_IMM_Filter_Tree::sanitize( $data['tree'] ) : null;
		if ( is_wp_error( $tree ) ) {
			return $tree;
		}
		if ( ! $tree ) {
			return new WP_Error( 'isha_imm_filter_empty', __( 'Bộ lọc chưa có điều kiện nào.', 'isha-media-manage' ), array( 'status' => 400 ) );
		}
		$scope = isset( $data['scope'] ) && in_array( $data['scope'], array( 'current', 'deep', 'all' ), true ) ? (string) $data['scope'] : '';
		return array(
			'name'   => mb_substr( $name, 0, 190 ),
			'tree'   => $tree,
			'scope'  => $scope,
			'shared' => ! empty( $data['shared'] ),
		);
	}

	/**
	 * @return WP_Error
	 */
	private static function missing() {
		return new WP_Error( 'isha_imm_filter_missing', __( 'Bộ lọc không còn tồn tại. Hãy tải lại trang.', 'isha-media-manage' ), array( 'status' => 404 ) );
	}

	/* --- Ghim ------------------------------------------------------------------- */

	/**
	 * Bộ lọc đang ghim của người dùng hiện tại (chỉ những bộ còn thấy được), theo thứ tự ghim.
	 *
	 * @param array|null $visible Danh sách visible() nếu đã có.
	 * @return string[]
	 */
	public static function pins( $visible = null ) {
		$visible = null === $visible ? self::visible() : $visible;
		$stored  = get_user_meta( get_current_user_id(), self::META_PINS, true );
		if ( ! is_array( $stored ) ) {
			$stored = wp_list_pluck( ISHA_IMM_Filter_Tree::presets(), 'id' );
		}
		$ids = wp_list_pluck( $visible, 'id' );
		return array_values( array_intersect( array_map( 'strval', $stored ), $ids ) );
	}

	/**
	 * Ghim hoặc bỏ ghim.
	 *
	 * @param string $id  ID bộ lọc (số hoặc "p:…").
	 * @param bool   $pin Ghim.
	 * @return string[] Danh sách ghim mới.
	 */
	public static function pin( $id, $pin ) {
		$id     = (string) $id;
		$stored = get_user_meta( get_current_user_id(), self::META_PINS, true );
		$stored = is_array( $stored ) ? array_map( 'strval', $stored ) : wp_list_pluck( ISHA_IMM_Filter_Tree::presets(), 'id' );
		$stored = array_values( array_diff( $stored, array( $id ) ) );
		if ( $pin && preg_match( '/^(\d+|p:[a-z_]+)$/', $id ) ) {
			$stored[] = $id;
		}
		update_user_meta( get_current_user_id(), self::META_PINS, array_slice( $stored, -30 ) );
		return self::pins();
	}

	/* --- Lịch sử tìm kiếm ------------------------------------------------------------ */

	/**
	 * @return string[]
	 */
	public static function history() {
		$list = get_user_meta( get_current_user_id(), self::META_HISTORY, true );
		return is_array( $list ) ? array_values( array_filter( array_map( 'strval', $list ) ) ) : array();
	}

	/**
	 * Ghi một từ khoá lên đầu lịch sử.
	 *
	 * @param string $q Từ khoá.
	 * @return string[]
	 */
	public static function remember( $q ) {
		$q = trim( mb_substr( sanitize_text_field( (string) $q ), 0, 200 ) );
		if ( '' === $q ) {
			return self::history();
		}
		$list = self::history();
		$key  = ISHA_IMM_Indexer::normalize( $q );
		$list = array_values(
			array_filter(
				$list,
				static function ( $item ) use ( $key ) {
					return ISHA_IMM_Indexer::normalize( $item ) !== $key;
				}
			)
		);
		array_unshift( $list, $q );
		$list = array_slice( $list, 0, self::HISTORY_MAX );
		update_user_meta( get_current_user_id(), self::META_HISTORY, $list );
		return $list;
	}

	/**
	 * Xoá một mục (hoặc tất cả khi $q rỗng).
	 *
	 * @param string $q Từ khoá.
	 * @return string[]
	 */
	public static function forget( $q ) {
		$q = (string) $q;
		if ( '' === $q ) {
			delete_user_meta( get_current_user_id(), self::META_HISTORY );
			return array();
		}
		$list = array_values(
			array_filter(
				self::history(),
				static function ( $item ) use ( $q ) {
					return $item !== $q;
				}
			)
		);
		update_user_meta( get_current_user_id(), self::META_HISTORY, $list );
		return $list;
	}
}
