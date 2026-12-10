<?php
/**
 * Áp cấu hình lên $menu / $submenu.
 *
 * build() là hàm thuần (nhận menu gốc, cây cấu hình, hàm kiểm tra quyền; trả menu mới) để kiểm thử ngoài WordPress.
 *
 * Quy tắc:
 * - Mục theo thứ tự của cây; mục không có trong cây (plugin mới cài…) nối vào cuối theo thứ tự gốc, không bị mất.
 *   Menu con không có trong cây về lại cha gốc; nếu cha gốc không còn là menu cấp 1 thì thành menu cấp 1 ở cuối.
 * - Đường phân cách gốc của WordPress bị bỏ khi có cấu hình (nhóm thay thế). Nhóm thành một mục phân cách
 *   (class isha-menu-group); sidebar-groups.js biến nó thành tiêu đề bấm để thu gọn. Nhóm không còn mục nào người dùng
 *   thấy được thì không in, tránh hai đường phân cách liền nhau (WordPress sẽ xoá bớt một).
 * - Trang của plugin (slug không phải file .php) khi đổi cha hoặc đổi cấp được đổi slug thành URL tuyệt đối theo cha gốc
 *   (options-general.php?page=x, admin.php?page=x) để WordPress vẫn tìm đúng hook của trang; bảng 'rewrites' dùng để
 *   tô sáng đúng mục đang mở (filter parent_file / submenu_file).
 * - Mảng $submenu của các cha không in ra (trang ẩn, cha bị hạ cấp) được giữ nguyên vì WordPress dùng chúng để kiểm tra
 *   quyền truy cập trang.
 *
 * @package ISHA_Menu_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_Menu_Applier {

	const GROUP_SLUG_PREFIX = 'isha-menu-group-';

	/**
	 * Kết quả của request hiện tại.
	 *
	 * @var array|null
	 */
	private static $result = null;

	/**
	 * Mục khớp với trang đang mở trong bảng rewrites (tính một lần).
	 *
	 * @var array|null|false
	 */
	private static $matched = false;

	/**
	 * Hook admin_menu (PHP_INT_MAX): áp cấu hình cho request hiện tại.
	 */
	public static function apply() {
		global $menu, $submenu;

		// Đọc menu gốc ngay lúc áp (không đọc sớm hơn): plugin thêm mục ở cùng ưu tiên PHP_INT_MAX nhưng đăng ký hook trước
		// plugin này (ví dụ "Upgrade" của Image Optimization) vẫn có mặt trong ảnh chụp và không bị rơi khi dựng lại menu.
		ISHA_Menu_Collector::capture();

		if ( ISHA_Menu_Safe_Mode::active() || ! ISHA_Menu_Config::is_active() ) {
			return;
		}
		$original = ISHA_Menu_Collector::original();

		$config = ISHA_Menu_Config::get();
		/**
		 * Lọc cây cấu hình ngay trước khi áp.
		 *
		 * @param array $tree Cây cấu hình.
		 */
		$tree = apply_filters( 'isha_menu_tree', $config['tree'] );

		$tree = is_array( $tree ) ? $tree : array();

		// Ẩn theo vai trò. Người quản trị cài đặt luôn thấy trang ISHA Menu (và chuỗi menu chứa nó).
		$admin  = current_user_can( 'manage_options' );
		$hidden = ISHA_Menu_Visibility::hidden_ids( $tree, ISHA_Menu_Visibility::current_roles(), $admin ? ISHA_Menu_Admin_Page::SELF_ID : '' );
		if ( $admin && ! self::tree_has( $tree, ISHA_Menu_Admin_Page::SELF_ID ) ) {
			unset( $hidden['options-general.php'] ); // Trang ISHA Menu chưa được đặt chỗ: nó nằm dưới Cài đặt.
		}
		/**
		 * Lọc danh sách id menu bị ẩn với người dùng hiện tại.
		 *
		 * @param array $hidden id => true.
		 * @param array $tree   Cây cấu hình.
		 */
		$hidden = (array) apply_filters( 'isha_menu_hidden_ids', $hidden, $tree );

		self::$result = self::build( $original['menu'], $original['submenu'], $tree, 'current_user_can', $hidden );

		$menu    = self::$result['menu'];    // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- mục đích của plugin là sắp lại menu admin.
		$submenu = self::$result['submenu']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride

		// Chặn plugin khác sắp lại menu sau chúng ta (menu_order): trả lại đúng thứ tự hiện có.
		add_filter( 'custom_menu_order', '__return_true', PHP_INT_MAX );
		add_filter( 'menu_order', array( __CLASS__, 'keep_order' ), PHP_INT_MAX );
		add_filter( 'parent_file', array( __CLASS__, 'parent_file' ), PHP_INT_MAX );
		add_filter( 'submenu_file', array( __CLASS__, 'submenu_file' ), PHP_INT_MAX );

		/**
		 * Sau khi áp cấu hình menu.
		 *
		 * @param array $result Kết quả build().
		 */
		do_action( 'isha_menu_applied', self::$result );
	}

	/**
	 * Cây có chứa id này không (ở bất kỳ cấp nào).
	 *
	 * @param array  $tree Cây.
	 * @param string $id   id.
	 * @return bool
	 */
	private static function tree_has( array $tree, $id ) {
		foreach ( $tree as $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			if ( isset( $node['id'] ) && $node['id'] === $id ) {
				return true;
			}
			if ( ! empty( $node['children'] ) && self::tree_has( (array) $node['children'], $id ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Kết quả đã áp (null nếu không áp).
	 *
	 * @return array|null
	 */
	public static function result() {
		return self::$result;
	}

	/**
	 * Dựng menu mới.
	 *
	 * @param array    $menu    $menu gốc.
	 * @param array    $submenu $submenu gốc.
	 * @param array    $tree    Cây cấu hình đã làm sạch.
	 * @param callable $can     Hàm kiểm tra quyền (capability) của người dùng hiện tại.
	 * @param array    $hidden  id mục bị ẩn với người dùng hiện tại (id => true).
	 * @return array array( 'menu', 'submenu', 'groups' => array( gid => label ), 'rewrites' => array( slug => slug cha mới | '' ),
	 *               'hidden' => array( array( 'id', 'slug', 'parent_slug' ) ) mục đã ẩn, theo slug gốc )
	 */
	public static function build( array $menu, array $submenu, array $tree, $can, array $hidden = array() ) {
		$index = ISHA_Menu_Collector::index( $menu, $submenu );
		$ctx   = array(
			'index'    => $index,
			'used'     => array(),
			'rewrites' => array(),
			'hidden'   => $hidden,
			'removed'  => array(),
			'soft_subs' => array(),
			'soft_tops' => 0,
		);

		/*
		 * Khối: array( 'type' => 'group', 'id', 'label', 'members' => entries ) hoặc array( 'type' => 'entry', 'entry' => entry ).
		 * Entry: array( 'id', 'raw' => mục $menu, 'children' => mục $submenu ).
		 */
		$blocks = array();
		foreach ( $tree as $node ) {
			if ( ! is_array( $node ) || empty( $node['type'] ) ) {
				continue;
			}
			if ( 'group' === $node['type'] ) {
				$members = array();
				foreach ( isset( $node['children'] ) ? (array) $node['children'] : array() as $child ) {
					$entry = self::make_top( $child, $ctx );
					if ( $entry ) {
						$members[] = $entry;
					}
				}
				$blocks[] = array(
					'type'    => 'group',
					'id'      => (string) $node['id'],
					'label'   => isset( $node['label'] ) ? (string) $node['label'] : '',
					'members' => $members,
				);
			} elseif ( 'menu' === $node['type'] ) {
				$entry = self::make_top( $node, $ctx );
				if ( $entry ) {
					$blocks[] = array(
						'type'  => 'entry',
						'entry' => $entry,
					);
				}
			} elseif ( 'sep' === $node['type'] && ! empty( $node['id'] ) ) {
				$blocks[] = array(
					'type' => 'sep',
					'id'   => (string) $node['id'],
				);
			}
		}

		// Menu cấp 1 chưa có trong cây: nối vào cuối.
		foreach ( $index['tops'] as $id ) {
			if ( isset( $ctx['used'][ $id ] ) ) {
				continue;
			}
			$entry = self::make_top( array( 'id' => $id ), $ctx );
			if ( $entry ) {
				$blocks[] = array(
					'type'  => 'entry',
					'entry' => $entry,
				);
			}
		}

		// Menu con chưa có trong cây: về cha gốc nếu cha gốc là menu cấp 1, nếu không thì thành cấp 1 ở cuối.
		foreach ( $index['subs'] as $sid ) {
			if ( isset( $ctx['used'][ $sid ] ) ) {
				continue;
			}
			$item = $index['items'][ $sid ];
			if ( self::is_hard( $hidden, $item['parent_id'] ) || self::is_hard( $hidden, $sid ) ) {
				$ctx['used'][ $sid ]    = true; // Cha gốc bị ẩn thì con của nó cũng ẩn.
				$ctx['removed'][ $sid ] = true;
				continue;
			}
			$host = self::find_entry( $blocks, $item['parent_id'] );
			if ( $host ) {
				$ctx['used'][ $sid ] = true;
				if ( isset( $hidden[ $sid ] ) || isset( $hidden[ $item['parent_id'] ] ) ) {
					$ctx['soft_subs'][] = array(
						'parent' => (string) $item['parent_slug'],
						'slug'   => (string) $item['slug'],
					);
				}
				$blocks[ $host[0] ]  = self::push_child( $blocks[ $host[0] ], $host[1], $item['raw'], $sid );
				continue;
			}
			$entry = self::make_top( array( 'id' => $sid ), $ctx );
			if ( $entry ) {
				$blocks[] = array(
					'type'  => 'entry',
					'entry' => $entry,
				);
			}
		}

		// Trải phẳng.
		$out_menu    = array();
		$out_submenu = array();
		$groups      = array();
		$rendered    = array();
		$ids         = array(
			'top' => array(),
			'sub' => array(),
		);
		$pos         = 1;

		foreach ( $blocks as $block ) {
			if ( 'sep' === $block['type'] ) {
				self::add_separator( $block['id'], $out_menu, $pos );
			} elseif ( 'group' === $block['type'] ) {
				$gid     = $block['id'];
				$visible = false;
				foreach ( $block['members'] as $entry ) {
					if ( self::entry_visible( $entry, $can ) ) {
						$visible = true;
						break;
					}
				}
				if ( $visible ) {
					$out_menu[ $pos++ ] = self::group_item( $gid, $block['label'] );
					$groups[ $gid ]     = $block['label'];
				}
				foreach ( $block['members'] as $entry ) {
					if ( $visible ) {
						$entry['raw'][4] = trim( ( isset( $entry['raw'][4] ) ? $entry['raw'][4] : '' ) . ' isha-menu-in-group isha-menu-g-' . $gid );
					}
					self::emit( $entry, $pos, $out_menu, $out_submenu, $rendered, $ids );
				}
			} else {
				self::emit( $block['entry'], $pos, $out_menu, $out_submenu, $rendered, $ids );
			}
		}

		// Đường kẻ thừa ở cuối danh sách thì bỏ.
		if ( $out_menu && self::is_separator( end( $out_menu ) ) ) {
			unset( $out_menu[ max( array_keys( $out_menu ) ) ] );
		}

		// Giữ mảng con của các cha không in ra (WordPress cần chúng để kiểm tra quyền truy cập trang).
		foreach ( $submenu as $parent => $subs ) {
			if ( ! isset( $rendered[ (string) $parent ] ) ) {
				$out_submenu[ $parent ] = $subs;
			}
		}

		$removed = array();
		foreach ( array_keys( $ctx['removed'] ) as $rid ) {
			$item      = $index['items'][ $rid ];
			$removed[] = array(
				'id'          => $rid,
				'slug'        => $item['slug'],
				'parent_slug' => $item['parent_slug'],
			);
		}

		return array(
			'menu'     => $out_menu,
			'submenu'  => $out_submenu,
			'groups'   => $groups,
			'rewrites' => $ctx['rewrites'],
			'hidden'   => $removed,
			'soft'     => $ctx['soft_subs'],
			'soft_tops' => $ctx['soft_tops'],
			'ids'      => $ids,
		);
	}

	/**
	 * Tạo entry cấp 1 từ một nút (menu cấp 1 giữ nguyên cấp, hoặc menu con được nâng cấp).
	 *
	 * @param array $node Nút cấu hình (chỉ cần 'id').
	 * @param array $ctx  Ngữ cảnh build.
	 * @return array|null
	 */
	private static function make_top( array $node, array &$ctx ) {
		$id = isset( $node['id'] ) ? (string) $node['id'] : '';
		if ( '' === $id || isset( $ctx['used'][ $id ] ) || ! isset( $ctx['index']['items'][ $id ] ) ) {
			return null;
		}
		$item               = $ctx['index']['items'][ $id ];
		$ctx['used'][ $id ] = true;

		if ( self::is_hard( $ctx['hidden'], $id ) ) {
			$ctx['removed'][ $id ] = true;
			// Menu con đặt dưới mục bị ẩn: đánh dấu đã dùng để không bị nối lại ở cuối.
			foreach ( isset( $node['children'] ) ? (array) $node['children'] : array() as $child ) {
				if ( is_array( $child ) && isset( $child['id'], $ctx['index']['items'][ $child['id'] ] ) && ! isset( $ctx['used'][ $child['id'] ] ) ) {
					$ctx['used'][ $child['id'] ]    = true;
					$ctx['removed'][ $child['id'] ] = true;
				}
			}
			return null;
		}

		if ( 'top' === $item['kind'] ) {
			$raw = array_values( $item['raw'] ) + array( '', 'read', '', '', '', '', '' );
		} else {
			// Nâng menu con thành cấp 1.
			$slug = $item['slug'];
			if ( self::is_plugin_page( $slug ) ) {
				$slug                     = self::absolute_slug( $slug, $item['parent_slug'] );
				$ctx['rewrites'][ $slug ] = '';
			}
			$raw = array(
				$item['raw'][0],
				$item['raw'][1],
				$slug,
				'' !== (string) $item['raw'][3] ? $item['raw'][3] : wp_strip_all_tags( (string) $item['raw'][0] ),
				'menu-top isha-menu-promoted',
				'isha-menu-' . substr( md5( $id ), 0, 10 ),
				'dashicons-admin-generic',
			);
		}

		$raw[0] = self::label( $raw[0], isset( $node['label'] ) ? (string) $node['label'] : '' );
		if ( ! empty( $node['icon'] ) ) {
			$raw[6] = (string) $node['icon'];
		}

		// "Chỉ ẩn trên menu": mục vẫn còn trong $menu (mở được bằng URL), chỉ thêm class để CSS ẩn đi.
		$soft = isset( $ctx['hidden'][ $id ] );
		if ( $soft ) {
			$raw[4] = trim( ( isset( $raw[4] ) ? $raw[4] : '' ) . ' isha-menu-soft' );
			++$ctx['soft_tops'];
		}

		$children  = array();
		$child_ids = array();
		foreach ( isset( $node['children'] ) ? (array) $node['children'] : array() as $child ) {
			$sub = self::make_sub( $child, $raw[2], $ctx );
			if ( $sub ) {
				$children[]  = $sub;
				$child_ids[] = (string) $child['id'];
			}
		}

		return array(
			'id'        => $id,
			'raw'       => $raw,
			'children'  => $children,
			'child_ids' => $child_ids,
			'soft'      => $soft,
		);
	}

	/**
	 * Tạo mục $submenu từ một nút (menu con giữ cấp, hoặc menu cấp 1 bị hạ cấp).
	 *
	 * @param array  $node        Nút cấu hình.
	 * @param string $parent_slug Slug cha mới.
	 * @param array  $ctx         Ngữ cảnh build.
	 * @return array|null
	 */
	private static function make_sub( $node, $parent_slug, array &$ctx ) {
		$id = is_array( $node ) && isset( $node['id'] ) ? (string) $node['id'] : '';
		if ( '' === $id || isset( $ctx['used'][ $id ] ) || ! isset( $ctx['index']['items'][ $id ] ) ) {
			return null;
		}
		$item               = $ctx['index']['items'][ $id ];
		$ctx['used'][ $id ] = true;

		if ( self::is_hard( $ctx['hidden'], $id ) ) {
			$ctx['removed'][ $id ] = true;
			return null;
		}

		$slug       = $item['slug'];
		$old_parent = 'top' === $item['kind'] ? '' : $item['parent_slug'];
		if ( $old_parent !== $parent_slug && self::is_plugin_page( $slug ) ) {
			$slug                     = self::absolute_slug( $slug, $old_parent );
			$ctx['rewrites'][ $slug ] = $parent_slug;
		}

		if ( isset( $ctx['hidden'][ $id ] ) ) {
			$ctx['soft_subs'][] = array(
				'parent' => (string) $parent_slug,
				'slug'   => (string) $slug,
			);
		}

		$raw = array(
			self::label( $item['raw'][0], isset( $node['label'] ) ? (string) $node['label'] : '' ),
			$item['raw'][1],
			$slug,
			isset( $item['raw'][3] ) ? $item['raw'][3] : '',
		);
		return $raw;
	}

	/**
	 * Đổi tên, giữ phần đuôi HTML (số đếm) của tên gốc.
	 *
	 * @param string $raw    Tên gốc.
	 * @param string $custom Tên mới ('' = giữ gốc).
	 * @return string
	 */
	public static function label( $raw, $custom ) {
		$custom = trim( (string) $custom );
		if ( '' === $custom ) {
			return (string) $raw;
		}
		$parts = ISHA_Menu_Collector::split_label( (string) $raw );
		$out   = esc_html( $custom );
		if ( '' !== $parts[1] ) {
			$out .= ' ' . $parts[1];
		}
		return $out;
	}

	/**
	 * Slug là trang của plugin (admin.php?page=slug) chứ không phải file trong wp-admin.
	 *
	 * @param string $slug Slug.
	 * @return bool
	 */
	public static function is_plugin_page( $slug ) {
		return false === strpos( $slug, '.php' ) && false === strpos( $slug, '/' ) && false === strpos( $slug, '?' );
	}

	/**
	 * URL tuyệt đối của trang plugin theo cha gốc.
	 *
	 * @param string $slug        Slug trang.
	 * @param string $parent_slug Slug cha gốc ('' nếu trang là menu cấp 1).
	 * @return string
	 */
	public static function absolute_slug( $slug, $parent_slug ) {
		if ( '' !== $parent_slug && false !== strpos( $parent_slug, '.php' ) ) {
			return $parent_slug . ( false === strpos( $parent_slug, '?' ) ? '?' : '&' ) . 'page=' . $slug;
		}
		return 'admin.php?page=' . $slug;
	}

	private static function add_separator( $sid, array &$out_menu, &$pos ) {
		// Không đặt hai đường kẻ liền nhau, và không đặt đường kẻ ở đầu danh sách.
		if ( ! $out_menu || self::is_separator( end( $out_menu ) ) ) {
			return;
		}
		$out_menu[ $pos++ ] = array( '', 'read', 'isha-menu-sep-' . $sid, '', 'wp-menu-separator' );
	}

	/**
	 * Mục có phải đường kẻ (kể cả đường kẻ nhóm) không.
	 *
	 * @param mixed $item Mục của $menu.
	 * @return bool
	 */
	private static function is_separator( $item ) {
		return is_array( $item ) && isset( $item[4] ) && false !== strpos( (string) $item[4], 'wp-menu-separator' );
	}

	/**
	 * Mục bị ẩn "thật" (bị gỡ khỏi menu và bị chặn URL); 'soft' thì chỉ ẩn trên menu.
	 *
	 * @param array  $hidden Danh sách ẩn.
	 * @param string $id     id mục.
	 * @return bool
	 */
	private static function is_hard( array $hidden, $id ) {
		return isset( $hidden[ $id ] ) && 'soft' !== $hidden[ $id ];
	}

	/**
	 * Mục phân cách đại diện cho nhóm.
	 *
	 * @param string $gid   id nhóm.
	 * @param string $label Tên nhóm.
	 * @return array
	 */
	private static function group_item( $gid, $label ) {
		return array( esc_html( $label ), 'read', self::GROUP_SLUG_PREFIX . $gid, '', 'wp-menu-separator isha-menu-group', self::GROUP_SLUG_PREFIX . $gid );
	}

	/**
	 * Người dùng thấy được entry không (quyền của mục hoặc của ít nhất một menu con).
	 *
	 * @param array    $entry Entry.
	 * @param callable $can   Hàm kiểm tra quyền.
	 * @return bool
	 */
	private static function entry_visible( array $entry, $can ) {
		if ( ! empty( $entry['soft'] ) ) {
			return false; // Ẩn trên menu: không tính là mục thấy được (để nhóm không hiện tiêu đề trống).
		}
		if ( call_user_func( $can, (string) $entry['raw'][1] ) ) {
			return true;
		}
		foreach ( $entry['children'] as $child ) {
			if ( call_user_func( $can, (string) $child[1] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Ghi entry vào menu đầu ra.
	 *
	 * @param array $entry       Entry.
	 * @param int   $pos         Vị trí kế tiếp (tăng sau khi ghi).
	 * @param array $out_menu    $menu đầu ra.
	 * @param array $out_submenu $submenu đầu ra.
	 * @param array $rendered    Slug cha đã in.
	 * @param array $ids         Bảng slug đã in → id mục (cho nút "Sửa menu này").
	 */
	private static function emit( array $entry, &$pos, array &$out_menu, array &$out_submenu, array &$rendered, array &$ids ) {
		$slug = (string) $entry['raw'][2];
		if ( isset( $rendered[ $slug ] ) ) {
			return;
		}
		$rendered[ $slug ]    = true;
		$out_menu[ $pos++ ]   = $entry['raw'];
		$ids['top'][ $slug ] = $entry['id'];
		if ( $entry['children'] ) {
			$out_submenu[ $slug ] = array_values( $entry['children'] );
			foreach ( $out_submenu[ $slug ] as $i => $child ) {
				if ( isset( $entry['child_ids'][ $i ] ) ) {
					$ids['sub'][ $slug ][ (string) $child[2] ] = $entry['child_ids'][ $i ];
				}
			}
		}
	}

	/**
	 * Tìm entry theo id mục trong danh sách khối.
	 *
	 * @param array  $blocks Khối.
	 * @param string $id     id mục.
	 * @return array|null array( chỉ số khối, chỉ số thành viên | null )
	 */
	private static function find_entry( array $blocks, $id ) {
		foreach ( $blocks as $b => $block ) {
			if ( 'entry' === $block['type'] && $block['entry']['id'] === $id ) {
				return array( $b, null );
			}
			if ( 'group' === $block['type'] ) {
				foreach ( $block['members'] as $m => $entry ) {
					if ( $entry['id'] === $id ) {
						return array( $b, $m );
					}
				}
			}
		}
		return null;
	}

	/**
	 * Thêm một menu con vào entry trong khối.
	 *
	 * @param array    $block  Khối.
	 * @param int|null $member Chỉ số thành viên (khối nhóm) hoặc null.
	 * @param array    $raw    Mục $submenu.
	 * @param string   $id     id của mục.
	 * @return array Khối đã cập nhật.
	 */
	private static function push_child( array $block, $member, array $raw, $id ) {
		if ( null === $member ) {
			$block['entry']['children'][]  = $raw;
			$block['entry']['child_ids'][] = (string) $id;
		} else {
			$block['members'][ $member ]['children'][]  = $raw;
			$block['members'][ $member ]['child_ids'][] = (string) $id;
		}
		return $block;
	}

	/**
	 * id mục menu đang được tô sáng (theo $parent_file / $submenu_file của WordPress), cho nút "Sửa menu này".
	 * Dùng bảng của lần áp cấu hình; khi không có cấu hình thì dùng menu gốc.
	 *
	 * @param string $parent_file  Slug menu cha đang mở.
	 * @param string $submenu_file Slug menu con đang mở.
	 * @return string id, hoặc '' nếu không tìm thấy.
	 */
	public static function lookup( $parent_file, $submenu_file ) {
		$ids = self::$result ? self::$result['ids'] : null;
		if ( null === $ids ) {
			$original = ISHA_Menu_Collector::original();
			if ( null === $original ) {
				return '';
			}
			$index = ISHA_Menu_Collector::index( $original['menu'], $original['submenu'] );
			$ids   = array(
				'top' => array(),
				'sub' => array(),
			);
			foreach ( $index['items'] as $id => $item ) {
				if ( 'top' === $item['kind'] ) {
					$ids['top'][ $item['slug'] ] = $id;
				} else {
					$ids['sub'][ $item['parent_slug'] ][ $item['slug'] ] = $id;
				}
			}
		}
		$parent_file  = (string) $parent_file;
		$submenu_file = (string) $submenu_file;
		if ( '' !== $submenu_file ) {
			if ( isset( $ids['sub'][ $parent_file ][ $submenu_file ] ) ) {
				return $ids['sub'][ $parent_file ][ $submenu_file ];
			}
			foreach ( $ids['sub'] as $subs ) {
				if ( isset( $subs[ $submenu_file ] ) ) {
					return $subs[ $submenu_file ];
				}
			}
		}
		return isset( $ids['top'][ $parent_file ] ) ? $ids['top'][ $parent_file ] : '';
	}

	/* --- Filter của WordPress ------------------------------------------------ */

	/**
	 * menu_order: giữ nguyên thứ tự đã áp (vô hiệu sắp xếp của plugin khác).
	 *
	 * @param array $order Thứ tự đề xuất.
	 * @return array
	 */
	public static function keep_order( $order ) {
		global $menu;
		if ( ! is_array( $menu ) ) {
			return $order;
		}
		$slugs = array();
		foreach ( $menu as $item ) {
			if ( isset( $item[2] ) ) {
				$slugs[] = $item[2];
			}
		}
		return $slugs;
	}

	/**
	 * Mục trong bảng rewrites khớp với trang đang mở.
	 *
	 * @return array|null array( slug, slug cha mới | '' )
	 */
	private static function matched() {
		if ( false !== self::$matched ) {
			return self::$matched;
		}
		self::$matched = null;
		if ( empty( self::$result['rewrites'] ) ) {
			return null;
		}
		global $pagenow, $plugin_page, $typenow;
		if ( empty( $plugin_page ) ) {
			return null;
		}
		foreach ( self::$result['rewrites'] as $slug => $parent ) {
			$parts = explode( '?', (string) $slug, 2 );
			$query = array();
			if ( isset( $parts[1] ) ) {
				parse_str( $parts[1], $query );
			}
			if ( $parts[0] !== $pagenow || ! isset( $query['page'] ) || $query['page'] !== $plugin_page ) {
				continue;
			}
			if ( isset( $query['post_type'] ) && (string) $query['post_type'] !== (string) $typenow ) {
				continue;
			}
			self::$matched = array( (string) $slug, (string) $parent );
			break;
		}
		return self::$matched;
	}

	/**
	 * parent_file: tô sáng đúng menu cha mới của trang plugin đã chuyển chỗ.
	 *
	 * @param string $parent_file Giá trị WordPress chọn.
	 * @return string
	 */
	public static function parent_file( $parent_file ) {
		$m = self::matched();
		if ( ! $m ) {
			return $parent_file;
		}
		return '' === $m[1] ? $m[0] : $m[1];
	}

	/**
	 * submenu_file: tô sáng đúng menu con đã chuyển chỗ.
	 *
	 * @param string $submenu_file Giá trị WordPress chọn.
	 * @return string
	 */
	public static function submenu_file( $submenu_file ) {
		$m = self::matched();
		if ( ! $m || '' === $m[1] ) {
			return $submenu_file;
		}
		return $m[0];
	}
}
