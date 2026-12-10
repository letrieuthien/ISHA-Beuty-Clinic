<?php
/**
 * Truy vấn danh sách media trên bảng chỉ mục: lọc, tìm kiếm, sắp xếp, phân trang keyset và số đếm cho sidebar.
 *
 * Hỗ trợ: nhóm loại file, tháng/năm upload, thư mục (4 phạm vi), từ khoá (trên search_text đã bỏ dấu, chịu lỗi gõ
 * qua ISHA_IMM_Vocab), cây bộ lọc nâng cao (ISHA_IMM_Filter_Tree, tham số `filter` dạng JSON), 4 kiểu sắp xếp.
 *
 * @package ISHA_Media_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_IMM_Query {

	const PER_PAGE_DEFAULT = 60;
	const PER_PAGE_MAX     = 120;
	const MAX_TERMS        = 8;

	/**
	 * Nhóm loại cho bộ lọc nhanh => các giá trị mime_group tương ứng.
	 *
	 * @return array<string,string[]>
	 */
	public static function type_groups() {
		return array(
			'image'    => array( 'image' ),
			'video'    => array( 'video' ),
			'audio'    => array( 'audio' ),
			'document' => array( 'document' ),
			'other'    => array( 'archive', 'other' ),
		);
	}

	/**
	 * Kiểu sắp xếp => [biểu thức cột, chiều].
	 *
	 * @return array<string,string[]>
	 */
	public static function sorts() {
		return array(
			'date_desc' => array( 'uploaded_at', 'DESC' ),
			'date_asc'  => array( 'uploaded_at', 'ASC' ),
			'title_asc' => array( 'title', 'ASC' ),
			'size_desc' => array( 'COALESCE(filesize,0)', 'DESC' ),
		);
	}

	/**
	 * Làm sạch tham số đầu vào.
	 *
	 * @param array $raw Tham số thô (từ REST).
	 * @return WP_Error|array{type:string,ym:string,folder:int|string,scope:string,used_in:string,usage:string,trash:bool,filter:array|null,q:string,exact:bool,sort:string,cursor:string,per_page:int}
	 */
	public static function parse_args( array $raw ) {
		$filter = null;
		if ( isset( $raw['filter'] ) && is_string( $raw['filter'] ) ) {
			$filter = ISHA_IMM_Filter_Tree::from_json( $raw['filter'] );
			if ( is_wp_error( $filter ) ) {
				return $filter;
			}
		}

		$type = isset( $raw['type'] ) ? sanitize_key( (string) $raw['type'] ) : 'all';
		if ( 'all' !== $type && ! isset( self::type_groups()[ $type ] ) ) {
			$type = 'all';
		}

		$ym = isset( $raw['ym'] ) ? (string) $raw['ym'] : '';
		if ( ! preg_match( '/^\d{4}(-(0[1-9]|1[0-2]))?$/', $ym ) ) {
			$ym = '';
		}

		$sort = isset( $raw['sort'] ) ? sanitize_key( (string) $raw['sort'] ) : 'date_desc';
		if ( ! isset( self::sorts()[ $sort ] ) ) {
			$sort = 'date_desc';
		}

		$per_page = isset( $raw['per_page'] ) ? (int) $raw['per_page'] : self::PER_PAGE_DEFAULT;
		$per_page = max( 1, min( self::PER_PAGE_MAX, $per_page ) );

		$folder = isset( $raw['folder'] ) ? (string) $raw['folder'] : '';
		if ( 'none' !== $folder ) {
			$folder = max( 0, (int) $folder );
		}
		$scope = isset( $raw['scope'] ) ? sanitize_key( (string) $raw['scope'] ) : 'deep';
		if ( ! in_array( $scope, array( 'current', 'deep', 'all' ), true ) ) {
			$scope = 'deep';
		}

		return array(
			'type'       => $type,
			'ym'         => $ym,
			'folder'     => $folder,
			'scope'      => $scope,
			'used_in'    => isset( $raw['used_in'] ) && preg_match( '/^(site|pt:[a-z0-9_-]{1,40}|post:\d+|term:\d+)$/', (string) $raw['used_in'] ) ? (string) $raw['used_in'] : '',
			'usage'      => isset( $raw['usage'] ) && in_array( $raw['usage'], array( 'used', 'unused' ), true ) ? (string) $raw['usage'] : '',
			'trash'      => ! empty( $raw['trash'] ) && '0' !== (string) $raw['trash'],
			'filter'     => $filter,
			'exact'      => ! empty( $raw['exact'] ) && '0' !== (string) $raw['exact'],
			'q'          => isset( $raw['q'] ) ? mb_substr( sanitize_text_field( (string) $raw['q'] ), 0, 200 ) : '',
			'sort'       => $sort,
			'cursor'     => isset( $raw['cursor'] ) ? (string) $raw['cursor'] : '',
			'per_page'   => $per_page,
		);
	}

	/**
	 * Điều kiện WHERE (đã prepare) cho bộ lọc, bỏ qua các khoá trong $skip.
	 *
	 * @param array    $args Tham số đã làm sạch.
	 * @param string[] $skip Khoá không áp dụng (type, ym, folder, q) — dùng khi đếm facet.
	 * @return string Chuỗi điều kiện, luôn bắt đầu bằng "1=1".
	 */
	public static function where( array $args, array $skip = array() ) {
		global $wpdb;
		$sql = '1=1';

		// Thùng rác: mặc định ẩn; trash=1 thì chỉ hiện file trong thùng rác.
		$sql .= ! empty( $args['trash'] ) ? ' AND trashed_at IS NOT NULL' : ' AND trashed_at IS NULL';

		if ( ! empty( $args['used_in'] ) && ! in_array( 'used_in', $skip, true ) ) {
			$sql .= ISHA_IMM_Usage::used_in_sql( $args['used_in'] );
		}
		if ( ! empty( $args['usage'] ) && ! in_array( 'usage', $skip, true ) ) {
			$sql .= 'used' === $args['usage'] ? ' AND usage_count > 0' : ISHA_IMM_Trash::unused_sql();
		}

		if ( ! in_array( 'type', $skip, true ) && 'all' !== $args['type'] ) {
			$groups       = self::type_groups()[ $args['type'] ];
			$placeholders = implode( ',', array_fill( 0, count( $groups ), '%s' ) );
			$sql         .= $wpdb->prepare( " AND mime_group IN ({$placeholders})", $groups ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		if ( ! in_array( 'ym', $skip, true ) && '' !== $args['ym'] ) {
			list( $from, $to ) = self::month_range( $args['ym'] );
			$sql              .= $wpdb->prepare( ' AND uploaded_at >= %s AND uploaded_at < %s', $from, $to );
		}

		// Thư mục: 'none' = Chưa phân loại; số dương + phạm vi current (chỉ thư mục này), deep (gồm con cháu), all (bỏ qua).
		if ( ! in_array( 'folder', $skip, true ) ) {
			if ( 'none' === $args['folder'] ) {
				$sql .= ' AND folder_id IS NULL';
			} elseif ( $args['folder'] > 0 && 'all' !== $args['scope'] ) {
				if ( 'current' === $args['scope'] ) {
					$sql .= $wpdb->prepare( ' AND folder_id = %d', $args['folder'] );
				} else {
					$folder = ISHA_IMM_Folders::get( $args['folder'] );
					$path   = $folder ? (string) $folder->path : '/0/';
					$ftable = ISHA_IMM_Installer::table( 'folders' );
					$sql   .= $wpdb->prepare( " AND folder_id IN (SELECT id FROM {$ftable} WHERE path LIKE %s)", $wpdb->esc_like( $path ) . '%' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				}
			}
		}

		if ( ! in_array( 'filter', $skip, true ) && ! empty( $args['filter'] ) ) {
			$sql .= ' AND ' . ISHA_IMM_Filter_Tree::to_sql( $args['filter'] );
		}

		// Từ khoá: mỗi từ phải có trong search_text. Từ không có trong từ vựng thì thay bằng các từ gần đúng (OR).
		if ( ! in_array( 'q', $skip, true ) && '' !== $args['q'] ) {
			foreach ( self::search_terms( $args ) as $variants ) {
				$likes = array();
				foreach ( $variants as $variant ) {
					$likes[] = $wpdb->prepare( 'search_text LIKE %s', '%' . $wpdb->esc_like( $variant ) . '%' );
				}
				$sql .= ' AND (' . implode( ' OR ', $likes ) . ')';
			}
		}

		return $sql;
	}

	/**
	 * Các từ của truy vấn, mỗi từ kèm các cách viết dùng để tìm.
	 *
	 * @param array $args Tham số đã làm sạch.
	 * @return array<int,string[]>
	 */
	public static function search_terms( array $args ) {
		$terms = array_slice( array_values( array_filter( explode( ' ', ISHA_IMM_Indexer::normalize( $args['q'] ) ) ) ), 0, self::MAX_TERMS );
		$out   = array();
		foreach ( $terms as $term ) {
			$out[] = empty( $args['exact'] ) ? ISHA_IMM_Vocab::expand( $term )['terms'] : array( $term );
		}
		return $out;
	}

	/**
	 * Truy vấn đã sửa lỗi gõ (vd "tri lieu" cho "tri leiu"), rỗng nếu không có từ nào phải sửa.
	 *
	 * @param array $args Tham số đã làm sạch.
	 * @return string
	 */
	public static function corrected( array $args ) {
		if ( '' === $args['q'] || ! empty( $args['exact'] ) ) {
			return '';
		}
		$terms   = array_slice( array_values( array_filter( explode( ' ', ISHA_IMM_Indexer::normalize( $args['q'] ) ) ) ), 0, self::MAX_TERMS );
		$fixed   = array();
		$changed = false;
		foreach ( $terms as $term ) {
			$expanded = ISHA_IMM_Vocab::expand( $term );
			if ( $expanded['fuzzy'] ) {
				$changed = true;
				$fixed[] = implode( '/', $expanded['terms'] );
			} else {
				$fixed[] = $term;
			}
		}
		return $changed ? implode( ' ', $fixed ) : '';
	}

	/**
	 * Một trang kết quả theo keyset.
	 *
	 * @param array $args Tham số đã làm sạch.
	 * @return array{rows:object[],next_cursor:string}
	 */
	public static function items( array $args ) {
		global $wpdb;
		$table              = ISHA_IMM_Installer::table( 'index' );
		list( $col, $dir )  = self::sorts()[ $args['sort'] ];
		$where              = self::where( $args );
		$cursor             = self::decode_cursor( $args['cursor'] );

		if ( $cursor ) {
			$op     = 'DESC' === $dir ? '<' : '>';
			$format = ( 'title' === $col || 'uploaded_at' === $col ) ? '%s' : '%d';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $col, $op lấy từ danh sách cố định.
			$where .= $wpdb->prepare( " AND ( {$col} {$op} {$format} OR ( {$col} = {$format} AND attachment_id {$op} %d ) )", $cursor[0], $cursor[0], $cursor[1] );
		}

		$limit = (int) $args['per_page'] + 1;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where đã prepare từng phần, $col/$dir cố định, $limit là số nguyên.
		$rows = (array) $wpdb->get_results( "SELECT *, {$col} AS sort_value FROM {$table} WHERE {$where} ORDER BY {$col} {$dir}, attachment_id {$dir} LIMIT {$limit}" );

		$next = '';
		if ( count( $rows ) > $args['per_page'] ) {
			$rows = array_slice( $rows, 0, $args['per_page'] );
			$last = end( $rows );
			$next = self::encode_cursor( $last->sort_value, (int) $last->attachment_id );
		}

		return array(
			'rows'        => $rows,
			'next_cursor' => $next,
		);
	}

	/**
	 * Tổng số kết quả với bộ lọc hiện tại.
	 *
	 * @param array $args Tham số đã làm sạch.
	 * @return int
	 */
	public static function total( array $args ) {
		global $wpdb;
		$table = ISHA_IMM_Installer::table( 'index' );
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE " . self::where( $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Số đếm cho thanh lọc loại (bỏ qua bộ lọc loại) và cây thời gian (bỏ qua bộ lọc tháng).
	 *
	 * @param array $args Tham số đã làm sạch.
	 * @return array{types:array<string,int>,months:array<int,array{y:int,m:int,count:int}>}
	 */
	public static function facets( array $args ) {
		global $wpdb;
		$table = ISHA_IMM_Installer::table( 'index' );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$group_rows = (array) $wpdb->get_results( "SELECT mime_group, COUNT(*) AS n FROM {$table} WHERE " . self::where( $args, array( 'type' ) ) . ' GROUP BY mime_group' );
		$month_rows = (array) $wpdb->get_results( "SELECT YEAR(uploaded_at) AS y, MONTH(uploaded_at) AS m, COUNT(*) AS n FROM {$table} WHERE " . self::where( $args, array( 'ym' ) ) . ' GROUP BY y, m ORDER BY y DESC, m DESC' );
		// phpcs:enable

		$by_group = array();
		foreach ( $group_rows as $row ) {
			$by_group[ $row->mime_group ] = (int) $row->n;
		}
		$types = array( 'all' => array_sum( $by_group ) );
		foreach ( self::type_groups() as $type => $groups ) {
			$types[ $type ] = 0;
			foreach ( $groups as $group ) {
				$types[ $type ] += isset( $by_group[ $group ] ) ? $by_group[ $group ] : 0;
			}
		}

		$months = array();
		foreach ( $month_rows as $row ) {
			if ( (int) $row->y < 1970 ) {
				continue;
			}
			$months[] = array(
				'y'     => (int) $row->y,
				'm'     => (int) $row->m,
				'count' => (int) $row->n,
			);
		}

		return array(
			'types'  => $types,
			'months' => $months,
		);
	}

	/**
	 * Khoảng thời gian [từ, tới) của "YYYY" hoặc "YYYY-MM".
	 *
	 * @param string $ym Năm hoặc năm-tháng.
	 * @return string[]
	 */
	private static function month_range( $ym ) {
		if ( 4 === strlen( $ym ) ) {
			$year = (int) $ym;
			return array( sprintf( '%04d-01-01 00:00:00', $year ), sprintf( '%04d-01-01 00:00:00', $year + 1 ) );
		}
		$year  = (int) substr( $ym, 0, 4 );
		$month = (int) substr( $ym, 5, 2 );
		$next  = 12 === $month ? array( $year + 1, 1 ) : array( $year, $month + 1 );
		return array( sprintf( '%04d-%02d-01 00:00:00', $year, $month ), sprintf( '%04d-%02d-01 00:00:00', $next[0], $next[1] ) );
	}

	/**
	 * Mã hoá con trỏ keyset.
	 *
	 * @param mixed $value Giá trị cột sắp xếp của dòng cuối.
	 * @param int   $id    ID của dòng cuối.
	 * @return string
	 */
	private static function encode_cursor( $value, $id ) {
		return rtrim( strtr( base64_encode( (string) wp_json_encode( array( (string) $value, (int) $id ) ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Giải mã con trỏ keyset.
	 *
	 * @param string $cursor Chuỗi con trỏ.
	 * @return array|null [giá trị, id] hoặc null.
	 */
	private static function decode_cursor( $cursor ) {
		if ( '' === $cursor ) {
			return null;
		}
		$json = base64_decode( strtr( $cursor, '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$data = is_string( $json ) ? json_decode( $json, true ) : null;
		if ( ! is_array( $data ) || 2 !== count( $data ) || ! is_scalar( $data[0] ) || ! is_numeric( $data[1] ) ) {
			return null;
		}
		return array( (string) $data[0], (int) $data[1] );
	}
}
