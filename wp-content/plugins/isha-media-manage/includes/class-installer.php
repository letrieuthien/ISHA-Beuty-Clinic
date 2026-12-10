<?php
/**
 * Tạo và nâng cấp các bảng riêng của plugin (tiền tố site + "imm_", trên site ISHA là isha_imm_*).
 *
 * Mọi bảng chỉ chứa dữ liệu dẫn xuất hoặc tổ chức: wp_posts vẫn là nguồn sự thật của attachment. Xoá bảng không làm mất media.
 * Khi thêm cột hoặc bảng ở giai đoạn sau: sửa schema() rồi tăng DB_VERSION; dbDelta tự thêm phần còn thiếu.
 *
 * @package ISHA_Media_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_IMM_Installer {

	/**
	 * Phiên bản cấu trúc bảng. 1: index, files, jobs (09/12/2026). 2: folders, collections, collection_items (09/12/2026).
	 * 3: usage; index thêm usage_count, trashed_at, keep_flag; folders thêm keep (09/12/2026).
	 * 4: bỏ tính năng bộ sưu tập (trùng chức năng với thư mục), xoá bảng collections, collection_items (09/12/2026).
	 * 5: index thêm alpha, colors, alt_en; bảng filters (bộ lọc đã lưu), terms (từ vựng tìm kiếm) (09/12/2026).
	 * 6: bảng versions (bản cũ khi ghi đè file), lang (ảnh riêng theo ngôn ngữ) (09/12/2026).
	 * 7: index thêm sha256, sha256_orig, phash, b0–b7, hash_sig; bảng dupes, dupe_ignore, merges (09/12/2026).
	 * 8: index thêm csig (chữ ký màu) để không coi hai ảnh khác màu là trùng; quét lại sử dụng để nhận field ACF khai báo
	 *    bằng code (10/12/2026).
	 */
	const DB_VERSION = '8';

	/**
	 * Bảng đã bỏ ở các phiên bản trước, xoá khi nâng cấp.
	 */
	const LEGACY_TABLES = array( 'collections', 'collection_items' );

	/**
	 * Option lưu phiên bản cấu trúc đã cài.
	 */
	const OPTION = 'isha_imm_db_version';

	/**
	 * Mọi bảng của plugin (tên ngắn).
	 */
	const TABLES = array( 'index', 'files', 'jobs', 'folders', 'usage', 'filters', 'terms', 'versions', 'lang', 'dupes', 'dupe_ignore', 'merges' );

	/**
	 * Tên đầy đủ của một bảng của plugin.
	 *
	 * @param string $name index | files | jobs | folders | usage | filters | terms | versions | lang | dupes | dupe_ignore | merges.
	 * @return string
	 */
	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'imm_' . $name;
	}

	/**
	 * Kích hoạt plugin: tạo bảng, lên lịch cron, xếp việc lập chỉ mục toàn bộ.
	 */
	public static function activate() {
		self::create_tables();
		update_option( self::OPTION, self::DB_VERSION, false );
		ISHA_IMM_Jobs::schedule();
		ISHA_IMM_Jobs::enqueue( 'reindex' );
		ISHA_IMM_Jobs::enqueue( 'usage_scan' );
		ISHA_IMM_Jobs::enqueue( 'vocab' );
	}

	/**
	 * Tắt plugin: bỏ lịch cron. Bảng và dữ liệu giữ nguyên (xem uninstall.php).
	 */
	public static function deactivate() {
		ISHA_IMM_Jobs::unschedule();
	}

	/**
	 * Tạo hoặc nâng cấp bảng khi phiên bản DB đã cài khác DB_VERSION (vd sau khi upload bản mới lên hosting).
	 */
	public static function maybe_upgrade() {
		if ( (string) get_option( self::OPTION, '' ) === self::DB_VERSION ) {
			return;
		}
		$installed     = (string) get_option( self::OPTION, '' );
		$first_install = '' === $installed;
		self::create_tables();
		update_option( self::OPTION, self::DB_VERSION, false );
		if ( $first_install ) {
			ISHA_IMM_Jobs::enqueue( 'reindex' );
		}
		if ( $first_install || version_compare( $installed, '3', '<' ) ) {
			// v3 thêm cột trashed_at, keep_flag: lập chỉ mục lại để điền; rồi quét sử dụng lần đầu.
			ISHA_IMM_Jobs::enqueue( 'reindex' );
			ISHA_IMM_Jobs::enqueue( 'usage_scan' );
		}
		if ( ! $first_install && version_compare( $installed, '4', '<' ) ) {
			self::drop_legacy_tables();
		}
		if ( ! $first_install && version_compare( $installed, '7', '<' ) && version_compare( $installed, '5', '>=' ) ) {
			// v7: INDEX_VERSION 3 băm SHA-256 và pHash cho từng file (lập chỉ mục lại tự tìm cặp trùng).
			ISHA_IMM_Jobs::enqueue( 'reindex' );
		}
		if ( ! $first_install && version_compare( $installed, '8', '<' ) && version_compare( $installed, '5', '>=' ) ) {
			// v8: INDEX_VERSION 4 tính chữ ký màu (lập chỉ mục lại tự dựng lại các cặp trùng); quét lại sử dụng vì bộ quét
			// nay đọc cả field ACF khai báo bằng code (vd ảnh thẻ trong Chính sách). Bản 5–6 đã có việc reindex ở nhánh v7.
			if ( version_compare( $installed, '7', '>=' ) ) {
				ISHA_IMM_Jobs::enqueue( 'reindex' );
			}
			ISHA_IMM_Jobs::enqueue( 'usage_scan' );
		}
		if ( $first_install || version_compare( $installed, '5', '<' ) ) {
			// v5: INDEX_VERSION 2 tính thêm độ trong suốt, màu, Alt bản EN; dựng từ vựng cho gợi ý và chịu lỗi gõ.
			ISHA_IMM_Jobs::enqueue( 'reindex' );
			ISHA_IMM_Jobs::enqueue( 'vocab' );
		}
	}

	/**
	 * Xoá bảng của tính năng đã bỏ (bộ sưu tập, v4). Tên bảng ghép từ hằng số, không có dữ liệu người dùng.
	 */
	private static function drop_legacy_tables() {
		global $wpdb;
		foreach ( self::LEGACY_TABLES as $name ) {
			$table = self::table( $name );
			$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
	}

	/**
	 * Các bảng đã tồn tại đủ chưa.
	 *
	 * @return array<string,bool> Tên bảng => có hay không.
	 */
	public static function tables_status() {
		global $wpdb;
		$out = array();
		foreach ( self::TABLES as $name ) {
			$table        = self::table( $name );
			$found        = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
			$out[ $table ] = ( $found === $table );
		}
		return $out;
	}

	/**
	 * Chạy dbDelta với schema hiện tại.
	 */
	private static function create_tables() {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( self::schema() );
	}

	/**
	 * Câu CREATE TABLE theo cú pháp dbDelta (hai dấu cách sau PRIMARY KEY, mỗi cột một dòng).
	 *
	 * @return string[]
	 */
	private static function schema() {
		global $wpdb;
		$collate = $wpdb->get_charset_collate();
		$index   = self::table( 'index' );
		$files   = self::table( 'files' );
		$jobs    = self::table( 'jobs' );
		$folders = self::table( 'folders' );
		$usage   = self::table( 'usage' );
		$filters = self::table( 'filters' );
		$terms   = self::table( 'terms' );
		$version = self::table( 'versions' );
		$lang    = self::table( 'lang' );
		$dupes   = self::table( 'dupes' );
		$ignore  = self::table( 'dupe_ignore' );
		$merges  = self::table( 'merges' );

		return array(
			// Một dòng mỗi attachment: mọi cột cần để lọc, sắp xếp và tìm kiếm mà không phải JOIN wp_postmeta.
			"CREATE TABLE {$index} (
				attachment_id bigint(20) unsigned NOT NULL,
				title varchar(255) NOT NULL DEFAULT '',
				filename varchar(255) NOT NULL DEFAULT '',
				mime varchar(100) NOT NULL DEFAULT '',
				mime_group varchar(20) NOT NULL DEFAULT 'other',
				ext varchar(16) NOT NULL DEFAULT '',
				filesize bigint(20) unsigned DEFAULT NULL,
				width int(10) unsigned DEFAULT NULL,
				height int(10) unsigned DEFAULT NULL,
				long_edge int(10) unsigned DEFAULT NULL,
				short_edge int(10) unsigned DEFAULT NULL,
				ratio decimal(8,4) DEFAULT NULL,
				orientation varchar(10) DEFAULT NULL,
				megapixels decimal(8,2) DEFAULT NULL,
				alt_state tinyint(1) DEFAULT NULL,
				alt_en tinyint(1) DEFAULT NULL,
				alpha tinyint(1) DEFAULT NULL,
				colors varchar(40) DEFAULT NULL,
				sha256 char(64) NOT NULL DEFAULT '',
				sha256_orig char(64) NOT NULL DEFAULT '',
				phash bigint(20) DEFAULT NULL,
				b0 tinyint(3) unsigned DEFAULT NULL,
				b1 tinyint(3) unsigned DEFAULT NULL,
				b2 tinyint(3) unsigned DEFAULT NULL,
				b3 tinyint(3) unsigned DEFAULT NULL,
				b4 tinyint(3) unsigned DEFAULT NULL,
				b5 tinyint(3) unsigned DEFAULT NULL,
				b6 tinyint(3) unsigned DEFAULT NULL,
				b7 tinyint(3) unsigned DEFAULT NULL,
				csig varchar(384) NOT NULL DEFAULT '',
				hash_sig varchar(64) NOT NULL DEFAULT '',
				has_caption tinyint(1) NOT NULL DEFAULT 0,
				parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
				folder_id bigint(20) unsigned DEFAULT NULL,
				author_id bigint(20) unsigned NOT NULL DEFAULT 0,
				uploaded_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
				search_text text NOT NULL,
				usage_count int(10) unsigned DEFAULT NULL,
				trashed_at datetime DEFAULT NULL,
				keep_flag tinyint(1) NOT NULL DEFAULT 0,
				indexed_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
				index_ver smallint(5) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (attachment_id),
				KEY group_date (mime_group,uploaded_at,attachment_id),
				KEY uploaded (uploaded_at,attachment_id),
				KEY title (title(100)),
				KEY filesize (filesize),
				KEY dims (width,height),
				KEY folder (folder_id),
				KEY author (author_id),
				KEY index_ver (index_ver),
				KEY usage_count (usage_count),
				KEY trashed (trashed_at),
				KEY long_edge (long_edge),
				KEY sha256 (sha256),
				KEY sha256_orig (sha256_orig),
				KEY b0 (b0),
				KEY b1 (b1),
				KEY b2 (b2),
				KEY b3 (b3),
				KEY b4 (b4),
				KEY b5 (b5),
				KEY b6 (b6),
				KEY b7 (b7)
			) {$collate};",

			// Mọi file vật lý của một attachment (gốc, -scaled, từng size): tra ngược URL → ID khi quét nội dung (giai đoạn 3).
			"CREATE TABLE {$files} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				attachment_id bigint(20) unsigned NOT NULL,
				size_name varchar(64) NOT NULL DEFAULT '',
				rel_path varchar(255) NOT NULL DEFAULT '',
				path_hash char(32) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				KEY attachment (attachment_id),
				KEY path_hash (path_hash)
			) {$collate};",

			// Hàng đợi việc nền, chạy theo lô và tiếp tục được khi bị ngắt (cursor).
			"CREATE TABLE {$jobs} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				type varchar(40) NOT NULL DEFAULT '',
				payload longtext NOT NULL,
				cursor_id bigint(20) unsigned NOT NULL DEFAULT 0,
				status varchar(12) NOT NULL DEFAULT 'queued',
				attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
				message varchar(255) NOT NULL DEFAULT '',
				created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
				updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
				PRIMARY KEY  (id),
				KEY status_type (status,type)
			) {$collate};",

			// Cây thư mục ảo (file vật lý không di chuyển). path = "/1/5/12/" để lấy cả nhánh bằng một LIKE.
			"CREATE TABLE {$folders} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
				name varchar(190) NOT NULL DEFAULT '',
				path varchar(1000) NOT NULL DEFAULT '',
				depth smallint(5) unsigned NOT NULL DEFAULT 0,
				sort int(11) NOT NULL DEFAULT 0,
				item_count int(10) unsigned NOT NULL DEFAULT 0,
				keep tinyint(1) NOT NULL DEFAULT 0,
				created_by bigint(20) unsigned NOT NULL DEFAULT 0,
				created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
				PRIMARY KEY  (id),
				KEY parent_sort (parent_id,sort),
				KEY path (path(191))
			) {$collate};",


			// Media đang được dùng ở đâu. Một dòng cho mỗi cặp (file, đối tượng dùng nó).
			// object_type: post | term | option | trp. object_sub: post type / taxonomy / tên bảng. object_key: tên option.
			"CREATE TABLE {$usage} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				attachment_id bigint(20) unsigned NOT NULL,
				object_type varchar(12) NOT NULL DEFAULT '',
				object_id bigint(20) unsigned NOT NULL DEFAULT 0,
				object_sub varchar(64) NOT NULL DEFAULT '',
				object_key varchar(191) NOT NULL DEFAULT '',
				context varchar(191) NOT NULL DEFAULT '',
				found_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
				PRIMARY KEY  (id),
				KEY attachment (attachment_id),
				KEY object (object_type,object_id),
				KEY object_sub (object_type,object_sub)
			) {$collate};",

			// Bộ lọc đã lưu: cây truy vấn JSON (xem ISHA_IMM_Filter_Tree) + phạm vi thư mục. shared = mọi tài khoản thấy.
			"CREATE TABLE {$filters} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				name varchar(190) NOT NULL DEFAULT '',
				tree longtext NOT NULL,
				scope varchar(10) NOT NULL DEFAULT '',
				owner bigint(20) unsigned NOT NULL DEFAULT 0,
				shared tinyint(1) NOT NULL DEFAULT 0,
				created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
				updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
				PRIMARY KEY  (id),
				KEY owner (owner)
			) {$collate};",

			// Từ vựng của thư viện (từ đã bỏ dấu trong search_text) cho gợi ý khi gõ và tìm chịu lỗi gõ.
			// gen: lượt dựng lại; dòng của lượt cũ bị xoá khi dựng xong.
			"CREATE TABLE {$terms} (
				term varchar(64) NOT NULL DEFAULT '',
				freq int(10) unsigned NOT NULL DEFAULT 0,
				len tinyint(3) unsigned NOT NULL DEFAULT 0,
				gen int(10) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (term),
				KEY len (len),
				KEY freq (freq)
			) {$collate};",

			// Bản cũ khi "Thay file": file nằm trong uploads/isha-imm-backups/<dir>/, giữ 30 ngày để hoàn tác.
			"CREATE TABLE {$version} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				attachment_id bigint(20) unsigned NOT NULL,
				dir varchar(191) NOT NULL DEFAULT '',
				files longtext NOT NULL,
				meta longtext NOT NULL,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
				PRIMARY KEY  (id),
				KEY attachment (attachment_id),
				KEY created (created_at)
			) {$collate};",

			// Ảnh riêng theo ngôn ngữ: ảnh gốc (VI) => ảnh thay thế cho một ngôn ngữ.
			"CREATE TABLE {$lang} (
				attachment_id bigint(20) unsigned NOT NULL,
				lang varchar(10) NOT NULL DEFAULT 'en',
				variant_id bigint(20) unsigned NOT NULL,
				created_by bigint(20) unsigned NOT NULL DEFAULT 0,
				created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
				PRIMARY KEY  (attachment_id,lang),
				KEY variant (variant_id)
			) {$collate};",

			// Cặp file trùng (a < b). kind: exact (cùng SHA-256) | visual (pHash cách ≤ 7 bit).
			"CREATE TABLE {$dupes} (
				a bigint(20) unsigned NOT NULL,
				b bigint(20) unsigned NOT NULL,
				kind varchar(10) NOT NULL DEFAULT 'visual',
				distance tinyint(3) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (a,b),
				KEY b (b)
			) {$collate};",

			// Cặp người dùng đã đánh dấu "Không phải trùng" (a < b).
			"CREATE TABLE {$ignore} (
				a bigint(20) unsigned NOT NULL,
				b bigint(20) unsigned NOT NULL,
				created_by bigint(20) unsigned NOT NULL DEFAULT 0,
				created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
				PRIMARY KEY  (a,b)
			) {$collate};",

			// Nhật ký gộp file trùng để hoàn tác: giá trị cũ của từng meta/option đã đổi.
			"CREATE TABLE {$merges} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				keep_id bigint(20) unsigned NOT NULL,
				removed longtext NOT NULL,
				changes longtext NOT NULL,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
				undone tinyint(1) NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				KEY keep_id (keep_id)
			) {$collate};",
		);
	}
}
