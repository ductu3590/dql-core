<?php
/**
 * Hai lớp bảo mật nhỏ: header HSTS và khóa danh sách người dùng qua REST.
 *
 * ĐÁNG RA NÊN NẰM Ở .HTACCESS — cùng lý do với class-dql-rest-https.php:
 * .htaccess của production không nằm trong git và trình sửa file bị plugin bảo
 * mật khóa. Đặt ở đây để đi theo WP Pusher và xem lại được trong lịch sử git.
 *
 * HSTS
 *
 * Báo trình duyệt: từ giờ tới một năm, chỉ vào site này bằng HTTPS, kể cả khi
 * người đọc gõ http:// hay bấm một link cũ. Chặn được kiểu tấn công hạ cấp
 * xuống HTTP ngay ở lần gõ địa chỉ đầu tiên sau lần ghé đầu.
 *
 * Cố ý KHÔNG có includeSubDomains và preload: các tên miền con của hosting
 * (cpanel., webmail., ftp.) không do site này quản lý, và preload là đăng ký
 * với trình duyệt rất khó rút lại. Tắt HSTS sau này cũng không xóa được lời
 * hứa đã gửi — trình duyệt nhớ tới hết max-age — nên chỉ bật khi site chạy
 * HTTPS thật (home_url là https và request đang là HTTPS).
 *
 * Trang do LiteSpeed Cache trả về không chạy PHP. Header này vẫn tới được người
 * đọc vì LiteSpeed lưu header cùng trang lúc tạo cache; mà kể cả không, HSTS
 * chỉ cần gặp một lần trên bất kỳ trang HTTPS nào là trình duyệt ghi nhớ.
 *
 * DANH SÁCH NGƯỜI DÙNG
 *
 * /wp-json/wp/v2/users trả cho khách lạ tên, slug và ID của mọi tác giả — slug
 * thường trùng tên đăng nhập, đúng thứ công cụ dò mật khẩu cần. Trang tác giả
 * /author/<slug>/ vẫn công khai như cũ (đó là trang giới thiệu tác giả); chỉ
 * đường REST bị khóa với người chưa đăng nhập. Trình soạn bài, app password và
 * mọi request đã xác thực vẫn dùng bình thường.
 *
 * @package dql-core
 */

defined( 'ABSPATH' ) || exit;

/**
 * HSTS và khóa liệt kê người dùng.
 */
class DQL_Bao_Mat {

	/**
	 * Một năm, tính bằng giây.
	 */
	const HSTS_MAX_AGE = 31536000;

	/**
	 * Gắn hook.
	 */
	public static function init() {
		add_action( 'send_headers', array( __CLASS__, 'gui_hsts' ) );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'khoa_danh_sach_nguoi_dung' ), 10, 3 );
	}

	/**
	 * Gửi header Strict-Transport-Security khi site và request đều là HTTPS.
	 */
	public static function gui_hsts() {
		if ( headers_sent() || ! is_ssl() ) {
			return;
		}

		if ( 'https' !== wp_parse_url( home_url(), PHP_URL_SCHEME ) ) {
			return;
		}

		header( 'Strict-Transport-Security: max-age=' . self::HSTS_MAX_AGE );
	}

	/**
	 * Trả 401 cho khách chưa đăng nhập gọi vào /wp/v2/users.
	 *
	 * @param mixed           $ket_qua Kết quả đã có (null nếu chưa ai xử lý).
	 * @param WP_REST_Server  $server  Máy chủ REST.
	 * @param WP_REST_Request $request Request.
	 * @return mixed
	 */
	public static function khoa_danh_sach_nguoi_dung( $ket_qua, $server, $request ) {
		if ( null !== $ket_qua ) {
			return $ket_qua;
		}

		$duong = untrailingslashit( $request->get_route() );

		if ( '/wp/v2/users' !== $duong && 0 !== strpos( $duong, '/wp/v2/users/' ) ) {
			return $ket_qua;
		}

		if ( is_user_logged_in() ) {
			return $ket_qua;
		}

		return new WP_Error(
			'rest_khong_cho_phep',
			__( 'Cần đăng nhập để xem thông tin người dùng.', 'dql-core' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}
}
