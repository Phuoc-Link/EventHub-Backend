# EventHub — Đặc tả backend

> Tài liệu yêu cầu cho Laravel REST API trong `backend/`. Quy trình, quy ước code, kiểm thử và mẫu báo cáo nằm trong `AGENTS.md`. Mức ưu tiên (**Lõi** / **Rút gọn** / **Mở rộng**) nằm trong `PHAM-VI.md`.
>
> **Nguồn chân lý:** khi các mục mâu thuẫn nhau, **mục 3 (Ma trận quy tắc)** thắng. Các mục khác chỉ mô tả hình dạng dữ liệu và tham chiếu về mục 3.

## 1. Phạm vi và thuật ngữ

- Ứng dụng quản lý và đăng ký **sự kiện miễn phí, tổ chức trực tiếp**. Sự kiện có một hoặc nhiều ngày, mỗi ngày đúng một buổi. Một tài khoản vừa tham gia sự kiện của người khác vừa quản lý sự kiện do mình tạo.
- Role `user` là mặc định; `admin` chỉ giữ cột để mở rộng, **chưa có logic**. Quyền quản lý dựa trên `creator_id`.
- Môi trường mục tiêu: Laravel **12.72.0**, PHP **8.2.12**, **MySQL 8.0 trở lên** (InnoDB). Kiểm tra phiên bản thực tế trước; nếu lệch (ví dụ máy đang chạy MariaDB của XAMPP) thì báo rõ và nêu ảnh hưởng, không tự đổi phiên bản dự án. Không dùng tính năng riêng của MariaDB.
- Backend phục vụ Flutter Android (`mobile/`, làm sau). Mô tả màn hình chỉ dùng để xác định dữ liệu và hành vi cần hỗ trợ.
- Giao tiếp, README, `message`, `errors` dùng tiếng Việt tự nhiên. `status` dùng mã tiếng Việt không dấu snake_case. `code` của lỗi dùng mã viết hoa ở mục 8. Flutter tự ánh xạ mã sang nhãn có dấu.

### Thuật ngữ (dùng thống nhất trong mọi tài liệu)

| Thuật ngữ | Nghĩa |
|---|---|
| **Đăng ký** | Một dòng trong `registrations`: người dùng đăng ký một buổi. |
| **Đăng ký còn hiệu lực** | Đăng ký có `cancelled_at IS NULL` (trạng thái `da_dang_ky`). Tính cả khi buổi đã kết thúc hoặc sự kiện đã hủy. |
| **Đăng ký đã hủy** | Đăng ký có `cancelled_at` (trạng thái `da_huy_dang_ky`). |
| **Hủy đăng ký** | Người dùng hủy đăng ký của chính mình ở một buổi. Request: `status = da_huy_dang_ky`. |
| **Hủy sự kiện** | Chủ hủy cả sự kiện. Request: `status = da_huy`. Không ảnh hưởng đến các đăng ký (chúng vẫn còn hiệu lực cho tới khi người dùng tự hủy). |
| **Sự kiện đã hủy** | Sự kiện có `events.cancelled_at` (trạng thái `da_huy`). |

> `da_huy` chỉ dùng cho **sự kiện**. Đăng ký dùng `da_dang_ky` / `da_huy_dang_ky`.

## 2. Use case

Chi tiết xử lý xung đột, thứ tự kiểm tra và mã lỗi nằm ở **mục 3**. Bảng này chỉ nêu đầu vào, đầu ra chính.

| ID | Chức năng | Nội dung chính |
|---|---|---|
| UC01 | Đăng ký tài khoản | `full_name` cắt khoảng trắng, 2–100 ký tự. `email` cắt khoảng trắng, chuyển chữ thường, hợp lệ, ≤254 ký tự, chấp nhận mọi tên miền (không kiểm tra DNS). `password` có ít nhất 8 ký tự, tối đa 72 byte UTF-8 theo giới hạn bcrypt, có `password_confirmation`. Email trùng trả `422` tại `email`, kể cả khi hai request đụng `UNIQUE(email)` đồng thời (bắt lỗi trùng khóa của đúng ràng buộc này). Server gán `role=user`. Chưa xác minh email. Flutter chuyển sang đăng nhập và điền sẵn email. |
| UC02 | Đăng nhập | Email, mật khẩu đúng trả token Bearer và hồ sơ. Sai trả thông báo chung `INVALID_CREDENTIALS`. Token hết hạn sau **30 ngày** kể từ khi cấp. Khi mở lại app, Flutter gọi `GET /me`; `401` thì đăng nhập lại. |
| UC03 | Đăng xuất | Thu hồi token hiện tại. Flutter xóa phiên cục bộ khi nhận `200` hoặc `401`. |
| UC04 | Danh sách sự kiện | Hiện sự kiện chưa hủy và còn ít nhất một buổi chưa kết thúc (gồm cả sự kiện đóng đăng ký và sự kiện do chính người gọi tạo). Thẻ gồm ảnh, tiêu đề, trạng thái và buổi đại diện (mục 6.2). |
| UC05 | Tìm kiếm và lọc | Từ khóa, trạng thái, khoảng ngày (mục 6.2). Sự kiện đã hủy hoặc đã kết thúc chỉ hiện khi chọn bộ lọc tương ứng. |
| UC06 | Chi tiết sự kiện | Mọi tài khoản đã đăng nhập mở được sự kiện còn tồn tại, kể cả đã hủy hoặc đã kết thúc. Trả ảnh, tiêu đề, mô tả, người tạo, trạng thái, các buổi theo ngày kèm đăng ký của người xem và các cờ thao tác. |
| UC07 | Đăng ký buổi | Theo bảng 3.1. `201` khi tạo đăng ký mới, `200` khi trả đăng ký hiện có hoặc đăng ký lại. |
| UC08 | Hủy đăng ký | Theo bảng 3.2. |
| UC09 | Sự kiện đã đăng ký | Phân trang theo sự kiện, mỗi sự kiện chỉ gồm các buổi mà người dùng còn đăng ký. Giữ cả buổi đã kết thúc và buổi thuộc sự kiện đã hủy cho đến khi người dùng tự hủy đăng ký. Trạng thái hiện ở cấp sự kiện và từng buổi. |
| UC10 | Tạo sự kiện | `title` 3–120 ký tự. `description` bắt buộc, ≤3.000 ký tự. Ảnh bìa tùy chọn. Có **1 đến 30 buổi**, mỗi buổi có `date`, `start_time`, `end_time`, `location` (bắt buộc, ≤200 ký tự), `capacity` (nguyên 1–1.000). Mỗi ngày chỉ một buổi. Cho chọn hôm nay nếu giờ bắt đầu còn ở tương lai. `creator_id` lấy từ phiên. Ghi sự kiện cùng các buổi trong **một transaction**. Mỗi POST hợp lệ là một yêu cầu tạo độc lập. Flutter khóa nút **Tạo** khi đang gửi. |
| UC11 | Sự kiện đã tạo | Phân trang sự kiện do người gọi tạo, gồm cả đã kết thúc hoặc đã hủy. Trả trạng thái, thống kê theo buổi và cờ thao tác. |
| UC12 | Cập nhật sự kiện | Theo bảng 3.3. Dùng chung form tạo, thêm `version` và ID các buổi hiện có. Buổi đang diễn ra hoặc đã kết thúc bị khóa: Flutter hiển thị chỉ đọc (dựa vào `status` của buổi) và gửi lại nguyên trạng. |
| UC13 | Hủy sự kiện | Theo bảng 3.4. Muốn tổ chức lại thì tạo sự kiện mới. |
| UC14 | Danh sách người đăng ký | Chỉ chủ sự kiện xem, theo từng buổi: họ tên, email, thời điểm đăng ký, tổng số người đang đăng ký (đăng ký còn hiệu lực), phân trang. Xem được cả khi buổi đã kết thúc hoặc sự kiện đã hủy. |
| UC15 | Xem hồ sơ | Họ tên, email, ảnh đại diện, địa chỉ của tài khoản hiện tại. |
| UC16 | Cập nhật hồ sơ | `full_name` 2–100 ký tự, `address` tùy chọn ≤255 ký tự (`null` để xóa), avatar giữ/thay/xóa. Từ chối email, mật khẩu, role. |
| UC17 | Xóa sự kiện đã hủy | Theo bảng 3.5. Flutter xác nhận hủy và xóa bằng hai thao tác riêng. |
| UC18 | Thông báo trong app | Xem thông báo của mình, đếm chưa đọc và đánh dấu đã đọc. Nguồn thông báo và quy tắc lưu theo mục 3.11. |

Flutter dùng chung thẻ sự kiện cho các danh sách; dùng ảnh mặc định khi URL là `null` hoặc tải ảnh lỗi. Sau thao tác ghi, dùng phản hồi và tải lại các màn liên quan.

## 3. Ma trận quy tắc (nguồn chân lý)

**Quy ước chung cho mọi thao tác ghi trên sự kiện, buổi, đăng ký:**

1. Thứ tự lớp kiểm tra: `401` (token) → `429` (giới hạn) → `422` (cấu trúc payload, **trước** khi chạm CSDL) → vào transaction, lấy khóa theo mục 5 → `404` (không tồn tại, hoặc buổi không thuộc sự kiện) → `403` (quyền) → các bước theo từng bảng dưới đây.
2. `now` lấy **sau khi lấy đủ khóa**, một lần cho mỗi lần thử transaction, và dùng cho mọi kiểm tra và mọi giá trị trả về của lần xử lý đó.
3. Mọi bảng dưới đây xét **lần lượt từ trên xuống, dừng ở dòng đầu tiên khớp**.
4. "Còn hiệu lực" và "đã hủy" của đăng ký theo bảng thuật ngữ ở mục 1.

### 3.1 Đăng ký buổi — `POST /schedules/{schedule}/registration`

| # | Điều kiện | Kết quả |
|---|---|---|
| 1 | Người gọi là chủ sự kiện | `403 FORBIDDEN` |
| 2 | Đã có đăng ký còn hiệu lực | `200`, trả đăng ký hiện có, **giữ nguyên** `id` và `registered_at` (kể cả khi buổi đầy, đã bắt đầu hoặc sự kiện đã hủy) |
| 3 | Sự kiện đã hủy | `409 EVENT_CANCELLED` |
| 4 | `now >= start` của buổi | `409 SCHEDULE_ALREADY_STARTED` |
| 5 | Số đăng ký còn hiệu lực `>= capacity` | `409 SCHEDULE_FULL` |
| 6 | Có đăng ký đã hủy trước đó | `200`, **dùng lại bản ghi cũ**: `registered_at = now`, `cancelled_at = null` |
| 7 | Chưa có bản ghi nào | `201`, tạo bản ghi mới |

Hai POST đồng thời của cùng tài khoản cho cùng buổi chưa có đăng ký: một `201`, một `200` cùng `id` và `registered_at`, CSDL đúng một dòng.

### 3.2 Hủy đăng ký — `PATCH /schedules/{schedule}/registration` với đúng `{"status":"da_huy_dang_ky"}`

| # | Điều kiện | Kết quả |
|---|---|---|
| 1 | Người gọi chưa từng đăng ký buổi này | `404 NOT_FOUND` |
| 2 | Đăng ký đã hủy sẵn | `200`, giữ nguyên các mốc thời gian |
| 3 | Sự kiện **chưa hủy** và `now >= start` của buổi | `409 SCHEDULE_ALREADY_STARTED` |
| 4 | Còn lại (gồm sự kiện đã hủy, kể cả sau giờ tổ chức cũ) | `200`, ghi `cancelled_at = now` một lần, giữ `registered_at` |

Chỉ tra đăng ký của chính người gọi. Buổi đã hủy đăng ký biến mất khỏi "Sự kiện đã đăng ký"; hết đăng ký còn hiệu lực trong sự kiện thì bỏ sự kiện khỏi danh sách đó.

### 3.3 Cập nhật sự kiện — `PATCH /events/{event}` (JSON) hoặc `POST /events/{event}` (multipart)

**Khi nào được cập nhật:**

- **Buổi sửa được** khi `ScheduleStatus` là `mo_dang_ky` hoặc `dong_dang_ky` (đóng do đầy). Buổi `dang_dien_ra` hoặc `da_ket_thuc` bị **khóa**: không đổi, không xóa.
- **Sự kiện sửa được** khi chưa hủy và có **ít nhất một buổi sửa được**. Cập nhật được bất kỳ lúc nào trong điều kiện này, kể cả khi buổi đầu tiên đã bắt đầu. (Hệ quả: sự kiện `mo_dang_ky` luôn sửa được; sự kiện `dong_dang_ky` chỉ sửa được khi còn buổi đóng do đầy chưa bắt đầu; `da_ket_thuc` và `da_huy` thì không.)
- Sự kiện đã hủy, đã kết thúc, hoặc chỉ còn buổi đang diễn ra thì **không sửa được**.
- Cùng điều kiện "chưa hủy và còn ít nhất một buổi sửa được" cũng quyết định **hủy sự kiện** (bảng 3.4). Dùng **một hàm kiểm tra duy nhất** cho cả hai thao tác và cho hai cờ `can_edit`, `can_cancel_event`.

Điều kiện đầu vào: `422` nếu `schedules` hỏng cấu trúc, `null`, rỗng hoặc object thay danh sách (lỗi tại `schedules`); `version` nguyên dương; có ít nhất một trong `title`, `description`, `schedules`, `image`, `remove_image`; trường văn bản/lịch bỏ qua thì giữ nguyên.

| # | Điều kiện (dưới khóa) | Kết quả |
|---|---|---|
| 1 | Không phải chủ | `403 FORBIDDEN` |
| 2 | `version` trong request ≠ `events.version` | `409 EVENT_VERSION_CONFLICT` (kể cả khi form chứa buổi đã bị xóa hoặc sự kiện vừa bị hủy) |
| 3 | Sự kiện đã hủy | `409 EVENT_CANCELLED` |
| 4 | Sự kiện bị khóa (không còn buổi nào sửa được) | `409 EVENT_LOCKED` |
| 5 | ID buổi lặp, không tồn tại hoặc thuộc sự kiện khác | `422 VALIDATION_FAILED` tại `schedules.i.id` |
| 6 | Buổi bị khóa bị thay đổi nội dung hoặc bị bỏ khỏi danh sách | `409 SCHEDULE_NOT_EDITABLE` |
| 7 | Lịch cuối không hợp lệ | `422` tại `schedules.i.date` / `.start_time` / `.end_time` (quy tắc bên dưới) |
| 8 | Buổi giữ lại có `capacity` nhỏ hơn số đăng ký còn hiệu lực | `409 CAPACITY_BELOW_ACTIVE_REGISTRATIONS` |
| 9 | Yêu cầu bỏ buổi còn đăng ký còn hiệu lực | `409 SCHEDULE_HAS_ACTIVE_REGISTRATIONS` |
| 10 | Còn lại | `200`, ghi, tăng `version` đúng một lần, trả chi tiết |

**Quy tắc lịch khi cập nhật:**

- Gửi `schedules` nghĩa là đó là **toàn bộ danh sách sẽ còn lại**. Buổi hiện có gửi `id` và đầy đủ trường; buổi mới bỏ `id`. Khi tạo, mọi buổi bỏ `id`. Bỏ một ID hiện có khỏi danh sách = yêu cầu xóa buổi đó. `i` là chỉ số từ 0 trong request.
- **Buổi bị khóa** phải được gửi lại **nguyên trạng** (so sánh `date`, `start_time`, `end_time`, `location`, `capacity`). Gửi lại đúng nguyên trạng là hợp lệ; đổi hoặc bỏ thì trả dòng 6. Buổi bị khóa **không** phải thỏa điều kiện "giờ bắt đầu sau `now`".
- Lịch cuối (gồm cả buổi bị khóa) phải: có 1–30 buổi; mỗi ngày một buổi (kể cả ngày của buổi bị khóa); giờ bắt đầu của mỗi buổi **không bị khóa** phải sau `now`; giờ kết thúc sau giờ bắt đầu trong cùng ngày. Ngày trùng báo lỗi tại `errors["schedules.i.date"]` cho **mỗi mục trùng sau mục đầu**, theo thứ tự request.
- Buổi sửa được mà **không còn đăng ký còn hiệu lực**: đổi tự do ngày/giờ/địa điểm/sức chứa hoặc xóa (xóa kèm các đăng ký đã hủy của buổi đó).
- Buổi sửa được mà **còn đăng ký còn hiệu lực**: đổi ngày/giờ/địa điểm/sức chứa; giữ `id` và các đăng ký. `capacity` bằng số đăng ký là hợp lệ (buổi chuyển `dong_dang_ky`). Tăng sức chứa hoặc có người hủy đăng ký thì buổi mở lại khi chưa tới giờ bắt đầu.
- Mỗi lần cập nhật thành công **luôn tăng `version`** (không có nhánh "dữ liệu y hệt giữ phiên bản", xem `PHAM-VI.md`). Thay/xóa ảnh cũng tăng.
- Mã địa điểm Google của từng buổi đi cùng `location` theo mục 3.10. Kiểm tra buổi bị khóa so sánh cả mã đã giải quyết theo quy tắc đó.

### 3.4 Hủy sự kiện — `PATCH /events/{event}` với đúng `{"status":"da_huy"}`

| # | Điều kiện | Kết quả |
|---|---|---|
| 1 | Không phải chủ | `403 FORBIDDEN` |
| 2 | Sự kiện đã hủy sẵn | `200`, giữ `cancelled_at` và `version` (kể cả sau giờ tổ chức cũ) |
| 3 | Sự kiện bị khóa (không còn buổi nào sửa được, xem 3.3) | `409 EVENT_LOCKED` |
| 4 | Còn lại | `200`, ghi `cancelled_at = now`, tăng `version` |

Hủy được bất kỳ lúc nào sự kiện còn **ít nhất một buổi sửa được**, kể cả khi buổi đầu tiên đã diễn ra. Các buổi đã kết thúc vẫn giữ trạng thái `da_ket_thuc` của riêng chúng; chỉ trạng thái cấp sự kiện thành `da_huy`.

Sau khi hủy sự kiện: chặn đăng ký mới và cập nhật; **giữ nguyên** các đăng ký còn hiệu lực; người dùng vẫn hủy đăng ký được (bảng 3.2), kể cả đăng ký của buổi đã diễn ra.

### 3.5 Xóa sự kiện — `DELETE /events/{event}`

| # | Điều kiện | Kết quả |
|---|---|---|
| 1 | Không phải chủ | `403 FORBIDDEN` |
| 2 | Sự kiện chưa hủy | `409 EVENT_NOT_CANCELLED` |
| 3 | Còn đăng ký còn hiệu lực ở bất kỳ buổi nào | `409 EVENT_HAS_ACTIVE_REGISTRATIONS` |
| 4 | Còn lại | `200`, `data:null`: xóa các đăng ký đã hủy → các buổi → sự kiện trong một transaction; sau commit dọn ảnh bìa (và cache nếu có) |

DELETE lặp sau khi đã xóa: `404 NOT_FOUND`.

### 3.6 Xem danh sách người đăng ký — `GET /schedules/{schedule}/registrations`

`404` nếu buổi không tồn tại → `403` nếu không phải chủ → `200`.

### 3.7 Quy tắc `version`

- Số nguyên dương, mặc định 1, lưu ở `events.version`. Chi tiết trả `version`; Flutter tự gửi lại khi lưu form; người dùng không nhập.
- **Tăng đúng một lần** trong transaction khi: cập nhật thành công (3.3) hoặc hủy sự kiện lần đầu (3.4).
- **Giữ nguyên** khi: hủy sự kiện lặp, đăng ký buổi, hủy đăng ký, đăng ký lại.

### 3.8 Cờ thao tác (suy ra theo tài khoản và `now`)

- Cấp sự kiện (chi tiết và `/me/events`): `can_edit` đúng khi là chủ và sự kiện sửa được (3.3); `can_cancel_event` đúng khi là chủ và qua được 3.4 dòng 1–3 (tức chưa hủy và sự kiện sửa được, cùng điều kiện với `can_edit`); `can_delete` đúng khi là chủ, sự kiện đã hủy và mọi buổi không còn đăng ký còn hiệu lực.
- Cấp buổi (trong `schedules`): `can_register` đúng khi người gọi không phải chủ, không có đăng ký còn hiệu lực ở buổi đó và qua được 3.1 dòng 3–5; `can_cancel_registration` đúng khi có đăng ký còn hiệu lực và qua được 3.2 dòng 3.
- Cờ chỉ để Flutter bật/tắt nút. API ghi **luôn kiểm tra lại theo bảng** kể cả khi cờ là `false` (ví dụ yêu cầu gửi lại vẫn có thể trả `200`). Buổi nào bị khóa khi cập nhật thì Flutter suy ra từ `status` của buổi (`dang_dien_ra`, `da_ket_thuc`).

### 3.9 Quyết định nghiệp vụ có chủ ý

| Quyết định | Lý do |
|---|---|
| Cập nhật sự kiện và buổi dựa trên **trạng thái** (mở đăng ký hoặc đóng do đầy), không dựa vào giờ bắt đầu buổi đầu | Chủ sửa được sự kiện nhiều ngày khi buổi đầu đã diễn ra mà các buổi sau còn sửa được. Buổi đã bắt đầu thì khóa. |
| **Hủy sự kiện** dùng **cùng điều kiện với cập nhật** (còn ít nhất một buổi sửa được), không dựa vào giờ bắt đầu buổi đầu | Một khái niệm cho cả sửa và hủy. Sự kiện nhiều ngày bị hoãn sau khi ngày đầu đã diễn ra vẫn hủy được; chuỗi hủy → xóa không bị đứt. |
| Sự kiện hủy sau khi đã diễn ra một phần vẫn hiện **Đã hủy** ở cấp sự kiện; buổi đã kết thúc giữ `da_ket_thuc` | Trạng thái cấp sự kiện không xóa lịch sử của từng buổi. Người đã tham dự vẫn hủy đăng ký được sau khi sự kiện bị hủy (bảng 3.2 dòng 4). |
| Sự kiện có buổi đang diễn ra cùng buổi tương lai đã đầy vẫn **sửa được** | Do còn một buổi sửa được; buổi đang diễn ra bị khóa. |
| Sự kiện đã hủy mà còn người chưa hủy đăng ký thì chủ **chưa xóa được** | Tránh mất dữ liệu người đăng ký; không có chức năng buộc hủy hàng loạt. |
| Email người tạo hiển thị cho mọi tài khoản đã đăng nhập | Để người tham gia liên hệ. Ghi rõ trong README. |
| Tìm kiếm **không phân biệt dấu** ("su kien" khớp "sự kiện") | Hệ quả của collation `utf8mb4_unicode_ci`; thuận tiện cho người dùng Việt. Ghi rõ trong README. |
| Buổi đại diện ở thẻ Khám phá có thể là buổi đã đầy trong khi sự kiện vẫn `mo_dang_ky` (vì buổi khác còn chỗ) | Trạng thái ở cấp sự kiện; Flutter hiển thị theo `status` của sự kiện. |
| Tối đa 30 buổi mỗi sự kiện | Chặn payload quá lớn. |

### 3.10 Gợi ý địa điểm trong form tạo và cập nhật sự kiện

- Mỗi buổi giữ `location` là địa chỉ và chỉ dẫn do chủ nhập, bắt buộc và tối đa 200 ký tự. `google_place_id` có thể bỏ qua hoặc là `null`. Khi có giá trị, gửi một chuỗi mã tối đa 512 ký tự, không chứa khoảng trắng hay ký tự điều khiển.
- Tạo buổi bỏ qua mã thì lưu `null`. Cập nhật buổi cũ gửi `null` để bỏ liên kết. Nếu bỏ qua trường và `location` giữ nguyên thì giữ mã cũ. Nếu bỏ qua trường và `location` thay đổi thì bỏ liên kết cũ. Buổi bị khóa yêu cầu cả địa điểm và mã thực tế giữ nguyên.
- Tài khoản đã đăng nhập có thể hỏi gợi ý qua API EventHub. Điểm gợi ý thuộc từng buổi. Lưu mã địa điểm Google cùng `location` trong transaction của sự kiện. Danh sách gợi ý chỉ dùng khi tìm và chọn, dữ liệu lưu của sự kiện gồm mã Google và nội dung chủ sự kiện tự nhập.
- Tách yêu cầu tìm địa điểm khỏi luồng ghi sự kiện. Backend cho phép lưu thủ công khi Google chưa cấu hình hoặc đang lỗi.

### 3.11 Thông báo trong app

| Thao tác thành công | Người nhận và nội dung | Mã loại |
|---|---|---|
| Tạo đăng ký mới hoặc kích hoạt lại đăng ký đã hủy | Chủ sự kiện nhận một dòng cho buổi đó. Nội dung ghi tên người đăng ký, tên sự kiện và ngày của buổi. Gửi lại yêu cầu chỉ để lấy đăng ký còn hiệu lực thì giữ nguyên lịch sử thông báo. | `schedule_registered` |
| Hủy sự kiện lần đầu | Mỗi tài khoản còn đăng ký ít nhất một buổi nhận đúng một dòng. Giữ nội dung tên sự kiện và để trống `schedule_id`. Hủy sự kiện đã hủy sẵn giữ nguyên lịch sử thông báo. | `event_cancelled` |
| Đổi lịch hoặc địa điểm của buổi hiện có | Mỗi người còn đăng ký buổi bị sửa nhận một dòng cho buổi đó. So sánh ngày, giờ bắt đầu, giờ kết thúc, địa điểm và điểm chỉ đường Google. Gộp các trường đổi của cùng buổi vào một dòng. | `schedule_updated` |

- Tạo thông báo trong chính transaction ghi đăng ký, hủy hoặc cập nhật, sau khi các kiểm tra nghiệp vụ thành công. Người nhận được xác định theo đăng ký còn hiệu lực dưới khóa đã có. Nếu transaction rollback, thông báo cũng rollback.
- Nội dung `message` là bản chụp lúc ghi. Khi xóa buổi, MySQL đặt `schedule_id` của thông báo về `null`. Người nhận vẫn đọc được nội dung. `event_id` trả trên API là mã suy ra từ buổi còn tồn tại, không phải cột lưu trong bảng thông báo.
- Mỗi người chỉ đọc và đánh dấu thông báo của mình. `read_at` ghi tại lần đọc đầu tiên và được giữ khi gửi lại yêu cầu.

## 4. Trạng thái và thời gian

- Múi giờ nghiệp vụ `Asia/Ho_Chi_Minh`. Lịch lưu bằng `DATE` và `TIME` theo giờ Việt Nam. Timestamp hệ thống (`registered_at`, `cancelled_at`, `created_at`, `updated_at`, `expires_at` của token) lưu **UTC**; đặt múi giờ kết nối MySQL là UTC (`timezone => '+00:00'` trong cấu hình kết nối).
- API: ngày `DD-MM-YYYY`, giờ `HH:mm:ss`. Timestamp đổi sang giờ Việt Nam và trả `DD-MM-YYYY HH:mm:ss`; vắng mặt trả `null`. Parse nghiêm ngặt ngày thật và giờ hợp lệ (ví dụ `31-02-2026` là lỗi). Chuyển sang `YYYY-MM-DD` ở tầng dữ liệu.
- Tạo **một** nơi tính thời gian (ví dụ lớp `BusinessClock`) trả `now` theo giờ Việt Nam và datetime bắt đầu/kết thúc của buổi. SQL so sánh bằng **tham số `now` truyền từ PHP**, không dùng `NOW()` của MySQL (tránh lệch múi giờ giữa máy chủ và CSDL).
- **ScheduleStatus** (xét lần lượt): `da_ket_thuc` khi `now >= end`; `dang_dien_ra` khi `now >= start`; `dong_dang_ky` khi đã đủ chỗ; còn lại `mo_dang_ky`. Sự kiện đã hủy thì trạng thái buổi vẫn phản ánh lịch và số chỗ.
- **EventStatus** (xét lần lượt): `da_huy` khi có `events.cancelled_at`; `mo_dang_ky` khi có buổi `mo_dang_ky`; `da_ket_thuc` khi mọi buổi đã kết thúc; còn lại `dong_dang_ky` (gồm trường hợp buổi cuối đang diễn ra và không còn buổi mở).
- **RegistrationStatus**: `da_dang_ky` khi `cancelled_at IS NULL`, ngược lại `da_huy_dang_ky`.
- `registered_count` = số đăng ký còn hiệu lực của buổi; `remaining_slots` = `capacity - registered_count`. Hủy sự kiện không đổi các đăng ký.
- Nhãn hiển thị (Flutter tự ánh xạ): sự kiện và buổi — **Mở đăng ký**, **Đóng đăng ký**, **Đang diễn ra**, **Đã kết thúc**, **Đã hủy** (chỉ sự kiện); đăng ký — **Đã đăng ký**, **Đã hủy đăng ký**.
- **Một nơi định nghĩa quy tắc trạng thái**: dùng cùng tiêu chí trong SQL (scope/biểu thức dùng chung) và trong Service/Resource, kể cả điều kiện "sửa được" của buổi và sự kiện. Có ít nhất một test đối chiếu danh sách và chi tiết tại ranh giới giờ.

## 5. CSDL, transaction, kiến trúc

### 5.1 Bảng

| Bảng | Trường và ràng buộc chính |
|---|---|
| `users` | `id` PK, `full_name`, `email UNIQUE`, `password` (băm), `role` mặc định `user`, `avatar_url` và `address` nullable, timestamps. |
| `events` | `id` PK, `creator_id` FK → `users.id`, `title`, `description`, `image_url` nullable, `cancelled_at` nullable (thời điểm **hủy sự kiện**), `version` nguyên dương mặc định 1, timestamps. |
| `schedules` | `id` PK, `event_id` FK → `events.id`, `date`, `start_time`, `end_time`, `location`, `google_place_id` (`VARCHAR(512)`, nullable), `capacity`, timestamps, `UNIQUE(event_id, date)`. |
| `registrations` | `id` PK, `user_id` FK → `users.id`, `schedule_id` FK → `schedules.id`, `registered_at`, `cancelled_at` nullable (thời điểm **hủy đăng ký**), timestamps, `UNIQUE(user_id, schedule_id)`. |
| `notifications` | `id` PK, `recipient_id` FK bắt buộc → `users.id`, `schedule_id` FK nullable → `schedules.id` (`ON DELETE SET NULL`), `type`, `message`, `created_at`, `read_at` nullable. |
| `personal_access_tokens` | Do Sanctum quản lý. |

- Khi xóa sự kiện, các FK của lịch và đăng ký dùng `ON DELETE RESTRICT`. Service xóa theo thứ tự: đăng ký đã hủy → buổi → sự kiện. Thông báo tham chiếu buổi tuân theo mục 3.11.
- Chỉ mục: `(schedule_id, cancelled_at)` cho đếm đăng ký; `registrations(user_id, cancelled_at)` cho danh sách cá nhân; `events(creator_id, created_at)`; thêm theo truy vấn thực tế.
- Đếm theo nhóm khi đọc nhiều buổi để tránh N+1 (eager loading + `withCount`/truy vấn nhóm).
- Kết nối dùng `DB_CONNECTION=mysql`, `charset=utf8mb4`, `collation=utf8mb4_unicode_ci` (đặt rõ trong `.env`), bật strict mode.

### 5.2 Transaction và khóa

- **Thứ tự khóa** cho mọi thao tác ghi có thể xung đột: khóa hàng `events` trước bằng `lockForUpdate()`, rồi khóa các buổi liên quan **theo ID tăng dần**. Cập nhật/hủy/xóa sự kiện khóa mọi buổi của sự kiện. Đăng ký/hủy đăng ký cũng **khóa hàng sự kiện trước**, rồi mới khóa buổi đích (để kiểm tra trạng thái hủy của sự kiện dưới khóa và giữ cùng một thứ tự khóa ở mọi đường ghi).
- Route chỉ có ID buổi: được tra `event_id` ngoài transaction để định vị, rồi **kiểm tra lại** sự tồn tại và quan hệ sau khi có khóa; mất thì `404`.
- Service đọc lại dữ liệu từ các dòng đã khóa để kiểm tra quyền, tồn tại, `version` và điều kiện. Không tin dữ liệu nạp từ route/FormRequest ngoài việc định vị. Truy vấn đếm đăng ký thực hiện **sau** khi có đủ khóa (InnoDB `REPEATABLE READ`: truy vấn đọc thường đầu tiên trong transaction phải diễn ra sau khi đã lấy khóa).
- Dùng `DB::transaction($callback, 3)` để retry khi deadlock. **Lấy `now` và kiểm tra điều kiện bên trong callback**, nên mỗi lần thử tự dùng mốc mới. Không cần cơ chế retry tự viết.
- Email trùng: bắt `QueryException` khi mã driver là `1062` và chỉ mục vi phạm là `users_email_unique`. Chấp nhận tên có tiền tố bảng như `users.users_email_unique`. Trả `422` tại `email`. Lỗi CSDL khác đi qua bộ xử lý lỗi chung.
- Đổi ngày giữa các buổi sửa được (ví dụ hoán đổi 25-11 và 26-11) phải qua **ngày tạm**: validate toàn bộ kết quả cuối trước khi ghi → chuyển các buổi đổi ngày sang ngày tạm kiểu `DATE` hợp lệ, khác nhau và không trùng ngày đang có/ngày đích trong sự kiện → gán ngày đích và cập nhật các trường khác → thêm buổi mới. Giữ `id` và FK. Ngày tạm chỉ tồn tại trong transaction. Lỗi bất kỳ bước nào thì rollback toàn bộ.

### 5.3 Kiến trúc

| Vị trí | Trách nhiệm |
|---|---|
| `routes/api.php` | Nhóm route `v1`, middleware Sanctum và throttle. |
| `app/Http/Controllers/Api/V1` | `AuthController`, `ProfileController`, `EventController`, `RegistrationController`. Mỏng: nhận request, gọi Policy/Service, trả Resource. |
| `app/Http/Requests/V1` | Kiểm tra và chuẩn hóa cấu trúc input, gồm `schedules` lồng. Có thể gọi Policy trong `authorize()`. Quyền và điều kiện nghiệp vụ trên dữ liệu đã khóa kiểm tra ở Service. |
| `app/Policies` | Chủ sở hữu, quyền xem danh sách người đăng ký. |
| `app/Services` | `AuthService`, `EventService` (transaction tạo/cập nhật/hủy/xóa sự kiện, ảnh), `RegistrationService` (transaction đăng ký/hủy đăng ký). Chỉ tách thêm khi logic đủ lớn. |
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
| `POST /places/autocomplete` | JSON `query` từ 3 đến 200 ký tự sau khi cắt khoảng trắng | `200`, `data` là tối đa 5 gợi ý `{place_id, main_text, secondary_text}`. Không có kết quả trả `data: []`. |
| `POST /events` | `title`, `description`, `schedules`, tùy chọn `image`. JSON khi không có file, multipart khi có file | `201`, chi tiết |
| `PATCH /events/{event}` (JSON) hoặc `POST /events/{event}` (multipart, có thể kèm `_method=PATCH`) | **Cập nhật:** `version` + trường được phép. **Hủy sự kiện:** PATCH JSON đúng `{"status":"da_huy"}` | `200`, chi tiết |
| `DELETE /events/{event}` | Body rỗng | `200`, `null` |
| `GET /me/events` | `page` | `200`, danh sách thẻ cá nhân, phân trang theo sự kiện |
| `GET /me/registrations` | `page` | `200`, danh sách nhóm theo sự kiện (các buổi người gọi còn đăng ký), phân trang theo sự kiện |
| `POST /schedules/{schedule}/registration` | Body rỗng | `201` hoặc `200`, đăng ký |
| `PATCH /schedules/{schedule}/registration` | **Hủy đăng ký:** PATCH JSON đúng `{"status":"da_huy_dang_ky"}` | `200`, đăng ký |
| `GET /schedules/{schedule}/registrations` | `page` | `200`, danh sách người đăng ký; `meta.total` = tổng số đăng ký còn hiệu lực của buổi |
| `GET /notifications` | `page` | `200`, thông báo của tài khoản hiện tại, mới nhất trước |
| `GET /notifications/unread-count` | — | `200`, `{unread_count}` |
| `PATCH /notifications/{id}/read` | Body rỗng | `200`, thông báo đã đọc. Trả `404` nếu mã không thuộc tài khoản hoặc không tồn tại. |
| `PATCH /notifications/read-all` | Body rỗng | `200`, `{unread_count}` sau thao tác |

### 6.1 Kiểm tra dữ liệu và phản hồi

- **Thông báo** gồm `id`, `type`, `message`, `schedule_id`, `event_id`, `created_at`, `read_at`. Hai ID liên quan và `read_at` có thể `null`. `event_id` lấy từ buổi hiện còn. Danh sách dùng cùng envelope phân trang, xếp `created_at` giảm dần rồi `id` giảm dần.
- Payload ghi và từng buổi chỉ nhận **trường được phép**; trường lạ (gồm `role`, `creator_id`, `user_id`, `cancelled_at`) trả `422`.
- **Hủy sự kiện** chỉ nhận đúng một trường `status = da_huy`. **Hủy đăng ký** chỉ nhận đúng một trường `status = da_huy_dang_ky`. Trả `422 VALIDATION_FAILED` khi: thiếu/sai `status`, gửi **giá trị của loại kia** (ví dụ `da_huy_dang_ky` gửi tới `/events/{event}`), thêm trường thừa, hoặc gửi `status` trong request **multipart** (kể cả có `_method=PATCH`). PATCH JSON tới `/events/{event}` có `status` thì xử lý theo 3.4.
- Cập nhật hồ sơ nhận ít nhất một trong `full_name`, `address`, `avatar`, `remove_avatar`. Trường bỏ qua giữ nguyên. Chỉ dùng `_method=PATCH` để chuyển phương thức trong POST multipart.
- Thành công thông thường: `{"data": ...}`. Danh sách phân trang: `data` (mảng), `meta`, `links` **cùng cấp**. `meta` gồm `current_page`, `per_page`, `last_page`, `total` (số nguyên, tính sau lọc theo đơn vị phân trang của route). `links` gồm `first`, `last`, `prev`, `next`, giữ tham số lọc; `prev`/`next` là `null` khi không có.
- Kích thước trang 20. Bỏ `page` thì dùng trang 1. `page` phải là số nguyên dương, sai trả `422` tại `errors.page`. Danh sách rỗng: `last_page=1`, `total=0`. Trang vượt `last_page`: `200`, `data:[]`, `meta.current_page` = trang yêu cầu, `links.prev`/`links.next` = `null`, `first`/`last` vẫn trỏ trang đầu/cuối.
- **Hồ sơ**: `id`, `full_name`, `email`, `role`, `avatar_url`, `address` (hai trường sau có thể `null`). Dùng chung cho register, `/me`, cập nhật `/me`, `data.user` của login.
- **Đăng ký** (đối tượng trả về của đăng ký buổi, hủy đăng ký và `my_registration`): `id`, `schedule_id`, `status` (`da_dang_ky` / `da_huy_dang_ky`), `registered_at`, `cancelled_at` (thời điểm hủy đăng ký, `null` nếu còn hiệu lực).
- **Người đăng ký** (dòng trong danh sách của chủ): `id` (ID đăng ký), `user` (`id`, `full_name`, `email`), `registered_at` cùng cấp với `user`.
- **Thông tin chung của sự kiện**: `id`, `title`, `image_url`, `status`, `created_at`, `cancelled_at` (thời điểm hủy sự kiện). **Thẻ Khám phá** thêm `representative_schedule` (`id`, `date`, `start_time`, `end_time`, `location`). **Chi tiết** thêm `description`, `creator` (`id`, `full_name`, `email`, `avatar_url`), `version`, `updated_at`, `schedules`, `can_edit`, `can_cancel_event`, `can_delete`. `/me/events` và `/me/registrations` dùng thông tin chung kèm `schedules`; `/me/events` thêm ba cờ cấp sự kiện. Các buổi trong một sự kiện xếp ngày tăng dần.
- **Buổi**: `id`, `date`, `start_time`, `end_time`, `location`, `capacity`, `registered_count`, `remaining_slots`, `status`. Trong chi tiết và danh sách cá nhân thêm `my_registration` (`null` nếu người xem chưa từng đăng ký; là đăng ký của họ kể cả khi đã hủy), `can_register`, `can_cancel_registration`. `/me/registrations` chỉ chọn các buổi người dùng chưa hủy đăng ký.
- Các buổi đầy đủ trong `schedules[]` trả thêm `google_place_id` là chuỗi hoặc `null`. Tạo và cập nhật nhận trường này trong từng phần tử của `schedules` ở cả JSON và multipart. Quy tắc giữ hoặc bỏ mã ở mục 3.10.
- ID, `capacity`, số đếm, `version` là số nguyên JSON; cờ là boolean JSON. API **không** trả mật khẩu, hash token, đường dẫn lưu ảnh nội bộ.

### 6.2 Tìm kiếm, lọc, sắp xếp

- `q`: cắt khoảng trắng, ≤255 ký tự, rỗng sau chuẩn hóa = không lọc. Tìm chuỗi con, không phân biệt hoa thường, trong `title`, `description` hoặc `schedules.location`. Escape `\`, `%`, `_` để tìm theo nghĩa đen (`LIKE ... ESCAPE`).
- `status`: một mã EventStatus. Bỏ qua thì dùng phạm vi UC04. Mọi tài khoản đã đăng nhập được lọc `da_huy` và `da_ket_thuc`.
- `start_date`, `end_date`: `DD-MM-YYYY`, một hoặc cả hai đầu, lấy cả ngày đầu và ngày cuối; có cả hai thì `start_date <= end_date`. Sự kiện khớp khi có **ít nhất một buổi** trong khoảng.
- Các bộ lọc kết hợp bằng AND. Mỗi sự kiện xuất hiện đúng một lần; phân trang sau lọc.
- **Buổi đại diện và thứ tự** (chọn từ toàn bộ lịch của sự kiện):
  - Mặc định và lọc `mo_dang_ky`/`dong_dang_ky`: buổi chưa kết thúc có giờ bắt đầu sớm nhất (gồm buổi đang diễn ra); sắp theo giờ bắt đầu tăng dần, rồi ID sự kiện tăng dần.
  - `da_ket_thuc`: buổi cuối; sắp theo thời điểm kết thúc giảm dần, rồi ID sự kiện giảm dần.
  - `da_huy`: buổi đầu theo lịch cũ; sắp theo `cancelled_at` của sự kiện giảm dần, rồi ID sự kiện giảm dần.
- `/me/events`: `created_at` giảm dần, rồi ID sự kiện giảm dần. `/me/registrations`: theo `MAX(registered_at)` của các đăng ký còn hiệu lực giảm dần, rồi ID sự kiện giảm dần. Danh sách người đăng ký theo buổi: `registered_at` giảm dần, rồi ID đăng ký giảm dần.

## 7. Môi trường, ảnh, xác thực

### 7.1 Chạy local (chính) và deploy (dự phòng)

Cùng một mã nguồn phải chạy được ở cả hai nơi **chỉ bằng đổi `.env`**.

| Hạng mục | Local demo | Deploy |
|---|---|---|
| CSDL | MySQL 8.0+ (`DB_CONNECTION=mysql`). XAMPP kèm MariaDB nên cần cài MySQL riêng (MySQL Installer, Laragon hoặc Docker) | MySQL 8.0+ |
| Chạy | `php artisan serve --host=0.0.0.0` hoặc Apache | Apache/Nginx + PHP-FPM, `public/` làm document root |
| `APP_URL` | Emulator Android: `http://10.0.2.2:8000`; máy thật: `http://<IP-LAN>:8000` | URL thật, **ưu tiên HTTPS** (Android mặc định chặn HTTP thường ở bản mới; nếu phải dùng HTTP, cấu hình cleartext ở app Flutter) |
| Ảnh | `php artisan storage:link` | Như local; nếu hosting không cho symlink, ghi cách xử lý trong README |
| Cache/session | `CACHE_STORE=file` | `file` hoặc `database`; **không** bắt buộc Redis |
| Queue | Không dùng (đồng bộ) | Không dùng |
| Scheduler | Chạy tay hoặc `php artisan schedule:work` | Cron `* * * * * php artisan schedule:run` (chỉ cần cho dọn token) |
| Debug | `APP_DEBUG=true` được | `APP_DEBUG=false` bắt buộc (không lộ chi tiết lỗi) |

- **Không hard-code** host, URL, đường dẫn tuyệt đối. Mọi URL ảnh dựng từ cấu hình disk và `APP_URL`.
- Cập nhật `.env.example` cho: `APP_URL`, `APP_TIMEZONE=UTC`, `DB_*` (gồm `DB_CHARSET`, `DB_COLLATION`), `CACHE_STORE`, `FILESYSTEM_DISK`/`IMAGE_DISK`, `SANCTUM_*`, các giới hạn rate limit.
- README ghi: giới hạn body (`upload_max_filesize`, `post_max_size` ≥ 8M để ảnh vừa vượt 5 MB vẫn tới được Laravel; `client_max_body_size` nếu dùng Nginx), host ảnh dùng trên Android và cách đổi khi chuyển từ local sang deploy.

### 7.2 Ảnh (bìa sự kiện, avatar)

- Nhận JPG, PNG, WebP; kiểm tra loại theo **nội dung**; tối đa **5 MB (5.120 KiB)** mỗi file. File sai loại hoặc quá lớn: `422 VALIDATION_FAILED` tại `image` hoặc `avatar`. Cả body vượt giới hạn nhận: `413 PAYLOAD_TOO_LARGE` (nếu máy chủ HTTP chặn trước Laravel thì Flutter xử lý theo mã HTTP `413`).
- Tên phần file: `image` (sự kiện), `avatar` (hồ sơ). Flutter để thư viện đặt multipart boundary.
- Giữ ảnh khi bỏ file và không bật cờ xóa; gửi file để thay; bật `remove_image`/`remove_avatar` để xóa. File mới **cùng** cờ xóa bật: `422`. Cờ multipart dùng `1`/`0`, cờ JSON dùng boolean.
- Dùng public disk cấu hình được. CSDL lưu **đường dẫn tương đối**; API trả **URL HTTP(S) tuyệt đối** công khai (GET không cần Bearer). Chưa có ảnh hoặc đã xóa trả `null`. Tên file do server tạo, riêng cho mỗi lần tải.
- `schedules` trong multipart: **đúng một trường văn bản** chứa JSON của toàn bộ danh sách, ví dụ `[{"id":12,"date":"25-11-2026","start_time":"09:00:00","end_time":"11:00:00","location":"Hội trường A","capacity":100}]`. Giải mã một lần, kiểm tra là danh sách của các object; lỗi, `null` hoặc object thay danh sách trả `422` tại `schedules`. `id`, `capacity`, `version` chuẩn hóa về số nguyên trước khi validate.
- **Vòng đời file (rút gọn):**
  1. Xác thực và kiểm tra quyền **trước** khi ghi file.
  2. Ghi file mới một lần, ngoài vòng retry transaction, **trước** khi ghi tham chiếu vào CSDL. Ghi thất bại (ném lỗi hoặc trả `false`) thì dừng.
  3. Transaction thất bại sau khi đã ghi file: xóa file mới trong `try/catch`; lỗi dọn thì chỉ ghi log và giữ lỗi gốc.
  4. Sau commit khi thay/xóa ảnh hoặc xóa sự kiện: xóa file cũ (lấy đường dẫn từ dòng đã khóa) trong `try/catch`; lỗi thì ghi log và **vẫn trả thành công**.
  5. Nếu có thêm bước vô hiệu cache (mục 9) thì hai bước độc lập, lỗi bước này không chặn bước kia.

### 7.3 Xác thực và giới hạn tốc độ

- Laravel Validation và Hash cho luồng tài khoản. Token Sanctum: `createToken('mobile', ['*'], now()->addDays(30))`. `data.expires_at` lấy từ `expires_at` của chính token vừa tạo, đổi sang giờ Việt Nam theo mục 4. Để Sanctum tự kiểm tra hạn từ cột `expires_at`. Yêu cầu: trước mốc hạn ≥1 giây token còn hiệu lực, sau mốc ≥1 giây trả `401 UNAUTHENTICATED`. Hành vi đúng tại giây trùng mốc **không bắt buộc**; nếu Sanctum xử lý khác kỳ vọng, ghi vào README thay vì viết Guard riêng.
- Đăng xuất thu hồi token hiện tại. Flutter lưu token trong bộ lưu trữ bảo mật.
- Dọn token hết hạn: lên lịch `sanctum:prune-expired --hours=24` hằng ngày trong `routes/console.php`; README nêu cách chạy tay khi demo local.
- **Giới hạn chung**: 60 request/phút, theo user ID đã xác thực, theo IP cho route công khai. Dùng chung bucket qua các route; các biến thể update dùng cùng giới hạn.
- **Giới hạn đăng nhập**: dùng `RateLimiter`, khóa theo cặp `email chuẩn hóa|IP`, cửa sổ 60 giây, tối đa **10 lần sai**. Validate định dạng trước; request sai định dạng trả `422` và **không** tính lần sai. Chỉ tăng bộ đếm khi sai thông tin đăng nhập (lần sai thứ 10 vẫn trả `422 INVALID_CREDENTIALS`); request đăng nhập hợp lệ kế tiếp trong cửa sổ trả `429 TOO_MANY_REQUESTS` kèm `Retry-After` (giây). Đăng nhập thành công trước ngưỡng thì xóa bộ đếm. Cho cấu hình được ngưỡng và cửa sổ qua `.env`. Không bắt buộc nguyên tử khi nhiều login đồng thời cùng cặp (xem `PHAM-VI.md`).
- Khi dùng bcrypt, đăng ký và đăng nhập từ chối mật khẩu dài quá 72 byte hoặc có ký tự NUL bằng `422` tại `errors.password`. Giới hạn tính theo byte UTF-8 để tránh việc bcrypt bỏ qua phần sau byte thứ 72.

### 7.4 Google Places

- Đặt `GOOGLE_PLACES_API_KEY` trong môi trường backend để bật gợi ý Places API (New). Giữ giá trị này ngoài Git và ngoài Flutter. Dùng giới hạn khóa và theo dõi mức sử dụng trong Google Cloud.
- Gọi Google khi người dùng tìm, với thời gian chờ ngắn. Phản hồi API của EventHub chỉ gồm các trường gợi ý cần hiển thị. Kết quả gợi ý được dùng trong form, không lưu ở CSDL. [Chính sách Google Places](https://developers.google.com/maps/documentation/places/web-service/policies)

## 8. Mã lỗi

Lỗi trả `code` ổn định và `message` tiếng Việt. Lỗi từng trường thêm `errors` ánh xạ tên trường → danh sách thông báo, ví dụ `errors["schedules.0.capacity"]`.

Với lỗi phát sinh từ Laravel trước hoặc ngoài nghiệp vụ, `400` dùng `BAD_REQUEST`, `405` dùng `METHOD_NOT_ALLOWED` và giữ header `Allow`. Lỗi HTTP 4xx khác chưa có mã riêng dùng `HTTP_ERROR`.

| HTTP | `code` và điều kiện |
|---|---|
| `401` | `UNAUTHENTICATED`: thiếu token hoặc token không còn hiệu lực |
| `403` | `FORBIDDEN`: không phải chủ ở thao tác dành cho chủ, hoặc chủ tự đăng ký buổi của sự kiện mình |
| `404` | `NOT_FOUND`: tài nguyên theo route không tồn tại hoặc đã xóa; DELETE lặp sau khi xóa; hủy đăng ký ở buổi chưa từng đăng ký. (ID buổi sai trong payload cập nhật là lỗi validation `422`) |
| `409` | `EVENT_VERSION_CONFLICT`, `EVENT_CANCELLED`, `EVENT_LOCKED`, `SCHEDULE_NOT_EDITABLE`, `SCHEDULE_ALREADY_STARTED`, `SCHEDULE_FULL`, `SCHEDULE_HAS_ACTIVE_REGISTRATIONS`, `CAPACITY_BELOW_ACTIVE_REGISTRATIONS`, `EVENT_NOT_CANCELLED`, `EVENT_HAS_ACTIVE_REGISTRATIONS` — điều kiện chính xác ở **mục 3**. Lưu ý: `EVENT_LOCKED` dùng chung cho **cập nhật** và **hủy sự kiện**. |
| `413` | `PAYLOAD_TOO_LARGE`: body vượt giới hạn nhận và lớp xử lý còn trả JSON được |
| `503` | `PLACES_UNAVAILABLE`: chức năng gợi ý thiếu cấu hình hoặc chưa nhận được phản hồi hợp lệ từ Google. Ô địa điểm nhập tay vẫn hoạt động. |
| `422` | `VALIDATION_FAILED`: dữ liệu không hợp lệ (email trùng, payload hủy sai dạng hoặc sai giá trị `status`, ngày không tồn tại hoặc trùng, `page` sai, ảnh vượt giới hạn ứng dụng). `INVALID_CREDENTIALS`: đăng nhập sai, thông báo chung |
| `429` | `TOO_MANY_REQUESTS` kèm `Retry-After` |
| `500` | `INTERNAL_ERROR`: không trả chi tiết nội bộ |

## 9. Cache chi tiết — **Mở rộng** (không làm nếu chưa có xác nhận)

Mặc định **không cache**; chi tiết đọc thẳng CSDL bằng eager loading. Chỉ làm khi tôi yêu cầu, theo thiết kế sau:

- Khóa `v1:events:{id}:details`, TTL 60 giây; chỉ cache phần dùng chung (tiêu đề, mô tả, ảnh, lịch tĩnh). Mỗi lần đọc luôn đọc `version` và trạng thái hủy từ MySQL trước; chỉ dùng cache khi `version` khớp. Sự kiện đã xóa trả `404`.
- Số chỗ, đăng ký của người xem, cờ và trạng thái luôn tính mới (đăng ký và hủy đăng ký không đổi `version`).
- Vô hiệu cache sau commit khi cập nhật, hủy sự kiện lần đầu hoặc xóa sự kiện; lỗi vô hiệu cache chỉ ghi log.
- Đo số truy vấn/thời gian lúc cache lạnh và ấm; nếu không giảm đáng kể thì chỉ cache phần mô tả chung.

## 10. Dữ liệu seed cho demo

- `DatabaseSeeder` chạy được ở mọi môi trường; `DemoSeeder` tạo dữ liệu demo và **tính ngày theo thời điểm chạy** (ngày/giờ tương đối so với `now`) để demo đúng vào bất kỳ ngày nào. Chạy lại ngay trước buổi demo bằng `php artisan migrate:fresh --seed`.
- Tài khoản mẫu (mật khẩu chung `password123`): `owner@eventhub.test` (chủ sự kiện), `user1@eventhub.test`, `user2@eventhub.test`.
- Sự kiện mẫu (do `owner` tạo) bao phủ các trạng thái: (a) nhiều buổi, còn chỗ, **mở đăng ký**; (b) buổi **đủ chỗ** (sức chứa 1, đã có 1 đăng ký); (c) **đang diễn ra**; (d) **đã kết thúc**; (e) nhiều ngày, **buổi đầu đã kết thúc, buổi sau còn mở** (để demo cập nhật khi buổi đầu đã qua); (f) **đã hủy** nhưng còn đăng ký còn hiệu lực; (g) **đã hủy**, không còn đăng ký còn hiệu lực (xóa được). Một vài đăng ký của `user1`, `user2` (gồm một đăng ký đã hủy).
- Ảnh mẫu đặt trong `database/seeders/images/` (2–3 file nhỏ), seeder sao chép vào public disk. Seeder ghi trực tiếp vào CSDL nên bỏ qua ràng buộc "giờ bắt đầu sau `now`" của luồng tạo.

## 11. Kịch bản nghiệm thu

Giữ đánh số N1–N14 để đối chiếu với báo cáo. Cột "Mức" lấy từ `PHAM-VI.md`.

| ID | Nội dung kiểm tra | GĐ | Mức |
|---|---|---|---|
| N1 | Email trùng khác hoa/thường; hai yêu cầu tạo cùng email (đồng thời, trên MySQL thật). Đăng nhập sai; khôi phục phiên bằng `/me`; logout thu hồi đúng token. `data.expires_at` = 30 ngày kể từ lúc cấp, đúng định dạng mục 4; `/me` trả `200` trước mốc và `401` sau mốc. Hồ sơ giữ/thay/xóa avatar; từ chối tự gán role hoặc sửa email. | 2 | Lõi |
| N2 | A tạo hai buổi khác ngày và sức chứa; từ chối ngày trùng trong cùng sự kiện; cho phép hai sự kiện cùng ngày. B tìm theo tên, xem ảnh, đăng ký hai buổi độc lập. Hai POST tạo sự kiện hợp lệ giống nhau trả hai `201` với hai ID khác nhau. | 3–4 | Lõi |
| N3 | Bảng 3.1 và 3.2: đăng ký chỗ cuối rồi gửi lại (`200`, giữ ID và `registered_at`); gửi lại sau khi buổi bắt đầu; gửi lại trong sự kiện đã hủy; hủy đăng ký một buổi vẫn giữ buổi kia; hủy đăng ký lặp sau ranh giới giờ trả `200` giữ mốc; đăng ký lại sau khi hủy (`200`, giữ ID, đổi `registered_at`, `cancelled_at=null`); đăng ký lại ở sự kiện đã hủy trả `409 EVENT_CANCELLED`; hủy đăng ký khi chưa từng đăng ký trả `404`; gửi `da_huy` tới route hủy đăng ký trả `422`. | 4 | Lõi |
| N4 | Người khác cập nhật/hủy/xóa sự kiện hoặc xem email người đăng ký nhận `403`; chủ tự đăng ký nhận `403`. Hai người cùng lọc `da_huy` và mở chi tiết: buổi còn chỗ vẫn `mo_dang_ky`, `can_register` cả hai là `false`, `can_cancel_registration` chỉ bật cho người còn đăng ký. | 4 | Lõi |
| N5 | Cập nhật buổi còn người đăng ký (đổi ngày, giờ, địa điểm, sức chứa): giữ ID và đăng ký, lịch mới hiện khi tải lại. Ngày trùng → `422` tại `schedules.i.date`; ID sai/lặp → `422` tại `schedules.i.id`; danh sách rỗng/`null` → `422` tại `schedules`. Xóa buổi còn đăng ký → `409 SCHEDULE_HAS_ACTIVE_REGISTRATIONS`; giảm sức chứa dưới số đăng ký → `409 CAPACITY_BELOW_ACTIVE_REGISTRATIONS`; sức chứa bằng số đăng ký → buổi đóng đăng ký; tăng sức chứa hoặc có người hủy đăng ký → mở lại. Lỗi ở một buổi giữ nguyên toàn bộ dữ liệu cũ. (Dùng fixture `registrations` ở GĐ3; xác nhận lại ở GĐ4.) | 3–4 | Lõi |
| N6 | Hai form cùng `version`: lần đầu thêm buổi, form cũ nhận `409 EVENT_VERSION_CONFLICT` (kể cả khi form chứa buổi đã xóa hoặc sự kiện vừa hủy). Phiên bản hiện hành cập nhật sự kiện đã hủy → `409 EVENT_CANCELLED`. Cập nhật thành công và hủy sự kiện lần đầu tăng `version` đúng một lần; hủy sự kiện lặp, đăng ký, hủy đăng ký giữ `version`. | 3–4 | Lõi |
| N7 | Dùng `Carbon::setTestNow`, kiểm tra điều kiện cập nhật theo **trạng thái**: (a) sự kiện nhiều ngày, buổi đầu đã bắt đầu/kết thúc nhưng buổi sau `mo_dang_ky` → cập nhật mô tả và buổi sau thành công; (b) gửi lại buổi bị khóa nguyên trạng → hợp lệ, đổi hoặc bỏ buổi bị khóa → `409 SCHEDULE_NOT_EDITABLE`; (c) sự kiện `dong_dang_ky` do mọi buổi đầy → cập nhật được; (d) sự kiện chỉ còn buổi đang diễn ra hoặc đã kết thúc → `409 EVENT_LOCKED`; (e) buổi duy nhất chuyển sang `dang_dien_ra` đúng giờ bắt đầu → cập nhật **và hủy sự kiện** đều bị chặn (`409 EVENT_LOCKED`); (f) sự kiện nhiều ngày, buổi đầu đã diễn ra, buổi sau còn `mo_dang_ky` → **hủy sự kiện thành công**, buổi đầu giữ `da_ket_thuc`, `can_edit` và `can_cancel_event` đổi theo cùng điều kiện. Đúng giờ bắt đầu: đăng ký mới và hủy đăng ký (sự kiện chưa hủy) → `409 SCHEDULE_ALREADY_STARTED`. Buổi đầu đầy nhưng buổi sau còn chỗ; buổi cuối đang diễn ra; mọi buổi đã kết thúc. Giờ bắt đầu ≤ `now` (với buổi mới hoặc buổi sửa được) hoặc giờ kết thúc sai → `422` tại trường giờ tương ứng. Một test qua ranh giới ngày/tháng/năm (ví dụ 31-12 23:59 giờ Việt Nam so với UTC). Test đối chiếu danh sách và chi tiết tại ranh giới giờ. | 3–4 | Lõi |
| N8 | Bảng 3.4 và 3.5: xóa sự kiện chưa hủy → `409 EVENT_NOT_CANCELLED`; hủy sự kiện lần đầu, hủy lặp giữ `cancelled_at` và `version` (kể cả khi sự kiện đã bị khóa sau đó); hủy khi sự kiện bị khóa mà chưa hủy → `409 EVENT_LOCKED`; sau hủy chặn đăng ký mới và cập nhật, giữ đăng ký còn hiệu lực, cho người dùng hủy đăng ký sau giờ cũ; xóa khi còn đăng ký còn hiệu lực → `409 EVENT_HAS_ACTIVE_REGISTRATIONS`; sau khi mọi người hủy đăng ký, xóa thành công `200`/`data:null`, buổi và đăng ký đã hủy bị xóa, ảnh được dọn; DELETE lặp, đọc chi tiết hoặc đăng ký vào buổi đã xóa → `404`; gửi `da_huy_dang_ky` tới `/events/{event}` → `422`. | 4 | Lõi |
| N9 | Xóa buổi chỉ còn đăng ký đã hủy; bỏ buổi rồi thêm buổi khác cùng ngày; hoán đổi hai ngày (giữ ID, không còn ngày tạm); giả lập lỗi giữa hai lần cập nhật và xác nhận rollback. | 3 | Lõi |
| N10 | Đồng thời trên MySQL thật (xem `AGENTS.md` mục 6). **Lõi:** (C1) hai tài khoản tranh chỗ cuối → một `201`, một `409 SCHEDULE_FULL`; (C2) hai POST của cùng tài khoản cùng buổi → một `201`, một `200` cùng ID và `registered_at`, đúng một dòng; (C3) hai lần cập nhật cùng `version` đều hợp lệ → một `200`, một `409 EVENT_VERSION_CONFLICT`. **Mở rộng:** (C4) đăng ký vs xóa buổi/giảm sức chứa/hủy sự kiện, cả hai thứ tự; (C5) xóa sự kiện vs người cuối hủy đăng ký; (C6) yêu cầu chờ khóa qua giờ bắt đầu dùng `now` mới. | 4 | C1–C3 Lõi; C4–C6 Mở rộng |
| N11 | Tên trường, kiểu, `null` đúng mục 6, gồm `id` của người đăng ký và hồ sơ thống nhất giữa register/login/`/me`. Enum (`da_huy` chỉ ở sự kiện, `da_huy_dang_ky` ở đăng ký) và cờ. `data`/`meta`/`links` cùng cấp; kích thước 20; link giữ bộ lọc; `page` sai → `422`; trang vượt phạm vi và danh sách rỗng đúng metadata. Phạm vi Khám phá, thứ tự ổn định, ngày không tồn tại, tìm `%` và `_` theo nghĩa đen. | 2–4 | Lõi |
| N12 | PATCH JSON và POST multipart (có/không `_method=PATCH`) qua HTTP thật: cùng quyền và validation; từ chối hủy sự kiện qua multipart; PATCH hủy có trường thừa → `422`. `schedules` hỏng/`null`/object/phần tử sai dạng. Ảnh sai loại, ảnh vừa vượt 5 MB → `422` đúng trường; body vượt giới hạn → `413`; ảnh mới kèm cờ xóa → `422`. Rollback sau khi ghi file thì file mới được dọn. Tải ảnh bìa/avatar bằng GET không Bearer; chi tiết và hồ sơ thiếu token → `401`. *(Mô phỏng Storage trả `false`, xóa file cũ lỗi, deadlock: Mở rộng.)* | 2–3 | Lõi (phần mô phỏng lỗi: Mở rộng) |
| N13 | Cache: làm ấm, cập nhật/hủy/xóa rồi đọc lại; request đọc cũ ghi cache muộn; lỗi vô hiệu cache; đo cache lạnh/ấm. | 5 | Mở rộng |
| N14 | Rate limit: **Lõi** — sai 10 lần rồi lần kế tiếp `429` + `Retry-After`; đăng nhập đúng xóa bộ đếm; lỗi định dạng không tính lần sai; một test giới hạn chung 60/phút. **Mở rộng** — cặp email/IP khác nhau, hết cửa sổ, nhiều route/user/IP, login đồng thời cùng cặp. | 2 | Lõi cơ bản; chi tiết Mở rộng |

Kịch bản đồng thời và kiểm thử UNIQUE/rollback đặc thù phải chạy trên MySQL thật của dự án. Báo rõ nếu một ca chỉ mới chạy trên môi trường thay thế.

N15. Gợi ý địa điểm Google đã được duyệt. Kiểm tra yêu cầu chưa đăng nhập, từ khóa sai, kết quả rỗng, Google lỗi và thiếu khóa. Kiểm tra lưu mã theo buổi bằng JSON và multipart, giữ mã từ client cũ, xóa liên kết và từ chối đổi mã của buổi chỉ đọc.

N16. Thông báo trong app. Kiểm tra đăng ký lặp, đăng ký lại, hủy lặp, người nhận đã đăng ký nhiều buổi, sửa một buổi với nhiều trường, giữ lịch sử sau khi xóa buổi, phân trang, giới hạn truy cập và thời điểm đọc.

## 12. Giai đoạn triển khai

| GĐ | Công việc | Sản phẩm bàn giao và điều kiện nghiệm thu |
|---|---|---|
| 1. Nền tảng | Đọc workspace. Nếu `backend/` chưa có dự án Laravel thì tạo bằng `composer create-project laravel/laravel:^12.0` rồi `php artisan install:api` (cài Sanctum) và báo phiên bản thực tế đã cài; nếu đã có thì dùng lại. Cài `lang/vi` (`php artisan lang:publish`, thêm bản dịch tiếng Việt). Xác nhận phiên bản Laravel/PHP/MySQL; kiểm tra InnoDB, strict mode, múi giờ kết nối, mức cô lập; môi trường test (`eventhub_test`); migration các bảng; `BusinessClock`; Enum; envelope phản hồi và bộ xử lý lỗi chung (`bootstrap/app.php`); seed khung. | Báo cáo phiên bản thực tế; `migrate:fresh` chạy được; test mẫu xanh; phần "Hợp đồng chung" (envelope, lỗi, phân trang) trong README. |
| 2. Tài khoản, hồ sơ | Sanctum, token 30 ngày, đăng ký/đăng nhập/đăng xuất/`/me`, Policy, rate limit, avatar. | Trước khi code: bản nháp ví dụ request/response của nhóm route này trong README. Sau: N1, N11 (phần tài khoản), N12 (phần avatar), N14 (Lõi) xanh. |
| 3. Sự kiện và buổi | Khám phá, `/me/events`, lọc, chi tiết, tạo/cập nhật (điều kiện sửa được theo trạng thái), upload ảnh bìa, `version`, đổi ngày, xóa buổi. Dùng fixture `registrations` nếu API đăng ký chưa có. | Ghi rõ những ca xuyên luồng để hoàn thiện ở GĐ4. N2 (phần tạo), N5, N6, N7, N9, N11, N12 xanh với fixture. |
| 4. Đăng ký, hủy, xóa | Đăng ký buổi, hủy đăng ký, `/me/registrations`, danh sách người đăng ký, hủy sự kiện, xóa sự kiện. | N3, N4, N8, C1–C3 của N10 xanh; hoàn tất các ca xuyên luồng của N2, N5, N6, N7. |
| 5. Bàn giao | Hồi quy toàn bộ; đối chiếu README với hợp đồng; seed demo; (Mở rộng: cache, N13). | README đủ mục 13; `migrate:fresh --seed` rồi demo chạy trọn UC01–UC17 trên local; checklist demo trong `PHAM-VI.md` đã tích. |

Mỗi giai đoạn kết thúc bằng báo cáo theo mẫu ở `AGENTS.md` mục 9 rồi chờ tôi xác nhận OK.

## 13. README bàn giao

README tiếng Việt, gồm: phiên bản thực tế (Laravel/PHP/MySQL); lệnh cài đặt, chạy, migrate, seed, test; tài khoản demo; cấu hình Sanctum, rate limit, (cache nếu có), Storage công khai; **bảng chuyển local → deploy** (mục 7.1); host ảnh dùng trên Android; giới hạn body của môi trường; lệnh dọn token; mô tả hợp đồng từng endpoint (payload, trường nullable, mã lỗi, ví dụ JSON và multipart); các quyết định nghiệp vụ có chủ ý (mục 3.9); bảng đối chiếu kết quả với UC01–UC17.

## 14. Quyết định phát sinh

*(Agent ghi vào đây: vấn đề → lựa chọn → lý do, mỗi quyết định một dòng, trong quá trình triển khai.)*

| Giai đoạn | Vấn đề | Lựa chọn | Lý do |
|---|---|---|---|
| 1 | Các migration khung đã được commit | Bổ sung migration riêng cho từng bảng, đổi cột `users.name` sang `full_name` và giữ dữ liệu hiện có. Dừng nếu các bảng khung sự kiện, buổi hoặc đăng ký đã chứa dòng thiếu dữ liệu nghiệp vụ. | Giữ lịch sử migration và tránh sinh dữ liệu không có căn cứ. |
| 1 | Phạm vi seed khung | Tạo ba tài khoản mẫu trong môi trường `local` hoặc `testing`. Dữ liệu sự kiện và ảnh mẫu làm ở giai đoạn 5. | Có thể kiểm tra seed trên MySQL ngay từ giai đoạn 1. |
| 1 | Bốn cặp migration tạo bảng khung và bổ sung trường | Gộp từng cặp thành một file, giữ tên bốn migration bổ sung trường để Laravel nhận diện lịch sử. CSDL trống tạo trực tiếp bảng đầy đủ, CSDL có bảng khung chạy nhánh nâng cấp. | Giảm từ 10 xuống 6 file và giữ dữ liệu trên CSDL đã tạo trước khi gộp. |
| 2 | Giới hạn kỹ thuật của bcrypt | Giữ trình băm đã dùng ở Giai đoạn 1. Kiểm tra mật khẩu tối đa 72 byte UTF-8 và từ chối ký tự NUL trước khi băm hoặc xác thực. | Giữ khả năng đăng nhập của tài khoản đã dùng bcrypt và tránh coi hai mật khẩu có cùng 72 byte đầu là một. |
| 1 | Tách CSDL ứng dụng và CSDL kiểm thử | Dùng mẫu `.env.testing.example` và ghim PHPUnit vào CSDL `eventhub_test` qua kết nối `mysql`. | Bộ test chạy lại migration trên một CSDL riêng. |
| 5 | Chạy lại seed sau khi đã thao tác với dữ liệu mẫu | Nhận diện tài khoản theo email và sự kiện theo chủ cùng tiêu đề mẫu. Giữ hồ sơ, lịch và đăng ký đã có. Dùng CSDL demo mới hoặc được phép đặt lại khi cần tính lại toàn bộ lịch theo ngày hiện tại. | Có thể nạp mẫu mà vẫn giữ các thao tác đã làm. |
| 5 | Mốc kết thúc của buổi đang diễn ra sát nửa đêm | Giới hạn giờ kết thúc ở `23:59:59` theo giờ Việt Nam. Tại giây đó, buổi mẫu chuyển sang đã kết thúc. | Ngày bắt đầu và kết thúc của một buổi phải giống nhau. |
| Google Maps | Chọn dữ liệu cần giữ trong MySQL | Lưu địa điểm do chủ nhập và mã Google theo từng buổi. Laravel cung cấp gợi ý qua API yêu cầu đăng nhập. | Giữ thông tin phòng và cổng vào, đồng thời mở chỉ đường tới địa điểm đã chọn. |
| Thông báo | Giữ lịch sử sau khi xóa buổi | Lưu nội dung ngay lúc gửi và dùng `ON DELETE SET NULL` cho mã buổi. | Người nhận vẫn đọc được nội dung và app xác định được khi nào còn đích để mở. |

## 15. Tài liệu đối chiếu

- Laravel 12.x: [Database](https://laravel.com/docs/12.x/database), [Sanctum](https://laravel.com/docs/12.x/sanctum), [API Resources](https://laravel.com/docs/12.x/eloquent-resources#pagination), [Routing — form method spoofing](https://laravel.com/docs/12.x/routing#form-method-spoofing), [File Storage](https://laravel.com/docs/12.x/filesystem), [Rate limiting](https://laravel.com/docs/12.x/rate-limiting).
- MySQL: [InnoDB locking reads (`FOR UPDATE`)](https://dev.mysql.com/doc/refman/8.0/en/innodb-locking-reads.html), [InnoDB transaction isolation levels](https://dev.mysql.com/doc/refman/8.0/en/innodb-transaction-isolation-levels.html).
- PHP: [giới hạn kích thước POST](https://www.php.net/manual/en/ini.core.php#ini.post-max-size).
