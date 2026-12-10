<?php
/**
 * Trang Cài đặt › ISHA Menu: trình chỉnh sửa kéo thả.
 *
 * Dữ liệu cho JS: menu gốc của request hiện tại (ảnh chụp, trước khi áp cấu hình) và cấu hình đang lưu trong DB.
 * Giao diện: admin/views/editor.php + assets/js/editor.js (ES5, SortableJS tự host), assets/css/editor.css.
 *
 * @package ISHA_Menu_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_Menu_Admin_Page {

	const SLUG = 'isha-menu-manage';

	/** id của chính trang này trong cây (không được ẩn ở giai đoạn 3). */
	const SELF_ID = 'options-general.php|isha-menu-manage';

	/**
	 * Hook suffix của trang.
	 *
	 * @var string
	 */
	private static $hook = '';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ), 100 );
		add_filter( 'plugin_action_links_' . plugin_basename( ISHA_MENU_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * URL trang.
	 *
	 * @param array $args Tham số thêm.
	 * @return string
	 */
	public static function url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'options-general.php' ) );
	}

	public static function menu() {
		self::$hook = (string) add_submenu_page(
			'options-general.php',
			__( 'ISHA Menu', 'isha-menu-manage' ),
			__( 'ISHA Menu', 'isha-menu-manage' ),
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Link "Cấu hình" ở danh sách plugin.
	 *
	 * @param array $links Link có sẵn.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Cấu hình', 'isha-menu-manage' ) . '</a>' );
		return $links;
	}

	/**
	 * Nạp tài nguyên chỉ trên trang này.
	 *
	 * @param string $hook Hook suffix hiện tại.
	 */
	public static function enqueue( $hook ) {
		if ( '' === self::$hook || $hook !== self::$hook ) {
			return;
		}
		$files = array(
			'vendor' => 'assets/vendor/sortable/Sortable.min.js',
			'js'     => 'assets/js/editor.js',
			'css'    => 'assets/css/editor.css',
		);
		foreach ( $files as $file ) {
			if ( ! is_file( ISHA_MENU_DIR . $file ) ) {
				return;
			}
		}

		$deps = wp_style_is( 'isha-admin', 'registered' ) ? array( 'isha-admin', 'dashicons' ) : array( 'dashicons' );
		wp_enqueue_style( 'isha-menu-editor', ISHA_MENU_URL . $files['css'], $deps, (string) filemtime( ISHA_MENU_DIR . $files['css'] ) );
		wp_enqueue_script( 'isha-menu-sortable', ISHA_MENU_URL . $files['vendor'], array(), '1.15.6', true );
		wp_enqueue_script( 'isha-menu-editor', ISHA_MENU_URL . $files['js'], array( 'isha-menu-sortable' ), (string) filemtime( ISHA_MENU_DIR . $files['js'] ), true );
		wp_add_inline_script( 'isha-menu-editor', 'window.ishaMenuEditor = ' . wp_json_encode( self::data() ) . ';', 'before' );
	}

	/**
	 * Dữ liệu khởi tạo cho editor.js.
	 *
	 * @return array
	 */
	private static function data() {
		$original = ISHA_Menu_Collector::original();
		if ( null !== $original ) {
			$items = ISHA_Menu_Collector::snapshot( $original['menu'], $original['submenu'] );
		} else {
			$stored = get_option( ISHA_Menu_Collector::SNAPSHOT_OPTION );
			$items  = is_array( $stored ) && isset( $stored['items'] ) ? $stored['items'] : array();
		}

		$config = ISHA_Menu_Config::stored();

		return array(
			'items'    => $items,
			'tree'     => $config['tree'],
			'adminbar' => (object) $config['adminbar'],
			'adminbarNodes' => ISHA_Menu_Adminbar::editor_nodes( $config['adminbar'] ),
			'selfId'   => self::SELF_ID,
			'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( ISHA_Menu_Ajax::NONCE ),
			'safeUrl'  => self::url( array( ISHA_Menu_Safe_Mode::PARAM => '1' ) ),
			'filtered' => has_filter( 'isha_menu_config' ) ? true : false,
			'icons'    => self::dashicons(),
			'roles'    => self::roles(),
			'revisions' => self::revisions(),
			'export'   => array(
				'plugin'   => 'isha-menu-manage',
				'version'  => ISHA_MENU_VERSION,
				'site'     => home_url( '/' ),
				'filename' => 'isha-menu-' . sanitize_title( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) . '-' . gmdate( 'Y-m-d' ) . '.json',
			),
			'i18n'     => array(
				'newGroup'      => __( 'Nhóm mới', 'isha-menu-manage' ),
				'group'         => __( 'Nhóm', 'isha-menu-manage' ),
				'menu'          => __( 'Menu', 'isha-menu-manage' ),
				'sub'           => __( 'Menu con', 'isha-menu-manage' ),
				'badgeNew'      => __( 'Mới', 'isha-menu-manage' ),
				'badgeOrphan'   => __( 'Không còn tồn tại', 'isha-menu-manage' ),
				'badgeRenamed'  => __( 'Đã đổi tên', 'isha-menu-manage' ),
				'original'      => __( 'Tên gốc', 'isha-menu-manage' ),
				'saving'        => __( 'Đang lưu…', 'isha-menu-manage' ),
				'saved'         => __( 'Đã lưu. Đang tải lại để áp menu mới…', 'isha-menu-manage' ),
				'saveError'     => __( 'Chưa lưu được. Kiểm tra kết nối rồi thử lại.', 'isha-menu-manage' ),
				'unsaved'       => __( 'Có thay đổi chưa lưu', 'isha-menu-manage' ),
				'noChanges'     => __( 'Không có thay đổi', 'isha-menu-manage' ),
				'confirmReset'  => __( 'Đưa menu admin và thanh admin về mặc định của WordPress? Cấu hình hiện tại được giữ trong danh sách phiên bản để khôi phục lại khi cần.', 'isha-menu-manage' ),
				'confirmDiscard' => __( 'Bỏ mọi thay đổi chưa lưu?', 'isha-menu-manage' ),
				'resetDone'     => __( 'Đã khôi phục mặc định. Đang tải lại…', 'isha-menu-manage' ),
				'removeOrphan'  => __( 'Xoá khỏi cấu hình', 'isha-menu-manage' ),
				'deleteGroup'   => __( 'Xoá nhóm (giữ các menu bên trong)', 'isha-menu-manage' ),
				'separator'     => __( 'Đường kẻ', 'isha-menu-manage' ),
				'sepHelp'       => __( 'Đường kẻ phân cách các menu ở cấp gốc. Kéo để đổi chỗ; xoá khi không cần.', 'isha-menu-manage' ),
				'deleteSeparator' => __( 'Xoá đường kẻ', 'isha-menu-manage' ),
				'restoreName'   => __( 'Dùng tên gốc', 'isha-menu-manage' ),
				'noResults'     => __( 'Không có menu nào khớp.', 'isha-menu-manage' ),
				'selectHint'    => __( 'Chọn một mục bên trái để đổi tên, đổi icon. Kéo thả để sắp xếp; kéo một menu vào trong menu khác để biến nó thành menu con.', 'isha-menu-manage' ),
				'emptyGroup'    => __( 'Kéo menu vào đây', 'isha-menu-manage' ),
				'iconKeep'      => __( 'Icon gốc', 'isha-menu-manage' ),
				'iconSvgBad'    => __( 'Mã SVG không hợp lệ hoặc có nội dung không an toàn (script, liên kết ngoài…).', 'isha-menu-manage' ),
				'moved'         => __( 'Đã chuyển', 'isha-menu-manage' ),
				'cantNest'      => __( 'Menu đang có menu con nên không đặt vào trong menu khác được.', 'isha-menu-manage' ),
				'filtered'      => __( 'Đang có code dùng filter isha_menu_config (ví dụ file thử nghiệm trong mu-plugins): sidebar có thể khác cấu hình đang sửa ở đây.', 'isha-menu-manage' ),
				'iconLabel'     => __( 'Icon', 'isha-menu-manage' ),
				'iconCustom'    => __( 'Tên dashicons-… hoặc mã SVG', 'isha-menu-manage' ),
				'apply'         => __( 'Áp dụng', 'isha-menu-manage' ),
				'nameLabel'     => __( 'Tên hiển thị', 'isha-menu-manage' ),
				'groupName'     => __( 'Tên nhóm', 'isha-menu-manage' ),
				'orphanHelp'    => __( 'Plugin tạo menu này đã bị tắt hoặc gỡ. Cấu hình của mục vẫn được giữ để dùng lại khi plugin bật lại.', 'isha-menu-manage' ),
				'newHelp'       => __( 'Menu mới xuất hiện sau lần lưu trước (thường do cài plugin). Hãy đặt nó vào đúng chỗ rồi Lưu.', 'isha-menu-manage' ),
				'items'         => __( 'mục', 'isha-menu-manage' ),
				'dragHandle'    => __( 'Kéo để di chuyển', 'isha-menu-manage' ),
				'hideLabel'     => __( 'Ẩn với vai trò', 'isha-menu-manage' ),
				'allRoles'      => __( 'Tất cả', 'isha-menu-manage' ),
				'abVisible'     => __( 'Hiện với mọi người', 'isha-menu-manage' ),
				'abHiddenFor'   => __( 'Ẩn với: %s', 'isha-menu-manage' ),
				'abChoose'      => __( 'Chọn vai trò', 'isha-menu-manage' ),
				'abDone'        => __( 'Xong', 'isha-menu-manage' ),
				'abAdmin'       => __( 'Trong admin', 'isha-menu-manage' ),
				'abFront'       => __( 'Ngoài site', 'isha-menu-manage' ),
				'abRevision'    => __( '%d mục thanh admin', 'isha-menu-manage' ),
				'abMissing'     => __( 'Chưa thấy trên thanh admin', 'isha-menu-manage' ),
				'abEmpty'       => __( 'Chưa có danh sách mục. Tải lại một trang admin (và xem ngoài site một lần) để ISHA Menu ghi nhận các mục của thanh admin.', 'isha-menu-manage' ),
				'importAdminbar' => __( 'Thanh admin: %d mục được ẩn theo vai trò.', 'isha-menu-manage' ),
				'exportDirty'   => __( 'Hãy Lưu trước khi xuất: tệp xuất là cấu hình đã lưu.', 'isha-menu-manage' ),
				'exportEmpty'   => __( 'Chưa có cấu hình nào được lưu để xuất.', 'isha-menu-manage' ),
				'importBad'     => __( 'Tệp không đọc được hoặc không phải tệp cấu hình ISHA Menu.', 'isha-menu-manage' ),
				'importSummary' => __( 'Tệp có %1$d nhóm, %2$d mục menu. Khớp với site này: %3$d mục; không có trên site này: %4$d mục (được giữ dạng "Không còn tồn tại").', 'isha-menu-manage' ),
				'importFrom'    => __( 'Xuất từ: %s', 'isha-menu-manage' ),
				'importApply'   => __( 'Nhập và áp dụng', 'isha-menu-manage' ),
				'importCancel'  => __( 'Huỷ', 'isha-menu-manage' ),
				'importDone'    => __( 'Đã nhập. Đang tải lại…', 'isha-menu-manage' ),
				'importDirty'   => __( 'Nhập sẽ bỏ các thay đổi chưa lưu trong trình chỉnh sửa. Tiếp tục?', 'isha-menu-manage' ),
				'restore'       => __( 'Khôi phục', 'isha-menu-manage' ),
				'restoreDone'   => __( 'Đã khôi phục. Đang tải lại…', 'isha-menu-manage' ),
				'restoreDirty'  => __( 'Khôi phục sẽ bỏ các thay đổi chưa lưu trong trình chỉnh sửa. Tiếp tục?', 'isha-menu-manage' ),
				'noRevisions'   => __( 'Chưa có phiên bản nào. Mỗi lần Lưu, Nhập hoặc Khôi phục, cấu hình trước đó được giữ lại ở đây (tối đa 5 bản).', 'isha-menu-manage' ),
				'allRolesHelp'  => __( 'Ẩn với mọi người dùng, kể cả vai trò tạo sau này.', 'isha-menu-manage' ),
				'hideHelp'      => __( 'Mục bị ẩn khỏi menu và bị chặn khi mở thẳng bằng URL. Người có nhiều vai trò chỉ bị ẩn khi mọi vai trò của họ đều được chọn.', 'isha-menu-manage' ),
				'hideGroupHelp' => __( 'Ẩn nhóm là ẩn mọi menu trong nhóm.', 'isha-menu-manage' ),
				'hideMenuHelp'  => __( 'Ẩn menu là ẩn luôn các menu con bên dưới.', 'isha-menu-manage' ),
				'selfNote'      => __( 'Trang ISHA Menu luôn hiện với người có quyền quản trị cài đặt, để không tự khoá mình khỏi trình chỉnh sửa.', 'isha-menu-manage' ),
				'containsSelf'  => __( 'Mục này chứa trang ISHA Menu nên vẫn hiện với người có quyền quản trị cài đặt dù có chọn ẩn.', 'isha-menu-manage' ),
				'dashboardNote' => __( 'Bảng tin là trang đích sau khi đăng nhập: ẩn khỏi menu được nhưng không bị chặn khi mở bằng URL.', 'isha-menu-manage' ),
				'badgeHidden'   => __( 'Ẩn', 'isha-menu-manage' ),
				'badgeSoft'     => __( 'chỉ trên menu', 'isha-menu-manage' ),
				'softLabel'     => __( 'Chỉ ẩn trên menu', 'isha-menu-manage' ),
				'softHelp'      => __( 'Không hiện trên sidebar nhưng vẫn mở được bằng URL và tìm kiếm trang. Chỉ có tác dụng khi đã chọn vai trò ở trên.', 'isha-menu-manage' ),
				'underHidden'   => __( 'Đang bị ẩn theo mục cha', 'isha-menu-manage' ),
			),
		);
	}

	/**
	 * Danh sách phiên bản cho giao diện (không gửi cả cấu hình, chỉ thông tin hiển thị).
	 *
	 * @return array
	 */
	private static function revisions() {
		$kinds = array(
			'save'    => __( 'Trước khi lưu', 'isha-menu-manage' ),
			'import'  => __( 'Trước khi nhập JSON', 'isha-menu-manage' ),
			'restore' => __( 'Trước khi khôi phục', 'isha-menu-manage' ),
			'reset'   => __( 'Trước khi khôi phục mặc định', 'isha-menu-manage' ),
		);
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$out    = array();
		foreach ( ISHA_Menu_Revisions::all() as $i => $rev ) {
			$user  = $rev['user'] ? get_userdata( $rev['user'] ) : false;
			$stats = ISHA_Menu_Revisions::stats( $rev['config'] );
			$out[] = array(
				'index'  => $i,
				'when'   => $rev['time'] ? wp_date( $format, $rev['time'] ) : '',
				'who'    => $user ? $user->display_name : '',
				'kind'   => isset( $kinds[ $rev['kind'] ] ) ? $kinds[ $rev['kind'] ] : $rev['kind'],
				'groups' => $stats['groups'],
				'items'  => $stats['items'],
				'adminbar' => $stats['adminbar'],
			);
		}
		return $out;
	}

	/**
	 * Vai trò của site (slug, tên đã dịch).
	 *
	 * @return array
	 */
	private static function roles() {
		$out = array();
		if ( ! function_exists( 'wp_roles' ) ) {
			return $out;
		}
		foreach ( wp_roles()->get_names() as $slug => $name ) {
			$out[] = array(
				'slug' => (string) $slug,
				'name' => translate_user_role( $name ),
			);
		}
		return $out;
	}

	/**
	 * Bộ icon Dashicons gợi ý (người dùng vẫn nhập được tên dashicons-* bất kỳ).
	 *
	 * @return string[]
	 */
	private static function dashicons() {
		return array(
			'dashicons-dashboard', 'dashicons-admin-home', 'dashicons-admin-post', 'dashicons-media-text', 'dashicons-media-document',
			'dashicons-admin-page', 'dashicons-admin-media', 'dashicons-format-gallery', 'dashicons-format-image', 'dashicons-images-alt2',
			'dashicons-calendar', 'dashicons-calendar-alt', 'dashicons-clock', 'dashicons-email', 'dashicons-email-alt',
			'dashicons-phone', 'dashicons-format-chat', 'dashicons-admin-comments', 'dashicons-megaphone', 'dashicons-groups',
			'dashicons-admin-users', 'dashicons-businessperson', 'dashicons-id', 'dashicons-heart', 'dashicons-star-filled',
			'dashicons-awards', 'dashicons-tickets-alt', 'dashicons-money-alt', 'dashicons-cart', 'dashicons-products',
			'dashicons-store', 'dashicons-location', 'dashicons-building', 'dashicons-palmtree', 'dashicons-admin-site-alt3',
			'dashicons-translation', 'dashicons-info-outline', 'dashicons-shield', 'dashicons-lock', 'dashicons-visibility',
			'dashicons-admin-appearance', 'dashicons-art', 'dashicons-admin-customizer', 'dashicons-layout', 'dashicons-grid-view',
			'dashicons-list-view', 'dashicons-category', 'dashicons-tag', 'dashicons-admin-links', 'dashicons-share',
			'dashicons-chart-bar', 'dashicons-chart-line', 'dashicons-analytics', 'dashicons-search', 'dashicons-filter',
			'dashicons-admin-plugins', 'dashicons-admin-tools', 'dashicons-admin-generic', 'dashicons-admin-settings', 'dashicons-database',
			'dashicons-cloud', 'dashicons-backup', 'dashicons-update', 'dashicons-trash', 'dashicons-feedback',
		);
	}

	/**
	 * In trang.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		include ISHA_MENU_DIR . 'admin/views/editor.php';
	}
}
