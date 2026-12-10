<?php
/**
 * Từ vựng của thư viện (bảng isha_imm_terms): mọi từ đã bỏ dấu trong cột search_text kèm số lần xuất hiện.
 *
 * Dùng cho:
 * - Gợi ý khi gõ: từ có cùng tiền tố, từ phổ biến trước.
 * - Tìm chịu lỗi gõ: từ trong truy vấn không khớp từ nào (kể cả theo tiền tố) thì tìm các từ gần đúng
 *   (khoảng cách Levenshtein 1 với từ ≤ 5 ký tự, 2 với từ dài hơn) và mở rộng truy vấn bằng OR.
 *   FULLTEXT của InnoDB bỏ qua từ dưới 3 ký tự nên không dùng; LIKE trên bảng hẹp đủ nhanh với vài chục nghìn file.
 *
 * Cập nhật: cộng dồn khi một file được lập chỉ mục; dựng lại toàn bộ bằng việc nền `vocab` (sau khi lập chỉ mục lại
 * và hằng đêm) để số đếm luôn đúng.
 *
 * @package ISHA_Media_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_IMM_Vocab {

	/**
	 * Số dòng chỉ mục mỗi lô khi dựng lại.
	 */
	const BATCH = 400;

	/**
	 * Option giữ số lượt dựng hiện tại.
	 */
	const GEN_OPTION = 'isha_imm_vocab_gen';

	/**
	 * Kết quả mở rộng trong request (từ => các biến thể).
	 *
	 * @var array<string,string[]>
	 */
	private static $expanded = array();

	public static function init() {
		add_filter( 'isha_imm_job_handlers', array( __CLASS__, 'register_job' ) );
		add_action( ISHA_IMM_Jobs::DAILY_HOOK, array( __CLASS__, 'daily' ) );
	}

	/**
	 * @param array $handlers Kiểu việc => callable.
	 * @return array
	 */
	public static function register_job( $handlers ) {
		$handlers['vocab'] = array( __CLASS__, 'job_rebuild' );
		return $handlers;
	}

	public static function daily() {
		ISHA_IMM_Jobs::enqueue( 'vocab' );
	}

	/**
	 * Tách chuỗi đã chuẩn hoá thành từ dùng cho từ vựng (2–40 ký tự, bỏ số dài như mã ngày giờ).
	 *
	 * @param string $text Chuỗi đã qua ISHA_IMM_Indexer::normalize().
	 * @return array<string,int> Từ => số lần.
	 */
	public static function tokens( $text ) {
		$out = array();
		foreach ( explode( ' ', (string) $text ) as $word ) {
			$len = strlen( $word );
			if ( $len < 2 || $len > 40 || ( ctype_digit( $word ) && $len > 4 ) ) {
				continue;
			}
			$out[ $word ] = isset( $out[ $word ] ) ? $out[ $word ] + 1 : 1;
		}
		return $out;
	}

	/**
	 * Cộng dồn từ của một file vừa lập chỉ mục (chỉ phần tăng thêm so với nội dung cũ).
	 *
	 * @param string $text search_text mới.
	 * @param string $old  search_text trước đó ('' nếu file mới).
	 */
	public static function add( $text, $old = '' ) {
		$counts = self::tokens( $text );
		foreach ( self::tokens( $old ) as $term => $n ) {
			if ( isset( $counts[ $term ] ) ) {
				$counts[ $term ] -= $n;
				if ( $counts[ $term ] <= 0 ) {
					unset( $counts[ $term ] );
				}
			}
		}
		self::upsert( $counts, (int) get_option( self::GEN_OPTION, 0 ) );
	}

	/**
	 * Ghi nhiều từ một lần (INSERT … ON DUPLICATE KEY UPDATE). Từ của lượt cũ được đặt lại số đếm.
	 *
	 * @param array<string,int> $counts Từ => số lần.
	 * @param int               $gen    Lượt dựng.
	 */
	private static function upsert( array $counts, $gen ) {
		if ( ! $counts ) {
			return;
		}
		global $wpdb;
		$table = ISHA_IMM_Installer::table( 'terms' );
		foreach ( array_chunk( $counts, 200, true ) as $chunk ) {
			$values = array();
			foreach ( $chunk as $term => $count ) {
				$values[] = $wpdb->prepare( '(%s,%d,%d,%d)', (string) $term, (int) $count, strlen( (string) $term ), (int) $gen );
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- từng bộ giá trị đã prepare.
			$wpdb->query( "INSERT INTO {$table} (term, freq, len, gen) VALUES " . implode( ',', $values ) . ' ON DUPLICATE KEY UPDATE freq = IF(gen = VALUES(gen), freq + VALUES(freq), VALUES(freq)), gen = VALUES(gen)' );
		}
	}

	/**
	 * Một bước của việc `vocab`: dựng lại từ vựng theo lô.
	 *
	 * @param object $job Dòng job.
	 * @return array
	 */
	public static function job_rebuild( $job ) {
		global $wpdb;
		$payload = ISHA_IMM_Jobs::payload( $job );
		$gen     = isset( $payload['gen'] ) ? (int) $payload['gen'] : 0;
		if ( ! $gen ) {
			$gen = (int) get_option( self::GEN_OPTION, 0 ) + 1;
			update_option( self::GEN_OPTION, $gen, false );
		}

		$index  = ISHA_IMM_Installer::table( 'index' );
		$cursor = (int) $job->cursor_id;
		$rows   = (array) $wpdb->get_results( $wpdb->prepare( "SELECT attachment_id, search_text FROM {$index} WHERE attachment_id > %d AND trashed_at IS NULL ORDER BY attachment_id ASC LIMIT %d", $cursor, self::BATCH ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ( ! $rows ) {
			$table = ISHA_IMM_Installer::table( 'terms' );
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE gen <> %d", $gen ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			return array(
				'done'    => true,
				'cursor'  => $cursor,
				'payload' => array( 'gen' => $gen ),
			);
		}

		$counts = array();
		foreach ( $rows as $row ) {
			foreach ( self::tokens( (string) $row->search_text ) as $term => $n ) {
				$counts[ $term ] = isset( $counts[ $term ] ) ? $counts[ $term ] + $n : $n;
			}
		}
		self::upsert( $counts, $gen );
		$last = end( $rows );

		return array(
			'done'    => false,
			'cursor'  => (int) $last->attachment_id,
			'payload' => array( 'gen' => $gen ),
		);
	}

	/**
	 * Các cách viết dùng để tìm một từ. Từ có trong từ vựng (khớp trực tiếp hoặc là tiền tố của một từ) giữ nguyên;
	 * từ không có thì thay bằng các từ gần đúng nhất.
	 *
	 * @param string $term Từ đã chuẩn hoá.
	 * @return array{terms:string[],fuzzy:bool}
	 */
	public static function expand( $term ) {
		$term = (string) $term;
		if ( isset( self::$expanded[ $term ] ) ) {
			return self::$expanded[ $term ];
		}
		$result = array(
			'terms' => array( $term ),
			'fuzzy' => false,
		);
		$len = strlen( $term );
		if ( $len < 3 || $len > 40 || ctype_digit( $term ) ) {
			self::$expanded[ $term ] = $result;
			return $result;
		}

		global $wpdb;
		$table = ISHA_IMM_Installer::table( 'terms' );
		// Từ vựng trống (chưa dựng xong) thì không đoán.
		$has_vocab = (int) $wpdb->get_var( "SELECT COUNT(*) FROM (SELECT 1 FROM {$table} LIMIT 1) x" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $has_vocab ) {
			self::$expanded[ $term ] = $result;
			return $result;
		}
		// Có từ chứa chuỗi này (tìm theo LIKE '%từ%' vẫn ra kết quả): không cần sửa.
		$exists = $wpdb->get_var( $wpdb->prepare( "SELECT term FROM {$table} WHERE term LIKE %s LIMIT 1", '%' . $wpdb->esc_like( $term ) . '%' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( null !== $exists ) {
			self::$expanded[ $term ] = $result;
			return $result;
		}

		$max        = $len <= 5 ? 1 : 2;
		$candidates = (array) $wpdb->get_results( $wpdb->prepare( "SELECT term, freq FROM {$table} WHERE len BETWEEN %d AND %d ORDER BY freq DESC LIMIT 5000", max( 2, $len - $max ), $len + $max ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$scored     = array();
		foreach ( $candidates as $row ) {
			$distance = self::distance( $term, (string) $row->term );
			if ( $distance <= $max ) {
				$scored[] = array( (string) $row->term, $distance, (int) $row->freq );
			}
		}
		if ( $scored ) {
			usort(
				$scored,
				static function ( $a, $b ) {
					return $a[1] === $b[1] ? $b[2] - $a[2] : $a[1] - $b[1];
				}
			);
			$best   = $scored[0][1];
			$terms  = array();
			foreach ( $scored as $item ) {
				if ( $item[1] === $best && count( $terms ) < 5 ) {
					$terms[] = $item[0];
				}
			}
			$result = array(
				'terms' => $terms,
				'fuzzy' => true,
			);
		}
		self::$expanded[ $term ] = $result;
		return $result;
	}

	/**
	 * Khoảng cách Levenshtein, nhưng gõ đảo hai ký tự liền nhau ("leiu" → "lieu") chỉ tính là 1 lỗi.
	 *
	 * @param string $a Từ.
	 * @param string $b Từ.
	 * @return int
	 */
	public static function distance( $a, $b ) {
		$d = levenshtein( $a, $b );
		if ( 2 === $d && strlen( $a ) === strlen( $b ) ) {
			$len = strlen( $a );
			for ( $i = 0; $i < $len - 1; $i++ ) {
				if ( $a[ $i ] !== $b[ $i ] ) {
					$swapped = substr( $a, 0, $i ) . $a[ $i + 1 ] . $a[ $i ] . substr( $a, $i + 2 );
					return $swapped === $b ? 1 : $d;
				}
			}
		}
		return $d;
	}

	/**
	 * Từ gợi ý cho chữ đang gõ: từ cuối được hoàn thành theo tiền tố.
	 *
	 * @param string $query Nội dung ô tìm kiếm.
	 * @param int    $limit Số gợi ý tối đa.
	 * @return string[] Truy vấn đầy đủ đã hoàn thành (không dấu).
	 */
	public static function suggest( $query, $limit = 6 ) {
		$words = array_values( array_filter( explode( ' ', ISHA_IMM_Indexer::normalize( $query ) ) ) );
		if ( ! $words ) {
			return array();
		}
		$last = array_pop( $words );
		if ( strlen( $last ) < ( $words ? 1 : 2 ) ) {
			return array();
		}
		global $wpdb;
		$table = ISHA_IMM_Installer::table( 'terms' );
		$found = (array) $wpdb->get_col( $wpdb->prepare( "SELECT term FROM {$table} WHERE term LIKE %s ORDER BY freq DESC, len ASC LIMIT %d", $wpdb->esc_like( $last ) . '%', (int) $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out   = array();
		$base  = $words ? implode( ' ', $words ) . ' ' : '';
		foreach ( $found as $term ) {
			$out[] = $base . $term;
		}
		return $out;
	}
}
