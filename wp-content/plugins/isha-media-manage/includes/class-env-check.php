<?php
/**
 * Màn hình Kiểm tra môi trường (Media › Kiểm tra môi trường, chỉ Administrator).
 *
 * Đọc các thông số của hosting mà plugin cần (PHP, bộ nhớ, thời gian chạy, thư viện ảnh, WebP, ZIP, cron, bảng dữ liệu)
 * và báo Đạt / Lưu ý / Thiếu kèm tính năng bị ảnh hưởng, để không ai phải tự tra phpinfo hay cPanel.
 *
 * @package ISHA_Media_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_IMM_Env_Check {

	const SLUG   = 'isha-media-env';
	const ACTION = 'isha_imm_reindex';
	const SAVE   = 'isha_imm_settings';

	const OK   = 'ok';
	const WARN = 'warn';
	const FAIL = 'fail';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle_reindex' ) );
		add_action( 'admin_post_' . self::SAVE, array( __CLASS__, 'handle_settings' ) );
	}

	/**
	 * Lưu cài đặt (ngưỡng độ phân giải, ảnh theo ngôn ngữ, giới hạn ZIP).
	 */
	public static function handle_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Bạn không có quyền thực hiện việc này.', 'isha-media-manage' ), 403 );
		}
		check_admin_referer( self::SAVE );
		$values = array();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- đã kiểm tra nonce ở trên.
		foreach ( array( 'res_low', 'res_high', 'zip_sync_mb', 'zip_max_mb' ) as $key ) {
			if ( isset( $_POST[ $key ] ) ) {
				$values[ $key ] = absint( wp_unslash( $_POST[ $key ] ) );
			}
		}
		$values['lang_images'] = ! empty( $_POST['lang_images'] );
		$values['media_modal'] = ! empty( $_POST['media_modal'] );
		// phpcs:enable
		ISHA_IMM_Settings::update( $values );
		wp_safe_redirect( add_query_arg( 'isha_imm_saved', '1', self::url() ) . '#isha-imm-settings' );
		exit;
	}

	/**
	 * URL màn hình.
	 *
	 * @return string
	 */
	public static function url() {
		return add_query_arg( 'page', self::SLUG, admin_url( 'upload.php' ) );
	}

	/**
	 * Thêm vào menu Media.
	 */
	public static function menu() {
		add_submenu_page(
			'upload.php',
			__( 'Kiểm tra môi trường ISHA Media', 'isha-media-manage' ),
			__( 'Kiểm tra môi trường', 'isha-media-manage' ),
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Nút "Lập chỉ mục lại toàn bộ".
	 */
	public static function handle_reindex() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Bạn không có quyền thực hiện việc này.', 'isha-media-manage' ), 403 );
		}
		check_admin_referer( self::ACTION );
		ISHA_IMM_Jobs::enqueue( 'reindex' );
		ISHA_IMM_Jobs::run( 8 );
		wp_safe_redirect( add_query_arg( 'isha_imm_reindexed', '1', self::url() ) );
		exit;
	}

	/**
	 * Danh sách kết quả kiểm tra.
	 *
	 * @return array<int,array{label:string,value:string,state:string,note:string}>
	 */
	public static function checks() {
		global $wpdb, $wp_version;
		$rows = array();

		// PHP.
		$rows[] = array(
			'label' => __( 'Phiên bản PHP', 'isha-media-manage' ),
			'value' => PHP_VERSION,
			'state' => version_compare( PHP_VERSION, '7.4', '>=' ) ? self::OK : self::FAIL,
			'note'  => __( 'Cần 7.4 trở lên.', 'isha-media-manage' ),
		);

		// WordPress (ES module cho màn hình cần 6.5+).
		$rows[] = array(
			'label' => __( 'Phiên bản WordPress', 'isha-media-manage' ),
			'value' => (string) $wp_version,
			'state' => version_compare( $wp_version, '6.5', '>=' ) ? self::OK : self::FAIL,
			'note'  => __( 'Cần 6.5 trở lên cho giao diện ISHA Media.', 'isha-media-manage' ),
		);

		// Bộ nhớ.
		$memory = (string) ini_get( 'memory_limit' );
		$bytes  = wp_convert_hr_to_bytes( $memory );
		$rows[] = array(
			'label' => __( 'Bộ nhớ PHP (memory_limit)', 'isha-media-manage' ),
			'value' => '-1' === $memory ? __( 'Không giới hạn', 'isha-media-manage' ) : $memory,
			'state' => ( '-1' === $memory || $bytes >= 128 * MB_IN_BYTES ) ? self::OK : self::WARN,
			'note'  => __( 'Nên từ 128M. Thấp hơn thì xử lý ảnh lớn (băm ảnh, ghi đè ảnh) dễ lỗi.', 'isha-media-manage' ),
		);

		// Thời gian chạy.
		$max_exec = (int) ini_get( 'max_execution_time' );
		$rows[]   = array(
			'label' => __( 'Thời gian chạy tối đa (max_execution_time)', 'isha-media-manage' ),
			'value' => 0 === $max_exec ? __( 'Không giới hạn', 'isha-media-manage' ) : sprintf( /* translators: %d: số giây */ __( '%d giây', 'isha-media-manage' ), $max_exec ),
			'state' => ( 0 === $max_exec || $max_exec >= 30 ) ? self::OK : self::WARN,
			'note'  => __( 'Việc nền tự chia lô theo giới hạn này. Dưới 30 giây vẫn chạy được nhưng chậm hơn.', 'isha-media-manage' ),
		);

		// Thư viện xử lý ảnh.
		$editor = function_exists( '_wp_image_editor_choose' ) ? _wp_image_editor_choose() : false;
		$rows[] = array(
			'label' => __( 'Thư viện xử lý ảnh', 'isha-media-manage' ),
			'value' => $editor ? ( false !== stripos( (string) $editor, 'imagick' ) ? 'Imagick' : 'GD' ) : __( 'Không có', 'isha-media-manage' ),
			'state' => $editor ? self::OK : self::FAIL,
			'note'  => __( 'Cần để tạo size ảnh, ghi đè ảnh cũ.', 'isha-media-manage' ),
		);

		$has_gd = extension_loaded( 'gd' ) && function_exists( 'imagecreatefromstring' );
		$rows[] = array(
			'label' => __( 'Thư viện GD', 'isha-media-manage' ),
			'value' => $has_gd ? __( 'Có', 'isha-media-manage' ) : __( 'Không có', 'isha-media-manage' ),
			'state' => $has_gd ? self::OK : self::WARN,
			'note'  => __( 'Dùng cho phát hiện ảnh trùng về hình, màu chủ đạo, nền trong suốt (giai đoạn 4 và 6).', 'isha-media-manage' ),
		);

		$webp   = wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) );
		$rows[] = array(
			'label' => __( 'Hỗ trợ WebP', 'isha-media-manage' ),
			'value' => $webp ? __( 'Có', 'isha-media-manage' ) : __( 'Không có', 'isha-media-manage' ),
			'state' => $webp ? self::OK : self::WARN,
			'note'  => __( 'Thiếu thì ảnh WebP vẫn upload được nhưng WordPress không tạo size thu nhỏ.', 'isha-media-manage' ),
		);

		$zip    = class_exists( 'ZipArchive' );
		$rows[] = array(
			'label' => __( 'ZipArchive', 'isha-media-manage' ),
			'value' => $zip ? __( 'Có', 'isha-media-manage' ) : __( 'Không có', 'isha-media-manage' ),
			'state' => $zip ? self::OK : self::WARN,
			'note'  => __( 'Cần cho tính năng Xuất ZIP (giai đoạn 5).', 'isha-media-manage' ),
		);

		$sha    = in_array( 'sha256', hash_algos(), true );
		$rows[] = array(
			'label' => __( 'Hàm băm SHA-256', 'isha-media-manage' ),
			'value' => $sha ? __( 'Có', 'isha-media-manage' ) : __( 'Không có', 'isha-media-manage' ),
			'state' => $sha ? self::OK : self::FAIL,
			'note'  => __( 'Cần cho phát hiện file trùng giống hệt.', 'isha-media-manage' ),
		);

		$dom    = class_exists( 'DOMDocument' ) && class_exists( 'DOMXPath' );
		$rows[] = array(
			'label' => __( 'DOM/libxml', 'isha-media-manage' ),
			'value' => $dom ? __( 'Có', 'isha-media-manage' ) : __( 'Không có', 'isha-media-manage' ),
			'state' => $dom ? self::OK : self::WARN,
			'note'  => __( 'Cần để làm sạch SVG khi upload. Thiếu thì mọi file SVG bị từ chối.', 'isha-media-manage' ),
		);

		$mb     = function_exists( 'mb_substr' );
		$rows[] = array(
			'label' => __( 'mbstring', 'isha-media-manage' ),
			'value' => $mb ? __( 'Có', 'isha-media-manage' ) : __( 'Không có', 'isha-media-manage' ),
			'state' => $mb ? self::OK : self::WARN,
			'note'  => __( 'Xử lý chuỗi tiếng Việt có dấu.', 'isha-media-manage' ),
		);

		// Thư mục uploads.
		$uploads  = wp_get_upload_dir();
		$writable = empty( $uploads['error'] ) && wp_is_writable( $uploads['basedir'] );
		$rows[]   = array(
			'label' => __( 'Thư mục uploads ghi được', 'isha-media-manage' ),
			'value' => $writable ? __( 'Có', 'isha-media-manage' ) : __( 'Không', 'isha-media-manage' ),
			'state' => $writable ? self::OK : self::FAIL,
			'note'  => __( 'Cần để upload và ghi đè file.', 'isha-media-manage' ),
		);

		// Cron.
		$jobs        = ISHA_IMM_Jobs::status();
		$cron_off    = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
		$last        = (int) $jobs['last_run'];
		$stale       = $jobs['pending'] > 0 && ( 0 === $last || ( time() - $last ) > 30 * MINUTE_IN_SECONDS );
		$cron_value  = $cron_off ? __( 'WP-Cron tắt (DISABLE_WP_CRON)', 'isha-media-manage' ) : __( 'WP-Cron bật', 'isha-media-manage' );
		$cron_value .= ' · ' . ( $last ? sprintf( /* translators: %s: khoảng thời gian */ __( 'lần chạy gần nhất %s trước', 'isha-media-manage' ), human_time_diff( $last ) ) : __( 'chưa chạy lần nào', 'isha-media-manage' ) );
		$rows[]      = array(
			'label' => __( 'Việc nền (cron)', 'isha-media-manage' ),
			'value' => $cron_value,
			'state' => $stale ? self::WARN : self::OK,
			'note'  => __( 'WP-Cron chỉ chạy khi có người truy cập. Trên production nên tạo Cron Job trong cPanel gọi wp-cron.php mỗi 5 phút. Khi màn hình ISHA Media đang mở, việc nền vẫn tự chạy.', 'isha-media-manage' ),
		);

		// Quét sử dụng.
		$scanned = ISHA_IMM_Usage::scanned_at();
		$rows[]  = array(
			'label' => __( 'Quét "đang sử dụng"', 'isha-media-manage' ),
			'value' => $scanned ? sprintf( /* translators: %s: khoảng thời gian */ __( 'Lần quét toàn bộ gần nhất %s trước', 'isha-media-manage' ), human_time_diff( $scanned ) ) : __( 'Chưa quét lần nào', 'isha-media-manage' ),
			'state' => ( $scanned && ( time() - $scanned ) < 2 * DAY_IN_SECONDS ) ? self::OK : self::WARN,
			'note'  => __( 'Quét lại toàn bộ mỗi đêm; khi lưu bài, term, cài đặt thì quét ngay phần đó. Mục "Không tìm thấy tham chiếu" chỉ đáng tin sau lần quét toàn bộ đầu tiên.', 'isha-media-manage' ),
		);

		// TranslatePress cho bộ lọc Alt bản EN.
		$trp    = ISHA_IMM_Translate::tables();
		$at     = ISHA_IMM_Translate::refreshed_at();
		$rows[] = array(
			'label' => __( 'Từ điển TranslatePress (Alt bản EN)', 'isha-media-manage' ),
			'value' => $trp ? implode( ', ', $trp ) : __( 'Không tìm thấy', 'isha-media-manage' ),
			'state' => $trp ? self::OK : self::WARN,
			'note'  => $trp
				? ( $at ? sprintf( /* translators: %s: khoảng thời gian */ __( 'Bộ lọc "Alt bản EN" làm mới mỗi đêm; lần gần nhất %s trước.', 'isha-media-manage' ), human_time_diff( $at ) ) : __( 'Bộ lọc "Alt bản EN" làm mới mỗi đêm.', 'isha-media-manage' ) )
				: __( 'Không có bảng từ điển sang tiếng Anh: bộ lọc "Alt bản EN" bị ẩn.', 'isha-media-manage' ),
		);

		// Ảnh theo ngôn ngữ.
		if ( ISHA_IMM_Lang::enabled() ) {
			$lang   = ISHA_IMM_Lang::stats();
			$rows[] = array(
				'label' => __( 'Ảnh riêng cho bản EN', 'isha-media-manage' ),
				/* translators: 1: số ảnh đã ghép, 2: số ảnh đang dùng */
				'value' => sprintf( __( 'Đã ghép %1$s/%2$s ảnh đang dùng', 'isha-media-manage' ), number_format_i18n( $lang['paired'] ), number_format_i18n( $lang['used'] ) ),
				'state' => $lang['paired'] >= $lang['used'] ? self::OK : self::WARN,
				'note'  => __( 'Ảnh chưa có bản EN thì bản tiếng Anh hiện ảnh VI. Ảnh in thẳng URL trong theme (không qua hàm WordPress) không đổi theo ngôn ngữ.', 'isha-media-manage' ),
			);
		}

		// Bảng.
		$missing = array_keys( array_filter( ISHA_IMM_Installer::tables_status(), static function ( $exists ) {
			return ! $exists;
		} ) );
		$rows[] = array(
			'label' => __( 'Bảng dữ liệu của plugin', 'isha-media-manage' ),
			'value' => $missing ? implode( ', ', $missing ) : sprintf( /* translators: %s: phiên bản cấu trúc */ __( 'Đủ (cấu trúc v%s)', 'isha-media-manage' ), ISHA_IMM_Installer::DB_VERSION ),
			'state' => $missing ? self::FAIL : self::OK,
			'note'  => $missing ? __( 'Thiếu bảng: tắt rồi bật lại plugin để tạo lại.', 'isha-media-manage' ) : '',
		);

		// MySQL.
		$db_version = (string) $wpdb->db_version();
		$rows[]     = array(
			'label' => __( 'Phiên bản MySQL/MariaDB', 'isha-media-manage' ),
			'value' => $db_version,
			'state' => version_compare( $db_version, '5.6', '>=' ) ? self::OK : self::WARN,
			'note'  => '',
		);

		return $rows;
	}

	/**
	 * In màn hình.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Bạn không có quyền xem trang này.', 'isha-media-manage' ) );
		}
		$checks   = self::checks();
		$progress = ISHA_IMM_Indexer::progress();
		$jobs     = ISHA_IMM_Jobs::status();
		$labels   = array(
			self::OK   => array( 'isha-status--confirmed', __( 'Đạt', 'isha-media-manage' ) ),
			self::WARN => array( 'isha-status--new', __( 'Lưu ý', 'isha-media-manage' ) ),
			self::FAIL => array( 'isha-status--cancelled', __( 'Thiếu', 'isha-media-manage' ) ),
		);
		$counts = array_count_values( wp_list_pluck( $checks, 'state' ) );
		?>
		<div class="wrap isha-imm-env">
			<h1><?php esc_html_e( 'Kiểm tra môi trường ISHA Media', 'isha-media-manage' ); ?></h1>

			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- chỉ đọc cờ hiển thị thông báo. ?>
			<?php if ( isset( $_GET['isha_imm_reindexed'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Đã xếp việc lập chỉ mục lại toàn bộ. Việc chạy nền và tiếp tục khi bạn mở màn hình ISHA Media.', 'isha-media-manage' ); ?></p></div>
			<?php endif; ?>
			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- chỉ đọc cờ hiển thị thông báo. ?>
			<?php if ( isset( $_GET['isha_imm_saved'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Đã lưu cài đặt.', 'isha-media-manage' ); ?></p></div>
			<?php endif; ?>

			<p>
				<?php
				printf(
					/* translators: 1: số mục đạt, 2: số mục lưu ý, 3: số mục thiếu */
					esc_html__( 'Đạt %1$d · Lưu ý %2$d · Thiếu %3$d.', 'isha-media-manage' ),
					(int) ( isset( $counts[ self::OK ] ) ? $counts[ self::OK ] : 0 ),
					(int) ( isset( $counts[ self::WARN ] ) ? $counts[ self::WARN ] : 0 ),
					(int) ( isset( $counts[ self::FAIL ] ) ? $counts[ self::FAIL ] : 0 )
				);
				?>
			</p>

			<table class="widefat striped isha-imm-env__table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Hạng mục', 'isha-media-manage' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Giá trị', 'isha-media-manage' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Kết quả', 'isha-media-manage' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Ghi chú', 'isha-media-manage' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $checks as $check ) : ?>
						<tr>
							<th scope="row"><?php echo esc_html( $check['label'] ); ?></th>
							<td><?php echo esc_html( $check['value'] ); ?></td>
							<td><span class="isha-status <?php echo esc_attr( $labels[ $check['state'] ][0] ); ?>"><?php echo esc_html( $labels[ $check['state'] ][1] ); ?></span></td>
							<td><?php echo esc_html( $check['note'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<h2><?php esc_html_e( 'Chỉ mục thư viện', 'isha-media-manage' ); ?></h2>
			<p>
				<?php
				printf(
					/* translators: 1: số file đã lập chỉ mục, 2: tổng số file, 3: số việc đang chờ, 4: số việc lỗi */
					esc_html__( 'Đã lập chỉ mục %1$s/%2$s file. Việc đang chờ: %3$s. Việc lỗi: %4$s.', 'isha-media-manage' ),
					esc_html( number_format_i18n( $progress['indexed'] ) ),
					esc_html( number_format_i18n( $progress['total'] ) ),
					esc_html( number_format_i18n( $jobs['pending'] ) ),
					esc_html( number_format_i18n( $jobs['failed'] ) )
				);
				?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<?php wp_nonce_field( self::ACTION ); ?>
				<p>
					<button type="submit" class="button"><?php esc_html_e( 'Lập chỉ mục lại toàn bộ', 'isha-media-manage' ); ?></button>
					<a class="button button-primary" href="<?php echo esc_url( ISHA_IMM_Admin::url() ); ?>"><?php esc_html_e( 'Mở ISHA Media', 'isha-media-manage' ); ?></a>
				</p>
			</form>

			<?php $opt = ISHA_IMM_Settings::all(); ?>
			<h2 id="isha-imm-settings"><?php esc_html_e( 'Cài đặt', 'isha-media-manage' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE ); ?>">
				<?php wp_nonce_field( self::SAVE ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Ảnh riêng cho từng ngôn ngữ', 'isha-media-manage' ); ?></th>
						<td>
							<label for="isha-imm-lang-images"><input type="checkbox" id="isha-imm-lang-images" name="lang_images" value="1" <?php checked( $opt['lang_images'] ); ?>> <?php esc_html_e( 'Bật: mỗi ảnh có thể ghép một bản EN, khách xem bản tiếng Anh sẽ thấy ảnh EN.', 'isha-media-manage' ); ?></label>
							<p class="description"><?php esc_html_e( 'Tắt: hai ngôn ngữ dùng chung ảnh. Tắt không xoá các cặp đã ghép; bật lại là dùng tiếp. Chỉ áp dụng cho ảnh in ra qua hàm WordPress (không áp dụng cho URL ảnh viết thẳng trong theme).', 'isha-media-manage' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Hộp chọn media khi sửa bài', 'isha-media-manage' ); ?></th>
						<td>
							<label for="isha-imm-media-modal"><input type="checkbox" id="isha-imm-media-modal" name="media_modal" value="1" <?php checked( $opt['media_modal'] ); ?>> <?php esc_html_e( 'Thêm tab ISHA Media (thư mục, bộ lọc, tìm không dấu, chịu lỗi gõ) vào hộp chọn ảnh của WordPress, mở mặc định. Tab Thư viện media gốc vẫn còn.', 'isha-media-manage' ); ?></label>
							<p class="description"><?php esc_html_e( 'Nếu sau khi cập nhật WordPress hộp chọn ảnh có lỗi, tắt mục này để dùng lại hộp chọn gốc.', 'isha-media-manage' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="isha-imm-res-low"><?php esc_html_e( 'Độ phân giải thấp: cạnh dài dưới', 'isha-media-manage' ); ?></label></th>
						<td><input type="number" class="small-text" id="isha-imm-res-low" name="res_low" min="100" max="20000" step="1" value="<?php echo esc_attr( (string) $opt['res_low'] ); ?>"> px</td>
					</tr>
					<tr>
						<th scope="row"><label for="isha-imm-res-high"><?php esc_html_e( 'Độ phân giải cao: cạnh dài từ', 'isha-media-manage' ); ?></label></th>
						<td><input type="number" class="small-text" id="isha-imm-res-high" name="res_high" min="101" max="40000" step="1" value="<?php echo esc_attr( (string) $opt['res_high'] ); ?>"> px
							<p class="description"><?php esc_html_e( 'Giữa hai ngưỡng là Vừa. Mặc định 800 và 1920 (Full HD).', 'isha-media-manage' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="isha-imm-zip-sync"><?php esc_html_e( 'Xuất ZIP tạo ngay khi dưới', 'isha-media-manage' ); ?></label></th>
						<td><input type="number" class="small-text" id="isha-imm-zip-sync" name="zip_sync_mb" min="1" max="4096" step="1" value="<?php echo esc_attr( (string) $opt['zip_sync_mb'] ); ?>"> MB
							<p class="description"><?php esc_html_e( 'Lớn hơn mức này thì ZIP được tạo nền và báo khi xong.', 'isha-media-manage' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="isha-imm-zip-max"><?php esc_html_e( 'Dung lượng tối đa một lần xuất ZIP', 'isha-media-manage' ); ?></label></th>
						<td><input type="number" class="small-text" id="isha-imm-zip-max" name="zip_max_mb" min="10" max="4096" step="1" value="<?php echo esc_attr( (string) $opt['zip_max_mb'] ); ?>"> MB
							<p class="description"><?php esc_html_e( 'Giữ dung lượng hosting không bị đầy. File ZIP tự xoá sau 1 giờ.', 'isha-media-manage' ); ?></p></td>
					</tr>
				</table>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Lưu cài đặt', 'isha-media-manage' ); ?></button></p>
			</form>
		</div>
		<?php
	}
}
