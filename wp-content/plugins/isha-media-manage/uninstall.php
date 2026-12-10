<?php
/**
 * Gỡ plugin ISHA Media Manage.
 *
 * Mặc định GIỮ NGUYÊN bảng isha_imm_* (thư mục, sử dụng… nằm trong đó), chỉ dọn lịch cron và khoá.
 * Muốn xoá sạch dữ liệu: đặt option isha_imm_delete_data = 1 trước khi gỡ. Media trong thư viện không bao giờ bị xoá.
 *
 * @package ISHA_Media_Manage
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

wp_clear_scheduled_hook( 'isha_imm_run_jobs' );
wp_clear_scheduled_hook( 'isha_imm_daily' );
delete_option( 'isha_imm_runner_lock' );
delete_option( 'isha_imm_last_run' );

if ( ! get_option( 'isha_imm_delete_data' ) ) {
	return;
}

global $wpdb;
foreach ( array( 'index', 'files', 'jobs', 'folders', 'usage', 'filters', 'terms', 'versions', 'lang', 'dupes', 'dupe_ignore', 'merges', 'collections', 'collection_items' ) as $isha_imm_table ) {
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'imm_' . $isha_imm_table ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.SchemaChange
}
delete_option( 'isha_imm_db_version' );
delete_option( 'isha_imm_usage_scanned_at' );
delete_option( 'isha_imm_delete_data' );
delete_option( 'isha_imm_vocab_gen' );
delete_option( 'isha_imm_alt_en_at' );
delete_option( 'isha_imm_settings' );
delete_metadata( 'user', 0, 'isha_imm_pins', '', true );
delete_metadata( 'user', 0, 'isha_imm_search_history', '', true );
delete_post_meta_by_key( '_isha_imm_replaced' );

// Bản sao lưu khi thay file và file ZIP tạm (chỉ file của plugin, một cấp thư mục con).
$isha_imm_uploads = wp_get_upload_dir();
foreach ( array( 'isha-imm-backups', 'isha-imm-exports' ) as $isha_imm_dir ) {
	$isha_imm_root = trailingslashit( $isha_imm_uploads['basedir'] ) . $isha_imm_dir;
	if ( ! is_dir( $isha_imm_root ) ) {
		continue;
	}
	foreach ( (array) glob( $isha_imm_root . '/*' ) as $isha_imm_path ) {
		if ( is_dir( $isha_imm_path ) ) {
			array_map( 'wp_delete_file', (array) glob( $isha_imm_path . '/*' ) );
			@rmdir( $isha_imm_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		} else {
			wp_delete_file( $isha_imm_path );
		}
	}
	array_map( 'wp_delete_file', (array) glob( $isha_imm_root . '/.htaccess' ) );
	@rmdir( $isha_imm_root ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
}
