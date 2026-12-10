<?php
/**
 * REST API isha-imm/v1 cho màn hình ISHA Media.
 *
 *   GET  /items           Danh sách (lọc, tìm, sắp xếp, keyset; filter = cây JSON; exact = tắt chịu lỗi gõ).
 *                         Trang đầu trả thêm `corrected` khi từ khoá được sửa lỗi gõ. Quyền: upload_files.
 *   GET  /facets          Số đếm theo loại và theo tháng. Quyền: upload_files.
 *   GET  /items/{id}      Chi tiết một file cho panel inspector. Quyền: upload_files.
 *   POST /items/{id}      Sửa tiêu đề, Alt, chú thích, mô tả. Quyền: edit_post trên file đó.
 *   GET  /status          Tiến độ chỉ mục và hàng đợi. Quyền: upload_files.
 *   POST /jobs/tick       Chạy hàng đợi vài giây (màn hình gọi khi còn việc). Quyền: upload_files.
 *   POST /reindex         Xếp việc lập chỉ mục lại toàn bộ. Quyền: manage_options.
 *
 *   GET  /folders                    Cây thư mục + số file Chưa phân loại.
 *   POST /folders                    Tạo (name, parent).
 *   POST /folders/{id}               Đổi tên (name).
 *   POST /folders/{id}/move          Đổi cha / vị trí (parent, before).
 *   POST /folders/{id}/delete        Xoá (file và thư mục con lên cha).
 *   POST /items/move                 Chuyển file vào thư mục (ids, folder; 0 = Chưa phân loại).
 *   POST /folders/{id}/keep          Giữ lại cả thư mục (keep).
 *
 *   GET  /usage/groups               Nhóm "Theo nội dung" + số file thùng rác, đề xuất dọn.
 *   GET  /usage/posts                Bài của một post type đang dùng media (type).
 *   POST /usage/scan                 Xếp việc quét sử dụng toàn bộ.
 *   POST /items/trash                Đưa vào thùng rác (ids). File đang dùng bị bỏ qua. Quyền: delete_post từng file.
 *   POST /items/restore              Khôi phục (ids). Quyền: delete_post từng file.
 *   POST /items/purge                Xoá vĩnh viễn file trong thùng rác (ids). Quyền: thêm edit_others_posts.
 *   POST /items/{id}/keep            Giữ lại / bỏ giữ lại một file (keep). Quyền: edit_post.
 *
 *   GET  /filters                    Bộ lọc thấy được (có sẵn + của mình + được chia sẻ) và danh sách ghim.
 *   POST /filters                    Tạo (name, tree, scope, shared). Tự ghim.
 *   POST /filters/{id}               Sửa (name, tree, scope, shared). Quyền: người tạo hoặc manage_options.
 *   POST /filters/{id}/delete        Xoá. Quyền: người tạo hoặc manage_options.
 *   POST /filters/pin                Ghim / bỏ ghim (id, pin) cho riêng tài khoản đang dùng.
 *   POST /alt-en/refresh             Xếp việc làm mới trạng thái Alt bản EN.
 *   GET  /search/suggest             Gợi ý khi gõ (q): từ khoá, thư mục, bài viết đang dùng media.
 *   GET  /search/history             10 từ khoá gần nhất của tài khoản.
 *   POST /search/history             Ghi một từ khoá (q).
 *   POST /search/history/delete      Xoá một từ khoá (q) hoặc tất cả (q rỗng).
 *
 *   POST /items/rename               Đổi tiêu đề hàng loạt theo mẫu (ids, pattern, start, pad, preview). Quyền: edit_post từng file.
 *   POST /items/{id}/replace         Thay file, giữ ID và URL (multipart: file). Quyền: edit_post.
 *   POST /items/{id}/versions/{v}/restore  Khôi phục bản trước khi thay. Quyền: edit_post.
 *   POST /items/{id}/lang            Ghép ảnh bản EN (variant). Quyền: edit_post.
 *   POST /items/{id}/lang/delete     Bỏ ghép bản EN. Quyền: edit_post.
 *   GET  /lang/stats                 Số ảnh đang dùng / đã có bản EN.
 *   POST /export                     Xuất ZIP (ids, version, structure). Nhỏ thì tạo ngay, lớn thì tạo nền.
 *   GET  /export/{token}             Tiến độ xuất ZIP (chỉ người tạo).
 *
 *   GET  /dupes                      Nhóm file trùng theo trang (page), kèm gợi ý file nên giữ.
 *   POST /dupes/check                Kiểm tra trước khi upload (files: [{hash, name}]): trùng nội dung / trùng tên.
 *   POST /dupes/ignore               "Không phải trùng" cho một nhóm (ids).
 *   POST /dupes/merge                Giữ một file, gộp các file còn lại (keep, remove). Quyền: edit_post từng file.
 *   POST /dupes/undo/{id}            Hoàn tác một lần gộp.
 *   Quyền của nhóm thư mục, bộ lọc, tìm kiếm, xuất ZIP, trùng lặp: upload_files (mọi tài khoản dùng thư viện đều sắp xếp được).
 *   Xoá dùng POST .../delete thay vì DELETE vì một số shared hosting chặn phương thức DELETE.
 *
 * Mọi request từ màn hình đi kèm nonce wp_rest (header X-WP-Nonce) nên được bảo vệ khỏi CSRF.
 *
 * @package ISHA_Media_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_IMM_REST {

	const NS = 'isha-imm/v1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Đăng ký route.
	 */
	public static function routes() {
		$can_view = array( __CLASS__, 'can_view' );

		register_rest_route(
			self::NS,
			'/items',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_items' ),
				'permission_callback' => $can_view,
			)
		);

		register_rest_route(
			self::NS,
			'/facets',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_facets' ),
				'permission_callback' => $can_view,
			)
		);

		register_rest_route(
			self::NS,
			'/items/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_item' ),
					'permission_callback' => $can_view,
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'update_item' ),
					'permission_callback' => array( __CLASS__, 'can_edit_item' ),
					'args'                => array(
						'title'       => array( 'type' => 'string' ),
						'alt'         => array( 'type' => 'string' ),
						'caption'     => array( 'type' => 'string' ),
						'description' => array( 'type' => 'string' ),
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/status',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_status' ),
				'permission_callback' => $can_view,
			)
		);

		register_rest_route(
			self::NS,
			'/jobs/tick',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'tick' ),
				'permission_callback' => $can_view,
			)
		);

		$int  = array(
			'type'     => 'integer',
			'required' => true,
		);
		$ids  = array(
			'type'     => 'array',
			'items'    => array( 'type' => 'integer' ),
			'required' => true,
			'maxItems' => 2000,
		);
		$name = array(
			'type'     => 'string',
			'required' => true,
		);
		$routes = array(
			array( '/folders', WP_REST_Server::READABLE, 'get_folders', array() ),
			array(
				'/folders',
				WP_REST_Server::CREATABLE,
				'create_folder',
				array(
					'name'   => $name,
					'parent' => array( 'type' => 'integer' ),
				),
			),
			array( '/folders/(?P<id>\d+)', WP_REST_Server::CREATABLE, 'rename_folder', array( 'name' => $name ) ),
			array(
				'/folders/(?P<id>\d+)/move',
				WP_REST_Server::CREATABLE,
				'move_folder',
				array(
					'parent' => $int,
					'before' => array( 'type' => 'integer' ),
				),
			),
			array( '/folders/(?P<id>\d+)/delete', WP_REST_Server::CREATABLE, 'delete_folder', array() ),
			array(
				'/items/move',
				WP_REST_Server::CREATABLE,
				'move_items',
				array(
					'ids'    => $ids,
					'folder' => $int,
				),
			),
			array( '/folders/(?P<id>\\d+)/keep', WP_REST_Server::CREATABLE, 'folder_keep', array( 'keep' => array( 'type' => 'boolean', 'required' => true ) ) ),
			array( '/usage/groups', WP_REST_Server::READABLE, 'usage_groups', array() ),
			array( '/usage/posts', WP_REST_Server::READABLE, 'usage_posts', array( 'type' => array( 'type' => 'string', 'required' => true ) ) ),
			array( '/usage/scan', WP_REST_Server::CREATABLE, 'usage_scan', array() ),
			array( '/items/trash', WP_REST_Server::CREATABLE, 'trash_items', array( 'ids' => $ids ) ),
			array( '/items/restore', WP_REST_Server::CREATABLE, 'restore_items', array( 'ids' => $ids ) ),
			array( '/items/purge', WP_REST_Server::CREATABLE, 'purge_items', array( 'ids' => $ids ) ),
			array( '/items/(?P<id>\\d+)/keep', WP_REST_Server::CREATABLE, 'item_keep', array( 'keep' => array( 'type' => 'boolean', 'required' => true ) ) ),
			array( '/filters', WP_REST_Server::READABLE, 'get_filters', array() ),
			array( '/filters', WP_REST_Server::CREATABLE, 'create_filter', array( 'name' => $name ) ),
			array( '/filters/(?P<id>\\d+)', WP_REST_Server::CREATABLE, 'update_filter', array() ),
			array( '/filters/(?P<id>\\d+)/delete', WP_REST_Server::CREATABLE, 'delete_filter', array() ),
			array(
				'/filters/pin',
				WP_REST_Server::CREATABLE,
				'pin_filter',
				array(
					'id'  => $name,
					'pin' => array(
						'type'     => 'boolean',
						'required' => true,
					),
				),
			),
			array( '/alt-en/refresh', WP_REST_Server::CREATABLE, 'refresh_alt_en', array() ),
			array(
				'/items/rename',
				WP_REST_Server::CREATABLE,
				'rename_items',
				array(
					'ids'     => $ids,
					'pattern' => $name,
					'start'   => array( 'type' => 'integer' ),
					'pad'     => array( 'type' => 'integer' ),
					'preview' => array( 'type' => 'boolean' ),
				),
			),
			array( '/lang/stats', WP_REST_Server::READABLE, 'lang_stats', array() ),
			array(
				'/export',
				WP_REST_Server::CREATABLE,
				'create_export',
				array(
					'ids'       => $ids,
					'version'   => array(
						'type'    => 'string',
						'pattern' => '^(full|original|size:[A-Za-z0-9_-]{1,40})$',
					),
					'structure' => array( 'type' => 'boolean' ),
				),
			),
			array( '/export/(?P<token>[a-z0-9]{24})', WP_REST_Server::READABLE, 'export_status', array() ),
			array( '/dupes', WP_REST_Server::READABLE, 'get_dupes', array( 'page' => array( 'type' => 'integer' ) ) ),
			array(
				'/dupes/check',
				WP_REST_Server::CREATABLE,
				'check_dupes',
				array(
					'files' => array(
						'type'     => 'array',
						'required' => true,
						'maxItems' => 100,
					),
				),
			),
			array( '/dupes/ignore', WP_REST_Server::CREATABLE, 'ignore_dupes', array( 'ids' => $ids ) ),
			array(
				'/dupes/merge',
				WP_REST_Server::CREATABLE,
				'merge_dupes',
				array(
					'keep'   => $int,
					'remove' => $ids,
				),
			),
			array( '/dupes/undo/(?P<id>\\d+)', WP_REST_Server::CREATABLE, 'undo_merge', array() ),
			array( '/search/suggest', WP_REST_Server::READABLE, 'suggest', array( 'q' => array( 'type' => 'string' ) ) ),
			array( '/search/history', WP_REST_Server::READABLE, 'get_history', array() ),
			array( '/search/history', WP_REST_Server::CREATABLE, 'add_history', array( 'q' => $name ) ),
			array( '/search/history/delete', WP_REST_Server::CREATABLE, 'delete_history', array( 'q' => array( 'type' => 'string' ) ) ),
		);
		// Thao tác trên một file: quyền edit_post của file đó.
		$item_routes = array(
			array( '/items/(?P<id>\\d+)/replace', 'replace_item' ),
			array( '/items/(?P<id>\\d+)/versions/(?P<version>\\d+)/restore', 'restore_version' ),
			array( '/items/(?P<id>\\d+)/lang', 'pair_lang' ),
			array( '/items/(?P<id>\\d+)/lang/delete', 'unpair_lang' ),
		);
		foreach ( $item_routes as $route ) {
			register_rest_route(
				self::NS,
				$route[0],
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, $route[1] ),
					'permission_callback' => array( __CLASS__, 'can_edit_item' ),
				)
			);
		}

		foreach ( $routes as $route ) {
			register_rest_route(
				self::NS,
				$route[0],
				array(
					'methods'             => $route[1],
					'callback'            => array( __CLASS__, $route[2] ),
					'permission_callback' => $can_view,
					'args'                => $route[3],
				)
			);
		}

		register_rest_route(
			self::NS,
			'/reindex',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'reindex' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
			)
		);
	}

	/* --- Quyền --------------------------------------------------------------- */

	/**
	 * Xem thư viện: ai có quyền upload.
	 *
	 * @return bool
	 */
	public static function can_view() {
		return current_user_can( 'upload_files' );
	}

	/**
	 * Sửa một file: theo quyền gốc của WordPress (Author chỉ với file mình upload).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public static function can_edit_item( WP_REST_Request $request ) {
		return current_user_can( 'edit_post', (int) $request['id'] );
	}

	/* --- Callback ------------------------------------------------------------ */

	/**
	 * GET /items.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function get_items( WP_REST_Request $request ) {
		$args = ISHA_IMM_Query::parse_args( $request->get_params() );
		if ( is_wp_error( $args ) ) {
			return $args;
		}
		$result = ISHA_IMM_Query::items( $args );
		$ids    = array_map(
			static function ( $row ) {
				return (int) $row->attachment_id;
			},
			$result['rows']
		);
		if ( $ids ) {
			_prime_post_caches( $ids, false, true );
		}

		$items = array();
		foreach ( $result['rows'] as $row ) {
			$items[] = self::format_row( $row );
		}

		return rest_ensure_response(
			array(
				'items'       => $items,
				'next_cursor' => $result['next_cursor'],
				// Tổng chỉ tính ở trang đầu: các trang sau dùng lại số của trang đầu.
				'total'       => '' === $args['cursor'] ? ISHA_IMM_Query::total( $args ) : null,
				'corrected'   => '' === $args['cursor'] ? ISHA_IMM_Query::corrected( $args ) : '',
			)
		);
	}

	/**
	 * GET /facets.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function get_facets( WP_REST_Request $request ) {
		$args = ISHA_IMM_Query::parse_args( $request->get_params() );
		return is_wp_error( $args ) ? $args : rest_ensure_response( ISHA_IMM_Query::facets( $args ) );
	}

	/**
	 * GET /items/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_item( WP_REST_Request $request ) {
		$id = (int) $request['id'];
		$js = wp_prepare_attachment_for_js( $id );
		if ( ! $js ) {
			return new WP_Error( 'isha_imm_not_found', __( 'Không tìm thấy file này. Có thể file vừa bị xoá.', 'isha-media-manage' ), array( 'status' => 404 ) );
		}

		$row  = self::index_row( $id );
		$post = get_post( $id );

		$parent = null;
		if ( $post && $post->post_parent ) {
			$parent_post = get_post( $post->post_parent );
			if ( $parent_post ) {
				$parent = array(
					'id'    => (int) $parent_post->ID,
					'title' => get_the_title( $parent_post ),
					'edit'  => current_user_can( 'edit_post', $parent_post->ID ) ? get_edit_post_link( $parent_post->ID, 'raw' ) : '',
				);
			}
		}

		$preview = '';
		if ( 'image' === $js['type'] ) {
			$src     = wp_get_attachment_image_src( $id, 'large' );
			$preview = $src ? $src[0] : $js['url'];
		}

		return rest_ensure_response(
			array(
				'id'          => $id,
				'title'       => (string) $js['title'],
				'filename'    => (string) $js['filename'],
				'url'         => (string) $js['url'],
				'preview'     => $preview,
				'icon'        => (string) $js['icon'],
				'type'        => (string) $js['type'],
				'mime'        => (string) $js['mime'],
				'group'       => $row ? $row->mime_group : ISHA_IMM_Indexer::mime_group( (string) $js['mime'], strtolower( (string) pathinfo( (string) $js['filename'], PATHINFO_EXTENSION ) ) ),
				'ext'         => $row ? $row->ext : '',
				'size'        => $row && null !== $row->filesize ? (int) $row->filesize : ( isset( $js['filesizeInBytes'] ) ? (int) $js['filesizeInBytes'] : null ),
				'width'       => isset( $js['width'] ) ? (int) $js['width'] : null,
				'height'      => isset( $js['height'] ) ? (int) $js['height'] : null,
				'alt'         => (string) $js['alt'],
				'alt_state'   => $row && null !== $row->alt_state ? (int) $row->alt_state : null,
				'caption'     => (string) $js['caption'],
				'description' => (string) $js['description'],
				'date'        => $post ? mysql_to_rfc3339( $post->post_date ) : '',
				'author'      => isset( $js['authorName'] ) ? (string) $js['authorName'] : '',
				'parent'      => $parent,
				'edit_link'   => isset( $js['editLink'] ) ? (string) $js['editLink'] : '',
				'can_edit'    => current_user_can( 'edit_post', $id ),
				'folder'      => $row && $row->folder_id ? (int) $row->folder_id : 0,
				'folder_trail' => $row && $row->folder_id ? ISHA_IMM_Folders::trail( (int) $row->folder_id ) : array(),
				'usage'       => ISHA_IMM_Usage::of_attachment( $id ),
				'usage_count' => $row && null !== $row->usage_count ? (int) $row->usage_count : null,
				'scanned_at'  => ISHA_IMM_Usage::scanned_at(),
				'trashed_at'  => $row && $row->trashed_at ? mysql_to_rfc3339( (string) $row->trashed_at ) : '',
				'keep'        => $row ? (bool) $row->keep_flag : false,
				'can_delete'  => current_user_can( 'delete_post', $id ),
				'can_purge'   => current_user_can( 'delete_post', $id ) && current_user_can( 'edit_others_posts' ),
				'versions'    => current_user_can( 'edit_post', $id ) ? ISHA_IMM_Replace::versions_of( $id ) : array(),
				'replaced_at' => ISHA_IMM_Replace::stamp( $id ),
				'lang'        => 'image' === $js['type'] ? ISHA_IMM_Lang::info( $id ) : null,
			)
		);
	}

	/**
	 * POST /items/{id}: lưu các trường văn bản. Chỉ trường có gửi lên mới được ghi.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_item( WP_REST_Request $request ) {
		$id   = (int) $request['id'];
		$post = get_post( $id );
		if ( ! $post || 'attachment' !== $post->post_type ) {
			return new WP_Error( 'isha_imm_not_found', __( 'Không tìm thấy file này. Có thể file vừa bị xoá.', 'isha-media-manage' ), array( 'status' => 404 ) );
		}

		$update = array( 'ID' => $id );
		if ( null !== $request->get_param( 'title' ) ) {
			$update['post_title'] = sanitize_text_field( (string) $request->get_param( 'title' ) );
		}
		if ( null !== $request->get_param( 'caption' ) ) {
			$update['post_excerpt'] = wp_kses_post( (string) $request->get_param( 'caption' ) );
		}
		if ( null !== $request->get_param( 'description' ) ) {
			$update['post_content'] = wp_kses_post( (string) $request->get_param( 'description' ) );
		}

		if ( count( $update ) > 1 ) {
			$result = wp_update_post( wp_slash( $update ), true );
			if ( is_wp_error( $result ) ) {
				return new WP_Error( 'isha_imm_save_failed', __( 'Chưa lưu được. Hãy thử lại.', 'isha-media-manage' ), array( 'status' => 500 ) );
			}
		}

		if ( null !== $request->get_param( 'alt' ) && wp_attachment_is_image( $id ) ) {
			update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( sanitize_text_field( (string) $request->get_param( 'alt' ) ) ) );
		}

		ISHA_IMM_Indexer::index( $id );
		clean_post_cache( $id );

		return self::get_item( $request );
	}

	/**
	 * GET /status.
	 *
	 * @return WP_REST_Response
	 */
	public static function get_status() {
		return rest_ensure_response( self::status_payload( ISHA_IMM_Jobs::status() ) );
	}

	/**
	 * POST /jobs/tick: chạy hàng đợi khoảng 6 giây rồi trả trạng thái.
	 *
	 * @return WP_REST_Response
	 */
	public static function tick() {
		// Tự chữa: số dòng chỉ mục lệch tổng attachment mà không còn việc nào chờ (attachment thêm thẳng vào DB, lỗi giữa chừng…)
		// thì xếp lại việc reindex, tối đa một lần mỗi giờ.
		$progress = ISHA_IMM_Indexer::progress();
		$jobs     = ISHA_IMM_Jobs::status();
		if ( 0 === $jobs['pending'] && $progress['indexed'] < $progress['total'] && ! get_transient( 'isha_imm_autoheal' ) ) {
			set_transient( 'isha_imm_autoheal', 1, HOUR_IN_SECONDS );
			ISHA_IMM_Jobs::enqueue( 'reindex' );
		}
		return rest_ensure_response( self::status_payload( ISHA_IMM_Jobs::run( 6 ) ) );
	}

	/**
	 * POST /reindex.
	 *
	 * @return WP_REST_Response
	 */
	public static function reindex() {
		ISHA_IMM_Jobs::enqueue( 'reindex' );
		return rest_ensure_response( self::status_payload( ISHA_IMM_Jobs::status() ) );
	}

	/* --- Thư mục ------------------------------------------------------------- */

	/**
	 * GET /folders.
	 *
	 * @return WP_REST_Response
	 */
	public static function get_folders() {
		return rest_ensure_response(
			array(
				'folders'       => ISHA_IMM_Folders::all(),
				'uncategorized' => ISHA_IMM_Folders::uncategorized_count(),
			)
		);
	}

	public static function create_folder( WP_REST_Request $request ) {
		$id = ISHA_IMM_Folders::create( (string) $request['name'], (int) $request['parent'] );
		return is_wp_error( $id ) ? $id : self::folders_with( array( 'id' => $id ) );
	}

	public static function rename_folder( WP_REST_Request $request ) {
		$ok = ISHA_IMM_Folders::rename( (int) $request['id'], (string) $request['name'] );
		return is_wp_error( $ok ) ? $ok : self::folders_with( array( 'id' => (int) $request['id'] ) );
	}

	public static function move_folder( WP_REST_Request $request ) {
		$ok = ISHA_IMM_Folders::move( (int) $request['id'], (int) $request['parent'], (int) $request['before'] );
		return is_wp_error( $ok ) ? $ok : self::folders_with( array( 'id' => (int) $request['id'] ) );
	}

	public static function delete_folder( WP_REST_Request $request ) {
		$ok = ISHA_IMM_Folders::delete( (int) $request['id'] );
		return is_wp_error( $ok ) ? $ok : self::folders_with( array( 'deleted' => (int) $request['id'] ) );
	}

	public static function move_items( WP_REST_Request $request ) {
		$changed = ISHA_IMM_Folders::assign( (array) $request['ids'], (int) $request['folder'] );
		return is_wp_error( $changed ) ? $changed : self::folders_with( array( 'changed' => $changed ) );
	}

	/**
	 * Kết quả kèm cây thư mục mới nhất (để giao diện vẽ lại số đếm).
	 *
	 * @param array $extra Trường thêm.
	 * @return WP_REST_Response
	 */
	private static function folders_with( array $extra ) {
		return rest_ensure_response(
			array_merge(
				$extra,
				array(
					'folders'       => ISHA_IMM_Folders::all(),
					'uncategorized' => ISHA_IMM_Folders::uncategorized_count(),
				)
			)
		);
	}

	public static function folder_keep( WP_REST_Request $request ) {
		$ok = ISHA_IMM_Trash::set_folder_keep( (int) $request['id'], (bool) $request['keep'] );
		return is_wp_error( $ok ) ? $ok : self::folders_with( array( 'id' => (int) $request['id'] ) );
	}

	/* --- Sử dụng, thùng rác ------------------------------------------------------ */

	public static function usage_groups() {
		return rest_ensure_response( array_merge( ISHA_IMM_Usage::groups(), array( 'cleanup' => ISHA_IMM_Trash::counts() ) ) );
	}

	public static function usage_posts( WP_REST_Request $request ) {
		return rest_ensure_response( array( 'posts' => ISHA_IMM_Usage::posts_of_type( sanitize_key( (string) $request['type'] ) ) ) );
	}

	public static function usage_scan() {
		ISHA_IMM_Jobs::enqueue( 'usage_scan' );
		return rest_ensure_response( self::status_payload( ISHA_IMM_Jobs::status() ) );
	}

	public static function trash_items( WP_REST_Request $request ) {
		return self::with_counts( ISHA_IMM_Trash::trash( (array) $request['ids'] ) );
	}

	public static function restore_items( WP_REST_Request $request ) {
		return self::with_counts( ISHA_IMM_Trash::restore( (array) $request['ids'] ) );
	}

	public static function purge_items( WP_REST_Request $request ) {
		return self::with_counts( ISHA_IMM_Trash::purge( (array) $request['ids'] ) );
	}

	public static function item_keep( WP_REST_Request $request ) {
		$ok = ISHA_IMM_Trash::set_keep( (int) $request['id'], (bool) $request['keep'] );
		return is_wp_error( $ok ) ? $ok : self::get_item( $request );
	}

	/* --- Bộ lọc đã lưu, tìm kiếm ----------------------------------------------------- */

	public static function get_filters() {
		return self::filters_with( array() );
	}

	public static function create_filter( WP_REST_Request $request ) {
		$id = ISHA_IMM_Saved_Filters::create( self::filter_body( $request ) );
		return is_wp_error( $id ) ? $id : self::filters_with( array( 'id' => (string) $id ) );
	}

	public static function update_filter( WP_REST_Request $request ) {
		$ok = ISHA_IMM_Saved_Filters::update( (int) $request['id'], self::filter_body( $request ) );
		return is_wp_error( $ok ) ? $ok : self::filters_with( array( 'id' => (string) (int) $request['id'] ) );
	}

	public static function delete_filter( WP_REST_Request $request ) {
		$ok = ISHA_IMM_Saved_Filters::delete( (int) $request['id'] );
		return is_wp_error( $ok ) ? $ok : self::filters_with( array( 'deleted' => (string) (int) $request['id'] ) );
	}

	public static function pin_filter( WP_REST_Request $request ) {
		ISHA_IMM_Saved_Filters::pin( (string) $request['id'], (bool) $request['pin'] );
		return self::filters_with( array() );
	}

	public static function refresh_alt_en() {
		ISHA_IMM_Jobs::enqueue( 'alt_en' );
		return rest_ensure_response( self::status_payload( ISHA_IMM_Jobs::status() ) );
	}

	/**
	 * Trường bộ lọc có trong body (chỉ những trường được gửi).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	private static function filter_body( WP_REST_Request $request ) {
		$body = (array) $request->get_json_params();
		return array_intersect_key( $body, array_flip( array( 'name', 'tree', 'scope', 'shared' ) ) );
	}

	/**
	 * Kết quả kèm danh sách bộ lọc và ghim mới nhất.
	 *
	 * @param array $extra Trường thêm.
	 * @return WP_REST_Response
	 */
	private static function filters_with( array $extra ) {
		$visible = ISHA_IMM_Saved_Filters::visible();
		return rest_ensure_response(
			array_merge(
				$extra,
				array(
					'filters' => $visible,
					'pins'    => ISHA_IMM_Saved_Filters::pins( $visible ),
				)
			)
		);
	}

	/**
	 * GET /search/suggest: từ khoá hoàn thành theo tiền tố, thư mục khớp tên, bài viết khớp tiêu đề (đang dùng media).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function suggest( WP_REST_Request $request ) {
		global $wpdb;
		$q    = mb_substr( sanitize_text_field( (string) $request['q'] ), 0, 100 );
		$norm = ISHA_IMM_Indexer::normalize( $q );
		$out  = array(
			'terms'   => array(),
			'folders' => array(),
			'posts'   => array(),
		);
		if ( strlen( $norm ) < 2 ) {
			return rest_ensure_response( $out );
		}

		$out['terms'] = ISHA_IMM_Vocab::suggest( $q );

		foreach ( ISHA_IMM_Folders::all() as $folder ) {
			if ( false !== strpos( ISHA_IMM_Indexer::normalize( $folder['name'] ), $norm ) ) {
				$out['folders'][] = array(
					'id'    => (int) $folder['id'],
					'name'  => (string) $folder['name'],
					'trail' => wp_list_pluck( ISHA_IMM_Folders::trail( (int) $folder['id'] ), 'name' ),
				);
				if ( count( $out['folders'] ) >= 5 ) {
					break;
				}
			}
		}

		// Bài viết đang dùng ít nhất một file, tiêu đề chứa từ khoá (so sánh theo collation của bảng posts).
		$usage = ISHA_IMM_Installer::table( 'usage' );
		$rows  = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, p.post_title, p.post_type, COUNT(DISTINCT u.attachment_id) AS n FROM {$usage} u JOIN {$wpdb->posts} p ON p.ID = u.object_id WHERE u.object_type = 'post' AND p.post_title LIKE %s GROUP BY p.ID, p.post_title, p.post_type ORDER BY n DESC LIMIT 5", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'%' . $wpdb->esc_like( $q ) . '%'
			)
		);
		foreach ( $rows as $row ) {
			$type             = get_post_type_object( (string) $row->post_type );
			$out['posts'][] = array(
				'key'   => 'post:' . (int) $row->ID,
				'title' => '' !== (string) $row->post_title ? (string) $row->post_title : __( '(không tiêu đề)', 'isha-media-manage' ),
				'type'  => $type ? (string) $type->labels->singular_name : (string) $row->post_type,
				'count' => (int) $row->n,
			);
		}

		return rest_ensure_response( $out );
	}

	public static function get_history() {
		return rest_ensure_response( array( 'history' => ISHA_IMM_Saved_Filters::history() ) );
	}

	public static function add_history( WP_REST_Request $request ) {
		return rest_ensure_response( array( 'history' => ISHA_IMM_Saved_Filters::remember( (string) $request['q'] ) ) );
	}

	public static function delete_history( WP_REST_Request $request ) {
		return rest_ensure_response( array( 'history' => ISHA_IMM_Saved_Filters::forget( (string) $request['q'] ) ) );
	}

	/* --- Đổi tiêu đề, thay file, ngôn ngữ, ZIP ------------------------------------------- */

	public static function rename_items( WP_REST_Request $request ) {
		$ids     = (array) $request['ids'];
		$pattern = (string) $request['pattern'];
		$start   = null === $request['start'] ? 1 : (int) $request['start'];
		$pad     = (int) $request['pad'];
		if ( $request['preview'] ) {
			$rows = ISHA_IMM_Rename::preview( array_slice( $ids, 0, 50 ), $pattern, $start, $pad );
			return is_wp_error( $rows ) ? $rows : rest_ensure_response( array( 'rows' => $rows ) );
		}
		$result = ISHA_IMM_Rename::apply( $ids, $pattern, $start, $pad );
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	public static function replace_item( WP_REST_Request $request ) {
		$files = $request->get_file_params();
		if ( empty( $files['file'] ) || ! is_array( $files['file'] ) ) {
			return new WP_Error( 'isha_imm_upload', __( 'Không nhận được file tải lên.', 'isha-media-manage' ), array( 'status' => 400 ) );
		}
		$ok = ISHA_IMM_Replace::replace( (int) $request['id'], $files['file'] );
		return is_wp_error( $ok ) ? $ok : self::get_item( $request );
	}

	public static function restore_version( WP_REST_Request $request ) {
		$ok = ISHA_IMM_Replace::restore( (int) $request['id'], (int) $request['version'] );
		return is_wp_error( $ok ) ? $ok : self::get_item( $request );
	}

	public static function pair_lang( WP_REST_Request $request ) {
		$ok = ISHA_IMM_Lang::pair( (int) $request['id'], (int) $request['variant'] );
		return is_wp_error( $ok ) ? $ok : self::get_item( $request );
	}

	public static function unpair_lang( WP_REST_Request $request ) {
		ISHA_IMM_Lang::unpair( (int) $request['id'] );
		return self::get_item( $request );
	}

	public static function get_dupes( WP_REST_Request $request ) {
		$page = max( 1, (int) $request['page'] );
		return rest_ensure_response( array_merge( ISHA_IMM_Dupes::page( $page ), array( 'counts' => ISHA_IMM_Dupes::counts() ) ) );
	}

	public static function check_dupes( WP_REST_Request $request ) {
		return rest_ensure_response( array( 'files' => ISHA_IMM_Dupes::check( (array) $request['files'] ) ) );
	}

	public static function ignore_dupes( WP_REST_Request $request ) {
		ISHA_IMM_Dupes::ignore( (array) $request['ids'] );
		return rest_ensure_response( array( 'counts' => ISHA_IMM_Dupes::counts() ) );
	}

	public static function merge_dupes( WP_REST_Request $request ) {
		$result = ISHA_IMM_Merge::merge( (int) $request['keep'], (array) $request['remove'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return self::with_counts( array_merge( $result, array( 'dupes' => ISHA_IMM_Dupes::counts() ) ) );
	}

	public static function undo_merge( WP_REST_Request $request ) {
		$ok = ISHA_IMM_Merge::undo( (int) $request['id'] );
		return is_wp_error( $ok ) ? $ok : self::with_counts( array( 'dupes' => ISHA_IMM_Dupes::counts() ) );
	}

	public static function lang_stats() {
		return rest_ensure_response( array_merge( ISHA_IMM_Lang::stats(), array( 'enabled' => ISHA_IMM_Lang::enabled() ) ) );
	}

	public static function create_export( WP_REST_Request $request ) {
		$result = ISHA_IMM_Export::create( (array) $request['ids'], $request['version'] ? (string) $request['version'] : 'full', (bool) $request['structure'] );
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	public static function export_status( WP_REST_Request $request ) {
		$result = ISHA_IMM_Export::status( (string) $request['token'] );
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	/**
	 * Kết quả kèm số đếm mới (thư mục, dọn dẹp).
	 *
	 * @param array $result Kết quả thao tác.
	 * @return WP_REST_Response
	 */
	private static function with_counts( array $result ) {
		return rest_ensure_response(
			array_merge(
				$result,
				array(
					'folders'       => ISHA_IMM_Folders::all(),
					'uncategorized' => ISHA_IMM_Folders::uncategorized_count(),
					'cleanup'       => ISHA_IMM_Trash::counts(),
				)
			)
		);
	}

	/* --- Tiện ích ------------------------------------------------------------ */

	/**
	 * Gộp tiến độ chỉ mục và trạng thái hàng đợi.
	 *
	 * @param array $jobs Trạng thái hàng đợi.
	 * @return array
	 */
	public static function status_payload( array $jobs ) {
		return array_merge( ISHA_IMM_Indexer::progress(), $jobs, array( 'scanned_at' => ISHA_IMM_Usage::scanned_at() ) );
	}

	/**
	 * Một dòng chỉ mục thành dữ liệu gọn cho lưới.
	 *
	 * @param object $row Dòng bảng index.
	 * @return array
	 */
	private static function format_row( $row ) {
		$id    = (int) $row->attachment_id;
		$thumb = '';
		$large = '';
		$icon  = false;

		if ( 'image' === $row->mime_group ) {
			if ( 'svg' === $row->ext ) {
				$thumb = (string) wp_get_attachment_url( $id );
				$large = $thumb;
			} else {
				$src   = wp_get_attachment_image_src( $id, 'medium' );
				$thumb = $src ? $src[0] : (string) wp_get_attachment_url( $id );
				$big   = wp_get_attachment_image_src( $id, 'large' );
				$large = $big ? $big[0] : $thumb;
			}
		}
		if ( '' === $thumb ) {
			$thumb = (string) wp_mime_type_icon( $id );
			$icon  = true;
		}

		return array(
			'id'        => $id,
			'title'     => (string) $row->title,
			'filename'  => (string) $row->filename,
			'group'     => (string) $row->mime_group,
			'ext'       => (string) $row->ext,
			'size'      => null !== $row->filesize ? (int) $row->filesize : null,
			'width'     => null !== $row->width ? (int) $row->width : null,
			'height'    => null !== $row->height ? (int) $row->height : null,
			'alt_state' => null !== $row->alt_state ? (int) $row->alt_state : null,
			'date'      => mysql_to_rfc3339( (string) $row->uploaded_at ),
			'thumb'     => $thumb,
			'large'     => $large,
			'icon'      => $icon,
			'folder'    => null !== $row->folder_id ? (int) $row->folder_id : 0,
			'usage'     => null !== $row->usage_count ? (int) $row->usage_count : null,
			'trashed'   => ! empty( $row->trashed_at ),
		);
	}

	/**
	 * Dòng chỉ mục của một attachment (lập chỉ mục ngay nếu chưa có).
	 *
	 * @param int $id ID attachment.
	 * @return object|null
	 */
	private static function index_row( $id ) {
		global $wpdb;
		$table = ISHA_IMM_Installer::table( 'index' );
		$sql   = $wpdb->prepare( "SELECT * FROM {$table} WHERE attachment_id = %d", $id ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row   = $wpdb->get_row( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( ! $row && ISHA_IMM_Indexer::index( $id ) ) {
			$row = $wpdb->get_row( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
		return $row ? $row : null;
	}
}
