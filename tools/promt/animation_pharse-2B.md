# PHIÊN 2B: Phủ 100% isha-reveal sang toàn bộ Trang con & QA Audit kép

## 1. Bối cảnh & Kiểm tra Enqueue toàn site
Đọc `DESIGN.md`, `functions.php`, `assets/js/isha-reveal.js` và `assets/css/isha-reveal.css`:
- Kiểm tra `functions.php` để đảm bảo bộ **GSAP 3.15.1 chính thức** (`gsap`, `ScrollTrigger`, `SplitText`, `CustomEase`) cùng `isha-reveal.js` / `isha-reveal.css` được enqueue đầy đủ trên **mọi trang con** (không chỉ riêng Trang chủ).
- Giữ nguyên chuẩn mốc responsive **`<= 900px` / `>= 901px`**, thời lượng **`>= 800ms`**, chạy đầy đủ trên Mobile, giữ đệm `SplitText` cho dấu tiếng Việt.

## 2. Bước 1 — Gắn `isha-reveal` cho toàn bộ các Trang con
Quét tất cả template trang con trong `wp-content/themes/ISHA/`, thay thế triệt để `data-art-reveal` / `.is-revealed` cũ và phủ 100% phần tử hiển thị lần đầu (`once: true`) cho:
- **Giới thiệu**
- **Dịch vụ** (danh sách nhóm, danh sách dịch vụ, chi tiết dịch vụ) — **Lưu ý:** Gọi `ScrollTrigger.refresh()` mỗi khi người dùng đóng/mở Adaptive Accordion `h2` trên Mobile `<= 900px` để không bị lệch vị trí trigger các khối bên dưới.
- **Không gian ISHA** (danh sách & chi tiết) — **Lưu ý:** Giữ nguyên Sticky Curtain Stack + Parallax toàn màn hình ở mục ảnh không gian, chỉ đồng bộ reveal cho phần dẫn nhập và nội dung xung quanh.
- **Tin tức** (danh sách & chi tiết — tương thích cả bài Classic Editor lẫn bài có Elementor).
- **Sự kiện** (danh sách & chi tiết).
- **Chính sách khách hàng** (danh sách & chi tiết) — **Lưu ý:** Giữ nguyên animation xoay xòe bài 360° của `.isha-lp-stack`, không gắn reveal đè `transform` lên cụm thẻ này.
- **Liên hệ**

Đảm bảo `isha-reveal.js` có cơ chế debounce `ScrollTrigger.refresh()` sau `document.fonts.ready` và khi ảnh lazy-load tải xong.

## 3. Bước 2 — QA Audit kép (`web-design-guidelines` + `/impeccable polish`)
1. Kích hoạt **`web-design-guidelines`** rà soát toàn bộ file PHP/CSS/JS đã chỉnh sửa (kể cả từ Phiên 2A) và báo cáo ngắn gọn theo định dạng `file:line`:
   - Kiểm tra `@media (prefers-reduced-motion: reduce)` hiển thị đầy đủ 100% nội dung (không có phần tử nào kẹt `opacity: 0`).
   - Kiểm tra CLS khi `SplitText` tách dòng và khi ảnh lazy-load.
   - Kiểm tra chuẩn breakpoint `900px` / `901px`, vùng chạm Mobile `>= 44px`, không tràn ngang (`overflow-x: clip`), tương phản chữ.
2. Chạy **`/impeccable polish`** để tinh chỉnh các điểm lệch nhịp hoặc chi tiết thô còn sót (tuyệt đối không đổi bảng màu/font trong `DESIGN.md`).

## 4. Bước 3 — Xác nhận trực quan cuối bằng `/web-motion`
- Xin phép tôi trước khi chạy `/web-motion` trên **1 trang con trọng điểm** (URL: `[ĐIỀN_URL_TRANG_CHI_TIET_DICH_VU_HOAC_GIOI_THIEU]`) ở màn hình **Mobile (`390×844`)** để xác nhận tốc độ, độ mượt `>= 800ms`, không cắt dấu tiếng Việt và không kẹt phần tử ẩn.
- Sửa ngay nếu phát hiện lỗi và báo cáo tổng kết ngắn gọn các file đã cập nhật.