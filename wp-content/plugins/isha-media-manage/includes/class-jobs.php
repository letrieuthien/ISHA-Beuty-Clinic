<?php
/**
 * Hàng đợi việc nền (bảng isha_imm_jobs), hợp với shared hosting: mỗi lần chạy có ngân sách thời gian, làm theo lô,
 * lưu con trỏ sau mỗi lô nên bị ngắt giữa chừng vẫn chạy tiếp được.
 *
 * Ai đẩy hàng đợi:
 * - WP-Cron mỗi 5 phút (hook isha_imm_run_jobs). WP-Cron chỉ chạy khi có truy cập; trên production nên đặt cron thật
 *   của cPanel gọi wp-cron.php (màn hình Kiểm tra môi trường nhắc việc này).
 * - Màn hình ISHA Media gọi POST /jobs/tick vài giây một lần khi còn việc.
 *
 * Mỗi kiểu việc là một callable đăng ký qua bộ lọc `isha_imm_job_handlers`, nhận dòng job và trả
 * array( 'done' => bool, 'cursor' => int, 'payload' => array (tuỳ chọn, lưu lại cho bước sau) ).
 *
 * Ngoài lịch 5 phút còn lịch hằng ngày (isha_imm_daily): đối soát sử dụng, dọn thùng rác quá hạn.
 *
 * @package ISHA_Media_Manage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISHA_IMM_Jobs {

	const CRON_HOOK     = 'isha_imm_run_jobs';
	const DAILY_HOOK    = 'isha_imm_daily';
	const CRON_SCHEDULE = 'isha_imm_5min';
	const LOCK_OPTION   = 'isha_imm_runner_lock';
	const LAST_RUN      = 'isha_imm_last_run';
	const MAX_ATTEMPTS  = 3;

	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval
		add_action( self::CRON_HOOK, array( __CLASS__, 'run_cron' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
	}

	/**
	 * Lịch 5 phút.
	 *
	 * @param array $schedules Lịch có sẵn.
	 * @return array
	 */
	public static function cron_schedules( $schedules ) {
		$schedules[ self::CRON_SCHEDULE ] = array(
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => __( 'Mỗi 5 phút (ISHA Media)', 'isha-media-manage' ),
		);
		return $schedules;
	}

	/**
	 * Đặt lịch cron nếu chưa có.
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, self::CRON_SCHEDULE, self::CRON_HOOK );
		}
		if ( ! wp_next_scheduled( self::DAILY_HOOK ) ) {
			// 3 giờ sáng giờ site: ít người truy cập.
			$next = strtotime( 'tomorrow 03:00', current_time( 'timestamp' ) ) - (int) ( get_option( 'gmt_offset', 0 ) * HOUR_IN_SECONDS ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
			wp_schedule_event( $next, 'daily', self::DAILY_HOOK );
		}
	}

	/**
	 * Bỏ lịch cron.
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		wp_clear_scheduled_hook( self::DAILY_HOOK );
	}

	/**
	 * Cron gọi: chạy tối đa 20 giây (hoặc nửa max_execution_time nếu ngắn hơn).
	 */
	public static function run_cron() {
		self::run( 20 );
	}

	/**
	 * Payload của một job dạng mảng.
	 *
	 * @param object $job Dòng job.
	 * @return array
	 */
	public static function payload( $job ) {
		$data = json_decode( (string) $job->payload, true );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Thêm một việc vào hàng đợi.
	 *
	 * @param string $type    Kiểu việc.
	 * @param array  $payload Dữ liệu kèm theo.
	 * @param bool   $unique  Bỏ qua nếu đã có việc cùng kiểu đang chờ hoặc đang chạy.
	 * @return int ID việc (việc sẵn có nếu $unique).
	 */
	public static function enqueue( $type, array $payload = array(), $unique = true ) {
		global $wpdb;
		$table = ISHA_IMM_Installer::table( 'jobs' );

		if ( $unique ) {
			$existing = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE type = %s AND status IN ('queued','running') ORDER BY id ASC LIMIT 1", $type ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( $existing ) {
				return $existing;
			}
		}

		$now = current_time( 'mysql' );
		$wpdb->insert(
			$table,
			array(
				'type'       => $type,
				'payload'    => wp_json_encode( $payload ),
				'cursor_id'  => 0,
				'status'     => 'queued',
				'created_at' => $now,
				'updated_at' => $now,
			),
			array( '%s', '%s', '%d', '%s', '%s', '%s' )
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Chạy hàng đợi trong một ngân sách thời gian. Chỉ một tiến trình chạy tại một thời điểm (khoá bằng option).
	 *
	 * @param float $budget Số giây tối đa.
	 * @return array Trạng thái sau khi chạy (xem status()).
	 */
	public static function run( $budget = 8.0 ) {
		global $wpdb;

		$max_exec = (int) ini_get( 'max_execution_time' );
		if ( $max_exec > 0 ) {
			$budget = min( (float) $budget, max( 2.0, $max_exec * 0.5 ) );
		}

		if ( ! self::lock() ) {
			return self::status();
		}

		$table    = ISHA_IMM_Installer::table( 'jobs' );
		$started  = microtime( true );
		$handlers = (array) apply_filters( 'isha_imm_job_handlers', array() );

		try {
			while ( ( microtime( true ) - $started ) < $budget ) {
				$job = $wpdb->get_row( "SELECT * FROM {$table} WHERE status IN ('queued','running') ORDER BY id ASC LIMIT 1" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				if ( ! $job ) {
					break;
				}

				if ( ! isset( $handlers[ $job->type ] ) || ! is_callable( $handlers[ $job->type ] ) ) {
					self::finish( $job, 'failed', __( 'Không có bộ xử lý cho kiểu việc này.', 'isha-media-manage' ) );
					continue;
				}

				try {
					$result = call_user_func( $handlers[ $job->type ], $job );
				} catch ( Throwable $e ) {
					$attempts = (int) $job->attempts + 1;
					$wpdb->update(
						$table,
						array(
							'attempts'   => $attempts,
							'status'     => $attempts >= self::MAX_ATTEMPTS ? 'failed' : 'running',
							'message'    => mb_substr( $e->getMessage(), 0, 255 ),
							'updated_at' => current_time( 'mysql' ),
						),
						array( 'id' => (int) $job->id ),
						array( '%d', '%s', '%s', '%s' ),
						array( '%d' )
					);
					break; // Lỗi: dừng lượt này, lượt sau thử lại.
				}

				$done   = ! empty( $result['done'] );
				$cursor = isset( $result['cursor'] ) ? (int) $result['cursor'] : (int) $job->cursor_id;
				$data   = array(
					'status'     => $done ? 'done' : 'running',
					'cursor_id'  => $cursor,
					'updated_at' => current_time( 'mysql' ),
				);
				$format = array( '%s', '%d', '%s' );
				if ( isset( $result['payload'] ) && is_array( $result['payload'] ) ) {
					$data['payload'] = wp_json_encode( $result['payload'] );
					$format[]        = '%s';
				}
				$wpdb->update( $table, $data, array( 'id' => (int) $job->id ), $format, array( '%d' ) );

				// Xả bộ nhớ đệm trong request sau mỗi lô: chạy 20 giây có thể đi qua hàng nghìn file, cache bài/meta
				// tích lại vài chục MB và vượt memory_limit của shared hosting.
				if ( function_exists( 'wp_cache_flush_runtime' ) ) {
					wp_cache_flush_runtime();
				}
			}
		} finally {
			update_option( self::LAST_RUN, time(), false );
			self::unlock();
		}

		self::cleanup();
		return self::status();
	}

	/**
	 * Trạng thái hàng đợi.
	 *
	 * @return array{pending:int,failed:int,last_run:int}
	 */
	public static function status() {
		global $wpdb;
		$table = ISHA_IMM_Installer::table( 'jobs' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$pending = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status IN ('queued','running')" );
		$failed  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status = 'failed'" );
		// phpcs:enable
		return array(
			'pending'  => $pending,
			'failed'   => $failed,
			'last_run' => (int) get_option( self::LAST_RUN, 0 ),
		);
	}

	/**
	 * Kết thúc một việc với trạng thái và lời nhắn.
	 *
	 * @param object $job     Dòng job.
	 * @param string $status  done | failed.
	 * @param string $message Lời nhắn.
	 */
	private static function finish( $job, $status, $message = '' ) {
		global $wpdb;
		$wpdb->update(
			ISHA_IMM_Installer::table( 'jobs' ),
			array(
				'status'     => $status,
				'message'    => mb_substr( $message, 0, 255 ),
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => (int) $job->id ),
			array( '%s', '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Xoá việc đã xong quá 7 ngày.
	 */
	private static function cleanup() {
		global $wpdb;
		$table  = ISHA_IMM_Installer::table( 'jobs' );
		$before = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - 7 * DAY_IN_SECONDS ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE status = 'done' AND updated_at < %s", $before ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Giữ khoá chạy. add_option là nguyên tử (khoá chính option_name) nên hai tiến trình không cùng giữ được.
	 * Khoá quá 2 phút (tiến trình trước chết giữa chừng) thì được chiếm lại.
	 *
	 * @return bool
	 */
	private static function lock() {
		if ( add_option( self::LOCK_OPTION, time(), '', 'no' ) ) {
			return true;
		}
		$since = (int) get_option( self::LOCK_OPTION, 0 );
		if ( $since > 0 && ( time() - $since ) > 2 * MINUTE_IN_SECONDS ) {
			update_option( self::LOCK_OPTION, time(), false );
			return true;
		}
		return false;
	}

	/**
	 * Nhả khoá.
	 */
	private static function unlock() {
		delete_option( self::LOCK_OPTION );
	}
}
