# Danh sách file cần upload lên production

Ghi lại các thay đổi đã làm ở máy dev nhưng CHƯA đưa lên production (isha.vn). Mỗi đợt sửa thêm một mục mới ở cuối; sau khi upload xong thì đánh dấu mục đó "Đã deploy <ngày>". Đường dẫn tính từ thư mục gốc site (cạnh `wp-config.php`).

## Đợt 07/12/2026: gỡ Quy trình, Hiệu quả liệu trình thành 2 cặp ảnh cố định, mỗi cặp một cấu hình riêng (chưa deploy)

| # | File | Thao tác | Ghi chú |
|---|---|---|---|
| 1 | `wp-content/plugins/isha-core/includes/home-schema.php` | Ghi đè | Bỏ thẻ Quy trình; Hiệu quả liệu trình: nhóm `pairs` ×2 (mỗi cặp: tiêu đề, câu dẫn, ảnh trước, ảnh sau, ghi chú) |
| 2 | `wp-content/themes/ISHA/inc/home/registry.php` | Ghi đè | Bỏ section `process` (còn 10 section) |
| 3 | `wp-content/themes/ISHA/inc/home/data.php` | Ghi đè | Bỏ mặc định `process`; dựng cặp ảnh trước/sau cho `results` |
| 4 | `wp-content/themes/ISHA/template-parts/home/results.php` | Ghi đè | 2 cặp ảnh dọc 4:5 hiện cùng lúc (nhãn Trước/Sau), mỗi cặp có tiêu đề, câu dẫn, ghi chú riêng |
| 5 | `wp-content/themes/ISHA/assets/css/home.css` | Ghi đè | Bỏ khối `process`; viết lại CSS `results` (2 cặp, bỏ băng chuyền) |
| 6 | `wp-content/themes/ISHA/assets/js/home.js` | Ghi đè | Bỏ khối `process`, bỏ băng chuyền của `results` (hàm `deck()`) |
| 7 | `wp-content/themes/ISHA/template-parts/home/process.php` | **Xoá** | Template của section đã gỡ |
| 8 | `wp-content/themes/ISHA/functions.php` | Ghi đè (tuỳ chọn) | Chỉ sửa comment "11 section" thành "10 section" |
| 9 | `wp-content/plugins/isha-core/includes/class-home-fields.php` | Ghi đè | Nhóm trong CMS hỗ trợ khoá `columns` (hiện các mục cạnh nhau) |
| 10 | `wp-content/plugins/isha-core/assets/css/admin-home.css` | Ghi đè | CSS admin chia 2 cột cho 2 cặp ảnh của Hiệu quả liệu trình |

Upload cả theme và plugin cùng đợt (schema, template và code admin dùng chung cấu trúc nhóm `pairs` và khoá `columns`); upload lệch thì ô nhập CMS hoặc ảnh trang chủ hiển thị sai tạm thời.

Sau khi upload:
1. Vào wp-admin › Trang chủ › thẻ "Hiệu quả liệu trình", nhập 2 "Cặp ảnh" (mỗi cặp: tiêu đề, câu dẫn, ảnh trước, ảnh sau 4:5, ghi chú). Dữ liệu ảnh ghép cũ không còn được dùng.
2. Dọn meta thừa (`_isha_home_process`, các khoá cũ `gallery`, `gallery_before`, `gallery_after`, `note`, `points` của `_isha_home_results`): chạy `tools/cleanup-home-meta.php` trên máy dev (xem phần đầu file). Bản này chỉ chạy được qua PHP CLI nên KHÔNG upload; trên production chỉ cần khi DB production được nhập từ DB dev chưa dọn.
3. Xoá cache (plugin cache, trình duyệt). Phiên bản CSS/JS theo `filemtime()` nên tự đổi.
4. TranslatePress: dịch nhãn "Trước", "Sau" ở bản EN.

Không thuộc đợt upload (chỉ ở máy dev): `tools/cleanup-home-meta.php`, thư mục `docs/`.

## Đợt 08/12/2026: thiết kế lại Hiệu quả liệu trình (nhánh `design/results-noir-liner`, CHƯA merge, CHƯA deploy)

Chỉ upload khi nhánh được duyệt và merge vào `main`. Cả 4 file đều đã nằm trong danh sách đợt 07/12 ở trên, nên nếu đợt 07/12 chưa lên production thì chỉ upload BẢN MỚI NHẤT của các file này, không upload hai lần.

| File | Thao tác | Ghi chú |
|---|---|---|
| `wp-content/themes/ISHA/inc/home/registry.php` | Ghi đè | Tông `results` đổi sang `noir` |
| `wp-content/themes/ISHA/template-parts/home/results.php` | Ghi đè | Lớp liner trang trí, vạch ngăn, class before/after |
| `wp-content/themes/ISHA/assets/css/home.css` | Ghi đè | Viết lại khối `results` |
| `wp-content/themes/ISHA/assets/js/home.js` | Ghi đè | Khối `results` bật `.is-live` khi trong khung nhìn |

Vòng 2 (cùng đợt): section cao 100vh, khung cặp ảnh vuông (ảnh bên trong 4:5), nhãn Trước/Sau là thẻ có viền vàng nằm trên ảnh, tiêu đề căn giữa, tiêu đề trong khung nền đen, ghi chú chung góc dưới trái (lấy ghi chú cặp đầu tiên có chữ). Cùng 4 file ở trên.
Bổ sung: bỏ "Câu dẫn section" và "Câu dẫn" của từng cặp; tiêu đề section căn giữa. Giá trị lead đã lưu trong DB không còn được đọc (không cần dọn gấp).
Revert: quay về nhánh `main` (hoặc `git revert ed5e2d3`).
