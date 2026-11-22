# EventHub — Đặc tả backend

> Tài liệu yêu cầu cho Laravel REST API trong `backend/`. Quy trình, quy ước code, kiểm thử và mẫu báo cáo nằm trong `AGENTS.md`. Mức ưu tiên (**Lõi** / **Rút gọn** / **Mở rộng**) nằm trong `PHAM-VI.md`.
>
> **Nguồn chân lý:** khi các mục mâu thuẫn nhau, **mục 3 (Ma trận quy tắc)** thắng. Các mục khác chỉ mô tả hình dạng dữ liệu và tham chiếu về mục 3.

## 1. Phạm vi

- Ứng dụng quản lý và đăng ký **sự kiện miễn phí, tổ chức trực tiếp**. Sự kiện có một hoặc nhiều ngày, mỗi ngày đúng một buổi. Một tài khoản vừa tham gia sự kiện của người khác vừa quản lý sự kiện do mình tạo.
- Role `user` là mặc định; `admin` chỉ giữ cột để mở rộng, **chưa có logic**. Quyền quản lý dựa trên `creator_id`.
- Môi trường mục tiêu: Laravel **12.72.0**, PHP **8.2.12**, MariaDB **10.4.32** (InnoDB). Kiểm tra phiên bản thực tế trước; nếu lệch thì báo rõ và nêu ảnh hưởng, không tự đổi phiên bản dự án.
- Backend phục vụ Flutter Android (`mobile/`, làm sau). Mô tả màn hình chỉ dùng để xác định dữ liệu và hành vi cần hỗ trợ.
- Giao tiếp, README, `message`, `errors` dùng tiếng Việt tự nhiên. `status` dùng mã tiếng Việt không dấu snake_case. `code` của lỗi dùng mã viết hoa ở mục 8. Flutter tự ánh xạ mã sang nhãn có dấu.

## 2. Use case

Chi tiết xử lý xung đột, thứ tự kiểm tra và mã lỗi nằm ở **mục 3**. Bảng này chỉ nêu đầu vào, đầu ra chính.

| ID | Chức năng | Nội dung chính |
|---|---|---|
| UC01 | Đăng ký tài khoản | `full_name` cắt khoảng trắng, 2–100 ký tự. `email` cắt khoảng trắng, chuyển chữ thường, hợp lệ, ≤254 ký tự, chấp nhận mọi tên miền (không kiểm tra DNS). `password` ≥8 ký tự, có `password_confirmation`. Email trùng trả `422` tại `email`, kể cả khi hai request đụng `UNIQUE(email)` đồng thời (bắt lỗi trùng khóa của đúng ràng buộc này). Server gán `role=user`. Chưa xác minh email. Flutter chuyển sang đăng nhập và điền sẵn email. |
| UC02 | Đăng nhập | Email, mật khẩu đúng trả token Bearer và hồ sơ. Sai trả thông báo chung `INVALID_CREDENTIALS`. Token hết hạn sau **30 ngày** kể từ khi cấp. Khi mở lại app, Flutter gọi `GET /me`; `401` thì đăng nhập lại. |
| UC03 | Đăng xuất | Thu hồi token hiện tại. Flutter xóa phiên cục bộ khi nhận `200` hoặc `401`. |
| UC04 | Danh sách sự kiện | Hiện sự kiện chưa hủy và còn ít nhất một buổi chưa kết thúc (gồm cả sự kiện đóng đăng ký và sự kiện do chính người gọi tạo). Thẻ gồm ảnh, tiêu đề, trạng thái và buổi đại diện (mục 6). |
| UC05 | Tìm kiếm và lọc | Từ khóa, trạng thái, khoảng ngày (mục 6). Sự kiện đã hủy hoặc đã kết thúc chỉ hiện khi chọn bộ lọc tương ứng. |
| UC06 | Chi tiết sự kiện | Mọi tài khoản đã đăng nhập mở được sự kiện còn tồn tại, kể cả đã hủy hoặc đã kết thúc. Trả ảnh, tiêu đề, mô tả, người tạo, trạng thái, các buổi theo ngày kèm thông tin đăng ký của người xem và các cờ thao tác. |
| UC07 | Đăng ký sự kiện | Theo bảng 3.1. `201` khi tạo lượt mới, `200` khi trả lượt hiện có hoặc đăng ký lại. |
| UC08 | Hủy đăng ký | Theo bảng 3.2. |
| UC09 | Sự kiện đã đăng ký | Phân trang theo sự kiện, mỗi sự kiện chỉ gồm các buổi người dùng còn lượt đăng ký. Giữ cả buổi đã kết thúc và buổi thuộc sự kiện đã hủy cho đến khi người dùng tự hủy lượt. Trạng thái hiện ở cấp sự kiện và từng buổi. |
| UC10 | Tạo sự kiện | `title` 3–120 ký tự. `description` bắt buộc, ≤3.000 ký tự. Ảnh bìa tùy chọn. Có **1 đến 30 buổi**, mỗi buổi có `date`, `start_time`, `end_time`, `location` (bắt buộc, ≤200 ký tự), `capacity` (nguyên 1–1.000). Mỗi ngày chỉ một buổi. Cho chọn hôm nay nếu giờ bắt đầu còn ở tương lai. `creator_id` lấy từ phiên. Ghi event cùng các buổi trong **một transaction**. Mỗi POST hợp lệ là một yêu cầu tạo độc lập. Flutter khóa nút **Tạo** khi đang gửi. |
| UC11 | Sự kiện đã tạo | Phân trang sự kiện do người gọi tạo, gồm cả đã kết thúc hoặc đã hủy. Trả trạng thái, thống kê theo buổi và cờ thao tác. |
| UC12 | Chỉnh sửa sự kiện | Theo bảng 3.3. Dùng chung form tạo, thêm `version` và ID các buổi hiện có. |
| UC13 | Hủy sự kiện | Theo bảng 3.4. Muốn tổ chức lại thì tạo sự kiện mới. |
| UC14 | Danh sách người đăng ký | Chỉ chủ sự kiện xem, theo từng buổi: họ tên, email, thời điểm đăng ký, tổng số người đang đăng ký, phân trang. Xem được cả khi buổi đã kết thúc hoặc sự kiện đã hủy. |
| UC15 | Xem hồ sơ | Họ tên, email, ảnh đại diện, địa chỉ của tài khoản hiện tại. |
| UC16 | Cập nhật hồ sơ | `full_name` 2–100 ký tự, `address` tùy chọn ≤255 ký tự (`null` để xóa), avatar giữ/thay/xóa. Từ chối email, mật khẩu, role. |
| UC17 | Xóa sự kiện đã hủy | Theo bảng 3.5. Flutter xác nhận hủy và xóa bằng hai thao tác riêng. |

Flutter dùng chung thẻ sự kiện cho các danh sách; dùng ảnh mặc định khi URL là `null` hoặc tải ảnh lỗi. Sau thao tác ghi, dùng phản hồi và tải lại các màn liên quan.

## 3. Ma trận quy tắc (nguồn chân lý)

**Quy ước chung cho mọi thao tác ghi trên event/buổi/lượt:**

1. Thứ tự lớp kiểm tra: `401` (token) → `429` (giới hạn) → `422` (cấu trúc payload, **trước** khi chạm CSDL) → vào transaction, lấy khóa theo mục 5 → `404` (không tồn tại, hoặc buổi không thuộc event) → `403` (quyền) → các bước theo từng bảng dưới đây.
2. `now` lấy **sau khi lấy đủ khóa**, một lần cho mỗi lần thử transaction, và dùng cho mọi kiểm tra và mọi giá trị trả về của lần xử lý đó.
3. Mọi bảng dưới đây xét **lần lượt từ trên xuống, dừng ở dòng đầu tiên khớp**.
4. "Lượt đang đăng ký" nghĩa là bản ghi `registrations` của người đó cho buổi đó có `cancelled_at IS NULL`, kể cả khi buổi đã kết thúc hoặc sự kiện đã hủy.

### 3.1 Đăng ký — `POST /schedules/{schedule}/registration`

| # | Điều kiện | Kết quả |
|---|---|---|
| 1 | Người gọi là chủ sự kiện | `403 FORBIDDEN` |
| 2 | Đã có lượt đang đăng ký | `200`, trả lượt hiện có, **giữ nguyên** `id` và `registered_at` (kể cả khi buổi đầy, đã bắt đầu hoặc event đã hủy) |
| 3 | Event đã hủy | `409 EVENT_CANCELLED` |
| 4 | `now >= start` của buổi | `409 SCHEDULE_ALREADY_STARTED` |
| 5 | `registered_count >= capacity` | `409 SCHEDULE_FULL` |
| 6 | Có bản ghi cũ đã hủy | `200`, **dùng lại bản ghi cũ**: `registered_at = now`, `cancelled_at = null` |
| 7 | Chưa có bản ghi | `201`, tạo bản ghi mới |

Hai POST đồng thời của cùng tài khoản cho cùng buổi chưa có lượt: một `201`, một `200` cùng `id` và `registered_at`, CSDL đúng một dòng.

### 3.2 Hủy đăng ký — `PATCH /schedules/{schedule}/registration` với `{"status":"da_huy"}`

| # | Điều kiện | Kết quả |
|---|---|---|
| 1 | Chưa có bản ghi nào của người gọi ở buổi này | `404 NOT_FOUND` |
| 2 | Bản ghi đã hủy | `200`, giữ nguyên các mốc thời gian |
| 3 | Event **chưa hủy** và `now >= start` của buổi | `409 SCHEDULE_ALREADY_STARTED` |
| 4 | Còn lại (gồm event đã hủy, kể cả sau giờ tổ chức cũ) | `200`, ghi `cancelled_at = now` một lần, giữ `registered_at` |

Chỉ tra bản ghi của chính người gọi. Buổi đã hủy lượt biến mất khỏi "Đã đăng ký"; hết lượt trong event thì bỏ event khỏi danh sách đó.

### 3.3 Chỉnh sửa — `PATCH /events/{event}` (JSON) hoặc `POST /events/{event}` (multipart)

Điều kiện đầu vào: `422` nếu `schedules` hỏng cấu trúc, `null`, rỗng hoặc object thay danh sách (lỗi tại `schedules`); `version` nguyên dương; có ít nhất một trong `title`, `description`, `schedules`, `image`, `remove_image`; trường văn bản/lịch bỏ qua thì giữ nguyên.

| # | Điều kiện (dưới khóa) | Kết quả |
|---|---|---|
| 1 | Không phải chủ | `403 FORBIDDEN` |
| 2 | `version` request ≠ `events.version` | `409 EVENT_VERSION_CONFLICT` (kể cả khi form chứa buổi đã bị xóa hoặc event vừa bị hủy) |
| 3 | Event đã hủy | `409 EVENT_CANCELLED` |
| 4 | `now >= start` của **buổi đầu tiên** theo lịch hiện hành | `409 EVENT_ALREADY_STARTED` |
| 5 | ID buổi lặp, không tồn tại hoặc thuộc event khác | `422 VALIDATION_FAILED` tại `schedules.i.id` |
| 6 | Lịch cuối không hợp lệ | `422` tại `schedules.i.date` / `.start_time` / `.end_time` (xem quy tắc lịch bên dưới) |
| 7 | Buổi giữ lại có `capacity` < số lượt đang đăng ký | `409 CAPACITY_BELOW_ACTIVE_REGISTRATIONS` |
| 8 | Yêu cầu bỏ buổi còn lượt đang đăng ký | `409 SCHEDULE_HAS_ACTIVE_REGISTRATIONS` |
| 9 | Còn lại | `200`, ghi, tăng `version` đúng một lần, trả chi tiết |

**Quy tắc lịch khi sửa:**
- Gửi `schedules` nghĩa là đó là **toàn bộ danh sách sẽ còn lại**. Buổi hiện có gửi `id` và đầy đủ trường; buổi mới bỏ `id`. Khi tạo, mọi buổi bỏ `id`. Bỏ một ID hiện có khỏi danh sách = yêu cầu xóa buổi đó. `i` là chỉ số từ 0 trong request.
- Lịch cuối phải: có 1–30 buổi; mỗi ngày một buổi; `start_time` sau `now`; `end_time` sau `start_time` trong cùng ngày. Ngày trùng báo lỗi tại `errors["schedules.i.date"]` cho **mỗi mục trùng sau mục đầu**, theo thứ tự request.
- Buổi **không còn lượt đang đăng ký**: đổi tự do ngày/giờ/địa điểm/sức chứa hoặc xóa (xóa kèm các bản ghi đã hủy của buổi đó).
- Buổi **còn lượt đang đăng ký**: đổi ngày/giờ/địa điểm/sức chứa; giữ `id` và các lượt. `capacity` bằng số lượt là hợp lệ (buổi chuyển `dong_dang_ky`). Tăng sức chứa hoặc có người hủy thì buổi mở lại khi chưa tới giờ bắt đầu.
- Mỗi lần sửa thành công **luôn tăng `version`** (không có nhánh "dữ liệu y hệt giữ phiên bản", xem `PHAM-VI.md`). Ảnh thay/xóa cũng tăng.

### 3.4 Hủy sự kiện — `PATCH /events/{event}` với đúng `{"status":"da_huy"}`

| # | Điều kiện | Kết quả |
|---|---|---|
| 1 | Không phải chủ | `403 FORBIDDEN` |
| 2 | Event đã hủy | `200`, giữ `cancelled_at` và `version` (kể cả sau giờ tổ chức cũ) |
| 3 | `now >= start` của buổi đầu | `409 EVENT_ALREADY_STARTED` |
| 4 | Còn lại | `200`, ghi `cancelled_at = now`, tăng `version` |

Sau khi hủy: chặn đăng ký mới và chỉnh sửa; **giữ nguyên** các lượt đang đăng ký; người dùng vẫn tự hủy lượt được (bảng 3.2).

### 3.5 Xóa sự kiện — `DELETE /events/{event}`

| # | Điều kiện | Kết quả |
|---|---|---|
| 1 | Không phải chủ | `403 FORBIDDEN` |
| 2 | Event chưa hủy | `409 EVENT_NOT_CANCELLED` |
| 3 | Còn người đang đăng ký ở bất kỳ buổi nào | `409 EVENT_HAS_ACTIVE_REGISTRATIONS` |
| 4 | Còn lại | `200`, `data:null`: xóa các lượt đã hủy → các buổi → event trong một transaction; sau commit dọn ảnh bìa (và cache nếu có) |

DELETE lặp sau khi đã xóa: `404 NOT_FOUND`.

### 3.6 Xem danh sách người đăng ký — `GET /schedules/{schedule}/registrations`

`404` nếu buổi không tồn tại → `403` nếu không phải chủ → `200`.

### 3.7 Quy tắc `version`

- Số nguyên dương, mặc định 1, lưu ở `events.version`. Chi tiết trả `version`; Flutter tự gửi lại khi lưu form; người dùng không nhập.
- **Tăng đúng một lần** trong transaction khi: sửa thành công (3.3) hoặc hủy lần đầu (3.4).
- **Giữ nguyên** khi: hủy event lặp, đăng ký, hủy lượt, đăng ký lại.

### 3.8 Cờ thao tác (suy ra theo tài khoản và `now`)

- Cấp event (chi tiết và `/me/events`): `can_edit` đúng khi là chủ và qua được bảng 3.3 dòng 3–4; `can_cancel_event` đúng khi là chủ và qua được 3.4 dòng 3; `can_delete` đúng khi là chủ, event đã hủy và mọi buổi không còn lượt đang đăng ký.
- Cấp buổi (trong `schedules`): `can_register` đúng khi người gọi không phải chủ, không có lượt đang đăng ký ở buổi đó và qua được 3.1 dòng 3–5; `can_cancel_registration` đúng khi có lượt đang đăng ký và qua được 3.2 dòng 3.
- Cờ chỉ để Flutter bật/tắt nút. API ghi **luôn kiểm tra lại theo bảng** kể cả khi cờ là `false` (ví dụ yêu cầu gửi lại vẫn có thể trả `200`).

### 3.9 Quyết định nghiệp vụ có chủ ý

| Quyết định | Lý do |
|---|---|
| Sau giờ bắt đầu của buổi đầu, **không sửa được gì** (kể cả mô tả) | Đơn giản hóa kiểm tra; muốn đổi thì hủy (nếu còn cho phép) hoặc tạo mới. Ghi nhận là hạn chế đã biết. |
| Event đã hủy mà còn người chưa hủy lượt thì chủ **chưa xóa được** | Tránh mất dữ liệu người đăng ký; không có chức năng buộc hủy hàng loạt trong phạm vi này. |
| Email người tạo hiển thị cho mọi tài khoản đã đăng nhập | Để người tham gia liên hệ. Ghi rõ trong README. |
| Tìm kiếm **không phân biệt dấu** ("su kien" khớp "sự kiện") | Hệ quả của collation `utf8mb4_unicode_ci`; thuận tiện cho người dùng Việt. Ghi rõ trong README. |
| Buổi đại diện ở thẻ Khám phá có thể là buổi đã đầy trong khi event vẫn `mo_dang_ky` (vì buổi khác còn chỗ) | Trạng thái ở cấp event; Flutter hiển thị theo `status` của event. |
| Tối đa 30 buổi mỗi sự kiện | Chặn payload quá lớn. |

## 4. Trạng thái và thời gian

- Múi giờ nghiệp vụ `Asia/Ho_Chi_Minh`. Lịch lưu bằng `DATE` và `TIME` theo giờ Việt Nam. Timestamp hệ thống (`registered_at`, `cancelled_at`, `created_at`, `updated_at`, `expires_at` của token) lưu **UTC**; đặt múi giờ kết nối MariaDB là UTC.
- API: ngày `DD-MM-YYYY`, giờ `HH:mm:ss`. Timestamp đổi sang giờ Việt Nam và trả `DD-MM-YYYY HH:mm:ss`; vắng mặt trả `null`. Parse nghiêm ngặt ngày thật và giờ hợp lệ (ví dụ `31-02-2026` là lỗi). Chuyển sang `YYYY-MM-DD` ở tầng dữ liệu.
- Tạo **một** nơi tính thời gian (ví dụ lớp `BusinessClock`) trả `now` theo giờ Việt Nam và datetime bắt đầu/kết thúc của buổi. SQL so sánh bằng **tham số `now` truyền từ PHP**, không dùng `NOW()` của MariaDB (tránh lệch múi giờ giữa máy chủ và CSDL).
- **ScheduleStatus** (xét lần lượt): `da_ket_thuc` khi `now >= end`; `dang_dien_ra` khi `now >= start`; `dong_dang_ky` khi đã đủ chỗ; còn lại `mo_dang_ky`. Event đã hủy thì trạng thái buổi vẫn phản ánh lịch và số chỗ.
- **EventStatus** (xét lần lượt): `da_huy` khi có `events.cancelled_at`; `mo_dang_ky` khi có buổi `mo_dang_ky`; `da_ket_thuc` khi mọi buổi đã kết thúc; còn lại `dong_dang_ky` (gồm trường hợp buổi cuối đang diễn ra và không còn buổi mở).
- **RegistrationStatus**: `da_dang_ky` khi `cancelled_at IS NULL`, ngược lại `da_huy`.
- `registered_count` = số lượt đang đăng ký; `remaining_slots` = `capacity - registered_count`. Hủy sự kiện không đổi các bản ghi đăng ký.
- Nhãn hiển thị (Flutter tự ánh xạ): **Mở đăng ký**, **Đóng đăng ký**, **Đang diễn ra**, **Đã kết thúc**, **Đã hủy**; lượt cá nhân: **Đã đăng ký**, **Đã hủy đăng ký**.
- **Một nơi định nghĩa quy tắc trạng thái**: dùng cùng tiêu chí trong SQL (scope/biểu thức dùng chung) và trong Service/Resource. Có ít nhất một test đối chiếu danh sách và chi tiết tại ranh giới giờ.

## 5. CSDL, transaction, kiến trúc

### 5.1 Bảng

| Bảng | Trường và ràng buộc chính |
|---|---|
| `users` | `id` PK, `full_name`, `email UNIQUE`, `password` (băm), `role` mặc định `user`, `avatar_url` và `address` nullable, timestamps. |
| `events` | `id` PK, `creator_id` FK → `users.id`, `title`, `description`, `image_url` và `cancelled_at` nullable, `version` nguyên dương mặc định 1, timestamps. |
| `schedules` | `id` PK, `event_id` FK → `events.id`, `date`, `start_time`, `end_time`, `location`, `capacity`, timestamps, `UNIQUE(event_id, date)`. |
| `registrations` | `id` PK, `user_id` FK → `users.id`, `schedule_id` FK → `schedules.id`, `registered_at`, `cancelled_at` nullable, timestamps, `UNIQUE(user_id, schedule_id)`. |
| `personal_access_tokens` | Do Sanctum quản lý. |

- FK dùng `ON DELETE RESTRICT`. Service xóa theo thứ tự: lượt đã hủy → buổi → event.
- Chỉ mục: `(schedule_id, cancelled_at)` cho đếm lượt; `registrations(user_id, cancelled_at)` cho danh sách cá nhân; `events(creator_id, created_at)`; thêm theo truy vấn thực tế.
- Đếm theo nhóm khi đọc nhiều buổi để tránh N+1 (eager loading + `withCount`/truy vấn nhóm).

### 5.2 Transaction và khóa

- **Thứ tự khóa** cho mọi thao tác ghi có thể xung đột: khóa hàng `events` trước bằng `lockForUpdate()`, rồi khóa các buổi liên quan **theo ID tăng dần**. Sửa/hủy/xóa event khóa mọi buổi của event. Đăng ký/hủy lượt khóa buổi đích.
- Route chỉ có ID buổi: được tra `event_id` ngoài transaction để định vị, rồi **kiểm tra lại** sự tồn tại và quan hệ sau khi có khóa; mất thì `404`.
- Service đọc lại dữ liệu từ các dòng đã khóa để kiểm tra quyền, tồn tại, `version` và điều kiện. Không tin dữ liệu nạp từ route/FormRequest ngoài việc định vị. Truy vấn đếm lượt thực hiện **sau** khi có đủ khóa.
- Dùng `DB::transaction($callback, 3)` để retry khi deadlock. **Lấy `now` và kiểm tra điều kiện bên trong callback**, nên mỗi lần thử tự dùng mốc mới. Không cần cơ chế retry tự viết.
- Email trùng: bắt `QueryException` đúng mã trùng khóa của `UNIQUE(email)` rồi trả `422` tại `email`; lỗi CSDL khác đi qua bộ xử lý lỗi chung.
- Đổi ngày giữa các buổi (ví dụ hoán đổi 25-11 và 26-11) phải qua **ngày tạm**: validate toàn bộ kết quả cuối trước khi ghi → chuyển các buổi đổi ngày sang ngày tạm kiểu `DATE`, khác nhau và không trùng ngày đang có/ngày đích trong event → gán ngày đích và cập nhật các trường khác → thêm buổi mới. Giữ `id` và FK. Ngày tạm chỉ tồn tại trong transaction. Lỗi bất kỳ bước nào thì rollback toàn bộ.

### 5.3 Kiến trúc

| Vị trí | Trách nhiệm |
|---|---|
| `routes/api.php` | Nhóm route `v1`, middleware Sanctum và throttle. |
| `app/Http/Controllers/Api/V1` | `AuthController`, `ProfileController`, `EventController`, `RegistrationController`. Mỏng: nhận request, gọi Policy/Service, trả Resource. |
| `app/Http/Requests/V1` | Kiểm tra và chuẩn hóa cấu trúc input, gồm `schedules` lồng. Có thể gọi Policy trong `authorize()`. Quyền và điều kiện nghiệp vụ trên dữ liệu đã khóa kiểm tra ở Service. |
| `app/Policies` | Chủ sở hữu, quyền xem danh sách đăng ký. |
| `app/Services` | `AuthService`, `EventService` (transaction tạo/sửa/hủy/xóa, ảnh), `RegistrationService` (transaction ghi lượt). Chỉ tách thêm khi logic đủ lớn. |
| `app/Models`, `app/Enums` | Quan hệ, cast, scope; enum `UserRole`, `RegistrationStatus`, `ScheduleStatus`, `EventStatus`. |
| `app/Http/Resources/V1` | `UserResource`, `EventResource`, `ScheduleResource`, `RegistrationResource` và phản hồi danh sách; dùng dữ liệu đã nạp. |
| `bootstrap/app.php` | Chuẩn hóa phản hồi lỗi API (kể cả lỗi trước Controller): `401`, `403`, `404`, `413`, `422`, `429`, `500`. |
| `database`, `tests/Feature` | Migration, seed, feature test theo nhóm chức năng. |

## 6. Hợp đồng HTTP

Tiền tố `/api/v1`. Client gửi `Accept: application/json`. Chỉ `POST /register` và `POST /login` công khai; còn lại dùng `Authorization: Bearer` và `auth:sanctum`. Ảnh được phục vụ công khai riêng (mục 7.2).

| Method và đường dẫn | Request | Thành công và `data` |
|---|---|---|
| `POST /register` | `full_name`, `email`, `password`, `password_confirmation` | `201`, hồ sơ |
| `POST /login` | `email`, `password` | `200`, `{token, token_type, expires_at, user}`; `token_type` là `Bearer`; `expires_at` theo định dạng timestamp ở mục 4 |
| `POST /logout` | Body rỗng | `200`, `null` |
| `GET /me` | — | `200`, hồ sơ |
| `PATCH /me` (JSON) hoặc `POST /me` (multipart, có thể kèm `_method=PATCH`) | `full_name`, `address`, `avatar`, `remove_avatar` | `200`, hồ sơ |
| `GET /events` | `q`, `status`, `start_date`, `end_date`, `page` | `200`, danh sách thẻ phân trang |
| `GET /events/{event}` | — | `200`, chi tiết |
| `POST /events` | `title`, `description`, `schedules`, tùy chọn `image`. JSON khi không có file, multipart khi có file | `201`, chi tiết |
| `PATCH /events/{event}` (JSON) hoặc `POST /events/{event}` (multipart, có thể kèm `_method=PATCH`) | Sửa: `version` + trường được phép. Hủy: PATCH JSON đúng `{"status":"da_huy"}` | `200`, chi tiết |
| `DELETE /events/{event}` | Body rỗng | `200`, `null` |
| `GET /me/events` | `page` | `200`, danh sách thẻ cá nhân, phân trang theo sự kiện |
| `GET /me/registrations` | `page` | `200`, danh sách nhóm theo event (các buổi còn lượt của người gọi), phân trang theo sự kiện |
| `POST /schedules/{schedule}/registration` | Body rỗng | `201` hoặc `200`, lượt cá nhân |
| `PATCH /schedules/{schedule}/registration` | PATCH JSON đúng `{"status":"da_huy"}` | `200`, lượt cá nhân |
| `GET /schedules/{schedule}/registrations` | `page` | `200`, danh sách người đăng ký; `meta.total` = tổng số người đang đăng ký buổi này |

### 6.1 Kiểm tra dữ liệu và phản hồi

- Payload ghi và từng buổi chỉ nhận **trường được phép**; trường lạ (gồm `role`, `creator_id`, `user_id`, `cancelled_at`) trả `422`.
- Payload hủy (event hoặc lượt) chỉ nhận đúng một trường `status = da_huy`. Thiếu/sai `status` khi hủy lượt, thêm trường thừa, hoặc gửi `status` trong request **multipart** (kể cả có `_method=PATCH`) trả `422 VALIDATION_FAILED`. PATCH JSON event có `status` thì xử lý theo 3.4.
- Cập nhật hồ sơ nhận ít nhất một trong `full_name`, `address`, `avatar`, `remove_avatar`. Trường bỏ qua giữ nguyên. Chỉ dùng `_method=PATCH` để chuyển phương thức trong POST multipart.
- Thành công thông thường: `{"data": ...}`. Danh sách phân trang: `data` (mảng), `meta`, `links` **cùng cấp**. `meta` gồm `current_page`, `per_page`, `last_page`, `total` (số nguyên, tính sau lọc theo đơn vị phân trang của route). `links` gồm `first`, `last`, `prev`, `next`, giữ tham số lọc; `prev`/`next` là `null` khi không có.
- Kích thước trang 20. Bỏ `page` thì dùng trang 1. `page` phải là số nguyên dương, sai trả `422` tại `errors.page`. Danh sách rỗng: `last_page=1`, `total=0`. Trang vượt `last_page`: `200`, `data:[]`, `meta.current_page` = trang yêu cầu, `links.prev`/`links.next` = `null`, `first`/`last` vẫn trỏ trang đầu/cuối.
- **Hồ sơ**: `id`, `full_name`, `email`, `role`, `avatar_url`, `address` (hai trường sau có thể `null`). Dùng chung cho register, `/me`, cập nhật `/me`, `data.user` của login.
- **Lượt cá nhân**: `id`, `schedule_id`, `status`, `registered_at`, `cancelled_at`.
- **Dòng người đăng ký**: `id` (ID lượt), `user` (`id`, `full_name`, `email`), `registered_at` cùng cấp với `user`.
- **Thông tin chung của event**: `id`, `title`, `image_url`, `status`, `created_at`, `cancelled_at`. **Thẻ Khám phá** thêm `representative_schedule` (`id`, `date`, `start_time`, `end_time`, `location`). **Chi tiết** thêm `description`, `creator` (`id`, `full_name`, `email`, `avatar_url`), `version`, `updated_at`, `schedules`, `can_edit`, `can_cancel_event`, `can_delete`. `/me/events` và `/me/registrations` dùng thông tin chung kèm `schedules`; `/me/events` thêm ba cờ cấp event. Các buổi trong một event xếp ngày tăng dần.
- **Buổi**: `id`, `date`, `start_time`, `end_time`, `location`, `capacity`, `registered_count`, `remaining_slots`, `status`. Trong chi tiết và danh sách cá nhân thêm `my_registration` (`null` nếu chưa có bản ghi; là bản ghi của người dùng kể cả khi đã hủy), `can_register`, `can_cancel_registration`. `/me/registrations` chỉ chọn các buổi người dùng chưa hủy.
- ID, `capacity`, số đếm, `version` là số nguyên JSON; cờ là boolean JSON. API **không** trả mật khẩu, hash token, đường dẫn lưu ảnh nội bộ.

### 6.2 Tìm kiếm, lọc, sắp xếp

- `q`: cắt khoảng trắng, ≤255 ký tự, rỗng sau chuẩn hóa = không lọc. Tìm chuỗi con, không phân biệt hoa thường, trong `title`, `description` hoặc `schedules.location`. Escape `\`, `%`, `_` để tìm theo nghĩa đen (`LIKE ... ESCAPE`).
- `status`: một mã EventStatus. Bỏ qua thì dùng phạm vi UC04. Mọi tài khoản đã đăng nhập được lọc `da_huy` và `da_ket_thuc`.
- `start_date`, `end_date`: `DD-MM-YYYY`, một hoặc cả hai đầu, lấy cả ngày đầu và ngày cuối; có cả hai thì `start_date <= end_date`. Event khớp khi có **ít nhất một buổi** trong khoảng.
- Các bộ lọc kết hợp bằng AND. Mỗi event xuất hiện đúng một lần; phân trang sau lọc.
- **Buổi đại diện và thứ tự** (chọn từ toàn bộ lịch của event):
  - Mặc định và lọc `mo_dang_ky`/`dong_dang_ky`: buổi chưa kết thúc có giờ bắt đầu sớm nhất (gồm buổi đang diễn ra); sắp theo giờ bắt đầu tăng dần, rồi ID event tăng dần.
  - `da_ket_thuc`: buổi cuối; sắp theo thời điểm kết thúc giảm dần, rồi ID event giảm dần.
  - `da_huy`: buổi đầu theo lịch cũ; sắp theo `cancelled_at` giảm dần, rồi ID event giảm dần.
- `/me/events`: `created_at` giảm dần, rồi ID event giảm dần. `/me/registrations`: theo `MAX(registered_at)` của các lượt chưa hủy giảm dần, rồi ID event giảm dần. Danh sách người đăng ký theo buổi: `registered_at` giảm dần, rồi ID lượt giảm dần.

## 7. Môi trường, ảnh, xác thực

### 7.1 Chạy local (chính) và deploy (dự phòng)

Cùng một mã nguồn phải chạy được ở cả hai nơi **chỉ bằng đổi `.env`**.

| Hạng mục | Local demo | Deploy |
|---|---|---|
| Chạy | `php artisan serve --host=0.0.0.0` hoặc Apache của XAMPP | Apache/Nginx + PHP-FPM, `public/` làm document root |
| `APP_URL` | Emulator Android: `http://10.0.2.2:8000`; máy thật: `http://<IP-LAN>:8000` | URL thật, **ưu tiên HTTPS** (Android mặc định chặn HTTP thường ở bản mới; nếu phải dùng HTTP, cấu hình cleartext ở app Flutter) |
| Ảnh | `php artisan storage:link` | Như local; nếu hosting không cho symlink, ghi cách xử lý trong README |
| Cache/session | `CACHE_STORE=file` | `file` hoặc `database`; **không** bắt buộc Redis |
| Queue | Không dùng (đồng bộ) | Không dùng |
| Scheduler | Chạy tay hoặc `php artisan schedule:work` | Cron `* * * * * php artisan schedule:run` (chỉ cần cho dọn token) |
| Debug | `APP_DEBUG=true` được | `APP_DEBUG=false` bắt buộc (không lộ chi tiết lỗi) |

- **Không hard-code** host, URL, đường dẫn tuyệt đối. Mọi URL ảnh dựng từ cấu hình disk và `APP_URL`.
- Cập nhật `.env.example` cho: `APP_URL`, `APP_TIMEZONE=UTC`, `DB_*`, `CACHE_STORE`, `FILESYSTEM_DISK`/`IMAGE_DISK`, `SANCTUM_*`, các giới hạn rate limit.
- README ghi: giới hạn body (`upload_max_filesize`, `post_max_size` ≥ 8M để ảnh vừa vượt 5 MB vẫn tới được Laravel; `client_max_body_size` nếu dùng Nginx), host ảnh dùng trên Android và cách đổi khi chuyển từ local sang deploy.

### 7.2 Ảnh (bìa sự kiện, avatar)

- Nhận JPG, PNG, WebP; kiểm tra loại theo **nội dung**; tối đa **5 MB (5.120 KiB)** mỗi file. File sai loại hoặc quá lớn: `422 VALIDATION_FAILED` tại `image` hoặc `avatar`. Cả body vượt giới hạn nhận: `413 PAYLOAD_TOO_LARGE` (nếu máy chủ HTTP chặn trước Laravel thì Flutter xử lý theo mã HTTP `413`).
- Tên phần file: `image` (event), `avatar` (hồ sơ). Flutter để thư viện đặt multipart boundary.
- Giữ ảnh khi bỏ file và không bật cờ xóa; gửi file để thay; bật `remove_image`/`remove_avatar` để xóa. File mới **cùng** cờ xóa bật: `422`. Cờ multipart dùng `1`/`0`, cờ JSON dùng boolean.
- Dùng public disk cấu hình được. CSDL lưu **đường dẫn tương đối**; API trả **URL HTTP(S) tuyệt đối** công khai (GET không cần Bearer). Chưa có ảnh hoặc đã xóa trả `null`. Tên file do server tạo, riêng cho mỗi lần tải.
- `schedules` trong multipart: **đúng một trường văn bản** chứa JSON của toàn bộ danh sách, ví dụ `[{"id":12,"date":"25-11-2026","start_time":"09:00:00","end_time":"11:00:00","location":"Hội trường A","capacity":100}]`. Giải mã một lần, kiểm tra là danh sách của các object; lỗi, `null` hoặc object thay danh sách trả `422` tại `schedules`. `id`, `capacity`, `version` chuẩn hóa về số nguyên trước khi validate.
- **Vòng đời file (rút gọn):**
  1. Xác thực và kiểm tra quyền **trước** khi ghi file.
  2. Ghi file mới một lần, ngoài vòng retry transaction, **trước** khi ghi tham chiếu vào CSDL. Ghi thất bại (ném lỗi hoặc trả `false`) thì dừng.
  3. Transaction thất bại sau khi đã ghi file: xóa file mới trong `try/catch`; lỗi dọn thì chỉ ghi log và giữ lỗi gốc.
  4. Sau commit khi thay/xóa ảnh hoặc xóa event: xóa file cũ (lấy đường dẫn từ dòng đã khóa) trong `try/catch`; lỗi thì ghi log và **vẫn trả thành công**.
  5. Nếu có thêm bước vô hiệu cache (mục 9) thì hai bước độc lập, lỗi bước này không chặn bước kia.

### 7.3 Xác thực và giới hạn tốc độ

- Laravel Validation và Hash cho luồng tài khoản. Token Sanctum: `createToken('mobile', ['*'], now()->addDays(30))`. `data.expires_at` lấy từ `expires_at` của chính token vừa tạo, đổi sang giờ Việt Nam theo mục 4. Để Sanctum tự kiểm tra hạn từ cột `expires_at`. Yêu cầu: trước mốc hạn ≥1 giây token còn hiệu lực, sau mốc ≥1 giây trả `401 UNAUTHENTICATED`. Hành vi đúng tại giây trùng mốc **không bắt buộc**; nếu Sanctum xử lý khác kỳ vọng, ghi vào README thay vì viết Guard riêng.
- Đăng xuất thu hồi token hiện tại. Flutter lưu token trong bộ lưu trữ bảo mật.
- Dọn token hết hạn: lên lịch `sanctum:prune-expired --hours=24` hằng ngày trong `routes/console.php`; README nêu cách chạy tay khi demo local.
- **Giới hạn chung**: 60 request/phút, theo user ID đã xác thực, theo IP cho route công khai. Dùng chung bucket qua các route; các biến thể update dùng cùng giới hạn.
- **Giới hạn đăng nhập**: dùng `RateLimiter`, khóa theo cặp `email chuẩn hóa|IP`, cửa sổ 60 giây, tối đa **10 lần sai**. Validate định dạng trước; request sai định dạng trả `422` và **không** tính lần sai. Chỉ tăng bộ đếm khi sai thông tin đăng nhập (lần sai thứ 10 vẫn trả `422 INVALID_CREDENTIALS`); request đăng nhập hợp lệ kế tiếp trong cửa sổ trả `429 TOO_MANY_REQUESTS` kèm `Retry-After` (giây). Đăng nhập thành công trước ngưỡng thì xóa bộ đếm. Cho cấu hình được ngưỡng và cửa sổ qua `.env`. Không bắt buộc nguyên tử khi nhiều login đồng thời cùng cặp (xem `PHAM-VI.md`).

## 8. Mã lỗi

Lỗi trả `code` ổn định và `message` tiếng Việt. Lỗi từng trường thêm `errors` ánh xạ tên trường → danh sách thông báo, ví dụ `errors["schedules.0.capacity"]`.

| HTTP | `code` và điều kiện |
|---|---|
| `401` | `UNAUTHENTICATED`: thiếu token hoặc token không còn hiệu lực |
| `403` | `FORBIDDEN`: không phải chủ ở thao tác dành cho chủ, hoặc chủ tự đăng ký |
| `404` | `NOT_FOUND`: tài nguyên theo route không tồn tại hoặc đã xóa; DELETE lặp sau khi xóa; hủy lượt ở buổi chưa từng đăng ký. (ID buổi sai trong payload sửa là lỗi validation `422`) |
| `409` | `EVENT_VERSION_CONFLICT`, `EVENT_CANCELLED`, `EVENT_ALREADY_STARTED`, `SCHEDULE_ALREADY_STARTED`, `SCHEDULE_FULL`, `SCHEDULE_HAS_ACTIVE_REGISTRATIONS`, `CAPACITY_BELOW_ACTIVE_REGISTRATIONS`, `EVENT_NOT_CANCELLED`, `EVENT_HAS_ACTIVE_REGISTRATIONS` — điều kiện chính xác ở **mục 3** |
| `413` | `PAYLOAD_TOO_LARGE`: body vượt giới hạn nhận và lớp xử lý còn trả JSON được |
| `422` | `VALIDATION_FAILED`: dữ liệu không hợp lệ (email trùng, payload hủy sai dạng, ngày không tồn tại hoặc trùng, `page` sai, ảnh vượt giới hạn ứng dụng). `INVALID_CREDENTIALS`: đăng nhập sai, thông báo chung |
| `429` | `TOO_MANY_REQUESTS` kèm `Retry-After` |
| `500` | `INTERNAL_ERROR`: không trả chi tiết nội bộ |

## 9. Cache chi tiết — **Mở rộng** (không làm nếu chưa có xác nhận)

Mặc định **không cache**; chi tiết đọc thẳng CSDL bằng eager loading. Chỉ làm khi tôi yêu cầu, theo thiết kế sau:

- Khóa `v1:events:{id}:details`, TTL 60 giây; chỉ cache phần dùng chung (tiêu đề, mô tả, ảnh, lịch tĩnh). Mỗi lần đọc luôn đọc `version` và trạng thái hủy từ MariaDB trước; chỉ dùng cache khi `version` khớp. Event đã xóa trả `404`.
- Số chỗ, lượt cá nhân, cờ và trạng thái luôn tính mới (đăng ký/hủy không đổi `version`).
- Vô hiệu cache sau commit khi sửa, hủy lần đầu hoặc xóa event; lỗi vô hiệu cache chỉ ghi log.
- Đo số truy vấn/thời gian lúc cache lạnh và ấm; nếu không giảm đáng kể thì chỉ cache phần mô tả chung.

## 10. Dữ liệu seed cho demo

- `DatabaseSeeder` chạy được ở mọi môi trường; `DemoSeeder` tạo dữ liệu demo và **tính ngày theo thời điểm chạy** (ngày/giờ tương đối so với `now`) để demo đúng vào bất kỳ ngày nào. Chạy lại ngay trước buổi demo bằng `php artisan migrate:fresh --seed`.
- Tài khoản mẫu (mật khẩu chung `password123`): `owner@eventhub.test` (chủ sự kiện), `user1@eventhub.test`, `user2@eventhub.test`.
- Sự kiện mẫu (do `owner` tạo) bao phủ các trạng thái: (a) nhiều buổi, còn chỗ, **mở đăng ký**; (b) buổi **đủ chỗ** (sức chứa 1, đã có 1 lượt); (c) **đang diễn ra**; (d) **đã kết thúc**; (e) **đã hủy** nhưng còn lượt đang đăng ký; (f) **đã hủy**, không còn lượt (xóa được). Một vài lượt đăng ký của `user1`, `user2` (gồm một lượt đã hủy).
- Ảnh mẫu đặt trong `database/seeders/images/` (2–3 file nhỏ), seeder sao chép vào public disk. Seeder ghi trực tiếp vào CSDL nên bỏ qua ràng buộc "giờ bắt đầu sau `now`" của luồng tạo.

## 11. Kịch bản nghiệm thu

Giữ nguyên đánh số N1–N14 để đối chiếu với báo cáo. Cột "Mức" lấy từ `PHAM-VI.md`.

| ID | Nội dung kiểm tra | GĐ | Mức |
|---|---|---|---|
| N1 | Email trùng khác hoa/thường; hai yêu cầu tạo cùng email (đồng thời, trên MariaDB thật). Đăng nhập sai; khôi phục phiên bằng `/me`; logout thu hồi đúng token. `data.expires_at` = 30 ngày kể từ lúc cấp, đúng định dạng mục 4; `/me` trả `200` trước mốc và `401` sau mốc. Hồ sơ giữ/thay/xóa avatar; từ chối tự gán role hoặc sửa email. | 2 | Lõi |
| N2 | A tạo hai buổi khác ngày và sức chứa; từ chối ngày trùng trong cùng event; cho phép hai event cùng ngày. B tìm theo tên, xem ảnh, đăng ký hai buổi độc lập. Hai POST tạo event hợp lệ giống nhau trả hai `201` với hai ID khác nhau. | 3–4 | Lõi |
| N3 | Bảng 3.1 và 3.2: đăng ký chỗ cuối rồi gửi lại (`200`, giữ ID và `registered_at`); gửi lại sau khi buổi bắt đầu; gửi lại trong event đã hủy; hủy một buổi vẫn giữ buổi kia; hủy lặp sau ranh giới giờ trả `200` giữ mốc; đăng ký lại sau hủy (`200`, giữ ID, đổi `registered_at`, `cancelled_at=null`); đăng ký lại ở event đã hủy trả `409 EVENT_CANCELLED`; hủy khi chưa có lượt trả `404`. | 4 | Lõi |
| N4 | Người khác sửa/hủy/xóa/xem email người đăng ký nhận `403`; chủ tự đăng ký nhận `403`. Hai người cùng lọc `da_huy` và mở chi tiết: buổi còn chỗ vẫn `mo_dang_ky`, `can_register` cả hai là `false`, `can_cancel_registration` chỉ bật cho người còn lượt. | 4 | Lõi |
| N5 | Sửa lịch của buổi còn người đăng ký: giữ ID và lượt, lịch mới hiện khi tải lại. Ngày trùng → `422` tại `schedules.i.date`; ID sai/lặp → `422` tại `schedules.i.id`; danh sách rỗng/`null` → `422` tại `schedules`. Xóa buổi còn lượt → `409 SCHEDULE_HAS_ACTIVE_REGISTRATIONS`; giảm sức chứa dưới số lượt → `409 CAPACITY_BELOW_ACTIVE_REGISTRATIONS`; sức chứa bằng số lượt → buổi đóng đăng ký; tăng sức chứa/hủy lượt → mở lại. Lỗi một buổi giữ nguyên toàn bộ dữ liệu cũ. (Dùng fixture `registrations` ở GĐ3; xác nhận lại ở GĐ4.) | 3–4 | Lõi |
| N6 | Hai form cùng `version`: lần đầu thêm buổi, form cũ nhận `409 EVENT_VERSION_CONFLICT` (kể cả khi form chứa buổi đã xóa hoặc event vừa hủy). Phiên bản hiện hành sửa event đã hủy → `409 EVENT_CANCELLED`. Sửa thành công và hủy lần đầu tăng `version` đúng một lần; hủy lặp, đăng ký, hủy lượt giữ `version`. | 3–4 | Lõi |
| N7 | Dùng `Carbon::setTestNow`: trước/đúng/sau giờ bắt đầu và kết thúc. Đúng giờ bắt đầu: đăng ký mới và hủy lượt (event chưa hủy) → `409 SCHEDULE_ALREADY_STARTED`; sửa và hủy event lần đầu → `409 EVENT_ALREADY_STARTED`. Buổi đầu đầy nhưng buổi sau còn chỗ; buổi cuối đang diễn ra; mọi buổi đã kết thúc. Giờ bắt đầu ≤ `now` hoặc giờ kết thúc sai → `422` tại trường giờ tương ứng. Một test qua ranh giới ngày/tháng/năm (ví dụ 31-12 23:59 giờ Việt Nam so với UTC). Test đối chiếu danh sách và chi tiết tại ranh giới giờ. | 3–4 | Lõi |
| N8 | Bảng 3.4 và 3.5: xóa event chưa hủy → `409 EVENT_NOT_CANCELLED`; hủy lần đầu, hủy lặp giữ `cancelled_at` và `version`; sau hủy chặn đăng ký mới và sửa, giữ lượt hiện hành, cho người dùng hủy lượt sau giờ cũ; xóa khi còn lượt → `409 EVENT_HAS_ACTIVE_REGISTRATIONS`; sau khi mọi người hủy, xóa thành công `200`/`data:null`, buổi và lượt đã hủy bị xóa, ảnh được dọn; DELETE lặp, đọc chi tiết hoặc đăng ký vào buổi đã xóa → `404`. | 4 | Lõi |
| N9 | Xóa buổi chỉ còn lượt đã hủy; bỏ buổi rồi thêm buổi khác cùng ngày; hoán đổi hai ngày (giữ ID, không còn ngày tạm); giả lập lỗi giữa hai lượt cập nhật và xác nhận rollback. | 3 | Lõi |
| N10 | Đồng thời trên MariaDB thật (xem `AGENTS.md` mục 6). **Lõi:** (C1) hai tài khoản tranh chỗ cuối → một `201`, một `409 SCHEDULE_FULL`; (C2) hai POST của cùng tài khoản cùng buổi → một `201`, một `200` cùng ID và `registered_at`, đúng một dòng; (C3) hai lần sửa cùng `version` đều hợp lệ → một `200`, một `409 EVENT_VERSION_CONFLICT`. **Mở rộng:** (C4) đăng ký vs xóa buổi/giảm sức chứa/hủy event, cả hai thứ tự; (C5) DELETE event vs người cuối hủy lượt; (C6) yêu cầu chờ khóa qua giờ bắt đầu dùng `now` mới. | 4 | C1–C3 Lõi; C4–C6 Mở rộng |
| N11 | Tên trường, kiểu, `null` đúng mục 6, gồm `id` dòng đăng ký và hồ sơ thống nhất giữa register/login/`/me`. Enum và cờ. `data`/`meta`/`links` cùng cấp; kích thước 20; link giữ bộ lọc; `page` sai → `422`; trang vượt phạm vi và danh sách rỗng đúng metadata. Phạm vi Khám phá, thứ tự ổn định, ngày không tồn tại, tìm `%` và `_` theo nghĩa đen. | 2–4 | Lõi |
| N12 | PATCH JSON và POST multipart (có/không `_method=PATCH`) qua HTTP thật: cùng quyền và validation; từ chối hủy qua multipart; PATCH hủy có trường thừa → `422`. `schedules` hỏng/`null`/object/phần tử sai dạng. Ảnh sai loại, ảnh vừa vượt 5 MB → `422` đúng trường; body vượt giới hạn → `413`; ảnh mới kèm cờ xóa → `422`. Rollback sau khi ghi file thì file mới được dọn. Tải ảnh bìa/avatar bằng GET không Bearer; chi tiết và hồ sơ thiếu token → `401`. *(Mô phỏng Storage trả `false`, xóa file cũ lỗi, deadlock: Mở rộng.)* | 2–3 | Lõi (phần mô phỏng lỗi: Mở rộng) |
| N13 | Cache: làm ấm, sửa/hủy/xóa rồi đọc lại; request đọc cũ ghi cache muộn; lỗi vô hiệu cache; đo cache lạnh/ấm. | 5 | Mở rộng |
| N14 | Rate limit: **Lõi** — sai 10 lần rồi lần kế tiếp `429` + `Retry-After`; đăng nhập đúng xóa bộ đếm; lỗi định dạng không tính lần sai; một test giới hạn chung 60/phút. **Mở rộng** — cặp email/IP khác nhau, hết cửa sổ, nhiều route/user/IP, login đồng thời cùng cặp. | 2 | Lõi cơ bản; chi tiết Mở rộng |

Kịch bản đồng thời và kiểm thử UNIQUE/rollback đặc thù phải chạy trên MariaDB thật của dự án. Báo rõ nếu một ca chỉ mới chạy trên môi trường thay thế.

## 12. Giai đoạn triển khai

| GĐ | Công việc | Sản phẩm bàn giao và điều kiện nghiệm thu |
|---|---|---|
| 1. Nền tảng | Đọc workspace; xác nhận phiên bản Laravel/PHP/MariaDB; kiểm tra InnoDB, múi giờ kết nối, mức cô lập; môi trường test (`eventhub_test`); migration các bảng; `BusinessClock`; Enum; envelope phản hồi và bộ xử lý lỗi chung (`bootstrap/app.php`); seed khung. | Báo cáo phiên bản thực tế; `migrate:fresh` chạy được; test mẫu xanh; phần "Hợp đồng chung" (envelope, lỗi, phân trang) trong README. |
| 2. Tài khoản, hồ sơ | Sanctum, token 30 ngày, đăng ký/đăng nhập/đăng xuất/`/me`, Policy, rate limit, avatar. | Trước khi code: bản nháp ví dụ request/response của nhóm route này trong README. Sau: N1, N11 (phần tài khoản), N12 (phần avatar), N14 (Lõi) xanh. |
| 3. Event và lịch | Khám phá, `/me/events`, lọc, chi tiết, tạo/sửa, upload ảnh bìa, `version`, đổi ngày, xóa buổi. Dùng fixture `registrations` nếu API đăng ký chưa có. | Ghi rõ những ca xuyên luồng để hoàn thiện ở GĐ4. N2 (phần tạo), N5, N6, N7, N9, N11, N12 xanh với fixture. |
| 4. Đăng ký, hủy, xóa | Đăng ký, hủy đăng ký, `/me/registrations`, danh sách người đăng ký, hủy event, xóa event. | N3, N4, N8, C1–C3 của N10 xanh; hoàn tất các ca xuyên luồng của N2, N5, N6, N7. |
| 5. Bàn giao | Hồi quy toàn bộ; đối chiếu README với hợp đồng; seed demo; (Mở rộng: cache, N13). | README đủ mục 13; `migrate:fresh --seed` rồi demo chạy trọn UC01–UC17 trên local; checklist demo trong `PHAM-VI.md` đã tích. |

Mỗi giai đoạn kết thúc bằng báo cáo theo mẫu ở `AGENTS.md` mục 9 rồi chờ tôi xác nhận OK.

## 13. README bàn giao

README tiếng Việt, gồm: phiên bản thực tế (Laravel/PHP/MariaDB); lệnh cài đặt, chạy, migrate, seed, test; tài khoản demo; cấu hình Sanctum, rate limit, (cache nếu có), Storage công khai; **bảng chuyển local → deploy** (mục 7.1); host ảnh dùng trên Android; giới hạn body của môi trường; lệnh dọn token; mô tả hợp đồng từng endpoint (payload, trường nullable, mã lỗi, ví dụ JSON và multipart); các quyết định nghiệp vụ có chủ ý (mục 3.9); bảng đối chiếu kết quả với UC01–UC17.

## 14. Quyết định phát sinh

*(Agent ghi vào đây: vấn đề → lựa chọn → lý do, mỗi quyết định một dòng, trong quá trình triển khai.)*

| Giai đoạn | Vấn đề | Lựa chọn | Lý do |
|---|---|---|---|
| | | | |

## 15. Tài liệu đối chiếu

- Laravel 12.x: [Database](https://laravel.com/docs/12.x/database), [Sanctum](https://laravel.com/docs/12.x/sanctum), [API Resources](https://laravel.com/docs/12.x/eloquent-resources#pagination), [Routing — form method spoofing](https://laravel.com/docs/12.x/routing#form-method-spoofing), [File Storage](https://laravel.com/docs/12.x/filesystem), [Rate limiting](https://laravel.com/docs/12.x/rate-limiting).
- MariaDB: [FOR UPDATE](https://mariadb.com/docs/server/reference/sql-statements/data-manipulation/selecting-data/for-update), [REPEATABLE READ](https://mariadb.com/docs/server/reference/sql-statements/transactions/transactions-repeatable-read).
- PHP: [giới hạn kích thước POST](https://www.php.net/manual/en/ini.core.php#ini.post-max-size).
