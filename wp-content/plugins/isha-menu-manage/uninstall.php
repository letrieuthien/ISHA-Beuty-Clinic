<?php
/**
 * Gỡ plugin ISHA Menu Manage: xoá cấu hình, ảnh chụp menu và thanh admin, phiên bản. Menu admin và thanh admin trở về mặc định của WordPress.
 *
 * @package ISHA_Menu_Manage
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'isha_menu_config' );
delete_option( 'isha_menu_snapshot' );
delete_option( 'isha_menu_config_revisions' );
delete_option( 'isha_menu_adminbar_nodes' );
