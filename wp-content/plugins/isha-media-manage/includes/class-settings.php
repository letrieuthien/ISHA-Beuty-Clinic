<?php
/**
 * Cài đặt của plugin (option isha_imm_settings), sửa ở màn hình Kiểm tra môi trường, chỉ Administrator.
 *
 * - res_low, res_high: ngưỡng bộ lọc Độ phân giải (cạnh dài, px).
 * - lang_images: bật ảnh riêng cho từng ngôn ngữ (mặc định tắt).
 * - zip_sync_mb: ZIP nhỏ hơn mức này tạo ngay; lớn hơn tạo nền.
 * - zip_max_mb: trần dung lượng một lần xuất ZIP.
 * - media_modal: thêm cây thư mục và tìm kiếm mới vào hộp chọn media của WordPress (mặc định bật).
 *
 * @package ISHA_Media_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_IMM_Settings {

	const OPTION = 'isha_imm_settings';

	/**
	 * Giá trị mặc định.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'res_low'     => 800,
			'res_high'    => 1920,
			'lang_images' => false,
			'zip_sync_mb' => 100,
			'zip_max_mb'  => 500,
			'media_modal' => true,
		);
	}

	/**
	 * Toàn bộ cài đặt (đã gộp mặc định và làm sạch).
	 *
	 * @return array
	 */
	public static function all() {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		return self::clean( array_merge( self::defaults(), $stored ) );
	}

	/**
	 * Một cài đặt.
	 *
	 * @param string $key Khoá.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Ghi các khoá được gửi (giữ nguyên khoá khác).
	 *
	 * @param array $values Giá trị mới.
	 */
	public static function update( array $values ) {
		$next = self::clean( array_merge( self::all(), array_intersect_key( $values, self::defaults() ) ) );
		update_option( self::OPTION, $next, false );
	}

	/**
	 * Làm sạch và giữ giới hạn hợp lý.
	 *
	 * @param array $v Giá trị.
	 * @return array
	 */
	private static function clean( array $v ) {
		$low  = min( 20000, max( 100, (int) $v['res_low'] ) );
		$high = min( 40000, max( $low + 1, (int) $v['res_high'] ) );
		$max  = min( 4096, max( 10, (int) $v['zip_max_mb'] ) );
		$sync = min( $max, max( 1, (int) $v['zip_sync_mb'] ) );
		return array(
			'res_low'     => $low,
			'res_high'    => $high,
			'lang_images' => ! empty( $v['lang_images'] ),
			'zip_sync_mb' => $sync,
			'zip_max_mb'  => $max,
			'media_modal' => ! empty( $v['media_modal'] ),
		);
	}
}
