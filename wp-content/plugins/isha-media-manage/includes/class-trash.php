<?php
/**
 * Thùng rác ISHA và danh sách "Giữ lại".
 *
 * - Đưa vào thùng rác = ghi meta _isha_imm_trashed (thời điểm). File, URL và attachment giữ nguyên; file bị ẩn khỏi thư viện
 *   ISHA Media và hộp chọn media của WordPress. Khôi phục bất kỳ lúc nào trong 30 ngày; quá hạn thì việc hằng đêm xoá vĩnh viễn.
 * - Chỉ file không tìm thấy tham chiếu mới được đưa vào thùng rác (file đang dùng bị bỏ qua và báo lại).
 * - "Giữ lại" (meta _isha_imm_keep, hoặc cờ keep của thư mục cùng mọi thư mục con): không bao giờ xuất hiện trong đề xuất dọn rác.
 *
 * Quyền: đưa vào thùng rác / khôi phục theo delete_post của từng file; xoá vĩnh viễn ngay cần thêm edit_others_posts
 * (Biên tập viên trở lên).
 *
 * @package ISHA_Media_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_IMM_Trash {

	const META_TRASHED = '_isha_imm_trashed';
	const META_KEEP    = '_isha_imm_keep';
	const DAYS         = 30;
	const PURGE_BATCH  = 100;

	public static function init() {
		add_action( ISHA_IMM_Jobs::DAILY_HOOK, array( __CLASS__, 'purge_expired' ) );
		add_filter( 'ajax_query_attachments_args', array( __CLASS__, 'hide_in_media_modal' ) );
	}

	/**
	 * Thời điểm vào thùng rác của một file (null nếu không ở thùng rác).
	 *
	 * @param int $id ID.
	 * @return string|null
	 */
	public static function trashed_at( $id ) {
		$value = (string) get_post_meta( $id, self::META_TRASHED, true );
		return preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value ) ? $value : null;
	}

	/**
	 * Đưa nhiều file vào thùng rác.
	 *
	 * @param int[] $ids ID.
	 * @return array{done:int[],used:int[],denied:int[]}
	 */
	public static function trash( array $ids ) {
		global $wpdb;
		$out   = array(
			'done'   => array(),
			'used'   => array(),
			'denied' => array(),
		);
		$index = ISHA_IMM_Installer::table( 'index' );
		$now   = current_time( 'mysql' );
		foreach ( self::clean_ids( $ids ) as $id ) {
			if ( ! current_user_can( 'delete_post', $id ) ) {
				$out['denied'][] = $id;
				continue;
			}
			$count = $wpdb->get_var( $wpdb->prepare( "SELECT usage_count FROM {$index} WHERE attachment_id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( (int) $count > 0 ) {
				$out['used'][] = $id;
				continue;
			}
			update_post_meta( $id, self::META_TRASHED, $now );
			$out['done'][] = $id;
		}
		self::after_change();
		return $out;
	}

	/**
	 * Khôi phục khỏi thùng rác.
	 *
	 * @param int[] $ids ID.
	 * @return array{done:int[],denied:int[]}
	 */
	public static function restore( array $ids ) {
		$out = array(
			'done'   => array(),
			'denied' => array(),
		);
		foreach ( self::clean_ids( $ids ) as $id ) {
			if ( ! current_user_can( 'delete_post', $id ) ) {
				$out['denied'][] = $id;
				continue;
			}
			delete_post_meta( $id, self::META_TRASHED );
			$out['done'][] = $id;
		}
		self::after_change();
		return $out;
	}

	/**
	 * Xoá vĩnh viễn ngay (chỉ file đang ở thùng rác).
	 *
	 * @param int[] $ids ID.
	 * @return array{done:int[],denied:int[]}
	 */
	public static function purge( array $ids ) {
		$out = array(
			'done'   => array(),
			'denied' => array(),
		);
		foreach ( self::clean_ids( $ids ) as $id ) {
			if ( ! current_user_can( 'delete_post', $id ) || ! current_user_can( 'edit_others_posts' ) || ! self::trashed_at( $id ) ) {
				$out['denied'][] = $id;
				continue;
			}
			if ( wp_delete_attachment( $id, true ) ) {
				$out['done'][] = $id;
			}
		}
		self::after_change();
		return $out;
	}

	/**
	 * Việc hằng đêm: xoá vĩnh viễn file ở thùng rác quá DAYS ngày.
	 */
	public static function purge_expired() {
		global $wpdb;
		$index  = ISHA_IMM_Installer::table( 'index' );
		$before = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - self::DAYS * DAY_IN_SECONDS ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
		$ids    = (array) $wpdb->get_col( $wpdb->prepare( "SELECT attachment_id FROM {$index} WHERE trashed_at IS NOT NULL AND trashed_at < %s LIMIT %d", $before, self::PURGE_BATCH ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( $ids as $id ) {
			// Kiểm tra lại meta (nguồn sự thật) trước khi xoá.
			$at = self::trashed_at( (int) $id );
			if ( $at && $at < $before ) {
				wp_delete_attachment( (int) $id, true );
			}
		}
		if ( $ids ) {
			self::after_change();
		}
	}

	/**
	 * Bật/tắt "Giữ lại" cho một file.
	 *
	 * @param int  $id   ID.
	 * @param bool $keep Giữ lại hay không.
	 * @return true|WP_Error
	 */
	public static function set_keep( $id, $keep ) {
		if ( ! current_user_can( 'edit_post', $id ) ) {
			return new WP_Error( 'isha_imm_forbidden', __( 'Bạn không có quyền sửa file này.', 'isha-media-manage' ), array( 'status' => 403 ) );
		}
		if ( $keep ) {
			update_post_meta( $id, self::META_KEEP, 1 );
		} else {
			delete_post_meta( $id, self::META_KEEP );
		}
		return true;
	}

	/**
	 * Bật/tắt "Giữ lại" cho một thư mục (áp dụng cho cả thư mục con).
	 *
	 * @param int  $folder_id ID.
	 * @param bool $keep      Giữ lại hay không.
	 * @return true|WP_Error
	 */
	public static function set_folder_keep( $folder_id, $keep ) {
		global $wpdb;
		if ( ! ISHA_IMM_Folders::get( $folder_id ) ) {
			return new WP_Error( 'isha_imm_folder_missing', __( 'Thư mục không còn tồn tại. Hãy tải lại trang.', 'isha-media-manage' ), array( 'status' => 404 ) );
		}
		$wpdb->update( ISHA_IMM_Installer::table( 'folders' ), array( 'keep' => $keep ? 1 : 0 ), array( 'id' => (int) $folder_id ), array( '%d' ), array( '%d' ) );
		return true;
	}

	/**
	 * ID các thư mục được giữ lại, kể cả thư mục con của chúng.
	 *
	 * @return int[]
	 */
	public static function kept_folder_ids() {
		global $wpdb;
		$table = ISHA_IMM_Installer::table( 'folders' );
		$paths = (array) $wpdb->get_col( "SELECT path FROM {$table} WHERE keep = 1" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $paths ) {
			return array();
		}
		$likes = array();
		foreach ( $paths as $path ) {
			$likes[] = $wpdb->prepare( 'path LIKE %s', $wpdb->esc_like( $path ) . '%' );
		}
		return array_map( 'intval', (array) $wpdb->get_col( "SELECT id FROM {$table} WHERE " . implode( ' OR ', $likes ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Số file trong thùng rác và số file đề xuất dọn.
	 *
	 * @return array{trash:int,unused:int}
	 */
	public static function counts() {
		global $wpdb;
		$index = ISHA_IMM_Installer::table( 'index' );
		$trash = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$index} WHERE trashed_at IS NOT NULL" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$unused = 0;
		if ( ISHA_IMM_Usage::scanned_at() ) {
			$unused = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$index} WHERE 1=1" . self::unused_sql() ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		return array(
			'trash'  => $trash,
			'unused' => $unused,
		);
	}

	/**
	 * Điều kiện "không tìm thấy tham chiếu và không được giữ lại" (không gồm file ở thùng rác).
	 *
	 * @return string
	 */
	public static function unused_sql() {
		$sql  = ' AND trashed_at IS NULL AND ( usage_count IS NULL OR usage_count = 0 ) AND keep_flag = 0';
		$kept = self::kept_folder_ids();
		if ( $kept ) {
			$sql .= ' AND ( folder_id IS NULL OR folder_id NOT IN (' . implode( ',', array_map( 'intval', $kept ) ) . ') )';
		}
		return $sql;
	}

	/**
	 * Hộp chọn media của WordPress: không hiện file ở thùng rác.
	 *
	 * @param array $args WP_Query args.
	 * @return array
	 */
	public static function hide_in_media_modal( $args ) {
		$args['meta_query']   = isset( $args['meta_query'] ) && is_array( $args['meta_query'] ) ? $args['meta_query'] : array(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		$args['meta_query'][] = array(
			'key'     => self::META_TRASHED,
			'compare' => 'NOT EXISTS',
		);
		return $args;
	}

	private static function clean_ids( array $ids ) {
		$out = array();
		foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
			if ( $id > 0 && 'attachment' === get_post_type( $id ) ) {
				$out[] = $id;
			}
		}
		return $out;
	}

	/**
	 * Số đếm thư mục không tính file ở thùng rác: tính lại sau mỗi thay đổi.
	 */
	private static function after_change() {
		ISHA_IMM_Folders::recount();
	}
}
