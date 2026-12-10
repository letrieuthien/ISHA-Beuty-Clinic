<?php
/**
 * "Giữ file này, gộp các file còn lại" cho một nhóm trùng, có nhật ký để hoàn tác (bảng isha_imm_merges).
 *
 * Gộp chỉ đổi tham chiếu dạng ID, theo đúng nơi bộ quét sử dụng đã ghi nhận:
 * - meta của bài và term (ảnh đại diện, field ACF, dữ liệu isha-core), option của site: giá trị là ID của file bỏ đi
 *   tại khoá mang nghĩa media (cùng quy tắc với bộ quét) được đổi sang ID file giữ lại;
 * - cặp ảnh VI/EN (ISHA_IMM_Lang).
 * File còn được nhúng bằng URL trong nội dung bài hoặc bản dịch TranslatePress thì KHÔNG tự sửa HTML: kết quả liệt kê
 * các nơi cần sửa tay, và file đó ở lại thư viện. File hết tham chiếu được đưa vào Thùng rác ISHA (30 ngày).
 * File giữ lại đang trống Alt/chú thích thì nhận Alt/chú thích của file bỏ đi.
 *
 * @package ISHA_Media_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_IMM_Merge {

	/**
	 * Nhật ký thay đổi của lần gộp đang chạy.
	 *
	 * @var array
	 */
	private static $log = array();

	/**
	 * Gộp.
	 *
	 * @param int   $keep    File giữ lại.
	 * @param int[] $removes File bỏ đi.
	 * @return array|WP_Error { merge, changed, trashed[], manual[] }
	 */
	public static function merge( $keep, array $removes ) {
		global $wpdb;
		$keep    = (int) $keep;
		$removes = array_values( array_diff( array_unique( array_filter( array_map( 'intval', $removes ) ) ), array( $keep ) ) );
		if ( ! $removes || 'attachment' !== get_post_type( $keep ) ) {
			return self::error( __( 'Hãy chọn file giữ lại và ít nhất một file để gộp.', 'isha-media-manage' ) );
		}
		if ( ! current_user_can( 'edit_post', $keep ) ) {
			return self::error( __( 'Bạn không có quyền sửa file giữ lại.', 'isha-media-manage' ), 403 );
		}
		foreach ( $removes as $id ) {
			if ( 'attachment' !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
				return self::error( __( 'Có file trong nhóm bạn không có quyền sửa.', 'isha-media-manage' ), 403 );
			}
		}

		self::$log  = array();
		$usage      = ISHA_IMM_Installer::table( 'usage' );
		$posts      = array();
		$terms      = array();
		$site       = false;
		$manual     = array();

		foreach ( $removes as $id ) {
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT object_type, object_id, object_key, context FROM {$usage} WHERE attachment_id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( $rows as $row ) {
				$type = (string) $row->object_type;
				if ( 'post' === $type ) {
					$posts[ (int) $row->object_id ] = true;
				} elseif ( 'term' === $type ) {
					$terms[ (int) $row->object_id ] = true;
				} elseif ( 'option' === $type ) {
					self::replace_option( (string) $row->object_key, $id, $keep );
					$site = true;
				}
			}
			foreach ( array_keys( $posts ) as $post_id ) {
				self::replace_object_meta( 'post', $post_id, $id, $keep );
			}
			foreach ( array_keys( $terms ) as $term_id ) {
				self::replace_object_meta( 'term', $term_id, $id, $keep );
			}
			self::move_lang( $id, $keep );
			self::merge_text( $id, $keep );
		}

		// Quét lại các nơi đã đổi để bảng sử dụng phản ánh đúng.
		foreach ( array_keys( $posts ) as $post_id ) {
			ISHA_IMM_Usage::scan_post( $post_id );
		}
		foreach ( array_keys( $terms ) as $term_id ) {
			$term = get_term( $term_id );
			if ( $term && ! is_wp_error( $term ) ) {
				ISHA_IMM_Usage::scan_term( $term_id, $term->taxonomy, (string) $term->description );
			}
		}
		if ( $site ) {
			ISHA_IMM_Usage::scan_site();
		}
		ISHA_IMM_Usage::recount( array_merge( $removes, array( $keep ) ) );

		// File hết tham chiếu vào Thùng rác ISHA; file còn tham chiếu (URL trong nội dung) ở lại kèm danh sách nơi sửa tay.
		$trashed = array();
		$index   = ISHA_IMM_Installer::table( 'index' );
		foreach ( $removes as $id ) {
			$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$usage} WHERE attachment_id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( 0 === $count ) {
				$wpdb->query( $wpdb->prepare( "UPDATE {$index} SET usage_count = 0 WHERE attachment_id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$result = ISHA_IMM_Trash::trash( array( $id ) );
				if ( in_array( $id, $result['done'], true ) ) {
					$trashed[] = $id;
				}
			} else {
				$manual[] = array(
					'id'     => $id,
					'title'  => get_the_title( $id ),
					'places' => ISHA_IMM_Usage::of_attachment( $id ),
				);
			}
		}
		// Hai file đã gộp không còn là "trùng chưa xử lý": đánh dấu bỏ qua để nhóm không hiện lại.
		ISHA_IMM_Dupes::ignore( array_merge( $removes, array( $keep ) ) );

		$wpdb->insert(
			ISHA_IMM_Installer::table( 'merges' ),
			array(
				'keep_id'    => $keep,
				'removed'    => wp_json_encode(
					array(
						'ids'     => $removes,
						'trashed' => $trashed,
					)
				),
				'changes'    => wp_json_encode( self::$log ),
				'user_id'    => get_current_user_id(),
				'created_at' => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%d', '%s' )
		);

		return array(
			'merge'   => (int) $wpdb->insert_id,
			'changed' => count( self::$log ),
			'trashed' => $trashed,
			'manual'  => $manual,
		);
	}

	/**
	 * Hoàn tác một lần gộp: trả lại giá trị cũ, khôi phục file khỏi thùng rác, bỏ dấu "không phải trùng".
	 *
	 * @param int $merge_id ID nhật ký.
	 * @return true|WP_Error
	 */
	public static function undo( $merge_id ) {
		global $wpdb;
		$table = ISHA_IMM_Installer::table( 'merges' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d AND undone = 0", (int) $merge_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $row ) {
			return self::error( __( 'Lần gộp này không còn hoàn tác được.', 'isha-media-manage' ), 404 );
		}
		if ( ! current_user_can( 'edit_post', (int) $row->keep_id ) ) {
			return self::error( __( 'Bạn không có quyền hoàn tác lần gộp này.', 'isha-media-manage' ), 403 );
		}
		$changes = json_decode( (string) $row->changes, true );
		$removed = json_decode( (string) $row->removed, true );
		$posts   = array();
		$terms   = array();
		$site    = false;
		foreach ( array_reverse( is_array( $changes ) ? $changes : array() ) as $change ) {
			$old = maybe_unserialize( $change['old'] );
			switch ( $change['type'] ) {
				case 'post_meta':
					update_metadata_by_mid( 'post', (int) $change['mid'], $old );
					$posts[ (int) $change['object'] ] = true;
					break;
				case 'term_meta':
					update_metadata_by_mid( 'term', (int) $change['mid'], $old );
					$terms[ (int) $change['object'] ] = true;
					break;
				case 'option':
					update_option( (string) $change['name'], $old );
					$site = true;
					break;
				case 'alt':
					update_post_meta( (int) $change['object'], '_wp_attachment_image_alt', $old );
					break;
				case 'caption':
					wp_update_post(
						array(
							'ID'           => (int) $change['object'],
							'post_excerpt' => wp_slash( (string) $old ),
						)
					);
					break;
				case 'lang':
					$lang = ISHA_IMM_Installer::table( 'lang' );
					$wpdb->delete( $lang, array( 'attachment_id' => (int) $change['now_base'] ), array( '%d' ) );
					if ( $old ) {
						ISHA_IMM_Lang::pair( (int) $change['base'], (int) $change['variant'] );
					}
					break;
			}
		}
		if ( is_array( $removed ) && ! empty( $removed['trashed'] ) ) {
			ISHA_IMM_Trash::restore( array_map( 'intval', $removed['trashed'] ) );
		}
		if ( is_array( $removed ) && ! empty( $removed['ids'] ) ) {
			$ignore = ISHA_IMM_Installer::table( 'dupe_ignore' );
			$ids    = array_merge( array_map( 'intval', $removed['ids'] ), array( (int) $row->keep_id ) );
			$in     = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$ignore} WHERE a IN ({$in}) AND b IN ({$in})", array_merge( $ids, $ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		foreach ( array_keys( $posts ) as $post_id ) {
			ISHA_IMM_Usage::scan_post( $post_id );
		}
		foreach ( array_keys( $terms ) as $term_id ) {
			$term = get_term( $term_id );
			if ( $term && ! is_wp_error( $term ) ) {
				ISHA_IMM_Usage::scan_term( $term_id, $term->taxonomy, (string) $term->description );
			}
		}
		if ( $site ) {
			ISHA_IMM_Usage::scan_site();
		}
		ISHA_IMM_Usage::recount( array_merge( is_array( $removed ) && isset( $removed['ids'] ) ? $removed['ids'] : array(), array( (int) $row->keep_id ) ) );
		$wpdb->update( $table, array( 'undone' => 1 ), array( 'id' => (int) $row->id ), array( '%d' ), array( '%d' ) );
		return true;
	}

	/* --- Đổi tham chiếu ---------------------------------------------------------- */

	/**
	 * Đổi ID trong meta của một bài hoặc term (từng dòng meta, ghi nhật ký theo meta_id).
	 *
	 * @param string $type post | term.
	 * @param int    $object_id ID đối tượng.
	 * @param int    $from ID cũ.
	 * @param int    $to   ID mới.
	 */
	private static function replace_object_meta( $type, $object_id, $from, $to ) {
		global $wpdb;
		$table  = 'post' === $type ? $wpdb->postmeta : $wpdb->termmeta;
		$column = 'post' === $type ? 'post_id' : 'term_id';
		$rows   = (array) $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, meta_key, meta_value FROM {$table} WHERE {$column} = %d", $object_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( $rows as $row ) {
			if ( in_array( $row->meta_key, ISHA_IMM_Usage::SKIP_META, true ) ) {
				continue;
			}
			$value   = maybe_unserialize( $row->meta_value );
			$changed = false;
			$next    = self::walk( $value, (string) $row->meta_key, $from, $to, $changed );
			if ( $changed ) {
				self::$log[] = array(
					'type'   => $type . '_meta',
					'mid'    => (int) $row->meta_id,
					'object' => (int) $object_id,
					'key'    => (string) $row->meta_key,
					'old'    => (string) $row->meta_value,
				);
				update_metadata_by_mid( $type, (int) $row->meta_id, $next );
			}
		}
		if ( 'post' === $type ) {
			clean_post_cache( $object_id );
		}
	}

	/**
	 * Đổi ID trong một option.
	 *
	 * @param string $name Tên option.
	 * @param int    $from ID cũ.
	 * @param int    $to   ID mới.
	 */
	private static function replace_option( $name, $from, $to ) {
		if ( '' === $name ) {
			return;
		}
		$value   = get_option( $name );
		$changed = false;
		$next    = self::walk( $value, $name, $from, $to, $changed );
		if ( $changed ) {
			self::$log[] = array(
				'type' => 'option',
				'name' => $name,
				'old'  => maybe_serialize( $value ),
			);
			update_option( $name, $next );
		}
	}

	/**
	 * Duyệt giá trị, đổi $from thành $to ở các khoá mang nghĩa media (ISHA_IMM_Usage::is_media_path).
	 * Chuỗi số cách nhau bằng dấu phẩy (gallery) cũng được đổi từng phần tử. Giữ nguyên kiểu (số hay chuỗi).
	 *
	 * @param mixed  $value   Giá trị.
	 * @param string $path    Đường khoá.
	 * @param int    $from    ID cũ.
	 * @param int    $to      ID mới.
	 * @param bool   $changed Có đổi gì không (tham chiếu).
	 * @param int    $depth   Độ sâu.
	 * @return mixed
	 */
	private static function walk( $value, $path, $from, $to, &$changed, $depth = 0 ) {
		if ( $depth > 12 ) {
			return $value;
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $child ) {
				$value[ $key ] = self::walk( $child, $path . '/' . $key, $from, $to, $changed, $depth + 1 );
			}
			return $value;
		}
		if ( ! ISHA_IMM_Usage::is_media_path( $path ) ) {
			return $value;
		}
		if ( is_int( $value ) && $value === $from ) {
			$changed = true;
			return $to;
		}
		if ( is_string( $value ) ) {
			$trim = trim( $value );
			if ( (string) $from === $trim ) {
				$changed = true;
				return (string) $to;
			}
			if ( preg_match( '/^\d+(\s*,\s*\d+)+$/', $trim ) ) {
				$parts = preg_split( '/\s*,\s*/', $trim );
				if ( in_array( (string) $from, $parts, true ) ) {
					$changed = true;
					foreach ( $parts as &$part ) {
						$part = (string) $from === $part ? (string) $to : $part;
					}
					unset( $part );
					return implode( ',', array_unique( $parts ) );
				}
			}
		}
		return $value;
	}

	/**
	 * Chuyển cặp ảnh VI/EN của file bỏ đi sang file giữ lại.
	 *
	 * @param int $from File bỏ đi.
	 * @param int $to   File giữ lại.
	 */
	private static function move_lang( $from, $to ) {
		// File bỏ đi là bản EN của ảnh khác: ảnh đó dùng file giữ lại làm bản EN.
		foreach ( ISHA_IMM_Lang::bases_of( $from ) as $base ) {
			if ( $base !== $to && ! is_wp_error( ISHA_IMM_Lang::pair( $base, $to ) ) ) {
				self::$log[] = array(
					'type'     => 'lang',
					'base'     => $base,
					'variant'  => $from,
					'now_base' => $base,
					'old'      => 1,
				);
			}
		}
		// File bỏ đi có bản EN mà file giữ lại chưa có: chuyển cặp sang file giữ lại.
		$variant = ISHA_IMM_Lang::variant( $from );
		if ( $variant && ! ISHA_IMM_Lang::variant( $to ) && $variant !== $to && ! is_wp_error( ISHA_IMM_Lang::pair( $to, $variant ) ) ) {
			ISHA_IMM_Lang::unpair( $from );
			self::$log[] = array(
				'type'     => 'lang',
				'base'     => $from,
				'variant'  => $variant,
				'now_base' => $to,
				'old'      => 1,
			);
		}
	}

	/**
	 * File giữ lại thiếu Alt/chú thích thì nhận của file bỏ đi.
	 *
	 * @param int $from File bỏ đi.
	 * @param int $to   File giữ lại.
	 */
	private static function merge_text( $from, $to ) {
		$keep_alt = trim( (string) get_post_meta( $to, '_wp_attachment_image_alt', true ) );
		$from_alt = trim( (string) get_post_meta( $from, '_wp_attachment_image_alt', true ) );
		global $wpdb;
		$index = ISHA_IMM_Installer::table( 'index' );
		$state = $wpdb->get_var( $wpdb->prepare( "SELECT alt_state FROM {$index} WHERE attachment_id = %d", $to ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$from_state = $wpdb->get_var( $wpdb->prepare( "SELECT alt_state FROM {$index} WHERE attachment_id = %d", $from ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( '' !== $from_alt && 2 === (int) $from_state && ( '' === $keep_alt || 2 !== (int) $state ) ) {
			self::$log[] = array(
				'type'   => 'alt',
				'object' => $to,
				'old'    => $keep_alt,
			);
			update_post_meta( $to, '_wp_attachment_image_alt', wp_slash( $from_alt ) );
		}
		$keep_post = get_post( $to );
		$from_post = get_post( $from );
		if ( $keep_post && $from_post && '' === trim( (string) $keep_post->post_excerpt ) && '' !== trim( (string) $from_post->post_excerpt ) ) {
			self::$log[] = array(
				'type'   => 'caption',
				'object' => $to,
				'old'    => '',
			);
			wp_update_post(
				array(
					'ID'           => $to,
					'post_excerpt' => wp_slash( (string) $from_post->post_excerpt ),
				)
			);
		}
	}

	private static function error( $message, $status = 400 ) {
		return new WP_Error( 'isha_imm_merge', $message, array( 'status' => $status ) );
	}
}
