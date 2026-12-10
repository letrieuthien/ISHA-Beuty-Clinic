<?php
/**
 * "Thay file": thay nội dung file của một attachment nhưng giữ nguyên ID, tên file và URL (kể cả URL của từng size),
 * nên mọi chỗ đang dùng tự hiện ảnh mới mà không phải sửa tham chiếu nào.
 *
 * Quy trình:
 * 1. Chỉ nhận file cùng định dạng (JPG thay JPG; jpg/jpeg/jpe coi là một). Khác định dạng sẽ đổi đuôi URL nên từ chối.
 * 2. Sao lưu mọi file vật lý cũ (bản đang phục vụ, bản gốc trước khi WordPress thu nhỏ, từng size) và metadata vào
 *    uploads/isha-imm-backups/<thư mục>/ (có .htaccess chặn truy cập). Giữ 30 ngày để "Khôi phục bản này".
 * 3. Ghi file mới đè lên đúng đường dẫn cũ. Ảnh lớn hơn ngưỡng big_image_size_threshold được thu nhỏ như WordPress
 *    vẫn làm; bản gốc (nếu attachment có original_image) cũng được thay.
 * 4. Tạo lại từng size với ĐÚNG tên file cũ (vd anh-300x200.jpg) để URL size trong nội dung bài không gãy; size mới
 *    (ảnh mới lớn hơn) đặt tên theo cách của WordPress. Size đã đăng ký mà ảnh mới quá nhỏ: chép bản lớn nhất có thể vào
 *    tên cũ để link không 404.
 * 5. Cập nhật metadata, lập chỉ mục lại (kích thước, màu, độ trong suốt…), ghi thời điểm thay vào meta để thêm ?v=…
 *    vào URL ảnh in ra qua hàm WordPress (trình duyệt không dùng ảnh cũ trong cache).
 *
 * @package ISHA_Media_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_IMM_Replace {

	const META_REPLACED = '_isha_imm_replaced';
	const BACKUP_DIR    = 'isha-imm-backups';
	const KEEP_DAYS     = 30;

	public static function init() {
		add_action( ISHA_IMM_Jobs::DAILY_HOOK, array( __CLASS__, 'purge_expired' ) );
		add_action( 'delete_attachment', array( __CLASS__, 'forget_attachment' ) );

		// Thêm ?v=<thời điểm thay> vào URL của file đã được thay.
		add_filter( 'wp_get_attachment_url', array( __CLASS__, 'bust_url' ), 20, 2 );
		add_filter( 'wp_get_attachment_image_src', array( __CLASS__, 'bust_src' ), 20, 2 );
		add_filter( 'wp_calculate_image_srcset', array( __CLASS__, 'bust_srcset' ), 20, 5 );
		add_filter( 'wp_content_img_tag', array( __CLASS__, 'bust_content_img' ), 20, 3 );
	}

	/* --- Thay file -------------------------------------------------------------- */

	/**
	 * Thay file của một attachment bằng file vừa upload.
	 *
	 * @param int   $id     ID attachment.
	 * @param array $upload Phần tử của $_FILES (name, tmp_name, size, error).
	 * @return true|WP_Error
	 */
	public static function replace( $id, array $upload ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$id   = (int) $id;
		$post = get_post( $id );
		if ( ! $post || 'attachment' !== $post->post_type ) {
			return self::error( 'isha_imm_missing', __( 'File không còn tồn tại.', 'isha-media-manage' ), 404 );
		}
		if ( ! empty( $upload['error'] ) || empty( $upload['tmp_name'] ) || ! is_uploaded_file( $upload['tmp_name'] ) ) {
			return self::error( 'isha_imm_upload', __( 'Không nhận được file tải lên.', 'isha-media-manage' ) );
		}
		if ( (int) $upload['size'] > wp_max_upload_size() ) {
			return self::error( 'isha_imm_too_big', __( 'File lớn hơn giới hạn upload của máy chủ.', 'isha-media-manage' ) );
		}

		$file = (string) get_attached_file( $id, true );
		if ( '' === $file || ! is_file( $file ) ) {
			return self::error( 'isha_imm_no_file', __( 'Không tìm thấy file hiện tại trên máy chủ.', 'isha-media-manage' ) );
		}

		$old_ext = self::ext_family( pathinfo( $file, PATHINFO_EXTENSION ) );
		$new_ext = self::ext_family( pathinfo( (string) $upload['name'], PATHINFO_EXTENSION ) );
		$check   = wp_check_filetype_and_ext( $upload['tmp_name'], (string) $upload['name'] );
		if ( $old_ext !== $new_ext || empty( $check['type'] ) || self::ext_family( (string) $check['ext'] ) !== $old_ext ) {
			/* translators: %s: đuôi file */
			return self::error( 'isha_imm_ext', sprintf( __( 'Chỉ thay được bằng file cùng định dạng (.%s). Khác định dạng sẽ đổi URL: hãy tải lên thành file mới.', 'isha-media-manage' ), strtolower( pathinfo( $file, PATHINFO_EXTENSION ) ) ) );
		}
		if ( 'svg' === $old_ext ) {
			return self::replace_plain( $id, $file, $upload, true );
		}

		$meta     = wp_get_attachment_metadata( $id );
		$meta     = is_array( $meta ) ? $meta : array();
		$is_image = wp_attachment_is_image( $id ) && ! empty( $meta['width'] );
		if ( ! $is_image ) {
			return self::replace_plain( $id, $file, $upload, false );
		}

		$editor = wp_get_image_editor( $upload['tmp_name'] );
		if ( is_wp_error( $editor ) ) {
			return self::error( 'isha_imm_image', __( 'Máy chủ không đọc được ảnh mới.', 'isha-media-manage' ) );
		}

		$backup = self::backup( $id, $file, $meta );
		if ( is_wp_error( $backup ) ) {
			return $backup;
		}

		$dir = trailingslashit( dirname( $file ) );
		$editor->maybe_exif_rotate();
		$size      = $editor->get_size();
		$threshold = (int) apply_filters( 'big_image_size_threshold', 2560, array( $size['width'], $size['height'] ), $file, $id );

		// Bản gốc (trước khi WordPress thu nhỏ): thay bằng file mới nguyên vẹn.
		if ( ! empty( $meta['original_image'] ) && is_string( $meta['original_image'] ) ) {
			$saved = $editor->save( $dir . wp_basename( $meta['original_image'] ) );
			if ( is_wp_error( $saved ) ) {
				return self::fail( $id, $backup, $saved );
			}
		}
		// Bản đang phục vụ: thu nhỏ nếu vượt ngưỡng, ghi đúng đường dẫn cũ.
		if ( $threshold > 0 && max( $size['width'], $size['height'] ) > $threshold ) {
			$editor->resize( $threshold, $threshold );
		}
		$saved = $editor->save( $file );
		if ( is_wp_error( $saved ) ) {
			return self::fail( $id, $backup, $saved );
		}
		unset( $editor );

		$main_size     = self::image_size( $file );
		$meta['width'] = $main_size[0];
		$meta['height'] = $main_size[1];
		$meta['filesize'] = (int) filesize( $file );
		$meta['sizes']    = self::rebuild_sizes( $file, isset( $meta['sizes'] ) && is_array( $meta['sizes'] ) ? $meta['sizes'] : array(), $meta );
		$image_meta       = wp_read_image_metadata( $file );
		if ( $image_meta ) {
			$meta['image_meta'] = $image_meta;
		}

		wp_update_attachment_metadata( $id, $meta );
		self::finish( $id );
		return true;
	}

	/**
	 * Thay file không phải ảnh (PDF, video…) hoặc SVG: chép đè rồi để WordPress tạo lại metadata.
	 *
	 * @param int    $id     ID.
	 * @param string $file   File hiện tại.
	 * @param array  $upload Upload.
	 * @param bool   $svg    Là SVG (làm sạch trước khi ghi).
	 * @return true|WP_Error
	 */
	private static function replace_plain( $id, $file, array $upload, $svg ) {
		$meta   = wp_get_attachment_metadata( $id );
		$meta   = is_array( $meta ) ? $meta : array();
		$backup = self::backup( $id, $file, $meta );
		if ( is_wp_error( $backup ) ) {
			return $backup;
		}
		if ( $svg ) {
			$clean = ISHA_IMM_Upload::sanitize_svg_file( $upload['tmp_name'] );
			if ( true !== $clean ) {
				return self::fail( $id, $backup, self::error( 'isha_imm_svg', (string) $clean ) );
			}
		}
		if ( ! @copy( $upload['tmp_name'], $file ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return self::fail( $id, $backup, self::error( 'isha_imm_write', __( 'Không ghi được file mới lên máy chủ.', 'isha-media-manage' ) ) );
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$fresh = wp_generate_attachment_metadata( $id, $file );
		wp_update_attachment_metadata( $id, is_array( $fresh ) ? $fresh : $meta );
		self::finish( $id );
		return true;
	}

	/**
	 * Việc chung sau khi thay: ghi thời điểm, cập nhật ngày sửa, lập chỉ mục lại.
	 *
	 * @param int $id ID.
	 */
	private static function finish( $id ) {
		update_post_meta( $id, self::META_REPLACED, time() );
		wp_update_post(
			array(
				'ID'                => $id,
				'post_modified'     => current_time( 'mysql' ),
				'post_modified_gmt' => current_time( 'mysql', true ),
			)
		);
		clean_post_cache( $id );
		ISHA_IMM_Indexer::index( $id );
		/**
		 * Sau khi thay file thành công.
		 *
		 * @param int $id ID attachment.
		 */
		do_action( 'isha_imm_replaced', $id );
	}

	/**
	 * Tạo lại các size: size cũ giữ đúng tên file, size mới đặt tên theo WordPress.
	 *
	 * @param string $file  File chính (đã thay).
	 * @param array  $old   meta['sizes'] cũ.
	 * @param array  $meta  Metadata.
	 * @return array meta['sizes'] mới.
	 */
	private static function rebuild_sizes( $file, array $old, array $meta ) {
		$dir        = trailingslashit( dirname( $file ) );
		$registered = wp_get_registered_image_subsizes();
		$registered = (array) apply_filters( 'intermediate_image_sizes_advanced', $registered, $meta, 0 );
		$out        = array();
		$main       = self::image_size( $file );

		foreach ( $registered as $name => $info ) {
			$w    = isset( $info['width'] ) ? (int) $info['width'] : 0;
			$h    = isset( $info['height'] ) ? (int) $info['height'] : 0;
			$crop = ! empty( $info['crop'] ) ? $info['crop'] : false;
			if ( $w <= 0 && $h <= 0 ) {
				continue;
			}
			$target = isset( $old[ $name ]['file'] ) && is_string( $old[ $name ]['file'] ) ? $dir . wp_basename( $old[ $name ]['file'] ) : '';

			$editor = wp_get_image_editor( $file );
			if ( is_wp_error( $editor ) ) {
				continue;
			}
			$resized = $editor->resize( $w ? $w : null, $h ? $h : null, $crop );
			if ( is_wp_error( $resized ) ) {
				// Ảnh mới nhỏ hơn size này. Size cũ có tên sẵn: chép bản đang phục vụ vào tên đó để link cũ không 404.
				if ( '' !== $target && @copy( $file, $target ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					$out[ $name ] = array(
						'file'      => wp_basename( $target ),
						'width'     => $main[0],
						'height'    => $main[1],
						'mime-type' => isset( $old[ $name ]['mime-type'] ) ? $old[ $name ]['mime-type'] : wp_get_image_mime( $file ),
						'filesize'  => (int) filesize( $target ),
					);
				}
				continue;
			}
			$saved = $editor->save( '' !== $target ? $target : null );
			if ( is_wp_error( $saved ) || empty( $saved['path'] ) ) {
				continue;
			}
			$out[ $name ] = array(
				'file'      => wp_basename( $saved['path'] ),
				'width'     => (int) $saved['width'],
				'height'    => (int) $saved['height'],
				'mime-type' => (string) $saved['mime-type'],
				'filesize'  => (int) filesize( $saved['path'] ),
			);
		}

		// Size cũ không còn đăng ký (theme đã bỏ): giữ nguyên file và mục metadata để link cũ vẫn chạy.
		foreach ( $old as $name => $info ) {
			if ( ! isset( $out[ $name ] ) && ! isset( $registered[ $name ] ) ) {
				$out[ $name ] = $info;
			}
		}
		return $out;
	}

	/* --- Sao lưu, khôi phục ----------------------------------------------------- */

	/**
	 * Thư mục gốc chứa bản sao lưu (tạo nếu chưa có, kèm file chặn truy cập).
	 *
	 * @return string|WP_Error Đường dẫn có "/" cuối.
	 */
	private static function backup_root() {
		$uploads = wp_get_upload_dir();
		$root    = trailingslashit( $uploads['basedir'] ) . self::BACKUP_DIR . '/';
		if ( ! wp_mkdir_p( $root ) ) {
			return self::error( 'isha_imm_backup', __( 'Không tạo được thư mục sao lưu trong uploads.', 'isha-media-manage' ) );
		}
		self::protect_dir( $root );
		return $root;
	}

	/**
	 * Chặn truy cập trực tiếp một thư mục (Apache) và ẩn danh sách file.
	 *
	 * @param string $dir Thư mục có "/" cuối.
	 */
	public static function protect_dir( $dir ) {
		if ( ! is_file( $dir . '.htaccess' ) ) {
			@file_put_contents( $dir . '.htaccess', "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		if ( ! is_file( $dir . 'index.php' ) ) {
			@file_put_contents( $dir . 'index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
	}

	/**
	 * Chép mọi file vật lý hiện tại và metadata vào một bản sao lưu.
	 *
	 * @param int    $id   ID.
	 * @param string $file File chính.
	 * @param array  $meta Metadata.
	 * @return int|WP_Error ID bản sao lưu.
	 */
	private static function backup( $id, $file, array $meta ) {
		global $wpdb;
		$root = self::backup_root();
		if ( is_wp_error( $root ) ) {
			return $root;
		}
		$name = $id . '-' . gmdate( 'Ymd-His' ) . '-' . wp_generate_password( 6, false, false );
		$dest = $root . $name . '/';
		if ( ! wp_mkdir_p( $dest ) ) {
			return self::error( 'isha_imm_backup', __( 'Không tạo được thư mục sao lưu.', 'isha-media-manage' ) );
		}

		$files = array();
		foreach ( self::physical_files( $file, $meta ) as $path ) {
			$base = wp_basename( $path );
			if ( @copy( $path, $dest . $base ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				$files[] = $base;
			}
		}
		if ( ! in_array( wp_basename( $file ), $files, true ) ) {
			self::remove_dir( $dest );
			return self::error( 'isha_imm_backup', __( 'Không sao lưu được file hiện tại nên chưa thay. Kiểm tra dung lượng và quyền ghi của thư mục uploads.', 'isha-media-manage' ) );
		}

		$wpdb->insert(
			ISHA_IMM_Installer::table( 'versions' ),
			array(
				'attachment_id' => $id,
				'dir'           => $name,
				'files'         => wp_json_encode( $files ),
				'meta'          => wp_json_encode(
					array(
						'meta'     => $meta,
						'replaced' => (int) get_post_meta( $id, self::META_REPLACED, true ),
					)
				),
				'user_id'       => get_current_user_id(),
				'created_at'    => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%s', '%d', '%s' )
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Thay thất bại sau khi đã sao lưu: chép lại file cũ, xoá bản sao lưu vừa tạo.
	 *
	 * @param int      $id     ID.
	 * @param int      $backup ID bản sao lưu.
	 * @param WP_Error $error  Lỗi gốc.
	 * @return WP_Error
	 */
	private static function fail( $id, $backup, $error ) {
		self::restore( $id, $backup, false );
		return is_wp_error( $error ) ? $error : self::error( 'isha_imm_write', __( 'Không ghi được file mới.', 'isha-media-manage' ) );
	}

	/**
	 * Các file vật lý của một attachment (bản phục vụ, bản gốc, size).
	 *
	 * @param string $file File chính.
	 * @param array  $meta Metadata.
	 * @return string[]
	 */
	private static function physical_files( $file, array $meta ) {
		$dir = trailingslashit( dirname( $file ) );
		$out = array( $file );
		if ( ! empty( $meta['original_image'] ) && is_string( $meta['original_image'] ) ) {
			$out[] = $dir . wp_basename( $meta['original_image'] );
		}
		if ( ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $info ) {
				if ( ! empty( $info['file'] ) && is_string( $info['file'] ) ) {
					$out[] = $dir . wp_basename( $info['file'] );
				}
			}
		}
		return array_values( array_unique( array_filter( $out, 'is_file' ) ) );
	}

	/**
	 * Bản cũ của một attachment (mới nhất trước).
	 *
	 * @param int $id ID.
	 * @return array<int,array{id:int,date:string,user:string,width:int,height:int,size:int}>
	 */
	public static function versions_of( $id ) {
		global $wpdb;
		$table = ISHA_IMM_Installer::table( 'versions' );
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, meta, user_id, created_at FROM {$table} WHERE attachment_id = %d ORDER BY id DESC LIMIT 10", (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out   = array();
		foreach ( $rows as $row ) {
			$data = json_decode( (string) $row->meta, true );
			$meta = is_array( $data ) && isset( $data['meta'] ) && is_array( $data['meta'] ) ? $data['meta'] : array();
			$user = get_userdata( (int) $row->user_id );
			$out[] = array(
				'id'      => (int) $row->id,
				'date'    => mysql_to_rfc3339( (string) $row->created_at ),
				'expires' => mysql_to_rfc3339( gmdate( 'Y-m-d H:i:s', strtotime( (string) $row->created_at ) + self::KEEP_DAYS * DAY_IN_SECONDS ) ),
				'user'    => $user ? (string) $user->display_name : '',
				'width'   => isset( $meta['width'] ) ? (int) $meta['width'] : 0,
				'height'  => isset( $meta['height'] ) ? (int) $meta['height'] : 0,
				'size'    => isset( $meta['filesize'] ) ? (int) $meta['filesize'] : 0,
			);
		}
		return $out;
	}

	/**
	 * Khôi phục một bản cũ. Bản đang dùng được sao lưu trước (khôi phục cũng hoàn tác được).
	 *
	 * @param int  $id      ID attachment.
	 * @param int  $version ID bản sao lưu.
	 * @param bool $keep_current Sao lưu bản hiện tại trước khi khôi phục.
	 * @return true|WP_Error
	 */
	public static function restore( $id, $version, $keep_current = true ) {
		global $wpdb;
		$table = ISHA_IMM_Installer::table( 'versions' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d AND attachment_id = %d", (int) $version, (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $row ) {
			return self::error( 'isha_imm_version', __( 'Bản cũ không còn (đã quá 30 ngày hoặc đã khôi phục).', 'isha-media-manage' ), 404 );
		}
		$root = self::backup_root();
		if ( is_wp_error( $root ) ) {
			return $root;
		}
		$src   = $root . sanitize_file_name( (string) $row->dir ) . '/';
		$files = json_decode( (string) $row->files, true );
		$data  = json_decode( (string) $row->meta, true );
		$file  = (string) get_attached_file( $id, true );
		if ( ! is_array( $files ) || ! is_array( $data ) || '' === $file || ! is_dir( $src ) ) {
			return self::error( 'isha_imm_version', __( 'Bản sao lưu bị thiếu file.', 'isha-media-manage' ) );
		}

		$current = wp_get_attachment_metadata( $id );
		$current = is_array( $current ) ? $current : array();
		if ( $keep_current ) {
			$saved = self::backup( $id, $file, $current );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
		}

		// Xoá size do lần thay tạo thêm (không có trong bản cũ), rồi chép file cũ về.
		$dir = trailingslashit( dirname( $file ) );
		foreach ( self::physical_files( $file, $current ) as $path ) {
			if ( ! in_array( wp_basename( $path ), $files, true ) ) {
				wp_delete_file( $path );
			}
		}
		foreach ( $files as $base ) {
			$base = wp_basename( (string) $base );
			if ( is_file( $src . $base ) ) {
				@copy( $src . $base, $dir . $base ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
		}
		if ( isset( $data['meta'] ) && is_array( $data['meta'] ) ) {
			wp_update_attachment_metadata( $id, $data['meta'] );
		}

		$wpdb->delete( $table, array( 'id' => (int) $row->id ), array( '%d' ) );
		self::remove_dir( $src );
		if ( $keep_current ) {
			self::finish( $id );
		} else {
			clean_post_cache( $id );
		}
		return true;
	}

	/**
	 * Xoá bản sao lưu quá hạn (lịch hằng ngày).
	 */
	public static function purge_expired() {
		global $wpdb;
		$table  = ISHA_IMM_Installer::table( 'versions' );
		$cutoff = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - self::KEEP_DAYS * DAY_IN_SECONDS ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
		$rows   = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, dir FROM {$table} WHERE created_at < %s LIMIT 500", $cutoff ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		self::drop_rows( $rows );
	}

	/**
	 * Attachment bị xoá vĩnh viễn: bỏ luôn bản sao lưu.
	 *
	 * @param int $id ID.
	 */
	public static function forget_attachment( $id ) {
		global $wpdb;
		$table = ISHA_IMM_Installer::table( 'versions' );
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, dir FROM {$table} WHERE attachment_id = %d", (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		self::drop_rows( $rows );
	}

	/**
	 * @param object[] $rows Dòng (id, dir).
	 */
	private static function drop_rows( array $rows ) {
		global $wpdb;
		if ( ! $rows ) {
			return;
		}
		$root = self::backup_root();
		foreach ( $rows as $row ) {
			if ( ! is_wp_error( $root ) ) {
				self::remove_dir( $root . sanitize_file_name( (string) $row->dir ) . '/' );
			}
			$wpdb->delete( ISHA_IMM_Installer::table( 'versions' ), array( 'id' => (int) $row->id ), array( '%d' ) );
		}
	}

	/**
	 * Xoá một thư mục sao lưu (chỉ file thường, một cấp).
	 *
	 * @param string $dir Thư mục có "/" cuối.
	 */
	public static function remove_dir( $dir ) {
		if ( '' === $dir || ! is_dir( $dir ) ) {
			return;
		}
		foreach ( (array) glob( $dir . '*' ) as $path ) {
			if ( is_file( $path ) ) {
				wp_delete_file( $path );
			}
		}
		@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}

	/* --- Chống cache ảnh cũ ------------------------------------------------------- */

	/**
	 * Mốc phiên bản (thời điểm thay) của một attachment, 0 nếu chưa thay lần nào.
	 *
	 * @param int $id ID.
	 * @return int
	 */
	public static function stamp( $id ) {
		return $id ? (int) get_post_meta( (int) $id, self::META_REPLACED, true ) : 0;
	}

	/**
	 * @param string $url URL.
	 * @param int    $ts  Mốc.
	 * @return string
	 */
	private static function with_stamp( $url, $ts ) {
		if ( ! $ts || ! is_string( $url ) || '' === $url || false !== strpos( $url, 'v=' . $ts ) ) {
			return $url;
		}
		return add_query_arg( 'v', $ts, $url );
	}

	public static function bust_url( $url, $id ) {
		return self::with_stamp( $url, self::stamp( $id ) );
	}

	public static function bust_src( $image, $id ) {
		if ( is_array( $image ) && ! empty( $image[0] ) ) {
			$image[0] = self::with_stamp( $image[0], self::stamp( $id ) );
		}
		return $image;
	}

	public static function bust_srcset( $sources, $size_array, $image_src, $image_meta, $id ) {
		$ts = self::stamp( $id );
		if ( $ts && is_array( $sources ) ) {
			foreach ( $sources as $w => $source ) {
				if ( isset( $source['url'] ) ) {
					$sources[ $w ]['url'] = self::with_stamp( $source['url'], $ts );
				}
			}
		}
		return $sources;
	}

	/**
	 * Ảnh chèn trong nội dung bài: thêm ?v= vào src (srcset đã qua bust_srcset).
	 *
	 * @param string $html    Thẻ img.
	 * @param string $context Ngữ cảnh.
	 * @param int    $id      ID attachment (0 nếu không xác định).
	 * @return string
	 */
	public static function bust_content_img( $html, $context, $id ) {
		$ts = self::stamp( (int) $id );
		if ( ! $ts || ! preg_match( '/\ssrc="([^"]+)"/', $html, $m ) ) {
			return $html;
		}
		return str_replace( $m[0], ' src="' . esc_url( self::with_stamp( html_entity_decode( $m[1] ), $ts ) ) . '"', $html );
	}

	/* --- Tiện ích ------------------------------------------------------------------ */

	/**
	 * Nhóm đuôi file coi là cùng định dạng.
	 *
	 * @param string $ext Đuôi.
	 * @return string
	 */
	private static function ext_family( $ext ) {
		$ext = strtolower( (string) $ext );
		if ( in_array( $ext, array( 'jpg', 'jpeg', 'jpe' ), true ) ) {
			return 'jpg';
		}
		if ( in_array( $ext, array( 'tif', 'tiff' ), true ) ) {
			return 'tif';
		}
		return $ext;
	}

	/**
	 * Kích thước ảnh trên đĩa.
	 *
	 * @param string $file File.
	 * @return int[]
	 */
	private static function image_size( $file ) {
		$size = function_exists( 'wp_getimagesize' ) ? wp_getimagesize( $file ) : @getimagesize( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		return $size ? array( (int) $size[0], (int) $size[1] ) : array( 0, 0 );
	}

	/**
	 * @param string $code    Mã.
	 * @param string $message Thông báo.
	 * @param int    $status  HTTP.
	 * @return WP_Error
	 */
	private static function error( $code, $message, $status = 400 ) {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
