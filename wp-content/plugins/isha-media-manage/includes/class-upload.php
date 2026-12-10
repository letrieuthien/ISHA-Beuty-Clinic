<?php
/**
 * Xử lý lúc upload:
 * - Chuẩn hoá tên file: chữ thường, không dấu, nối bằng gạch ngang ("Trị liệu da.JPG" → "tri-lieu-da.jpg"). Đây là lúc duy
 *   nhất đặt tên file an toàn vì chưa chỗ nào dùng file. Tắt: add_filter( 'isha_imm_normalize_filenames', '__return_false' ).
 * - Cho phép SVG nhưng luôn làm sạch mã (thư viện enshrined/svg-sanitize, GPL-2.0, đóng gói trong includes/vendor).
 *   File không làm sạch được thì bị từ chối. Tắt: add_filter( 'isha_imm_allow_svg', '__return_false' ).
 * - Upload từ màn hình ISHA Media gửi kèm isha_imm_folder: file vào thẳng thư mục đang mở.
 *
 * @package ISHA_Media_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_IMM_Upload {

	const FOLDER_PARAM = 'isha_imm_folder';

	public static function init() {
		add_filter( 'wp_handle_upload_prefilter', array( __CLASS__, 'prefilter' ) );
		add_filter( 'wp_handle_sideload_prefilter', array( __CLASS__, 'prefilter' ) );
		add_action( 'rest_after_insert_attachment', array( __CLASS__, 'after_rest_insert' ), 10, 3 );

		if ( self::svg_enabled() ) {
			add_filter( 'upload_mimes', array( __CLASS__, 'upload_mimes' ) );
			add_filter( 'wp_check_filetype_and_ext', array( __CLASS__, 'check_svg_type' ), 10, 4 );
			add_filter( 'wp_generate_attachment_metadata', array( __CLASS__, 'svg_metadata' ), 10, 2 );
			add_filter( 'wp_prepare_attachment_for_js', array( __CLASS__, 'svg_for_js' ), 10, 2 );
		}
	}

	/**
	 * Có cho phép SVG không.
	 *
	 * @return bool
	 */
	public static function svg_enabled() {
		return (bool) apply_filters( 'isha_imm_allow_svg', true );
	}

	/**
	 * Trước khi WordPress lưu file: đổi tên và làm sạch SVG.
	 *
	 * @param array $file Mảng file kiểu $_FILES.
	 * @return array
	 */
	public static function prefilter( $file ) {
		if ( ! empty( $file['error'] ) || empty( $file['name'] ) ) {
			return $file;
		}

		if ( apply_filters( 'isha_imm_normalize_filenames', true ) ) {
			$file['name'] = self::normalize_filename( (string) $file['name'] );
		}

		if ( 'svg' === strtolower( (string) pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) ) ) {
			if ( ! self::svg_enabled() ) {
				return $file;
			}
			$clean = self::sanitize_svg_file( (string) $file['tmp_name'] );
			if ( true !== $clean ) {
				$file['error'] = $clean;
			}
		}

		return $file;
	}

	/**
	 * Tên file chuẩn: phần tên chữ thường, không dấu, chỉ a-z 0-9 và gạch ngang; đuôi chữ thường.
	 *
	 * @param string $name Tên gốc.
	 * @return string
	 */
	public static function normalize_filename( $name ) {
		$ext  = strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) );
		$base = (string) pathinfo( $name, PATHINFO_FILENAME );
		$base = strtolower( remove_accents( $base ) );
		$base = trim( (string) preg_replace( '/[^a-z0-9]+/', '-', $base ), '-' );
		if ( '' === $base ) {
			$base = 'file';
		}
		$base = substr( $base, 0, 120 );
		return '' !== $ext ? $base . '.' . $ext : $base;
	}

	/**
	 * Upload qua REST kèm isha_imm_folder: gán file vào thư mục.
	 *
	 * @param WP_Post         $attachment Attachment vừa tạo.
	 * @param WP_REST_Request $request    Request.
	 * @param bool            $creating   Tạo mới hay cập nhật.
	 */
	public static function after_rest_insert( $attachment, $request, $creating ) {
		if ( ! $creating || ! $request instanceof WP_REST_Request ) {
			return;
		}
		$folder = (int) $request->get_param( self::FOLDER_PARAM );
		if ( $folder > 0 && current_user_can( 'upload_files' ) ) {
			ISHA_IMM_Folders::assign( array( (int) $attachment->ID ), $folder );
		}
	}

	/* --- SVG ---------------------------------------------------------------- */

	/**
	 * Thêm SVG vào danh sách định dạng được upload (chỉ cho người có quyền upload).
	 *
	 * @param array $mimes Đuôi => MIME.
	 * @return array
	 */
	public static function upload_mimes( $mimes ) {
		if ( current_user_can( 'upload_files' ) ) {
			$mimes['svg'] = 'image/svg+xml';
		}
		return $mimes;
	}

	/**
	 * Một số máy chủ nhận diện SVG là text/xml hoặc text/plain: chấp nhận khi nội dung đúng là SVG.
	 *
	 * @param array  $data     ext, type, proper_filename.
	 * @param string $file     Đường dẫn file tạm.
	 * @param string $filename Tên file.
	 * @param array  $mimes    Danh sách MIME cho phép.
	 * @return array
	 */
	public static function check_svg_type( $data, $file, $filename, $mimes ) {
		if ( ! empty( $data['type'] ) || 'svg' !== strtolower( (string) pathinfo( (string) $filename, PATHINFO_EXTENSION ) ) ) {
			return $data;
		}
		if ( is_array( $mimes ) && ! in_array( 'image/svg+xml', $mimes, true ) ) {
			return $data;
		}
		$head = is_readable( $file ) ? (string) file_get_contents( $file, false, null, 0, 4096 ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( preg_match( '/<svg[\s>]/i', $head ) ) {
			$data['ext']  = 'svg';
			$data['type'] = 'image/svg+xml';
		}
		return $data;
	}

	/**
	 * Làm sạch file SVG tại chỗ.
	 *
	 * @param string $path Đường dẫn file tạm.
	 * @return true|string true hoặc thông báo lỗi.
	 */
	public static function sanitize_svg_file( $path ) {
		$error = __( 'File SVG này không làm sạch được nên không được tải lên. Hãy xuất lại SVG từ phần mềm thiết kế.', 'isha-media-manage' );
		if ( '' === $path || ! is_readable( $path ) ) {
			return $error;
		}
		$dirty = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( '' === $dirty ) {
			return $error;
		}
		if ( function_exists( 'gzdecode' ) && 0 === strpos( $dirty, "\x1f\x8b" ) ) {
			return $error; // SVGZ (nén) không được hỗ trợ.
		}

		if ( ! self::load_sanitizer() ) {
			return $error;
		}
		try {
			$sanitizer = new \enshrined\svgSanitize\Sanitizer();
			$sanitizer->removeRemoteReferences( true );
			$clean = $sanitizer->sanitize( $dirty );
		} catch ( Throwable $e ) {
			$clean = false;
		}
		if ( ! is_string( $clean ) || '' === trim( $clean ) ) {
			return $error;
		}
		$written = file_put_contents( $path, $clean ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		return false === $written ? $error : true;
	}

	/**
	 * Kích thước cho SVG để WordPress và lưới hiển thị đúng tỉ lệ.
	 *
	 * @param array $metadata      Metadata.
	 * @param int   $attachment_id ID.
	 * @return array
	 */
	public static function svg_metadata( $metadata, $attachment_id ) {
		if ( 'image/svg+xml' !== get_post_mime_type( $attachment_id ) ) {
			return $metadata;
		}
		$metadata = is_array( $metadata ) ? $metadata : array();
		$file     = get_attached_file( $attachment_id );
		if ( $file && empty( $metadata['width'] ) ) {
			list( $width, $height ) = ISHA_IMM_Indexer::svg_size( $file );
			if ( $width > 0 && $height > 0 ) {
				$metadata['width']  = $width;
				$metadata['height'] = $height;
			}
		}
		if ( $file && empty( $metadata['file'] ) ) {
			$metadata['file'] = _wp_relative_upload_path( $file );
		}
		return $metadata;
	}

	/**
	 * Hộp chọn media của WordPress: cho SVG một size "full" để xem trước được.
	 *
	 * @param array   $response   Dữ liệu cho JS.
	 * @param WP_Post $attachment Attachment.
	 * @return array
	 */
	public static function svg_for_js( $response, $attachment ) {
		if ( 'image/svg+xml' !== $attachment->post_mime_type || ! empty( $response['sizes'] ) ) {
			return $response;
		}
		$width  = ! empty( $response['width'] ) ? (int) $response['width'] : 0;
		$height = ! empty( $response['height'] ) ? (int) $response['height'] : 0;
		$full   = array(
			'url'         => $response['url'],
			'width'       => $width,
			'height'      => $height,
			'orientation' => $height > $width ? 'portrait' : 'landscape',
		);
		$response['sizes'] = array(
			'full'      => $full,
			'medium'    => $full,
			'thumbnail' => $full,
		);
		return $response;
	}

	/**
	 * Nạp thư viện làm sạch SVG (không có Composer: require từng file theo thứ tự phụ thuộc).
	 *
	 * @return bool
	 */
	private static function load_sanitizer() {
		if ( class_exists( '\enshrined\svgSanitize\Sanitizer' ) ) {
			return true;
		}
		$dir   = ISHA_IMM_DIR . 'includes/vendor/svg-sanitizer/';
		$files = array(
			'data/AttributeInterface.php',
			'data/TagInterface.php',
			'data/AllowedAttributes.php',
			'data/AllowedTags.php',
			'data/XPath.php',
			'Exceptions/NestingException.php',
			'Exceptions/RegexException.php',
			'ElementReference/Subject.php',
			'ElementReference/Usage.php',
			'ElementReference/Resolver.php',
			'Helper.php',
			'Sanitizer.php',
		);
		foreach ( $files as $file ) {
			if ( ! is_file( $dir . $file ) ) {
				return false;
			}
			require_once $dir . $file;
		}
		return class_exists( '\enshrined\svgSanitize\Sanitizer' );
	}
}
