---
name: ISHA Beauty Clinic
description: "Quiet Luxury cho phòng khám da liễu thẩm mỹ ISHA: nền Shadow tối, Antique Gold làm nét, mặt trời là motif chính."
colors:
  shadow: "#141414"
  daylight: "#e7e9e6"
  paper: "#f4f1ea"
  skin: "#d9c5ad"
  skin-soft: "#e6d8c6"
  gold: "#8e6837"
  gold-ink: "#6f5129"
  gold-hover: "#765328"
  gold-text: "#c9a46a"
  metal-light: "#eadcbc"
  glint: "#fcf6ba"
  white: "#ffffff"
typography:
  display:
    fontFamily: "'Garamond Premier Pro', Garamond, 'Times New Roman', serif"
    fontSize: "clamp(3.25rem, 1.2rem + 7.5vw, 8.5rem)"
    fontWeight: 500
    lineHeight: 1.12
  headline:
    fontFamily: "'Garamond Premier Pro', Garamond, 'Times New Roman', serif"
    fontSize: "clamp(2rem, 1.3rem + 2.4vw, 3.25rem)"
    fontWeight: 500
    lineHeight: 1.12
  body:
    fontFamily: "Montserrat, 'Helvetica Neue', Arial, sans-serif"
    fontSize: "1.0625rem"
    fontWeight: 400
    lineHeight: 1.7
  label:
    fontFamily: "'Garamond Premier Pro', Garamond, 'Times New Roman', serif"
    fontSize: "1.0625rem"
    fontWeight: 500
    lineHeight: 1.4
    letterSpacing: "0.08em"
rounded:
  sm: "4px"
spacing:
  gutter: "clamp(20px, 4vw, 48px)"
  container: "1160px"
  container-narrow: "760px"
  section-y: "clamp(96px, 14vh, 200px)"
  header-h: "84px"
  header-h-compact: "64px"
components:
  button-primary:
    backgroundColor: "{colors.gold}"
    textColor: "{colors.white}"
    rounded: "{rounded.sm}"
    padding: "12px 32px"
  button-primary-hover:
    backgroundColor: "{colors.gold-hover}"
    textColor: "{colors.white}"
  button-ghost:
    backgroundColor: "transparent"
    textColor: "{colors.shadow}"
    rounded: "{rounded.sm}"
    padding: "12px 32px"
---

<!-- Lập từ code theme ISHA (wp-content/themes/ISHA) ngày 4/12/2026, chế độ scan. Đã chốt: Creative North Star, Shimmer (phương án A), --isha-gold-text. Còn mở: Daylight/Paper và Garamond, xem mục Overview. -->

# Design System: ISHA Beauty Clinic

## Overview

**Creative North Star: “Bình Minh Lặng” (The Quiet Dawn)**
*Chủ dự án đã chấp nhận (4/12/2026). Tên lấy từ cảnh “Bình minh” (`#lieu-trinh`) và các tông theo giờ (dawn, golden, dusk) đã có trong code.*

ISHA là phòng khám da liễu thẩm mỹ, định vị theo Quiet Luxury: ít màu, nhiều khoảng trống, chữ có trọng lượng. Nền tối Shadow (#141414) và nền sáng Daylight hoặc Paper xen kẽ theo tông của từng section. Vàng Antique Gold chỉ đóng vai nét, viền, đường kẻ và nút chính, không tô nền lớn.

Mặt trời là chủ đề chính của thương hiệu. Section nào đã có mặt trời thì giữ; khi quá nổi thì làm chìm bằng độ mờ hoặc nét, không xoá. Hiệu ứng luôn ở mức tĩnh: nội dung đọc được trọn vẹn khi tắt JS, khi rê chuột không có, hoặc khi người dùng bật giảm chuyển động. Chuyển động chỉ thêm lên trên, trong `html.isha-motion-on` hoặc `prefers-reduced-motion: no-preference`.

Brief của chủ dự án (ngày 4/12/2026) còn ghi “Zen, Á Đông, định vị Bác sĩ, ưu tiên khách xem trên Mobile”. Các cụm này không có trong code; cần chủ dự án xác nhận trước khi dùng làm định hướng.

**Key Characteristics:**
- Nền tối Shadow và nền sáng Paper hoặc Daylight xen kẽ theo 11 tông `data-tone`.
- Antique Gold là nét và nút chính; chữ vàng nhỏ đổi tông theo nền.
- Garamond cho tiêu đề và nhãn, Montserrat cho đoạn văn và nút.
- Mặt trời là motif xuyên suốt, tia SVG gọn (16 tia sau tối ưu 25/11/2026).
- Chuyển động tĩnh mặc định; hover chỉ với chuột thật.

**Lệch so với brief (cần chủ dự án quyết):**
- Shimmer `#FCF6BA`: đã chốt 4/12/2026 theo phương án A. Giữ token `--isha-glint` cho ánh kim chuyển động (vòng nhịp thở nút kéo, hạt bụi Founder). Viền, vạch và gradient tĩnh đã chuyển sang champagne và vàng cổ (`--isha-metal-*`) ở `service-group.css` và `compare.php`. Chú thích cũ trong `home.css` còn nhắc `#fcf6ba` và chưa sửa.
- Daylight `#F4F1EA`: trong code, `#F4F1EA` là `--isha-paper` (nền sáng ấm của tông `paper`). Daylight thật là `#E7E9E6` (`--isha-daylight`, nền trang).
- Garamond Premier Pro chỉ có bản Display (400, 400 nghiêng, 500, 600), nét mảnh ở cỡ nhỏ. Việc chữ nhỏ dùng bản Text đang chờ khách quyết định.

## Colors

Bảng màu gồm bốn màu trong `theme.json` (Daylight, Skin, Antique Gold, Shadow) và các màu dẫn xuất khai ở `main.css:17-96`. Giá trị đã đối chiếu với code ngày 4/12/2026.

### Primary
- **Antique Gold** (#8e6837, `--isha-gold`): nền nút chính, viền, đường kẻ, nét trang trí. Trên nền tối chỉ đạt 3,67:1 nên không dùng cho chữ.
- **Gold Hover** (#765328, `--isha-gold-hover`): nền nút chính và liên kết khi rê chuột.
- **Gold Ink** (#6f5129, `--isha-gold-ink`): chữ vàng nhỏ và liên kết trên nền sáng (5,96:1 trên Daylight, 6,45:1 trên Paper).

### Secondary
- **Skin** (#d9c5ad, `--isha-skin`): nền ấm, thẻ.
- **Skin Soft** (#e6d8c6, `--isha-skin-soft`): nền thẻ lồng nhau, tông `day-warm`.

### Tertiary
- **Champagne Metal** (#eadcbc, `--isha-metal-light`): ánh viền, tia sáng, vệt sáng của kính header. Đây là thứ thay cho vàng foil cũ. Hai nét trang trí còn lại là `--isha-metal` (#b59466) và `--isha-metal-warm` (#a3814f), chỉ dùng cho viền và tia, không dùng cho chữ hay nền lớn.

- **Glint** (#fcf6ba, `--isha-glint`): ánh kim chuyển động, chỉ cho hiệu ứng chạy (vòng nhịp thở nút kéo, hạt bụi Founder). Không dùng cho chữ, viền tĩnh hay nền lớn.

### Neutral
- **Soft Dark** (#141414, `--isha-shadow`): chữ chính trên nền sáng và nền của mọi tông tối. Đổi từ #1c1b19 ngày 20/11/2026.
- **Daylight** (#e7e9e6, `--isha-daylight`): nền trang, chữ trên nền tối.
- **Paper** (#f4f1ea, `--isha-paper`): nền sáng ấm của tông `paper`.
- **White** (#ffffff, `--isha-white`): chữ trên nút Gold (5,02:1), nền thẻ.
- Đường kẻ mảnh `--isha-line` (rgba(28,27,25,.14)) vẫn dùng màu Shadow cũ, chưa đổi.

Tông section: `data-tone` có 11 giá trị (`night`, `noir`, `paper`, `day`, `day-warm`, `afternoon`, `golden`, `late-afternoon`, `evening`, `twilight`, `dusk`). Mỗi tông đặt 4 biến `--tone-bg`, `--tone-fg`, `--tone-accent`, `--tone-ink` trong `home.css`. `evening` hiện không section nào dùng. Trên tông tối (night, twilight, dusk), chữ là Daylight hoặc Golden, không dùng Shadow.

Tông theo giờ (`--isha-dawn`, `--isha-golden`, `--isha-evening`, `--isha-sunset`, `--isha-twilight`, `--isha-dusk`) khai ở `main.css:52-59`. Ba tông `dawn`, `golden`, `dusk` được `color-mix` từ token gốc khi trình duyệt hỗ trợ.

Chữ vàng nhỏ trên nền tối dùng `--isha-gold-text` (#c9a46a), đạt 7,9:1 trên Shadow. Token này khai báo trong `main.css` ngày 4/12/2026. Các chỗ còn viết hex `#c9a46a` trực tiếp (27 chỗ, 7 file) chưa đổi sang token.

### Named Rules
**The Gold Is A Line Rule.** Vàng cổ là nét, viền, đường kẻ và nút chính, không phải nền lớn. Chữ vàng nhỏ trên nền tối dùng `--isha-gold-text`; trên nền sáng dùng Gold Ink.

**The Glint Moves Rule.** Ánh kim `--isha-glint` chỉ dùng cho chuyển động: vòng nhịp thở, hạt bụi, vệt quét. Viền, vạch và gradient tĩnh dùng `--isha-metal-*`.

**The Token Only Rule.** Mọi màu lấy từ `:root` của `main.css` và đồng bộ với `theme.json`. Không viết mã màu mới trong CSS, theme hay template.

## Typography

**Display Font:** Garamond Premier Pro (bản Display; fallback Garamond, “Times New Roman”, serif). Token `--font-body`.
**Body Font:** Montserrat (400, 500, 600; fallback “Helvetica Neue”, Arial, sans-serif). Token `--font-heading`.

**Lưu ý tên biến:** `--font-heading` là Montserrat và `--font-body` là Garamond, ngược với vai trò thực tế. Khai báo mới phải theo vai trò, không theo tên biến.

**Character:** Garamond mang giọng trang trọng và cổ điển cho tiêu đề, nhãn, lead và ghi chú. Montserrat giữ đoạn văn và nút rõ, sạch.

### Hierarchy
- **Display** (Garamond, `--isha-fs-display` clamp(3.25rem, 1.2rem + 7.5vw, 8.5rem)): chữ khổng lồ, dùng cho cảnh hero.
- **Headline** (Garamond 500, `--isha-fs-title` clamp(2rem, 1.3rem + 2.4vw, 3.25rem), line-height 1.12, `text-wrap: balance`): tiêu đề section, lớp `.isha-sec__title`.
- **Lead** (Garamond nghiêng 400, `--isha-fs-sub` clamp(1.125rem, 0.95rem + 0.6vw, 1.5rem), line-height 1.5, độ rộng 22.5em): đoạn dẫn dưới tiêu đề, lớp `.isha-lead`.
- **Title** (Montserrat 600, line-height 1.25): tiêu đề h1–h6 nền tảng ở `main.css:135-144` (h1 clamp(2rem, 4vw, 3rem)). Trong `.isha-home` tiêu đề dùng Garamond, nên mục này chỉ áp dụng ngoài `.isha-home`.
- **Body** (Montserrat 400, `--isha-fs-para` 1.0625rem, line-height 1.7, độ rộng 36em): lớp `.isha-text`.
- **Note** (Garamond nghiêng 400, `--isha-fs-note` 1.0625rem): chú thích, chữ ký.
- **Label** (Garamond 500, 1.0625rem, letter-spacing 0.08em, không viết hoa): lớp `.isha-label`, nhãn và eyebrow.
- **Button** (Montserrat 600, `--isha-fs-label` 0.8125rem, letter-spacing 0.12em, viết hoa): lớp `.isha-btn`.

### Named Rules
**The Serif Speaks, Sans Acts Rule.** Garamond nói: tiêu đề, nhãn, lead, ghi chú. Montserrat làm việc: đoạn văn và nút. Không đảo ngược hai vai trò này.

## Layout

- Khung chính 1160px (`--container`); khung hẹp 760px (`--container-narrow`).
- Lề hai bên của `.isha-home`: `--isha-gutter` clamp(20px, 4vw, 48px). Ở chế độ gọn `(max-width: 900px), (max-height: 560px)`, lề là clamp(20px, 5vw, 32px).
- Khoảng cách section `--isha-section-y` clamp(96px, 14vh, 200px). Khi màn hình thấp hơn 560px, khoảng cách là 64px.
- Hàng vuốt ngang `.isha-row`: mỗi ô 88vw ở chế độ gọn.
- Header 84px (`--header-h`), thu còn 64px (`--header-h-compact`). Khi nổi, bề ngang tối đa 1240px (`--header-w-float`). Từ 901px đến 1280px, menu thu khoảng cách qua các mốc 1280, 1180, 1080 và 975px để 8 mục vừa một dòng.
- Chiều cao khung nhìn dùng `--isha-vh` (100svh khi trình duyệt hỗ trợ).
- Vùng chạm tối thiểu 44–48px.
- Mốc theo chuẩn theme: chế độ gọn `(max-width: 900px), (max-height: 560px)`; desktop `(min-width: 901px) and (min-height: 561px)`. Chuột thật `(hover: hover) and (pointer: fine)`. Không dùng mốc 768px hay 1024px.

## Elevation & Depth

Hệ thống chủ yếu phẳng, dựa vào lớp nền theo tông và viền vàng mảnh; bóng đổ rất hiếm. Có một bóng thẻ chung là `--shadow-card`, còn dùng màu Shadow cũ (rgba(28,27,25)). Chiều sâu chính đến từ kính: header nổi và menu mở ra đều có nền Shadow trong suốt, kèm làm mờ nền phía sau.

### Shadow Vocabulary
- **Card** (`box-shadow: 0 1px 2px rgba(28, 27, 25, 0.06), 0 8px 24px rgba(28, 27, 25, 0.06)`): thẻ nổi nhẹ trên nền sáng.
- **Glass header** (nền `color-mix(in srgb, #141414 74%, transparent)`, `backdrop-filter: blur(22px) saturate(160%)`): header khi đã cuộn. Không có blur thì nền đặc hơn, 92%.

### Named Rules
**The Glass Only When Needed Rule.** Blur chỉ bật khi cần: header khi đã cuộn, menu khi đang mở. Đầu trang dùng gradient, không blur. Không chồng blur lên khung đã nằm trên nền mờ.

## Shapes

- Bo góc chuẩn 4px (`--radius`) cho nút, ô nhập và ảnh thẻ. Hình thức mặc định là vuông vắn, không bo tròn mềm.
- Bo lớn có chủ đích: header nổi 18px ở desktop, dropdown 14px, mục trong dropdown 10px, khung popup tìm kiếm 20px. Thẻ hero dịch vụ dạng pill; nút kéo so sánh tròn 44px.
- Viền 1px là ngôn ngữ chính: viền Antique Gold cho nút ghost, viền vàng 1px cố định quanh ảnh thẻ bài viết liên quan.
- Mặt trời là hình học tia SVG mảnh, 16 tia.

## Components

Nút và liên kết là chỗ duy nhất có màu nền đặc. Các thành phần khác dựa vào nét và tông.

### Buttons
- **Shape:** bo 4px (`--radius`), cao tối thiểu 48px, padding 12px 32px.
- **Primary** (`.isha-btn--primary`): nền Antique Gold phẳng (#8e6837), chữ trắng (#fff, 5,02:1). Không dùng gradient kim loại (đã bỏ 20/11/2026).
- **Hover / Focus:** nền chuyển sang Gold Hover trong 400ms (`--isha-dur-btn`, `--isha-ease-btn`), chỉ trong `(hover: hover) and (pointer: fine)`. Nhấn `scale(0.98)` trong 120ms. Nút đặt lịch có vệt sáng `.isha-sheen` khi rê chuột. Vòng focus 2px, cách 3px; trên nền tối dùng `--isha-golden`.
- **Ghost** (`.isha-btn--ghost`): nền trong suốt, viền 1px theo `--tone-accent`, chữ theo `--tone-ink`. Trên nền tối chữ đổi sang `--tone-fg`.
- Theme không có class `primary-btn`. Dùng `.isha-btn--primary` trong `.isha-home`, hoặc `.btn--primary` của nền tảng.

### Labels & Titles
- **Label** (`.isha-label`): Garamond 500, không viết hoa, màu `--tone-ink`.
- **Section title** (`.isha-sec__title`): Garamond 500, màu `--tone-fg`.

### Article cards (Bài viết liên quan)
- Ảnh tỉ lệ 16:10 với viền vàng 1px cố định. Khi rê chuột, ảnh phóng nhẹ (1,03).
- Tiêu đề không gạch chân khi rê chuột.
- Dòng “Đọc bài” có đường kẻ vàng dưới. Khi rê chuột, một vạch vàng Antique Gold chạy ngang đè lên đường kẻ, mũi tên trượt sang phải.
- Chuyên mục và ngày ngăn cách bằng chấm tròn 4px (`--tone-accent`). Dấu thoi chỉ còn ở dòng thông tin đầu bài.

### Navigation
- **Desktop (từ 901px):** menu ngang trong header nổi. Đầu trang trong suốt, khi cuộn chuyển sang kính. Dropdown con nền Shadow 88%, blur 24px.
- **Chế độ gọn:** nút menu mở tấm kính. Điện thoại mở gần hết bề ngang; máy tính bảng tối đa 560px, dựa mép phải.
- **Dock liên hệ** (`aside.isha-dock`): ẩn trên desktop chuột thật, chỉ hiện ở chế độ gọn.
- **Thanh tiến trình đọc:** chỉ hiện ở chế độ gọn, trang tin tức.

### Sun motif (signature)
- Mặt trời nằm trong lớp bầu trời (`.isha-sky`, `home.css`) với 16 tia SVG. Không bỏ mặt trời ở section nào đã có.

### Chưa mô tả
- Ô nhập và form đặt lịch (`booking.css`), chưa rà soát trong lượt này.

## Do's and Don'ts

### Do:
- **Do** dùng token có sẵn trong `:root` của `main.css` và `theme.json`. Mọi màu mới phải được duyệt và kiểm tương phản trước.
- **Do** dùng `.isha-btn--primary` cho hành động chính và `.isha-btn--ghost` cho hành động phụ. Không tạo class nút mới.
- **Do** đặt mọi hover trong `@media (hover: hover) and (pointer: fine)`.
- **Do** lấy mốc 900/901px và 560/561px cho bố cục. Bỏ qua mốc 768px và 1024px trong brief.
- **Do** dùng Gold Ink (#6f5129) cho chữ vàng nhỏ trên nền sáng, và `--isha-gold-text` (#c9a46a) trên nền tối.
- **Do** đặt chuyển động trong `html.isha-motion-on` hoặc `prefers-reduced-motion: no-preference`. Dùng `--isha-ease-cine` cho chuyển động và `--isha-ease-btn` cho đổi màu nút.
- **Do** giữ mặt trời ở các section đã có. Khi quá nổi, làm chìm bằng độ mờ hoặc nét.

### Don't:
- **Don't** dùng `#8e6837` cho chữ nhỏ: 3,67:1 trên Shadow.
- **Don't** tự tạo mã màu trong CSS. Dùng `--isha-gold-text` thay cho hex `#c9a46a`. Không dùng `#fcf6ba` cho viền hay vạch tĩnh; chỉ dùng `--isha-glint` cho chuyển động.
- **Don't** đặt `backdrop-filter` hoặc hộp nền sau chữ đè lên ảnh.
- **Don't** dùng Garamond cho đoạn văn dài hoặc chữ nhỏ dưới khoảng 17px, vì chỉ có bản Display.
- **Don't** viết hoa chữ Garamond. Chữ hoa chỉ dùng cho nút Montserrat.
- **Don't** đặt cam kết y khoa cố định trong template, ví dụ “kiểm duyệt bởi bác sĩ”. Dùng dữ kiện thật của bài: tác giả, chủ đề, ngày.
- **Don't** để nội dung phụ thuộc hiệu ứng. Nội dung phải đọc được khi tắt JS hoặc khi giảm chuyển động.
