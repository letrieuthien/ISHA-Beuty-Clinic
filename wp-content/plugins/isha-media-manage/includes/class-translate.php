<?php
/**
 * Đối chiếu Alt Text với từ điển TranslatePress để biết ảnh đã có Alt bản tiếng Anh chưa (cột alt_en của chỉ mục).
 *
 * TranslatePress dịch Alt trên HTML đầu ra và lưu cặp gốc/dịch trong bảng {prefix}trp_dictionary_{gốc}_{đích}
 * (cột original, translated, status: 0 chưa dịch, 1 máy dịch, 2 người dịch). Một Alt chỉ vào từ điển sau khi trang
 * chứa ảnh được mở ở bản EN ít nhất một lần, nên "chưa có trong từ điển" cũng tính là thiếu bản EN.
 *
 * alt_en: NULL = không áp dụng (không có TranslatePress, hoặc ảnh chưa có Alt), 0 = thiếu bản EN, 1 = đã có.
 * Dịch thêm trong TranslatePress không phát hook nào nên cột được làm mới bằng việc nền `alt_en` (hằng đêm và khi bấm
 * "Làm mới" ở bộ lọc).
 *
 * @package ISHA_Media_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_IMM_Translate {

	/**
	 * Số ảnh mỗi lô của việc nền.
	 */
	const BATCH = 100;

	/**
	 * Option lưu thời điểm làm mới gần nhất.
	 */
	const REFRESHED = 'isha_imm_alt_en_at';

	/**
	 * Bảng từ điển đã tìm (cache trong request).
	 *
	 * @var string[]|null
	 */
	private static $tables = null;

	public static function init() {
		add_filter( 'isha_imm_job_handlers', array( __CLASS__, 'register_job' ) );
		add_action( ISHA_IMM_Jobs::DAILY_HOOK, array( __CLASS__, 'daily' ) );
	}

	/**
	 * @param array $handlers Kiểu việc => callable.
	 * @return array
	 */
	public static function register_job( $handlers ) {
		$handlers['alt_en'] = array( __CLASS__, 'job_refresh' );
		return $handlers;
	}

	public static function daily() {
		if ( self::active() ) {
			ISHA_IMM_Jobs::enqueue( 'alt_en' );
		}
	}

	/**
	 * Site có bảng từ điển TranslatePress sang tiếng Anh không.
	 *
	 * @return bool
	 */
	public static function active() {
		return (bool) self::tables();
	}

	/**
	 * Bảng từ điển có ngôn ngữ đích là tiếng Anh (vd isha_trp_dictionary_vi_en_us), đủ cột cần dùng.
	 *
	 * @return string[]
	 */
	public static function tables() {
		if ( null !== self::$tables ) {
			return self::$tables;
		}
		global $wpdb;
		self::$tables = array();
		$like         = $wpdb->esc_like( $wpdb->prefix . 'trp_dictionary_' ) . '%\\_en%';
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $like ) ) as $table ) {
			$table = (string) $table;
			if ( ! preg_match( '/^[A-Za-z0-9_]+$/', $table ) || ! preg_match( '/_en(_[a-z]{2})?$/i', $table ) ) {
				continue;
			}
			$cols = array_map( 'strtolower', (array) $wpdb->get_col( "SHOW COLUMNS FROM `{$table}`" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( in_array( 'original', $cols, true ) && in_array( 'translated', $cols, true ) ) {
				self::$tables[] = $table;
			}
		}
		/**
		 * Bảng từ điển dùng để kiểm tra Alt bản EN.
		 *
		 * @param string[] $tables Tên bảng.
		 */
		self::$tables = (array) apply_filters( 'isha_imm_trp_tables', self::$tables );
		return self::$tables;
	}

	/**
	 * Trạng thái Alt bản EN của một Alt.
	 *
	 * @param string $alt Alt tiếng Việt.
	 * @return int|null
	 */
	public static function alt_en( $alt ) {
		$alt = trim( (string) $alt );
		if ( '' === $alt || ! self::active() ) {
			return null;
		}
		global $wpdb;
		// TranslatePress lưu chuỗi như trên HTML: có thể đã mã hoá ký tự đặc biệt.
		$variants = array_values( array_unique( array( $alt, esc_attr( $alt ), htmlspecialchars( $alt, ENT_QUOTES, 'UTF-8' ) ) ) );
		$in       = implode( ',', array_fill( 0, count( $variants ), '%s' ) );
		foreach ( self::tables() as $table ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- tên bảng đã kiểm tra bằng regex, giá trị prepare.
			$found = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$table}` WHERE original IN ({$in}) AND translated <> ''", $variants ) );
			if ( (int) $found > 0 ) {
				return 1;
			}
		}
		return 0;
	}

	/**
	 * Một bước của việc `alt_en`: tính lại cho các ảnh có Alt, theo lô.
	 *
	 * @param object $job Dòng job.
	 * @return array
	 */
	public static function job_refresh( $job ) {
		global $wpdb;
		$index  = ISHA_IMM_Installer::table( 'index' );
		$cursor = (int) $job->cursor_id;
		$rows   = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT i.attachment_id, m.meta_value AS alt FROM {$index} i LEFT JOIN {$wpdb->postmeta} m ON m.post_id = i.attachment_id AND m.meta_key = '_wp_attachment_image_alt' WHERE i.attachment_id > %d AND i.mime_group = 'image' ORDER BY i.attachment_id ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cursor,
				self::BATCH
			)
		);
		if ( ! $rows ) {
			update_option( self::REFRESHED, time(), false );
			return array(
				'done'   => true,
				'cursor' => $cursor,
			);
		}
		foreach ( $rows as $row ) {
			$state = self::alt_en( (string) $row->alt );
			if ( null === $state ) {
				$wpdb->query( $wpdb->prepare( "UPDATE {$index} SET alt_en = NULL WHERE attachment_id = %d", (int) $row->attachment_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			} else {
				$wpdb->update( $index, array( 'alt_en' => $state ), array( 'attachment_id' => (int) $row->attachment_id ), array( '%d' ), array( '%d' ) );
			}
		}
		$last = end( $rows );
		return array(
			'done'   => false,
			'cursor' => (int) $last->attachment_id,
		);
	}

	/**
	 * Thời điểm làm mới gần nhất (Unix), 0 nếu chưa.
	 *
	 * @return int
	 */
	public static function refreshed_at() {
		return (int) get_option( self::REFRESHED, 0 );
	}
}
