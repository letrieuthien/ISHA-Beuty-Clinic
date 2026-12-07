# PHIÊN 1/2: Xây dựng Hệ thống Motion ISHA (GSAP Official + Impeccable + /web-motion)

## 1. Phân vai Skill trong phiên này
- **`impeccable` (đọc `DESIGN.md`):** Giữ vai trò Art Director — định hướng nhịp điệu sang trọng Quiet Luxury, tuyệt đối không đổi màu sắc/font chữ gốc, loại bỏ hoàn toàn cảm giác fade-up đại trà.
- **GSAP Official Skills (`gsap-core`, `gsap-timeline`, `gsap-scrolltrigger`, `gsap-plugins`, `gsap-performance`):** Viết toàn bộ code chuẩn kỹ thuật, tối ưu 60fps trên điện thoại.
- **`/web-motion`:** Quay thực tế trang localhost trên Windows, xuất contact sheet để tự đánh giá cảm quan và tinh chỉnh.

## 2. Yêu cầu bắt buộc
1. **Thay thế triệt để cơ chế cũ:** Loại bỏ animation `data-art-reveal` / `.is-revealed` (`350ms ease-in-out`, trượt 12px bằng `IntersectionObserver`).
2. **Độ phủ 100% phần tử:** TẤT CẢ phần tử trên giao diện (eyebrow, tiêu đề, đoạn văn, ảnh, card, nút CTA, đường kẻ mảnh, danh sách, số liệu) đều PHẢI có animation khi xuất hiện lần đầu khi user cuộn tới (`once: true`).
3. **Nhịp độ mượt & nhẹ (`>= 800ms`):** Mọi chuyển động xuất hiện có `duration` **tối thiểu `0.8s` (`800ms` – `1300ms`)**, dùng `CustomEase` (đường cong mượt Quiet Luxury tương đương `0.22, 1, 0.36, 1`) hoặc `expo.out` / `power3.out`. Không dùng `bounce`/`elastic`.
4. **Mobile-first (`< 768px`):** Khách hàng chủ yếu dùng điện thoại. Toàn bộ animation PHẢI chạy mượt trên Mobile thông qua `gsap.matchMedia()` — chỉ thu gọn nhẹ biên độ dịch chuyển cho vừa màn hình dọc, **tuyệt đối không tắt animation trên Mobile**.
5. **Tiếng Việt có dấu với `SplitText`:** Mọi lớp mask dòng của `SplitText` (`overflow: hidden`) bắt buộc có đệm an toàn (`padding-block: 0.08em; margin-block: -0.08em`) để không cắt dấu mũ tiếng Việt (`Ẩ`, `Ệ`, `Ỗ`) hoặc nét chân (`g`, `p`, `y`) của `Garamond Premier Pro`.
6. **Không phá hiệu ứng đã có:** Giữ nguyên và không xung đột với Floating Glass Header, Liquid Search, Loading Screen cánh cửa, `.isha-lp-stack` 360°, và Sticky Curtain Stack ở trang Không gian ISHA.

## 3. Quy trình thực hiện
**Bước A — Enqueue & Kiến trúc lõi (không build step):**
- Tải/enqueue bản UMD minified của `gsap.min.js`, `ScrollTrigger.min.js`, `SplitText.min.js`, `CustomEase.min.js` trong `functions.php` (ưu tiên tải về `wp-content/themes/ISHA/assets/vendor/gsap/` hoặc CDN ổn định).
- Xây dựng module tái sử dụng toàn site (`assets/js/isha-motion.js` + `assets/css/isha-motion.css`) dựa trên hệ `data-isha-motion`:
  - `heading`: `SplitText` tách dòng mask reveal (`yPercent: 105 → 0`, `1.0s–1.15s`, `stagger: 0.09`).
  - `eyebrow`: trượt ngang nhẹ + mở rộng nhẹ (`0.85s`).
  - `text`: hiện êm nối nhịp sau tiêu đề (`y: 20 → 0`, `0.9s`).
  - `image`: **Curtain Clip-Path Reveal** (`clip-path: inset(10% 0 0 0) → inset(0%)`) kết hợp ảnh bên trong thu nhẹ `scale: 1.12 → 1` (`1.15s–1.3s`) + parallax nhẹ (`scrub: 1`) ở ảnh trọng điểm.
  - `card`: `ScrollTrigger.batch()` + `stagger: 0.12`, `0.95s` (trigger sớm `start: "top 92%"` trên Mobile để không cuộn trúng khoảng trắng).
  - `line`: đường kẻ `#8E6837` vẽ ngang (`scaleX: 0 → 1`, `1.0s`).
  - `cta`: nổi êm cuối nhịp (`scale: 0.96 → 1`, `0.85s`).
  - Đồng thời viết cơ chế auto-upgrade mọi phần tử còn gắn `data-art-reveal` cũ và tự động gọi `ScrollTrigger.refresh()` sau `document.fonts.ready` + ảnh tải xong.

**Bước B — Áp dụng trọn vẹn lên Trang chủ (7 section) & Header/Footer.**

**Bước C — Quan sát, Chấm điểm & Sửa bằng `/web-motion`:**
- URL localhost của tôi: `[ĐIỀN_URL_HTTP_LOCALHOST_VÀO_ĐÂY]` (ví dụ `http://isha.test/`).
- Xin phép tôi trước khi chạy `/web-motion` (trên Windows/Git Bash) cho **2 kích thước**: Desktop (`1440×900`) và Mobile (`390×844`).
- Đọc Contact Sheet và đánh giá trực diện:
  1. Có phần tử nào bị đứng yên (chưa có animation) hoặc kẹt `opacity: 0` không?
  2. Chữ tiếng Việt dùng `SplitText` có bị cắt dấu hay vỡ dòng không?
  3. Nhịp độ `>= 800ms` khi cuộn bằng ngón tay trên Mobile có đủ mượt và kịp hiện trước khi người dùng cuộn qua không?
  4. Có nhấp nháy FOUC hoặc tràn ngang trên Mobile không?
- Sửa ngay các lỗi phát hiện được (kết hợp tư duy tinh chỉnh của `/impeccable overdrive` nếu nhịp còn đơn điệu) và chạy `/web-motion` lần 2 để xác nhận đạt chuẩn.