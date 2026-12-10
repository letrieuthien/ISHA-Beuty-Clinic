<?php
/**
 * Cấu hình menu: đọc, làm sạch, lưu option isha_menu_config.
 *
 * Cấu trúc (chỉ lưu phần khác mặc định; label/icon rỗng = dùng giá trị gốc của plugin đăng ký menu):
 *
 *   array(
 *     'version' => 1,
 *     'tree'    => array(
 *       array( 'type' => 'group', 'id' => 'g_noi_dung', 'label' => 'Nội dung', 'hidden' => array(), 'children' => array( <menu>... ) ),
 *       array( 'type' => 'menu', 'id' => 'edit.php', 'label' => '', 'icon' => '', 'hidden' => array(), 'children' => array( <sub>... ) ),
 *     ),
 *   )
 *   <sub> = array( 'type' => 'sub', 'id' => 'edit.php|post-new.php', 'label' => '', 'hidden' => array() )
 *
 * id của mục là slug đã chuẩn hoá (ISHA_Menu_Collector::item_id()); menu con có id "<id cha gốc>|<slug>" và giữ id đó kể cả khi
 * được chuyển sang cha khác hoặc nâng thành cấp 1. Cấp: nhóm chỉ ở gốc; menu ở gốc hoặc trong nhóm; menu con chỉ trong menu.
 * 'hidden' (danh sách vai trò, "*" = tất cả): ẩn mục theo vai trò.
 * 'adminbar' => array( <id mục thanh admin> => <vai trò bị ẩn> ): ẩn mục của thanh admin theo vai trò (ISHA_Menu_Adminbar).
 *
 * @package ISHA_Menu_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_Menu_Config {

	const OPTION = 'isha_menu_config';
	const SCHEMA = 1;

	/** Giới hạn độ dài để option không phình vì dữ liệu rác. */
	const MAX_ID    = 300;
	const MAX_LABEL = 80;
	const MAX_NODES = 600;

	/** Vai trò đặc biệt "Tất cả" trong danh sách hidden. */
	const ALL_ROLES = '*';

	/**
	 * Bộ nhớ đệm trong một request.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Cấu hình hiện tại đã làm sạch.
	 *
	 * @return array
	 */
	public static function get() {
		if ( null === self::$cache ) {
			self::$cache = self::sanitize( get_option( self::OPTION, array() ) );
		}
		/**
		 * Lọc cấu hình trước khi áp (ví dụ thử nghiệm bằng code, hoặc plugin khác đề xuất nhóm mặc định).
		 *
		 * @param array $config Cấu hình đã làm sạch.
		 */
		$config = apply_filters( 'isha_menu_config', self::$cache );
		return is_array( $config ) ? $config : self::empty_config();
	}

	/**
	 * Cấu hình đang lưu trong DB (không qua filter isha_menu_config), dùng cho trình chỉnh sửa.
	 *
	 * @return array
	 */
	public static function stored() {
		return self::sanitize( get_option( self::OPTION, array() ) );
	}

	/**
	 * Xoá cấu hình: menu trở về mặc định của WordPress.
	 */
	public static function reset() {
		delete_option( self::OPTION );
		self::$cache = null;
	}

	/**
	 * Có cấu hình nào để áp không.
	 *
	 * @return bool
	 */
	public static function is_active() {
		$config = self::get();
		return ! empty( $config['tree'] );
	}

	/**
	 * Có cấu hình nào được lưu không (menu hoặc thanh admin).
	 *
	 * @param array $config Cấu hình đã làm sạch.
	 * @return bool
	 */
	public static function has_content( array $config ) {
		return ! empty( $config['tree'] ) || ! empty( $config['adminbar'] );
	}

	/**
	 * Lưu cấu hình (đã làm sạch). Gọi từ nơi đã kiểm tra nonce và quyền.
	 *
	 * @param mixed $raw Mảng hoặc chuỗi JSON.
	 * @return array Cấu hình đã lưu.
	 */
	public static function save( $raw ) {
		$config = self::sanitize( $raw );
		update_option( self::OPTION, $config, true );
		self::$cache = $config;
		return $config;
	}

	/**
	 * Cấu hình rỗng.
	 *
	 * @return array
	 */
	public static function empty_config() {
		return array(
			'version'  => self::SCHEMA,
			'tree'     => array(),
			'adminbar' => array(),
		);
	}

	/**
	 * Làm sạch cấu hình bất kỳ (mảng hoặc JSON). Nút sai cấp, sai kiểu, id trùng đều bị bỏ.
	 *
	 * @param mixed $raw Dữ liệu thô.
	 * @return array
	 */
	public static function sanitize( $raw ) {
		if ( is_string( $raw ) && '' !== $raw ) {
			$raw = json_decode( $raw, true );
		}
		$out = self::empty_config();
		if ( ! is_array( $raw ) ) {
			return $out;
		}
		if ( ! empty( $raw['adminbar'] ) && is_array( $raw['adminbar'] ) ) {
			$out['adminbar'] = self::clean_adminbar( $raw['adminbar'] );
		}
		if ( empty( $raw['tree'] ) || ! is_array( $raw['tree'] ) ) {
			return $out;
		}

		$state = array(
			'seen'  => array(),
			'count' => 0,
		);
		foreach ( $raw['tree'] as $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			$type  = isset( $node['type'] ) ? $node['type'] : '';
			$clean = null;
			if ( 'group' === $type ) {
				$clean = self::clean_group( $node, $state );
			} elseif ( 'menu' === $type ) {
				$clean = self::clean_menu( $node, $state );
			} elseif ( 'sep' === $type ) {
				$clean = self::clean_sep( $node, $state );
			}
			if ( $clean ) {
				$out['tree'][] = $clean;
			}
		}
		return $out;
	}

	/**
	 * Đường kẻ phân cách ở cấp gốc.
	 *
	 * @param array $node  Nút thô.
	 * @param array $state Trạng thái dùng chung.
	 * @return array|null
	 */
	private static function clean_sep( array $node, array &$state ) {
		$id = isset( $node['id'] ) ? sanitize_key( (string) $node['id'] ) : '';
		if ( '' === $id ) {
			return null;
		}
		if ( 0 !== strpos( $id, 'sep_' ) ) {
			$id = 'sep_' . $id;
		}
		$id = substr( $id, 0, 40 );
		if ( ! self::claim( 'sep:' . $id, $state ) ) {
			return null;
		}
		return array(
			'type' => 'sep',
			'id'   => $id,
		);
	}

	/**
	 * Nhóm.
	 *
	 * @param array $node  Nút thô.
	 * @param array $state Trạng thái dùng chung (id đã gặp, số nút).
	 * @return array|null
	 */
	private static function clean_group( array $node, array &$state ) {
		$id = isset( $node['id'] ) ? sanitize_key( (string) $node['id'] ) : '';
		if ( '' === $id ) {
			return null;
		}
		if ( 0 !== strpos( $id, 'g_' ) ) {
			$id = 'g_' . $id;
		}
		$id = substr( $id, 0, 40 );
		if ( ! self::claim( 'group:' . $id, $state ) ) {
			return null;
		}

		$children = array();
		if ( ! empty( $node['children'] ) && is_array( $node['children'] ) ) {
			foreach ( $node['children'] as $child ) {
				if ( is_array( $child ) && isset( $child['type'] ) && 'menu' === $child['type'] ) {
					$clean = self::clean_menu( $child, $state );
					if ( $clean ) {
						$children[] = $clean;
					}
				}
			}
		}

		$label = self::clean_label( isset( $node['label'] ) ? $node['label'] : '' );
		return array(
			'type'     => 'group',
			'id'       => $id,
			'label'    => '' !== $label ? $label : __( 'Nhóm', 'isha-menu-manage' ),
			'hidden'   => self::clean_roles( isset( $node['hidden'] ) ? $node['hidden'] : array() ),
			'children' => $children,
		) + self::soft_flag( $node );
	}

	/**
	 * Menu cấp 1.
	 *
	 * @param array $node  Nút thô.
	 * @param array $state Trạng thái dùng chung.
	 * @return array|null
	 */
	private static function clean_menu( array $node, array &$state ) {
		$id = self::clean_id( isset( $node['id'] ) ? $node['id'] : '' );
		if ( '' === $id || ! self::claim( 'item:' . $id, $state ) ) {
			return null;
		}

		$children = array();
		if ( ! empty( $node['children'] ) && is_array( $node['children'] ) ) {
			foreach ( $node['children'] as $child ) {
				if ( ! is_array( $child ) || ! isset( $child['type'] ) || 'sub' !== $child['type'] ) {
					continue;
				}
				$cid = self::clean_id( isset( $child['id'] ) ? $child['id'] : '' );
				if ( '' === $cid || ! self::claim( 'item:' . $cid, $state ) ) {
					continue;
				}
				$children[] = array(
					'type'   => 'sub',
					'id'     => $cid,
					'label'  => self::clean_label( isset( $child['label'] ) ? $child['label'] : '' ),
					'hidden' => self::clean_roles( isset( $child['hidden'] ) ? $child['hidden'] : array() ),
				) + self::soft_flag( $child );
			}
		}

		return array(
			'type'     => 'menu',
			'id'       => $id,
			'label'    => self::clean_label( isset( $node['label'] ) ? $node['label'] : '' ),
			'icon'     => self::clean_icon( isset( $node['icon'] ) ? $node['icon'] : '' ),
			'hidden'   => self::clean_roles( isset( $node['hidden'] ) ? $node['hidden'] : array() ),
			'children' => $children,
		) + self::soft_flag( $node );
	}

	/**
	 * Cờ "chỉ ẩn trên menu": chỉ ghi khi bật và khi nút có vai trò bị ẩn (mặc định không ghi khoá).
	 *
	 * @param array $node Nút thô.
	 * @return array array( 'soft' => true ) hoặc array()
	 */
	private static function soft_flag( array $node ) {
		$roles = self::clean_roles( isset( $node['hidden'] ) ? $node['hidden'] : array() );
		return ( ! empty( $node['soft'] ) && $roles ) ? array( 'soft' => true ) : array();
	}

	/**
	 * Đánh dấu một id đã dùng; false nếu trùng hoặc vượt số nút tối đa.
	 *
	 * @param string $key   Khoá.
	 * @param array  $state Trạng thái dùng chung.
	 * @return bool
	 */
	private static function claim( $key, array &$state ) {
		if ( isset( $state['seen'][ $key ] ) || $state['count'] >= self::MAX_NODES ) {
			return false;
		}
		$state['seen'][ $key ] = true;
		++$state['count'];
		return true;
	}

	/**
	 * id mục menu: slug (có thể có ?query, "|" ngăn cha/con). Bỏ thẻ, khoảng trắng, ký tự điều khiển.
	 *
	 * @param mixed $id id thô.
	 * @return string
	 */
	public static function clean_id( $id ) {
		if ( ! is_scalar( $id ) ) {
			return '';
		}
		$id = wp_strip_all_tags( (string) $id );
		$id = preg_replace( '/[\x00-\x20\x7f"\'<>\\\\]/', '', $id );
		return substr( (string) $id, 0, self::MAX_ID );
	}

	/**
	 * Tên hiển thị (chữ thuần; được escape khi in).
	 *
	 * @param mixed $label Tên thô.
	 * @return string
	 */
	public static function clean_label( $label ) {
		if ( ! is_scalar( $label ) ) {
			return '';
		}
		$label = trim( sanitize_text_field( (string) $label ) );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $label, 0, self::MAX_LABEL );
		}
		return substr( $label, 0, self::MAX_LABEL );
	}

	/**
	 * Icon: rỗng (giữ gốc), lớp dashicons-*, "none", ảnh SVG data URI base64, hoặc URL http(s).
	 * Nội dung SVG được làm sạch ở trình chỉnh sửa trước khi mã hoá (giai đoạn 2).
	 *
	 * @param mixed $icon Icon thô.
	 * @return string
	 */
	public static function clean_icon( $icon ) {
		if ( ! is_string( $icon ) ) {
			return '';
		}
		$icon = trim( $icon );
		if ( '' === $icon || 'none' === $icon ) {
			return $icon;
		}
		if ( preg_match( '/^dashicons-[a-z0-9-]{1,60}$/', $icon ) ) {
			return $icon;
		}
		if ( strlen( $icon ) < 60000 && preg_match( '#^data:image/svg\+xml;base64,([A-Za-z0-9+/=]+)$#', $icon, $m ) ) {
			return self::svg_is_safe( (string) base64_decode( $m[1], true ) ) ? $icon : ''; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- đọc lại SVG icon để kiểm tra.
		}
		if ( preg_match( '#^https?://#i', $icon ) ) {
			return esc_url_raw( $icon );
		}
		return '';
	}

	/**
	 * SVG icon có an toàn không: phải là thẻ <svg>, không có script, foreignObject, thuộc tính sự kiện, liên kết javascript:
	 * hay tham chiếu ra ngoài. (WordPress vẽ icon menu bằng background-image nên SVG không chạy script, đây là lớp phòng thủ thêm.)
	 *
	 * @param string $svg Mã SVG.
	 * @return bool
	 */
	public static function svg_is_safe( $svg ) {
		if ( '' === $svg || strlen( $svg ) > 40000 || ! preg_match( '/^\s*(<\?xml[^>]*>\s*)?<svg[\s>]/i', $svg ) ) {
			return false;
		}
		return ! preg_match( '/<\s*(script|foreignobject|iframe|object|embed|use|image)\b|\son[a-z]+\s*=|javascript:|data:text|xlink:href\s*=\s*["\']?\s*(?!#)|<!entity|<!doctype/i', $svg );
	}

	/**
	 * Cấu hình thanh admin: id mục => vai trò bị ẩn. Bỏ mục không ẩn với ai và các mục được bảo vệ.
	 *
	 * @param array $raw Dữ liệu thô.
	 * @return array
	 */
	public static function clean_adminbar( array $raw ) {
		$out = array();
		foreach ( $raw as $node => $roles ) {
			$node = substr( preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $node ), 0, 80 );
			if ( '' === $node || in_array( $node, ISHA_Menu_Adminbar::PROTECTED_NODES, true ) || count( $out ) >= 100 ) {
				continue;
			}
			$roles = self::clean_roles( $roles );
			if ( $roles ) {
				$out[ $node ] = $roles;
			}
		}
		ksort( $out );
		return $out;
	}

	/**
	 * Danh sách vai trò (slug). Giá trị đặc biệt ALL_ROLES ("*") = ẩn với tất cả; khi có nó thì bỏ các vai trò khác.
	 *
	 * @param mixed $roles Danh sách thô.
	 * @return string[]
	 */
	public static function clean_roles( $roles ) {
		if ( ! is_array( $roles ) ) {
			return array();
		}
		if ( in_array( self::ALL_ROLES, $roles, true ) ) {
			return array( self::ALL_ROLES );
		}
		$out = array();
		foreach ( $roles as $role ) {
			if ( is_string( $role ) ) {
				$role = sanitize_key( $role );
				if ( '' !== $role ) {
					$out[ $role ] = true;
				}
			}
		}
		return array_keys( $out );
	}
}
