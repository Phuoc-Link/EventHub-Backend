# EventHub — Prompt triển khai backend

## 1. Phạm vi và cách làm việc

Bạn là Senior Software Engineer và Technical Lead đồng hành triển khai đồ án niên luận EventHub. Hãy xây dựng Laravel REST API trong `backend/` cho ứng dụng Flutter Android sẽ triển khai sau trong `mobile/`. Các mô tả màn hình chỉ dùng để xác định dữ liệu, phản hồi và hành vi cần hỗ trợ khi tích hợp.

- Môi trường mục tiêu gồm Laravel **12.72.0**, PHP **8.2.12** và máy chủ **MariaDB 10.4.32** (client báo Ver 15.1). Dùng InnoDB. Kiểm tra phiên bản thực tế của workspace trước khi thay đổi. Nếu có chênh lệch, báo rõ và xác định ảnh hưởng trước khi đổi phiên bản dự án.
- Phạm vi là sự kiện miễn phí, tổ chức trực tiếp, có một hoặc nhiều ngày, mỗi ngày đúng một buổi. Một tài khoản có thể tham gia sự kiện của người khác và quản lý sự kiện do mình tạo. Role `user` là mặc định; `admin` dành cho mở rộng. Quyền quản lý trong bản đầu dựa trên `creator_id`.
- Giao tiếp, README, `message` và `errors` dùng tiếng Việt tự nhiên. Mã trạng thái API dùng tiếng Việt không dấu dạng snake_case. Nhãn hiển thị dùng tiếng Việt có dấu.
- Đọc cấu trúc hiện có và tái sử dụng mã nguồn phù hợp. Triển khai theo thứ tự ở mục 8. Cuối mỗi giai đoạn, báo cáo và dừng chờ tôi xác nhận **OK**.
- Kiểm tra quyền trước thao tác nghiệp vụ. Khi test lỗi, tìm nguyên nhân và chạy lại sau khi sửa. Giữ các kiểm tra quyền, validation và khóa dữ liệu đúng nghiệp vụ.
- Giữ secrets và `.env` ngoài Git. Cập nhật `.env.example` khi thêm cấu hình, gồm Sanctum, cache và disk lưu ảnh. Mỗi giai đoạn đạt yêu cầu có đề xuất commit message theo Conventional Commits.
- Dùng `backend/prompt-backend.md` làm tài liệu yêu cầu. Nếu thay đổi hoặc bổ sung nghiệp vụ, dữ liệu, API, kiến trúc hay cách xử lý trong quá trình code, cập nhật các mục tương ứng trong cùng giai đoạn và nêu lý do trong báo cáo. Khi triển khai Flutter, áp dụng tương tự cho `mobile/prompt-mobile.md`. Cập nhật cả hai file nếu thay đổi ảnh hưởng cả hai dự án và cả hai file đã tồn tại.
- Hỏi khi thiếu quyết định làm thay đổi nghiệp vụ hoặc chặn triển khai. Với chi tiết nhỏ còn mở, chọn cách đơn giản và ghi lại.

## 2. Use case

| ID | Chức năng | Luồng và tiêu chí hoàn thành |
|---|---|---|
| UC01 | Đăng ký tài khoản | Nhận họ tên sau khi cắt khoảng trắng, dài 2–100 ký tự. Email hợp lệ, tối đa 254 ký tự, chấp nhận mọi tên miền, cắt khoảng trắng và chuyển chữ thường trước khi tra cứu/lưu. Mật khẩu tối thiểu 8 ký tự, có xác nhận trùng khớp. Email trùng trả `422` tại trường `email`, kể cả khi hai request đụng `UNIQUE(email)` đồng thời. Server gán `role=user`. Đăng ký trực tiếp, chưa xác minh email. Flutter chuyển sang đăng nhập và điền sẵn email. |
| UC02 | Đăng nhập | Email và mật khẩu đúng trả token Bearer và tài khoản. Sai thông tin trả thông báo chung và áp dụng giới hạn ở mục 6. Token Sanctum hết hạn sau **30 ngày kể từ khi cấp**, tương đương một tháng theo quy ước của dự án. Khi mở lại app, kiểm tra phiên bằng `GET /me`. Token thiếu, hết hạn hoặc bị thu hồi trả `401`; app yêu cầu đăng nhập lại. |
| UC03 | Đăng xuất | Thu hồi token hiện tại. Flutter xóa phiên cục bộ khi API trả thành công hoặc `401` và điều hướng để nút Quay lại không mở lại màn cần đăng nhập. |
| UC04 | Xem danh sách sự kiện | Hiện sự kiện chưa hủy và còn ít nhất một buổi chưa kết thúc, gồm sự kiện đóng đăng ký và sự kiện do chính tài khoản tạo. Thẻ sự kiện có ảnh, tiêu đề, ngày và địa điểm của buổi đang diễn ra hoặc sắp tới gần nhất, cùng trạng thái sự kiện. Sắp xếp và phân trang theo mục 6. Có ngữ cảnh tải lại và danh sách rỗng cho Flutter. |
| UC05 | Tìm kiếm và lọc | Tìm theo tiêu đề, mô tả hoặc địa điểm của buổi. Kết hợp từ khóa, trạng thái và khoảng ngày theo mục 6. Sự kiện đã hủy hoặc đã kết thúc chỉ hiện khi chọn bộ lọc tương ứng. |
| UC06 | Chi tiết sự kiện | Mọi tài khoản đã đăng nhập có thể mở sự kiện còn tồn tại, kể cả đã hủy hoặc đã kết thúc. Trả ảnh, tiêu đề, mô tả, người tạo (ID, họ tên, email, ảnh đại diện), trạng thái và các buổi theo ngày. Mỗi buổi có ngày, giờ, địa điểm, sức chứa, số người đang đăng ký, số chỗ còn lại, trạng thái và thông tin đăng ký của tài khoản đang xem. Trả các cờ thao tác để Flutter hiển thị nút phù hợp. |
| UC07 | Đăng ký sự kiện | Người tạo đăng ký vào sự kiện của mình nhận `403`. Backend kiểm tra lại dữ liệu hiện tại theo mục 4. Nếu người dùng đang đăng ký buổi này, trả bản ghi hiện tại với `200`, kể cả khi buổi đã đầy, đã bắt đầu hoặc sự kiện đã hủy. Đăng ký lần đầu hoặc đăng ký lại chỉ được phép khi sự kiện chưa hủy, buổi chưa bắt đầu và còn chỗ. Lần đầu tạo bản ghi và trả `201`. Khi đăng ký lại sau khi hủy, dùng bản ghi cũ, cập nhật `registered_at` theo thời điểm hiện tại, đặt `cancelled_at=null` và trả `200`. |
| UC08 | Hủy đăng ký | Người dùng chỉ được hủy đăng ký của mình. Backend kiểm tra lại dữ liệu hiện tại theo mục 4. Nếu chưa từng đăng ký buổi này, trả `404`. Nếu người dùng đã hủy đăng ký, trả `200` và giữ nguyên các mốc thời gian. Nếu sự kiện chưa hủy, người dùng chỉ được hủy đăng ký trước giờ bắt đầu của buổi. Nếu sự kiện đã hủy, người dùng có thể hủy đăng ký kể cả sau giờ tổ chức cũ. Ghi `cancelled_at` một lần và giữ nguyên `registered_at`. Sau khi hủy đăng ký một buổi, buổi đó biến mất khỏi danh sách Đã đăng ký. Nếu người dùng không còn đăng ký buổi nào của sự kiện, bỏ sự kiện khỏi danh sách này. |
| UC09 | Sự kiện đã đăng ký | Phân trang theo sự kiện. Mỗi sự kiện chỉ gồm các buổi người dùng đã đăng ký và chưa hủy đăng ký. Giữ cả buổi đã kết thúc và buổi thuộc sự kiện đã hủy cho đến khi người dùng hủy đăng ký của mình. Hiện trạng thái ở cấp sự kiện và từng buổi. |
| UC10 | Tạo sự kiện | Tiêu đề 3–120 ký tự, mô tả bắt buộc tối đa 3.000 ký tự, ảnh bìa tùy chọn. Phải có ít nhất một buổi. Mỗi buổi có ngày, giờ bắt đầu/kết thúc, địa điểm bắt buộc tối đa 200 ký tự và sức chứa nguyên 1–1.000. Mỗi ngày chỉ có một buổi. Cho phép chọn hôm nay nếu giờ bắt đầu còn ở tương lai. Lấy `creator_id` từ phiên và ghi event cùng các buổi trong một transaction. Flutter khóa nút **Tạo** ngay khi gửi và mở lại khi xử lý xong; mỗi POST hợp lệ được backend xử lý như một yêu cầu tạo độc lập. Thành công mở chi tiết. Lỗi validation giữ form và hiển thị tại đúng trường, đúng buổi. |
| UC11 | Sự kiện đã tạo | Phân trang sự kiện do người gọi tạo, gồm sự kiện đã kết thúc hoặc đã hủy. Trả trạng thái, thống kê theo buổi và cờ thao tác tại mục 6. |
| UC12 | Chỉnh sửa sự kiện | Dùng chung form tạo, bổ sung ID các buổi hiện có và `version` nhận từ chi tiết. Áp dụng quy tắc chỉnh sửa bên dưới và quy trình transaction tại mục 4. |
| UC13 | Hủy sự kiện | Chỉ người tạo được hủy toàn bộ sự kiện trước giờ bắt đầu buổi đầu tiên. Gửi riêng `PATCH /events/{event}` với `{"status":"da_huy"}`. Ghi `events.cancelled_at` trong transaction. Nếu người tạo gửi lại yêu cầu sau khi đã hủy, trả `200` và giữ mốc hủy cũ, kể cả khi giờ tổ chức cũ đã qua. Trạng thái đã hủy chỉ áp dụng ở cấp event. Chặn đăng ký mới và chỉnh sửa. Người đang đăng ký vẫn có thể hủy đăng ký của mình theo UC08. Muốn tổ chức lại thì tạo sự kiện mới. |
| UC14 | Xem danh sách người đăng ký | Chỉ chủ sự kiện được xem danh sách người đang đăng ký theo từng buổi, gồm họ tên, email và thời điểm đăng ký. Trả tổng số người đang đăng ký và phân trang. Cho xem cả sau khi buổi kết thúc hoặc sự kiện bị hủy. |
| UC15 | Xem hồ sơ | Trả họ tên, email, ảnh đại diện và địa chỉ của tài khoản hiện tại. |
| UC16 | Cập nhật hồ sơ | Cập nhật họ tên 2–100 ký tự, địa chỉ tùy chọn tối đa 255 ký tự và avatar. Hỗ trợ giữ, thay hoặc xóa avatar. Từ chối ghi email, mật khẩu hoặc role qua endpoint này. |
| UC17 | Xóa sự kiện đã hủy | Chỉ người tạo được xóa sự kiện đã hủy khi tất cả các buổi không còn người đang đăng ký. Backend kiểm tra lại dữ liệu hiện tại và xóa các bản ghi đăng ký đã được người dùng hủy, các buổi và sự kiện trong cùng transaction theo mục 4. Sau khi lưu thành công, vô hiệu cache và dọn ảnh bìa do ứng dụng quản lý. Flutter xác nhận hủy và xóa bằng hai thao tác riêng. |

Flutter dùng chung thẻ sự kiện cho các danh sách và ảnh mặc định khi URL trống hoặc tải ảnh thất bại. Sau khi tạo, sửa, đăng ký hoặc hủy, dùng phản hồi và tải lại các màn liên quan để lấy dữ liệu hiện hành.

### Quy tắc chỉnh sửa UC12

- Chỉ người tạo sửa khi sự kiện chưa hủy và buổi đầu tiên theo lịch hiện tại chưa bắt đầu. Trước khi lưu, backend kiểm tra quyền sở hữu rồi đối chiếu `version` trong request với `events.version` hiện tại trong cùng transaction theo mục 4. Nếu đã thay đổi, trả `409/EVENT_VERSION_CONFLICT`, giữ nguyên dữ liệu và yêu cầu tải lại chi tiết trước khi lưu tiếp.
- Bỏ trường `schedules` thì giữ nguyên lịch. Khi gửi `schedules`, đó là toàn bộ danh sách sẽ còn lại. Mỗi buổi hiện có gửi `id` và đầy đủ trường. Buổi mới bỏ `id`. Từ chối danh sách rỗng, `null`, ID lặp, ID không tồn tại hoặc thuộc event khác. Bỏ một ID hiện có khỏi danh sách nghĩa là yêu cầu xóa buổi đó.
- **Buổi không còn người đang đăng ký.** Người tạo có thể đổi ngày, giờ bắt đầu, giờ kết thúc, địa điểm, sức chứa hoặc xóa buổi. Khi xóa, backend xóa cùng các bản ghi đăng ký đã được người dùng hủy.
- **Buổi vẫn còn người đang đăng ký.** Người tạo có thể đổi ngày, giờ bắt đầu, giờ kết thúc, địa điểm và sức chứa. Buổi giữ nguyên ID và các đăng ký hiện có. Sức chứa mới phải ít nhất bằng số người đang đăng ký. Backend từ chối xóa buổi trong trường hợp này.
- Sau khi lưu, sự kiện phải còn ít nhất một buổi. Các buổi phải nằm ở những ngày khác nhau, giờ bắt đầu phải ở tương lai và giờ kết thúc phải sau giờ bắt đầu trong cùng ngày. Buổi đầy thì đóng đăng ký trước giờ bắt đầu. Nếu còn chỗ sau khi tăng sức chứa hoặc có người hủy đăng ký, buổi mở lại khi chưa đến giờ bắt đầu.
- `version` là số phiên bản dữ liệu do backend lưu trong `events.version`. Giá trị ban đầu là `1` và tăng khi dữ liệu sự kiện thay đổi theo mục 4. API chi tiết trả số này; Flutter tự gửi lại khi lưu form. Ví dụ, form đang giữ `version=1` nhưng một lần sửa khác đã lưu và tăng lên `2`, backend từ chối form cũ để tránh ghi đè hoặc xóa nhầm buổi. Người dùng không phải nhập trường này.
- Flutter gửi phiên bản đã nhận lúc mở form. Sau cập nhật thành công dùng phiên bản mới. Yêu cầu hủy riêng của UC13 chỉ có `status` và được xử lý theo quy tắc gửi lặp của UC13.

## 3. Trạng thái và thời gian

- Múi giờ nghiệp vụ là `Asia/Ho_Chi_Minh`. Lưu lịch theo giờ Việt Nam bằng `DATE` và `TIME`. Timestamp hệ thống, gồm `registered_at`, `cancelled_at`, `created_at`, `updated_at` và hạn token, dùng UTC ở tầng lưu trữ. Đặt múi giờ kết nối MariaDB là UTC. Với `DATETIME`, ghi và đọc theo quy ước UTC một cách nhất quán.
- API dùng `DD-MM-YYYY` cho ngày và `HH:mm:ss` cho giờ riêng. Timestamp được chuyển sang giờ Việt Nam rồi trả `DD-MM-YYYY HH:mm:ss`; giá trị vắng mặt trả `null`. Parse nghiêm ngặt ngày thật và giờ hợp lệ. Chuyển ngày sang `YYYY-MM-DD` ở tầng dữ liệu. Dùng kiểu ngày/giờ khi so sánh và sắp xếp.
- Dùng một mốc `now` của server cho mỗi request đọc, nhất quán giữa SQL và Resource. Với ghi có khóa, lấy `now` sau khi lấy đủ khóa. Khi tạo hoặc sửa, giờ bắt đầu của mỗi buổi trong lịch sau khi lưu phải lớn hơn `now` và giờ kết thúc phải sau giờ bắt đầu trong cùng ngày.
- **ScheduleStatus**, xét lần lượt: `da_ket_thuc` khi `now >= end`, `dang_dien_ra` khi `now >= start`, `dong_dang_ky` khi đã đủ chỗ, còn lại là `mo_dang_ky`. Trạng thái buổi vẫn phản ánh lịch và số chỗ khi event đã hủy. Cờ đăng ký mới và phép ghi kiểm tra thêm trạng thái event.
- **EventStatus**, xét lần lượt: `da_huy` khi có `events.cancelled_at`, `mo_dang_ky` khi có buổi mở, `da_ket_thuc` khi tất cả buổi đã kết thúc, còn lại `dong_dang_ky`. Trường hợp buổi cuối đang diễn ra và không còn buổi mở thuộc `dong_dang_ky`.
- **RegistrationStatus** là `da_dang_ky` khi `registrations.cancelled_at IS NULL` và `da_huy` trong trường hợp còn lại. Một người được tính là đang đăng ký nếu bản ghi của họ có `cancelled_at=null`, kể cả khi buổi đã kết thúc hoặc sự kiện đã hủy. Số chỗ còn lại bằng sức chứa trừ số người đang đăng ký. Hủy sự kiện giữ nguyên các bản ghi đăng ký.
- Trạng thái được suy ra khi truy vấn hoặc trả phản hồi. Nhãn tương ứng gồm **Mở đăng ký**, **Đóng đăng ký**, **Đang diễn ra**, **Đã kết thúc**, **Đã hủy**. Với lượt cá nhân dùng **Đã đăng ký** và **Đã hủy đăng ký**.

## 4. CSDL và transaction

| Bảng | Trường và ràng buộc chính |
|---|---|
| `users` | `id` PK, `full_name`, `email UNIQUE`, `password` đã băm, `role` mặc định `user`, `avatar_url` và `address` nullable, timestamps. |
| `events` | `id` PK, `creator_id` FK → `users.id`, `title`, `description`, `image_url` và `cancelled_at` nullable, `version` nguyên dương mặc định 1, timestamps. |
| `schedules` | `id` PK, `event_id` FK → `events.id`, `date`, `start_time`, `end_time`, `location`, `capacity`, timestamps, `UNIQUE(event_id,date)`. Định danh nghiệp vụ trong CDM là cặp Event_Id và Date. |
| `registrations` | `id` PK, `user_id` FK → `users.id`, `schedule_id` FK → `schedules.id`, `registered_at`, `cancelled_at` nullable, timestamps, `UNIQUE(user_id,schedule_id)`. |
| `personal_access_tokens` | Bảng do Sanctum quản lý. |

- Dùng `ON DELETE RESTRICT` cho các FK trên. Service xóa theo thứ tự bản ghi đăng ký đã được người dùng hủy → buổi → sự kiện khi áp dụng. Dùng chỉ mục phục vụ truy vấn thực tế, nhất là đếm lượt theo `(schedule_id,cancelled_at)` và lọc danh sách cá nhân. Đếm theo nhóm khi đọc nhiều buổi để tránh N+1.
- Trong transaction, khóa dòng là cách MariaDB cho một yêu cầu giữ quyền cập nhật dòng dữ liệu đến khi lưu thành công hoặc hoàn tác. Ví dụ nếu hai người cùng đăng ký chỗ cuối, yêu cầu thứ hai chờ yêu cầu thứ nhất xử lý xong rồi mới kiểm tra số chỗ hiện tại.
- Mọi thao tác ghi có thể xung đột trên một event dùng cùng thứ tự khóa trong transaction. Khóa hàng event trước bằng `lockForUpdate()`, rồi khóa buổi liên quan theo ID tăng dần. Chỉnh sửa lịch, hủy hoặc xóa event khóa các buổi thuộc event. Đăng ký hoặc hủy lượt khóa buổi đích. Với route chỉ nhận ID buổi, có thể tra `event_id` ngoài transaction để định vị; kiểm tra lại sự tồn tại và quan hệ sau khi lấy khóa. Trả `404` nếu tài nguyên đã bị xóa.
- Sau khi lấy đủ khóa, kiểm tra lại quyền, phiên bản khi áp dụng, giờ nghiệp vụ, bản ghi đăng ký và số người đang đăng ký. Dùng dữ liệu hiện hành. Nếu dùng InnoDB `REPEATABLE READ` và đếm bằng truy vấn đọc thông thường, chỉ mở snapshot từ lần đọc nghiệp vụ sau khi đã lấy đủ khóa. Tất cả đường ghi đăng ký và lịch phải tuân thủ khóa event trước.
- Khi sửa lịch, validate toàn bộ kết quả cuối trước khi ghi. Xóa các bản ghi đăng ký đã được người dùng hủy và buổi bị bỏ nếu buổi đó đủ điều kiện xóa. Chuyển các buổi đổi ngày sang ngày tạm hợp lệ kiểu `DATE`, khác nhau và không trùng ngày hiện tại hoặc ngày đích trong cùng event. Gán ngày đích, cập nhật trường khác rồi thêm buổi mới. Ví dụ hai buổi ngày 25-11 và 26-11 đổi chỗ thì cùng chuyển sang hai ngày tạm trước khi ghi đích. Giữ ID và FK của buổi được giữ. Ngày tạm chỉ tồn tại trong transaction và không đi vào phản hồi hoặc cache. Lỗi bất kỳ bước nào rollback toàn bộ.
- Tăng `events.version` trong cùng transaction khi sửa thành công nội dung, ảnh hoặc lịch, và khi hủy lần đầu. Request hủy lặp giữ phiên bản cũ. Đăng ký và hủy đăng ký không tăng phiên bản sự kiện; các điều kiện liên quan đến số lượt vẫn được kiểm tra lại dưới khóa. Dùng cùng phiên bản để chặn form cũ và kiểm tra cache.
- Bắt lỗi trùng khóa email đúng ràng buộc để trả `422` tại `errors.email`. Các lỗi CSDL khác qua bộ xử lý lỗi chung. Nếu retry transaction do deadlock, bảo đảm mỗi lần thử chỉ thực hiện phần ghi CSDL; việc ghi file, dọn file và vô hiệu cache có vòng đời riêng.

## 5. Kiến trúc backend

| Vị trí | Trách nhiệm |
|---|---|
| `routes/api.php` | Nhóm route v1, middleware Sanctum và throttle. |
| `app/Http/Controllers/Api/V1` | AuthController, ProfileController, EventController, RegistrationController. Điều phối request, quyền, Service và Resource. |
| `app/Http/Requests/V1` | Validate và chuẩn hóa input theo từng nhóm, gồm dữ liệu lồng `schedules`. Có thể gọi Policy trong `authorize()`. |
| `app/Policies` | Kiểm tra chủ sở hữu, quyền xem danh sách đăng ký và quyền thao tác theo tài khoản. |
| `app/Services` | AuthService, EventService, RegistrationService theo độ phức tạp thực tế. EventService sở hữu transaction tạo/sửa/hủy/xóa event; RegistrationService sở hữu transaction ghi lượt. Chỉ tách ScheduleService khi logic lịch đủ lớn hoặc cần tái sử dụng. |
| `app/Models` và `app/Enums` | Quan hệ, cast, scope và enum `UserRole`, `RegistrationStatus`, `ScheduleStatus`, `EventStatus`. |
| `app/Http/Resources/V1` | Định dạng UserResource, EventResource, ScheduleResource, RegistrationResource và phản hồi danh sách. Dùng dữ liệu đã nạp, giữ shape phân trang chung. |
| `bootstrap/app.php` | Chuẩn hóa phản hồi lỗi API, kể cả lỗi trước Controller. |
| `database` và `tests/Feature` | Migration, seed, feature test theo nhóm chức năng. |

Chia sẻ quy tắc trạng thái giữa các đường đọc và dùng cùng tiêu chí trong SQL và Service/Resource. Kiểm thử sự khớp của danh sách và chi tiết tại ranh giới giờ. Giữ nghiệp vụ nhiều bước và transaction trong Service.


## 6. Hợp đồng HTTP

Tất cả route dùng tiền tố `/api/v1`. Client gửi `Accept: application/json` cho JSON và multipart. Chỉ `POST /register` và `POST /login` là công khai. Các route còn lại dùng Bearer token và `auth:sanctum`. Bảng bên dưới dùng đường dẫn tương đối với tiền tố.

| Method và đường dẫn | Request | Thành công và `data` |
|---|---|---|
| `POST /register` | `full_name`, `email`, `password`, `password_confirmation` | `201`, tài khoản. |
| `POST /login` | `email`, `password` | `200`, `{token, token_type, expires_at, user}`. `token_type` là `Bearer`. |
| `POST /logout` | Body rỗng | `200`, `null`. Token đã mất hiệu lực trả `401`. |
| `GET /me` | — | `200`, hồ sơ. |
| `PATCH /me` hoặc `POST /me` multipart | `full_name`, `address`, `avatar`, `remove_avatar` theo quy tắc cập nhật | `200`, hồ sơ. |
| `GET /events` | `q`, `status`, `start_date`, `end_date`, `page` | `200`, danh sách thẻ có phân trang. |
| `GET /events/{event}` | — | `200`, chi tiết. |
| `POST /events` | `title`, `description`, `schedules` và tùy chọn `image`. Nhận JSON khi không có file, multipart khi có file. | `201`, chi tiết. |
| `PATCH /events/{event}` hoặc `POST /events/{event}` multipart | Chỉnh sửa với `version` và trường được phép. Hủy dùng PATCH JSON với đúng `{"status":"da_huy"}`. | `200`, chi tiết. |
| `DELETE /events/{event}` | Body rỗng | `200`, `null`. Gửi lại sau khi đã xóa trả `404`. |
| `GET /me/events` | `page` | `200`, danh sách thẻ cá nhân có buổi và thống kê, phân trang theo sự kiện. |
| `GET /me/registrations` | `page` | `200`, danh sách nhóm, mỗi nhóm là một event và các buổi còn lượt của người gọi, phân trang theo sự kiện. |
| `POST /schedules/{schedule}/registration` | Body rỗng. Lấy tài khoản từ token và buổi từ route. | `201` lần đầu, `200` khi trả lượt hiện có hoặc kích hoạt lại. `data` là lượt. |
| `PATCH /schedules/{schedule}/registration` | JSON `{"status":"da_huy"}` | `200`, bản ghi đăng ký đã được người dùng hủy. |
| `GET /schedules/{schedule}/registrations` | `page` | `200`, danh sách người đang đăng ký. `meta.total` là tổng số người đang đăng ký buổi này. |

### Kiểm tra dữ liệu và cấu trúc phản hồi

- Update event thông thường nhận `version` nguyên dương, kèm ít nhất một trường trong `title`, `description`, `schedules`, `image`, `remove_image`. Có `status` thì xử lý như yêu cầu hủy riêng; chỉ chấp nhận `da_huy` và từ chối dữ liệu chỉnh sửa đi kèm. Trường văn bản và lịch bỏ qua trong request thì giữ nguyên; nếu gửi phải thỏa điều kiện ở UC10–UC12.
- Update hồ sơ nhận ít nhất một trường trong `full_name`, `address`, `avatar`, `remove_avatar`. Trường bỏ qua thì giữ nguyên; `address:null` dùng để xóa địa chỉ. Từ chối trường ngoài danh sách được phép trong các payload ghi và từng buổi, gồm các trường hệ thống như `role`, `creator_id`, `user_id` hoặc `cancelled_at` khi gửi để ghi. `_method` là trường vận chuyển.
- Success dùng `{"data":...}`. Dùng chung một schema phân trang cho các danh sách, cố định tối đa 20 mục mỗi trang. Client gửi `page` để chọn trang, mặc định là trang 1. `meta.per_page` mô tả kích thước trang cố định. Trả `data` là mảng, `meta` gồm tối thiểu `current_page`, `per_page`, `last_page`, `total` và `links` có `first`, `last`, `prev`, `next`. Link giữ tham số lọc. Trang rỗng trả mảng rỗng cùng metadata.
- **Hồ sơ** gồm `id`, `full_name`, `email`, `role`, `avatar_url`, `address`. **Lượt cá nhân** gồm `id`, `schedule_id`, `status`, `registered_at`, `cancelled_at`. **Dòng danh sách người đăng ký** gồm ID lượt, `user` với `id`, `full_name`, `email` và `registered_at`. Chỉ chủ sự kiện truy cập được danh sách người đăng ký theo UC14.
- **Thông tin chung của event** gồm `id`, `title`, `image_url`, `status`, `created_at` và `cancelled_at`. **Thẻ Khám phá** thêm `representative_schedule` với `id`, `date`, `start_time`, `end_time`, `location`. **Chi tiết** thêm `description`, `creator` với `id`, `full_name`, `email` và `avatar_url`, `version`, `updated_at` và `schedules`. Danh sách `/me/events` và `/me/registrations` dùng thông tin chung của event kèm `schedules`. Các buổi trong một event xếp ngày tăng dần.
- **Buổi** gồm `id`, `date`, `start_time`, `end_time`, `location`, `capacity`, `registered_count`, `remaining_slots` và `status`. Trong chi tiết và danh sách cá nhân có `schedules`, mỗi buổi thêm `my_registration`, `can_register` và `can_cancel_registration` theo người gọi. `my_registration` là `null` nếu chưa có bản ghi, hoặc là bản ghi đăng ký của người dùng, kể cả khi họ đã hủy đăng ký. Trong `/me/registrations` chỉ chọn các buổi người dùng chưa hủy đăng ký.
- Chi tiết và `/me/events` luôn có `can_edit`, `can_cancel_event` và `can_delete`. Hai cờ đầu đúng khi người gọi là chủ sự kiện và được phép sửa hoặc hủy lần đầu theo UC12–UC13. `can_delete` đúng khi người gọi là chủ, event đã hủy và mọi buổi đều không còn người đang đăng ký. `can_register` đúng khi người gọi không phải người tạo, hiện không có đăng ký chưa hủy cho buổi đó và đáp ứng các điều kiện đăng ký của UC07. `can_cancel_registration` đúng khi người dùng đang đăng ký buổi đó và được phép hủy đăng ký của mình theo UC08. Cờ là boolean suy ra theo tài khoản, không lưu vào CSDL. API ghi luôn kiểm tra lại điều kiện.
- `image_url` và `avatar_url` có thể `null`; URL có giá trị phải là URL tuyệt đối. API không trả password, token đã lưu dưới dạng hash, hoặc đường dẫn lưu ảnh nội bộ.

### Mã lỗi

Lỗi trả `code` ổn định và `message` tiếng Việt. Với lỗi từng trường, thêm `errors` ánh xạ tên trường đến danh sách thông báo, ví dụ `errors["schedules.0.capacity"]`.

| HTTP | `code` và điều kiện |
|---|---|
| `401` | `UNAUTHENTICATED` khi thiếu token hoặc token không còn hiệu lực. |
| `403` | `FORBIDDEN` khi không phải chủ sự kiện ở thao tác dành cho chủ, hoặc khi chủ tự đăng ký. |
| `404` | `NOT_FOUND` khi tài nguyên không tồn tại, đã bị xóa, hoặc khi yêu cầu hủy đăng ký cho buổi chưa từng đăng ký. ID buổi sai trong payload chỉnh sửa là lỗi validation. |
| `409` | `EVENT_VERSION_CONFLICT` khi phiên bản chỉnh sửa cũ; `EVENT_CANCELLED` khi sửa hoặc đăng ký mới vào event đã hủy; `EVENT_ALREADY_STARTED` khi sửa/hủy lần đầu sau mốc bắt đầu; `SCHEDULE_ALREADY_STARTED` khi đăng ký mới hoặc hủy đăng ký không đủ điều kiện giờ; `SCHEDULE_FULL` khi hết chỗ; `SCHEDULE_HAS_ACTIVE_REGISTRATIONS` khi xóa buổi còn người đang đăng ký; `CAPACITY_BELOW_ACTIVE_REGISTRATIONS` khi giảm sức chứa xuống dưới số người đang đăng ký; `EVENT_NOT_CANCELLED` hoặc `EVENT_HAS_ACTIVE_REGISTRATIONS` khi xóa event chưa đủ điều kiện. |
| `422` | `VALIDATION_FAILED` cho trường không hợp lệ, gồm email trùng, payload hỗn hợp sửa/hủy, hoặc ngày không tồn tại. `INVALID_CREDENTIALS` cho thông tin đăng nhập sai, dùng thông báo chung. |
| `429` | `TOO_MANY_REQUESTS` kèm `Retry-After` theo giây. |
| `500` | `INTERNAL_ERROR` cho lỗi ngoài dự kiến, không trả chi tiết nội bộ. |

### Tìm kiếm, lọc và sắp xếp

- `q` cắt khoảng trắng đầu/cuối, tối đa 255 ký tự. Từ khóa rỗng sau chuẩn hóa được xem như không lọc. Tìm theo chuỗi con không phân biệt hoa thường trong `title`, `description` hoặc `schedules.location`.
- `status` nhận một mã EventStatus. Bỏ qua thì dùng phạm vi UC04. Khi gửi giá trị hợp lệ, lọc theo chính trạng thái đó; mọi tài khoản đã xác thực được lọc `da_huy` và `da_ket_thuc`.
- `start_date` và `end_date` dùng `DD-MM-YYYY`, chấp nhận một hoặc cả hai đầu, lấy cả ngày đầu và cuối. Khoảng hợp lệ khi `start_date <= end_date` nếu có cả hai. Một event khớp khi có ít nhất một buổi trong khoảng. Kết hợp các bộ lọc bằng AND. Nếu từ khóa khớp tiêu đề hoặc mô tả, chỉ cần có một buổi khớp khoảng ngày. Nếu từ khóa chỉ khớp địa điểm, cùng một buổi phải khớp địa điểm và khoảng ngày. Mỗi event xuất hiện một lần, phân trang sau lọc.
- Bộ lọc quyết định event nào xuất hiện. Buổi đại diện được chọn từ toàn bộ lịch của event. Danh sách mặc định và lọc mở/đóng dùng buổi chưa kết thúc có giờ bắt đầu sớm nhất, gồm buổi đang diễn ra, sắp theo giờ bắt đầu tăng dần rồi ID event tăng dần. Với `da_ket_thuc`, dùng buổi cuối, sắp theo thời điểm kết thúc giảm dần rồi ID event giảm dần. Với `da_huy`, dùng buổi đầu theo lịch cũ, sắp theo `cancelled_at` giảm dần rồi ID event giảm dần.
- `/me/events` sắp theo thời điểm tạo giảm dần rồi ID event giảm dần. `/me/registrations` nhóm và sắp theo `MAX(registered_at)` của đăng ký chưa bị người dùng hủy giảm dần rồi ID event giảm dần. Danh sách của chủ theo từng buổi sắp theo `registered_at` giảm dần rồi ID lượt giảm dần.

### Multipart và vòng đời ảnh

`remove_avatar` là trường Flutter gửi khi người dùng chọn **Xóa ảnh đại diện**. Gửi `remove_avatar: true` trong JSON hoặc `remove_avatar=1` trong multipart. Gửi file `avatar` để thay ảnh. Khi không gửi file và không bật cờ xóa, giữ ảnh hiện tại.

- Nhận PATCH JSON, POST multipart trực tiếp và POST multipart có `_method=PATCH` cho đường cập nhật event và hồ sơ, dùng cùng Controller, FormRequest, Policy, Service và bộ giới hạn. Route POST tạo event là route riêng. Flutter để thư viện đặt multipart boundary.
- Trong JSON, `schedules` là mảng. Trong multipart, gửi đúng một trường văn bản `schedules` chứa JSON của toàn bộ mảng, ví dụ `[{"id":12,"date":"25-11-2026","start_time":"09:00:00","end_time":"11:00:00","location":"Hội trường A","capacity":100}]`. Giải mã một lần. JSON lỗi, kiểu khác mảng hoặc giá trị `null` trả `422` tại `schedules`. Sau đó dùng cùng validation lồng với JSON.
- Tên file part là `image` cho event hoặc `avatar` cho hồ sơ. Nhận JPG, PNG hoặc WebP tối đa 5 MB, kiểm tra loại theo nội dung và dung lượng. Tạo tên file trên server. Giữ ảnh hiện tại khi không gửi file và cờ xóa không bật; gửi file để thay; cờ `remove_image` hoặc `remove_avatar` bằng true để xóa. Từ chối gửi file mới cùng cờ xóa bật. Cờ multipart là `1`/`0`; cờ JSON là boolean. Cấu hình PHP và máy chủ HTTP để nhận ảnh 5 MB cùng phần còn lại của payload.
- Dùng Storage disk cấu hình được. Lưu đường dẫn tương đối trên disk trong cột `events.image_url` hoặc `users.avatar_url`. Khi trả API, tạo URL tuyệt đối từ đường dẫn đó. Nếu ghi file mới thất bại, dừng trước khi ghi tham chiếu. Nếu transaction rollback, dọn file mới. Khi thay hoặc xóa ảnh, lấy đường dẫn cũ từ bản ghi đã khóa. Sau commit, chỉ xóa file cũ do ứng dụng quản lý và không còn được tham chiếu. Nếu dọn file cũ lỗi, ghi log và giữ phản hồi thành công cho thay đổi đã commit. Áp dụng cho cả ảnh bìa và avatar. Nén ảnh phía Flutter là tối ưu sau khi tích hợp tải lên hoạt động.

### Sanctum và rate limit

- Dùng Laravel Validation và Hash cho luồng tài khoản. Dùng `createToken()` cho token Sanctum, cấu hình hạn 30 ngày mặc định và thống nhất hạn phát hành với `expires_at` trong API. Thu hồi token hiện tại khi đăng xuất. Flutter lưu token trong bộ lưu trữ bảo mật.
- Giới hạn chung mặc định 60 request/phút, dùng chung bucket qua các route theo user ID đã xác thực, theo IP cho route công khai. Áp dụng trước xử lý login. Các biến thể update dùng cùng giới hạn.
- Login validate định dạng trước khi kiểm tra bộ đếm sai mật khẩu riêng. Dùng khóa bộ đếm theo cặp email đã chuẩn hóa và IP; cửa sổ 60 giây bắt đầu ở lần sai đầu tiên. Chỉ tăng khi sai thông tin đăng nhập. Lần sai thứ 10 vẫn trả `422/INVALID_CREDENTIALS`. Request login hợp lệ kế tiếp trong cửa sổ trả `429` và `Retry-After`. Đăng nhập thành công trước ngưỡng chặn xóa bộ đếm của cặp. Request sai định dạng trả `422` và không làm tăng bộ đếm sai mật khẩu, trừ khi đã bị bộ giới hạn chung chặn. Kiểm tra, tăng và xóa bộ đếm phải nhất quán khi login đồng thời cho cùng một cặp. Cấu hình được các giới hạn và dùng cache store chia sẻ giữa các tiến trình phục vụ API.

## 7. Cache chi tiết

- Dùng Laravel Cache, khóa cơ sở `v1:events:{id}:details` và TTL mặc định 60 giây. Cache phần dùng chung như tiêu đề, mô tả, ảnh và dữ liệu lịch tĩnh. Đo số truy vấn hoặc thời gian ở cache lạnh/ấm. Nếu cache lịch không giảm đáng kể chi phí đọc, chỉ cache phần mô tả chung và đọc lịch với số lượt theo truy vấn nhóm.
- Mỗi lần đọc chi tiết kiểm tra event còn tồn tại và lấy `version` hiện hành từ MariaDB trước khi dùng cache. Dùng cache có đúng phiên bản, có thể đưa phiên bản vào khóa. Khi nạp cache từ CSDL, chỉ ghi payload cùng phiên bản đã đọc, bằng snapshot đọc nhất quán hoặc kiểm tra lại phiên bản sau khi lấy lịch và bỏ lần nạp nếu phiên bản đã đổi. Một lần đọc cũ ghi cache sau cập nhật không được làm request sau đó dùng lại lịch cũ. Nếu event đã bị xóa thì trả `404`.
- Đọc trạng thái hủy sự kiện, các đăng ký chưa bị người dùng hủy và dữ liệu của tài khoản từ CSDL. Tính trạng thái và cờ bằng mốc thời gian ở mục 3. Dữ liệu cá nhân, trạng thái theo giờ và số chỗ không nằm trong cache dùng chung.
- Vô hiệu cache sau commit sửa/hủy/xóa hoặc thay đổi lịch. Ghi log nếu vô hiệu cache thất bại sau commit; kiểm tra tồn tại và phiên bản vẫn bảo vệ đường đọc. Gom quản lý cache trong EventService và chỉ tách lớp khi có lý do tái sử dụng. Truy vấn danh sách dùng phân trang từ CSDL. Mọi phép ghi và quyết định sức chứa dùng MariaDB trong transaction.

## 8. Giai đoạn triển khai và bàn giao

| Giai đoạn | Công việc và điều kiện nghiệm thu |
|---|---|
| 1. Nền tảng | Đọc workspace, xác nhận phiên bản Laravel/PHP/MariaDB, kiểm tra InnoDB, múi giờ, môi trường test, migration và seed. Chốt hợp đồng dùng chung và giữ schema CSDL nhất quán. |
| 2. Tài khoản và hồ sơ | Sanctum, phiên, token 30 ngày, authorization, rate limit và vòng đời avatar. Chốt hợp đồng của nhóm route trước khi code và kiểm thử. |
| 3. Event và lịch | Khám phá, danh sách tôi tạo, lọc, chi tiết, tạo/sửa, upload, phiên bản, đổi ngày và xóa buổi theo số lượt. Dùng fixture registrations đã lưu nếu API đăng ký chưa có. Ghi những ca xuyên luồng phải hoàn thiện ở Giai đoạn 4. |
| 4. Đăng ký và quản lý hủy/xóa | Đăng ký, hủy đăng ký, danh sách đăng ký, danh sách người đăng ký, hủy và xóa event. Kiểm thử xuyên luồng, thao tác lặp và tranh chấp thực tế trên MariaDB. |
| 5. Cache và bàn giao | Áp dụng và đo cache, kiểm thử hồi quy toàn bộ backend, đối chiếu README với hợp đồng đã chốt. |

Bàn giao mã nguồn trong `backend/`, `.env.example`, migration, seed, Laravel Feature Tests và README tiếng Việt. README ghi phiên bản thực tế, lệnh chạy/migrate/seed/test, cấu hình Sanctum, Storage, cache, cùng hợp đồng từng endpoint có payload, trường nullable, mã lỗi và ví dụ JSON/multipart. Đối chiếu kết quả với UC01–UC17.

### Kịch bản nghiệm thu bắt buộc

1. Email trùng khác hoa thường và hai yêu cầu tạo cùng email. Login sai, khôi phục phiên bằng `/me`, logout thu hồi đúng token, token trước và tại mốc hết hạn. Hồ sơ, giữ/thay/xóa avatar, từ chối tự gán role hoặc sửa email.
2. A tạo hai buổi khác ngày và sức chứa. Từ chối ngày trùng trong cùng event; cho phép hai event cùng ngày. B tìm theo tên, xem ảnh và đăng ký hai buổi độc lập.
3. Đăng ký chỗ cuối, gửi lại ngay và sau khi buổi bắt đầu hoặc event đã hủy. Khi người dùng vẫn đang đăng ký, trả `200` và giữ ID, thời điểm đăng ký. Hủy đăng ký một buổi vẫn giữ buổi kia. Gửi lại yêu cầu hủy sau ranh giới giờ giữ các mốc cũ. Đăng ký lại sau khi hủy cập nhật đúng thời điểm. Hủy đăng ký khi chưa có bản ghi trả `404`.
4. Chủ xem danh sách theo buổi; người khác bị từ chối sửa/hủy/xóa và xem email người đăng ký. Chủ bị chặn tự đăng ký. Hai người cùng tìm bằng `da_huy` và mở chi tiết; cờ hủy đăng ký chỉ bật cho người vẫn đang đăng ký.
5. Đổi ngày, giờ, địa điểm và sức chứa hợp lệ của buổi vẫn còn người đang đăng ký. Xác nhận buổi giữ nguyên ID và các bản ghi đăng ký, người dùng thấy lịch mới khi tải lại. Từ chối ngày trùng, xóa buổi còn người đang đăng ký hoặc giảm sức chứa xuống dưới số người đang đăng ký. Thử ID sai sự kiện, ID lặp, danh sách rỗng hoặc `null`. Giảm sức chứa bằng số người đang đăng ký thì đóng đăng ký. Tăng sức chứa hoặc có người hủy đăng ký thì mở lại khi đủ điều kiện. Lỗi ở một buổi phải hoàn tác toàn bộ lần sửa.
6. Hai bản form dùng cùng phiên bản. Lần sửa đầu thêm một buổi. Lần lưu thứ hai dùng phiên bản cũ nhận `409/EVENT_VERSION_CONFLICT` và buổi mới vẫn còn. Tải lại và lưu với phiên bản hiện hành thành công. Kiểm tra phiên bản khi đổi riêng lịch và khi hủy lặp.
7. Kiểm tra trước, đúng và sau giờ bắt đầu/kết thúc; buổi đầu đầy nhưng buổi sau còn chỗ; buổi cuối đang diễn ra; mọi buổi đã kết thúc. Tạo hoặc dời sang giờ muộn hơn hôm nay. Từ chối giờ bằng hoặc trước `now` và giờ kết thúc sai. Kiểm tra thống nhất UTC/giờ Việt Nam qua ngày mới và qua tháng/năm.
8. Hủy sự kiện trước giờ cho phép, hủy lặp sau giờ cũ giữ mốc hủy. Sau hủy, chặn đăng ký mới và sửa, vẫn hiển thị đăng ký hiện có và cho người dùng hủy đăng ký sau giờ tổ chức cũ. Chỉ xóa được sự kiện đã hủy khi tất cả các buổi không còn người đang đăng ký. Sau khi xóa, kiểm tra buổi và các bản ghi đăng ký đã được người dùng hủy đều đã được xóa, ảnh và cache đã được xử lý, API chi tiết trả `404`.
9. Xóa buổi chỉ còn các bản ghi đăng ký đã được người dùng hủy. Thử bỏ buổi rồi thêm buổi khác cùng ngày. Thử đổi chỗ hai ngày, giữ ID và không còn ngày tạm. Giả lập lỗi giữa hai lượt cập nhật và xác nhận rollback.
10. Dùng kết nối độc lập trên MariaDB 10.4.32 và fixture đã commit. Hai người tranh chỗ cuối chỉ một người thành công. Kiểm tra cả hai thứ tự của đăng ký với giảm sức chứa, xóa buổi hoặc hủy event, và người đăng ký cuối cùng hủy đăng ký với xóa sự kiện. Khi đăng ký thắng trước, thao tác xóa buổi hoặc giảm sức chứa xuống dưới số người đang đăng ký bị chặn. Khi xóa hoặc hủy thắng trước, đăng ký nhận lỗi tương ứng. Kiểm tra dữ liệu cuối và thử request bắt đầu chờ khóa trước giờ, lấy khóa đúng hoặc sau giờ.
11. Kiểm tra schema response, enum, các cờ, phân trang cố định 20 mục và chuyển trang bằng `page`, phạm vi Khám phá, tìm kết hợp địa điểm và ngày trên cùng buổi, thứ tự ổn định, dữ liệu rỗng và ngày không tồn tại.
12. Chạy PATCH JSON, POST multipart và POST có `_method=PATCH` qua HTTP, kiểm tra cùng quyền và validation. Thử JSON của `schedules` sai dạng, ảnh sai loại/quá dung lượng và gửi ảnh kèm cờ xóa. Mô phỏng ghi file mới lỗi, rollback sau khi đã ghi file và xóa file cũ lỗi sau commit. Kiểm tra ảnh hiện hành luôn trỏ đúng.
13. Làm ấm cache, sửa/xóa event hoặc xóa buổi và đọc lại. Mô phỏng request đọc cũ ghi cache sau update. Đọc cùng event bằng hai tài khoản, kiểm tra quyền/lượt cá nhân và số chỗ hiện hành. Đo cache lạnh/ấm.
14. Kiểm tra login sai lần 10/11, cặp email/IP khác nhau, hết cửa sổ, reset do login thành công, lỗi dữ liệu không tính lượt sai và các request đồng thời cùng cặp. Kiểm tra giới hạn chung qua nhiều route, user/IP khác nhau và `Retry-After`.

Kịch bản đồng thời và kiểm thử UNIQUE/rollback đặc thù phải chạy trên MariaDB thực tế của dự án. Báo rõ nếu một ca chỉ mới chạy trên môi trường thay thế.

### Mẫu báo cáo cuối mỗi giai đoạn

1. **Mục tiêu** — Mốc kỹ thuật của giai đoạn.
2. **Đã thực hiện** — File, nghiệp vụ, thay đổi prompt và lý do nếu có.
3. **Kết quả kiểm tra** — Phân biệt `[Đã viết code]`, `[Đã kiểm tra cú pháp]` và `[Đã chạy migration/test thực tế]`. Liệt kê lệnh và kết quả. Nếu thiếu môi trường, ghi phần chưa xác minh và lệnh cần chạy.
4. **Vấn đề và rủi ro còn tồn tại** — Phần phụ thuộc, trường hợp biên hoặc thao tác cần kiểm tra thủ công.
5. **Đề xuất commit** — Commit message theo Conventional Commits khi giai đoạn ổn định.
6. **Trạng thái** — CHỜ XÁC NHẬN OK ĐỂ SANG GIAI ĐOẠN TIẾP THEO.

### Tài liệu đối chiếu

- [Laravel 12.x Database](https://laravel.com/docs/12.x/database) và [Laravel 12.x Sanctum](https://laravel.com/docs/12.x/sanctum).
- [MariaDB FOR UPDATE](https://mariadb.com/docs/server/reference/sql-statements/data-manipulation/selecting-data/for-update) và [MariaDB REPEATABLE READ](https://mariadb.com/docs/server/reference/sql-statements/transactions/transactions-repeatable-read).
