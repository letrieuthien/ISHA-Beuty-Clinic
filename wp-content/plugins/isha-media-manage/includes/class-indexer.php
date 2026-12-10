<?php
/**
 * Bảng chỉ mục media: mỗi attachment một dòng phẳng trong isha_imm_index, cộng danh sách file vật lý trong isha_imm_files.
 *
 * Cập nhật hai tầng:
 * - Tức thì: khi upload, sửa tiêu đề/chú thích, đổi Alt, đổi metadata hoặc xoá attachment.
 * - Nền: việc `reindex` trong hàng đợi đi qua toàn bộ thư viện theo lô (lần cài đầu, hoặc khi INDEX_VERSION tăng).
 *
 * Trạng thái Alt (alt_state) tính riêng cho ảnh, vì isha-core tự điền Alt = tên file khi upload (ISHA_Core_Image_Alt):
 * 0 = trống, 1 = vẫn là tên file (mặc định), 2 = đã viết mô tả. Bộ lọc "thiếu Alt" nên lấy alt_state < 2.
 *
 * @package ISHA_Media_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_IMM_Indexer {

	/**
	 * Phiên bản thuật toán lập chỉ mục. Tăng số này khi đổi cách tính một cột: hàng đợi tự lập lại các dòng cũ.
	 */
	const INDEX_VERSION = 4;

	/**
	 * Số attachment mỗi lô khi lập chỉ mục nền.
	 */
	const BATCH = 25;

	/**
	 * Alt trống / vẫn là tên file / đã viết.
	 */
	const ALT_EMPTY   = 0;
	const ALT_DEFAULT = 1;
	const ALT_WRITTEN = 2;

	/**
	 * Đang chạy việc lập chỉ mục lại toàn bộ (từ vựng sẽ được dựng lại sau, không cộng dồn từng file).
	 *
	 * @var bool
	 */
	private static $bulk = false;

	public static function init() {
		// Ưu tiên 20: chạy sau ISHA_Core_Image_Alt::set_default (ưu tiên 10) để đọc được Alt mặc định vừa điền.
		add_action( 'add_attachment', array( __CLASS__, 'on_attachment' ), 20 );
		add_action( 'edit_attachment', array( __CLASS__, 'on_attachment' ), 20 );
		add_action( 'added_post_meta', array( __CLASS__, 'on_meta' ), 10, 3 );
		add_action( 'updated_post_meta', array( __CLASS__, 'on_meta' ), 10, 3 );
		add_action( 'deleted_post_meta', array( __CLASS__, 'on_meta' ), 10, 3 );
		add_action( 'delete_attachment', array( __CLASS__, 'remove' ) );
		add_filter( 'isha_imm_job_handlers', array( __CLASS__, 'register_job' ) );
	}

	/* --- Hook ----------------------------------------------------------------- */

	/**
	 * Attachment vừa thêm hoặc sửa.
	 *
	 * @param int $post_id ID attachment.
	 */
	public static function on_attachment( $post_id ) {
		self::index( (int) $post_id );
	}

	/**
	 * Meta của attachment đổi: chỉ quan tâm các khoá ảnh hưởng tới chỉ mục.
	 *
	 * @param int|int[] $meta_ids  ID meta (không dùng).
	 * @param int       $object_id ID bài.
	 * @param string    $meta_key  Khoá meta.
	 */
	public static function on_meta( $meta_ids, $object_id, $meta_key ) {
		if ( ! in_array( $meta_key, array( '_wp_attachment_image_alt', '_wp_attachment_metadata', '_wp_attached_file', ISHA_IMM_Trash::META_TRASHED, ISHA_IMM_Trash::META_KEEP ), true ) ) {
			return;
		}
		if ( 'attachment' !== get_post_type( (int) $object_id ) ) {
			return;
		}
		self::index( (int) $object_id );
	}

	/**
	 * Đăng ký việc nền `reindex`.
	 *
	 * @param array $handlers Kiểu việc => callable.
	 * @return array
	 */
	public static function register_job( $handlers ) {
		$handlers['reindex'] = array( __CLASS__, 'job_reindex' );
		return $handlers;
	}

	/* --- Lập chỉ mục -------------------------------------------------------- */

	/**
	 * Lập (lại) chỉ mục cho một attachment. Attachment không còn hợp lệ thì xoá khỏi chỉ mục.
	 *
	 * @param int $id ID attachment.
	 * @return bool Đã ghi chỉ mục hay chưa.
	 */
	public static function index( $id ) {
		global $wpdb;

		$post = $id > 0 ? get_post( $id ) : null;
		if ( ! $post || 'attachment' !== $post->post_type || ! in_array( $post->post_status, array( 'inherit', 'private' ), true ) ) {
			if ( $id > 0 ) {
				self::remove( $id );
			}
			return false;
		}

		$file     = (string) get_attached_file( $id, true );
		$meta     = wp_get_attachment_metadata( $id );
		$meta     = is_array( $meta ) ? $meta : array();
		$filename = '' !== $file ? wp_basename( $file ) : wp_basename( (string) $post->guid );
		$ext      = strtolower( (string) pathinfo( $filename, PATHINFO_EXTENSION ) );
		$mime     = (string) $post->post_mime_type;
		$group    = self::mime_group( $mime, $ext );

		// Dung lượng của file đang được phục vụ (bản -scaled nếu có). WordPress 6.0+ lưu sẵn trong metadata.
		$filesize = null;
		if ( isset( $meta['filesize'] ) && is_numeric( $meta['filesize'] ) ) {
			$filesize = (int) $meta['filesize'];
		} elseif ( '' !== $file && is_readable( $file ) ) {
			$filesize = (int) filesize( $file );
		}

		$width  = isset( $meta['width'] ) ? (int) $meta['width'] : 0;
		$height = isset( $meta['height'] ) ? (int) $meta['height'] : 0;
		if ( ( $width <= 0 || $height <= 0 ) && 'svg' === $ext && '' !== $file ) {
			list( $width, $height ) = self::svg_size( $file );
		}
		$dims = self::dimensions( $width, $height );

		$alt       = trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
		$alt_state = null;
		if ( 'image' === $group ) {
			$alt_state = self::alt_state( $alt, $filename, $meta );
		}

		// Giai đoạn 4: độ trong suốt, nhóm màu (đọc ảnh bằng GD), Alt bản EN (từ điển TranslatePress).
		$probe  = 'image' === $group ? ISHA_IMM_Image_Probe::analyze( $id, $file, $ext, $meta ) : array( 'alpha' => null, 'colors' => null );
		$alt_en = 'image' === $group ? ISHA_IMM_Translate::alt_en( $alt ) : null;

		$caption     = trim( (string) $post->post_excerpt );
		$description = trim( wp_strip_all_tags( (string) $post->post_content ) );
		$title       = trim( (string) $post->post_title );

		$row = array(
			'attachment_id' => $id,
			'title'         => mb_substr( $title, 0, 255 ),
			'filename'      => mb_substr( $filename, 0, 255 ),
			'mime'          => mb_substr( $mime, 0, 100 ),
			'mime_group'    => $group,
			'ext'           => mb_substr( $ext, 0, 16 ),
			'filesize'      => $filesize,
			'width'         => $dims['width'],
			'height'        => $dims['height'],
			'long_edge'     => $dims['long_edge'],
			'short_edge'    => $dims['short_edge'],
			'ratio'         => $dims['ratio'],
			'orientation'   => $dims['orientation'],
			'megapixels'    => $dims['megapixels'],
			'alt_state'     => $alt_state,
			'alt_en'        => $alt_en,
			'alpha'         => $probe['alpha'],
			'colors'        => $probe['colors'],
			'has_caption'   => '' !== $caption ? 1 : 0,
			'parent_id'     => (int) $post->post_parent,
			'author_id'     => (int) $post->post_author,
			'uploaded_at'   => (string) $post->post_date,
			'trashed_at'    => ISHA_IMM_Trash::trashed_at( $id ),
			'keep_flag'     => get_post_meta( $id, ISHA_IMM_Trash::META_KEEP, true ) ? 1 : 0,
			'search_text'   => self::normalize( implode( ' ', array( $title, $alt, $caption, $description, preg_replace( '/-scaled$/', '', pathinfo( $filename, PATHINFO_FILENAME ) ) ) ) ),
			'indexed_at'    => current_time( 'mysql' ),
			'index_ver'     => self::INDEX_VERSION,
		);

		// Giữ thư mục đã gán (folder_id do giai đoạn 2 quản lý), chỉ ghi các cột còn lại.
		$table   = ISHA_IMM_Installer::table( 'index' );
		$prev    = $wpdb->get_row( $wpdb->prepare( "SELECT search_text, sha256, sha256_orig, phash, csig, hash_sig FROM {$table} WHERE attachment_id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$exists  = null !== $prev;
		$old     = $exists ? (string) $prev->search_text : null;
		$row     = array_merge( $row, self::hashes( $id, $file, $ext, $meta, $group, $prev ) );
		$formats = self::formats( $row );
		if ( $exists ) {
			$ok = false !== $wpdb->update( $table, $row, array( 'attachment_id' => $id ), $formats, array( '%d' ) );
		} else {
			$ok = false !== $wpdb->insert( $table, $row, $formats );
		}

		self::index_files( $id, $file, $meta );
		if ( $ok ) {
			ISHA_IMM_Dupes::refresh( $id );
		}
		if ( $ok && ! self::$bulk ) {
			// Chỉ cộng các từ mới xuất hiện so với lần lập chỉ mục trước (sửa Alt, tiêu đề…).
			ISHA_IMM_Vocab::add( $row['search_text'], $exists ? (string) $old : '' );
		}

		return $ok;
	}

	/**
	 * SHA-256 (bản phục vụ + bản gốc trước khi thu nhỏ) và pHash. Dùng lại kết quả cũ nếu file không đổi
	 * (cùng dung lượng và thời điểm sửa), để sửa Alt hay tiêu đề không phải băm lại file.
	 *
	 * @param int         $id    ID.
	 * @param string      $file  File đang phục vụ.
	 * @param string      $ext   Đuôi.
	 * @param array       $meta  Metadata.
	 * @param string      $group Nhóm loại.
	 * @param object|null $prev  Dòng chỉ mục cũ.
	 * @return array
	 */
	private static function hashes( $id, $file, $ext, array $meta, $group, $prev ) {
		$orig = $file;
		if ( '' !== $file && ! empty( $meta['original_image'] ) && is_string( $meta['original_image'] ) ) {
			$candidate = trailingslashit( dirname( $file ) ) . wp_basename( $meta['original_image'] );
			$orig      = is_file( $candidate ) ? $candidate : $file;
		}
		$sig = '';
		if ( '' !== $file && is_file( $file ) ) {
			$sig = filesize( $file ) . ':' . filemtime( $file ) . ( $orig !== $file ? '|' . filesize( $orig ) . ':' . filemtime( $orig ) : '' ) . '|' . self::INDEX_VERSION;
		}
		$out = array(
			'sha256'      => '',
			'sha256_orig' => '',
			'phash'       => null,
			'csig'        => '',
			'hash_sig'    => $sig,
		);
		for ( $k = 0; $k < 8; $k++ ) {
			$out[ 'b' . $k ] = null;
		}
		if ( '' === $sig ) {
			return $out;
		}
		if ( $prev && $prev->hash_sig === $sig && '' !== (string) $prev->sha256 ) {
			$out['sha256']      = (string) $prev->sha256;
			$out['sha256_orig'] = (string) $prev->sha256_orig;
			$phash              = null !== $prev->phash ? (int) $prev->phash : null;
			$out['csig']        = (string) $prev->csig;
		} else {
			$out['sha256']      = (string) hash_file( 'sha256', $file );
			$out['sha256_orig'] = $orig !== $file ? (string) hash_file( 'sha256', $orig ) : $out['sha256'];
			$print              = 'image' === $group ? ISHA_IMM_Image_Probe::fingerprint( $file, $ext, $meta ) : array(
				'phash' => null,
				'csig'  => '',
			);
			$phash              = $print['phash'];
			$out['csig']        = null !== $phash ? $print['csig'] : '';
		}
		if ( null !== $phash ) {
			$out['phash'] = $phash;
			foreach ( ISHA_IMM_Image_Probe::bands( $phash ) as $k => $band ) {
				$out[ 'b' . $k ] = $band;
			}
		}
		return $out;
	}

	/**
	 * Xoá attachment khỏi chỉ mục.
	 *
	 * @param int $id ID attachment.
	 */
	public static function remove( $id ) {
		global $wpdb;
		$id = (int) $id;
		ISHA_IMM_Dupes::forget( $id );
		$wpdb->delete( ISHA_IMM_Installer::table( 'index' ), array( 'attachment_id' => $id ), array( '%d' ) );
		$wpdb->delete( ISHA_IMM_Installer::table( 'files' ), array( 'attachment_id' => $id ), array( '%d' ) );
	}

	/**
	 * Ghi lại danh sách file vật lý (đường dẫn tương đối từ thư mục uploads) của một attachment.
	 *
	 * @param int    $id   ID attachment.
	 * @param string $file Đường dẫn tuyệt đối của file chính.
	 * @param array  $meta Metadata attachment.
	 */
	private static function index_files( $id, $file, array $meta ) {
		global $wpdb;
		$table = ISHA_IMM_Installer::table( 'files' );
		$wpdb->delete( $table, array( 'attachment_id' => $id ), array( '%d' ) );

		$main = (string) get_post_meta( $id, '_wp_attached_file', true );
		if ( '' === $main ) {
			return;
		}
		$dir   = dirname( $main );
		$dir   = ( '.' === $dir ) ? '' : trailingslashit( $dir );
		$paths = array( 'full' => $main );

		if ( ! empty( $meta['original_image'] ) && is_string( $meta['original_image'] ) ) {
			$paths['original'] = $dir . $meta['original_image'];
		}
		if ( ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $size => $info ) {
				if ( is_array( $info ) && ! empty( $info['file'] ) && is_string( $info['file'] ) ) {
					$paths[ (string) $size ] = $dir . $info['file'];
				}
			}
		}

		foreach ( $paths as $size => $rel ) {
			$wpdb->insert(
				$table,
				array(
					'attachment_id' => $id,
					'size_name'     => mb_substr( (string) $size, 0, 64 ),
					'rel_path'      => mb_substr( $rel, 0, 255 ),
					'path_hash'     => self::path_hash( $rel ),
				),
				array( '%d', '%s', '%s', '%s' )
			);
		}
	}

	/* --- Việc nền ------------------------------------------------------------ */

	/**
	 * Một bước của việc `reindex`: lập chỉ mục BATCH attachment có ID lớn hơn con trỏ.
	 *
	 * @param object $job Dòng của bảng jobs.
	 * @return array{done:bool,cursor:int}
	 */
	public static function job_reindex( $job ) {
		global $wpdb;
		$cursor = (int) $job->cursor_id;

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_status IN ('inherit','private') AND ID > %d ORDER BY ID ASC LIMIT %d",
				$cursor,
				self::BATCH
			)
		);
		$ids = array_map( 'intval', (array) $ids );

		if ( ! $ids ) {
			self::remove_orphans();
			ISHA_IMM_Jobs::enqueue( 'vocab' );
			return array(
				'done'   => true,
				'cursor' => $cursor,
			);
		}

		_prime_post_caches( $ids, false, true );
		self::$bulk = true;
		try {
			foreach ( $ids as $id ) {
				self::index( $id );
			}
		} finally {
			self::$bulk = false;
		}

		return array(
			'done'   => false,
			'cursor' => (int) end( $ids ),
		);
	}

	/**
	 * Dọn các dòng chỉ mục mà attachment đã không còn (bị xoá trực tiếp trong DB, không qua hook).
	 */
	private static function remove_orphans() {
		global $wpdb;
		$index = ISHA_IMM_Installer::table( 'index' );
		$files = ISHA_IMM_Installer::table( 'files' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- tên bảng là hằng của plugin.
		$wpdb->query( "DELETE i FROM {$index} i LEFT JOIN {$wpdb->posts} p ON p.ID = i.attachment_id AND p.post_type = 'attachment' AND p.post_status IN ('inherit','private') WHERE p.ID IS NULL" );
		$wpdb->query( "DELETE f FROM {$files} f LEFT JOIN {$index} i ON i.attachment_id = f.attachment_id WHERE i.attachment_id IS NULL" );
		// phpcs:enable
	}

	/**
	 * Tiến độ chỉ mục: tổng attachment và số dòng đã ở phiên bản hiện tại.
	 *
	 * @return array{total:int,indexed:int}
	 */
	public static function progress() {
		global $wpdb;
		$index   = ISHA_IMM_Installer::table( 'index' );
		$total   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_status IN ('inherit','private')" );
		$indexed = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$index} WHERE index_ver >= %d", self::INDEX_VERSION ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array(
			'total'   => $total,
			'indexed' => min( $indexed, $total ),
		);
	}

	/* --- Tiện ích ------------------------------------------------------------ */

	/**
	 * Nhóm loại file dùng cho bộ lọc nhanh.
	 *
	 * @param string $mime MIME.
	 * @param string $ext  Đuôi file (chữ thường).
	 * @return string image | video | audio | document | archive | other
	 */
	public static function mime_group( $mime, $ext ) {
		$mime = strtolower( $mime );
		if ( 0 === strpos( $mime, 'image/' ) ) {
			return 'image';
		}
		if ( 0 === strpos( $mime, 'video/' ) ) {
			return 'video';
		}
		if ( 0 === strpos( $mime, 'audio/' ) ) {
			return 'audio';
		}
		$archives = array( 'zip', 'rar', '7z', 'gz', 'tgz', 'tar', 'bz2' );
		if ( in_array( $ext, $archives, true ) || preg_match( '#(zip|rar|7z|x-tar|gzip|x-bzip)#', $mime ) ) {
			return 'archive';
		}
		$documents = array( 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'rtf', 'txt', 'csv', 'pages', 'numbers', 'key' );
		if ( in_array( $ext, $documents, true ) || 'application/pdf' === $mime || 0 === strpos( $mime, 'text/' )
			|| preg_match( '#(msword|ms-excel|ms-powerpoint|officedocument|opendocument|rtf)#', $mime ) ) {
			return 'document';
		}
		return 'other';
	}

	/**
	 * Chuẩn hoá chuỗi tìm kiếm: bỏ thẻ HTML, bỏ dấu tiếng Việt, chữ thường, chỉ giữ chữ và số.
	 * "Chăm sóc da" và "cham soc da" cho cùng kết quả.
	 *
	 * @param string $text Chuỗi gốc.
	 * @return string
	 */
	public static function normalize( $text ) {
		$text = wp_strip_all_tags( (string) $text );
		$text = remove_accents( $text );
		$text = strtolower( $text );
		$text = preg_replace( '/[^a-z0-9]+/', ' ', $text );
		return trim( (string) $text );
	}

	/**
	 * Băm đường dẫn tương đối (không phân biệt hoa thường, dùng "/") để tra ngược URL → attachment.
	 *
	 * @param string $rel Đường dẫn tương đối từ thư mục uploads.
	 * @return string
	 */
	public static function path_hash( $rel ) {
		return md5( strtolower( ltrim( str_replace( '\\', '/', (string) $rel ), '/' ) ) );
	}

	/**
	 * Các cột kích thước suy ra từ width/height.
	 *
	 * @param int $width  Rộng (px).
	 * @param int $height Cao (px).
	 * @return array
	 */
	private static function dimensions( $width, $height ) {
		$out = array(
			'width'       => null,
			'height'      => null,
			'long_edge'   => null,
			'short_edge'  => null,
			'ratio'       => null,
			'orientation' => null,
			'megapixels'  => null,
		);
		if ( $width <= 0 || $height <= 0 ) {
			return $out;
		}
		$ratio = $width / $height;
		if ( abs( $ratio - 1 ) <= 0.02 ) {
			$orientation = 'square';
		} elseif ( $ratio > 1 ) {
			$orientation = 'landscape';
		} else {
			$orientation = 'portrait';
		}
		return array(
			'width'       => $width,
			'height'      => $height,
			'long_edge'   => max( $width, $height ),
			'short_edge'  => min( $width, $height ),
			'ratio'       => round( $ratio, 4 ),
			'orientation' => $orientation,
			'megapixels'  => round( ( $width * $height ) / 1000000, 2 ),
		);
	}

	/**
	 * Trạng thái Alt của ảnh: trống, vẫn là tên file (mặc định của isha-core), hay đã được viết.
	 *
	 * @param string $alt      Alt hiện tại.
	 * @param string $filename Tên file đang phục vụ.
	 * @param array  $meta     Metadata attachment.
	 * @return int
	 */
	private static function alt_state( $alt, $filename, array $meta ) {
		if ( '' === $alt ) {
			return self::ALT_EMPTY;
		}
		$names   = array( pathinfo( $filename, PATHINFO_FILENAME ) );
		$names[] = preg_replace( '/-scaled$/', '', $names[0] );
		if ( ! empty( $meta['original_image'] ) && is_string( $meta['original_image'] ) ) {
			$names[] = pathinfo( $meta['original_image'], PATHINFO_FILENAME );
		}
		// WordPress thêm "-2", "-3"… khi tên file trùng; Alt mặc định có thể mang hoặc không mang hậu tố đó.
		foreach ( $names as $name ) {
			$names[] = preg_replace( '/-\d+$/', '', $name );
		}
		$needle = strtolower( $alt );
		foreach ( array_unique( $names ) as $name ) {
			if ( '' !== $name && strtolower( sanitize_text_field( $name ) ) === $needle ) {
				return self::ALT_DEFAULT;
			}
		}
		return self::ALT_WRITTEN;
	}

	/**
	 * Kích thước của SVG từ thuộc tính width/height hoặc viewBox (chỉ đọc 8 KB đầu).
	 *
	 * @param string $file Đường dẫn file.
	 * @return int[] [width, height], 0 nếu không đọc được.
	 */
	public static function svg_size( $file ) {
		if ( ! is_readable( $file ) ) {
			return array( 0, 0 );
		}
		$head = (string) file_get_contents( $file, false, null, 0, 8192 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! preg_match( '/<svg\b[^>]*>/i', $head, $tag ) ) {
			return array( 0, 0 );
		}
		$tag = $tag[0];
		$w   = preg_match( '/\swidth\s*=\s*["\']\s*([\d.]+)(px)?\s*["\']/i', $tag, $m ) ? (float) $m[1] : 0;
		$h   = preg_match( '/\sheight\s*=\s*["\']\s*([\d.]+)(px)?\s*["\']/i', $tag, $m ) ? (float) $m[1] : 0;
		if ( ( $w <= 0 || $h <= 0 ) && preg_match( '/viewBox\s*=\s*["\']\s*[-\d.]+[\s,]+[-\d.]+[\s,]+([\d.]+)[\s,]+([\d.]+)\s*["\']/i', $tag, $m ) ) {
			$w = (float) $m[1];
			$h = (float) $m[2];
		}
		return array( (int) round( $w ), (int) round( $h ) );
	}

	/**
	 * Định dạng cho $wpdb theo từng cột (giá trị null được $wpdb ghi thành NULL).
	 *
	 * @param array $row Dòng dữ liệu.
	 * @return string[]
	 */
	private static function formats( array $row ) {
		$ints   = array( 'attachment_id', 'filesize', 'width', 'height', 'long_edge', 'short_edge', 'alt_state', 'alt_en', 'alpha', 'phash', 'b0', 'b1', 'b2', 'b3', 'b4', 'b5', 'b6', 'b7', 'has_caption', 'parent_id', 'author_id', 'index_ver', 'keep_flag' );
		$floats = array( 'ratio', 'megapixels' );
		$out    = array();
		foreach ( array_keys( $row ) as $col ) {
			if ( in_array( $col, $ints, true ) ) {
				$out[] = '%d';
			} elseif ( in_array( $col, $floats, true ) ) {
				$out[] = '%f';
			} else {
				$out[] = '%s';
			}
		}
		return $out;
	}
}
