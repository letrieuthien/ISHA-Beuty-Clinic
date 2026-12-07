# PHIÊN 2A: Hoàn thiện 4 khu vực đặc thù của Trang chủ (11 section) & Kiểm định /web-motion

## 1. Thông số thực tế từ Phiên 1 (BẮT BUỘC tuân thủ)
Đọc `DESIGN.md`, `assets/js/isha-reveal.js`, `assets/css/isha-reveal.css` và template Trang chủ trước khi sửa:
- **Hệ thống reveal:** Dùng đúng `isha-reveal.js` và `isha-reveal.css`. **Không** sửa đè `isha-motion.js` (đây là lõi cảnh riêng của trang chủ, chỉ phối hợp nhịp nếu cần ở Hero).
- **Mốc responsive chuẩn của theme:** **`<= 900px`** (Mobile/Tablet) và **`>= 901px`** (Desktop). Mọi media query và `gsap.matchMedia()` bắt buộc dùng `(max-width: 900px)` / `(min-width: 901px)`, không dùng `768px`.
- **Thư viện:** Dùng **GSAP 3.15.1 chính thức** (`gsap`, `ScrollTrigger`, `SplitText`, `CustomEase`) đã cài ở Phiên 1.
- **Cấu trúc Trang chủ:** 11 section (không có section `results`).
- **Quy chuẩn chuyển động:**
  - Phủ 100% phần tử xuất hiện lần đầu (`once: true`), loại bỏ hẳn `data-art-reveal` / `.is-revealed` cũ.
  - Thời lượng mượt, nhẹ **`>= 800ms`** (`0.8s–1.3s`), easing Quiet Luxury (`CustomEase` / `expo.out` / `power3.out`), không `bounce`/`elastic`.
  - Chạy đầy đủ trên Mobile `<= 900px` (chỉ thu gọn biên độ dịch chuyển, không tắt animation).
  - Mọi lớp mask `SplitText` giữ đệm `padding-block: 0.08em; margin-block: -0.08em` để không cắt dấu tiếng Việt của `Garamond Premier Pro`.

## 2. Phân vai Skill
- **GSAP Official Skills** (`gsap-core`, `gsap-timeline`, `gsap-scrolltrigger`, `gsap-plugins`, `gsap-performance`): Lập trình 4 khu vực dưới đây.
- **`impeccable` (theo `DESIGN.md`):** Giữ gu Quiet Luxury thống nhất, không thay đổi màu/font gốc.
- **`/web-motion`:** Quay và chấm điểm trực quan trên Windows localhost (`http://...`).

## 3. Triển khai 4 khu vực Trang chủ cố ý để lại từ Phiên 1
Đọc kỹ code gốc của từng khu vực trước khi sửa để **không phá hiệu ứng/tương tác đang chạy**:

1. **Hero Trang chủ:**
   - Đồng bộ nhịp khởi chạy với `isha-motion.js` và **Loading Screen cánh cửa**: chỉ chạy timeline reveal Hero sau khi cửa preloader mở xong (hoặc chạy ngay nếu có cờ skip `isha_preloader_seen`), tránh hiệu ứng chạy ngầm mất khi cửa chưa mở.
   - Eyebrow, tiêu đề, mô tả và CTA xuất hiện nối nhịp (`>= 800ms`), không gây CLS khung hình đầu.
2. **Không gian ISHA (Sticky Curtain):**
   - Bảo toàn tuyệt đối `position: sticky` (tuyệt đối không đặt `overflow: hidden` trên phần tử cha; dùng `overflow-x: clip` nếu cần).
   - Gắn reveal mượt cho phần tiêu đề dẫn nhập, mô tả và nhịp chuyển vào khung sticky mà không xung đột `ScrollTrigger`.
3. **Quỹ đạo logo ở section Partners:**
   - Giữ nguyên toàn bộ chuyển động quỹ đạo (orbit) hiện có; chỉ thêm reveal xuất hiện ban đầu (`opacity` + `scale` nhẹ `>= 800ms`) lên wrapper ngoài và tiêu đề section để không làm lệch tâm hoặc gián đoạn vòng xoay logo.
4. **Danh sách Tin tức / Sự kiện:**
   - Dùng `ScrollTrigger.batch()` với `stagger: 0.12`, `duration: 0.95s` (ngưỡng sớm `start: "top 92%"` ở mốc `<= 900px` để Mobile không cuộn trúng khoảng trắng), kèm `SplitText` cho tiêu đề và đường kẻ `#8E6837`.

## 4. Kiểm định trực quan bằng `/web-motion`
- URL localhost: `[ĐIỀN_URL_HTTP_LOCALHOST_VÀO_ĐÂY]`
- Xin phép tôi trước khi chạy `/web-motion` trên **2 màn hình**: Desktop (`1440×900`) và Mobile (`390×844`), tập trung kiểm tra 4 khu vực vừa làm.
- Đọc Contact Sheet và kiểm tra: không có phần tử kẹt `opacity: 0`, không cắt dấu tiếng Việt, không lỗi Sticky Curtain/Partners Orbit, nhịp `>= 800ms` mượt trên Mobile.
- Nếu có lỗi, sửa ngay rồi quay kiểm tra lại 1 lần để chốt sạch Trang chủ.