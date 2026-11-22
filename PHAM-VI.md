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
| Ma trận quy tắc ở mục 3 (đăng ký, hủy, sửa, hủy event, xóa) | Nghiệp vụ cốt lõi, và là điểm dễ bị hỏi khi bảo vệ. |
| Khóa dòng `lockForUpdate()` với thứ tự cố định (event → buổi theo ID tăng dần) | Đây là điểm kỹ thuật đáng trình bày nhất của đề tài; chi phí cài đặt thấp. |
| `version` chặn form cũ (optimistic locking) | Giải thích được bằng một ví dụ ngắn khi demo. |
| `UNIQUE(email)`, `UNIQUE(event_id,date)`, `UNIQUE(user_id,schedule_id)` và bắt lỗi trùng khóa | Chống trùng dữ liệu ở tầng CSDL, không chỉ ở tầng ứng dụng. |
| Transaction cho tạo/sửa/xóa event; đổi ngày qua ngày tạm | Bắt buộc để đúng với ràng buộc `UNIQUE`. |
| Múi giờ: lịch theo giờ Việt Nam, timestamp hệ thống UTC | Sai chỗ này thì mọi trạng thái đều lệch. |
| Upload ảnh JPG/PNG/WebP ≤ 5 MB, URL công khai | Cần cho demo có ảnh. |
| Token Sanctum 30 ngày, đăng xuất thu hồi token, giới hạn đăng nhập | Bảo mật cơ bản. |

## 2. Rút gọn (làm đơn giản hơn)

| # | Đặc tả gốc | Hiện tại | Ảnh hưởng tới demo |
|---|---|---|---|
| R1 | Cache chi tiết theo `version`, TTL 60 giây, kiểm tra tồn tại/phiên bản mỗi lần đọc, đo cache lạnh/ấm | **Chuyển sang Mở rộng** (mục 9). Mặc định đọc thẳng CSDL bằng eager loading | Không. Dữ liệu demo nhỏ, không cảm nhận được khác biệt. Bớt hẳn một lớp lỗi (cache cũ, vô hiệu cache). |
| R2 | Bộ đếm sai mật khẩu nhất quán khi login đồng thời cùng một cặp, cache store chia sẻ giữa các tiến trình | Dùng `RateLimiter` có sẵn của Laravel với cache `file`. **Không bắt buộc nguyên tử** khi nhiều login song song cùng cặp | Không. Vẫn đúng ngưỡng 10 lần sai/60 giây trong dùng thường. |
| R3 | Hạn token tính từ `created_at` đến từng giây; đồng bộ mọi kiểm tra của Guard Sanctum; ranh giới đúng giây | Dùng `createToken(..., expiresAt)` và cột `expires_at` của Sanctum. Chỉ yêu cầu trước mốc ≥1 giây còn hiệu lực, sau mốc ≥1 giây hết hạn | Không. Không cần viết Guard riêng. |
| R4 | Đọc chi tiết trong transaction `REPEATABLE READ` để lịch, số lượt, lượt cá nhân cùng một ảnh chụp | Eager loading thông thường; số lượt lấy bằng truy vấn nhóm | Không với một người dùng demo. Sai lệch chỉ có thể xảy ra trong tích tắc khi có thao tác xen giữa. |
| R5 | Phản hồi ghi phải dựng từ kết quả của chính transaction, cấm đọc lại sau commit | Được phép đọc lại chi tiết sau commit để dựng phản hồi | Không. |
| R6 | Retry deadlock có kiểm soát: mỗi lần thử lấy khóa, `now` mới, kiểm tra lại toàn bộ | `DB::transaction($cb, 3)`; đặt phần lấy `now` và kiểm tra **bên trong** callback | Không. Cùng hiệu quả, ít mã hơn. |
| R7 | Kiểm thử mô phỏng: Storage trả `false`, ném lỗi, xóa file cũ lỗi, deadlock rồi thành công | Giữ `try/catch` + log trong mã; **chỉ cần một test** "rollback thì file mới được dọn". Phần mô phỏng còn lại là Mở rộng | Không. |
| R8 | Lọc từ khóa theo địa điểm + khoảng ngày phải khớp **cùng một buổi** | Event khớp khi (khớp từ khóa) **và** (có ít nhất một buổi trong khoảng ngày), hai điều kiện độc lập | Gần như không. Chỉ khác ở trường hợp biên hiếm. Truy vấn SQL đơn giản hơn nhiều. |
| R9 | Sửa ra dữ liệu y hệt thì trả `200` và **giữ** `version` (phải so sánh dữ liệu chuẩn hóa) | Mỗi lần sửa thành công **luôn tăng** `version` | Không. Flutter đã cập nhật `version` từ phản hồi. Bỏ được bước so sánh sâu. |
| R10 | 6 kịch bản đồng thời | 3 kịch bản Lõi (C1 chỗ cuối, C2 đăng ký đôi, C3 sửa cùng `version`). 3 còn lại là Mở rộng | Không. C1–C3 đủ minh họa khóa dòng và idempotency. |
| R11 | Xử lý `413` trả JSON bằng mọi lớp | Cấu hình `post_max_size`/`upload_max_filesize`, trả `413` nếu Laravel còn xử lý được; còn lại ghi trong README | Không. |
| R12 | N14 kiểm tra mọi tổ hợp email/IP, hết cửa sổ, đồng thời | Lõi: ngưỡng 10 lần, `429`+`Retry-After`, reset khi thành công, lỗi định dạng không tính. Phần còn lại là Mở rộng | Không. |
| R13 | N7 kiểm tra riêng nhiều ranh giới ngày/tháng/năm UTC–giờ Việt Nam | **Một test** qua nửa đêm 31-12 giờ Việt Nam; còn lại dùng `setTestNow` cho ranh giới giờ | Không. |
| R14 | `prompt-backend.md` trộn quy trình + nghiệp vụ + hợp đồng; quy tắc lặp ở UC, mục 3, 4, 6, 8 | Tách `AGENTS.md`; gom quy tắc xung đột vào **một ma trận** (mục 3), các mục khác chỉ tham chiếu | Không. Giảm nguy cơ các mục lệch nhau khi agent tự cập nhật tài liệu. |

## 3. Chuyển sang Mở rộng (làm sau nếu còn thời gian)

1. Cache chi tiết sự kiện và kịch bản N13 (mục 9 của `prompt-backend.md`).
2. Đồng thời C4–C6: đăng ký vs xóa buổi/giảm sức chứa/hủy event; DELETE vs người cuối hủy lượt; chờ khóa qua giờ bắt đầu.
3. Mô phỏng lỗi hạ tầng: Storage trả `false`/ném lỗi, xóa file cũ lỗi, deadlock rồi thử lại thành công.
4. Chi tiết của N14: nhiều cặp email/IP, hết cửa sổ, giới hạn chung qua nhiều route, login đồng thời.
5. Đo hiệu năng cache lạnh/ấm.
6. Cho sửa **mô tả/ảnh** hoặc các buổi tương lai sau khi buổi đầu đã bắt đầu (khắc phục hạn chế ở mục 3.9).
7. Logic role `admin`, xác minh email, đổi mật khẩu, quên mật khẩu.

## 4. Bỏ hẳn

| Hạng mục | Lý do |
|---|---|
| Logic `admin` (chỉ giữ cột `role`) | Ngoài phạm vi sự kiện miễn phí của bản đầu. |
| Redis, queue worker, Horizon | Không cần cho quy mô demo; `file` cache là đủ. |
| Nhánh "dữ liệu y hệt giữ `version`" (R9) | Đã đơn giản hóa. |
| Kiểm thử trên SQLite | Khác hành vi khóa và `DATE`/`TIME`; chỉ dùng MariaDB. |

## 5. Thêm mới so với đặc tả gốc (để lấp khoảng trống)

| Hạng mục | Nội dung |
|---|---|
| Giới hạn số buổi | Tối đa 30 buổi mỗi sự kiện (mục 3.9). |
| Quyết định có chủ ý | Bảng mục 3.9: sửa sau giờ bắt đầu, xóa event khi còn lượt, email người tạo, tìm không dấu, buổi đại diện, giới hạn buổi. |
| Dọn token | `sanctum:prune-expired` lên lịch hằng ngày. |
| Tìm kiếm | Quy định rõ không phân biệt dấu và escape cả `\`. |
| So sánh giờ | Truyền `now` từ PHP vào SQL, không dùng `NOW()` của MariaDB. |
| Seed demo | `DemoSeeder` theo thời điểm chạy, tài khoản và sự kiện phủ đủ các trạng thái (mục 10). |
| Môi trường | Bảng local ↔ deploy và danh sách cấu hình không hard-code (mục 7.1). |
| Sản phẩm giao từng giai đoạn | Cột "Sản phẩm bàn giao" và ánh xạ N1–N14 → giai đoạn (mục 11–12). |
| Cách chạy test đồng thời | `proc_open`/`curl_multi` trên XAMPP (xem `AGENTS.md`). |
| Quy ước code | Pint/PSR-12, ngôn ngữ định danh, nơi đặt quy tắc trạng thái. |

## 6. Hạn chế đã biết (nên nói thẳng khi bảo vệ)

- Sự kiện đã bắt đầu thì không sửa được nữa (kể cả mô tả).
- Chủ không xóa được sự kiện đã hủy khi vẫn còn người chưa hủy lượt.
- Tìm kiếm không phân biệt dấu.
- Không có cache, không có hàng đợi; hiệu năng chưa được tối ưu cho tải lớn.
- Đồng bộ nhiều login đồng thời của giới hạn đăng nhập không nguyên tử tuyệt đối (R2).

## 7. Checklist demo

### 7.1 Trước buổi demo (cả local và deploy)

- [ ] `php artisan migrate:fresh --seed` **ngay trước giờ demo** (seed tính ngày theo thời điểm chạy).
- [ ] Đăng nhập thử 3 tài khoản mẫu (`owner@`, `user1@`, `user2@eventhub.test`, mật khẩu `password123`).
- [ ] Ảnh bìa và avatar tải được bằng URL trên trình duyệt của điện thoại/emulator (không cần token).
- [ ] Đồng hồ máy chủ và múi giờ đúng; `APP_TIMEZONE=UTC`, múi giờ kết nối MariaDB UTC.
- [ ] `vendor/bin/pint` và toàn bộ test xanh trên MariaDB.

### 7.2 Riêng local

- [ ] Máy chạy backend và thiết bị demo **cùng mạng**; `php artisan serve --host=0.0.0.0`.
- [ ] Emulator: `APP_URL=http://10.0.2.2:8000`. Máy thật: `APP_URL=http://<IP-LAN>:8000`; mở cổng tường lửa.
- [ ] `php artisan storage:link` đã chạy.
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

1. `user1` đăng ký tài khoản mới → đăng nhập → danh sách sự kiện → tìm kiếm và lọc.
2. Mở chi tiết sự kiện nhiều buổi → đăng ký hai buổi → hủy một buổi → đăng ký lại.
3. Thử đăng ký buổi đã đầy → hiện `SCHEDULE_FULL`.
4. `owner` đăng nhập → tạo sự kiện hai buổi có ảnh → xem danh sách người đăng ký.
5. `owner` sửa lịch buổi đã có người đăng ký (đổi giờ) → thử xóa buổi đó → bị chặn `SCHEDULE_HAS_ACTIVE_REGISTRATIONS`.
6. Mở hai form sửa cùng lúc → lưu form thứ hai → `EVENT_VERSION_CONFLICT`.
7. `owner` hủy sự kiện → người dùng vẫn hủy lượt được → khi hết lượt, `owner` xóa sự kiện.
8. (Nếu còn thời gian) chạy script đồng thời C1 để minh họa khóa dòng: hai người tranh chỗ cuối, chỉ một người thành công.
