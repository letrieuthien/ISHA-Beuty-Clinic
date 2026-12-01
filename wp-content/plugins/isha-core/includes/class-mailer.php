<?php
/**
 * Gửi email của website: cấu hình SMTP (nếu có) và ghi trạng thái gửi vào lịch hẹn, lời nhắn liên hệ.
 *
 * SMTP chỉ bật khi wp-config.php (môi trường production) khai đủ ba hằng số ISHA_SMTP_HOST, ISHA_SMTP_USER, ISHA_SMTP_PASS.
 * Thiếu một trong ba thì plugin không đụng tới cách gửi mặc định của WordPress (máy local, sandbox, fixture).
 * Hằng số tuỳ chọn: ISHA_SMTP_PORT (mặc định 465), ISHA_SMTP_SECURE ('ssl' hoặc 'tls', mặc định theo cổng), ISHA_MAIL_FROM_NAME.
 * Mật khẩu chỉ đặt trong wp-config.php, không lưu vào database.
 *
 * Meta ghi trên bản ghi: _isha_mail_status (sent|failed), _isha_mail_at, _isha_mail_error (chỉ khi lỗi).
 *
 * @package ISHA_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_Core_Mailer {

	/**
	 * Lỗi gần nhất của wp_mail() trong request này ('' nếu không có).
	 *
	 * @var string
	 */
	private static $last_error = '';

	/**
	 * Đăng ký hook.
	 */
	public static function init() {
		add_action( 'phpmailer_init', array( __CLASS__, 'configure_smtp' ) );
		add_filter( 'wp_mail_from', array( __CLASS__, 'from_email' ) );
		add_filter( 'wp_mail_from_name', array( __CLASS__, 'from_name' ) );
		add_action( 'wp_mail_failed', array( __CLASS__, 'capture_error' ) );
	}

	/**
	 * SMTP đã được khai đủ trong wp-config.php chưa.
	 *
	 * @return bool
	 */
	public static function smtp_enabled() {
		return defined( 'ISHA_SMTP_HOST' ) && defined( 'ISHA_SMTP_USER' ) && defined( 'ISHA_SMTP_PASS' )
			&& '' !== (string) ISHA_SMTP_HOST && '' !== (string) ISHA_SMTP_USER && '' !== (string) ISHA_SMTP_PASS;
	}

	/**
	 * Gắn SMTP vào PHPMailer.
	 *
	 * @param PHPMailer\PHPMailer\PHPMailer $phpmailer Đối tượng PHPMailer của wp_mail().
	 */
	public static function configure_smtp( $phpmailer ) {
		if ( ! self::smtp_enabled() ) {
			return;
		}
		$port   = defined( 'ISHA_SMTP_PORT' ) ? absint( ISHA_SMTP_PORT ) : 465;
		$secure = defined( 'ISHA_SMTP_SECURE' ) ? strtolower( (string) ISHA_SMTP_SECURE ) : ( 465 === $port ? 'ssl' : 'tls' );
		if ( ! in_array( $secure, array( 'ssl', 'tls' ), true ) ) {
			$secure = 'ssl';
		}

		$phpmailer->isSMTP();
		$phpmailer->Host       = (string) ISHA_SMTP_HOST;
		$phpmailer->Port       = $port;
		$phpmailer->SMTPSecure = $secure;
		$phpmailer->SMTPAuth   = true;
		$phpmailer->Username   = (string) ISHA_SMTP_USER;
		$phpmailer->Password   = (string) ISHA_SMTP_PASS;
		$phpmailer->Sender     = (string) ISHA_SMTP_USER; // Envelope sender khớp tài khoản gửi, để SPF/DMARC khớp.
		$phpmailer->Timeout    = 15;
	}

	/**
	 * Địa chỉ gửi: chính tài khoản SMTP (khi SMTP bật).
	 *
	 * @param string $email Địa chỉ mặc định của WordPress.
	 * @return string
	 */
	public static function from_email( $email ) {
		return self::smtp_enabled() && is_email( (string) ISHA_SMTP_USER ) ? (string) ISHA_SMTP_USER : $email;
	}

	/**
	 * Tên người gửi (khi SMTP bật và có khai ISHA_MAIL_FROM_NAME).
	 *
	 * @param string $name Tên mặc định của WordPress.
	 * @return string
	 */
	public static function from_name( $name ) {
		return self::smtp_enabled() && defined( 'ISHA_MAIL_FROM_NAME' ) && '' !== (string) ISHA_MAIL_FROM_NAME ? (string) ISHA_MAIL_FROM_NAME : $name;
	}

	/**
	 * Nhớ lỗi gửi mail và ghi vào error_log (không ghi mật khẩu hay nội dung thư).
	 *
	 * @param WP_Error $error Lỗi từ wp_mail().
	 */
	public static function capture_error( $error ) {
		self::$last_error = is_wp_error( $error ) ? $error->get_error_message() : '';
		error_log( '[isha-core] wp_mail failed: ' . self::$last_error ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}

	/**
	 * Xoá lỗi đã nhớ, gọi ngay trước wp_mail().
	 */
	public static function reset_error() {
		self::$last_error = '';
	}

	/**
	 * Ghi kết quả gửi thư lên bản ghi.
	 *
	 * @param int  $post_id ID lịch hẹn hoặc lời nhắn.
	 * @param bool $sent    wp_mail() có trả về true không.
	 */
	public static function record( $post_id, $sent ) {
		$post_id = absint( $post_id );
		if ( ! $post_id ) {
			return;
		}
		update_post_meta( $post_id, '_isha_mail_status', $sent ? 'sent' : 'failed' );
		update_post_meta( $post_id, '_isha_mail_at', current_time( 'mysql' ) );
		if ( $sent ) {
			delete_post_meta( $post_id, '_isha_mail_error' );
		} else {
			update_post_meta( $post_id, '_isha_mail_error', mb_substr( self::$last_error, 0, 200 ) );
		}
	}

	/**
	 * Dòng mô tả trạng thái gửi thư cho meta box ('' nếu chưa có ghi nhận).
	 *
	 * @param int $post_id ID bản ghi.
	 * @return string
	 */
	public static function status_label( $post_id ) {
		$status = (string) get_post_meta( $post_id, '_isha_mail_status', true );
		if ( 'sent' === $status ) {
			return __( 'Đã gửi', 'isha-core' );
		}
		if ( 'failed' !== $status ) {
			return '';
		}
		$error = (string) get_post_meta( $post_id, '_isha_mail_error', true );
		/* translators: %s: nội dung lỗi */
		return '' !== $error ? sprintf( __( 'Gửi lỗi: %s', 'isha-core' ), $error ) : __( 'Gửi lỗi', 'isha-core' );
	}
}
