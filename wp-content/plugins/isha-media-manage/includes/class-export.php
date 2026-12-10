<?php
/**
 * Xuất ZIP các file đang chọn.
 *
 * - Hỏi phiên bản: bản đang dùng (Full), file gốc (trước khi WordPress thu nhỏ), hoặc một size; giữ cấu trúc thư mục
 *   ảo hay để phẳng.
 * - Dùng ZipArchive::addFile(): libzip đọc file từ đĩa khi đóng archive, không nạp vào RAM của PHP. Ảnh, video, PDF
 *   đã nén sẵn nên lưu kiểu "store" (không nén lại) cho nhanh.
 * - Tổng dưới ngưỡng zip_sync_mb: tạo ngay. Lớn hơn: tạo nền theo lô bằng hàng đợi (việc `zip`), màn hình hỏi tiến độ.
 *   Vượt zip_max_mb: từ chối, để không làm đầy dung lượng hosting.
 * - File ZIP nằm trong uploads/isha-imm-exports/ (có .htaccess chặn truy cập), tải về qua admin-post.php có kiểm tra
 *   nonce, quyền và đúng người tạo; tự xoá sau 1 giờ.
 *
 * @package ISHA_Media_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_IMM_Export {

	const DIR       = 'isha-imm-exports';
	const ACTION    = 'isha_imm_zip';
	const TTL       = HOUR_IN_SECONDS;
	const BATCH     = 67108864; // 64 MB mỗi lượt tạo nền.
	const MAX_ITEMS = 5000;

	public static function init() {
		add_filter( 'isha_imm_job_handlers', array( __CLASS__, 'register_job' ) );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'download' ) );
		add_action( ISHA_IMM_Jobs::CRON_HOOK, array( __CLASS__, 'cleanup' ) );
	}

	/**
	 * @param array $handlers Kiểu việc => callable.
	 * @return array
	 */
	public static function register_job( $handlers ) {
		$handlers['zip'] = array( __CLASS__, 'job_zip' );
		return $handlers;
	}

	/**
	 * Máy chủ có ZipArchive không.
	 *
	 * @return bool
	 */
	public static function available() {
		return class_exists( 'ZipArchive' );
	}

	/**
	 * Các lựa chọn phiên bản cho hộp thoại (khoá => nhãn).
	 *
	 * @return array<int,string[]>
	 */
	public static function versions() {
		$out = array(
			array( 'full', __( 'Bản đang dùng trên web', 'isha-media-manage' ) ),
			array( 'original', __( 'File gốc đã tải lên (trước khi WordPress thu nhỏ)', 'isha-media-manage' ) ),
		);
		foreach ( wp_get_registered_image_subsizes() as $name => $info ) {
			/* translators: 1: tên size, 2: rộng, 3: cao */
			$out[] = array( 'size:' . $name, sprintf( __( 'Size %1$s (%2$s×%3$s)', 'isha-media-manage' ), $name, (int) $info['width'], (int) $info['height'] ) );
		}
		return $out;
	}

	/* --- Tạo ------------------------------------------------------------------ */

	/**
	 * Bắt đầu xuất.
	 *
	 * @param int[]  $ids       ID.
	 * @param string $version   full | original | size:<tên>.
	 * @param bool   $structure Giữ cấu trúc thư mục.
	 * @return array|WP_Error { token, status, count, total, url? }
	 */
	public static function create( array $ids, $version, $structure ) {
		if ( ! self::available() ) {
			return self::error( 'isha_imm_zip', __( 'Máy chủ chưa bật ZipArchive nên chưa xuất ZIP được (xem màn hình Kiểm tra môi trường).', 'isha-media-manage' ) );
		}
		$ids = array_slice( array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) ), 0, self::MAX_ITEMS );
		if ( ! $ids ) {
			return self::error( 'isha_imm_zip_empty', __( 'Chưa chọn file nào.', 'isha-media-manage' ) );
		}
		$list  = self::collect( $ids, (string) $version, (bool) $structure );
		$total = array_sum( wp_list_pluck( $list, 'size' ) );
		if ( ! $list ) {
			return self::error( 'isha_imm_zip_empty', __( 'Không tìm thấy file nào trên máy chủ.', 'isha-media-manage' ) );
		}
		$max = (int) ISHA_IMM_Settings::get( 'zip_max_mb' ) * MB_IN_BYTES;
		if ( $total > $max ) {
			/* translators: 1: dung lượng đã chọn, 2: giới hạn */
			return self::error( 'isha_imm_zip_max', sprintf( __( 'Các file đã chọn nặng %1$s, vượt giới hạn %2$s mỗi lần xuất. Hãy chọn ít file hơn hoặc nâng giới hạn ở màn hình Kiểm tra môi trường.', 'isha-media-manage' ), size_format( $total, 1 ), size_format( $max ) ) );
		}

		$dir = self::dir();
		if ( is_wp_error( $dir ) ) {
			return $dir;
		}
		self::cleanup();

		$token = strtolower( wp_generate_password( 24, false, false ) );
		$state = array(
			'user'    => get_current_user_id(),
			'file'    => 'isha-media-' . gmdate( 'Ymd-His' ) . '-' . substr( $token, 0, 8 ) . '.zip',
			'status'  => 'queued',
			'count'   => count( $list ),
			'total'   => $total,
			'done'    => 0,
			'created' => time(),
			'message' => '',
		);
		file_put_contents( $dir . $token . '.json', wp_json_encode( $list ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		if ( $total <= (int) ISHA_IMM_Settings::get( 'zip_sync_mb' ) * MB_IN_BYTES ) {
			$state = self::build( $token, $state, $list, PHP_INT_MAX );
		} else {
			ISHA_IMM_Jobs::enqueue( 'zip', array( 'token' => $token ), false );
		}
		self::save_state( $token, $state );
		return self::public_state( $token, $state );
	}

	/**
	 * Danh sách file cần nén: đường dẫn, tên trong ZIP, dung lượng.
	 *
	 * @param int[]  $ids       ID.
	 * @param string $version   Phiên bản.
	 * @param bool   $structure Giữ cấu trúc thư mục.
	 * @return array<int,array{path:string,name:string,size:int}>
	 */
	private static function collect( array $ids, $version, $structure ) {
		global $wpdb;
		_prime_post_caches( $ids, false, true );
		$index   = ISHA_IMM_Installer::table( 'index' );
		$in      = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$folders = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT attachment_id, folder_id FROM {$index} WHERE attachment_id IN ({$in})", $ids ) ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$folders[ (int) $row->attachment_id ] = (int) $row->folder_id;
		}
		$paths = array();

		$out  = array();
		$used = array();
		foreach ( $ids as $id ) {
			if ( ! current_user_can( 'upload_files' ) || 'attachment' !== get_post_type( $id ) ) {
				continue;
			}
			$path = self::pick_file( $id, $version );
			if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
				continue;
			}
			$prefix = '';
			if ( $structure ) {
				$fid = isset( $folders[ $id ] ) ? $folders[ $id ] : 0;
				if ( ! isset( $paths[ $fid ] ) ) {
					$names         = $fid ? wp_list_pluck( ISHA_IMM_Folders::trail( $fid ), 'name' ) : array( __( 'Chưa phân loại', 'isha-media-manage' ) );
					$paths[ $fid ] = implode( '/', array_map( array( __CLASS__, 'zip_segment' ), $names ) ) . '/';
				}
				$prefix = $paths[ $fid ];
			}
			$name = $prefix . wp_basename( $path );
			// Trùng tên trong cùng thư mục ZIP: thêm -2, -3…
			$base = $name;
			$i    = 2;
			while ( isset( $used[ strtolower( $name ) ] ) ) {
				$name = preg_replace( '/(\.[^.\/]+)?$/', '-' . $i . '$1', $base, 1 );
				++$i;
			}
			$used[ strtolower( $name ) ] = true;
			$out[]                       = array(
				'path' => $path,
				'name' => $name,
				'size' => (int) filesize( $path ),
			);
		}
		return $out;
	}

	/**
	 * File vật lý theo phiên bản; size không có thì lấy bản đang dùng.
	 *
	 * @param int    $id      ID.
	 * @param string $version Phiên bản.
	 * @return string
	 */
	private static function pick_file( $id, $version ) {
		$file = (string) get_attached_file( $id, true );
		if ( '' === $file ) {
			return '';
		}
		$meta = wp_get_attachment_metadata( $id );
		$meta = is_array( $meta ) ? $meta : array();
		$dir  = trailingslashit( dirname( $file ) );
		if ( 'original' === $version && ! empty( $meta['original_image'] ) && is_string( $meta['original_image'] ) && is_file( $dir . wp_basename( $meta['original_image'] ) ) ) {
			return $dir . wp_basename( $meta['original_image'] );
		}
		if ( 0 === strpos( $version, 'size:' ) ) {
			$size = substr( $version, 5 );
			if ( ! empty( $meta['sizes'][ $size ]['file'] ) && is_file( $dir . wp_basename( $meta['sizes'][ $size ]['file'] ) ) ) {
				return $dir . wp_basename( $meta['sizes'][ $size ]['file'] );
			}
		}
		return $file;
	}

	/**
	 * Một đoạn đường dẫn trong ZIP: giữ chữ có dấu, bỏ ký tự cấm.
	 *
	 * @param string $name Tên thư mục.
	 * @return string
	 */
	public static function zip_segment( $name ) {
		$name = trim( preg_replace( '#[\\\\/:*?"<>|\x00-\x1F]+#u', '-', (string) $name ) );
		return '' === $name || '.' === $name || '..' === $name ? '_' : $name;
	}

	/**
	 * Nén tiếp từ vị trí `done`, tối đa $budget byte. Trả trạng thái mới.
	 *
	 * @param string $token  Mã.
	 * @param array  $state  Trạng thái.
	 * @param array  $list   Danh sách file.
	 * @param int    $budget Số byte tối đa lượt này.
	 * @return array
	 */
	private static function build( $token, array $state, array $list, $budget ) {
		$dir = self::dir();
		if ( is_wp_error( $dir ) ) {
			$state['status']  = 'failed';
			$state['message'] = $dir->get_error_message();
			return $state;
		}
		$zip  = new ZipArchive();
		$path = $dir . $state['file'];
		if ( true !== $zip->open( $path, ZipArchive::CREATE ) ) {
			$state['status']  = 'failed';
			$state['message'] = __( 'Không tạo được file ZIP trên máy chủ.', 'isha-media-manage' );
			return $state;
		}
		$stored = array( 'jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp', 'avif', 'heic', 'mp4', 'm4v', 'mov', 'webm', 'mp3', 'm4a', 'ogg', 'zip', 'rar', '7z', 'gz', 'pdf', 'docx', 'xlsx', 'pptx' );
		$bytes  = 0;
		$i      = (int) $state['done'];
		$n      = count( $list );
		while ( $i < $n && ( 0 === $bytes || $bytes + $list[ $i ]['size'] <= $budget ) ) {
			$item = $list[ $i ];
			if ( is_readable( $item['path'] ) && $zip->addFile( $item['path'], $item['name'] ) ) {
				$ext = strtolower( pathinfo( $item['name'], PATHINFO_EXTENSION ) );
				if ( in_array( $ext, $stored, true ) && method_exists( $zip, 'setCompressionName' ) ) {
					$zip->setCompressionName( $item['name'], ZipArchive::CM_STORE );
				}
			}
			$bytes += (int) $item['size'];
			++$i;
		}
		if ( ! $zip->close() ) {
			$state['status']  = 'failed';
			$state['message'] = __( 'Ghi file ZIP thất bại (có thể hosting hết dung lượng).', 'isha-media-manage' );
			return $state;
		}
		$state['done']   = $i;
		$state['status'] = $i >= $n ? 'done' : 'running';
		if ( 'done' === $state['status'] ) {
			wp_delete_file( $dir . $token . '.json' );
		}
		return $state;
	}

	/**
	 * Một bước của việc `zip`.
	 *
	 * @param object $job Dòng job.
	 * @return array
	 */
	public static function job_zip( $job ) {
		$payload = ISHA_IMM_Jobs::payload( $job );
		$token   = isset( $payload['token'] ) ? self::clean_token( $payload['token'] ) : '';
		$state   = $token ? self::state( $token ) : null;
		$dir     = self::dir();
		if ( ! $state || is_wp_error( $dir ) || ! is_file( $dir . $token . '.json' ) || in_array( $state['status'], array( 'done', 'failed' ), true ) ) {
			return array(
				'done'   => true,
				'cursor' => 0,
			);
		}
		$list  = json_decode( (string) file_get_contents( $dir . $token . '.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$state = self::build( $token, $state, is_array( $list ) ? $list : array(), self::BATCH );
		self::save_state( $token, $state );
		return array(
			'done'   => in_array( $state['status'], array( 'done', 'failed' ), true ),
			'cursor' => (int) $state['done'],
		);
	}

	/* --- Trạng thái ---------------------------------------------------------------- */

	/**
	 * @param string $token Mã.
	 * @return array|null
	 */
	private static function state( $token ) {
		$state = get_transient( 'isha_imm_zip_' . $token );
		return is_array( $state ) ? $state : null;
	}

	private static function save_state( $token, array $state ) {
		set_transient( 'isha_imm_zip_' . $token, $state, 2 * self::TTL );
	}

	/**
	 * Trạng thái cho màn hình (chỉ người tạo xem được).
	 *
	 * @param string $token Mã.
	 * @return array|WP_Error
	 */
	public static function status( $token ) {
		$token = self::clean_token( $token );
		$state = $token ? self::state( $token ) : null;
		if ( ! $state || (int) $state['user'] !== get_current_user_id() ) {
			return self::error( 'isha_imm_zip_missing', __( 'Bản xuất không còn (file ZIP tự xoá sau 1 giờ).', 'isha-media-manage' ), 404 );
		}
		return self::public_state( $token, $state );
	}

	/**
	 * @param string $token Mã.
	 * @param array  $state Trạng thái.
	 * @return array
	 */
	private static function public_state( $token, array $state ) {
		$out = array(
			'token'   => $token,
			'status'  => $state['status'],
			'count'   => (int) $state['count'],
			'done'    => (int) $state['done'],
			'total'   => (int) $state['total'],
			'message' => (string) $state['message'],
			'url'     => '',
		);
		if ( 'done' === $state['status'] ) {
			// Không dùng wp_nonce_url(): hàm đó trả URL đã mã hoá "&amp;" cho HTML, còn đây là dữ liệu JSON.
			$out['url'] = add_query_arg(
				array(
					'action'   => self::ACTION,
					'token'    => $token,
					'_wpnonce' => wp_create_nonce( self::ACTION . '_' . $token ),
				),
				admin_url( 'admin-post.php' )
			);
		}
		return $out;
	}

	/**
	 * Tải file ZIP (admin-post.php?action=isha_imm_zip&token=…&_wpnonce=…).
	 */
	public static function download() {
		$token = isset( $_GET['token'] ) ? self::clean_token( sanitize_text_field( wp_unslash( $_GET['token'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce kiểm tra ngay dưới.
		if ( ! $token || ! current_user_can( 'upload_files' ) ) {
			wp_die( esc_html__( 'Bạn không có quyền tải file này.', 'isha-media-manage' ), 403 );
		}
		check_admin_referer( self::ACTION . '_' . $token );
		$state = self::state( $token );
		$dir   = self::dir();
		if ( ! $state || is_wp_error( $dir ) || (int) $state['user'] !== get_current_user_id() || 'done' !== $state['status'] || ! is_file( $dir . $state['file'] ) ) {
			wp_die( esc_html__( 'File ZIP không còn (tự xoá sau 1 giờ). Hãy xuất lại.', 'isha-media-manage' ), 404 );
		}
		$path = $dir . $state['file'];
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . $state['file'] . '"' );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}

	/* --- Dọn dẹp ------------------------------------------------------------------ */

	/**
	 * Xoá file ZIP và danh sách tạm quá 1 giờ.
	 */
	public static function cleanup() {
		$uploads = wp_get_upload_dir();
		$dir     = trailingslashit( $uploads['basedir'] ) . self::DIR . '/';
		if ( ! is_dir( $dir ) ) {
			return;
		}
		foreach ( array_merge( (array) glob( $dir . '*.zip' ), (array) glob( $dir . '*.json' ) ) as $path ) {
			if ( is_file( $path ) && ( time() - (int) filemtime( $path ) ) > self::TTL ) {
				wp_delete_file( $path );
			}
		}
	}

	/**
	 * Thư mục chứa file xuất (tạo nếu chưa có, chặn truy cập trực tiếp).
	 *
	 * @return string|WP_Error
	 */
	private static function dir() {
		$uploads = wp_get_upload_dir();
		$dir     = trailingslashit( $uploads['basedir'] ) . self::DIR . '/';
		if ( ! wp_mkdir_p( $dir ) ) {
			return self::error( 'isha_imm_zip_dir', __( 'Không tạo được thư mục tạm cho file ZIP trong uploads.', 'isha-media-manage' ) );
		}
		ISHA_IMM_Replace::protect_dir( $dir );
		return $dir;
	}

	/**
	 * @param mixed $token Mã.
	 * @return string Mã hợp lệ hoặc ''.
	 */
	private static function clean_token( $token ) {
		$token = strtolower( (string) $token );
		return preg_match( '/^[a-z0-9]{24}$/', $token ) ? $token : '';
	}

	private static function error( $code, $message, $status = 400 ) {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
