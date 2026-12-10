<?php
/**
 * ISHA Media Manage: công cụ thử tải và kiểm thử (chỉ chạy bằng dòng lệnh, KHÔNG BAO GIỜ trên DB thật `isha`).
 *
 * Cách dùng (Windows, XAMPP; chạy trong thư mục gốc của site):
 *   C:\xampp\php\php.exe tools\isha-imm-loadtest.php --db=isha_fixture --count=10000
 *   C:\xampp\php\php.exe tools\isha-imm-loadtest.php --db=isha_fixture --count=25000 --real=300
 *   C:\xampp\php\php.exe tools\isha-imm-loadtest.php --db=isha_sandbox --bench
 *   C:\xampp\php\php.exe tools\isha-imm-loadtest.php --db=isha_fixture --cleanup
 *
 * Tham số:
 *   --db=<tên>     Bắt buộc. DB để chạy (bỏ qua DB_NAME của wp-config.php). Từ chối nếu là DB thật (isha).
 *   --count=<n>    Sinh n attachment giả (không có file thật, chỉ metadata) rồi lập chỉ mục, quét sử dụng, đo thời gian.
 *   --real=<n>     Sinh thêm n ảnh thật bằng GD trong uploads/isha-imm-fixture/ (có bản sao y hệt và bản thu nhỏ)
 *                  để thử băm SHA-256, pHash và tìm trùng.
 *   --posts=<n>    Số bài giả dùng media (ảnh đại diện, ảnh trong nội dung, field) để thử bộ quét. Mặc định 300.
 *   --bench        Chỉ đo truy vấn trên dữ liệu đang có (dùng cho isha_sandbox, bản sao DB thật).
 *   --reindex      Lập chỉ mục lại + quét sử dụng toàn bộ trước khi đo (dùng cùng --bench).
 *   --cleanup      Xoá mọi dữ liệu do công cụ này sinh ra (attachment, bài, thư mục, file trong uploads/isha-imm-fixture/).
 *
 * Mọi dữ liệu sinh ra có meta/option đánh dấu `_isha_imm_fixture` để --cleanup xoá đúng phần đó.
 *
 * @package ISHA_Media_Manage
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$isha_opts = getopt( '', array( 'db:', 'count::', 'real::', 'posts::', 'bench', 'reindex', 'cleanup', 'real-db::' ) );
$isha_db   = isset( $isha_opts['db'] ) ? (string) $isha_opts['db'] : '';
$isha_real = 'isha'; // DB của site thật: không bao giờ chạy trên DB này.

if ( '' === $isha_db || ! preg_match( '/^[A-Za-z0-9_]+$/', $isha_db ) ) {
	fwrite( STDERR, "Thiếu --db=<tên DB> (vd --db=isha_fixture).\n" );
	exit( 1 );
}
if ( strtolower( $isha_db ) === $isha_real ) {
	fwrite( STDERR, "Từ chối: --db=isha là DB thật của site.\n" );
	exit( 1 );
}

// Ghi đè DB_NAME trước khi wp-config.php định nghĩa (định nghĩa lại hằng chỉ sinh cảnh báo, giá trị đầu được giữ).
define( 'DB_NAME', $isha_db );
define( 'WP_USE_THEMES', false );
$_SERVER['HTTP_HOST']   = isset( $_SERVER['HTTP_HOST'] ) ? $_SERVER['HTTP_HOST'] : 'localhost';
$_SERVER['REQUEST_URI'] = '/';
// Bỏ đúng cảnh báo "DB_NAME already defined" do wp-config.php định nghĩa lại; mọi lỗi khác giữ nguyên.
set_error_handler(
	static function ( $no, $message ) {
		return false !== strpos( (string) $message, 'DB_NAME' );
	},
	E_WARNING
);
require dirname( __DIR__ ) . '/wp-load.php';
restore_error_handler();

global $wpdb;
if ( $wpdb->dbname !== $isha_db ) {
	fwrite( STDERR, "Không chuyển được sang DB {$isha_db} (đang dùng {$wpdb->dbname}). Dừng.\n" );
	exit( 1 );
}

if ( ! class_exists( 'ISHA_IMM_Installer' ) ) {
	$isha_plugin = WP_PLUGIN_DIR . '/isha-media-manage/isha-media-manage.php';
	if ( ! is_file( $isha_plugin ) ) {
		fwrite( STDERR, "Không tìm thấy plugin isha-media-manage.\n" );
		exit( 1 );
	}
	require_once $isha_plugin;
	isha_imm_init();
	ISHA_IMM_Installer::activate();
}
ISHA_IMM_Installer::maybe_upgrade();

$isha_admin = get_users(
	array(
		'role'   => 'administrator',
		'number' => 1,
		'fields' => 'ID',
	)
);
wp_set_current_user( $isha_admin ? (int) $isha_admin[0] : 1 );

isha_line( "ISHA Media Manage – thử tải trên DB {$isha_db} (plugin " . ISHA_IMM_VERSION . ', PHP ' . PHP_VERSION . ', MySQL ' . $wpdb->db_version() . ')' );

if ( isset( $isha_opts['cleanup'] ) ) {
	isha_cleanup();
	exit( 0 );
}

if ( isset( $isha_opts['count'] ) ) {
	$isha_count = max( 1, (int) $isha_opts['count'] );
	$isha_posts = isset( $isha_opts['posts'] ) ? max( 0, (int) $isha_opts['posts'] ) : 300;
	$isha_real_n = isset( $isha_opts['real'] ) ? max( 0, (int) $isha_opts['real'] ) : 0;
	isha_generate( $isha_count, $isha_real_n, $isha_posts );
	isha_process();
	isha_bench();
	exit( 0 );
}

if ( isset( $isha_opts['bench'] ) ) {
	if ( isset( $isha_opts['reindex'] ) ) {
		ISHA_IMM_Jobs::enqueue( 'reindex' );
		ISHA_IMM_Jobs::enqueue( 'usage_scan' );
		isha_process();
	}
	isha_bench();
	exit( 0 );
}

fwrite( STDERR, "Chọn một việc: --count=<n>, --bench hoặc --cleanup.\n" );
exit( 1 );

/* --- Sinh dữ liệu ------------------------------------------------------------------- */

/**
 * Sinh attachment giả, ảnh thật (tuỳ chọn), thư mục và bài dùng media.
 *
 * @param int $count Số attachment giả.
 * @param int $real  Số ảnh thật.
 * @param int $posts Số bài.
 */
function isha_generate( $count, $real, $posts ) {
	global $wpdb;
	$t     = microtime( true );
	$words = array( 'trị liệu', 'da', 'chăm sóc', 'bác sĩ', 'Linh Võ', 'không gian', 'phòng', 'thư giãn', 'mụn', 'nám', 'trẻ hoá', 'laser', 'peel', 'sự kiện', 'workshop', 'khách hàng', 'trước', 'sau', 'liệu trình', 'ISHA', 'Harmony', 'serum', 'mặt nạ', 'tư vấn', 'lễ tân', 'chân dung', 'đội ngũ', 'thiết bị', 'sảnh', 'ánh sáng', 'thiên nhiên', 'gỗ', 'đá', 'lá', 'nắng' );
	$types = array(
		array( 'image/jpeg', 'jpg', 60 ),
		array( 'image/png', 'png', 12 ),
		array( 'image/webp', 'webp', 12 ),
		array( 'image/svg+xml', 'svg', 2 ),
		array( 'application/pdf', 'pdf', 8 ),
		array( 'video/mp4', 'mp4', 4 ),
		array( 'application/zip', 'zip', 2 ),
	);
	$pool = array();
	foreach ( $types as $type ) {
		$pool = array_merge( $pool, array_fill( 0, $type[2], $type ) );
	}
	$authors = array_map( 'intval', (array) $wpdb->get_col( "SELECT ID FROM {$wpdb->users} ORDER BY ID ASC LIMIT 5" ) );
	$authors = $authors ? $authors : array( 1 );
	$now     = time();

	mt_srand( 20261209 );
	$batch = 500;
	$made  = 0;
	while ( $made < $count ) {
		$n     = min( $batch, $count - $made );
		$posts_sql = array();
		$names = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$type  = $pool[ mt_rand( 0, count( $pool ) - 1 ) ];
			$title = ucfirst( $words[ mt_rand( 0, count( $words ) - 1 ) ] . ' ' . $words[ mt_rand( 0, count( $words ) - 1 ) ] ) . ' ' . ( $made + $i + 1 );
			$date  = gmdate( 'Y-m-d H:i:s', $now - mt_rand( 0, 3 * 365 ) * DAY_IN_SECONDS - mt_rand( 0, 86399 ) );
			$slug  = sanitize_title( remove_accents( $title ) );
			$names[] = array( $slug, $type, $date, $title );
			// Cột: post_author, post_date, post_date_gmt, post_title, post_name, post_modified, (post_status, comment_status,
			// ping_status cố định), post_modified_gmt, guid, post_excerpt, (post_type cố định), post_mime_type, (3 cột rỗng).
			$posts_sql[] = $wpdb->prepare( "(%d,%s,%s,%s,%s,%s,'inherit','closed','closed',%s,%s,%s,'attachment',%s,'','','')", $authors[ mt_rand( 0, count( $authors ) - 1 ) ], $date, $date, $title, $slug, $date, $date, '', '', $type[0] );
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query( "INSERT INTO {$wpdb->posts} (post_author, post_date, post_date_gmt, post_title, post_name, post_modified, post_status, comment_status, ping_status, post_modified_gmt, guid, post_excerpt, post_type, post_mime_type, post_content, to_ping, pinged) VALUES " . implode( ',', $posts_sql ) );
		$first = (int) $wpdb->insert_id;
		$meta  = array();
		foreach ( $names as $i => $info ) {
			list( $slug, $type, $date ) = $info;
			$id   = $first + $i;
			$file = 'isha-imm-fixture/' . substr( $date, 0, 4 ) . '/' . substr( $date, 5, 2 ) . '/' . $slug . '.' . $type[1];
			$meta[] = $wpdb->prepare( '(%d,%s,%s)', $id, '_wp_attached_file', $file );
			$meta[] = $wpdb->prepare( '(%d,%s,%s)', $id, '_isha_imm_fixture', '1' );
			if ( 0 === strpos( $type[0], 'image/' ) && 'svg' !== $type[1] ) {
				$w     = array( 640, 800, 1080, 1200, 1600, 1920, 2560, 3000, 4000 )[ mt_rand( 0, 8 ) ];
				$ratio = array( 1, 4 / 3, 3 / 4, 16 / 9, 9 / 16, 3 / 2, 2 / 3 )[ mt_rand( 0, 6 ) ];
				$h     = (int) round( $w / $ratio );
				$md    = array(
					'width'    => $w,
					'height'   => $h,
					'file'     => $file,
					'filesize' => mt_rand( 40, 3000 ) * 1024,
					'sizes'    => array(
						'thumbnail' => array(
							'file'      => $slug . '-150x150.' . $type[1],
							'width'     => 150,
							'height'    => 150,
							'mime-type' => $type[0],
						),
						'medium'    => array(
							'file'      => $slug . '-300x' . (int) round( 300 / $ratio ) . '.' . $type[1],
							'width'     => 300,
							'height'    => (int) round( 300 / $ratio ),
							'mime-type' => $type[0],
						),
					),
				);
				$meta[] = $wpdb->prepare( '(%d,%s,%s)', $id, '_wp_attachment_metadata', maybe_serialize( $md ) );
				$r      = mt_rand( 1, 10 );
				if ( $r <= 6 ) {
					$meta[] = $wpdb->prepare( '(%d,%s,%s)', $id, '_wp_attachment_image_alt', $info[3] . ' tại ISHA' );
				} elseif ( $r <= 8 ) {
					$meta[] = $wpdb->prepare( '(%d,%s,%s)', $id, '_wp_attachment_image_alt', $slug );
				}
			} else {
				$meta[] = $wpdb->prepare( '(%d,%s,%s)', $id, '_wp_attachment_metadata', maybe_serialize( array( 'filesize' => mt_rand( 50, 20000 ) * 1024 ) ) );
			}
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query( "INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value) VALUES " . implode( ',', $meta ) );
		$made += $n;
		isha_progress( 'Sinh attachment giả', $made, $count );
	}
	isha_line( sprintf( '  %s attachment giả trong %.1f giây.', number_format( $count ), microtime( true ) - $t ) );

	if ( $real > 0 ) {
		isha_real_images( $real );
	}

	// Thư mục: 8 thư mục gốc, mỗi thư mục 5 thư mục con, một số có cháu.
	$t       = microtime( true );
	$folders = array();
	foreach ( array( 'Trang chủ', 'Dịch vụ', 'Không gian', 'Sự kiện', 'Tin tức', 'Đội ngũ', 'Trước – sau', 'Thương hiệu' ) as $root_name ) {
		$root = ISHA_IMM_Folders::create( '[Thử] ' . $root_name, 0 );
		if ( is_wp_error( $root ) ) {
			continue;
		}
		$folders[] = $root;
		for ( $k = 1; $k <= 5; $k++ ) {
			$child = ISHA_IMM_Folders::create( $root_name . ' ' . $k, $root );
			if ( ! is_wp_error( $child ) ) {
				$folders[] = $child;
				if ( 1 === $k ) {
					$grand = ISHA_IMM_Folders::create( 'Lưu trữ', $child );
					if ( ! is_wp_error( $grand ) ) {
						$folders[] = $grand;
					}
				}
			}
		}
	}
	update_option( '_isha_imm_fixture_folders', $folders, false );
	isha_line( sprintf( '  %d thư mục trong %.1f giây.', count( $folders ), microtime( true ) - $t ) );

	// Bài dùng media: ảnh đại diện, ảnh trong nội dung, field kiểu ACF.
	$t   = microtime( true );
	$ids = array_map( 'intval', (array) $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_isha_imm_fixture' ORDER BY post_id ASC" ) );
	for ( $i = 0; $i < $posts && $ids; $i++ ) {
		$a    = $ids[ mt_rand( 0, count( $ids ) - 1 ) ];
		$b    = $ids[ mt_rand( 0, count( $ids ) - 1 ) ];
		$c    = $ids[ mt_rand( 0, count( $ids ) - 1 ) ];
		$post = wp_insert_post(
			array(
				'post_title'   => '[Thử] Bài ' . ( $i + 1 ),
				'post_status'  => 'publish',
				'post_type'    => 0 === $i % 3 ? 'page' : 'post',
				'post_content' => '<!-- wp:image {"id":' . $b . '} --><figure class="wp-block-image"><img src="' . esc_url( wp_get_attachment_url( $b ) ) . '" class="wp-image-' . $b . '"/></figure><!-- /wp:image -->',
			)
		);
		if ( $post && ! is_wp_error( $post ) ) {
			update_post_meta( $post, '_thumbnail_id', $a );
			update_post_meta( $post, 'hero_image', $c );
			update_post_meta( $post, '_isha_imm_fixture', '1' );
		}
	}
	isha_line( sprintf( '  %d bài dùng media trong %.1f giây.', $posts, microtime( true ) - $t ) );

	// Sau khi lập chỉ mục mới chia file vào thư mục (xem isha_process).
	update_option( '_isha_imm_fixture_pending_folders', 1, false );
	ISHA_IMM_Jobs::enqueue( 'reindex' );
	ISHA_IMM_Jobs::enqueue( 'usage_scan' );
}

/**
 * Ảnh thật bằng GD: 1/3 bản gốc, 1/3 bản sao y hệt, 1/3 bản thu nhỏ + nén lại (trùng về hình).
 *
 * @param int $n Số ảnh.
 */
function isha_real_images( $n ) {
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$t       = microtime( true );
	$uploads = wp_get_upload_dir();
	$dir     = trailingslashit( $uploads['basedir'] ) . 'isha-imm-fixture/real/';
	wp_mkdir_p( $dir );
	$base = max( 1, (int) floor( $n / 3 ) );
	$made = 0;
	for ( $i = 0; $i < $base && $made < $n; $i++ ) {
		$w  = 1200;
		$h  = 800;
		$im = imagecreatetruecolor( $w, $h );
		for ( $y = 0; $y < $h; $y += 20 ) {
			for ( $x = 0; $x < $w; $x += 20 ) {
				$c = imagecolorallocate( $im, ( intdiv( $x * 255, $w ) + $i * 37 ) % 255, ( intdiv( $y * 255, $h ) + $i * 11 ) % 255, ( $x + $y + $i * 53 ) % 255 );
				imagefilledrectangle( $im, $x, $y, $x + 19, $y + 19, $c );
			}
		}
		imagefilledellipse( $im, 300 + ( $i * 47 ) % 600, 400, 260, 180, imagecolorallocate( $im, 245, 236, 215 ) );
		$file = $dir . 'anh-that-' . $i . '.jpg';
		imagejpeg( $im, $file, 88 );
		$made += isha_attach( $file, 'Ảnh thật ' . $i );
		if ( $made < $n ) {
			copy( $file, $dir . 'anh-that-' . $i . '-ban-sao.jpg' );
			$made += isha_attach( $dir . 'anh-that-' . $i . '-ban-sao.jpg', 'Ảnh thật ' . $i . ' (bản sao)' );
		}
		if ( $made < $n ) {
			$small = imagescale( $im, 800, 533 );
			imagejpeg( $small, $dir . 'anh-that-' . $i . '-nho.jpg', 65 );
			imagedestroy( $small );
			$made += isha_attach( $dir . 'anh-that-' . $i . '-nho.jpg', 'Ảnh thật ' . $i . ' (thu nhỏ)' );
		}
		imagedestroy( $im );
		isha_progress( 'Sinh ảnh thật', $made, $n );
	}
	isha_line( sprintf( '  %d ảnh thật (gồm bản sao y hệt và bản thu nhỏ) trong %.1f giây.', $made, microtime( true ) - $t ) );
}

/**
 * @param string $file  Đường dẫn.
 * @param string $title Tiêu đề.
 * @return int 1 nếu tạo được.
 */
function isha_attach( $file, $title ) {
	$id = wp_insert_attachment(
		array(
			'post_title'     => $title,
			'post_mime_type' => 'image/jpeg',
			'post_status'    => 'inherit',
		),
		$file
	);
	if ( ! $id || is_wp_error( $id ) ) {
		return 0;
	}
	update_post_meta( $id, '_isha_imm_fixture', '1' );
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file ) );
	return 1;
}

/* --- Chạy hàng đợi ------------------------------------------------------------------ */

/**
 * Chạy hàng đợi tới khi hết việc, đo thời gian từng loại việc.
 */
function isha_process() {
	global $wpdb;
	$t     = microtime( true );
	$jobs  = ISHA_IMM_Installer::table( 'jobs' );
	$start = (int) $wpdb->get_var( "SELECT COALESCE(MAX(id),0) FROM {$jobs} WHERE status = 'done'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$loops = 0;
	do {
		$status = ISHA_IMM_Jobs::run( 20 );
		$p      = ISHA_IMM_Indexer::progress();
		isha_progress( 'Hàng đợi nền (chỉ mục ' . number_format( $p['indexed'] ) . '/' . number_format( $p['total'] ) . ')', $loops % 50, 50 );
		++$loops;
	} while ( $status['pending'] > 0 && $loops < 5000 );
	isha_line( sprintf( '  Hàng đợi xong sau %.1f giây (%d lượt chạy 20 giây, lỗi: %d).', microtime( true ) - $t, $loops, $status['failed'] ) );
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT type, created_at, updated_at, status FROM {$jobs} WHERE id > %d ORDER BY id ASC", $start ) ) as $job ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		isha_line( sprintf( '    %-12s %-7s %s → %s', $job->type, $job->status, $job->created_at, $job->updated_at ) );
	}

	if ( get_option( '_isha_imm_fixture_pending_folders' ) ) {
		$folders = (array) get_option( '_isha_imm_fixture_folders', array() );
		$ids     = array_map( 'intval', (array) $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_isha_imm_fixture' AND post_id IN (SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment')" ) );
		$t       = microtime( true );
		if ( $folders ) {
			// 80% file có thư mục, 20% Chưa phân loại.
			$groups = array();
			foreach ( $ids as $id ) {
				if ( mt_rand( 1, 10 ) <= 8 ) {
					$groups[ $folders[ mt_rand( 0, count( $folders ) - 1 ) ] ][] = $id;
				}
			}
			foreach ( $groups as $folder => $list ) {
				foreach ( array_chunk( $list, 1000 ) as $chunk ) {
					ISHA_IMM_Folders::assign( $chunk, (int) $folder );
				}
			}
		}
		delete_option( '_isha_imm_fixture_pending_folders' );
		isha_line( sprintf( '  Chia file vào thư mục: %.1f giây.', microtime( true ) - $t ) );
	}
}

/* --- Đo ------------------------------------------------------------------------- */

/**
 * Đo các truy vấn chính của màn hình (trung bình 5 lần, ms).
 */
function isha_bench() {
	global $wpdb;
	$index   = ISHA_IMM_Installer::table( 'index' );
	$total   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$index}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$folder  = (int) $wpdb->get_var( "SELECT id FROM " . ISHA_IMM_Installer::table( 'folders' ) . ' WHERE parent_id = 0 ORDER BY item_count DESC LIMIT 1' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared
	$tree    = array(
		'op'    => 'and',
		'not'   => false,
		'items' => array(
			array(
				'field' => 'type',
				'cmp'   => 'is',
				'value' => 'image',
			),
			array(
				'op'    => 'or',
				'not'   => false,
				'items' => array(
					array(
						'field' => 'long_edge',
						'cmp'   => 'gte',
						'value' => 1920,
					),
					array(
						'field' => 'size',
						'cmp'   => 'gt',
						'value' => 512000,
					),
				),
			),
			array(
				'field' => 'has_alt',
				'cmp'   => 'is',
				'value' => false,
			),
		),
	);
	$cases = array(
		'Trang đầu (60 file, mới nhất)'          => array( 'items', array() ),
		'Trang thứ 100 (keyset)'                 => array( 'deep', array() ),
		'Lọc Ảnh'                                => array( 'items', array( 'type' => 'image' ) ),
		'Tìm "trị liệu"'                         => array( 'items', array( 'q' => 'trị liệu' ) ),
		'Tìm sai chính tả "tri leiu"'            => array( 'items', array( 'q' => 'tri leiu' ) ),
		'Thư mục lớn nhất + con'                 => array( 'items', array( 'folder' => (string) $folder, 'scope' => 'deep' ) ),
		'Bộ lọc AND/OR (Ảnh, ≥1920 hoặc >500KB, thiếu Alt)' => array( 'items', array( 'filter' => wp_json_encode( $tree ) ) ),
		'Không tìm thấy tham chiếu'              => array( 'items', array( 'usage' => 'unused' ) ),
		'Số đếm loại + tháng (facets)'           => array( 'facets', array() ),
		'Nhóm file trùng'                        => array( 'dupes', array() ),
		'Gợi ý khi gõ "tri"'                     => array( 'suggest', array() ),
	);
	isha_line( '' );
	isha_line( sprintf( 'Đo truy vấn trên %s file (trung bình 5 lần):', number_format( $total ) ) );
	foreach ( $cases as $label => $case ) {
		$times = array();
		$count = '';
		for ( $i = 0; $i < 5; $i++ ) {
			$t = microtime( true );
			switch ( $case[0] ) {
				case 'items':
					$args   = ISHA_IMM_Query::parse_args( $case[1] );
					$result = ISHA_IMM_Query::items( $args );
					$count  = ISHA_IMM_Query::total( $args );
					break;
				case 'deep':
					$args = ISHA_IMM_Query::parse_args( array( 'per_page' => 120 ) );
					for ( $p = 0; $p < 50; $p++ ) {
						$result         = ISHA_IMM_Query::items( $args );
						$args['cursor'] = $result['next_cursor'];
						if ( '' === $args['cursor'] ) {
							break;
						}
					}
					$t     = microtime( true );
					$page  = ISHA_IMM_Query::items( $args );
					$count = count( $page['rows'] );
					break;
				case 'facets':
					ISHA_IMM_Query::facets( ISHA_IMM_Query::parse_args( array() ) );
					break;
				case 'dupes':
					$count = ISHA_IMM_Dupes::counts()['groups'];
					break;
				case 'suggest':
					$count = count( ISHA_IMM_Vocab::suggest( 'tri' ) );
					break;
			}
			$times[] = ( microtime( true ) - $t ) * 1000;
		}
		sort( $times );
		isha_line( sprintf( '  %s %8.1f ms   (%s)', isha_pad( $label, 52 ), array_sum( $times ) / count( $times ), '' === $count ? '-' : number_format( (int) $count ) ) );
	}
	isha_line( sprintf( 'Bộ nhớ đỉnh: %.1f MB.', memory_get_peak_usage( true ) / 1048576 ) );
}

/* --- Dọn ------------------------------------------------------------------------- */

/**
 * Xoá mọi dữ liệu do công cụ sinh ra.
 */
function isha_cleanup() {
	global $wpdb;
	$t   = microtime( true );
	$ids = array_map( 'intval', (array) $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_isha_imm_fixture'" ) );
	foreach ( array_chunk( $ids, 1000 ) as $chunk ) {
		$in = implode( ',', $chunk );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- danh sách số nguyên.
		$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE post_id IN ({$in})" );
		$wpdb->query( "DELETE FROM {$wpdb->posts} WHERE ID IN ({$in})" );
		foreach ( array( 'index', 'files', 'usage' ) as $table ) {
			$wpdb->query( 'DELETE FROM ' . ISHA_IMM_Installer::table( $table ) . " WHERE attachment_id IN ({$in})" );
		}
		$wpdb->query( 'DELETE FROM ' . ISHA_IMM_Installer::table( 'usage' ) . " WHERE object_type = 'post' AND object_id IN ({$in})" );
		$wpdb->query( 'DELETE FROM ' . ISHA_IMM_Installer::table( 'dupes' ) . " WHERE a IN ({$in}) OR b IN ({$in})" );
		// phpcs:enable
	}
	foreach ( array_reverse( (array) get_option( '_isha_imm_fixture_folders', array() ) ) as $folder ) {
		ISHA_IMM_Folders::delete( (int) $folder );
	}
	delete_option( '_isha_imm_fixture_folders' );
	delete_option( '_isha_imm_fixture_pending_folders' );
	$uploads = wp_get_upload_dir();
	$dir     = trailingslashit( $uploads['basedir'] ) . 'isha-imm-fixture/real/';
	foreach ( (array) glob( $dir . '*' ) as $file ) {
		if ( is_file( $file ) ) {
			wp_delete_file( $file );
		}
	}
	ISHA_IMM_Folders::recount();
	ISHA_IMM_Usage::recount_all();
	ISHA_IMM_Jobs::enqueue( 'vocab' );
	ISHA_IMM_Jobs::run( 20 );
	isha_line( sprintf( 'Đã xoá %s bài/attachment thử và %s trong %.1f giây.', number_format( count( $ids ) ), 'thư mục [Thử]', microtime( true ) - $t ) );
}

/* --- In ------------------------------------------------------------------------- */

function isha_line( $text ) {
	fwrite( STDOUT, $text . "\n" );
}

/**
 * Đệm chuỗi UTF-8 theo số ký tự (str_pad đếm byte nên lệch với chữ có dấu).
 *
 * @param string $text  Chuỗi.
 * @param int    $width Độ rộng.
 * @return string
 */
function isha_pad( $text, $width ) {
	return $text . str_repeat( ' ', max( 1, $width - mb_strlen( $text ) ) );
}

function isha_progress( $label, $done, $total ) {
	if ( function_exists( 'posix_isatty' ) && ! posix_isatty( STDOUT ) ) {
		return;
	}
	fwrite( STDOUT, sprintf( "\r  %s: %s/%s   ", $label, number_format( $done ), number_format( $total ) ) );
	if ( $done >= $total ) {
		fwrite( STDOUT, "\r" . str_repeat( ' ', 80 ) . "\r" );
	}
}
