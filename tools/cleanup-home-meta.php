<?php
/**
 * Dọn meta trang chủ sau khi gỡ section Quy trình và tách ảnh Hiệu quả liệu trình (07/12/2026).
 *
 *   - Xoá meta `_isha_home_process` (mọi trang).
 *   - Bỏ các khoá cũ `gallery`, `gallery_before`, `gallery_after`, `note`, `points` khỏi meta `_isha_home_results` (nay mỗi cặp ảnh nằm trong nhóm `pairs`);
 *     title, lead, enabled giữ nguyên.
 *
 * Mặc định CHỈ XEM (dry-run). Thêm --apply để ghi. Trước khi ghi, script lưu bản sao các giá trị sẽ bị đổi vào
 * C:\xampp\isha-backups\home-meta-<ngày giờ>.json (khôi phục: đặt lại giá trị trong file này bằng update_post_meta).
 *
 * Chạy từ thư mục gốc site (máy dev XAMPP; trên production nên chạy sau khi đã sao lưu DB):
 *   C:\xampp\php\php.exe tools\cleanup-home-meta.php
 *   C:\xampp\php\php.exe tools\cleanup-home-meta.php --apply
 *
 * @package ISHA
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'WP_USE_THEMES', false );
require dirname( __DIR__ ) . '/wp-load.php';

global $wpdb;
$apply  = in_array( '--apply', $argv, true );
$backup = array();
$plan   = array();

// 1. Meta Quy trình: xoá hẳn.
$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s", '_isha_home_process' ) );
foreach ( $rows as $row ) {
	$backup[] = array( 'post_id' => (int) $row->post_id, 'meta_key' => '_isha_home_process', 'meta_value' => $row->meta_value );
	$plan[]   = array( 'delete', (int) $row->post_id, '_isha_home_process' );
}

// 2. Meta Hiệu quả liệu trình: bỏ các khoá cũ.
$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s", '_isha_home_results' ) );
foreach ( $rows as $row ) {
	$value = maybe_unserialize( $row->meta_value );
	if ( is_array( $value ) && array_intersect_key( $value, array_flip( array( 'gallery', 'gallery_before', 'gallery_after', 'note', 'points' ) ) ) ) {
		$backup[] = array( 'post_id' => (int) $row->post_id, 'meta_key' => '_isha_home_results', 'meta_value' => $row->meta_value );
		foreach ( array( 'gallery', 'gallery_before', 'gallery_after', 'note', 'points' ) as $old_key ) {
			unset( $value[ $old_key ] );
		}
		$plan[] = array( 'update', (int) $row->post_id, '_isha_home_results', $value );
	}
}

if ( ! $plan ) {
	echo "Không có gì để dọn.\n";
	exit( 0 );
}

foreach ( $plan as $step ) {
	echo ( $apply ? '' : '[xem] ' ) . $step[0] . ' ' . $step[2] . ' (post ' . $step[1] . ")\n";
}

if ( ! $apply ) {
	echo "Đây là bản xem trước. Chạy lại với --apply để ghi.\n";
	exit( 0 );
}

$dir = 'C:\\xampp\\isha-backups';
if ( ! is_dir( $dir ) ) {
	fwrite( STDERR, "Không thấy thư mục sao lưu $dir, dừng.\n" );
	exit( 1 );
}
$file = $dir . '\\home-meta-' . gmdate( 'Ymd-His' ) . '.json';
if ( false === file_put_contents( $file, wp_json_encode( $backup, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) ) ) {
	fwrite( STDERR, "Không ghi được bản sao lưu, dừng.\n" );
	exit( 1 );
}
echo "Đã sao lưu: $file\n";

foreach ( $plan as $step ) {
	if ( 'delete' === $step[0] ) {
		delete_post_meta( $step[1], $step[2] );
	} else {
		update_post_meta( $step[1], $step[2], $step[3] );
	}
}
echo "Xong.\n";
