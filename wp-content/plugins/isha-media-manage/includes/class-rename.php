<?php
/**
 * Đổi tiêu đề hàng loạt theo mẫu (chỉ post_title; tên file và URL giữ nguyên).
 *
 * Mẫu dùng các biến (viết có dấu hoặc không dấu đều được):
 *   {n}           số thứ tự, bắt đầu từ `start`, đệm số 0 tới `pad` chữ số
 *   {thư mục}     tên thư mục của file ("Chưa phân loại" nếu chưa có)        — {folder}
 *   {tiêu đề}     tiêu đề hiện tại                                           — {title}
 *   {tên file}    tên file không có đuôi                                     — {file}
 *   {ngày}        ngày tải lên, dạng dd-mm-yyyy                             — {date}
 * Thứ tự đánh số theo đúng thứ tự file được gửi lên (thứ tự đang thấy trên lưới).
 *
 * @package ISHA_Media_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_IMM_Rename {

	const MAX_ITEMS = 1000;

	/**
	 * Tính tiêu đề mới (không ghi).
	 *
	 * @param int[]  $ids     ID theo thứ tự.
	 * @param string $pattern Mẫu.
	 * @param int    $start   Số bắt đầu.
	 * @param int    $pad     Số chữ số tối thiểu của {n}.
	 * @return array<int,array{id:int,old:string,new:string,can_edit:bool}>|WP_Error
	 */
	public static function preview( array $ids, $pattern, $start = 1, $pad = 0 ) {
		$pattern = trim( sanitize_text_field( (string) $pattern ) );
		if ( '' === $pattern ) {
			return new WP_Error( 'isha_imm_pattern', __( 'Hãy nhập mẫu tiêu đề.', 'isha-media-manage' ), array( 'status' => 400 ) );
		}
		$ids   = array_slice( array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) ), 0, self::MAX_ITEMS );
		$start = max( 0, (int) $start );
		$pad   = min( 6, max( 0, (int) $pad ) );
		_prime_post_caches( $ids, false, true );

		global $wpdb;
		$index   = ISHA_IMM_Installer::table( 'index' );
		$folders = array();
		if ( $ids ) {
			$in   = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT attachment_id, folder_id FROM {$index} WHERE attachment_id IN ({$in})", $ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( $rows as $row ) {
				$folders[ (int) $row->attachment_id ] = (int) $row->folder_id;
			}
		}
		$names = array();
		foreach ( ISHA_IMM_Folders::all() as $folder ) {
			$names[ (int) $folder['id'] ] = (string) $folder['name'];
		}

		$out = array();
		$n   = $start;
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $post || 'attachment' !== $post->post_type ) {
				continue;
			}
			$folder = isset( $folders[ $id ] ) && isset( $names[ $folders[ $id ] ] ) ? $names[ $folders[ $id ] ] : __( 'Chưa phân loại', 'isha-media-manage' );
			$file   = pathinfo( (string) get_attached_file( $id, true ), PATHINFO_FILENAME );
			$values = array(
				'n'        => str_pad( (string) $n, $pad, '0', STR_PAD_LEFT ),
				'thư mục'  => $folder,
				'folder'   => $folder,
				'tiêu đề'  => (string) $post->post_title,
				'title'    => (string) $post->post_title,
				'tên file' => preg_replace( '/-scaled$/', '', (string) $file ),
				'file'     => preg_replace( '/-scaled$/', '', (string) $file ),
				'ngày'     => mysql2date( 'd-m-Y', $post->post_date ),
				'date'     => mysql2date( 'd-m-Y', $post->post_date ),
			);
			$title = preg_replace_callback(
				'/\{([^{}]{1,20})\}/u',
				static function ( $m ) use ( $values ) {
					$key = mb_strtolower( trim( $m[1] ) );
					return isset( $values[ $key ] ) ? $values[ $key ] : $m[0];
				},
				$pattern
			);
			$out[] = array(
				'id'       => $id,
				'old'      => (string) $post->post_title,
				'new'      => mb_substr( trim( (string) $title ), 0, 255 ),
				'can_edit' => current_user_can( 'edit_post', $id ),
			);
			++$n;
		}
		return $out;
	}

	/**
	 * Áp dụng.
	 *
	 * @param int[]  $ids     ID theo thứ tự.
	 * @param string $pattern Mẫu.
	 * @param int    $start   Số bắt đầu.
	 * @param int    $pad     Đệm số 0.
	 * @return array{done:int[],denied:int[]}|WP_Error
	 */
	public static function apply( array $ids, $pattern, $start = 1, $pad = 0 ) {
		$rows = self::preview( $ids, $pattern, $start, $pad );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$out = array(
			'done'   => array(),
			'denied' => array(),
		);
		foreach ( $rows as $row ) {
			if ( ! $row['can_edit'] ) {
				$out['denied'][] = $row['id'];
				continue;
			}
			if ( $row['new'] === $row['old'] || '' === $row['new'] ) {
				continue;
			}
			$ok = wp_update_post(
				array(
					'ID'         => $row['id'],
					'post_title' => wp_slash( $row['new'] ),
				),
				true
			);
			if ( ! is_wp_error( $ok ) ) {
				$out['done'][] = $row['id'];
			}
		}
		return $out;
	}
}
