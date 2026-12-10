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

## Đợt 09/12/2026: plugin ISHA Media Manage, giai đoạn 1 (NGHIÊN CỨU RIÊNG, CHƯA deploy, chưa đưa vào báo giá)

Chỉ upload khi đã quyết định đưa plugin vào site khách. Plugin mới, độc lập với isha-core (dùng token màu của `isha-admin.css` nên cần isha-core bật để có giao diện đúng tông).

| # | File | Thao tác | Ghi chú |
|---|---|---|---|
| 1 | `wp-content/plugins/isha-media-manage/isha-media-manage.php` | Thêm mới | Khởi tạo plugin |
| 2 | `wp-content/plugins/isha-media-manage/uninstall.php` | Thêm mới | Gỡ plugin: giữ bảng trừ khi option `isha_imm_delete_data` = 1 |
| 3 | `wp-content/plugins/isha-media-manage/includes/class-installer.php` | Thêm mới | Bảng `isha_imm_index`, `isha_imm_files`, `isha_imm_jobs` (dbDelta, tự tạo khi upload bản mới) |
| 4 | `wp-content/plugins/isha-media-manage/includes/class-indexer.php` | Thêm mới | Chỉ mục media, trạng thái Alt (trống / tên file / đã viết) |
| 5 | `wp-content/plugins/isha-media-manage/includes/class-jobs.php` | Thêm mới | Hàng đợi nền, WP-Cron 5 phút |
| 6 | `wp-content/plugins/isha-media-manage/includes/class-query.php` | Thêm mới | Lọc, tìm không dấu, sắp xếp, phân trang keyset |
| 7 | `wp-content/plugins/isha-media-manage/includes/class-rest.php` | Thêm mới | REST `isha-imm/v1` |
| 8 | `wp-content/plugins/isha-media-manage/includes/class-admin.php` | Thêm mới | Màn hình ISHA Media, thay Media › Thư viện |
| 9 | `wp-content/plugins/isha-media-manage/includes/class-env-check.php` | Thêm mới | Media › Kiểm tra môi trường |
| 10 | `wp-content/plugins/isha-media-manage/admin/css/media-manage.css` | Thêm mới | |
| 11 | `wp-content/plugins/isha-media-manage/admin/js/app.js` | Thêm mới | ES module, nạp module con kèm `?ver=` |
| 12 | `wp-content/plugins/isha-media-manage/admin/js/modules/` (api, grid, inspector, sidebar, upload, util `.js`) | Thêm mới | 6 file |
| 13 | `wp-content/plugins/isha-media-manage/languages/README.txt` | Thêm mới | |

Sau khi upload:
1. wp-admin › Plugins: kích hoạt "ISHA Media Manage" (cần WordPress 6.5+, PHP 7.4+).
2. Media › Kiểm tra môi trường: xem các mục "Lưu ý"/"Thiếu". Nên tạo Cron Job trong cPanel gọi `wp-cron.php` mỗi 5 phút.
3. Mở Media › ISHA Media: lần đầu tự lập chỉ mục toàn bộ thư viện (thanh tiến độ trên lưới).
4. Muốn quay về thư viện mặc định: tắt plugin, hoặc dùng Media › Giao diện cũ.

### Bổ sung 09/12/2026: ISHA Media Manage giai đoạn 2 (cùng đợt nghiên cứu ở trên, CHƯA deploy)

Plugin lên 0.2.0, cấu trúc DB v2 (tự thêm 3 bảng `isha_imm_folders`, `isha_imm_collections`, `isha_imm_collection_items` khi upload, không cần kích hoạt lại). Upload nguyên thư mục `wp-content/plugins/isha-media-manage/`.

| # | File | Thao tác | Ghi chú |
|---|---|---|---|
| 1 | `wp-content/plugins/isha-media-manage/includes/class-folders.php` | Thêm mới | Cây thư mục ảo không giới hạn cấp |
| 2 | `wp-content/plugins/isha-media-manage/includes/class-collections.php` | Thêm mới | Bộ sưu tập |
| 3 | `wp-content/plugins/isha-media-manage/includes/class-upload.php` | Thêm mới | Chuẩn hoá tên file lúc upload, cho phép SVG đã làm sạch, upload vào thư mục |
| 4 | `wp-content/plugins/isha-media-manage/includes/vendor/svg-sanitizer/` (12 file PHP + `LICENSE`) | Thêm mới | Thư viện enshrined/svg-sanitize 1.1.1, GPL-2.0 |
| 5 | `wp-content/plugins/isha-media-manage/admin/js/modules/dialogs.js`, `gallery.js` | Thêm mới | Hộp thoại, menu; trình chiếu |
| 6 | `wp-content/plugins/isha-media-manage/isha-media-manage.php` | Ghi đè | 0.2.0, nạp module mới |
| 7 | `wp-content/plugins/isha-media-manage/uninstall.php` | Ghi đè | Thêm 3 bảng mới |
| 8 | `wp-content/plugins/isha-media-manage/includes/` `class-installer.php`, `class-indexer.php`, `class-query.php`, `class-rest.php`, `class-admin.php`, `class-env-check.php` | Ghi đè | DB v2; lọc theo thư mục/phạm vi/bộ sưu tập; REST thư mục, bộ sưu tập; chuỗi giao diện; kiểm tra DOM/libxml |
| 9 | `wp-content/plugins/isha-media-manage/admin/js/app.js`, `admin/js/modules/` `api.js`, `grid.js`, `inspector.js`, `sidebar.js`, `upload.js`, `util.js` | Ghi đè | Chọn nhiều, kéo thả, cây thư mục, bộ sưu tập |
| 10 | `wp-content/plugins/isha-media-manage/admin/css/media-manage.css` | Ghi đè | |

Lưu ý sau khi upload: từ đây mọi file upload mới được đổi tên về chữ thường không dấu (tắt bằng bộ lọc `isha_imm_normalize_filenames`), và SVG được phép upload (tắt bằng `isha_imm_allow_svg`).

### Bổ sung 09/12/2026: ISHA Media Manage giai đoạn 3 (cùng đợt nghiên cứu, CHƯA deploy)

Plugin lên 0.3.0, cấu trúc DB v3 (tự thêm bảng `isha_imm_usage`, cột `usage_count`, `trashed_at`, `keep_flag` của chỉ mục, cột `keep` của thư mục khi upload; sau đó tự lập chỉ mục lại và quét sử dụng lần đầu). Upload nguyên thư mục `wp-content/plugins/isha-media-manage/`.

| # | File | Thao tác | Ghi chú |
|---|---|---|---|
| 1 | `wp-content/plugins/isha-media-manage/includes/class-usage.php` | Thêm mới | Quét nơi sử dụng (6 nguồn), quét tăng dần, đối soát hằng đêm, nhóm Theo nội dung |
| 2 | `wp-content/plugins/isha-media-manage/includes/class-trash.php` | Thêm mới | Thùng rác ISHA 30 ngày, Giữ lại (file, thư mục) |
| 3 | `wp-content/plugins/isha-media-manage/isha-media-manage.php`, `uninstall.php` | Ghi đè | 0.3.0; gỡ plugin dọn thêm bảng `usage`, lịch `isha_imm_daily` |
| 4 | `wp-content/plugins/isha-media-manage/includes/` `class-installer.php`, `class-indexer.php`, `class-jobs.php`, `class-folders.php`, `class-collections.php`, `class-query.php`, `class-rest.php`, `class-admin.php`, `class-env-check.php` | Ghi đè | DB v3, lịch hằng ngày, số đếm không tính file ở thùng rác, bộ lọc used_in/unused/trash, REST mới |
| 5 | `wp-content/plugins/isha-media-manage/admin/js/app.js`, `admin/js/modules/` `api.js`, `sidebar.js`, `inspector.js` | Ghi đè | Theo nội dung, Dọn dẹp, Đang dùng ở |
| 6 | `wp-content/plugins/isha-media-manage/admin/css/media-manage.css` | Ghi đè | |

Sau khi upload: mở Media › ISHA Media và để màn hình mở tới khi hết thanh "Đang quét…" (hoặc chờ cron). Mục "Không tìm thấy tham chiếu" chỉ đáng tin sau lần quét đầu tiên.

### Bổ sung 09/12/2026: ISHA Media Manage bỏ tính năng "Bộ sưu tập" (cùng đợt nghiên cứu, CHƯA deploy)

Bộ sưu tập trùng chức năng với Thư mục nên bỏ hẳn. Plugin lên 0.3.1, cấu trúc DB v4: khi upload bản mới, plugin tự xoá 2 bảng `isha_imm_collections` và `isha_imm_collection_items` (dữ liệu bộ sưu tập mất, file media và thư mục giữ nguyên). Upload nguyên thư mục `wp-content/plugins/isha-media-manage/`.

| # | File | Thao tác | Ghi chú |
|---|---|---|---|
| 1 | `wp-content/plugins/isha-media-manage/includes/class-collections.php` | **Xoá trên hosting** | Không còn dùng; nếu để lại cũng không được nạp |
| 2 | `wp-content/plugins/isha-media-manage/isha-media-manage.php`, `uninstall.php` | Ghi đè | 0.3.1, bỏ nạp module bộ sưu tập |
| 3 | `wp-content/plugins/isha-media-manage/includes/` `class-installer.php`, `class-trash.php`, `class-query.php`, `class-rest.php`, `class-admin.php` | Ghi đè | DB v4 (xoá 2 bảng), bỏ bộ lọc `collection`, bỏ REST `/collections*`, bỏ chuỗi giao diện |
| 4 | `wp-content/plugins/isha-media-manage/admin/js/app.js`, `admin/js/modules/` `api.js`, `sidebar.js`, `inspector.js`, `dialogs.js`, `grid.js`, `gallery.js` | Ghi đè | Bỏ mục Bộ sưu tập ở cột trái, nút thêm/bỏ khỏi bộ sưu tập, chip ở inspector |
| 5 | `wp-content/plugins/isha-media-manage/admin/css/media-manage.css` | Ghi đè | Bỏ style chip |

### Bổ sung 09/12/2026: ISHA Media Manage giai đoạn 4 (cùng đợt nghiên cứu, CHƯA deploy)

Plugin lên 0.4.0, cấu trúc DB v5: khi upload bản mới, plugin tự thêm cột `alt_en`, `alpha`, `colors` vào `isha_imm_index`, tạo 2 bảng `isha_imm_filters` (bộ lọc đã lưu) và `isha_imm_terms` (từ vựng tìm kiếm), rồi tự lập chỉ mục lại toàn bộ (đọc độ trong suốt, màu bằng GD) và dựng từ vựng. Upload nguyên thư mục `wp-content/plugins/isha-media-manage/`.

| # | File | Thao tác | Ghi chú |
|---|---|---|---|
| 1 | `wp-content/plugins/isha-media-manage/includes/` `class-image-probe.php`, `class-translate.php`, `class-vocab.php`, `class-filter-tree.php`, `class-saved-filters.php` | Thêm mới | Độ trong suốt + màu; Alt bản EN (từ điển TranslatePress); từ vựng + chịu lỗi gõ; cây bộ lọc → SQL; bộ lọc đã lưu, ghim, lịch sử |
| 2 | `wp-content/plugins/isha-media-manage/admin/js/modules/filters.js`, `suggest.js` | Thêm mới | Panel bộ lọc + query builder; gợi ý và lịch sử tìm kiếm |
| 3 | `wp-content/plugins/isha-media-manage/isha-media-manage.php`, `uninstall.php` | Ghi đè | 0.4.0; gỡ plugin dọn thêm 2 bảng, option và user meta mới |
| 4 | `wp-content/plugins/isha-media-manage/includes/` `class-installer.php`, `class-indexer.php`, `class-query.php`, `class-rest.php`, `class-admin.php`, `class-env-check.php` | Ghi đè | DB v5, INDEX_VERSION 2, tham số `filter`/`exact`, REST bộ lọc + tìm kiếm, cài đặt ngưỡng độ phân giải |
| 5 | `wp-content/plugins/isha-media-manage/admin/js/app.js`, `admin/js/modules/` `api.js`, `sidebar.js`, `util.js` | Ghi đè | Nút Bộ lọc, chip đang áp dụng, mục Bộ lọc đã lưu ở cột trái |
| 6 | `wp-content/plugins/isha-media-manage/admin/css/media-manage.css` | Ghi đè | Mục 17 |

Sau khi upload: mở Media › ISHA Media và để màn hình mở tới khi hết thanh "Đang lập chỉ mục…". Bộ lọc "Alt bản EN" chỉ hiện khi có bảng từ điển TranslatePress sang tiếng Anh, làm mới mỗi đêm (hoặc bấm "Làm mới ngay" cạnh chip bộ lọc).

### Bổ sung 09/12/2026: ISHA Media Manage giai đoạn 5 (cùng đợt nghiên cứu, CHƯA deploy)

Plugin lên 0.5.0, cấu trúc DB v6: khi upload bản mới, plugin tự tạo 2 bảng `isha_imm_versions` (bản cũ khi thay file) và `isha_imm_lang` (cặp ảnh VI/EN). Upload nguyên thư mục `wp-content/plugins/isha-media-manage/`. Plugin sẽ tự tạo 2 thư mục trong uploads khi dùng: `isha-imm-backups/` (bản cũ, giữ 30 ngày) và `isha-imm-exports/` (ZIP tạm, xoá sau 1 giờ), cả hai có `.htaccess` chặn truy cập; không cần upload hai thư mục này.

| # | File | Thao tác | Ghi chú |
|---|---|---|---|
| 1 | `wp-content/plugins/isha-media-manage/includes/` `class-settings.php`, `class-replace.php`, `class-rename.php`, `class-export.php`, `class-lang.php` | Thêm mới | Cài đặt chung; thay file giữ URL + khôi phục; đổi tiêu đề theo mẫu; xuất ZIP; ảnh theo ngôn ngữ |
| 2 | `wp-content/plugins/isha-media-manage/isha-media-manage.php`, `uninstall.php` | Ghi đè | 0.5.0; gỡ plugin (khi chọn xoá dữ liệu) dọn thêm 2 bảng và 2 thư mục trong uploads |
| 3 | `wp-content/plugins/isha-media-manage/includes/` `class-installer.php`, `class-filter-tree.php`, `class-env-check.php`, `class-usage.php`, `class-rest.php`, `class-admin.php` | Ghi đè | DB v6, bộ lọc "Ảnh bản EN" + bộ có sẵn "Thiếu ảnh EN", mục Cài đặt (công tắc ảnh theo ngôn ngữ, giới hạn ZIP), REST mới |
| 4 | `wp-content/plugins/isha-media-manage/admin/js/app.js`, `admin/js/modules/` `api.js`, `inspector.js` | Ghi đè | Đổi tiêu đề (F2, hàng loạt), Xuất ZIP, Thay file, ô ảnh VI/EN |
| 5 | `wp-content/plugins/isha-media-manage/admin/css/media-manage.css` | Ghi đè | Mục 18 |

Sau khi upload: công tắc "Ảnh riêng cho từng ngôn ngữ" mặc định TẮT, bật ở Media › Kiểm tra môi trường › Cài đặt nếu cần. Sau khi thay file trên production, xoá cache của plugin cache/CDN (nếu có).

### Bổ sung 09/12/2026: ISHA Media Manage giai đoạn 6 (cùng đợt nghiên cứu, CHƯA deploy)

Plugin lên 0.6.0, cấu trúc DB v7: khi upload bản mới, plugin tự thêm cột băm (`sha256`, `sha256_orig`, `phash`, `b0`–`b7`, `hash_sig`) vào `isha_imm_index`, tạo 3 bảng `isha_imm_dupes`, `isha_imm_dupe_ignore`, `isha_imm_merges`, rồi lập chỉ mục lại toàn bộ (băm từng file, tự tìm cặp trùng). Upload nguyên thư mục `wp-content/plugins/isha-media-manage/`.

| # | File | Thao tác | Ghi chú |
|---|---|---|---|
| 1 | `wp-content/plugins/isha-media-manage/includes/` `class-dupes.php`, `class-merge.php`, `class-media-modal.php` | Thêm mới | Tìm trùng (SHA-256 + pHash), gộp có hoàn tác, thư mục + tìm kiếm trong hộp chọn media |
| 2 | `wp-content/plugins/isha-media-manage/admin/js/modules/dupes.js`, `admin/js/classic/media-modal.js` | Thêm mới | Màn hình File trùng lặp + so sánh; ô chọn thư mục trong hộp chọn media (script cổ điển) |
| 3 | `wp-content/plugins/isha-media-manage/isha-media-manage.php`, `uninstall.php` | Ghi đè | 0.6.0; gỡ plugin dọn thêm 3 bảng |
| 4 | `wp-content/plugins/isha-media-manage/includes/` `class-installer.php`, `class-indexer.php`, `class-image-probe.php`, `class-settings.php`, `class-env-check.php`, `class-filter-tree.php`, `class-usage.php`, `class-rest.php`, `class-admin.php` | Ghi đè | DB v7, INDEX_VERSION 3, bộ lọc "Trùng lặp", công tắc hộp chọn media, REST trùng lặp |
| 5 | `wp-content/plugins/isha-media-manage/admin/js/app.js`, `admin/js/modules/` `api.js`, `sidebar.js`, `upload.js` | Ghi đè | Mục File trùng lặp ở cột trái, kiểm tra trùng trước khi upload |
| 6 | `wp-content/plugins/isha-media-manage/admin/css/media-manage.css` | Ghi đè | Mục 19 |

Sau khi upload: mở ISHA Media và để màn hình mở tới khi hết thanh "Đang lập chỉ mục…" (lần này băm lại mọi file nên lâu hơn các lần trước). Kiểm tra trùng lúc upload dùng Web Crypto nên chỉ chạy trên https (hoặc localhost).

### Bổ sung 09/12/2026: ISHA Media Manage giai đoạn 7 (cùng đợt nghiên cứu, CHƯA deploy)

Không đổi cấu trúc DB (vẫn v7). Sửa việc nền để không phình bộ nhớ khi một lượt cron đi qua hàng nghìn file.

| # | File | Thao tác | Ghi chú |
|---|---|---|---|
| 1 | `wp-content/plugins/isha-media-manage/includes/class-jobs.php` | Ghi đè | Xả bộ nhớ đệm sau mỗi lô (wp_cache_flush_runtime) |
| 2 | `tools/isha-imm-loadtest.php` | **KHÔNG upload** | Công cụ thử tải chạy bằng dòng lệnh trên máy dev, chỉ dùng với `isha_fixture` / `isha_sandbox` |

Hướng dẫn sử dụng cho người quản trị: tài liệu "ISHA Media Manage – Hướng dẫn sử dụng".

### Bổ sung 10/12/2026: ISHA Media Manage 0.6.1, sửa lỗi sau khi test trên máy dev (CHƯA deploy)

Test trên `localhost/ISHA-Beuty-Clinic` phát hiện 2 lỗi, kết hợp lại có thể làm mất ảnh thẻ thành viên khi bấm Gộp:
(1) bộ quét "đang dùng" bỏ sót field ACF khai báo bằng code (`isha_card_front`, `isha_card_back` của Chính sách) nên 8 ảnh thẻ bị báo "Không tìm thấy tham chiếu";
(2) dò trùng bằng pHash (chỉ nhìn hình dạng trên ảnh xám) gom nhầm 3 mặt sau thẻ khác màu chữ và cặp logo trắng/đen.
Cấu trúc DB lên v8: khi upload, plugin thêm cột `csig` (chữ ký màu) vào `isha_imm_index`, lập chỉ mục lại toàn bộ và quét lại "đang dùng".

| # | File | Thao tác | Ghi chú |
|---|---|---|---|
| 1 | `wp-content/plugins/isha-media-manage/isha-media-manage.php` | Ghi đè | 0.6.1 |
| 2 | `wp-content/plugins/isha-media-manage/includes/` `class-image-probe.php`, `class-indexer.php`, `class-installer.php`, `class-dupes.php`, `class-usage.php` | Ghi đè | Chữ ký màu 8×8 (ngưỡng lệch 10), DB v8, INDEX_VERSION 4, đọc field ACF local |

Sau khi upload: mở ISHA Media tới khi hết "Đang lập chỉ mục…", rồi kiểm tra ảnh thẻ (radiant_back…) có hiện "Đang dùng ở: RADIANCE".

### Bổ sung 10/12/2026: tab "ISHA Media" trong hộp chọn media (CHƯA deploy production, đã chép lên máy dev)

Hộp chọn media của WordPress (ảnh liệu trình, ảnh đại diện, block ảnh, field ACF…) mở mặc định vào tab "ISHA Media": cột thư mục, Theo nội dung, bộ lọc đã lưu, tìm không dấu, chi tiết file (sửa được Alt, tiêu đề). File chọn ở tab này đi vào phần chọn của WordPress nên nút "Chọn"/"Thêm vào liệu trình" chạy như cũ; nhấp đúp = chọn ngay. Tab "Thư viện media" gốc giữ làm dự phòng; tắt cả tab ở Media › Kiểm tra môi trường › Cài đặt › "Hộp chọn media khi sửa bài". Không đổi DB.

| # | File | Thao tác | Ghi chú |
|---|---|---|---|
| 1 | `wp-content/plugins/isha-media-manage/admin/js/app.js` | Ghi đè | Tách `mount()` dùng chung cho màn hình riêng và hộp chọn (chế độ picker) |
| 2 | `wp-content/plugins/isha-media-manage/admin/js/modules/` `grid.js`, `inspector.js`, `sidebar.js` | Ghi đè | Chọn 1/nhiều/kiểu "add", nhấp đúp, ẩn thao tác dọn dẹp trong hộp chọn |
| 3 | `wp-content/plugins/isha-media-manage/admin/js/classic/media-modal.js` | Ghi đè | Tab ISHA Media trong wp.media, đồng bộ selection |
| 4 | `wp-content/plugins/isha-media-manage/admin/css/media-manage.css` | Ghi đè | Mục 20; menu "…" nổi trên hộp chọn |
| 5 | `wp-content/plugins/isha-media-manage/includes/` `class-media-modal.php`, `class-admin.php`, `class-env-check.php` | Ghi đè | Nạp cấu hình + CSS khi trang có hộp chọn media |

## Đợt 10/12/2026: plugin ISHA Menu Manage 0.6.2, giai đoạn 1 – 5 (CHƯA deploy)

Plugin mới thay ReMenu và Maestro: Cài đặt › ISHA Menu (kéo thả, gom nhóm thu gọn được, đổi tên, đổi icon, ẩn theo vai trò kèm chặn mở bằng URL, xuất/nhập JSON, 5 phiên bản cấu hình để hoàn tác, tìm nhanh menu bằng Ctrl+K, nút "Sửa menu" trên thanh admin, ẩn mục thanh admin theo vai trò, thêm đường kẻ phân cách giữa các menu cấp gốc, tuỳ chọn "Chỉ ẩn trên menu" để ẩn trên sidebar nhưng vẫn mở được bằng URL). Khi chưa lưu cấu hình nào thì menu admin giữ nguyên như cũ. Upload cả thư mục `wp-content/plugins/isha-menu-manage/`.

| # | File | Thao tác | Ghi chú |
|---|---|---|---|
| 1 | `wp-content/plugins/isha-menu-manage/isha-menu-manage.php` | Thêm mới | Khởi tạo plugin, 0.6.2 |
| 2 | `wp-content/plugins/isha-menu-manage/uninstall.php` | Thêm mới | Xoá 4 option `isha_menu_*` (cấu hình, ảnh chụp menu, phiên bản, ảnh chụp thanh admin) |
| 3 | `wp-content/plugins/isha-menu-manage/includes/` `class-config.php`, `class-collector.php`, `class-applier.php`, `class-safe-mode.php`, `class-sidebar.php`, `class-plugin.php`, `class-admin-page.php`, `class-ajax.php`, `class-visibility.php`, `class-access.php`, `class-revisions.php`, `class-quick-search.php`, `class-edit-link.php`, `class-adminbar.php` | Thêm mới | Cấu hình, đọc menu gốc, áp cấu hình, chế độ an toàn, nhóm trên sidebar, trang ISHA Menu, AJAX lưu, ẩn theo vai trò, chặn URL, phiên bản cấu hình, tìm nhanh Ctrl+K, nút Sửa menu, ẩn mục thanh admin |
| 4 | `wp-content/plugins/isha-menu-manage/admin/views/` `editor.php`, `denied.php` | Thêm mới | Khung trang ISHA Menu, trang báo không có quyền (403) |
| 5 | `wp-content/plugins/isha-menu-manage/assets/css/` `sidebar-groups.css`, `editor.css`, `quick-search.css` | Thêm mới | |
| 6 | `wp-content/plugins/isha-menu-manage/assets/js/` `sidebar-groups.js`, `editor.js`, `quick-search.js` | Thêm mới | |
| 7 | `wp-content/plugins/isha-menu-manage/assets/vendor/sortable/` `Sortable.min.js`, `LICENSE` | Thêm mới | SortableJS 1.15.6 (MIT) |

**Thêm sau (cùng đợt):** `wp-content/plugins/isha-core/assets/css/isha-admin.css` (ghi đè): đổi nền vạch phân cách sidebar (`body.wp-admin #adminmenu li.wp-menu-separator .separator`) thành `rgb(255 255 255 / 18%)`. Upload cùng plugin ISHA Menu Manage.

Sau khi upload: kích hoạt plugin, tắt ReMenu và Maestro, vào Cài đặt › ISHA Menu cấu hình rồi Lưu; hoặc ở máy dev bấm **Xuất JSON** (Cài đặt › ISHA Menu › Sao lưu và phiên bản), rồi trên production bấm **Nhập JSON** với tệp đó. Menu lỗi thì thêm `?isha_menu_safe=1` vào URL admin, hoặc `define( 'ISHA_MENU_DISABLE', true );` trong `wp-config.php`.

## Đợt 10/12/2026: trang chủ, "Hiệu quả liệu trình" dùng một ảnh ghép sẵn cho mỗi case (CHƯA deploy)

Khách cung cấp sẵn ảnh trước và sau đã ghép cạnh nhau, nên mỗi case chỉ còn một ảnh, thay cho cách nhập ảnh trước và sau riêng. Sau khi upload: vào wp-admin › Trang chủ › Hiệu quả liệu trình, nhập lại 2 case bằng ảnh ghép (dữ liệu cặp cũ không còn đọc được). Trang nhóm dịch vụ không đổi.

| # | File | Thao tác | Ghi chú |
|---|---|---|---|
| 1 | `wp-content/plugins/isha-core/includes/home-schema.php` | Ghi đè | Nhóm case: một ô "Ảnh ghép trước – sau" thay hai ô trước và sau |
| 2 | `wp-content/themes/ISHA/inc/home/data.php` | Ghi đè | Hàm `isha_home_data_build_results()` đọc ảnh ghép |
| 3 | `wp-content/themes/ISHA/template-parts/home/results.php` | Ghi đè | Một ảnh mỗi case; bỏ nhãn Trước/Sau và vạch chia |
| 4 | `wp-content/themes/ISHA/assets/css/home.css` | Ghi đè | Mục RESULTS: khung theo nội dung, ảnh vuông 5:5; bỏ CSS của cặp ảnh cũ |
