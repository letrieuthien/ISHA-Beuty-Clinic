<?php
/**
 * Trang "Không có quyền truy cập" (ISHA_Menu_Access), hiển thị trong khung admin, HTTP 403.
 *
 * @package ISHA_Menu_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap isha-menu-denied">
	<h1><?php esc_html_e( 'Không có quyền truy cập', 'isha-menu-manage' ); ?></h1>
	<div class="notice notice-warning inline">
		<p><?php esc_html_e( 'Trang bạn vừa mở không dành cho vai trò của tài khoản này. Nếu cần dùng trang này, hãy liên hệ người quản trị website.', 'isha-menu-manage' ); ?></p>
	</div>
	<p>
		<a class="button button-primary" href="<?php echo esc_url( admin_url( 'index.php' ) ); ?>"><?php esc_html_e( 'Về Bảng tin', 'isha-menu-manage' ); ?></a>
	</p>
</div>
