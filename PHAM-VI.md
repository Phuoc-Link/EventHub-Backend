# PHAM-VI.md — Phạm vi, mức ưu tiên và danh sách cắt giảm

> Mục đích: giữ backend ở mức **vừa sức một niên luận chuyên ngành**, demo ổn định trên máy local, và vẫn sẵn sàng đưa lên server khi cần. File này là bản đối chiếu giữa **đặc tả gốc** và **đặc tả hiện tại** (`prompt-backend.md`).
>
> **Quy ước mức ưu tiên:**
> - **Lõi** — bắt buộc làm, nằm trong nghiệm thu.
> - **Rút gọn** — vẫn làm nhưng theo cách đơn giản hơn đặc tả gốc.
> - **Mở rộng** — chỉ làm khi tôi yêu cầu; **không chặn** nghiệm thu hay xin OK.
> - **Bỏ** — không làm.

## 1. Giữ nguyên (Lõi)

| Hạng mục | Vì sao giữ |
|---|---|
| UC01–UC17 và toàn bộ hợp đồng JSON (envelope, `meta`/`links`, mã lỗi, cờ `can_*`) | Là phần Flutter bám vào; đổi sau sẽ kéo theo sửa cả hai dự án. |
| Ma trận quy tắc ở mục 3 (đăng ký buổi, hủy đăng ký, cập nhật sự kiện, hủy sự kiện, xóa) | Nghiệp vụ cốt lõi, và là điểm dễ bị hỏi khi bảo vệ. |
| Khóa dòng `lockForUpdate()` với thứ tự cố định (sự kiện → buổi theo ID tăng dần) | Đây là điểm kỹ thuật đáng trình bày nhất của đề tài; chi phí cài đặt thấp. |
| `version` chặn form cũ (optimistic locking) | Giải thích được bằng một ví dụ ngắn khi demo. |
| `UNIQUE(email)`, `UNIQUE(event_id,date)`, `UNIQUE(user_id,schedule_id)` và bắt lỗi trùng khóa | Chống trùng dữ liệu ở tầng CSDL, không chỉ ở tầng ứng dụng. |
| Transaction cho tạo/cập nhật/xóa sự kiện; đổi ngày qua ngày tạm | Bắt buộc để đúng với ràng buộc `UNIQUE`. |
| Múi giờ: lịch theo giờ Việt Nam, timestamp hệ thống UTC | Sai chỗ này thì mọi trạng thái đều lệch. |
| Upload ảnh JPG/PNG/WebP ≤ 5 MB, URL công khai | Cần cho demo có ảnh. |
| Token Sanctum 30 ngày, đăng xuất thu hồi token, giới hạn đăng nhập | Bảo mật cơ bản. |
| Tìm địa điểm Google theo từng buổi trong UC10 và UC12, chỉ đường trong UC06 | Tích hợp đã duyệt. `location` do chủ nhập và mã Google tùy chọn. Demo nhập địa điểm thủ công vẫn dùng được khi thiếu cấu hình Google. |
| UC18 — Thông báo trong app | Chuông chưa đọc và lịch sử đăng ký, hủy sự kiện, đổi lịch hoặc địa điểm. Thông báo hủy chỉ hiển thị nội dung. |

## 2. Rút gọn (làm đơn giản hơn)

| # | Đặc tả gốc | Hiện tại | Ảnh hưởng tới demo |
|---|---|---|---|
| R1 | Cache chi tiết theo `version`, TTL 60 giây, kiểm tra tồn tại/phiên bản mỗi lần đọc, đo cache lạnh/ấm | **Chuyển sang Mở rộng** (mục 9). Mặc định đọc thẳng CSDL bằng eager loading | Không. Dữ liệu demo nhỏ, không cảm nhận được khác biệt. Bớt hẳn một lớp lỗi (cache cũ, vô hiệu cache). |
| R2 | Bộ đếm sai mật khẩu nhất quán khi đăng nhập đồng thời cùng một cặp, cache store chia sẻ giữa các tiến trình | Dùng `RateLimiter` có sẵn của Laravel với cache `file`. **Không bắt buộc nguyên tử** khi nhiều request đăng nhập song song cùng cặp | Không. Vẫn đúng ngưỡng 10 lần sai/60 giây trong dùng thường. |
| R3 | Hạn token tính từ `created_at` đến từng giây; đồng bộ mọi kiểm tra của Guard Sanctum; ranh giới đúng giây | Dùng `createToken(..., expiresAt)` và cột `expires_at` của Sanctum. Chỉ yêu cầu trước mốc ≥1 giây còn hiệu lực, sau mốc ≥1 giây hết hạn | Không. Không cần viết Guard riêng. |
| R4 | Đọc chi tiết trong transaction `REPEATABLE READ` để lịch, số đăng ký, đăng ký của người xem cùng một ảnh chụp | Eager loading thông thường; số đăng ký lấy bằng truy vấn nhóm | Không với một người dùng demo. Sai lệch chỉ có thể xảy ra trong tích tắc khi có thao tác xen giữa. |
| R5 | Phản hồi ghi phải dựng từ kết quả của chính transaction, cấm đọc lại sau commit | Được phép đọc lại chi tiết sau commit để dựng phản hồi | Không. |
| R6 | Retry deadlock có kiểm soát: mỗi lần thử lấy khóa, `now` mới, kiểm tra lại toàn bộ | `DB::transaction($cb, 3)`; đặt phần lấy `now` và kiểm tra **bên trong** callback | Không. Cùng hiệu quả, ít mã hơn. |
| R7 | Kiểm thử mô phỏng: Storage trả `false`, ném lỗi, xóa file cũ lỗi, deadlock rồi thành công | Giữ `try/catch` + log trong mã; **chỉ cần một test** "rollback thì file mới được dọn". Phần mô phỏng còn lại là Mở rộng | Không. |
| R8 | Lọc từ khóa theo địa điểm + khoảng ngày phải khớp **cùng một buổi** | Sự kiện khớp khi (khớp từ khóa) **và** (có ít nhất một buổi trong khoảng ngày), hai điều kiện độc lập | Gần như không. Chỉ khác ở trường hợp biên hiếm. Truy vấn SQL đơn giản hơn nhiều. |
| R9 | Cập nhật ra dữ liệu y hệt thì trả `200` và **giữ** `version` (phải so sánh dữ liệu chuẩn hóa) | Mỗi lần cập nhật thành công **luôn tăng** `version` | Không. Flutter đã cập nhật `version` từ phản hồi. Bỏ được bước so sánh sâu. |
| R10 | 6 kịch bản đồng thời | 3 kịch bản Lõi (C1 chỗ cuối, C2 đăng ký đôi, C3 cập nhật cùng `version`). 3 còn lại là Mở rộng | Không. C1–C3 đủ minh họa khóa dòng và idempotency. |
| R11 | Xử lý `413` trả JSON bằng mọi lớp | Cấu hình `post_max_size`/`upload_max_filesize`, trả `413` nếu Laravel còn xử lý được; còn lại ghi trong README | Không. |
| R12 | N14 kiểm tra mọi tổ hợp email/IP, hết cửa sổ, đồng thời | Lõi: ngưỡng 10 lần, `429`+`Retry-After`, reset khi thành công, lỗi định dạng không tính. Phần còn lại là Mở rộng | Không. |
| R13 | N7 kiểm tra riêng nhiều ranh giới ngày/tháng/năm UTC–giờ Việt Nam | **Một test** qua nửa đêm 31-12 giờ Việt Nam; còn lại dùng `setTestNow` cho ranh giới giờ | Không. |
| R14 | `prompt-backend.md` trộn quy trình + nghiệp vụ + hợp đồng; quy tắc lặp ở UC, mục 3, 4, 6, 8 | Tách `AGENTS.md`; gom quy tắc xung đột vào **một ma trận** (mục 3), các mục khác chỉ tham chiếu | Không. Giảm nguy cơ các mục lệch nhau khi agent tự cập nhật tài liệu. |

## 3. Chuyển sang Mở rộng (làm sau nếu còn thời gian)

1. Cache chi tiết sự kiện và kịch bản N13 (mục 9 của `prompt-backend.md`).
2. Đồng thời C4–C6: đăng ký vs xóa buổi/giảm sức chứa/hủy sự kiện; xóa sự kiện vs người cuối hủy đăng ký; chờ khóa qua giờ bắt đầu.
3. Mô phỏng lỗi hạ tầng: Storage trả `false`/ném lỗi, xóa file cũ lỗi, deadlock rồi thử lại thành công.
4. Chi tiết của N14: nhiều cặp email/IP, hết cửa sổ, giới hạn chung qua nhiều route, đăng nhập đồng thời.
5. Đo hiệu năng cache lạnh/ấm.
6. Logic role `admin`, xác minh email, đổi mật khẩu, quên mật khẩu.
7. Bản đồ nhúng, thả ghim và quy đổi tọa độ thành địa chỉ.
8. Thông báo đẩy khi app đã đóng.

## 4. Bỏ hẳn

| Hạng mục | Lý do |
|---|---|
| Logic `admin` (chỉ giữ cột `role`) | Ngoài phạm vi sự kiện miễn phí của bản đầu. |
| Redis, queue worker, Horizon | Không cần cho quy mô demo; `file` cache là đủ. |
| Nhánh "dữ liệu y hệt giữ `version`" (R9) | Đã đơn giản hóa. |
| Kiểm thử trên SQLite | Khác hành vi khóa và `DATE`/`TIME`; chỉ dùng MySQL. |
| Hỗ trợ MariaDB làm môi trường mục tiêu | Mục tiêu là MySQL 8.0+. MariaDB (ví dụ XAMPP) có thể chạy được nhưng không phải môi trường nghiệm thu. |

## 5. Thay đổi so với bản trước (lần sửa này)

| Hạng mục | Nội dung |
|---|---|
| Tách hủy sự kiện và hủy đăng ký | Hủy sự kiện: `status = da_huy`. Hủy đăng ký: `status = da_huy_dang_ky`. Gửi nhầm giá trị của loại kia trả `422`. `da_huy` chỉ dùng cho sự kiện. |
| Điều kiện cập nhật **và hủy** sự kiện | Không còn dựa vào giờ bắt đầu buổi đầu. Dựa vào **trạng thái**: cập nhật và hủy đều được khi chưa hủy và còn ít nhất một buổi `mo_dang_ky` hoặc `dong_dang_ky` (đầy). Dùng một hàm kiểm tra chung, hai cờ `can_edit` và `can_cancel_event` cùng điều kiện. Buổi `dang_dien_ra`/`da_ket_thuc` bị khóa khi cập nhật (gửi lại nguyên trạng, không đổi, không xóa). |
| Mã lỗi | Thêm `EVENT_LOCKED` (sự kiện không còn buổi sửa được; dùng chung cho cập nhật và hủy) và `SCHEDULE_NOT_EDITABLE` (đổi/bỏ buổi bị khóa). **Bỏ** `EVENT_ALREADY_STARTED`. |
| Môi trường CSDL | MariaDB 10.4.32 → **MySQL 8.0+**. Đặt `DB_CONNECTION=mysql`, collation `utf8mb4_unicode_ci` và strict mode. Lỗi email trùng là mã `1062` tại chỉ mục `users_email_unique`, kể cả khi tên có tiền tố bảng. |
| Giới hạn số buổi | Tối đa 30 buổi mỗi sự kiện. |
| Dọn token | `sanctum:prune-expired` lên lịch hằng ngày. |
| Tìm kiếm | Quy định rõ không phân biệt dấu và escape cả `\`. |
| So sánh giờ | Truyền `now` từ PHP vào SQL, không dùng `NOW()` của MySQL. |
| Seed demo | Thêm sự kiện nhiều ngày có buổi đầu đã kết thúc, buổi sau còn mở (để demo quy tắc cập nhật mới). |

### Thuật ngữ đã đổi

| Cũ | Mới |
|---|---|
| lượt, lượt đăng ký, lượt đang đăng ký | **đăng ký**, **đăng ký còn hiệu lực** |
| lượt đã hủy | **đăng ký đã hủy** |
| hủy lượt | **hủy đăng ký** |
| lượt cá nhân | **đăng ký** (đối tượng JSON: `id`, `schedule_id`, `status`, `registered_at`, `cancelled_at`) |
| dòng người đăng ký | **người đăng ký** |
| `RegistrationStatus = da_huy` | `da_huy_dang_ky` |
| event, chỉnh sửa | **sự kiện**, **cập nhật** (tên route và trường JSON vẫn dùng tiếng Anh) |

## 6. Hạn chế đã biết (nên nói thẳng khi bảo vệ)

- Buổi đang diễn ra hoặc đã kết thúc không sửa, không xóa được; sự kiện không còn buổi sửa được thì không cập nhật được nữa (kể cả mô tả).
- Sự kiện hủy sau khi đã diễn ra một phần vẫn hiện **Đã hủy** ở cấp sự kiện (buổi đã kết thúc giữ `da_ket_thuc`); người đã tham dự vẫn hủy đăng ký được sau đó.
- Sự kiện chỉ còn buổi đang diễn ra hoặc đã kết thúc thì không hủy được nữa.
- Chủ không xóa được sự kiện đã hủy khi vẫn còn người chưa hủy đăng ký.
- Tìm kiếm không phân biệt dấu.
- Không có cache, không có hàng đợi; hiệu năng chưa được tối ưu cho tải lớn.
- Giới hạn đăng nhập không nguyên tử tuyệt đối khi nhiều request đồng thời cùng cặp (R2).

## 7. Checklist demo

Các mục đã đánh dấu ghi nhận lần bàn giao Giai đoạn 5 trên MySQL 8.0.44 riêng và máy chủ HTTP cục bộ. Khi trình bày, kiểm tra lại trên thiết bị và CSDL dùng cho buổi demo.

### 7.1 Trước buổi demo (cả local và deploy)

- [x] Chạy `php artisan migrate:fresh --seed` trên CSDL riêng có thể đặt lại. Làm ngay trước giờ demo để lịch mẫu tính theo thời điểm chạy.
- [x] Đăng nhập thử 3 tài khoản mẫu (`owner@eventhub.test`, `user1@eventhub.test`, `user2@eventhub.test`, mật khẩu `password123`).
- [x] Tải ảnh bìa và avatar qua HTTP cục bộ bằng URL công khai.
- [ ] Ảnh bìa và avatar tải được bằng URL trên trình duyệt của điện thoại/emulator (không cần token).
- [x] Đồng hồ máy chủ và múi giờ đúng. `APP_TIMEZONE=UTC`, múi giờ kết nối MySQL `+00:00`, lịch theo giờ Việt Nam.
- [x] Laravel Pint và toàn bộ 67 test đạt trên MySQL.
- [x] Chạy trọn UC01–UC17 qua HTTP cục bộ.

### 7.2 Riêng local

- [ ] Đang chạy **MySQL** (không phải MariaDB của XAMPP) và `.env` có `DB_CONNECTION=mysql`.
- [ ] Máy chạy backend và thiết bị demo **cùng mạng**; `php artisan serve --host=0.0.0.0`.
- [ ] Emulator: `APP_URL=http://10.0.2.2:8000`. Máy thật: `APP_URL=http://<IP-LAN>:8000`; mở cổng tường lửa.
- [x] `public/storage` trỏ đúng `storage/app/public`. Lệnh tạo liên kết là `php artisan storage:link`.
- [ ] Có sẵn bản sao lưu `.env` và file SQL dump để khôi phục nếu dữ liệu demo hỏng.

### 7.3 Riêng deploy (nếu cần)

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` là URL thật (ưu tiên HTTPS).
- [ ] `composer install --no-dev --optimize-autoloader`, `php artisan config:cache`, `route:cache`.
- [ ] Document root trỏ vào `public/`; `storage/` và `bootstrap/cache/` ghi được.
- [ ] `post_max_size`/`upload_max_filesize` ≥ 8M; Nginx thì thêm `client_max_body_size 8M`.
- [ ] Cron `schedule:run` (nếu muốn tự dọn token).
- [ ] Đã đổi mật khẩu các tài khoản demo nếu server công khai.
- [ ] Flutter trỏ đúng `baseUrl` mới; nếu HTTP thường, đã bật cleartext cho Android.

### 7.4 Gợi ý kịch bản demo (khoảng 10 phút)

1. Đăng ký bằng email mới → đăng nhập → danh sách sự kiện → tìm kiếm và lọc. Dùng `user1@eventhub.test` khi thử các đăng ký đã tạo sẵn.
2. Mở chi tiết sự kiện nhiều buổi → đăng ký hai buổi → hủy đăng ký một buổi → đăng ký lại.
3. Thử đăng ký buổi đã đầy → hiện `SCHEDULE_FULL`.
4. `owner` đăng nhập → tạo sự kiện hai buổi có ảnh → xem danh sách người đăng ký.
5. `owner` cập nhật buổi đã có người đăng ký (đổi giờ) → thử xóa buổi đó → bị chặn `SCHEDULE_HAS_ACTIVE_REGISTRATIONS`.
6. `owner` mở sự kiện nhiều ngày có buổi đầu đã kết thúc → buổi đầu hiển thị chỉ đọc, vẫn sửa được mô tả và buổi sau.
7. Mở hai form cập nhật cùng phiên bản → lưu form thứ nhất → lưu form thứ hai và nhận `EVENT_VERSION_CONFLICT`.
8. `owner` hủy sự kiện → người dùng vẫn hủy đăng ký được → khi hết đăng ký còn hiệu lực, `owner` xóa sự kiện.
9. (Nếu còn thời gian) chạy script đồng thời C1 để minh họa khóa dòng: hai người tranh chỗ cuối, chỉ một người thành công.
