<?php
/**
 * Màn hình ISHA Media (Media › ISHA Media), thay màn hình Thư viện mặc định của WordPress.
 *
 * - Media › Thư viện (upload.php không tham số) chuyển thẳng sang ISHA Media. upload.php có tham số (?item=, ?mode=list,
 *   ?isha_imm_classic=1) vẫn mở bình thường, nên "Giao diện cũ" và các link sửa của WordPress không bị ảnh hưởng.
 * - Giao diện là ES module thuần (admin/js/app.js, nạp module con theo nhu cầu), không có bước build.
 * - Tắt việc thay thế: add_filter( 'isha_imm_replace_library', '__return_false' ).
 *
 * @package ISHA_Media_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_IMM_Admin {

	const SLUG          = 'isha-media';
	const CLASSIC_PARAM = 'isha_imm_classic';

	/**
	 * Hook suffix của màn hình (add_submenu_page trả về).
	 *
	 * @var string
	 */
	private static $hook = '';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'load-upload.php', array( __CLASS__, 'maybe_redirect' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * Có thay màn hình Thư viện mặc định không.
	 *
	 * @return bool
	 */
	public static function replaces_library() {
		return (bool) apply_filters( 'isha_imm_replace_library', true );
	}

	/**
	 * URL màn hình ISHA Media.
	 *
	 * @param array $args Tham số thêm vào URL.
	 * @return string
	 */
	public static function url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'upload.php' ) );
	}

	/**
	 * URL giao diện Thư viện cũ của WordPress.
	 *
	 * @return string
	 */
	public static function classic_url() {
		return add_query_arg( self::CLASSIC_PARAM, '1', admin_url( 'upload.php' ) );
	}

	/**
	 * Thêm màn hình vào menu Media (đứng đầu) và đổi mục "Thư viện" gốc thành "Giao diện cũ".
	 */
	public static function menu() {
		self::$hook = (string) add_submenu_page(
			'upload.php',
			__( 'Thư viện media', 'isha-media-manage' ),
			__( 'ISHA Media', 'isha-media-manage' ),
			'upload_files',
			self::SLUG,
			array( __CLASS__, 'render' ),
			0
		);

		if ( ! self::replaces_library() ) {
			return;
		}

		global $submenu;
		if ( empty( $submenu['upload.php'] ) || ! is_array( $submenu['upload.php'] ) ) {
			return;
		}
		foreach ( $submenu['upload.php'] as $key => $item ) {
			if ( isset( $item[2] ) && 'upload.php' === $item[2] ) {
				$submenu['upload.php'][ $key ][0] = __( 'Giao diện cũ', 'isha-media-manage' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
				$submenu['upload.php'][ $key ][2] = 'upload.php?' . self::CLASSIC_PARAM . '=1'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			}
		}
	}

	/**
	 * Media › Thư viện không tham số: chuyển sang ISHA Media.
	 */
	public static function maybe_redirect() {
		if ( ! self::replaces_library() || ! current_user_can( 'upload_files' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- chỉ đọc để quyết định chuyển hướng.
		if ( ! empty( $_GET ) ) {
			return;
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Nạp CSS và ES module chỉ trên màn hình ISHA Media.
	 *
	 * @param string $hook_suffix Màn hình hiện tại.
	 */
	public static function enqueue( $hook_suffix ) {
		if ( '' === self::$hook || $hook_suffix !== self::$hook ) {
			return;
		}

		$css = 'admin/css/media-manage.css';
		wp_enqueue_style( 'isha-imm', ISHA_IMM_URL . $css, array(), self::version( $css ) );

		// Phiên bản = thời điểm sửa mới nhất của mọi file JS: app.js truyền số này cho các module con nạp động.
		if ( function_exists( 'wp_enqueue_script_module' ) ) { // WordPress 6.5+.
			wp_enqueue_script_module( 'isha-imm-app', ISHA_IMM_URL . 'admin/js/app.js', array(), self::js_version() );
		}
	}

	/**
	 * In màn hình. Khung giao diện do app.js dựng; server chỉ in cấu hình và thông báo khi không có JavaScript.
	 */
	public static function render() {
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_die( esc_html__( 'Bạn không có quyền xem thư viện media.', 'isha-media-manage' ) );
		}
		$config = self::config();
		?>
		<div class="wrap isha-imm-wrap">
			<h1 class="screen-reader-text"><?php esc_html_e( 'Thư viện media', 'isha-media-manage' ); ?></h1>
			<div id="isha-imm-app" class="isha-imm" data-state="loading">
				<p class="isha-imm__boot" role="status"><?php esc_html_e( 'Đang mở thư viện…', 'isha-media-manage' ); ?></p>
			</div>
			<noscript>
				<div class="notice notice-warning"><p>
					<?php esc_html_e( 'Thư viện ISHA Media cần JavaScript. Bạn vẫn có thể dùng giao diện cũ:', 'isha-media-manage' ); ?>
					<a href="<?php echo esc_url( self::classic_url() ); ?>"><?php esc_html_e( 'mở Thư viện của WordPress', 'isha-media-manage' ); ?></a>
				</p></div>
			</noscript>
			<script type="application/json" id="isha-imm-config"><?php echo wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ); ?></script>
		</div>
		<?php
	}

	/**
	 * Cấu hình cho app.js (màn hình ISHA Media và tab ISHA Media trong hộp chọn media).
	 *
	 * @return array
	 */
	public static function config() {
		$filters = ISHA_IMM_Saved_Filters::visible();
		return array(
			'rest'       => esc_url_raw( rest_url( ISHA_IMM_REST::NS . '/' ) ),
			'mediaRest'  => esc_url_raw( rest_url( 'wp/v2/media' ) ),
			'nonce'      => wp_create_nonce( 'wp_rest' ),
			'version'    => self::js_version(),
			'locale'     => str_replace( '_', '-', get_user_locale() ),
			'maxUpload'  => (int) wp_max_upload_size(),
			'canUpload'  => current_user_can( 'upload_files' ),
			'canManage'  => current_user_can( 'manage_options' ),
			'canPurge'   => current_user_can( 'edit_others_posts' ),
			'classicUrl' => self::classic_url(),
			'envUrl'     => current_user_can( 'manage_options' ) ? ISHA_IMM_Env_Check::url() : '',
			'status'        => ISHA_IMM_REST::status_payload( ISHA_IMM_Jobs::status() ),
			'folders'       => ISHA_IMM_Folders::all(),
			'uncategorized' => ISHA_IMM_Folders::uncategorized_count(),
			'filterSchema'  => self::filter_schema(),
			'filters'       => $filters,
			'pins'          => ISHA_IMM_Saved_Filters::pins( $filters ),
			'canZip'         => ISHA_IMM_Export::available(),
			'dupes'          => ISHA_IMM_Dupes::counts(),
			'exportVersions' => ISHA_IMM_Export::versions(),
			'altEn'         => array(
				'active' => ISHA_IMM_Translate::active(),
				'at'     => ISHA_IMM_Translate::refreshed_at(),
			),
			'i18n'       => self::strings(),
		);
	}

	/**
	 * Chuỗi giao diện cho JS (tiếng Việt, bọc hàm dịch để thêm bản tiếng Anh sau).
	 *
	 * @return array<string,string>
	 */
	private static function strings() {
		return array(
			'title'           => __( 'Thư viện media', 'isha-media-manage' ),
			'library'         => __( 'Thư viện', 'isha-media-manage' ),
			'allMedia'        => __( 'Tất cả media', 'isha-media-manage' ),
			'byDate'          => __( 'Theo thời gian', 'isha-media-manage' ),
			/* translators: %d: tháng (1-12) */
			'month'           => __( 'Tháng %d', 'isha-media-manage' ),
			'noDates'         => __( 'Chưa có file nào.', 'isha-media-manage' ),
			'navLabel'        => __( 'Điều hướng thư viện', 'isha-media-manage' ),
			'search'          => __( 'Tìm theo tên, Alt, chú thích, mô tả', 'isha-media-manage' ),
			'searchLabel'     => __( 'Tìm kiếm media', 'isha-media-manage' ),
			'typeLabel'       => __( 'Loại file', 'isha-media-manage' ),
			'typeAll'         => __( 'Tất cả', 'isha-media-manage' ),
			'typeImage'       => __( 'Ảnh', 'isha-media-manage' ),
			'typeVideo'       => __( 'Video', 'isha-media-manage' ),
			'typeAudio'       => __( 'Âm thanh', 'isha-media-manage' ),
			'typeDocument'    => __( 'Tài liệu', 'isha-media-manage' ),
			'typeOther'       => __( 'Khác', 'isha-media-manage' ),
			'sortLabel'       => __( 'Sắp xếp', 'isha-media-manage' ),
			'sortDateDesc'    => __( 'Mới nhất', 'isha-media-manage' ),
			'sortDateAsc'     => __( 'Cũ nhất', 'isha-media-manage' ),
			'sortTitle'       => __( 'Tên A–Z', 'isha-media-manage' ),
			'sortSize'        => __( 'Dung lượng lớn nhất', 'isha-media-manage' ),
			'upload'          => __( 'Tải lên', 'isha-media-manage' ),
			/* translators: %s: số file */
			'results'         => __( '%s file', 'isha-media-manage' ),
			'loading'         => __( 'Đang tải…', 'isha-media-manage' ),
			'loadError'       => __( 'Chưa tải được danh sách. Kiểm tra kết nối rồi thử lại.', 'isha-media-manage' ),
			'retry'           => __( 'Thử lại', 'isha-media-manage' ),
			'emptyLibrary'    => __( 'Thư viện chưa có file nào. Bấm "Tải lên" để thêm ảnh, video hoặc tài liệu.', 'isha-media-manage' ),
			'emptyFiltered'   => __( 'Không có file nào khớp với bộ lọc hiện tại.', 'isha-media-manage' ),
			'clearFilters'    => __( 'Bỏ bộ lọc', 'isha-media-manage' ),
			'gridLabel'       => __( 'Danh sách media', 'isha-media-manage' ),
			/* translators: 1: phần trăm, 2: số đã lập chỉ mục, 3: tổng số */
			'indexing'        => __( 'Đang lập chỉ mục thư viện: %1$s%% (%2$s/%3$s). Danh sách sẽ đầy đủ khi xong.', 'isha-media-manage' ),
			'indexDone'       => __( 'Đã lập chỉ mục xong thư viện.', 'isha-media-manage' ),
			'indexFailed'     => __( 'Có việc lập chỉ mục bị lỗi. Xem màn hình Kiểm tra môi trường.', 'isha-media-manage' ),
			'envCheck'        => __( 'Kiểm tra môi trường', 'isha-media-manage' ),
			'classic'         => __( 'Giao diện cũ', 'isha-media-manage' ),
			'close'           => __( 'Đóng', 'isha-media-manage' ),
			'details'         => __( 'Chi tiết file', 'isha-media-manage' ),
			'fieldTitle'      => __( 'Tiêu đề', 'isha-media-manage' ),
			'fieldAlt'        => __( 'Văn bản thay thế (Alt)', 'isha-media-manage' ),
			'fieldAltHelp'    => __( 'Mô tả ngắn nội dung ảnh cho người dùng trình đọc màn hình và công cụ tìm kiếm.', 'isha-media-manage' ),
			'altDefault'      => __( 'Alt đang là tên file (mặc định). Nên viết lại để mô tả nội dung ảnh.', 'isha-media-manage' ),
			'altEmpty'        => __( 'Ảnh chưa có Alt.', 'isha-media-manage' ),
			'fieldCaption'    => __( 'Chú thích', 'isha-media-manage' ),
			'fieldDesc'       => __( 'Mô tả', 'isha-media-manage' ),
			'translateNote'   => __( 'Bản tiếng Anh của Alt và chú thích được dịch trong TranslatePress.', 'isha-media-manage' ),
			'save'            => __( 'Lưu thay đổi', 'isha-media-manage' ),
			'saving'          => __( 'Đang lưu…', 'isha-media-manage' ),
			'saved'           => __( 'Đã lưu.', 'isha-media-manage' ),
			'saveError'       => __( 'Chưa lưu được. Hãy thử lại.', 'isha-media-manage' ),
			'discardConfirm'  => __( 'Bỏ các thay đổi chưa lưu của file đang mở?', 'isha-media-manage' ),
			'readOnly'        => __( 'Bạn chỉ xem được file này. Quyền sửa thuộc về người upload hoặc Biên tập viên.', 'isha-media-manage' ),
			'infoFile'        => __( 'Tên file', 'isha-media-manage' ),
			'infoType'        => __( 'Định dạng', 'isha-media-manage' ),
			'infoSize'        => __( 'Dung lượng', 'isha-media-manage' ),
			'infoDims'        => __( 'Kích thước', 'isha-media-manage' ),
			'infoDate'        => __( 'Ngày tải lên', 'isha-media-manage' ),
			'infoAuthor'      => __( 'Người tải lên', 'isha-media-manage' ),
			'infoParent'      => __( 'Tải lên từ', 'isha-media-manage' ),
			'infoUrl'         => __( 'Đường dẫn file', 'isha-media-manage' ),
			'copy'            => __( 'Sao chép', 'isha-media-manage' ),
			'copied'          => __( 'Đã sao chép đường dẫn.', 'isha-media-manage' ),
			'openFile'        => __( 'Mở file', 'isha-media-manage' ),
			'openEdit'        => __( 'Trang sửa đầy đủ', 'isha-media-manage' ),
			'loadItemError'   => __( 'Chưa mở được file này.', 'isha-media-manage' ),
			'uploadsTitle'    => __( 'Đang tải lên', 'isha-media-manage' ),
			'uploadDone'      => __( 'Xong', 'isha-media-manage' ),
			'uploadFailed'    => __( 'Lỗi', 'isha-media-manage' ),
			/* translators: %s: dung lượng tối đa */
			'uploadTooBig'    => __( 'File vượt giới hạn %s của máy chủ.', 'isha-media-manage' ),
			'uploadError'     => __( 'Máy chủ từ chối file này.', 'isha-media-manage' ),
			/* translators: 1: số file xong, 2: tổng số file */
			'uploadSummary'   => __( 'Đã tải lên %1$s/%2$s file.', 'isha-media-manage' ),
			'dismiss'         => __( 'Ẩn', 'isha-media-manage' ),

			// Giai đoạn 2: thư mục, chọn nhiều, trình chiếu, kéo thả.
			'uncategorized'             => __( 'Chưa phân loại', 'isha-media-manage' ),
			'folders'                   => __( 'Thư mục', 'isha-media-manage' ),
			'folder'                    => __( 'Thư mục', 'isha-media-manage' ),
			'newFolder'                 => __( 'Thư mục mới', 'isha-media-manage' ),
			/* translators: %s: tên thư mục cha */
			'newSubfolderIn'            => __( 'Thư mục con trong "%s"', 'isha-media-manage' ),
			'newSubfolder'              => __( 'Thêm thư mục con', 'isha-media-manage' ),
			'noFolders'                 => __( 'Chưa có thư mục. Bấm + để tạo.', 'isha-media-manage' ),
			'filterFolders'             => __( 'Lọc thư mục', 'isha-media-manage' ),
			'filterPlaceholder'         => __( 'Gõ để lọc', 'isha-media-manage' ),
			'noMatch'                   => __( 'Không có mục nào khớp.', 'isha-media-manage' ),
			/* translators: %s: tên thư mục */
			'toggleFolder'              => __( 'Mở/đóng thư mục %s', 'isha-media-manage' ),
			/* translators: %s: tên thư mục */
			'folderActions'             => __( 'Thao tác với thư mục %s', 'isha-media-manage' ),
			'openFolder'                => __( 'Mở thư mục', 'isha-media-manage' ),
			'rename'                    => __( 'Đổi tên', 'isha-media-manage' ),
			'moveFolder'                => __( 'Di chuyển tới…', 'isha-media-manage' ),
			'delete'                    => __( 'Xoá', 'isha-media-manage' ),
			'folderName'                => __( 'Tên thư mục', 'isha-media-manage' ),
			'renameFolder'              => __( 'Đổi tên thư mục', 'isha-media-manage' ),
			'create'                    => __( 'Tạo', 'isha-media-manage' ),
			'cancel'                    => __( 'Huỷ', 'isha-media-manage' ),
			'nameRequired'              => __( 'Hãy nhập tên.', 'isha-media-manage' ),
			'rootLevel'                 => __( 'Cấp cao nhất', 'isha-media-manage' ),
			/* translators: %s: tên thư mục */
			'moveFolderTitle'           => __( 'Chuyển thư mục "%s" tới', 'isha-media-manage' ),
			/* translators: %s: tên thư mục */
			'deleteFolderTitle'         => __( 'Xoá thư mục "%s"?', 'isha-media-manage' ),
			/* translators: %s: nơi nhận file và thư mục con (thư mục cha hoặc Chưa phân loại) */
			'deleteFolderText'          => __( 'File và thư mục con bên trong sẽ chuyển sang "%s". Không file nào bị xoá.', 'isha-media-manage' ),
			'deleteFolder'              => __( 'Xoá thư mục', 'isha-media-manage' ),
			'folderCreated'             => __( 'Đã tạo thư mục.', 'isha-media-manage' ),
			'folderDeleted'             => __( 'Đã xoá thư mục.', 'isha-media-manage' ),
			'folderMoved'               => __( 'Đã chuyển thư mục.', 'isha-media-manage' ),
			/* translators: 1: số file, 2: tên thư mục */
			'movedTo'                   => __( 'Đã chuyển %1$s file vào "%2$s".', 'isha-media-manage' ),
			'actionError'               => __( 'Chưa thực hiện được. Hãy thử lại.', 'isha-media-manage' ),
			'scopeLabel'                => __( 'Phạm vi', 'isha-media-manage' ),
			'scopeCurrent'              => __( 'Chỉ thư mục này', 'isha-media-manage' ),
			'scopeDeep'                 => __( 'Gồm thư mục con', 'isha-media-manage' ),
			'scopeAll'                  => __( 'Toàn thư viện', 'isha-media-manage' ),
			'selection'                 => __( 'File đang chọn', 'isha-media-manage' ),
			/* translators: %s: số file */
			'selectedCount'             => __( 'Đã chọn %s file', 'isha-media-manage' ),
			'moveTo'                    => __( 'Di chuyển tới thư mục…', 'isha-media-manage' ),
			'clearSelection'            => __( 'Bỏ chọn', 'isha-media-manage' ),
			/* translators: %s: số file */
			'moveItemsTitle'            => __( 'Chuyển %s file vào thư mục', 'isha-media-manage' ),
			'changeFolder'              => __( 'Đổi', 'isha-media-manage' ),
			/* translators: %s: số file */
			'dragCount'                 => __( '%s file', 'isha-media-manage' ),
			/* translators: %s: tên thư mục */
			'dropToUpload'              => __( 'Thả để tải lên "%s"', 'isha-media-manage' ),
			'slideshow'                 => __( 'Xem trình chiếu', 'isha-media-manage' ),
			'prevImage'                 => __( 'Ảnh trước', 'isha-media-manage' ),
			'nextImage'                 => __( 'Ảnh sau', 'isha-media-manage' ),
			/* translators: 1: vị trí ảnh, 2: tổng số ảnh */
			'slideCounter'              => __( '%1$s / %2$s', 'isha-media-manage' ),
			'noImages'                  => __( 'Danh sách đang mở không có ảnh nào để trình chiếu.', 'isha-media-manage' ),
			'emptyFolder'               => __( 'Thư mục trống. Kéo file từ máy tính vào đây hoặc bấm "Tải lên".', 'isha-media-manage' ),
			'emptyUncategorized'        => __( 'Mọi file đều đã nằm trong thư mục.', 'isha-media-manage' ),

			// Giai đoạn 3: sử dụng, dọn dẹp, thùng rác.
			'byContent'                 => __( 'Theo nội dung', 'isha-media-manage' ),
			'cleanup'                   => __( 'Dọn dẹp', 'isha-media-manage' ),
			'unusedView'                => __( 'Không tìm thấy tham chiếu', 'isha-media-manage' ),
			'trashView'                 => __( 'Thùng rác ISHA', 'isha-media-manage' ),
			'siteSettings'              => __( 'Cài đặt site và bản dịch', 'isha-media-manage' ),
			'scanPending'               => __( 'Đang quét nơi sử dụng media lần đầu. Mục này sẽ có dữ liệu khi quét xong.', 'isha-media-manage' ),
			'scanning'                  => __( 'Đang quét nơi sử dụng media…', 'isha-media-manage' ),
			'noUsage'                   => __( 'Chưa có nội dung nào dùng media.', 'isha-media-manage' ),
			/* translators: %s: số bài */
			'findPost'                  => __( 'Tìm trong %s bài…', 'isha-media-manage' ),
			'findPostTitle'             => __( 'Chọn bài viết', 'isha-media-manage' ),
			/* translators: %s: tên trang, loại nội dung hoặc chủ đề */
			'usedInTitle'               => __( 'Dùng trong: %s', 'isha-media-manage' ),
			/* translators: %s: ngày quét */
			'unusedNote'                => __( 'Không thấy file nào trong số này được dùng ở bài viết, trang, chủ đề, cài đặt hay bản dịch (lần quét gần nhất %s). Ảnh viết thẳng trong code theme, email hay mạng xã hội không quét được, nên hãy xem lại trước khi dọn. File đánh dấu "Giữ lại" không hiện ở đây.', 'isha-media-manage' ),
			'rescan'                    => __( 'Quét lại ngay', 'isha-media-manage' ),
			'rescanQueued'              => __( 'Đã bắt đầu quét lại.', 'isha-media-manage' ),
			'trashNote'                 => __( 'File trong thùng rác bị ẩn khỏi thư viện nhưng vẫn còn nguyên trên máy chủ. Sau 30 ngày file tự bị xoá vĩnh viễn.', 'isha-media-manage' ),
			'emptyUnused'               => __( 'Mọi file đều đang được dùng hoặc được giữ lại.', 'isha-media-manage' ),
			'emptyTrash'                => __( 'Thùng rác trống.', 'isha-media-manage' ),
			'emptyUsedIn'               => __( 'Không có file nào.', 'isha-media-manage' ),
			'usedIn'                    => __( 'Đang dùng ở', 'isha-media-manage' ),
			'noReference'               => __( 'Không tìm thấy tham chiếu nào tới file này.', 'isha-media-manage' ),
			/* translators: %s: ngày quét */
			'scannedAt'                 => __( 'Lần quét gần nhất: %s', 'isha-media-manage' ),
			'view'                      => __( 'Xem', 'isha-media-manage' ),
			'keepLabel'                 => __( 'Giữ lại (không đề xuất khi dọn rác)', 'isha-media-manage' ),
			'keptShort'                 => __( 'giữ lại', 'isha-media-manage' ),
			'keptOn'                    => __( 'Đã đánh dấu Giữ lại.', 'isha-media-manage' ),
			'keptOff'                   => __( 'Đã bỏ Giữ lại.', 'isha-media-manage' ),
			'folderKeep'                => __( 'Giữ lại khi dọn rác', 'isha-media-manage' ),
			'folderUnkeep'              => __( 'Bỏ giữ lại', 'isha-media-manage' ),
			'folderKeptOn'              => __( 'File trong thư mục này (và thư mục con) sẽ không được đề xuất dọn.', 'isha-media-manage' ),
			'moveToTrash'               => __( 'Đưa vào thùng rác', 'isha-media-manage' ),
			'cannotTrashUsed'           => __( 'File đang được dùng nên không thể đưa vào thùng rác. Gỡ file khỏi các nơi trên trước.', 'isha-media-manage' ),
			'restore'                   => __( 'Khôi phục', 'isha-media-manage' ),
			'purge'                     => __( 'Xoá vĩnh viễn', 'isha-media-manage' ),
			/* translators: %s: ngày */
			'inTrashSince'              => __( 'Trong thùng rác từ %s.', 'isha-media-manage' ),
			/* translators: %s: số file */
			'trashed'                   => __( 'Đã chuyển %s file vào thùng rác.', 'isha-media-manage' ),
			/* translators: %s: số file */
			'trashSkippedUsed'          => __( '%s file đang được dùng nên giữ nguyên.', 'isha-media-manage' ),
			/* translators: %s: số file */
			'skippedDenied'             => __( '%s file bạn không có quyền xoá.', 'isha-media-manage' ),
			/* translators: %s: số file */
			'restored'                  => __( 'Đã khôi phục %s file.', 'isha-media-manage' ),
			/* translators: %s: số file */
			'purgeTitle'                => __( 'Xoá vĩnh viễn %s file?', 'isha-media-manage' ),
			'purgeText'                 => __( 'File và mọi kích thước thu nhỏ bị xoá khỏi máy chủ. Không thể hoàn tác.', 'isha-media-manage' ),
			/* translators: %s: số file */
			'purged'                    => __( 'Đã xoá vĩnh viễn %s file.', 'isha-media-manage' ),

			// Giai đoạn 4: bộ lọc nâng cao, bộ lọc đã lưu, gợi ý, lịch sử, chịu lỗi gõ.
			'fButton'                   => __( 'Bộ lọc', 'isha-media-manage' ),
			'fTitle'                    => __( 'Bộ lọc nâng cao', 'isha-media-manage' ),
			'fQuick'                    => __( 'Lọc nhanh', 'isha-media-manage' ),
			'fBuilder'                  => __( 'Điều kiện', 'isha-media-manage' ),
			'fBuilderHelp'              => __( 'Mỗi dòng là một điều kiện. Gom điều kiện vào nhóm để kết hợp "tất cả" với "một trong"; bật "Loại trừ" để lấy phần còn lại.', 'isha-media-manage' ),
			'fGroup'                    => __( 'Nhóm điều kiện', 'isha-media-manage' ),
			'fMatch'                    => __( 'Cách kết hợp', 'isha-media-manage' ),
			'fMatchAll'                 => __( 'Khớp tất cả', 'isha-media-manage' ),
			'fMatchAny'                 => __( 'Khớp một trong', 'isha-media-manage' ),
			'fExcludeAll'               => __( 'Loại trừ (lấy file KHÔNG khớp)', 'isha-media-manage' ),
			'fExcludeGroup'             => __( 'Loại trừ nhóm này', 'isha-media-manage' ),
			'fAddCondition'             => __( '+ Điều kiện', 'isha-media-manage' ),
			'fAddGroup'                 => __( '+ Nhóm', 'isha-media-manage' ),
			'fRemoveCondition'          => __( 'Bỏ điều kiện', 'isha-media-manage' ),
			'fRemoveGroup'              => __( 'Bỏ nhóm', 'isha-media-manage' ),
			'fNoConditions'             => __( 'Chưa có điều kiện.', 'isha-media-manage' ),
			'fField'                    => __( 'Trường', 'isha-media-manage' ),
			'fCmp'                      => __( 'Phép so sánh', 'isha-media-manage' ),
			'fValue'                    => __( 'Giá trị', 'isha-media-manage' ),
			'fTo'                       => __( 'Đến', 'isha-media-manage' ),
			'fAnd'                      => __( 'và', 'isha-media-manage' ),
			'fUnit'                     => __( 'Đơn vị', 'isha-media-manage' ),
			/* translators: %s: số ngày */
			'fDays'                     => __( '%s ngày qua', 'isha-media-manage' ),
			'fClearAll'                 => __( 'Xoá tất cả điều kiện', 'isha-media-manage' ),
			'fApply'                    => __( 'Áp dụng', 'isha-media-manage' ),
			'fSave'                     => __( 'Lưu bộ lọc…', 'isha-media-manage' ),
			'fSaveOk'                   => __( 'Lưu', 'isha-media-manage' ),
			/* translators: %s: tên bộ lọc */
			'fUpdateSaved'              => __( 'Cập nhật "%s"', 'isha-media-manage' ),
			/* translators: %s: tên trường */
			'fNeedValue'                => __( 'Hãy nhập giá trị cho "%s".', 'isha-media-manage' ),
			'cmpIs'                     => __( 'là', 'isha-media-manage' ),
			'cmpIsBool'                 => __( 'là', 'isha-media-manage' ),
			'cmpIsNot'                  => __( 'không là', 'isha-media-manage' ),
			'cmpBetween'                => __( 'trong khoảng', 'isha-media-manage' ),
			'cmpContains'               => __( 'chứa', 'isha-media-manage' ),
			'cmpNotContains'            => __( 'không chứa', 'isha-media-manage' ),
			'cmpWithin'                 => __( 'trong vòng', 'isha-media-manage' ),
			'cmpAfter'                  => __( 'từ ngày', 'isha-media-manage' ),
			'cmpBefore'                 => __( 'trước ngày', 'isha-media-manage' ),
			/* translators: 1: giá trị đầu, 2: giá trị cuối */
			'fRange'                    => __( '%1$s – %2$s', 'isha-media-manage' ),
			'fAndJoin'                  => __( ' và ', 'isha-media-manage' ),
			'fOrJoin'                   => __( ' hoặc ', 'isha-media-manage' ),
			/* translators: %s: mô tả điều kiện */
			'fExcluded'                 => __( 'Loại trừ %s', 'isha-media-manage' ),
			/* translators: %s: giá trị */
			'fNot'                      => __( 'không phải %s', 'isha-media-manage' ),
			/* translators: 1: tên trường, 2: từ khoá */
			'fText'                     => __( '%1$s chứa "%2$s"', 'isha-media-manage' ),
			/* translators: 1: tên trường, 2: từ khoá */
			'fTextNot'                  => __( '%1$s không chứa "%2$s"', 'isha-media-manage' ),
			/* translators: 1: tên trường, 2: số ngày */
			'fWithinDays'               => __( '%1$s: %2$s ngày qua', 'isha-media-manage' ),
			'fUnknown'                  => __( 'Điều kiện không còn hỗ trợ', 'isha-media-manage' ),
			'fActive'                   => __( 'Bộ lọc đang áp dụng', 'isha-media-manage' ),
			/* translators: %s: mô tả điều kiện */
			'fRemoveChip'               => __( 'Bỏ điều kiện: %s', 'isha-media-manage' ),
			'fEdit'                     => __( 'Sửa bộ lọc', 'isha-media-manage' ),
			'fClear'                    => __( 'Bỏ bộ lọc', 'isha-media-manage' ),
			/* translators: %s: tên bộ lọc */
			'fSavedName'                => __( 'Bộ lọc "%s":', 'isha-media-manage' ),
			'qImages'                   => __( 'Ảnh', 'isha-media-manage' ),
			'qDocuments'                => __( 'Tài liệu', 'isha-media-manage' ),
			'qSmall'                    => __( 'Dưới 100 KB', 'isha-media-manage' ),
			'qMedium'                   => __( '100–500 KB', 'isha-media-manage' ),
			'qLarge'                    => __( '0,5–2 MB', 'isha-media-manage' ),
			'qHuge'                     => __( 'Trên 2 MB', 'isha-media-manage' ),
			'q7days'                    => __( '7 ngày qua', 'isha-media-manage' ),
			'q30days'                   => __( '30 ngày qua', 'isha-media-manage' ),
			'qLandscape'                => __( 'Ngang', 'isha-media-manage' ),
			'qPortrait'                 => __( 'Dọc', 'isha-media-manage' ),
			'qSquare'                   => __( 'Vuông', 'isha-media-manage' ),
			'qFullHd'                   => __( 'Từ Full HD', 'isha-media-manage' ),
			'qLowRes'                   => __( 'Độ phân giải thấp', 'isha-media-manage' ),
			'qTransparent'              => __( 'Nền trong suốt', 'isha-media-manage' ),
			'qNoAlt'                    => __( 'Thiếu Alt', 'isha-media-manage' ),
			'qNoAltEn'                  => __( 'Thiếu Alt bản EN', 'isha-media-manage' ),
			'qNoCaption'                => __( 'Chưa có chú thích', 'isha-media-manage' ),
			'qUnattached'               => __( 'Chưa gắn với bài', 'isha-media-manage' ),
			'qUsed'                     => __( 'Đang được dùng', 'isha-media-manage' ),
			'qUnused'                   => __( 'Không tìm thấy tham chiếu', 'isha-media-manage' ),
			'savedFilters'              => __( 'Bộ lọc đã lưu', 'isha-media-manage' ),
			'browseFilters'             => __( 'Mở bộ lọc đã lưu…', 'isha-media-manage' ),
			'noPinned'                  => __( 'Chưa ghim bộ lọc nào. Bấm + để chọn.', 'isha-media-manage' ),
			/* translators: %s: tên bộ lọc */
			'savedActions'              => __( 'Thao tác với bộ lọc %s', 'isha-media-manage' ),
			'fOpen'                     => __( 'Mở bộ lọc', 'isha-media-manage' ),
			'fClose'                    => __( 'Tắt bộ lọc', 'isha-media-manage' ),
			'fUnpin'                    => __( 'Bỏ ghim khỏi cột trái', 'isha-media-manage' ),
			'fShareAction'              => __( 'Chia sẻ cho mọi người', 'isha-media-manage' ),
			'fUnshare'                  => __( 'Ngừng chia sẻ', 'isha-media-manage' ),
			'fPreset'                   => __( 'có sẵn', 'isha-media-manage' ),
			/* translators: %s: tên người tạo */
			'fBy'                       => __( 'của %s', 'isha-media-manage' ),
			'fSaveTitle'                => __( 'Lưu bộ lọc', 'isha-media-manage' ),
			'fRenameTitle'              => __( 'Đổi tên bộ lọc', 'isha-media-manage' ),
			'fName'                     => __( 'Tên bộ lọc', 'isha-media-manage' ),
			'fShare'                    => __( 'Chia sẻ cho mọi tài khoản dùng thư viện', 'isha-media-manage' ),
			'fSaved'                    => __( 'Đã lưu và ghim bộ lọc lên cột trái.', 'isha-media-manage' ),
			/* translators: %s: tên bộ lọc */
			'fUpdated'                  => __( 'Đã cập nhật "%s".', 'isha-media-manage' ),
			/* translators: %s: tên bộ lọc */
			'fUnpinned'                 => __( 'Đã bỏ ghim "%s". Mở lại qua nút + ở mục Bộ lọc đã lưu.', 'isha-media-manage' ),
			/* translators: %s: tên bộ lọc */
			'fSharedDone'               => __( 'Mọi tài khoản đã thấy "%s".', 'isha-media-manage' ),
			/* translators: %s: tên bộ lọc */
			'fUnshared'                 => __( '"%s" giờ chỉ mình bạn thấy.', 'isha-media-manage' ),
			/* translators: %s: tên bộ lọc */
			'fDeleteTitle'              => __( 'Xoá bộ lọc "%s"?', 'isha-media-manage' ),
			'fDeleteText'               => __( 'Chỉ xoá bộ lọc đã lưu, không file nào bị ảnh hưởng.', 'isha-media-manage' ),
			'fDeleted'                  => __( 'Đã xoá bộ lọc.', 'isha-media-manage' ),
			'fBroken'                   => __( 'Bộ lọc này dùng điều kiện không còn hỗ trợ. Hãy xoá và tạo lại.', 'isha-media-manage' ),
			/* translators: %s: ngày */
			'altEnAt'                   => __( 'Trạng thái Alt bản EN cập nhật ngày %s.', 'isha-media-manage' ),
			'altEnPending'              => __( 'Trạng thái Alt bản EN chưa được làm mới lần nào.', 'isha-media-manage' ),
			'altEnRefresh'              => __( 'Làm mới ngay', 'isha-media-manage' ),
			'altEnQueued'               => __( 'Đang đối chiếu Alt với từ điển TranslatePress…', 'isha-media-manage' ),
			'suggestLabel'              => __( 'Gợi ý tìm kiếm', 'isha-media-manage' ),
			'suggestTerms'              => __( 'Từ khoá', 'isha-media-manage' ),
			'suggestFolders'            => __( 'Thư mục', 'isha-media-manage' ),
			'suggestPosts'              => __( 'Media của bài', 'isha-media-manage' ),
			/* translators: %s: số file */
			'fileCount'                 => __( '%s file', 'isha-media-manage' ),
			'recentSearches'            => __( 'Tìm gần đây', 'isha-media-manage' ),
			'clearHistory'              => __( 'Xoá lịch sử tìm kiếm', 'isha-media-manage' ),
			/* translators: %s: từ khoá */
			'removeHistory'             => __( 'Xoá "%s" khỏi lịch sử', 'isha-media-manage' ),
			/* translators: %s: từ khoá đã sửa */
			'fuzzyShowing'              => __( 'Không có kết quả khớp đúng, đang hiển thị kết quả cho: %s.', 'isha-media-manage' ),
			/* translators: %s: từ khoá gốc */
			'fuzzyExact'                => __( 'Chỉ tìm đúng "%s"', 'isha-media-manage' ),

			// Giai đoạn 5: đổi tiêu đề, thay file, ảnh theo ngôn ngữ, xuất ZIP.
			'renameBulk'                => __( 'Đổi tiêu đề…', 'isha-media-manage' ),
			'renameOneTitle'            => __( 'Đổi tiêu đề', 'isha-media-manage' ),
			/* translators: %s: số file */
			'renameTitle'               => __( 'Đổi tiêu đề %s file', 'isha-media-manage' ),
			'renameHelp'                => __( 'Chỉ đổi tiêu đề hiển thị. Tên file và đường dẫn giữ nguyên nên không ảnh hưởng chỗ nào đang dùng.', 'isha-media-manage' ),
			'renamePattern'             => __( 'Mẫu tiêu đề', 'isha-media-manage' ),
			'renameDefault'             => __( '{thư mục} – {n}', 'isha-media-manage' ),
			'renameTokens'              => __( 'Chèn:', 'isha-media-manage' ),
			'renameStart'               => __( 'Bắt đầu từ số', 'isha-media-manage' ),
			'renamePad'                 => __( 'Kiểu số', 'isha-media-manage' ),
			'renamePreview'             => __( 'Xem trước', 'isha-media-manage' ),
			/* translators: %s: số file */
			'renameMore'                => __( '… và %s file nữa', 'isha-media-manage' ),
			'renamePatternRequired'     => __( 'Hãy nhập mẫu tiêu đề.', 'isha-media-manage' ),
			'renameApply'               => __( 'Đổi tiêu đề', 'isha-media-manage' ),
			/* translators: %s: số file */
			'renamed'                   => __( 'Đã đổi tiêu đề %s file.', 'isha-media-manage' ),
			/* translators: %s: số file */
			'renameDenied'              => __( '%s file bạn không có quyền sửa nên giữ nguyên.', 'isha-media-manage' ),
			'replaceTitle'              => __( 'Thay file', 'isha-media-manage' ),
			/* translators: %s: định dạng (JPG, PNG…) */
			'replaceHelp'               => __( 'Thay bằng file %s khác, giữ nguyên ID và đường dẫn: mọi chỗ đang dùng tự hiện file mới.', 'isha-media-manage' ),
			'replaceFile'               => __( 'Thay file…', 'isha-media-manage' ),
			/* translators: %s: tên file mới */
			'replaceConfirmTitle'       => __( 'Thay bằng "%s"?', 'isha-media-manage' ),
			'replaceConfirmText'        => __( 'Bản hiện tại được giữ 30 ngày để khôi phục.', 'isha-media-manage' ),
			/* translators: 1: kích thước cũ, 2: kích thước mới */
			'replaceRatioWarn'          => __( 'Lưu ý: tỉ lệ khung khác ảnh cũ (%1$s → %2$s), bố cục chỗ đang dùng có thể bị lệch.', 'isha-media-manage' ),
			/* translators: %s: số nơi */
			'replaceUsedNote'           => __( 'File đang được dùng ở %s nơi và sẽ đổi ngay ở tất cả. Nếu site có plugin cache hoặc CDN, hãy xoá cache sau khi thay.', 'isha-media-manage' ),
			/* translators: %s: định dạng */
			'replaceWrongType'          => __( 'Chỉ thay được bằng file %s. Khác định dạng sẽ đổi đường dẫn: hãy tải lên thành file mới.', 'isha-media-manage' ),
			'replacing'                 => __( 'Đang thay file…', 'isha-media-manage' ),
			'replaced'                  => __( 'Đã thay file. Bản cũ giữ 30 ngày trong mục Thay file.', 'isha-media-manage' ),
			'oldVersions'               => __( 'Bản trước đây', 'isha-media-manage' ),
			'versionsNote'              => __( 'Mỗi bản giữ 30 ngày rồi tự xoá.', 'isha-media-manage' ),
			'restoreVersion'            => __( 'Khôi phục bản này', 'isha-media-manage' ),
			'restoreVersionTitle'       => __( 'Khôi phục bản cũ?', 'isha-media-manage' ),
			'restoreVersionText'        => __( 'File hiện tại được giữ lại thành một bản cũ, nên bạn vẫn đổi lại được.', 'isha-media-manage' ),
			'versionRestored'           => __( 'Đã khôi phục bản cũ.', 'isha-media-manage' ),
			'langTitle'                 => __( 'Ảnh theo ngôn ngữ', 'isha-media-manage' ),
			'langDisabled'              => __( 'Tính năng ảnh riêng cho từng ngôn ngữ đang tắt (bật ở màn hình Kiểm tra môi trường). Các cặp đã ghép vẫn được giữ.', 'isha-media-manage' ),
			'langIsVariantOf'           => __( 'Ảnh này là bản EN của:', 'isha-media-manage' ),
			'langEmpty'                 => __( 'Chưa có bản EN: bản tiếng Anh đang hiện ảnh VI.', 'isha-media-manage' ),
			'langPick'                  => __( 'Chọn ảnh EN…', 'isha-media-manage' ),
			'langChange'                => __( 'Đổi ảnh EN…', 'isha-media-manage' ),
			'langUnpair'                => __( 'Bỏ ghép', 'isha-media-manage' ),
			'langHelp'                  => __( 'Kéo một thẻ ảnh từ lưới vào ô EN, hoặc bấm Chọn ảnh EN.', 'isha-media-manage' ),
			/* translators: %s: tiêu đề ảnh EN */
			'langPairedNote'            => __( 'Khách xem bản tiếng Anh sẽ thấy "%s" thay cho ảnh này.', 'isha-media-manage' ),
			'langPickTitle'             => __( 'Chọn ảnh bản EN', 'isha-media-manage' ),
			'langPaired'                => __( 'Đã ghép ảnh bản EN.', 'isha-media-manage' ),
			'langUnpaired'              => __( 'Đã bỏ ghép ảnh bản EN.', 'isha-media-manage' ),
			'exportZip'                 => __( 'Xuất ZIP…', 'isha-media-manage' ),
			/* translators: %s: số file */
			'zipTitle'                  => __( 'Xuất %s file thành ZIP', 'isha-media-manage' ),
			'zipVersion'                => __( 'Lấy bản', 'isha-media-manage' ),
			'zipStructure'              => __( 'Giữ cấu trúc thư mục', 'isha-media-manage' ),
			'zipNote'                   => __( 'File ZIP tự xoá khỏi máy chủ sau 1 giờ.', 'isha-media-manage' ),
			'zipCreate'                 => __( 'Tạo ZIP', 'isha-media-manage' ),
			'zipWorking'                => __( 'Đang tạo ZIP…', 'isha-media-manage' ),
			/* translators: 1: số file đã nén, 2: tổng số file */
			'zipProgress'               => __( 'Đang tạo ZIP: %1$s/%2$s file…', 'isha-media-manage' ),
			/* translators: 1: số file, 2: dung lượng */
			'zipReady'                  => __( 'ZIP đã sẵn sàng (%1$s file, %2$s). Đang tải về…', 'isha-media-manage' ),
			'zipFailed'                 => __( 'Không tạo được ZIP. Hãy thử lại.', 'isha-media-manage' ),

			// Giai đoạn 6: file trùng, kiểm tra trùng lúc upload.
			'dupesView'                 => __( 'File trùng lặp', 'isha-media-manage' ),
			/* translators: 1: số nhóm, 2: số file thừa */
			'dupeSummary'               => __( '%1$s nhóm · %2$s file thừa', 'isha-media-manage' ),
			'dupesIntro'                => __( 'Chọn file giữ lại trong mỗi nhóm rồi gộp: chỗ đang dùng các file kia (ảnh đại diện, field ACF, dữ liệu ISHA, cài đặt site, ảnh bản EN) chuyển sang file giữ lại. Không file nào bị xoá ngay: file hết tham chiếu vào Thùng rác ISHA 30 ngày.', 'isha-media-manage' ),
			'dupesEmpty'                => __( 'Không có file trùng nào chưa xử lý.', 'isha-media-manage' ),
			'dupesMore'                 => __( 'Xem thêm nhóm', 'isha-media-manage' ),
			'dupeExact'                 => __( 'Giống hệt', 'isha-media-manage' ),
			/* translators: %s: số bit khác nhau */
			'dupeVisual'                => __( 'Giống về hình (khác %s bit)', 'isha-media-manage' ),
			/* translators: %s: số file */
			'dupeCount'                 => __( '%s file', 'isha-media-manage' ),
			/* translators: %s: tên file */
			'dupeOpen'                  => __( 'Xem chi tiết %s', 'isha-media-manage' ),
			'dupeKeepThis'              => __( 'Giữ file này', 'isha-media-manage' ),
			'dupeSuggested'             => __( 'Nên giữ', 'isha-media-manage' ),
			/* translators: %s: số nơi */
			'dupeUsage'                 => __( 'Đang dùng ở %s nơi', 'isha-media-manage' ),
			'dupeUnused'                => __( 'Không tìm thấy tham chiếu', 'isha-media-manage' ),
			'dupeUsageUnknown'          => __( 'Chưa quét sử dụng', 'isha-media-manage' ),
			'dupeNoAlt'                 => __( 'Thiếu Alt', 'isha-media-manage' ),
			'dupeMerge'                 => __( 'Giữ file đã chọn, gộp các file còn lại', 'isha-media-manage' ),
			'dupeCompare'               => __( 'So sánh', 'isha-media-manage' ),
			'dupeIgnore'                => __( 'Không phải trùng', 'isha-media-manage' ),
			'dupeIgnored'               => __( 'Đã đánh dấu không phải trùng. Nhóm này không hiện lại.', 'isha-media-manage' ),
			'dupePickKeep'              => __( 'Hãy chọn file giữ lại.', 'isha-media-manage' ),
			/* translators: %s: tên file giữ lại */
			'dupeMergeTitle'            => __( 'Giữ "%s" và gộp các file còn lại?', 'isha-media-manage' ),
			'dupeMergeText'             => __( 'Tham chiếu dạng ID chuyển sang file giữ lại. File còn được chèn bằng đường dẫn trong nội dung bài sẽ ở lại thư viện, kèm danh sách bài cần sửa tay. Hoàn tác được.', 'isha-media-manage' ),
			/* translators: 1: số chỗ đã đổi, 2: số file vào thùng rác */
			'dupeMerged'                => __( 'Đã đổi %1$s chỗ tham chiếu, %2$s file vào Thùng rác ISHA.', 'isha-media-manage' ),
			'dupeMergedShort'           => __( 'Đã gộp nhóm trùng.', 'isha-media-manage' ),
			/* translators: %s: tên file */
			'dupeManual'                => __( '"%s" còn được chèn bằng đường dẫn ở các nơi sau, cần sửa tay:', 'isha-media-manage' ),
			'dupeUndo'                  => __( 'Hoàn tác', 'isha-media-manage' ),
			'dupeUndone'                => __( 'Đã hoàn tác lần gộp.', 'isha-media-manage' ),
			'compareWith'               => __( 'So với', 'isha-media-manage' ),
			'compareSlider'             => __( 'Kéo để so hai ảnh', 'isha-media-manage' ),
			'compareShowA'              => __( 'Xem ảnh giữ lại', 'isha-media-manage' ),
			'compareShowB'              => __( 'Xem ảnh kia', 'isha-media-manage' ),
			/* translators: 1: ảnh trái, 2: kích thước, 3: ảnh phải, 4: kích thước */
			'compareCaption'            => __( 'Trái: %1$s (%2$s) · Phải: %3$s (%4$s)', 'isha-media-manage' ),
			'uploadChecking'            => __( 'Đang kiểm tra trùng…', 'isha-media-manage' ),
			'uploadSkipped'             => __( 'Đã bỏ qua', 'isha-media-manage' ),
			/* translators: %s: tên file cũ */
			'uploadUsedOld'             => __( 'Dùng file cũ: %s', 'isha-media-manage' ),
			/* translators: %s: tên file cũ */
			'uploadReplaced'            => __( 'Đã ghi đè lên: %s', 'isha-media-manage' ),
			'dupExactTitle'             => __( 'Ảnh này đã có trong thư viện', 'isha-media-manage' ),
			/* translators: 1: tên file đang tải, 2: tên file đã có */
			'dupExactText'              => __( '"%1$s" giống hệt "%2$s" đã có. Dùng file cũ để thư viện không bị trùng.', 'isha-media-manage' ),
			'dupNameTitle'              => __( 'Đã có file cùng tên', 'isha-media-manage' ),
			/* translators: 1: tên file đang tải, 2: tên file đã có */
			'dupNameText'               => __( '"%1$s" trùng tên với "%2$s" nhưng nội dung khác. Ghi đè lên file cũ thì mọi chỗ đang dùng hiện ảnh mới (bản cũ giữ 30 ngày); tải lên thành file mới thì WordPress đặt tên có thêm số.', 'isha-media-manage' ),
			'dupUseOld'                 => __( 'Dùng ảnh cũ', 'isha-media-manage' ),
			'dupUploadAnyway'           => __( 'Vẫn tải lên', 'isha-media-manage' ),
			'dupReplaceOld'             => __( 'Ghi đè lên ảnh cũ', 'isha-media-manage' ),
			'dupUploadNew'              => __( 'Tải lên thành file mới', 'isha-media-manage' ),
			'dupSkip'                   => __( 'Bỏ qua', 'isha-media-manage' ),
			'dupRemember'               => __( 'Làm như vậy với các file trùng còn lại trong lượt này', 'isha-media-manage' ),
		);
	}

	/**
	 * Lược đồ bộ lọc nâng cao cho query builder. Lựa chọn enum gửi dạng cặp [giá trị, nhãn] để giữ thứ tự
	 * (đối tượng JS tự sắp xếp khoá dạng số, vd ID người dùng).
	 *
	 * @return array
	 */
	private static function filter_schema() {
		$fields = array();
		foreach ( ISHA_IMM_Filter_Tree::fields() as $key => $def ) {
			if ( isset( $def['options'] ) ) {
				$pairs = array();
				foreach ( $def['options'] as $value => $label ) {
					$pairs[] = array( (string) $value, (string) $label );
				}
				$def['options'] = $pairs;
			}
			$fields[ $key ] = $def;
		}
		return array(
			'fields'        => $fields,
			'groups'        => ISHA_IMM_Filter_Tree::groups(),
			'maxDepth'      => ISHA_IMM_Filter_Tree::MAX_DEPTH,
			'maxConditions' => ISHA_IMM_Filter_Tree::MAX_CONDITIONS,
		);
	}

	/**
	 * Phiên bản file theo filemtime (không có file thì dùng phiên bản plugin).
	 *
	 * @param string $relative Đường dẫn tương đối từ thư mục plugin.
	 * @return string
	 */
	public static function version( $relative ) {
		$path = ISHA_IMM_DIR . $relative;
		return is_file( $path ) ? (string) filemtime( $path ) : ISHA_IMM_VERSION;
	}

	/**
	 * Phiên bản chung của các ES module: filemtime lớn nhất trong admin/js (đệ quy).
	 *
	 * @return string
	 */
	public static function js_version() {
		static $version = null;
		if ( null !== $version ) {
			return $version;
		}
		$latest = 0;
		$dir    = ISHA_IMM_DIR . 'admin/js';
		if ( is_dir( $dir ) ) {
			$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
			foreach ( $files as $file ) {
				if ( $file->isFile() && 'js' === strtolower( $file->getExtension() ) ) {
					$latest = max( $latest, (int) $file->getMTime() );
				}
			}
		}
		$version = $latest ? (string) $latest : ISHA_IMM_VERSION;
		return $version;
	}
}
