<?php
/**
 * Plugin Name:       ISHA Menu Manage
 * Description:       Quản lý menu admin của website ISHA: sắp xếp, chuyển menu con, đổi tên, đổi icon, gom nhóm thu gọn được. Thay thế ReMenu và Maestro.
 * Version:           0.6.2
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            ISHA Beauty Clinic
 * Text Domain:       isha-menu-manage
 * Domain Path:       /languages
 * License:           GPL-2.0-or-later
 *
 * Giai đoạn 1: đọc menu gốc (ảnh chụp cho trình chỉnh sửa), áp cấu hình (thứ tự, chuyển cha/con, đổi tên giữ số đếm, icon,
 * nhóm thu gọn được), chế độ an toàn. Cấu hình lưu ở option isha_menu_config.
 * Giai đoạn 2: trình chỉnh sửa kéo thả ở Cài đặt › ISHA Menu (SortableJS tự host), lưu qua AJAX.
 * Giai đoạn 3: ẩn menu theo vai trò và chặn mở thẳng bằng URL (trang báo 403 trong khung admin).
 * Giai đoạn 4: xuất/nhập JSON giữa máy dev và production, giữ 5 phiên bản cấu hình (mọi thao tác ghi hoàn tác được).
 * Giai đoạn 5: tìm nhanh menu bằng Ctrl+K / Cmd+K hoặc nút "Tìm menu" trên thanh admin; nút "Sửa menu" (chọn sẵn mục
 * của trang đang xem); ẩn mục cấp 1 của thanh admin theo vai trò, cả ngoài site.
 * Tắt khẩn cấp: define( 'ISHA_MENU_DISABLE', true ); trong wp-config.php, hoặc thêm ?isha_menu_safe=1 vào URL admin.
 *
 * @package ISHA_Menu_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ISHA_MENU_VERSION', '0.6.2' );
define( 'ISHA_MENU_FILE', __FILE__ );
define( 'ISHA_MENU_DIR', plugin_dir_path( __FILE__ ) );
define( 'ISHA_MENU_URL', plugin_dir_url( __FILE__ ) );

require_once ISHA_MENU_DIR . 'includes/class-config.php';
require_once ISHA_MENU_DIR . 'includes/class-revisions.php';
require_once ISHA_MENU_DIR . 'includes/class-collector.php';
require_once ISHA_MENU_DIR . 'includes/class-visibility.php';
require_once ISHA_MENU_DIR . 'includes/class-applier.php';
require_once ISHA_MENU_DIR . 'includes/class-access.php';
require_once ISHA_MENU_DIR . 'includes/class-safe-mode.php';
require_once ISHA_MENU_DIR . 'includes/class-sidebar.php';
require_once ISHA_MENU_DIR . 'includes/class-ajax.php';
require_once ISHA_MENU_DIR . 'includes/class-admin-page.php';
require_once ISHA_MENU_DIR . 'includes/class-quick-search.php';
require_once ISHA_MENU_DIR . 'includes/class-edit-link.php';
require_once ISHA_MENU_DIR . 'includes/class-adminbar.php';
require_once ISHA_MENU_DIR . 'includes/class-plugin.php';

add_action( 'plugins_loaded', array( 'ISHA_Menu_Plugin', 'init' ) );
