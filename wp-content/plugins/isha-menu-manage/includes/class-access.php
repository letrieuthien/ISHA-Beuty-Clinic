<?php
/**
 * Chặn mở thẳng bằng URL các trang của menu bị ẩn với người dùng hiện tại.
 *
 * - Chạy ở current_screen (sau khi menu đã dựng, trước khi in trang). Khớp trang đang mở với slug gốc của các mục bị ẩn
 *   (ISHA_Menu_Applier::result()['hidden']); trang khớp thì chuyển sang trang "Không có quyền truy cập" (HTTP 403) nằm
 *   trong khung admin, có nút về Bảng tin.
 * - Ẩn danh sách của một loại nội dung (edit.php?post_type=X) thì cũng chặn màn sửa bài loại đó (post.php); ẩn trang
 *   danh sách thẻ (edit-tags.php?taxonomy=X) thì chặn cả màn sửa thẻ (term.php).
 * - Không bao giờ chặn: Bảng tin (index.php, trang đích sau đăng nhập), trang ISHA Menu, trang báo không có quyền.
 * - Giới hạn: chỉ chặn trang trong wp-admin, không khoá REST API / AJAX. Cần khoá thật thì dùng capability của vai trò.
 *
 * @package ISHA_Menu_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_Menu_Access {

	const DENIED_SLUG = 'isha-menu-denied';

	/**
	 * Hook suffix của trang báo không có quyền.
	 *
	 * @var string
	 */
	private static $hook = '';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_denied_page' ) );
		add_action( 'current_screen', array( __CLASS__, 'guard' ) );
	}

	/**
	 * Trang ẩn (không có trong menu) để báo không có quyền.
	 */
	public static function register_denied_page() {
		self::$hook = (string) add_submenu_page(
			'options.php',
			__( 'Không có quyền truy cập', 'isha-menu-manage' ),
			'',
			'read',
			self::DENIED_SLUG,
			array( __CLASS__, 'render_denied' )
		);
		if ( '' !== self::$hook ) {
			add_action( 'load-' . self::$hook, array( __CLASS__, 'denied_status' ) );
		}
	}

	/**
	 * current_screen: chặn nếu trang đang mở thuộc menu bị ẩn.
	 *
	 * @param WP_Screen $screen Màn hình hiện tại.
	 */
	public static function guard( $screen ) {
		if ( wp_doing_ajax() || ISHA_Menu_Safe_Mode::active() ) {
			return;
		}
		$result = ISHA_Menu_Applier::result();
		if ( empty( $result['hidden'] ) ) {
			return;
		}

		global $pagenow, $plugin_page;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- chỉ đọc tham số URL để so khớp.
		$get = is_array( $_GET ) ? wp_unslash( $_GET ) : array();
		$req = array(
			'pagenow'   => (string) $pagenow,
			'page'      => $plugin_page ? (string) $plugin_page : ( isset( $get['page'] ) && is_string( $get['page'] ) ? sanitize_text_field( $get['page'] ) : '' ),
			'post_type' => is_object( $screen ) && isset( $screen->post_type ) ? (string) $screen->post_type : '',
			'taxonomy'  => is_object( $screen ) && isset( $screen->taxonomy ) ? (string) $screen->taxonomy : '',
			'get'       => $get,
		);

		if ( ! self::is_blocked( $result['hidden'], $req ) ) {
			return;
		}

		wp_safe_redirect( add_query_arg( 'page', self::DENIED_SLUG, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Trang đang mở có thuộc một mục bị ẩn không. Thuần, kiểm thử được.
	 *
	 * @param array $hidden Danh sách array( 'id', 'slug', 'parent_slug' ).
	 * @param array $req    array( 'pagenow', 'page', 'post_type', 'taxonomy', 'get' ).
	 * @return bool
	 */
	public static function is_blocked( array $hidden, array $req ) {
		if ( 'index.php' === $req['pagenow'] && '' === $req['page'] ) {
			return false;
		}
		if ( in_array( $req['page'], array( ISHA_Menu_Admin_Page::SLUG, self::DENIED_SLUG ), true ) ) {
			return false;
		}

		foreach ( $hidden as $item ) {
			$slug = isset( $item['slug'] ) ? (string) $item['slug'] : '';
			if ( '' === $slug ) {
				continue;
			}
			if ( self::matches( $slug, $req ) ) {
				return true;
			}
			// Màn sửa bài / sửa thẻ thuộc danh sách bị ẩn.
			if ( 'post.php' === $req['pagenow'] && '' !== $req['post_type'] && self::is_list_of_type( $slug, $req['post_type'] ) ) {
				return true;
			}
			if ( 'term.php' === $req['pagenow'] && '' !== $req['taxonomy'] && self::is_tax_list( $slug, $req['taxonomy'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Slug của menu có trỏ tới trang đang mở không.
	 *
	 * @param string $slug Slug gốc.
	 * @param array  $req  Yêu cầu hiện tại.
	 * @return bool
	 */
	public static function matches( $slug, array $req ) {
		if ( ISHA_Menu_Applier::is_plugin_page( $slug ) ) {
			return '' !== $req['page'] && $req['page'] === $slug;
		}

		$parts = explode( '?', html_entity_decode( $slug, ENT_QUOTES, 'UTF-8' ), 2 );
		if ( $parts[0] !== $req['pagenow'] ) {
			return false;
		}
		$args = array();
		if ( isset( $parts[1] ) ) {
			parse_str( $parts[1], $args );
		}

		// Trang plugin gắn dưới file này (upload.php?page=x) không phải là trang của mục "upload.php".
		if ( ! isset( $args['page'] ) && '' !== $req['page'] ) {
			return false;
		}
		// edit.php / post-new.php không có post_type nghĩa là Bài viết (post).
		if ( ! isset( $args['post_type'] ) && in_array( $parts[0], array( 'edit.php', 'post-new.php' ), true ) && '' !== $req['post_type'] && 'post' !== $req['post_type'] ) {
			return false;
		}

		foreach ( $args as $key => $value ) {
			if ( is_array( $value ) ) {
				return false;
			}
			if ( 'post_type' === $key ) {
				$current = '' !== $req['post_type'] ? $req['post_type'] : ( isset( $req['get']['post_type'] ) ? (string) $req['get']['post_type'] : '' );
			} elseif ( 'taxonomy' === $key ) {
				$current = '' !== $req['taxonomy'] ? $req['taxonomy'] : ( isset( $req['get']['taxonomy'] ) ? (string) $req['get']['taxonomy'] : '' );
			} elseif ( 'page' === $key ) {
				$current = $req['page'];
			} else {
				$current = isset( $req['get'][ $key ] ) && ! is_array( $req['get'][ $key ] ) ? (string) $req['get'][ $key ] : '';
			}
			if ( (string) $value !== $current ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Slug là danh sách của loại nội dung này (edit.php?post_type=X, hoặc edit.php với Bài viết).
	 *
	 * @param string $slug      Slug.
	 * @param string $post_type Loại nội dung.
	 * @return bool
	 */
	private static function is_list_of_type( $slug, $post_type ) {
		if ( 'edit.php' === $slug ) {
			return 'post' === $post_type;
		}
		return 'edit.php?post_type=' . $post_type === $slug;
	}

	/**
	 * Slug là trang danh sách thẻ của taxonomy này.
	 *
	 * @param string $slug     Slug.
	 * @param string $taxonomy Taxonomy.
	 * @return bool
	 */
	private static function is_tax_list( $slug, $taxonomy ) {
		$parts = explode( '?', html_entity_decode( $slug, ENT_QUOTES, 'UTF-8' ), 2 );
		if ( 'edit-tags.php' !== $parts[0] || ! isset( $parts[1] ) ) {
			return false;
		}
		parse_str( $parts[1], $args );
		return isset( $args['taxonomy'] ) && $args['taxonomy'] === $taxonomy;
	}

	/**
	 * Trả mã 403 cho trang báo không có quyền.
	 */
	public static function denied_status() {
		status_header( 403 );
		nocache_headers();
	}

	/**
	 * In trang báo không có quyền.
	 */
	public static function render_denied() {
		include ISHA_MENU_DIR . 'admin/views/denied.php';
	}
}
