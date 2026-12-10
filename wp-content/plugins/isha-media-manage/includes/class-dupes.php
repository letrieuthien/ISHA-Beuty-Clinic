<?php
/**
 * Phát hiện file trùng (bảng isha_imm_dupes) và kiểm tra trùng lúc upload.
 *
 * Hai tầng, đều chạy bằng PHP/SQL trên hosting:
 * - Giống hệt: cùng SHA-256 của file đang phục vụ, hoặc của bản gốc trước khi WordPress thu nhỏ (-scaled).
 * - Giống về hình: pHash 64 bit cách nhau ≤ MAX_DISTANCE bit. Để không phải so mọi cặp, hash được chia 8 băng 8 bit
 *   (cột b0–b7 có chỉ mục): hai hash cách ≤ 7 bit chắc chắn trùng ít nhất một băng (nguyên lý chuồng bồ câu), nên SQL
 *   chỉ lấy ứng viên chung băng rồi lọc bằng BIT_COUNT. Sau đó lọc thêm theo chữ ký màu (ISHA_IMM_Image_Probe::same_colors):
 *   pHash chỉ nhìn hình dạng trên ảnh xám nên hai thiết kế chỉ khác màu chữ/màu nền vẫn ra hash gần nhau.
 * Cặp được tính lại mỗi khi một file được lập chỉ mục (upload, thay file, khôi phục), nên lần lập chỉ mục lại toàn bộ
 * cũng chính là lần quét trùng toàn bộ. File trong thùng rác không tham gia.
 *
 * Không có thao tác xoá tự động: người dùng chọn file giữ lại rồi gộp (ISHA_IMM_Merge), hoặc đánh dấu "Không phải trùng".
 *
 * @package ISHA_Media_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_IMM_Dupes {

	const MAX_DISTANCE = 7;

	/**
	 * Tính lại các cặp trùng của một file.
	 *
	 * @param int $id ID attachment.
	 */
	public static function refresh( $id ) {
		global $wpdb;
		$id    = (int) $id;
		$index = ISHA_IMM_Installer::table( 'index' );
		$table = ISHA_IMM_Installer::table( 'dupes' );
		self::forget( $id );

		$row = $wpdb->get_row( $wpdb->prepare( "SELECT sha256, sha256_orig, phash, csig, b0, b1, b2, b3, b4, b5, b6, b7, trashed_at FROM {$index} WHERE attachment_id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $row || null !== $row->trashed_at ) {
			return;
		}

		$pairs = array();
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- tên bảng là hằng của plugin.
		if ( '' !== (string) $row->sha256 ) {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT attachment_id FROM {$index} WHERE attachment_id <> %d AND trashed_at IS NULL AND ( sha256 IN (%s, %s) OR sha256_orig IN (%s, %s) ) LIMIT 200", $id, $row->sha256, $row->sha256_orig, $row->sha256, $row->sha256_orig ) );
			foreach ( (array) $ids as $other ) {
				$pairs[ (int) $other ] = array( 'exact', 0 );
			}
		}
		if ( null !== $row->phash ) {
			$bands = array();
			$args  = array( (int) $row->phash, $id );
			for ( $k = 0; $k < 8; $k++ ) {
				$bands[] = "b{$k} = %d";
				$args[]  = (int) $row->{'b' . $k};
			}
			$args[] = self::MAX_DISTANCE;
			$rows   = (array) $wpdb->get_results( $wpdb->prepare( "SELECT attachment_id, csig, BIT_COUNT(phash ^ %d) AS d FROM {$index} WHERE attachment_id <> %d AND trashed_at IS NULL AND phash IS NOT NULL AND (" . implode( ' OR ', $bands ) . ') HAVING d <= %d LIMIT 200', $args ) );
			foreach ( $rows as $other ) {
				// Cùng hình dạng nhưng khác màu (màu chữ, màu nền, bản đảo màu) là hai thiết kế khác nhau, không phải trùng.
				if ( ! ISHA_IMM_Image_Probe::same_colors( (string) $row->csig, (string) $other->csig ) ) {
					continue;
				}
				if ( ! isset( $pairs[ (int) $other->attachment_id ] ) ) {
					$pairs[ (int) $other->attachment_id ] = array( 'visual', (int) $other->d );
				}
			}
		}
		// phpcs:enable

		if ( ! $pairs ) {
			return;
		}
		$values = array();
		foreach ( $pairs as $other => $info ) {
			$values[] = $wpdb->prepare( '(%d,%d,%s,%d)', min( $id, $other ), max( $id, $other ), $info[0], $info[1] );
		}
		$wpdb->query( "REPLACE INTO {$table} (a, b, kind, distance) VALUES " . implode( ',', $values ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Bỏ mọi cặp của một file.
	 *
	 * @param int $id ID.
	 */
	public static function forget( $id ) {
		global $wpdb;
		$table = ISHA_IMM_Installer::table( 'dupes' );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE a = %d OR b = %d", (int) $id, (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Các nhóm trùng (gom cặp bằng union-find), bỏ cặp đã đánh dấu "Không phải trùng".
	 *
	 * @return array<int,array{ids:int[],kind:string,distance:int}> Nhóm lớn trước.
	 */
	public static function groups() {
		global $wpdb;
		$table  = ISHA_IMM_Installer::table( 'dupes' );
		$ignore = ISHA_IMM_Installer::table( 'dupe_ignore' );
		$index  = ISHA_IMM_Installer::table( 'index' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = (array) $wpdb->get_results( "SELECT d.a, d.b, d.kind, d.distance FROM {$table} d JOIN {$index} ia ON ia.attachment_id = d.a AND ia.trashed_at IS NULL JOIN {$index} ib ON ib.attachment_id = d.b AND ib.trashed_at IS NULL LEFT JOIN {$ignore} i ON i.a = d.a AND i.b = d.b WHERE i.a IS NULL LIMIT 20000" );

		$parent = array();
		$find   = static function ( $x ) use ( &$parent ) {
			while ( $parent[ $x ] !== $x ) {
				$parent[ $x ] = $parent[ $parent[ $x ] ];
				$x            = $parent[ $x ];
			}
			return $x;
		};
		foreach ( $rows as $row ) {
			foreach ( array( (int) $row->a, (int) $row->b ) as $x ) {
				if ( ! isset( $parent[ $x ] ) ) {
					$parent[ $x ] = $x;
				}
			}
			$ra = $find( (int) $row->a );
			$rb = $find( (int) $row->b );
			if ( $ra !== $rb ) {
				$parent[ max( $ra, $rb ) ] = min( $ra, $rb );
			}
		}
		$groups = array();
		foreach ( array_keys( $parent ) as $x ) {
			$root                      = $find( $x );
			$groups[ $root ]['ids'][]  = $x;
			$groups[ $root ]['kind']   = 'exact';
			$groups[ $root ]['distance'] = 0;
		}
		foreach ( $rows as $row ) {
			$root = $find( (int) $row->a );
			if ( 'visual' === $row->kind ) {
				$groups[ $root ]['kind']     = 'visual';
				$groups[ $root ]['distance'] = max( $groups[ $root ]['distance'], (int) $row->distance );
			}
		}
		$groups = array_values( $groups );
		usort(
			$groups,
			static function ( $a, $b ) {
				return count( $b['ids'] ) - count( $a['ids'] ) ?: min( $a['ids'] ) - min( $b['ids'] );
			}
		);
		return $groups;
	}

	/**
	 * Số nhóm và số file thừa (để hiện ở cột trái).
	 *
	 * @return array{groups:int,files:int}
	 */
	public static function counts() {
		$groups = self::groups();
		$files  = 0;
		foreach ( $groups as $group ) {
			$files += count( $group['ids'] ) - 1;
		}
		return array(
			'groups' => count( $groups ),
			'files'  => $files,
		);
	}

	/**
	 * Một trang nhóm kèm thông tin từng file và gợi ý file nên giữ.
	 *
	 * @param int $page     Trang (từ 1).
	 * @param int $per_page Số nhóm mỗi trang.
	 * @return array{groups:array,total:int}
	 */
	public static function page( $page, $per_page = 20 ) {
		global $wpdb;
		$all   = self::groups();
		$slice = array_slice( $all, max( 0, ( (int) $page - 1 ) * $per_page ), $per_page );
		$ids   = array();
		foreach ( $slice as $group ) {
			$ids = array_merge( $ids, $group['ids'] );
		}
		$rows = array();
		if ( $ids ) {
			$index = ISHA_IMM_Installer::table( 'index' );
			$in    = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$index} WHERE attachment_id IN ({$in})", $ids ) ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$rows[ (int) $row->attachment_id ] = $row;
			}
			_prime_post_caches( $ids, false, true );
		}

		$out = array();
		foreach ( $slice as $group ) {
			$items = array();
			foreach ( $group['ids'] as $id ) {
				if ( ! isset( $rows[ $id ] ) ) {
					continue;
				}
				$row     = $rows[ $id ];
				$src     = 'image' === $row->mime_group ? wp_get_attachment_image_src( $id, 'medium' ) : false;
				$large   = 'image' === $row->mime_group ? wp_get_attachment_image_src( $id, 'large' ) : false;
				$items[] = array(
					'id'        => $id,
					'title'     => (string) $row->title,
					'filename'  => (string) $row->filename,
					'ext'       => (string) $row->ext,
					'size'      => null !== $row->filesize ? (int) $row->filesize : null,
					'width'     => null !== $row->width ? (int) $row->width : null,
					'height'    => null !== $row->height ? (int) $row->height : null,
					'date'      => mysql_to_rfc3339( (string) $row->uploaded_at ),
					'usage'     => null !== $row->usage_count ? (int) $row->usage_count : null,
					'alt_state' => null !== $row->alt_state ? (int) $row->alt_state : null,
					'thumb'     => $src ? (string) $src[0] : (string) wp_mime_type_icon( $id ),
					'large'     => $large ? (string) $large[0] : '',
					'can_edit'  => current_user_can( 'edit_post', $id ),
					'_score'    => self::keep_score( $row ),
				);
			}
			if ( count( $items ) < 2 ) {
				continue;
			}
			usort(
				$items,
				static function ( $a, $b ) {
					return $b['_score'] <=> $a['_score'];
				}
			);
			foreach ( $items as $i => &$item ) {
				$item['suggested'] = 0 === $i;
				unset( $item['_score'] );
			}
			unset( $item );
			$out[] = array(
				'kind'     => $group['kind'],
				'distance' => $group['distance'],
				'items'    => $items,
			);
		}
		return array(
			'groups' => $out,
			'total'  => count( $all ),
		);
	}

	/**
	 * Điểm gợi ý giữ lại: đang dùng nhiều nhất > độ phân giải cao nhất > có Alt > WebP > upload sớm nhất.
	 *
	 * @param object $row Dòng chỉ mục.
	 * @return array So sánh theo thứ tự phần tử.
	 */
	private static function keep_score( $row ) {
		return array(
			(int) $row->usage_count,
			(int) $row->long_edge,
			2 === (int) $row->alt_state ? 1 : 0,
			'webp' === $row->ext ? 1 : 0,
			-strtotime( (string) $row->uploaded_at ),
		);
	}

	/**
	 * Đánh dấu "Không phải trùng" cho mọi cặp trong một nhóm.
	 *
	 * @param int[] $ids File trong nhóm.
	 */
	public static function ignore( array $ids ) {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		sort( $ids );
		$table  = ISHA_IMM_Installer::table( 'dupe_ignore' );
		$now    = current_time( 'mysql' );
		$values = array();
		$count  = count( $ids );
		for ( $i = 0; $i < $count; $i++ ) {
			for ( $j = $i + 1; $j < $count; $j++ ) {
				$values[] = $wpdb->prepare( '(%d,%d,%d,%s)', $ids[ $i ], $ids[ $j ], get_current_user_id(), $now );
			}
		}
		foreach ( array_chunk( $values, 200 ) as $chunk ) {
			$wpdb->query( "REPLACE INTO {$table} (a, b, created_by, created_at) VALUES " . implode( ',', $chunk ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared
		}
	}

	/**
	 * Kiểm tra trước khi upload: file có trùng nội dung (SHA-256) hoặc trùng tên với file đã có không.
	 *
	 * @param array $files [{ hash, name }].
	 * @return array<int,array{exact:array|null,name:array|null}> Theo đúng thứ tự gửi lên.
	 */
	public static function check( array $files ) {
		global $wpdb;
		$index = ISHA_IMM_Installer::table( 'index' );
		$out   = array();
		foreach ( array_slice( $files, 0, 100 ) as $file ) {
			$hash  = isset( $file['hash'] ) && preg_match( '/^[a-f0-9]{64}$/', (string) $file['hash'] ) ? (string) $file['hash'] : '';
			$name  = isset( $file['name'] ) ? ISHA_IMM_Upload::normalize_filename( (string) $file['name'] ) : '';
			$entry = array(
				'exact' => null,
				'name'  => null,
			);
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( '' !== $hash ) {
				$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT attachment_id FROM {$index} WHERE trashed_at IS NULL AND ( sha256 = %s OR sha256_orig = %s ) ORDER BY attachment_id ASC LIMIT 1", $hash, $hash ) );
				if ( $id ) {
					$entry['exact'] = self::brief( $id );
				}
			}
			if ( '' !== $name && ! $entry['exact'] ) {
				$stem = pathinfo( $name, PATHINFO_FILENAME );
				$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
				$exts = in_array( $ext, array( 'jpg', 'jpeg', 'jpe' ), true ) ? array( 'jpg', 'jpeg', 'jpe' ) : array( $ext );
				$in   = implode( ',', array_fill( 0, count( $exts ), '%s' ) );
				$id   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT attachment_id FROM {$index} WHERE trashed_at IS NULL AND ext IN ({$in}) AND ( filename LIKE %s OR filename LIKE %s ) ORDER BY attachment_id DESC LIMIT 1", array_merge( $exts, array( $wpdb->esc_like( $stem ) . '.%', $wpdb->esc_like( $stem ) . '-scaled.%' ) ) ) );
				if ( $id ) {
					$entry['name'] = self::brief( $id );
				}
			}
			// phpcs:enable
			$out[] = $entry;
		}
		return $out;
	}

	/**
	 * Tóm tắt một file cho hộp thoại.
	 *
	 * @param int $id ID.
	 * @return array
	 */
	private static function brief( $id ) {
		$src = wp_get_attachment_image_src( $id, 'medium' );
		return array(
			'id'       => (int) $id,
			'title'    => get_the_title( $id ),
			'filename' => wp_basename( (string) get_attached_file( $id, true ) ),
			'thumb'    => $src ? (string) $src[0] : (string) wp_mime_type_icon( $id ),
			'can_edit' => current_user_can( 'edit_post', $id ),
		);
	}
}
