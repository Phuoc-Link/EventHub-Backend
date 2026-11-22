# EventHub — Prompt triển khai backend

## 1. Phạm vi và cách làm việc

Bạn là Senior Software Engineer và Technical Lead đồng hành triển khai đồ án niên luận EventHub. Hãy xây dựng Laravel REST API trong `backend/` cho ứng dụng Flutter Android sẽ triển khai sau trong `mobile/`. Các mô tả màn hình chỉ dùng để xác định dữ liệu, phản hồi và hành vi cần hỗ trợ khi tích hợp.

- Môi trường mục tiêu gồm Laravel **12.72.0**, PHP **8.2.12** và máy chủ **MariaDB 10.4.32** (client báo Ver 15.1). Dùng InnoDB. Kiểm tra phiên bản thực tế của workspace trước khi thay đổi. Nếu có chênh lệch, báo rõ và xác định ảnh hưởng trước khi đổi phiên bản dự án.
- Phạm vi là sự kiện miễn phí, tổ chức trực tiếp, có một hoặc nhiều ngày, mỗi ngày đúng một buổi. Một tài khoản có thể tham gia sự kiện của người khác và quản lý sự kiện do mình tạo. Role `user` là mặc định; `admin` dành cho mở rộng. Quyền quản lý trong bản đầu dựa trên `creator_id`.
- Giao tiếp, README, `message` và `errors` dùng tiếng Việt tự nhiên. Trường `status` dùng mã tiếng Việt không dấu dạng snake_case. Trường `code` của lỗi dùng mã viết hoa ở mục 6. Flutter ánh xạ mã trạng thái sang nhãn tiếng Việt có dấu.
- Đọc cấu trúc hiện có và tái sử dụng mã nguồn phù hợp. Triển khai theo thứ tự ở mục 8. Cuối mỗi giai đoạn, báo cáo và dừng chờ tôi xác nhận **OK**.
- Kiểm tra quyền trước thao tác nghiệp vụ. Khi test lỗi, tìm nguyên nhân và chạy lại sau khi sửa. Giữ các kiểm tra quyền, validation và khóa dữ liệu đúng nghiệp vụ.
- Giữ secrets và `.env` ngoài Git. Cập nhật `.env.example` khi thêm cấu hình, gồm Sanctum, cache và disk lưu ảnh. Mỗi giai đoạn đạt yêu cầu có đề xuất commit message theo Conventional Commits.
- Dùng `backend/prompt-backend.md` làm tài liệu yêu cầu. Nếu thay đổi hoặc bổ sung nghiệp vụ, dữ liệu, API, kiến trúc hay cách xử lý trong quá trình code, cập nhật các mục tương ứng trong cùng giai đoạn và nêu lý do trong báo cáo. Khi triển khai Flutter, áp dụng tương tự cho `mobile/prompt-mobile.md`. Cập nhật cả hai file nếu thay đổi ảnh hưởng cả hai dự án và cả hai file đã tồn tại.
- Hỏi khi thiếu quyết định làm thay đổi nghiệp vụ hoặc chặn triển khai. Với chi tiết nhỏ còn mở, chọn cách đơn giản và ghi lại.

## 2. Use case

| ID | Chức năng | Luồng và tiêu chí hoàn thành |
|---|---|---|
| UC01 | Đăng ký tài khoản | Nhận họ tên sau khi cắt khoảng trắng, dài 2–100 ký tự. Email hợp lệ, tối đa 254 ký tự, chấp nhận mọi tên miền, cắt khoảng trắng và chuyển chữ thường trước khi tra cứu/lưu. Mật khẩu tối thiểu 8 ký tự, có xác nhận trùng khớp. Email trùng trả `422` tại trường `email`, kể cả khi hai request đụng `UNIQUE(email)` đồng thời. Server gán `role=user`. Đăng ký trực tiếp, chưa xác minh email. Flutter chuyển sang đăng nhập và điền sẵn email. |
| UC02 | Đăng nhập | Email và mật khẩu đúng trả token Bearer và tài khoản. Sai thông tin trả thông báo chung và áp dụng giới hạn ở mục 6. Token Sanctum hết hạn sau **30 ngày kể từ khi cấp**, tính theo mục 6. Khi mở lại app, kiểm tra phiên bằng `GET /me`. Token thiếu, hết hạn hoặc bị thu hồi trả `401`. App yêu cầu đăng nhập lại. |
| UC03 | Đăng xuất | Thu hồi token hiện tại. Flutter xóa phiên cục bộ khi API trả thành công hoặc `401` và điều hướng để nút Quay lại không mở lại màn cần đăng nhập. |
| UC04 | Xem danh sách sự kiện | Hiện sự kiện chưa hủy và còn ít nhất một buổi chưa kết thúc, gồm sự kiện đóng đăng ký và sự kiện do chính tài khoản tạo. Thẻ sự kiện có ảnh, tiêu đề, ngày và địa điểm của buổi đang diễn ra hoặc sắp tới gần nhất, cùng trạng thái sự kiện. Sắp xếp và phân trang theo mục 6. Có ngữ cảnh tải lại và danh sách rỗng cho Flutter. |
| UC05 | Tìm kiếm và lọc | Tìm theo tiêu đề, mô tả hoặc địa điểm của buổi. Kết hợp từ khóa, trạng thái và khoảng ngày theo mục 6. Sự kiện đã hủy hoặc đã kết thúc chỉ hiện khi chọn bộ lọc tương ứng. |
| UC06 | Chi tiết sự kiện | Mọi tài khoản đã đăng nhập có thể mở sự kiện còn tồn tại, kể cả đã hủy hoặc đã kết thúc. Trả ảnh, tiêu đề, mô tả, người tạo (ID, họ tên, email, ảnh đại diện), trạng thái và các buổi theo ngày. Mỗi buổi có ngày, giờ, địa điểm, sức chứa, số người đang đăng ký, số chỗ còn lại, trạng thái và thông tin đăng ký của tài khoản đang xem. Trả các cờ thao tác để Flutter hiển thị nút phù hợp. |
| UC07 | Đăng ký sự kiện | Sau khi xác thực, kiểm tra tài nguyên và khóa theo mục 4. Chủ sự kiện tự đăng ký nhận `403/FORBIDDEN`. Nếu đã có lượt đang đăng ký, trả bản ghi hiện tại với `200`, giữ ID và `registered_at`, kể cả khi buổi đầy, đã bắt đầu hoặc event đã hủy. Với lượt mới hoặc đăng ký lại, xét lần lượt event đã hủy (`EVENT_CANCELLED`), `now >= start` của buổi (`SCHEDULE_ALREADY_STARTED`) và hết chỗ (`SCHEDULE_FULL`). Lần đầu tạo bản ghi và trả `201`. Đăng ký lại sau khi người dùng hủy dùng bản ghi cũ, cập nhật `registered_at` theo thời điểm hiện tại, đặt `cancelled_at=null` và trả `200`. |
| UC08 | Hủy đăng ký | Sau khi xác thực, kiểm tra tài nguyên và khóa theo mục 4. Chỉ tra bản ghi của người gọi. Nếu chưa từng đăng ký buổi này, trả `404/NOT_FOUND`. Nếu lượt đã hủy, trả `200` và giữ các mốc thời gian. Với lượt đang đăng ký, trả `409/SCHEDULE_ALREADY_STARTED` khi event chưa hủy và `now >= start` của buổi. Nếu event đã hủy, người dùng có thể hủy lượt kể cả sau giờ tổ chức cũ. Ghi `cancelled_at` một lần và giữ `registered_at`. Buổi đã hủy lượt biến mất khỏi danh sách Đã đăng ký. Nếu người dùng hết lượt đang đăng ký trong event thì bỏ event khỏi danh sách này. |
| UC09 | Sự kiện đã đăng ký | Phân trang theo sự kiện. Mỗi sự kiện chỉ gồm các buổi người dùng đã đăng ký và chưa hủy đăng ký. Giữ cả buổi đã kết thúc và buổi thuộc sự kiện đã hủy cho đến khi người dùng hủy đăng ký của mình. Hiện trạng thái ở cấp sự kiện và từng buổi. |
| UC10 | Tạo sự kiện | Tiêu đề 3–120 ký tự, mô tả bắt buộc tối đa 3.000 ký tự, ảnh bìa tùy chọn. Phải có ít nhất một buổi. Mỗi buổi có ngày, giờ bắt đầu/kết thúc, địa điểm bắt buộc tối đa 200 ký tự và sức chứa nguyên 1–1.000. Mỗi ngày chỉ có một buổi. Cho phép chọn hôm nay nếu giờ bắt đầu còn ở tương lai. Lấy `creator_id` từ phiên và ghi event cùng các buổi trong một transaction. Flutter khóa nút **Tạo** ngay khi gửi và mở lại khi xử lý xong. Mỗi POST hợp lệ được backend xử lý như một yêu cầu tạo độc lập. Thành công mở chi tiết. Lỗi validation giữ form và hiển thị tại đúng trường, đúng buổi. |
| UC11 | Sự kiện đã tạo | Phân trang sự kiện do người gọi tạo, gồm sự kiện đã kết thúc hoặc đã hủy. Trả trạng thái, thống kê theo buổi và cờ thao tác tại mục 6. |
| UC12 | Chỉnh sửa sự kiện | Dùng chung form tạo, bổ sung ID các buổi hiện có và `version` nhận từ chi tiết. Áp dụng quy tắc chỉnh sửa bên dưới và quy trình transaction tại mục 4. |
| UC13 | Hủy sự kiện | Chỉ chủ sự kiện được hủy. Gửi riêng PATCH JSON tới `/events/{event}` với đúng `{"status":"da_huy"}`. Sau khi kiểm tra tài nguyên và quyền dưới khóa, nếu event đã hủy thì trả `200`, giữ `cancelled_at` và `version`, kể cả khi giờ tổ chức cũ đã qua. Hủy lần đầu tại hoặc sau giờ bắt đầu buổi đầu tiên theo lịch hiện hành trả `409/EVENT_ALREADY_STARTED`. Nếu hủy được, ghi `events.cancelled_at` và tăng phiên bản trong cùng transaction. Trạng thái đã hủy áp dụng ở cấp event. Chặn đăng ký mới và chỉnh sửa. Người đang đăng ký vẫn có thể hủy lượt theo UC08. Muốn tổ chức lại thì tạo sự kiện mới. |
| UC14 | Xem danh sách người đăng ký | Chỉ chủ sự kiện được xem danh sách người đang đăng ký theo từng buổi, gồm họ tên, email và thời điểm đăng ký. Trả tổng số người đang đăng ký và phân trang. Cho xem cả sau khi buổi kết thúc hoặc sự kiện bị hủy. |
| UC15 | Xem hồ sơ | Trả họ tên, email, ảnh đại diện và địa chỉ của tài khoản hiện tại. |
| UC16 | Cập nhật hồ sơ | Cập nhật họ tên 2–100 ký tự, địa chỉ tùy chọn tối đa 255 ký tự và avatar. Hỗ trợ giữ, thay hoặc xóa avatar. Từ chối ghi email, mật khẩu hoặc role qua endpoint này. |
| UC17 | Xóa sự kiện đã hủy | Chỉ chủ sự kiện được xóa. Sau khi kiểm tra tài nguyên và quyền dưới khóa, kiểm tra theo thứ tự event chưa hủy (`409/EVENT_NOT_CANCELLED`), rồi còn người đang đăng ký ở bất kỳ buổi nào (`409/EVENT_HAS_ACTIVE_REGISTRATIONS`). Nếu đủ điều kiện, xóa các lượt đã được người dùng hủy, các buổi và event trong cùng transaction theo mục 4. Sau commit, vô hiệu cache và dọn ảnh bìa theo mục 6–7. Trả `200` với `data:null`. DELETE lặp sau khi xóa trả `404/NOT_FOUND`. Flutter xác nhận hủy và xóa bằng hai thao tác riêng. |

Các yêu cầu gửi lại ở UC07, UC08, UC13 và UC17 được xét theo trạng thái hiện tại dưới khóa. Ví dụ, nếu POST đăng ký đến sau khi người dùng đã hủy lượt, xử lý theo nhánh đăng ký lại của UC07.

Flutter dùng chung thẻ sự kiện cho các danh sách. Ảnh bìa và avatar dùng URL công khai theo mục 6. Dùng ảnh mặc định khi URL là `null` hoặc tải ảnh thất bại. Sau thao tác ghi, dùng phản hồi và tải lại các màn liên quan để lấy dữ liệu hiện hành.

### Quy tắc chỉnh sửa UC12

- Chỉ người tạo được sửa sự kiện. Kiểm tra cấu trúc payload trước khi xử lý dữ liệu nghiệp vụ. Trong transaction, sau khi lấy khóa và xác nhận quyền sở hữu, so `version` trong request với `events.version` trước khi kiểm tra ID buổi trong CSDL hoặc các điều kiện chỉnh sửa. Nếu khác, trả `409/EVENT_VERSION_CONFLICT` và yêu cầu Flutter tải lại chi tiết, kể cả khi buổi trong form đã bị xóa hoặc event vừa bị hủy. Với phiên bản khớp, xét lần lượt event đã hủy (`409/EVENT_CANCELLED`) và `now >= start` của buổi đầu tiên theo lịch hiện hành (`409/EVENT_ALREADY_STARTED`).
- Bỏ `schedules` thì giữ lịch hiện hành. Khi gửi `schedules`, đó là toàn bộ danh sách sẽ còn lại. Khi sửa, mỗi buổi hiện có gửi `id` và đầy đủ trường. Buổi mới bỏ `id`. Khi tạo event, các buổi đều bỏ `id`. Danh sách rỗng, `null`, ID lặp, ID không tồn tại hoặc thuộc event khác trả `422/VALIDATION_FAILED`. Báo lỗi cấu trúc tại `schedules` và lỗi ID tại `schedules.i.id`, với `i` là chỉ số từ 0 của buổi trong request. Bỏ một ID hiện có khỏi danh sách nghĩa là yêu cầu xóa buổi đó.
- **Buổi không còn người đang đăng ký.** Người tạo có thể đổi ngày, giờ bắt đầu, giờ kết thúc, địa điểm, sức chứa hoặc xóa buổi. Khi xóa, backend xóa cùng các bản ghi đăng ký đã được người dùng hủy.
- **Buổi vẫn còn người đang đăng ký.** Người tạo có thể đổi ngày, giờ bắt đầu, giờ kết thúc, địa điểm và sức chứa. Buổi giữ ID và các lượt hiện có. Nếu sức chứa trong khoảng 1–1.000 nhưng thấp hơn số người đang đăng ký hiện hành, trả `409/CAPACITY_BELOW_ACTIVE_REGISTRATIONS`. Nếu yêu cầu bỏ buổi vẫn còn người đang đăng ký, trả `409/SCHEDULE_HAS_ACTIVE_REGISTRATIONS`.
- Kiểm tra toàn bộ lịch cuối trước khi ghi, áp dụng cả khi tạo mới. Sự kiện phải còn ít nhất một buổi, mỗi ngày chỉ có một buổi, giờ bắt đầu phải sau `now` và giờ kết thúc phải sau giờ bắt đầu trong cùng ngày. Ngày trùng trả `422/VALIDATION_FAILED` tại `errors["schedules.i.date"]` cho mỗi mục trùng sau mục đầu, theo thứ tự request. Giờ bắt đầu hoặc kết thúc sai trả lỗi tại `schedules.i.start_time` hoặc `schedules.i.end_time` tương ứng. Sức chứa bằng số người đang đăng ký là hợp lệ và buổi đóng đăng ký nếu chưa bắt đầu. Nếu còn chỗ sau khi tăng sức chứa hoặc có người hủy lượt, buổi mở lại khi chưa đến giờ bắt đầu.
- `version` là số phiên bản dữ liệu do backend lưu trong `events.version`. Giá trị ban đầu là `1` và tăng khi dữ liệu sự kiện thay đổi theo mục 4. API chi tiết trả số này; Flutter tự gửi lại khi lưu form. Ví dụ, form đang giữ `version=1` nhưng một lần sửa khác đã lưu và tăng lên `2`, backend từ chối form cũ để tránh ghi đè hoặc xóa nhầm buổi. Người dùng không phải nhập trường này.
- Flutter gửi phiên bản đã nhận lúc mở form. Sau khi lưu thành công, cập nhật phiên bản từ phản hồi. Nếu dữ liệu sau khi chuẩn hóa và áp dụng chỉnh sửa trùng với dữ liệu hiện hành, trả `200` và giữ phiên bản. Yêu cầu hủy riêng của UC13 chỉ có `status` và áp dụng quy tắc gửi lại của UC13.

## 3. Trạng thái và thời gian

- Múi giờ nghiệp vụ là `Asia/Ho_Chi_Minh`. Lưu lịch theo giờ Việt Nam bằng `DATE` và `TIME`. Timestamp hệ thống, gồm `registered_at`, `cancelled_at`, `created_at`, `updated_at` và hạn token, dùng UTC ở tầng lưu trữ. Đặt múi giờ kết nối MariaDB là UTC. Với `DATETIME`, ghi và đọc theo quy ước UTC một cách nhất quán.
- API dùng `DD-MM-YYYY` cho ngày và `HH:mm:ss` cho giờ riêng. Timestamp được chuyển sang giờ Việt Nam rồi trả `DD-MM-YYYY HH:mm:ss`; giá trị vắng mặt trả `null`. Parse nghiêm ngặt ngày thật và giờ hợp lệ. Chuyển ngày sang `YYYY-MM-DD` ở tầng dữ liệu. Dùng kiểu ngày/giờ khi so sánh và sắp xếp.
- Dùng một mốc `now` của server cho mỗi request đọc, nhất quán giữa SQL và Resource. Với ghi có khóa, lấy `now` sau khi lấy đủ khóa. Khi tạo hoặc sửa, giờ bắt đầu của mỗi buổi trong lịch sau khi lưu phải lớn hơn `now` và giờ kết thúc phải sau giờ bắt đầu trong cùng ngày.
- **ScheduleStatus**, xét lần lượt: `da_ket_thuc` khi `now >= end`, `dang_dien_ra` khi `now >= start`, `dong_dang_ky` khi đã đủ chỗ, còn lại là `mo_dang_ky`. Trạng thái buổi vẫn phản ánh lịch và số chỗ khi event đã hủy. Cờ đăng ký mới và phép ghi kiểm tra thêm trạng thái event.
- **EventStatus**, xét lần lượt: `da_huy` khi có `events.cancelled_at`, `mo_dang_ky` khi có buổi mở, `da_ket_thuc` khi tất cả buổi đã kết thúc, còn lại `dong_dang_ky`. Trường hợp buổi cuối đang diễn ra và không còn buổi mở thuộc `dong_dang_ky`.
- **RegistrationStatus** là `da_dang_ky` khi `registrations.cancelled_at IS NULL` và `da_huy` trong trường hợp còn lại. Một người được tính là đang đăng ký nếu bản ghi của họ có `cancelled_at=null`, kể cả khi buổi đã kết thúc hoặc sự kiện đã hủy. Số chỗ còn lại bằng sức chứa trừ số người đang đăng ký. Hủy sự kiện giữ nguyên các bản ghi đăng ký.
- Trạng thái được suy ra khi truy vấn hoặc trả phản hồi. Nhãn tương ứng gồm **Mở đăng ký**, **Đóng đăng ký**, **Đang diễn ra**, **Đã kết thúc**, **Đã hủy**. Với lượt cá nhân dùng **Đã đăng ký** và **Đã hủy đăng ký**. Flutter tự ánh xạ nhãn theo loại trạng thái. Dùng các cờ thao tác ở mục 6 để xác định nút có thể bấm.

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
- Dữ liệu nạp từ route hoặc FormRequest dùng để định vị tài nguyên và kiểm tra cấu trúc đầu vào. Service đọc lại và kiểm tra sự tồn tại, quan hệ event–buổi và quyền từ các dòng đã khóa. Sau khi lấy đủ khóa mới lấy `now`, so phiên bản khi áp dụng, kiểm tra điều kiện và tra lượt hoặc đếm số người đang đăng ký. Với InnoDB `REPEATABLE READ`, nếu dùng SELECT thường để đếm thì truy vấn đọc thường đầu tiên trong transaction phải diễn ra sau khi đã lấy đủ khóa. Tất cả đường ghi đăng ký và lịch phải khóa event trước.
- Khi sửa lịch, validate toàn bộ kết quả cuối trước khi ghi. Xóa các bản ghi đăng ký đã được người dùng hủy và buổi bị bỏ nếu buổi đó đủ điều kiện xóa. Chuyển các buổi đổi ngày sang ngày tạm hợp lệ kiểu `DATE`, khác nhau và không trùng ngày hiện tại hoặc ngày đích trong cùng event. Gán ngày đích, cập nhật trường khác rồi thêm buổi mới. Ví dụ hai buổi ngày 25-11 và 26-11 đổi chỗ thì cùng chuyển sang hai ngày tạm trước khi ghi đích. Giữ ID và FK của buổi được giữ. Ngày tạm chỉ tồn tại trong transaction và không đi vào phản hồi hoặc cache. Lỗi bất kỳ bước nào rollback toàn bộ.
- Tăng `events.version` đúng một lần trong cùng transaction cho mỗi lần sửa có thay đổi nội dung, ảnh hoặc lịch, và cho lần hủy đầu tiên. Chỉnh sửa cho kết quả y hệt, hủy event lặp, đăng ký và hủy đăng ký giữ phiên bản hiện tại. Các điều kiện liên quan đến số lượt vẫn được kiểm tra dưới khóa. Dùng cùng phiên bản để chặn form cũ và kiểm tra cache.
- Bắt lỗi trùng khóa email đúng ràng buộc để trả `422` tại `errors.email`. Các lỗi CSDL khác qua bộ xử lý lỗi chung. Nếu retry do deadlock, mỗi lần thử chạy lại phần CSDL, gồm lấy khóa, lấy `now` mới và kiểm tra toàn bộ điều kiện. Ghi file, dọn file và vô hiệu cache theo vòng đời ở mục 6–7.
- Với phản hồi của yêu cầu ghi thành công, chuẩn bị dữ liệu trả về từ kết quả của chính thao tác trong transaction, dùng `now` của lần xử lý đó khi tính cờ và trạng thái. Chỉ gửi phản hồi sau khi commit thành công. Áp dụng cả với các nhánh gửi lại trả `200`. Không tải lại bằng một request đọc chi tiết sau commit để dựng phản hồi ghi.

## 5. Kiến trúc backend

| Vị trí | Trách nhiệm |
|---|---|
| `routes/api.php` | Nhóm route v1, middleware Sanctum và throttle. |
| `app/Http/Controllers/Api/V1` | AuthController, ProfileController, EventController, RegistrationController. Điều phối request, quyền, Service và Resource. |
| `app/Http/Requests/V1` | Kiểm tra cấu trúc và chuẩn hóa input, gồm dữ liệu lồng `schedules`. Có thể gọi Policy trong `authorize()`. Kiểm tra quyền và điều kiện nghiệp vụ trên dữ liệu đã khóa ở Service theo mục 4. |
| `app/Policies` | Kiểm tra chủ sở hữu, quyền xem danh sách đăng ký và quyền thao tác theo tài khoản. |
| `app/Services` | AuthService, EventService, RegistrationService theo độ phức tạp thực tế. EventService sở hữu transaction tạo/sửa/hủy/xóa event; RegistrationService sở hữu transaction ghi lượt. Chỉ tách ScheduleService khi logic lịch đủ lớn hoặc cần tái sử dụng. |
| `app/Models` và `app/Enums` | Quan hệ, cast, scope và enum `UserRole`, `RegistrationStatus`, `ScheduleStatus`, `EventStatus`. |
| `app/Http/Resources/V1` | Định dạng UserResource, EventResource, ScheduleResource, RegistrationResource và phản hồi danh sách. Dùng dữ liệu đã nạp, giữ shape phân trang chung. |
| `bootstrap/app.php` | Chuẩn hóa phản hồi lỗi API, kể cả lỗi trước Controller. |
| `database` và `tests/Feature` | Migration, seed, feature test theo nhóm chức năng. |

Chia sẻ quy tắc trạng thái giữa các đường đọc và dùng cùng tiêu chí trong SQL và Service/Resource. Kiểm thử sự khớp của danh sách và chi tiết tại ranh giới giờ. Giữ nghiệp vụ nhiều bước và transaction trong Service.


## 6. Hợp đồng HTTP

Các route JSON và multipart bên dưới dùng tiền tố `/api/v1`. Client gửi `Accept: application/json`. Chỉ `POST /register` và `POST /login` là route API công khai. Các route API còn lại dùng Bearer token và `auth:sanctum`. URL tải ảnh công khai được phục vụ riêng theo phần vòng đời ảnh. Bảng dùng đường dẫn tương đối với tiền tố.

| Method và đường dẫn | Request | Thành công và `data` |
|---|---|---|
| `POST /register` | `full_name`, `email`, `password`, `password_confirmation` | `201`, hồ sơ. |
| `POST /login` | `email`, `password` | `200`, `{token, token_type, expires_at, user}`. `token_type` là `Bearer`, `user` là hồ sơ, `expires_at` theo định dạng timestamp ở mục 3. |
| `POST /logout` | Body rỗng | `200`, `null`. Token đã mất hiệu lực trả `401`. |
| `GET /me` | — | `200`, hồ sơ. |
| `PATCH /me` JSON hoặc `POST /me` multipart | `full_name`, `address`, `avatar`, `remove_avatar` theo quy tắc cập nhật. POST multipart chấp nhận gửi trực tiếp hoặc kèm `_method=PATCH`. | `200`, hồ sơ. |
| `GET /events` | `q`, `status`, `start_date`, `end_date`, `page` | `200`, danh sách thẻ có phân trang. |
| `GET /events/{event}` | — | `200`, chi tiết. |
| `POST /events` | `title`, `description`, `schedules` và tùy chọn `image`. Nhận JSON khi không có file, multipart khi có file. | `201`, chi tiết. |
| `PATCH /events/{event}` JSON hoặc `POST /events/{event}` multipart | Chỉnh sửa gửi `version` và trường được phép. POST multipart chấp nhận gửi trực tiếp hoặc kèm `_method=PATCH`. Hủy dùng PATCH JSON với đúng `{"status":"da_huy"}`. | `200`, chi tiết. |
| `DELETE /events/{event}` | Body rỗng | `200`, `null`. Gửi lại sau khi đã xóa trả `404`. |
| `GET /me/events` | `page` | `200`, danh sách thẻ cá nhân có buổi và thống kê, phân trang theo sự kiện. |
| `GET /me/registrations` | `page` | `200`, danh sách nhóm, mỗi nhóm là một event và các buổi còn lượt của người gọi, phân trang theo sự kiện. |
| `POST /schedules/{schedule}/registration` | Body rỗng. Lấy tài khoản từ token và buổi từ route. | `201` lần đầu, `200` khi trả lượt hiện có hoặc kích hoạt lại. `data` là lượt. |
| `PATCH /schedules/{schedule}/registration` | PATCH JSON với đúng `{"status":"da_huy"}`. | `200`, lượt đã được người dùng hủy. |
| `GET /schedules/{schedule}/registrations` | `page` | `200`, danh sách người đang đăng ký. `meta.total` là tổng số người đang đăng ký buổi này. |

### Kiểm tra dữ liệu và cấu trúc phản hồi

- Chỉnh sửa event nhận `version` nguyên dương cùng ít nhất một trường trong `title`, `description`, `schedules`, `image`, `remove_image`. Trường văn bản và lịch bỏ qua thì giữ giá trị hiện hành. Khi gửi, áp dụng UC10–UC12.
- Hủy event và hủy lượt chỉ nhận PATCH JSON với đúng một trường `status` có giá trị `da_huy`. Trả `422/VALIDATION_FAILED` nếu thiếu hoặc sai `status` khi hủy lượt, gửi thêm trường trong payload hủy, hoặc gửi `status` trong request multipart, kể cả khi có `_method=PATCH`. Với PATCH JSON event, có `status` thì xử lý theo hợp đồng hủy.
- Cập nhật hồ sơ nhận ít nhất một trường trong `full_name`, `address`, `avatar`, `remove_avatar`. Trường bỏ qua thì giữ giá trị hiện hành. `address:null` dùng để xóa địa chỉ. Các payload ghi và từng buổi chỉ nhận trường được phép. Trả `422` khi có trường ngoài danh sách, gồm các trường hệ thống như `role`, `creator_id`, `user_id` hoặc `cancelled_at`. Chỉ dùng `_method=PATCH` để chuyển phương thức trong POST multipart cập nhật.
- Phản hồi thành công thông thường dùng `{"data":...}`. Các danh sách phân trang trả `data`, `meta` và `links` ở cùng cấp. `data` là mảng. `meta` gồm ít nhất `current_page`, `per_page`, `last_page` và `total` là số nguyên. `total` là số mục sau lọc, theo đơn vị phân trang của route. `links` gồm `first`, `last`, `prev`, `next`, giữ tham số lọc. `prev` và `next` là `null` khi không có trang tương ứng.
- Kích thước trang là 20. Bỏ `page` thì dùng trang 1. `page` phải là số nguyên dương trong query. Giá trị sai trả `422/VALIDATION_FAILED` tại `errors.page`. Danh sách không có kết quả có `last_page=1` và `total=0`. Trang vượt `last_page` trả `200`, `data:[]`, `meta.current_page` bằng trang yêu cầu và `links.prev`, `links.next` bằng `null`. `first` và `last` vẫn trỏ tới trang đầu và cuối.
- **Hồ sơ** gồm `id`, `full_name`, `email`, `role`, `avatar_url`, `address`. Dùng chung cấu trúc này cho `POST /register`, `GET /me`, cập nhật `/me` và `data.user` của `POST /login`. `avatar_url` và `address` có thể là `null`. **Lượt cá nhân** gồm `id`, `schedule_id`, `status`, `registered_at`, `cancelled_at`. **Dòng danh sách người đăng ký** gồm `id` là ID lượt, `user` với `id`, `full_name`, `email`, và `registered_at` ở cùng cấp với `user`. Chỉ chủ sự kiện truy cập được danh sách theo UC14.
- **Thông tin chung của event** gồm `id`, `title`, `image_url`, `status`, `created_at` và `cancelled_at`. **Thẻ Khám phá** thêm `representative_schedule` với `id`, `date`, `start_time`, `end_time`, `location`. **Chi tiết** thêm `description`, `creator` với `id`, `full_name`, `email` và `avatar_url`, `version`, `updated_at` và `schedules`. Danh sách `/me/events` và `/me/registrations` dùng thông tin chung của event kèm `schedules`. Các buổi trong một event xếp ngày tăng dần.
- **Buổi** gồm `id`, `date`, `start_time`, `end_time`, `location`, `capacity`, `registered_count`, `remaining_slots` và `status`. Trong chi tiết và danh sách cá nhân có `schedules`, mỗi buổi thêm `my_registration`, `can_register` và `can_cancel_registration` theo người gọi. `my_registration` là `null` nếu chưa có bản ghi, hoặc là bản ghi đăng ký của người dùng, kể cả khi họ đã hủy đăng ký. Trong `/me/registrations` chỉ chọn các buổi người dùng chưa hủy đăng ký.
- Chi tiết và `/me/events` luôn có `can_edit`, `can_cancel_event` và `can_delete`. Hai cờ đầu đúng khi người gọi là chủ sự kiện và được phép sửa hoặc hủy lần đầu theo UC12–UC13. `can_delete` đúng khi người gọi là chủ, event đã hủy và mọi buổi đều không còn người đang đăng ký. `can_register` đúng khi người gọi không phải người tạo, hiện không có đăng ký chưa hủy cho buổi đó và đáp ứng các điều kiện đăng ký của UC07. `can_cancel_registration` đúng khi người dùng đang đăng ký buổi đó và được phép hủy đăng ký của mình theo UC08. Cờ là boolean suy ra theo tài khoản. Flutter dùng cờ để bật nút. API ghi kiểm tra theo thứ tự của từng use case, kể cả khi cờ hiện tại là `false` và request gửi lại vẫn có thể trả `200`.
- ID, `capacity`, số đếm và `version` là số nguyên JSON. Các cờ thao tác là boolean JSON. API trả enum `status` theo mục 3 để Flutter tự ánh xạ nhãn.
- `image_url` và `avatar_url` là URL HTTP(S) công khai tuyệt đối hoặc `null` theo quy tắc ảnh bên dưới. API loại khỏi phản hồi mật khẩu, token đã lưu dưới dạng hash và đường dẫn lưu ảnh nội bộ.

### Mã lỗi

Lỗi trả `code` ổn định và `message` tiếng Việt. Với lỗi từng trường, thêm `errors` ánh xạ tên trường đến danh sách thông báo, ví dụ `errors["schedules.0.capacity"]`.

| HTTP | `code` và điều kiện |
|---|---|
| `401` | `UNAUTHENTICATED` khi thiếu token hoặc token không còn hiệu lực. |
| `403` | `FORBIDDEN` khi không phải chủ sự kiện ở thao tác dành cho chủ, hoặc khi chủ tự đăng ký. |
| `404` | `NOT_FOUND` khi tài nguyên theo route không tồn tại hoặc đã bị xóa, khi DELETE lặp sau khi xóa, hoặc khi người gọi hủy lượt ở buổi mình chưa từng đăng ký. ID buổi sai trong payload chỉnh sửa là lỗi validation theo UC12. |
| `409` | `EVENT_VERSION_CONFLICT` khi phiên bản chỉnh sửa cũ. `EVENT_CANCELLED` khi sửa với phiên bản khớp hoặc khi đăng ký mới hay đăng ký lại vào event đã hủy. `EVENT_ALREADY_STARTED` khi sửa hoặc hủy event lần đầu tại hoặc sau giờ bắt đầu buổi đầu. `SCHEDULE_ALREADY_STARTED` khi lượt mới, đăng ký lại hoặc hủy lượt bị chặn theo giờ. `SCHEDULE_FULL` khi lượt mới hoặc đăng ký lại gặp buổi đầy. `SCHEDULE_HAS_ACTIVE_REGISTRATIONS` khi yêu cầu xóa buổi còn người đang đăng ký. `CAPACITY_BELOW_ACTIVE_REGISTRATIONS` khi sức chứa hợp lệ nhưng dưới số người đang đăng ký. `EVENT_NOT_CANCELLED` và `EVENT_HAS_ACTIVE_REGISTRATIONS` theo thứ tự kiểm tra của UC17. |
| `413` | `PAYLOAD_TOO_LARGE` khi kích thước cả body vượt giới hạn nhận và lớp xử lý còn có thể trả JSON. Nếu máy chủ HTTP chặn trước Laravel, Flutter xử lý theo HTTP `413` kể cả khi body ngoài định dạng API. |
| `422` | `VALIDATION_FAILED` cho dữ liệu không hợp lệ, gồm email trùng, payload hủy sai dạng, ngày không tồn tại hoặc trùng trong lịch cuối, `page` sai và file ảnh vượt giới hạn ứng dụng. `INVALID_CREDENTIALS` cho thông tin đăng nhập sai, dùng thông báo chung. |
| `429` | `TOO_MANY_REQUESTS` kèm `Retry-After` theo giây. |
| `500` | `INTERNAL_ERROR` cho lỗi ngoài dự kiến, không trả chi tiết nội bộ. |

### Tìm kiếm, lọc và sắp xếp

- `q` cắt khoảng trắng đầu/cuối, tối đa 255 ký tự. Từ khóa rỗng sau chuẩn hóa được xem như không lọc. Tìm theo chuỗi con không phân biệt hoa thường trong `title`, `description` hoặc `schedules.location`. Tìm `%` và `_` theo nghĩa đen khi người dùng nhập các ký tự này.
- `status` nhận một mã EventStatus. Bỏ qua thì dùng phạm vi UC04. Khi gửi giá trị hợp lệ, lọc theo chính trạng thái đó; mọi tài khoản đã xác thực được lọc `da_huy` và `da_ket_thuc`.
- `start_date` và `end_date` dùng `DD-MM-YYYY`, chấp nhận một hoặc cả hai đầu, lấy cả ngày đầu và cuối. Khoảng hợp lệ khi `start_date <= end_date` nếu có cả hai. Một event khớp khi có ít nhất một buổi trong khoảng. Kết hợp các bộ lọc bằng AND. Nếu từ khóa khớp tiêu đề hoặc mô tả, chỉ cần có một buổi khớp khoảng ngày. Nếu từ khóa chỉ khớp địa điểm, cùng một buổi phải khớp địa điểm và khoảng ngày. Mỗi event xuất hiện một lần, phân trang sau lọc.
- Bộ lọc quyết định event nào xuất hiện. Buổi đại diện được chọn từ toàn bộ lịch của event. Danh sách mặc định và lọc mở/đóng dùng buổi chưa kết thúc có giờ bắt đầu sớm nhất, gồm buổi đang diễn ra, sắp theo giờ bắt đầu tăng dần rồi ID event tăng dần. Với `da_ket_thuc`, dùng buổi cuối, sắp theo thời điểm kết thúc giảm dần rồi ID event giảm dần. Với `da_huy`, dùng buổi đầu theo lịch cũ, sắp theo `cancelled_at` giảm dần rồi ID event giảm dần.
- `/me/events` sắp theo thời điểm tạo giảm dần rồi ID event giảm dần. `/me/registrations` nhóm và sắp theo `MAX(registered_at)` của đăng ký chưa bị người dùng hủy giảm dần rồi ID event giảm dần. Danh sách của chủ theo từng buổi sắp theo `registered_at` giảm dần rồi ID lượt giảm dần.

### Multipart và vòng đời ảnh

`remove_avatar` là trường Flutter gửi khi người dùng chọn **Xóa ảnh đại diện**. Gửi `remove_avatar: true` trong JSON hoặc `remove_avatar=1` trong multipart. Gửi file `avatar` để thay ảnh. Khi không gửi file và không bật cờ xóa, giữ ảnh hiện tại.

- Chỉnh sửa event và hồ sơ nhận PATCH JSON, POST multipart trực tiếp và POST multipart có `_method=PATCH`. Dùng cùng Controller, FormRequest, Policy, Service và bộ giới hạn cho các biến thể. Yêu cầu hủy dùng PATCH JSON riêng theo hợp đồng HTTP. POST tạo event là route riêng. Flutter để thư viện đặt multipart boundary.
- `schedules` là danh sách JSON, mỗi phần tử là một object. Trong multipart, Flutter gửi đúng một trường văn bản `schedules` chứa JSON của toàn bộ danh sách, ví dụ `[{"id":12,"date":"25-11-2026","start_time":"09:00:00","end_time":"11:00:00","location":"Hội trường A","capacity":100}]`. Giải mã trường văn bản một lần và kiểm tra dạng JSON trước khi chuẩn hóa object thành mảng PHP. JSON lỗi, `null` hoặc object thay cho danh sách trả `422` tại `schedules`. Trong danh sách, `id` khi có và `capacity` đều là số nguyên JSON ở cả hai cách gửi. Trong multipart, chuẩn hóa `version` từ chuỗi số nguyên trước khi validate. PATCH JSON nhận `version` dạng số nguyên JSON.
- Tên phần file là `image` cho event hoặc `avatar` cho hồ sơ. Nhận JPG, PNG hoặc WebP. Kiểm tra loại theo nội dung và giới hạn từng file là 5 MB (5.120 KiB). File sai loại hoặc vượt giới hạn ứng dụng trả `422/VALIDATION_FAILED` tại `image` hoặc `avatar`. Cấu hình PHP và máy chủ HTTP để ảnh vừa vượt giới hạn ứng dụng vẫn đến được Laravel, đồng thời chừa chỗ cho multipart và phần còn lại của payload. Cả body vượt giới hạn nhận trả `413` theo bảng mã lỗi.
- Giữ ảnh hiện tại khi bỏ file và cờ xóa không bật. Gửi file để thay hoặc bật `remove_image` hay `remove_avatar` để xóa. Gửi file mới cùng cờ xóa bật trả `422`. Cờ multipart dùng `1` hoặc `0`, cờ JSON dùng boolean. Tên file do server tạo riêng cho mỗi lần tải lên.
- Dùng public Storage disk cấu hình được. CSDL lưu đường dẫn tương đối trên disk trong `events.image_url` hoặc `users.avatar_url`. API trả URL HTTP(S) tuyệt đối, dùng host ảnh mà thiết bị hoặc trình giả lập Android truy cập được. Bất kỳ ai có URL đều có thể GET ảnh bìa và avatar mà không cần Bearer. API chi tiết sự kiện và hồ sơ vẫn yêu cầu Bearer. Khi chưa có ảnh hoặc đã xóa, trả `null`. Với public disk dùng driver local, cấu hình đường dẫn công khai của Laravel và ghi cách thiết lập trong README.
- Xác thực và kiểm tra quyền trước khi ghi file. Khi cập nhật, Service kiểm tra lại quyền trên dòng đã khóa. Ghi file mới một lần ngoài vòng thử lại transaction và trước khi ghi tham chiếu trong CSDL. Xử lý cả lỗi ném ra và kết quả Storage trả `false`. Nếu ghi file thất bại, dừng trước khi ghi tham chiếu. Nếu toàn bộ thao tác thất bại sau khi đã ghi file, dọn file mới sau khi hết các lần thử transaction. Nếu dọn file mới lỗi, ghi log và giữ lỗi gốc của thao tác.
- Khi thay hoặc xóa ảnh, lấy đường dẫn cũ từ dòng event hoặc user đã khóa. Sau commit, chỉ xóa file cũ do ứng dụng quản lý và đã hết tham chiếu. Khi cùng thao tác cần vô hiệu cache, thực hiện và xử lý lỗi hai bước độc lập. Mỗi bước lỗi thì ghi log và vẫn trả kết quả thành công của thay đổi đã commit. Áp dụng cho thay hoặc xóa avatar, thay hoặc xóa ảnh bìa, và xóa event. Nén ảnh phía Flutter là tối ưu sau khi tích hợp tải lên hoạt động.

### Sanctum và rate limit

- Dùng Laravel Validation và Hash cho luồng tài khoản. Dùng `createToken()` cho token Sanctum và đặt hạn mặc định 43.200 phút. Dùng cùng mốc cấp token lưu trong `created_at` để tính mốc hết hạn 30 ngày, theo UTC với độ chính xác đến giây. Đồng bộ mọi kiểm tra hạn của Sanctum với mốc trả trong `data.expires_at` theo định dạng ở mục 3. Token còn hiệu lực ngay trước mốc và hết hiệu lực tại hoặc sau mốc, trả `401/UNAUTHENTICATED`. Khi đăng xuất, thu hồi token hiện tại. Flutter lưu token trong bộ lưu trữ bảo mật.
- Giới hạn chung mặc định 60 request/phút, dùng chung bucket qua các route theo user ID đã xác thực, theo IP cho route công khai. Áp dụng trước xử lý login. Các biến thể update dùng cùng giới hạn.
- Login validate định dạng trước khi kiểm tra bộ đếm sai mật khẩu riêng. Dùng khóa bộ đếm theo cặp email đã chuẩn hóa và IP; cửa sổ 60 giây bắt đầu ở lần sai đầu tiên. Chỉ tăng khi sai thông tin đăng nhập. Lần sai thứ 10 vẫn trả `422/INVALID_CREDENTIALS`. Request login hợp lệ kế tiếp trong cửa sổ trả `429` và `Retry-After`. Đăng nhập thành công trước ngưỡng chặn xóa bộ đếm của cặp. Request sai định dạng trả `422` và không làm tăng bộ đếm sai mật khẩu, trừ khi đã bị bộ giới hạn chung chặn. Kiểm tra, tăng và xóa bộ đếm phải nhất quán khi login đồng thời cho cùng một cặp. Cấu hình được các giới hạn và dùng cache store chia sẻ giữa các tiến trình phục vụ API.

## 7. Cache chi tiết

- Dùng Laravel Cache, khóa cơ sở `v1:events:{id}:details` và TTL mặc định 60 giây. Cache phần dùng chung như tiêu đề, mô tả, ảnh và dữ liệu lịch tĩnh. Đo số truy vấn hoặc thời gian ở cache lạnh/ấm. Nếu cache lịch không giảm đáng kể chi phí đọc, chỉ cache phần mô tả chung và đọc lịch với số lượt theo truy vấn nhóm.
- Mỗi lần đọc chi tiết, đọc event, `version` và trạng thái hủy từ MariaDB trước khi dùng cache. Nếu event đã bị xóa trước thời điểm đọc, trả `404`. Lấy phiên bản, lịch, số lượt đang đăng ký, lượt cá nhân của người gọi và thông tin người tạo từ cùng một ảnh chụp dữ liệu trên cùng kết nối. Có thể dùng transaction đọc ngắn ở `REPEATABLE READ` để các truy vấn đọc thấy cùng một trạng thái dữ liệu.
- Chỉ ghép dữ liệu tĩnh từ cache nếu phiên bản cache khớp phiên bản vừa đọc trong MariaDB. Khi nạp cache, ghi dữ liệu tĩnh với đúng phiên bản của ảnh chụp đó. Có thể đưa phiên bản vào khóa. Request đọc cũ ghi cache muộn vẫn gắn phiên bản cũ, vì vậy request bắt đầu sau lần sửa dùng lịch phiên bản mới.
- Tính trạng thái và cờ bằng cùng mốc thời gian ở mục 3. Cache dùng chung chỉ chứa dữ liệu tĩnh. Đăng ký và hủy lượt có thể làm thay đổi số chỗ hoặc cờ dù `version` giữ nguyên.
- Vô hiệu cache sau commit khi có thay đổi nội dung, ảnh hoặc lịch, hủy lần đầu hoặc xóa event. Ghi log nếu vô hiệu cache thất bại và vẫn trả kết quả thành công đã commit. Kiểm tra tồn tại và phiên bản tại mỗi lần đọc tiếp tục bảo vệ dữ liệu trả về. Gom quản lý cache trong EventService và chỉ tách lớp khi có lý do tái sử dụng. Truy vấn danh sách dùng phân trang từ CSDL. Mọi phép ghi và quyết định sức chứa dùng MariaDB trong transaction.

## 8. Giai đoạn triển khai và bàn giao

| Giai đoạn | Công việc và điều kiện nghiệm thu |
|---|---|
| 1. Nền tảng | Đọc workspace, xác nhận phiên bản Laravel/PHP/MariaDB, kiểm tra InnoDB, múi giờ và mức cô lập transaction, môi trường test, migration và seed. Chốt hợp đồng dùng chung và giữ schema CSDL nhất quán. |
| 2. Tài khoản và hồ sơ | Sanctum, phiên, token 30 ngày, authorization, rate limit và vòng đời avatar. Chốt hợp đồng của nhóm route trước khi code và kiểm thử. |
| 3. Event và lịch | Khám phá, danh sách tôi tạo, lọc, chi tiết, tạo/sửa, upload, phiên bản, đổi ngày và xóa buổi theo số lượt. Dùng fixture registrations đã lưu nếu API đăng ký chưa có. Ghi những ca xuyên luồng phải hoàn thiện ở Giai đoạn 4. |
| 4. Đăng ký và quản lý hủy/xóa | Đăng ký, hủy đăng ký, danh sách đăng ký, danh sách người đăng ký, hủy và xóa event. Kiểm thử xuyên luồng, thao tác lặp và tranh chấp thực tế trên MariaDB. |
| 5. Cache và bàn giao | Áp dụng và đo cache, kiểm thử hồi quy toàn bộ backend, đối chiếu README với hợp đồng đã chốt. |

Bàn giao mã nguồn trong `backend/`, `.env.example`, migration, seed, Laravel Feature Tests và README tiếng Việt. README ghi phiên bản thực tế, lệnh chạy/migrate/seed/test, cấu hình Sanctum, cache, Storage công khai, host ảnh dùng trên Android và giới hạn body của môi trường. Mô tả hợp đồng từng endpoint cùng payload, trường nullable, mã lỗi và ví dụ JSON/multipart. Đối chiếu kết quả với UC01–UC17.

### Kịch bản nghiệm thu bắt buộc

1. Email trùng khác hoa thường và hai yêu cầu tạo cùng email. Login sai, khôi phục phiên bằng `/me` và logout thu hồi đúng token. Kiểm tra `data.expires_at` đúng 30 ngày kể từ khi cấp và đúng định dạng mục 3. `/me` trả `200` ngay trước mốc và `401/UNAUTHENTICATED` tại hoặc sau mốc. Hồ sơ, giữ/thay/xóa avatar, từ chối tự gán role hoặc sửa email.
2. A tạo hai buổi khác ngày và sức chứa. Từ chối ngày trùng trong cùng event, cho phép hai event cùng ngày. B tìm theo tên, xem ảnh và đăng ký hai buổi độc lập. Hai POST tạo event hợp lệ giống nhau trả hai `201` với hai ID event khác nhau.
3. Đăng ký chỗ cuối rồi gửi lại ngay. Dùng dữ liệu thử riêng cho lượt gửi lại sau khi buổi đã bắt đầu và lượt gửi lại trong event đã hủy trước giờ. Với lượt còn hiệu lực, trả `200`, giữ ID và `registered_at`. Hủy đăng ký một buổi vẫn giữ buổi kia. Gửi lại yêu cầu hủy sau ranh giới giờ trả `200` và giữ các mốc. Khi event chưa hủy, buổi chưa bắt đầu và còn chỗ, đăng ký lại sau khi hủy trả `200`, giữ ID, cập nhật `registered_at` và đặt `cancelled_at=null`. Nếu event đã hủy, lần đăng ký lại trả `409/EVENT_CANCELLED`. Hủy khi chưa có lượt trả `404/NOT_FOUND`.
4. Chủ xem danh sách theo buổi. Người khác sửa, hủy, xóa hoặc xem email người đăng ký của event này nhận `403/FORBIDDEN`. Chủ tự đăng ký nhận `403/FORBIDDEN`. Hai người cùng lọc `da_huy` và mở chi tiết. Nếu buổi còn chỗ và chưa bắt đầu, `status` của buổi vẫn là `mo_dang_ky`, `can_register` của cả hai là `false` và `can_cancel_registration` chỉ bật cho người còn lượt.
5. Đổi ngày, giờ, địa điểm và sức chứa hợp lệ của buổi vẫn còn người đang đăng ký. Xác nhận buổi giữ ID và các lượt, người dùng thấy lịch mới khi tải lại. Ngày trùng trả `422` tại `schedules.i.date` của mục trùng sau mục đầu. ID sai sự kiện hoặc ID lặp trả `422` tại `schedules.i.id`. Danh sách rỗng hoặc `null` trả `422` tại `schedules`. Xóa buổi còn lượt trả `409/SCHEDULE_HAS_ACTIVE_REGISTRATIONS`. Giảm sức chứa hợp lệ xuống dưới số lượt trả `409/CAPACITY_BELOW_ACTIVE_REGISTRATIONS`. Sức chứa bằng số lượt làm buổi đóng đăng ký. Tăng sức chứa hoặc hủy lượt có thể mở lại khi đủ điều kiện. Lỗi ở một buổi giữ toàn bộ dữ liệu cũ.
6. Hai form dùng cùng phiên bản. Lần đầu thêm một buổi. Form cũ trả `409/EVENT_VERSION_CONFLICT` và buổi mới vẫn còn. Kiểm tra cùng mã khi form cũ chứa ID buổi đã bị xóa hoặc event vừa bị hủy. Với phiên bản hiện hành, sửa event đã hủy trả `409/EVENT_CANCELLED`. Tải lại một event còn được sửa và lưu với phiên bản hiện hành thành công. Kiểm tra chỉnh sửa riêng lịch hoặc hủy lần đầu tăng phiên bản đúng một lần. Lưu dữ liệu y hệt, hủy lặp, đăng ký và hủy lượt giữ phiên bản.
7. Kiểm tra trước, đúng và sau giờ bắt đầu/kết thúc. Tại đúng giờ bắt đầu, đăng ký mới và hủy lượt lần đầu trên event chưa hủy trả `409/SCHEDULE_ALREADY_STARTED`. Sửa với phiên bản đúng và hủy event lần đầu tại đúng giờ bắt đầu buổi đầu trả `409/EVENT_ALREADY_STARTED`. Kiểm tra buổi đầu đầy nhưng buổi sau còn chỗ, buổi cuối đang diễn ra và mọi buổi đã kết thúc. Tạo hoặc dời sang giờ muộn hơn hôm nay. Giờ bắt đầu bằng hoặc trước `now` và giờ kết thúc sai trả `422` tại trường giờ tương ứng. Kiểm tra thống nhất UTC và giờ Việt Nam qua ngày mới và qua tháng/năm.
8. Xóa event chưa hủy và còn lượt trả `409/EVENT_NOT_CANCELLED`. Hủy lần đầu trước giờ, hủy lặp sau giờ cũ trả `200`, giữ `cancelled_at` và `version`. Sau khi hủy, chặn đăng ký mới và sửa với phiên bản mới, giữ lượt hiện hành và cho người dùng hủy lượt sau giờ tổ chức cũ. Xóa khi còn lượt trả `409/EVENT_HAS_ACTIVE_REGISTRATIONS`. Sau khi mọi người hủy lượt, chủ xóa thành công với `200` và `data:null`. Xác nhận các buổi và lượt đã hủy bị xóa, ảnh và cache được xử lý. Gửi lại DELETE, đọc chi tiết hoặc đăng ký vào buổi đã xóa đều trả `404/NOT_FOUND`.
9. Xóa buổi chỉ còn các bản ghi đăng ký đã được người dùng hủy. Thử bỏ buổi rồi thêm buổi khác cùng ngày. Thử đổi chỗ hai ngày, giữ ID và không còn ngày tạm. Giả lập lỗi giữa hai lượt cập nhật và xác nhận rollback.
10. Dùng kết nối độc lập trên MariaDB 10.4.32 và dữ liệu thử đã commit. Kiểm tra trạng thái cuối sau từng tranh chấp và dùng điểm đồng bộ để kiểm tra cả hai thứ tự theo yêu cầu.

    - Hai tài khoản tranh chỗ cuối. Một request trả `201`, request còn lại trả `409/SCHEDULE_FULL`. Hai POST đồng thời của cùng tài khoản cho cùng một buổi chưa có lượt trả một `201` và một `200` với cùng ID và `registered_at`, CSDL có đúng một dòng.
    - Hai lần sửa đồng thời cùng `version` và đều có thay đổi hợp lệ cho một `200` và một `409/EVENT_VERSION_CONFLICT`.
    - Nếu đăng ký thắng, xóa buổi hoặc giảm sức chứa xuống dưới số lượt bị chặn. Nếu giảm sức chứa thắng và buổi đã đầy, lượt đến sau nhận `409/SCHEDULE_FULL`. Nếu xóa buổi hoặc hủy event thắng, đăng ký mới lần lượt nhận `404/NOT_FOUND` hoặc `409/EVENT_CANCELLED`. Nếu đăng ký thắng trước hủy event, hủy vẫn được phép khi còn trước giờ buổi đầu và lượt vừa tạo được giữ.
    - Nếu DELETE event đã hủy chạy trước khi người cuối hủy lượt, DELETE nhận `409/EVENT_HAS_ACTIVE_REGISTRATIONS`. Nếu hủy lượt commit trước, DELETE có thể thành công.
    - Yêu cầu bắt đầu chờ khóa trước giờ nhưng lấy đủ khóa tại hoặc sau giờ phải dùng mốc mới và trả mã lỗi đúng với thao tác.
11. Kiểm tra JSON đúng tên trường, kiểu và giá trị `null` theo mục 6, gồm `id` của dòng đăng ký và hồ sơ thống nhất giữa đăng ký tài khoản, đăng nhập và `/me`. Kiểm tra enum và cờ thao tác. Kiểm tra `data`, `meta` và `links` cùng cấp, kích thước 20, link giữ bộ lọc, `page` sai trả `422`, trang vượt phạm vi và danh sách rỗng trả mảng rỗng đúng metadata. Kiểm tra phạm vi Khám phá, thứ tự ổn định, ngày không tồn tại, địa điểm và khoảng ngày phải khớp cùng buổi, và tìm `%`, `_` theo nghĩa đen.
12. Chạy PATCH JSON, POST multipart trực tiếp và POST multipart `_method=PATCH` qua HTTP thực tế. Kiểm tra cùng quyền và validation cho chỉnh sửa, từ chối hủy qua multipart hoặc PATCH JSON hủy có trường thừa. Thử `schedules` hỏng, `null`, object thay danh sách và phần tử sai dạng. Thử ảnh sai loại, ảnh vừa vượt 5 MB nhận `422` đúng trường, body vượt giới hạn nhận trả `413` và ảnh mới gửi kèm cờ xóa nhận `422`. Mô phỏng ghi file trả `false` hoặc ném lỗi, rollback cuối cùng sau khi ghi file, lần thử tiếp theo thành công sau deadlock và xóa file cũ lỗi sau commit. Kiểm tra tham chiếu và file hiện hành sau mỗi kết quả. Tải URL ảnh bìa và avatar từ Android qua GET không gửi Bearer. API chi tiết và hồ sơ vẫn trả `401` khi thiếu token.
13. Làm ấm cache rồi sửa, hủy, xóa event hoặc xóa buổi và đọc lại. Mô phỏng request đọc cũ ghi cache sau lần sửa và lỗi vô hiệu cache sau commit. Request mới vẫn dùng lịch đúng phiên bản và trả `404` với event đã xóa. Đọc bằng hai tài khoản và thay đổi lượt khi `version` giữ nguyên, kiểm tra số chỗ, lượt cá nhân và cờ. Mô phỏng thay đổi xen giữa các truy vấn của một lần đọc để xác nhận lịch, số lượt và lượt cá nhân thuộc cùng ảnh chụp dữ liệu. Nếu cả vô hiệu cache và xóa ảnh đều cần chạy, lỗi ở một bước vẫn cho phép bước còn lại chạy. Đo cache lạnh/ấm.
14. Kiểm tra login sai lần 10/11, cặp email/IP khác nhau, hết cửa sổ, reset do login thành công, lỗi dữ liệu không tính lượt sai và các request đồng thời cùng cặp. Kiểm tra giới hạn chung qua nhiều route, user/IP khác nhau và `Retry-After`.

Kịch bản đồng thời và kiểm thử UNIQUE/rollback đặc thù phải chạy trên MariaDB thực tế của dự án. Kiểm tra ảnh và cache sau commit thực tế. Dùng dữ liệu thử và cách dọn dữ liệu phù hợp để transaction bao ngoài của bộ test không trì hoãn commit của thao tác đang kiểm tra. Báo rõ nếu một ca chỉ mới chạy trên môi trường thay thế.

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
- [Laravel 12.x API Resources](https://laravel.com/docs/12.x/eloquent-resources#pagination), [Laravel 12.x Routing](https://laravel.com/docs/12.x/routing#form-method-spoofing) và [Laravel 12.x File Storage](https://laravel.com/docs/12.x/filesystem).
- [PHP Manual về giới hạn kích thước POST](https://www.php.net/manual/en/ini.core.php#ini.post-max-size) và [mã kiểm tra hạn token của Sanctum 4.4.0](https://github.com/laravel/sanctum/blob/v4.4.0/src/Guard.php#L696-L732).
