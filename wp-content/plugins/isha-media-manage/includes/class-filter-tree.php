<?php
/**
 * Cây truy vấn JSON của bộ lọc nâng cao và bộ biên dịch sang SQL trên bảng chỉ mục.
 *
 * Mọi hình thức lọc (lọc nhanh, query builder, bộ lọc đã lưu, bộ lọc có sẵn) quy về một cây:
 *   nhóm  { "op": "and" | "or", "not": bool, "items": [ … ] }
 *   điều kiện { "field": "size", "cmp": "gt", "value": 512000 }
 * Lồng tối đa MAX_DEPTH cấp, tối đa MAX_CONDITIONS điều kiện.
 *
 * An toàn: trường, toán tử và kiểu giá trị đều đối chiếu danh sách trắng ở fields(); tên cột không bao giờ lấy từ dữ
 * liệu người dùng; mọi giá trị đi qua $wpdb->prepare().
 *
 * NULL có chủ đích: mỗi điều kiện biên dịch thành biểu thức luôn TRUE/FALSE (không bao giờ NULL), nên
 * "Loại trừ (≥ 1920 px)" vẫn gồm PDF, video… là các file không có kích thước, thay vì làm chúng "biến mất".
 *
 * @package ISHA_Media_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_IMM_Filter_Tree {

	const MAX_DEPTH      = 4;
	const MAX_CONDITIONS = 30;
	const MAX_JSON       = 8192;

	/**
	 * Tỉ lệ khung hình (khoá => tỉ lệ rộng/cao), sai số ±2%.
	 *
	 * @return array<string,float>
	 */
	public static function ratios() {
		return array(
			'1:1'  => 1.0,
			'4:3'  => 4 / 3,
			'3:4'  => 3 / 4,
			'3:2'  => 3 / 2,
			'2:3'  => 2 / 3,
			'16:9' => 16 / 9,
			'9:16' => 9 / 16,
		);
	}

	/**
	 * Ngưỡng độ phân giải theo cạnh dài (px), chỉnh ở màn hình Kiểm tra môi trường.
	 *
	 * @return array{low:int,high:int}
	 */
	public static function resolution_thresholds() {
		return array(
			'low'  => (int) ISHA_IMM_Settings::get( 'res_low' ),
			'high' => (int) ISHA_IMM_Settings::get( 'res_high' ),
		);
	}

	/**
	 * Danh sách trắng các trường. Mỗi trường: nhóm, nhãn, kiểu, toán tử được phép, lựa chọn (enum), đơn vị.
	 * Cùng định nghĩa được gửi cho màn hình để dựng query builder (một nguồn duy nhất).
	 *
	 * @return array<string,array>
	 */
	public static function fields() {
		$num   = array( 'gte', 'lte', 'gt', 'lt', 'between' );
		$enum  = array( 'is', 'is_not' );
		$res   = self::resolution_thresholds();
		$types = array(
			'image'    => __( 'Ảnh', 'isha-media-manage' ),
			'video'    => __( 'Video', 'isha-media-manage' ),
			'audio'    => __( 'Âm thanh', 'isha-media-manage' ),
			'document' => __( 'Tài liệu', 'isha-media-manage' ),
			'archive'  => __( 'File nén', 'isha-media-manage' ),
			'other'    => __( 'Khác', 'isha-media-manage' ),
		);
		$ratios = array();
		foreach ( array_keys( self::ratios() ) as $key ) {
			$ratios[ $key ] = $key;
		}
		$ratios['other'] = __( 'Tỉ lệ khác', 'isha-media-manage' );

		$fields = array(
			// Nhóm Tệp.
			'type'        => array(
				'group'   => 'file',
				'label'   => __( 'Loại file', 'isha-media-manage' ),
				'type'    => 'enum',
				'cmps'    => $enum,
				'options' => $types,
			),
			'ext'         => array(
				'group' => 'file',
				'label' => __( 'Đuôi file', 'isha-media-manage' ),
				'type'  => 'list',
				'cmps'  => $enum,
				'hint'  => __( 'vd: jpg, png, webp', 'isha-media-manage' ),
			),
			'size'        => array(
				'group' => 'file',
				'label' => __( 'Dung lượng', 'isha-media-manage' ),
				'type'  => 'size',
				'cmps'  => $num,
			),
			'duplicate'   => array(
				'group' => 'file',
				'label' => __( 'Trùng lặp', 'isha-media-manage' ),
				'type'  => 'bool',
				'cmps'  => array( 'is' ),
				'yes'   => __( 'Có file trùng (chưa xử lý)', 'isha-media-manage' ),
				'no'    => __( 'Không trùng', 'isha-media-manage' ),
			),
			'date'        => array(
				'group' => 'file',
				'label' => __( 'Ngày tải lên', 'isha-media-manage' ),
				'type'  => 'date',
				'cmps'  => array( 'within', 'after', 'before', 'between' ),
			),
			// Nhóm Hình ảnh.
			'width'       => array(
				'group' => 'image',
				'label' => __( 'Chiều rộng', 'isha-media-manage' ),
				'type'  => 'number',
				'cmps'  => $num,
				'unit'  => 'px',
			),
			'height'      => array(
				'group' => 'image',
				'label' => __( 'Chiều cao', 'isha-media-manage' ),
				'type'  => 'number',
				'cmps'  => $num,
				'unit'  => 'px',
			),
			'long_edge'   => array(
				'group' => 'image',
				'label' => __( 'Cạnh dài', 'isha-media-manage' ),
				'type'  => 'number',
				'cmps'  => $num,
				'unit'  => 'px',
			),
			'short_edge'  => array(
				'group' => 'image',
				'label' => __( 'Cạnh ngắn', 'isha-media-manage' ),
				'type'  => 'number',
				'cmps'  => $num,
				'unit'  => 'px',
			),
			'ratio'       => array(
				'group'   => 'image',
				'label'   => __( 'Tỉ lệ khung', 'isha-media-manage' ),
				'type'    => 'enum',
				'cmps'    => $enum,
				'options' => $ratios,
			),
			'orientation' => array(
				'group'   => 'image',
				'label'   => __( 'Hướng', 'isha-media-manage' ),
				'type'    => 'enum',
				'cmps'    => $enum,
				'options' => array(
					'landscape' => __( 'Ngang', 'isha-media-manage' ),
					'portrait'  => __( 'Dọc', 'isha-media-manage' ),
					'square'    => __( 'Vuông', 'isha-media-manage' ),
				),
			),
			'resolution'  => array(
				'group'   => 'image',
				'label'   => __( 'Độ phân giải', 'isha-media-manage' ),
				'type'    => 'enum',
				'cmps'    => $enum,
				'options' => array(
					/* translators: %s: số px */
					'low'    => sprintf( __( 'Thấp (cạnh dài dưới %s px)', 'isha-media-manage' ), number_format_i18n( $res['low'] ) ),
					/* translators: 1: số px, 2: số px */
					'medium' => sprintf( __( 'Vừa (%1$s–%2$s px)', 'isha-media-manage' ), number_format_i18n( $res['low'] ), number_format_i18n( $res['high'] - 1 ) ),
					/* translators: %s: số px */
					'high'   => sprintf( __( 'Cao (từ %s px)', 'isha-media-manage' ), number_format_i18n( $res['high'] ) ),
				),
			),
			'alpha'       => array(
				'group'   => 'image',
				'label'   => __( 'Độ trong suốt', 'isha-media-manage' ),
				'type'    => 'enum',
				'cmps'    => $enum,
				'options' => array(
					'transparent' => __( 'Có vùng trong suốt', 'isha-media-manage' ),
					'channel'     => __( 'Có kênh alpha nhưng đặc', 'isha-media-manage' ),
					'opaque'      => __( 'Không trong suốt', 'isha-media-manage' ),
				),
			),
			'color'       => array(
				'group'   => 'image',
				'label'   => __( 'Màu chủ đạo', 'isha-media-manage' ),
				'type'    => 'enum',
				'cmps'    => $enum,
				'options' => array(
					'trang'      => __( 'Trắng', 'isha-media-manage' ),
					'be'         => __( 'Be, kem', 'isha-media-manage' ),
					'nau'        => __( 'Nâu', 'isha-media-manage' ),
					'xam'        => __( 'Xám', 'isha-media-manage' ),
					'den'        => __( 'Đen', 'isha-media-manage' ),
					'do'         => __( 'Đỏ', 'isha-media-manage' ),
					'cam'        => __( 'Cam', 'isha-media-manage' ),
					'vang'       => __( 'Vàng', 'isha-media-manage' ),
					'xanh-la'    => __( 'Xanh lá', 'isha-media-manage' ),
					'xanh-duong' => __( 'Xanh dương', 'isha-media-manage' ),
					'tim'        => __( 'Tím', 'isha-media-manage' ),
					'hong'       => __( 'Hồng', 'isha-media-manage' ),
				),
			),
			// Nhóm Mô tả.
			'has_alt'     => array(
				'group' => 'describe',
				'label' => __( 'Alt Text', 'isha-media-manage' ),
				'type'  => 'bool',
				'cmps'  => array( 'is' ),
				'yes'   => __( 'Đã viết', 'isha-media-manage' ),
				'no'    => __( 'Thiếu (trống hoặc vẫn là tên file)', 'isha-media-manage' ),
			),
			'has_alt_en'  => array(
				'group' => 'describe',
				'label' => __( 'Alt bản EN', 'isha-media-manage' ),
				'type'  => 'bool',
				'cmps'  => array( 'is' ),
				'yes'   => __( 'Đã dịch trong TranslatePress', 'isha-media-manage' ),
				'no'    => __( 'Chưa dịch', 'isha-media-manage' ),
			),
			'has_en'      => array(
				'group' => 'describe',
				'label' => __( 'Ảnh bản EN', 'isha-media-manage' ),
				'type'  => 'bool',
				'cmps'  => array( 'is' ),
				'yes'   => __( 'Đã ghép bản EN', 'isha-media-manage' ),
				'no'    => __( 'Chưa có bản EN', 'isha-media-manage' ),
			),
			'has_caption' => array(
				'group' => 'describe',
				'label' => __( 'Chú thích', 'isha-media-manage' ),
				'type'  => 'bool',
				'cmps'  => array( 'is' ),
				'yes'   => __( 'Có', 'isha-media-manage' ),
				'no'    => __( 'Chưa có', 'isha-media-manage' ),
			),
			'attached'    => array(
				'group' => 'describe',
				'label' => __( 'Gắn với bài', 'isha-media-manage' ),
				'type'  => 'bool',
				'cmps'  => array( 'is' ),
				'yes'   => __( 'Đã gắn (Attached)', 'isha-media-manage' ),
				'no'    => __( 'Chưa gắn (Unattached)', 'isha-media-manage' ),
			),
			'text'        => array(
				'group' => 'describe',
				'label' => __( 'Tiêu đề, Alt, mô tả', 'isha-media-manage' ),
				'type'  => 'text',
				'cmps'  => array( 'contains', 'not_contains' ),
			),
			// Nhóm Sử dụng.
			'used'        => array(
				'group' => 'usage',
				'label' => __( 'Tình trạng sử dụng', 'isha-media-manage' ),
				'type'  => 'bool',
				'cmps'  => array( 'is' ),
				'yes'   => __( 'Đang được dùng', 'isha-media-manage' ),
				'no'    => __( 'Không tìm thấy tham chiếu', 'isha-media-manage' ),
			),
			'author'      => array(
				'group'   => 'usage',
				'label'   => __( 'Người tải lên', 'isha-media-manage' ),
				'type'    => 'enum',
				'cmps'    => $enum,
				'options' => self::authors(),
			),
		);

		if ( ! ISHA_IMM_Translate::active() ) {
			unset( $fields['has_alt_en'] );
		}
		if ( ! ISHA_IMM_Lang::enabled() ) {
			unset( $fields['has_en'] );
		}

		/**
		 * Danh sách trường của bộ lọc nâng cao. Trường thêm vào phải được xử lý ở bộ lọc isha_imm_filter_leaf_sql.
		 *
		 * @param array $fields Trường.
		 */
		return (array) apply_filters( 'isha_imm_filter_fields', $fields );
	}

	/**
	 * Nhãn của bốn nhóm trường.
	 *
	 * @return array<string,string>
	 */
	public static function groups() {
		return array(
			'file'     => __( 'Tệp', 'isha-media-manage' ),
			'image'    => __( 'Hình ảnh', 'isha-media-manage' ),
			'describe' => __( 'Mô tả', 'isha-media-manage' ),
			'usage'    => __( 'Sử dụng', 'isha-media-manage' ),
		);
	}

	/**
	 * Tài khoản đã tải file lên (ID => tên hiển thị).
	 *
	 * @return array<string,string>
	 */
	private static function authors() {
		static $out = null;
		if ( null !== $out ) {
			return $out;
		}
		global $wpdb;
		$index = ISHA_IMM_Installer::table( 'index' );
		$ids   = array_map( 'intval', (array) $wpdb->get_col( "SELECT DISTINCT author_id FROM {$index} WHERE author_id > 0 LIMIT 200" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out   = array();
		foreach ( $ids as $id ) {
			$user = get_userdata( $id );
			$out[ (string) $id ] = $user ? (string) $user->display_name : sprintf( '#%d', $id );
		}
		asort( $out );
		return $out;
	}

	/* --- Kiểm tra --------------------------------------------------------------- */

	/**
	 * Giải mã và kiểm tra cây từ chuỗi JSON (tham số `filter` của REST).
	 *
	 * @param string $json Chuỗi JSON.
	 * @return array|null|WP_Error Cây đã chuẩn hoá, null nếu trống.
	 */
	public static function from_json( $json ) {
		$json = (string) $json;
		if ( '' === trim( $json ) ) {
			return null;
		}
		if ( strlen( $json ) > self::MAX_JSON ) {
			return self::error( __( 'Bộ lọc quá dài.', 'isha-media-manage' ) );
		}
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) ) {
			return self::error( __( 'Bộ lọc không đọc được.', 'isha-media-manage' ) );
		}
		return self::sanitize( $data );
	}

	/**
	 * Kiểm tra và chuẩn hoá một cây.
	 *
	 * @param array $tree Cây thô.
	 * @return array|null|WP_Error Cây sạch, null nếu không có điều kiện nào.
	 */
	public static function sanitize( array $tree ) {
		$count  = 0;
		$fields = self::fields();
		$clean  = self::sanitize_node( $tree, 1, $count, $fields );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		if ( $count > self::MAX_CONDITIONS ) {
			/* translators: %d: số điều kiện tối đa */
			return self::error( sprintf( __( 'Tối đa %d điều kiện.', 'isha-media-manage' ), self::MAX_CONDITIONS ) );
		}
		return $count ? $clean : null;
	}

	/**
	 * @param array $node   Nút.
	 * @param int   $depth  Độ sâu (gốc = 1).
	 * @param int   $count  Số điều kiện đã gặp.
	 * @param array $fields Danh sách trắng.
	 * @return array|WP_Error
	 */
	private static function sanitize_node( array $node, $depth, &$count, array $fields ) {
		if ( isset( $node['items'] ) ) {
			if ( $depth > self::MAX_DEPTH ) {
				/* translators: %d: số cấp */
				return self::error( sprintf( __( 'Nhóm lồng tối đa %d cấp.', 'isha-media-manage' ), self::MAX_DEPTH ) );
			}
			$items = array();
			foreach ( array_slice( (array) $node['items'], 0, self::MAX_CONDITIONS + 1 ) as $child ) {
				if ( ! is_array( $child ) ) {
					return self::error( __( 'Bộ lọc không hợp lệ.', 'isha-media-manage' ) );
				}
				$clean = self::sanitize_node( $child, $depth + 1, $count, $fields );
				if ( is_wp_error( $clean ) ) {
					return $clean;
				}
				if ( null !== $clean ) {
					$items[] = $clean;
				}
			}
			if ( ! $items ) {
				return null;
			}
			return array(
				'op'    => isset( $node['op'] ) && 'or' === $node['op'] ? 'or' : 'and',
				'not'   => ! empty( $node['not'] ),
				'items' => $items,
			);
		}

		$field = isset( $node['field'] ) ? (string) $node['field'] : '';
		$cmp   = isset( $node['cmp'] ) ? (string) $node['cmp'] : '';
		if ( ! isset( $fields[ $field ] ) ) {
			return self::error( __( 'Bộ lọc dùng một trường không còn hỗ trợ.', 'isha-media-manage' ) );
		}
		$def = $fields[ $field ];
		if ( ! in_array( $cmp, $def['cmps'], true ) ) {
			return self::error( __( 'Bộ lọc dùng một phép so sánh không hợp lệ.', 'isha-media-manage' ) );
		}
		$value = self::sanitize_value( $def, $cmp, isset( $node['value'] ) ? $node['value'] : null );
		if ( null === $value ) {
			/* translators: %s: tên trường */
			return self::error( sprintf( __( 'Giá trị của "%s" chưa hợp lệ.', 'isha-media-manage' ), $def['label'] ) );
		}
		++$count;
		return array(
			'field' => $field,
			'cmp'   => $cmp,
			'value' => $value,
		);
	}

	/**
	 * Làm sạch giá trị theo kiểu trường. Trả null nếu không hợp lệ.
	 *
	 * @param array  $def   Định nghĩa trường.
	 * @param string $cmp   Toán tử.
	 * @param mixed  $value Giá trị thô.
	 * @return mixed|null
	 */
	private static function sanitize_value( array $def, $cmp, $value ) {
		switch ( $def['type'] ) {
			case 'enum':
				$value = is_scalar( $value ) ? (string) $value : '';
				return isset( $def['options'][ $value ] ) ? $value : null;

			case 'list':
				$parts = array_filter( array_map( 'sanitize_key', preg_split( '/[\s,;.]+/', is_scalar( $value ) ? (string) $value : '' ) ) );
				$parts = array_slice( array_values( array_unique( $parts ) ), 0, 20 );
				return $parts ? implode( ',', $parts ) : null;

			case 'bool':
				if ( is_bool( $value ) ) {
					return $value;
				}
				if ( in_array( $value, array( 1, '1', 'true', 'yes' ), true ) ) {
					return true;
				}
				if ( in_array( $value, array( 0, '0', 'false', 'no' ), true ) ) {
					return false;
				}
				return null;

			case 'text':
				$text = is_scalar( $value ) ? ISHA_IMM_Indexer::normalize( (string) $value ) : '';
				return '' !== $text ? mb_substr( $text, 0, 100 ) : null;

			case 'number':
			case 'size':
				if ( 'between' === $cmp ) {
					if ( ! is_array( $value ) || 2 !== count( $value ) ) {
						return null;
					}
					$a = self::number( reset( $value ) );
					$b = self::number( end( $value ) );
					if ( null === $a || null === $b ) {
						return null;
					}
					return array( min( $a, $b ), max( $a, $b ) );
				}
				return self::number( $value );

			case 'date':
				if ( 'within' === $cmp ) {
					$days = is_numeric( $value ) ? (int) $value : 0;
					return ( $days >= 1 && $days <= 3650 ) ? $days : null;
				}
				if ( 'between' === $cmp ) {
					if ( ! is_array( $value ) || 2 !== count( $value ) ) {
						return null;
					}
					$a = self::date( reset( $value ) );
					$b = self::date( end( $value ) );
					if ( null === $a || null === $b ) {
						return null;
					}
					return $a <= $b ? array( $a, $b ) : array( $b, $a );
				}
				return self::date( $value );
		}
		return null;
	}

	/**
	 * @param mixed $value Giá trị.
	 * @return int|null Số nguyên không âm.
	 */
	private static function number( $value ) {
		if ( ! is_numeric( $value ) ) {
			return null;
		}
		$n = (float) $value;
		return ( $n >= 0 && $n <= 1e12 ) ? (int) round( $n ) : null;
	}

	/**
	 * @param mixed $value Giá trị.
	 * @return string|null YYYY-MM-DD.
	 */
	private static function date( $value ) {
		$value = is_scalar( $value ) ? (string) $value : '';
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return null;
		}
		return $value;
	}

	/**
	 * @param string $message Thông báo.
	 * @return WP_Error
	 */
	private static function error( $message ) {
		return new WP_Error( 'isha_imm_bad_filter', $message, array( 'status' => 400 ) );
	}

	/* --- Biên dịch --------------------------------------------------------------- */

	/**
	 * Biên dịch cây (đã sanitize) thành biểu thức SQL trên bảng chỉ mục.
	 *
	 * @param array $node Nút.
	 * @return string
	 */
	public static function to_sql( array $node ) {
		if ( isset( $node['items'] ) ) {
			$parts = array();
			foreach ( $node['items'] as $child ) {
				$parts[] = self::to_sql( $child );
			}
			$sql = '(' . implode( 'or' === $node['op'] ? ' OR ' : ' AND ', $parts ) . ')';
			return ! empty( $node['not'] ) ? "(NOT {$sql})" : $sql;
		}

		$negate = in_array( $node['cmp'], array( 'is_not', 'not_contains' ), true );
		$sql    = self::leaf( $node['field'], $node['cmp'], $node['value'] );
		return $negate ? "(NOT {$sql})" : $sql;
	}

	/**
	 * Một điều kiện ở dạng khẳng định, luôn TRUE/FALSE (cột NULL thì FALSE).
	 *
	 * @param string $field Trường.
	 * @param string $cmp   Toán tử.
	 * @param mixed  $value Giá trị đã làm sạch.
	 * @return string
	 */
	private static function leaf( $field, $cmp, $value ) {
		global $wpdb;
		$numeric = array(
			'size'       => 'filesize',
			'width'      => 'width',
			'height'     => 'height',
			'long_edge'  => 'long_edge',
			'short_edge' => 'short_edge',
		);

		if ( isset( $numeric[ $field ] ) ) {
			return self::compare( $numeric[ $field ], $cmp, $value, '%d' );
		}

		switch ( $field ) {
			case 'type':
				return $wpdb->prepare( '(mime_group = %s)', $value );

			case 'ext':
				$exts = explode( ',', $value );
				return $wpdb->prepare( '(ext IN (' . implode( ',', array_fill( 0, count( $exts ), '%s' ) ) . '))', $exts ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

			case 'date':
				if ( 'within' === $cmp ) {
					$from = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - (int) $value * DAY_IN_SECONDS ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
					return $wpdb->prepare( '(uploaded_at >= %s)', $from );
				}
				if ( 'after' === $cmp ) {
					return $wpdb->prepare( '(uploaded_at >= %s)', $value . ' 00:00:00' );
				}
				if ( 'before' === $cmp ) {
					return $wpdb->prepare( '(uploaded_at < %s)', $value . ' 00:00:00' );
				}
				return $wpdb->prepare( '(uploaded_at >= %s AND uploaded_at <= %s)', $value[0] . ' 00:00:00', $value[1] . ' 23:59:59' );

			case 'ratio':
				if ( 'other' === $value ) {
					$known = array();
					foreach ( self::ratios() as $r ) {
						$known[] = self::ratio_sql( $r );
					}
					return '(ratio IS NOT NULL AND NOT (' . implode( ' OR ', $known ) . '))';
				}
				$ratios = self::ratios();
				return '(ratio IS NOT NULL AND ' . self::ratio_sql( $ratios[ $value ] ) . ')';

			case 'orientation':
				return $wpdb->prepare( '(orientation IS NOT NULL AND orientation = %s)', $value );

			case 'resolution':
				$res = self::resolution_thresholds();
				if ( 'low' === $value ) {
					return $wpdb->prepare( '(long_edge IS NOT NULL AND long_edge < %d)', $res['low'] );
				}
				if ( 'medium' === $value ) {
					return $wpdb->prepare( '(long_edge IS NOT NULL AND long_edge >= %d AND long_edge < %d)', $res['low'], $res['high'] );
				}
				return $wpdb->prepare( '(long_edge IS NOT NULL AND long_edge >= %d)', $res['high'] );

			case 'alpha':
				$map = array(
					'opaque'      => ISHA_IMM_Image_Probe::ALPHA_NONE,
					'channel'     => ISHA_IMM_Image_Probe::ALPHA_CHANNEL,
					'transparent' => ISHA_IMM_Image_Probe::ALPHA_TRANSPARENT,
				);
				return $wpdb->prepare( '(alpha IS NOT NULL AND alpha = %d)', $map[ $value ] );

			case 'color':
				return $wpdb->prepare( '(colors IS NOT NULL AND colors LIKE %s)', '%,' . $wpdb->esc_like( $value ) . ',%' );

			case 'has_alt':
				// Thiếu Alt = trống hoặc vẫn là tên file (alt_state < 2); chỉ ảnh mới có alt_state.
				return $value ? '(alt_state IS NOT NULL AND alt_state = 2)' : '(alt_state IS NOT NULL AND alt_state < 2)';

			case 'has_alt_en':
				return $value ? '(alt_en IS NOT NULL AND alt_en = 1)' : '(alt_en IS NOT NULL AND alt_en = 0)';

			case 'duplicate':
				$dupes  = ISHA_IMM_Installer::table( 'dupes' );
				$ignore = ISHA_IMM_Installer::table( 'dupe_ignore' );
				$set    = "SELECT d.a FROM {$dupes} d LEFT JOIN {$ignore} i ON i.a = d.a AND i.b = d.b WHERE i.a IS NULL UNION SELECT d.b FROM {$dupes} d LEFT JOIN {$ignore} i ON i.a = d.a AND i.b = d.b WHERE i.a IS NULL";
				return $value ? "(attachment_id IN ({$set}))" : "(attachment_id NOT IN ({$set}))";

			case 'has_en':
				// Chưa có bản EN: không tính chính các ảnh đang làm bản EN cho ảnh khác.
				$lang = ISHA_IMM_Installer::table( 'lang' );
				return $value
					? "(attachment_id IN (SELECT attachment_id FROM {$lang}))"
					: "(attachment_id NOT IN (SELECT attachment_id FROM {$lang}) AND attachment_id NOT IN (SELECT variant_id FROM {$lang}))";

			case 'has_caption':
				return $value ? '(has_caption = 1)' : '(has_caption = 0)';

			case 'attached':
				return $value ? '(parent_id > 0)' : '(parent_id = 0)';

			case 'used':
				return $value ? '(usage_count IS NOT NULL AND usage_count > 0)' : '(usage_count IS NOT NULL AND usage_count = 0)';

			case 'author':
				return $wpdb->prepare( '(author_id = %d)', (int) $value );

			case 'text':
				$parts = array();
				foreach ( array_slice( array_filter( explode( ' ', $value ) ), 0, ISHA_IMM_Query::MAX_TERMS ) as $term ) {
					$parts[] = $wpdb->prepare( 'search_text LIKE %s', '%' . $wpdb->esc_like( $term ) . '%' );
				}
				return $parts ? '(' . implode( ' AND ', $parts ) . ')' : '(1=1)';
		}

		/**
		 * SQL cho trường thêm bằng bộ lọc isha_imm_filter_fields. Phải trả biểu thức TRUE/FALSE đã prepare.
		 *
		 * @param string $sql   Mặc định "(1=0)".
		 * @param string $field Trường.
		 * @param string $cmp   Toán tử.
		 * @param mixed  $value Giá trị.
		 */
		return (string) apply_filters( 'isha_imm_filter_leaf_sql', '(1=0)', $field, $cmp, $value );
	}

	/**
	 * So sánh số trên một cột có thể NULL.
	 *
	 * @param string $col    Tên cột (từ danh sách cố định).
	 * @param string $cmp    gte | lte | gt | lt | between.
	 * @param mixed  $value  Số hoặc [từ, tới].
	 * @param string $format Định dạng prepare.
	 * @return string
	 */
	private static function compare( $col, $cmp, $value, $format ) {
		global $wpdb;
		$ops = array(
			'gte' => '>=',
			'lte' => '<=',
			'gt'  => '>',
			'lt'  => '<',
		);
		if ( 'between' === $cmp ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $col, $format cố định.
			return $wpdb->prepare( "({$col} IS NOT NULL AND {$col} BETWEEN {$format} AND {$format})", $value[0], $value[1] );
		}
		$op = $ops[ $cmp ];
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $col, $op, $format cố định.
		return $wpdb->prepare( "({$col} IS NOT NULL AND {$col} {$op} {$format})", $value );
	}

	/**
	 * Điều kiện "tỉ lệ ≈ r" với sai số ±2%.
	 *
	 * @param float $r Tỉ lệ.
	 * @return string
	 */
	private static function ratio_sql( $r ) {
		return sprintf( 'ABS(ratio - %.6F) <= %.6F', $r, $r * 0.02 );
	}

	/* --- Bộ lọc có sẵn ----------------------------------------------------------- */

	/**
	 * Bộ lọc có sẵn (khoá "p:…"). Các bộ "Không tìm thấy tham chiếu" và "Chưa phân loại" đã có sẵn ở cột trái nên không
	 * lặp lại; "Thiếu ảnh EN" chỉ có khi bật ảnh theo ngôn ngữ; "File trùng lặp" thêm ở giai đoạn 6.
	 *
	 * @return array<int,array>
	 */
	public static function presets() {
		$list = array(
			array(
				'id'   => 'p:missing_alt',
				'name' => __( 'Ảnh thiếu Alt Text', 'isha-media-manage' ),
				'tree' => array(
					'op'    => 'and',
					'not'   => false,
					'items' => array(
						array(
							'field' => 'type',
							'cmp'   => 'is',
							'value' => 'image',
						),
						array(
							'field' => 'has_alt',
							'cmp'   => 'is',
							'value' => false,
						),
					),
				),
			),
			array(
				'id'   => 'p:missing_alt_en',
				'name' => __( 'Thiếu Alt bản EN', 'isha-media-manage' ),
				'tree' => array(
					'op'    => 'and',
					'not'   => false,
					'items' => array(
						array(
							'field' => 'has_alt',
							'cmp'   => 'is',
							'value' => true,
						),
						array(
							'field' => 'has_alt_en',
							'cmp'   => 'is',
							'value' => false,
						),
					),
				),
			),
			array(
				'id'   => 'p:heavy',
				'name' => __( 'Ảnh nặng hơn 500 KB', 'isha-media-manage' ),
				'tree' => array(
					'op'    => 'and',
					'not'   => false,
					'items' => array(
						array(
							'field' => 'type',
							'cmp'   => 'is',
							'value' => 'image',
						),
						array(
							'field' => 'size',
							'cmp'   => 'gt',
							'value' => 512000,
						),
					),
				),
			),
		);
		if ( ISHA_IMM_Lang::enabled() ) {
			$list[] = array(
				'id'   => 'p:missing_en',
				'name' => __( 'Thiếu ảnh EN', 'isha-media-manage' ),
				'tree' => array(
					'op'    => 'and',
					'not'   => false,
					'items' => array(
						array(
							'field' => 'type',
							'cmp'   => 'is',
							'value' => 'image',
						),
						array(
							'field' => 'used',
							'cmp'   => 'is',
							'value' => true,
						),
						array(
							'field' => 'has_en',
							'cmp'   => 'is',
							'value' => false,
						),
					),
				),
			);
		}
		if ( ! ISHA_IMM_Translate::active() ) {
			$list = array_values(
				array_filter(
					$list,
					static function ( $p ) {
						return 'p:missing_alt_en' !== $p['id'];
					}
				)
			);
		}
		foreach ( $list as &$preset ) {
			$preset['scope']    = '';
			$preset['preset']   = true;
			$preset['shared']   = true;
			$preset['can_edit'] = false;
		}
		return $list;
	}
}
