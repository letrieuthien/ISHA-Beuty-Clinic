<?php
/**
 * Cây thư mục ảo không giới hạn cấp (bảng isha_imm_folders). File vật lý không bao giờ di chuyển: một file thuộc đúng một
 * thư mục qua cột folder_id của bảng chỉ mục (NULL = Chưa phân loại).
 *
 * path dạng "/1/5/12/" (tổ tiên + chính nó) nên "thư mục + mọi thư mục con" là một điều kiện LIKE có dùng chỉ mục.
 * Đổi cha thì viết lại path của cả nhánh trong một câu UPDATE.
 *
 * @package ISHA_Media_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_IMM_Folders {

	const NAME_MAX = 100;

	public static function init() {
		add_action( 'delete_attachment', array( __CLASS__, 'recount_soon' ) );
	}

	/**
	 * Toàn bộ cây (danh sách phẳng, theo cha rồi thứ tự).
	 *
	 * @return array<int,array{id:int,parent:int,name:string,depth:int,sort:int,count:int,keep:bool}>
	 */
	public static function all() {
		global $wpdb;
		$table = ISHA_IMM_Installer::table( 'folders' );
		$rows  = (array) $wpdb->get_results( "SELECT id, parent_id, name, depth, sort, item_count, keep FROM {$table} ORDER BY parent_id ASC, sort ASC, name ASC" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out   = array();
		foreach ( $rows as $row ) {
			$out[] = array(
				'id'     => (int) $row->id,
				'parent' => (int) $row->parent_id,
				'name'   => (string) $row->name,
				'depth'  => (int) $row->depth,
				'sort'   => (int) $row->sort,
				'count'  => (int) $row->item_count,
				'keep'   => (bool) $row->keep,
			);
		}
		return $out;
	}

	/**
	 * Một thư mục.
	 *
	 * @param int $id ID.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$table = ISHA_IMM_Installer::table( 'folders' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $row ? $row : null;
	}

	/**
	 * Tên các thư mục từ gốc tới thư mục này.
	 *
	 * @param int $id ID.
	 * @return array<int,array{id:int,name:string}>
	 */
	public static function trail( $id ) {
		global $wpdb;
		$folder = $id ? self::get( $id ) : null;
		if ( ! $folder ) {
			return array();
		}
		$ids = array_filter( array_map( 'intval', explode( '/', trim( $folder->path, '/' ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		$table        = ISHA_IMM_Installer::table( 'folders' );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows         = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, name FROM {$table} WHERE id IN ({$placeholders})", $ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$names        = array();
		foreach ( $rows as $row ) {
			$names[ (int) $row->id ] = (string) $row->name;
		}
		$out = array();
		foreach ( $ids as $fid ) {
			if ( isset( $names[ $fid ] ) ) {
				$out[] = array(
					'id'   => $fid,
					'name' => $names[ $fid ],
				);
			}
		}
		return $out;
	}

	/**
	 * Tạo thư mục.
	 *
	 * @param string $name   Tên.
	 * @param int    $parent ID thư mục cha (0 = gốc).
	 * @return int|WP_Error ID mới.
	 */
	public static function create( $name, $parent ) {
		global $wpdb;
		$name = self::clean_name( $name );
		if ( is_wp_error( $name ) ) {
			return $name;
		}
		$parent_row = null;
		if ( $parent ) {
			$parent_row = self::get( $parent );
			if ( ! $parent_row ) {
				return self::error( 'isha_imm_folder_parent', __( 'Thư mục cha không còn tồn tại.', 'isha-media-manage' ), 404 );
			}
		}
		$clash = self::name_clash( $name, (int) $parent, 0 );
		if ( $clash ) {
			return $clash;
		}

		$table = ISHA_IMM_Installer::table( 'folders' );
		$sort  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(MAX(sort),0) + 1 FROM {$table} WHERE parent_id = %d", (int) $parent ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ok    = $wpdb->insert(
			$table,
			array(
				'parent_id'  => (int) $parent,
				'name'       => $name,
				'path'       => '',
				'depth'      => $parent_row ? (int) $parent_row->depth + 1 : 0,
				'sort'       => $sort,
				'created_by' => get_current_user_id(),
				'created_at' => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%d', '%d', '%d', '%s' )
		);
		if ( ! $ok ) {
			return self::error( 'isha_imm_db', __( 'Chưa tạo được thư mục. Hãy thử lại.', 'isha-media-manage' ), 500 );
		}
		$id   = (int) $wpdb->insert_id;
		$path = ( $parent_row ? $parent_row->path : '/' ) . $id . '/';
		$wpdb->update( $table, array( 'path' => $path ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );
		return $id;
	}

	/**
	 * Đổi tên.
	 *
	 * @param int    $id   ID.
	 * @param string $name Tên mới.
	 * @return true|WP_Error
	 */
	public static function rename( $id, $name ) {
		global $wpdb;
		$folder = self::get( $id );
		if ( ! $folder ) {
			return self::not_found();
		}
		$name = self::clean_name( $name );
		if ( is_wp_error( $name ) ) {
			return $name;
		}
		$clash = self::name_clash( $name, (int) $folder->parent_id, (int) $id );
		if ( $clash ) {
			return $clash;
		}
		$wpdb->update( ISHA_IMM_Installer::table( 'folders' ), array( 'name' => $name ), array( 'id' => (int) $id ), array( '%s' ), array( '%d' ) );
		return true;
	}

	/**
	 * Đổi cha và/hoặc vị trí trong anh em.
	 *
	 * @param int $id     ID thư mục cần chuyển.
	 * @param int $parent ID cha mới (0 = gốc).
	 * @param int $before Đặt ngay trước thư mục anh em này (0 = cuối danh sách).
	 * @return true|WP_Error
	 */
	public static function move( $id, $parent, $before = 0 ) {
		global $wpdb;
		$table  = ISHA_IMM_Installer::table( 'folders' );
		$folder = self::get( $id );
		if ( ! $folder ) {
			return self::not_found();
		}
		$parent     = (int) $parent;
		$parent_row = null;
		if ( $parent ) {
			$parent_row = self::get( $parent );
			if ( ! $parent_row ) {
				return self::error( 'isha_imm_folder_parent', __( 'Thư mục đích không còn tồn tại.', 'isha-media-manage' ), 404 );
			}
			if ( 0 === strpos( $parent_row->path, $folder->path ) ) {
				return self::error( 'isha_imm_folder_cycle', __( 'Không thể chuyển một thư mục vào chính nó hoặc thư mục con của nó.', 'isha-media-manage' ), 400 );
			}
		}

		if ( (int) $folder->parent_id !== $parent ) {
			$clash = self::name_clash( $folder->name, $parent, (int) $id );
			if ( $clash ) {
				return $clash;
			}
			$old_path = (string) $folder->path;
			$new_path = ( $parent_row ? $parent_row->path : '/' ) . (int) $id . '/';
			$delta    = ( $parent_row ? (int) $parent_row->depth + 1 : 0 ) - (int) $folder->depth;

			$wpdb->update( $table, array( 'parent_id' => $parent ), array( 'id' => (int) $id ), array( '%d' ), array( '%d' ) );
			// Viết lại path và depth của cả nhánh (chính nó + mọi thư mục con cháu).
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$table} SET path = CONCAT(%s, SUBSTRING(path, %d)), depth = depth + %d WHERE path LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$new_path,
					strlen( $old_path ) + 1,
					$delta,
					$wpdb->esc_like( $old_path ) . '%'
				)
			);
		}

		self::reorder( $parent, (int) $id, (int) $before );
		return true;
	}

	/**
	 * Xoá thư mục: file và thư mục con chuyển lên thư mục cha (hoặc Chưa phân loại / gốc). Không file nào bị xoá.
	 *
	 * @param int $id ID.
	 * @return true|WP_Error
	 */
	public static function delete( $id ) {
		global $wpdb;
		$folder = self::get( $id );
		if ( ! $folder ) {
			return self::not_found();
		}
		$parent = (int) $folder->parent_id;
		$table  = ISHA_IMM_Installer::table( 'folders' );
		$index  = ISHA_IMM_Installer::table( 'index' );

		// Thư mục con: chuyển lên cha. Trùng tên với anh em ở cha thì thêm hậu tố để không mất thư mục nào.
		$children = (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE parent_id = %d ORDER BY sort ASC", (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( $children as $child_id ) {
			$child = self::get( (int) $child_id );
			if ( $child && self::name_clash( $child->name, $parent, (int) $child_id ) ) {
				$wpdb->update( $table, array( 'name' => self::unique_name( $child->name, $parent ) ), array( 'id' => (int) $child_id ), array( '%s' ), array( '%d' ) );
			}
			self::move( (int) $child_id, $parent );
		}

		if ( $parent ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$index} SET folder_id = %d WHERE folder_id = %d", $parent, (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} else {
			$wpdb->query( $wpdb->prepare( "UPDATE {$index} SET folder_id = NULL WHERE folder_id = %d", (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		$wpdb->delete( $table, array( 'id' => (int) $id ), array( '%d' ) );
		self::recount();
		return true;
	}

	/**
	 * Gán nhiều file vào một thư mục (0 = Chưa phân loại).
	 *
	 * @param int[] $ids    ID attachment.
	 * @param int   $folder ID thư mục.
	 * @return int|WP_Error Số file đã chuyển.
	 */
	public static function assign( array $ids, $folder ) {
		global $wpdb;
		$folder = (int) $folder;
		if ( $folder && ! self::get( $folder ) ) {
			return self::error( 'isha_imm_folder_missing', __( 'Thư mục đích không còn tồn tại.', 'isha-media-manage' ), 404 );
		}
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( ! $ids ) {
			return 0;
		}

		// File chưa có dòng chỉ mục (vừa upload, cron chưa chạy) thì lập chỉ mục trước để có chỗ ghi folder_id.
		$index        = ISHA_IMM_Installer::table( 'index' );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$have         = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT attachment_id FROM {$index} WHERE attachment_id IN ({$placeholders})", $ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( array_diff( $ids, $have ) as $missing ) {
			ISHA_IMM_Indexer::index( (int) $missing );
		}

		if ( $folder ) {
			$sql = $wpdb->prepare( "UPDATE {$index} SET folder_id = %d WHERE attachment_id IN ({$placeholders})", array_merge( array( $folder ), $ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} else {
			$sql = $wpdb->prepare( "UPDATE {$index} SET folder_id = NULL WHERE attachment_id IN ({$placeholders})", $ids ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		$changed = (int) $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		self::recount();
		return $changed;
	}

	/**
	 * Số file chưa thuộc thư mục nào.
	 *
	 * @return int
	 */
	public static function uncategorized_count() {
		global $wpdb;
		$index = ISHA_IMM_Installer::table( 'index' );
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$index} WHERE folder_id IS NULL AND trashed_at IS NULL" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Tính lại số file trực tiếp (không tính file ở thùng rác) của mọi thư mục, và trả file đang trỏ vào thư mục đã mất về
	 * Chưa phân loại.
	 */
	public static function recount() {
		global $wpdb;
		$table = ISHA_IMM_Installer::table( 'folders' );
		$index = ISHA_IMM_Installer::table( 'index' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "UPDATE {$index} i LEFT JOIN {$table} f ON f.id = i.folder_id SET i.folder_id = NULL WHERE i.folder_id IS NOT NULL AND f.id IS NULL" );
		$wpdb->query( "UPDATE {$table} f LEFT JOIN (SELECT folder_id, COUNT(*) AS n FROM {$index} WHERE folder_id IS NOT NULL AND trashed_at IS NULL GROUP BY folder_id) c ON c.folder_id = f.id SET f.item_count = COALESCE(c.n, 0)" );
		// phpcs:enable
	}

	/**
	 * Attachment bị xoá: tính lại số đếm khi request kết thúc (xoá nhiều file chỉ tính một lần).
	 */
	public static function recount_soon() {
		static $queued = false;
		if ( ! $queued ) {
			$queued = true;
			add_action( 'shutdown', array( __CLASS__, 'recount' ) );
		}
	}

	/* --- Nội bộ ------------------------------------------------------------- */

	/**
	 * Đặt lại thứ tự anh em: $id đứng trước $before (0 = cuối).
	 *
	 * @param int $parent ID cha.
	 * @param int $id     ID thư mục vừa chuyển.
	 * @param int $before ID anh em đứng sau nó.
	 */
	private static function reorder( $parent, $id, $before ) {
		global $wpdb;
		$table    = ISHA_IMM_Installer::table( 'folders' );
		$siblings = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE parent_id = %d AND id <> %d ORDER BY sort ASC, name ASC", $parent, $id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$position = $before ? array_search( (int) $before, $siblings, true ) : false;
		if ( false === $position ) {
			$siblings[] = $id;
		} else {
			array_splice( $siblings, (int) $position, 0, array( $id ) );
		}
		foreach ( $siblings as $i => $sid ) {
			$wpdb->update( $table, array( 'sort' => $i + 1 ), array( 'id' => $sid ), array( '%d' ), array( '%d' ) );
		}
	}

	/**
	 * Làm sạch tên.
	 *
	 * @param string $name Tên thô.
	 * @return string|WP_Error
	 */
	private static function clean_name( $name ) {
		$name = trim( preg_replace( '/\s+/u', ' ', sanitize_text_field( (string) $name ) ) );
		if ( '' === $name ) {
			return self::error( 'isha_imm_folder_name', __( 'Tên thư mục không được để trống.', 'isha-media-manage' ), 400 );
		}
		return mb_substr( $name, 0, self::NAME_MAX );
	}

	/**
	 * Đã có thư mục anh em trùng tên (không phân biệt hoa thường, dấu) chưa.
	 *
	 * @param string $name   Tên.
	 * @param int    $parent ID cha.
	 * @param int    $except Bỏ qua ID này (chính nó).
	 * @return WP_Error|null
	 */
	private static function name_clash( $name, $parent, $except ) {
		global $wpdb;
		$table = ISHA_IMM_Installer::table( 'folders' );
		$names = (array) $wpdb->get_col( $wpdb->prepare( "SELECT name FROM {$table} WHERE parent_id = %d AND id <> %d", (int) $parent, (int) $except ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$key   = ISHA_IMM_Indexer::normalize( $name );
		foreach ( $names as $other ) {
			if ( ISHA_IMM_Indexer::normalize( $other ) === $key ) {
				/* translators: %s: tên thư mục */
				return self::error( 'isha_imm_folder_exists', sprintf( __( 'Đã có thư mục "%s" ở cùng cấp.', 'isha-media-manage' ), $other ), 409 );
			}
		}
		return null;
	}

	/**
	 * Tên không trùng ở cha: "Tên (2)", "Tên (3)"…
	 *
	 * @param string $name   Tên gốc.
	 * @param int    $parent ID cha.
	 * @return string
	 */
	private static function unique_name( $name, $parent ) {
		for ( $i = 2; $i < 100; $i++ ) {
			$candidate = mb_substr( $name, 0, self::NAME_MAX - 5 ) . " ({$i})";
			if ( ! self::name_clash( $candidate, $parent, 0 ) ) {
				return $candidate;
			}
		}
		return $name . ' ' . wp_generate_password( 4, false );
	}

	private static function not_found() {
		return self::error( 'isha_imm_folder_missing', __( 'Thư mục không còn tồn tại. Hãy tải lại trang.', 'isha-media-manage' ), 404 );
	}

	private static function error( $code, $message, $status ) {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
