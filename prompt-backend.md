# Prompt xây dựng ứng dụng di động quản lý và đăng ký sự kiện

Bạn là lập trình viên phụ trách triển khai một ứng dụng niên luận. Hãy xây REST API Laravel với MySQL cho 17 use case dưới đây. Các mô tả giao diện là ngữ cảnh để thiết kế API cho app Flutter Android ở giai đoạn sau. Phạm vi là sự kiện miễn phí, trực tiếp, với một hoặc nhiều ngày tổ chức, mỗi ngày có đúng một khung giờ. Giao diện và thông báo lỗi bằng tiếng Việt. Cùng một tài khoản được tham gia sự kiện của người khác và quản lý sự kiện do mình tạo. Các giới hạn ở đây là mặc định của bản đầu.

# Thứ tự triển khai
Triển khai backend theo từng giai đoạn. Cuối mỗi giai đoạn, báo kết quả và dừng để chờ tôi xác nhận OK. Phạm vi của prompt này kết thúc khi bàn giao backend. Phần mobile được triển khai theo yêu cầu riêng sau đó.

## 1. Yêu cầu theo chức năng

| ID | Chức năng | Luồng và tiêu chí hoàn thành |
|---|---|---|
| UC01 | Đăng ký tài khoản | Nhập họ tên, email, mật khẩu và xác nhận mật khẩu. Tên sau khi cắt khoảng trắng dài 2–100 ký tự. Email đúng định dạng, tối đa 254 ký tự, cắt khoảng trắng và chuyển chữ thường trước khi lưu hoặc tra cứu. Chấp nhận mọi tên miền. Mật khẩu tối thiểu 8 ký tự và xác nhận phải khớp. Email trùng báo lỗi ngay tại trường email. Server luôn gán role=user. Tạo thành công thì chuyển sang đăng nhập và điền sẵn email. Bản đầu đăng ký trực tiếp, chưa có luồng xác minh email. |
| UC02 | Đăng nhập | Nhập email và mật khẩu. Thành công thì nhận token và thông tin tài khoản rồi mở màn Khám phá. Nếu thông tin sai, hiển thị một thông báo chung. Giới hạn số lần thử trên backend. Khi mở lại app, xác minh phiên bằng API tài khoản hiện tại. Token hết hiệu lực thì về màn đăng nhập. Lỗi mạng khi khôi phục phiên thì hiển thị nút thử lại. |
| UC03 | Đăng xuất | Thu hồi token của phiên hiện tại qua API và xóa dữ liệu phiên trên thiết bị khi thành công. Nếu API xác nhận token đã mất hiệu lực, cũng xóa phiên. Nếu mất mạng, báo lỗi và cho thử lại. Khi đã đăng xuất, nút quay lại của Android không mở lại màn hình cần đăng nhập. |
| UC04 | Xem danh sách sự kiện | Mục Khám phá hiển thị sự kiện chưa hủy và còn ít nhất một buổi chưa kết thúc. Bao gồm sự kiện đã đóng đăng ký và sự kiện do mình tạo. Thẻ có ảnh, tên, ngày và địa điểm của buổi đang diễn ra hoặc sắp tới gần nhất, cùng trạng thái tổng hợp. Sắp xếp theo giờ bắt đầu của buổi đó rồi theo ID. Phân trang 20 mục, có tải lại và trạng thái trống. |
| UC05 | Tìm kiếm và lọc | Tìm theo tiêu đề, mô tả hoặc địa điểm của từng buổi. Có thể kết hợp từ khóa với trạng thái sự kiện và khoảng ngày. Sự kiện khớp khoảng ngày nếu có ít nhất một buổi trong khoảng đó. Mình chọn mặc định chỉ hiện sự kiện đã kết thúc hoặc đã hủy khi người dùng chọn bộ lọc tương ứng. |
| UC06 | Xem chi tiết sự kiện | Hiển thị ảnh bìa, tên, mô tả, người tạo và trạng thái sự kiện. Hiển thị từng buổi theo thứ tự ngày, gồm ngày, giờ, địa điểm, sức chứa, số chỗ còn lại, trạng thái và lượt đăng ký của tài khoản hiện tại. Nút Đăng ký hoặc Hủy đăng ký căn cứ vào từng buổi. Chủ sự kiện thấy thao tác quản lý phù hợp. Có thể mở sự kiện đã kết thúc hoặc đã hủy từ danh sách cá nhân. |
| UC07 | Đăng ký tham gia | Chọn và đăng ký từng buổi một. Laravel kiểm tra buổi thuộc sự kiện còn hiệu lực, chưa bắt đầu, còn chỗ và người gọi không phải người tạo. Một tài khoản có tối đa một bản ghi mỗi buổi. Nếu lượt còn hiệu lực, yêu cầu lặp trả lượt hiện tại. Nếu đã tự hủy, kích hoạt lại khi đủ điều kiện. Thành công thì cập nhật chi tiết và mục Đã đăng ký. |
| UC08 | Hủy đăng ký | Xác nhận trước khi hủy lượt của chính mình. Cho phép trước giờ bắt đầu của buổi nếu sự kiện chưa hủy. Nếu sự kiện ở trạng thái hủy, thì người đăng ký có thể hủy đằng ký buổi đó trong sự kiện đó. Hủy một buổi không ảnh hưởng các buổi khác. Chỗ được trả lại đúng một lần. Yêu cầu lặp trả trạng thái đã hủy. |
| UC07–UC08 | Đăng ký và hủy lượt | Khi người dùng lấy chỗ cuối, buổi chuyển sang Đóng đăng ký. Khi một người hủy lượt hợp lệ và buổi có chỗ trở lại, buổi chuyển về Mở đăng ký. Laravel tính lại trạng thái toàn sự kiện sau cả hai thao tác. Nếu còn buổi khác mở đăng ký, sự kiện vẫn Mở đăng ký. |
| UC09 | Xem sự kiện đã đăng ký | Phân trang theo sự kiện, nhóm các buổi mà người dùng còn lượt đăng ký hiệu lực. Hiển thị ảnh, tên, ngày, giờ, địa điểm và trạng thái từng buổi. Giữ các buổi đã kết thúc và các buổi thuộc sự kiện đã hủy để xem lại. Nhãn Đã hủy hiển thị ở cấp sự kiện. Ẩn buổi người dùng tự hủy và bỏ nhóm sự kiện nếu nhóm không còn buổi nào. Sắp xếp nhóm theo thời điểm đăng ký gần nhất, sau đó theo ID. |
| UC10 | Tạo sự kiện | Nhập tiêu đề 3–120 ký tự, mô tả bắt buộc tối đa 3.000 ký tự, ảnh bìa tùy chọn và danh sách có ít nhất một buổi. Mỗi buổi có date, start_time, end_time, location bắt buộc tối đa 200 ký tự và capacity nguyên 1–1.000. Các buổi phải nằm vào những ngày khác nhau và tuân theo quy tắc thời gian ở mục 2, bao gồm trường hợp bắt đầu muộn hơn trong ngày hôm nay. Lưu sự kiện và các buổi trong một transaction, lấy creator_id từ phiên. Đăng thành công mở chi tiết. Khi lỗi, giữ form và hiển thị lỗi đến đúng trường của đúng buổi. Nếu người tạo chưa chọn ảnh, app hiển thị ảnh bìa mặc định. Các danh sách dùng chung widget EventCard, với thông tin và nút bổ sung tùy màn hình.|
| UC11 | Xem sự kiện đã tạo | Phân trang sự kiện của mình, kể cả đã hủy hoặc kết thúc, sắp xếp theo ngày tạo giảm dần rồi theo ID. Hiển thị trạng thái tổng hợp và thống kê theo buổi. Có lối vào form tạo, chi tiết, sửa và danh sách đăng ký theo buổi. Hiển thị nút Xóa sự kiện khi API trả can_delete=true, tức là tài khoản hiện tại là người tạo, sự kiện đã hủy và không còn lượt đăng ký có cancelled_at = null ở bất kỳ buổi nào. |
| UC12 | Chỉnh sửa sự kiện | Mô tả ở dưới |
| UC13 | Hủy sự kiện | Chỉ người tạo được hủy toàn bộ sự kiện trước khi buổi đầu tiên bắt đầu. Sau khi người tạo xác nhận, app gửi PATCH /api/v1/events/{event_id} với JSON {"status":"cancelled"}. Laravel ghi events.cancelled_at trong transaction. Chỉ sự kiện mang nhãn Đã hủy. Các buổi vẫn có trạng thái lịch riêng và đều bị khóa đăng ký mới và hủy lượt. Giữ nguyên dữ liệu đăng ký để người dùng và người tạo xem lại. Yêu cầu hủy lặp của chủ trả kết quả đã hủy. Sự kiện đã hủy không thể chỉnh sửa hoặc khôi phục. Nếu muốn tổ chức lại, người tạo dùng UC10 để tạo sự kiện mới. |
| UC14 | Xem danh sách người đăng ký | Chủ sự kiện chọn một buổi rồi xem số lượt hiệu lực và danh sách tên, email, thời điểm đăng ký. Có phân trang, mặc định mới nhất trước và dùng ID để phân định. Xem được cả sau khi buổi kết thúc hoặc sự kiện bị hủy. |
| UC15 | Xem hồ sơ | Hiển thị họ tên, email, ảnh đại diện và địa chỉ của chính tài khoản. Hiện ảnh mặc định nếu chưa có ảnh hoặc tải ảnh lỗi. |
| UC16 | Cập nhật hồ sơ | Sửa họ tên (2–100 ký tự), địa chỉ tùy chọn tối đa 255 ký tự và ảnh đại diện. Cho phép giữ, thay hoặc xóa ảnh. Email hiển thị ở chế độ chỉ đọc. API chỉ nhận các trường hồ sơ được phép và từ chối thay đổi email, mật khẩu hoặc role qua endpoint này. Thành công thì tải lại hồ sơ. |
| UC17 | Xóa sự kiện đã hủy | Trong mục Tôi tạo, người tạo có thể chọn Xóa sự kiện nếu sự kiện đã hủy và tại thời điểm xóa không còn lượt đăng ký nào có cancelled_at = null ở bất kỳ buổi nào. Các lượt đã tự hủy không cản trở việc xóa. App hỏi xác nhận xóa vĩnh viễn. Laravel khóa sự kiện và các buổi theo thứ tự ở mục 3, kiểm tra lại quyền và điều kiện, rồi xóa các bản ghi đăng ký đã hủy, các buổi và sự kiện trong cùng transaction. Sau khi commit, xóa cache chi tiết và dọn ảnh bìa do sự kiện sở hữu nếu có. Thao tác hủy và thao tác xóa cần xác nhận riêng. |

## UC12 – Chỉnh sửa sự kiện
Chỉ người tạo có quyền chỉnh sửa sự kiện. App dùng chung form tạo sự kiện và điền sẵn thông tin hiện có.
- Người tạo được chỉnh sửa khi sự kiện chưa hủy và buổi đầu tiên chưa bắt đầu. Nút xác nhận là Lưu thay đổi.
- Người tạo có thể sửa thông tin sự kiện, giữ, thay hoặc xóa ảnh bìa, và cập nhật danh sách buổi. Sau khi lưu, sự kiện phải còn ít nhất một buổi. Mỗi buổi phải tuân theo quy tắc thời gian ở mục 2. Có thể dời buổi sang hôm nay nếu giờ bắt đầu mới vẫn ở tương lai.
- Khi gửi danh sách buổi, app gửi ID cho buổi có sẵn và bỏ trường ID đối với buổi mới. Laravel từ chối nếu danh sách rỗng, một ID xuất hiện nhiều lần hoặc ID thuộc sự kiện khác.
- Quyền chỉnh sửa hoặc xóa từng buổi phụ thuộc vào lịch sử đăng ký:

| Tình trạng của buổi | Thao tác được phép |
|---|---|
| Chưa từng có lượt đăng ký | Chỉnh sửa thông tin hoặc xóa buổi, miễn là sự kiện vẫn còn ít nhất một buổi. |
| Từng có lượt đăng ký nhưng không còn lượt hiệu lực | Chỉnh sửa thông tin và giữ bản ghi buổi để tra cứu lịch sử. |
| Đang có lượt đăng ký hiệu lực | Chỉ sửa địa điểm hoặc sức chứa. Sức chứa mới phải ít nhất bằng số lượt đăng ký hiệu lực. |

Nếu sức chứa mới bằng số lượt đăng ký hiệu lực, buổi chuyển sang Đóng đăng ký. Nếu sức chứa tăng và buổi có chỗ trở lại, buổi chuyển sang Mở đăng ký. Laravel tính lại trạng thái của buổi và trạng thái tổng hợp của sự kiện. App làm mới màn hình chi tiết và các danh sách đang hiển thị sự kiện.

## 2. Trạng thái và quy tắc thời gian

- Múi giờ nghiệp vụ là Asia/Ho_Chi_Minh. Mỗi buổi lưu date, start_time và end_time theo giờ Việt Nam. API có thể trả thêm giờ bắt đầu/kết thúc dưới dạng ISO 8601 có offset. Lưu registered_at, cancelled_at và các timestamp hệ thống theo UTC. Backend dùng đồng hồ server để xác định điều kiện thao tác. Khi tạo hoặc cập nhật, kết hợp date và start_time theo múi giờ Việt Nam và yêu cầu thời điểm bắt đầu của mỗi buổi sau khi lưu lớn hơn thời điểm hiện tại. Cho phép ngày hôm nay nếu giờ bắt đầu còn ở tương lai. Từ chối giờ bắt đầu bằng hoặc trước thời điểm hiện tại. Giờ kết thúc phải sau giờ bắt đầu trong cùng ngày.
- Mỗi lịch có bốn trạng thái: Mở đăng ký, Đóng đăng ký, Đang diễn ra và Đã kết thúc. Trạng thái Đã hủy chỉ áp dụng cho toàn sự kiện. Khi sự kiện đã hủy, người dùng vẫn xem được những buổi mình đã đăng ký, nhưng không thể đăng ký mới hoặc hủy lượt ở các buổi đó.
- ScheduleStatus là giá trị suy ra theo thứ tự: **Đã kết thúc** khi tới giờ kết thúc, **Đang diễn ra** khi tới giờ bắt đầu, **Đóng đăng ký** khi chưa bắt đầu nhưng đã đủ chỗ, **Mở đăng ký** khi chưa bắt đầu và còn chỗ. Chỗ được trả lại trước giờ bắt đầu có thể mở đăng ký trở lại. Mặc định bản đầu dùng sức chứa làm điều kiện đóng sớm.
- EventStatus có đúng bốn giá trị. **Đã hủy** khi sự kiện bị hủy. **Mở đăng ký** khi có ít nhất một buổi mở. **Đã kết thúc** khi buổi cuối cùng đã kết thúc. **Đóng đăng ký** cho trường hợp còn lại, bao gồm toàn bộ buổi đã đóng hoặc buổi cuối đang diễn ra và không còn buổi mở. Điều kiện xét theo thứ tự trên. Người dùng thao tác dựa trên trạng thái của từng buổi.
- Sự kiện có ít nhất một buổi. Bản đầu hủy ở cấp sự kiện. Role gồm user và admin để dành mở rộng. Quyền sửa, hủy và xem danh sách đăng ký ở bản đầu dựa trên creator_id.

## 3. Dữ liệu và transaction

| Bảng | Trường chính |
|---|---|
| users | id PK, full_name, email UNIQUE, password đã băm, role mặc định user, avatar_url và address có thể rỗng, timestamps |
| events | id PK, creator_id FK, title, description, image_url có thể rỗng, cancelled_at có thể rỗng, timestamps |
| schedules | id PK, event_id FK, date, start_time, end_time, location, capacity, timestamps. UNIQUE(event_id, date). Trong CDM, định danh nghiệp vụ là cặp Event_Id và Date. |
| registrations | id PK, user_id FK, schedule_id FK, registered_at, cancelled_at có thể rỗng, timestamps. UNIQUE(user_id, schedule_id). |
| personal_access_tokens | Bảng token của Sanctum. |

- RegistrationStatus có thể suy ra từ cancelled_at để tránh lưu trùng trạng thái. Khi đăng ký lại, cập nhật registered_at và xóa cancelled_at. Hủy sự kiện giữ nguyên lượt đăng ký.
- Mọi thao tác ghi có thể xung đột (sửa/hủy/xóa sự kiện, đổi lịch, đăng ký và hủy lượt) khóa hàng event trước, sau đó khóa các hàng schedule liên quan theo ID tăng dần trong transaction. Đọc lại điều kiện và số đăng ký hiệu lực sau khi lấy khóa. Đếm lượt theo nhóm khi đọc nhiều buổi và chuẩn bị dữ liệu trong truy vấn để tránh N+1. Thêm chỉ mục phù hợp cho lịch, danh sách cá nhân và truy vấn đếm lượt hiệu lực theo schedule_id.
- Khi sửa hoặc tạo có ảnh, dọn ảnh mới nếu lưu dữ liệu thất bại. Chỉ dọn ảnh cũ sau khi commit thành công. Chuẩn bị phương án cập nhật nhiều buổi nguyên tử, kể cả khi ngày của hai buổi được đổi chỗ và có ràng buộc duy nhất.

## 4. Cấu trúc code backend

Đọc workspace và tận dụng cây thư mục backend hiện có. Dùng một Flutter app Android trong mobile/ và Laravel REST API trong backend/. 

| Vị trí | Trách nhiệm |
|---|---|
| routes/api.php | Nhóm endpoint v1 và middleware auth:sanctum, throttle. |
| app/Http/Controllers/Api/V1 | AuthController, ProfileController, EventController, RegistrationController. Controller điều phối, gọi Policy và Service. |
| app/Http/Requests/V1 | Auth/LoginRequest, Auth/RegisterRequest, Events/ListEventsRequest, Events/StoreEventRequest, Events/UpdateEventRequest, Profile/UpdateProfileRequest. Validate schedules[] lồng trong request tạo/sửa sự kiện. |
| app/Http/Resources/V1 | UserResource, EventResource, ScheduleResource, RegistrationResource. Định dạng payload, dùng dữ liệu đã nạp. |
| app/Models và app/Enums | User, Event, Schedule, Registration, các quan hệ và scope dùng chung. UserRole, RegistrationStatus, ScheduleStatus và EventStatus. |
| app/Policies | Quyền sở hữu sự kiện và quyền thao tác trên các lượt đăng ký hoặc buổi khi cần. |
| app/Services | AuthService, EventService, ScheduleService, RegistrationService. EventService sở hữu transaction tạo/sửa/hủy/xóa và có thể gọi ScheduleService để xử lý lịch nội bộ. RegistrationService sở hữu transaction đăng ký và hủy lượt. |
| app/Traits và bootstrap/app.php | Nếu dùng ApiResponseTrait cho thành công, giữ đúng cấu trúc phân trang. Định dạng lỗi tập trung qua exception handling kể cả lỗi xảy ra trước controller. |
| database và tests/Feature | Migration, seeder, test theo nhóm Auth, Profile, Event, Schedule và Registration. |

Luồng tạo/sửa buổi đi qua EventController. API đăng ký lấy ID buổi từ route và tài khoản từ token, với request không có body.

## 5. Hợp đồng API và ảnh

Mọi đường dẫn dưới đây dùng tiền tố /api/v1. Flutter gửi Accept: application/json ở HTTP client dùng chung cho cả JSON và multipart. Tất cả API trừ đăng ký tài khoản và đăng nhập cần Bearer token.

| Endpoint | Mục đích |
|---|---|
| POST /register, POST /login, POST /logout | Tài khoản và phiên |
| GET /me, PATCH /me | Xem và cập nhật hồ sơ |
| GET /events?q=&page=, GET /events/{event_id} | Khám phá, tìm và chi tiết |
| POST /events, PATCH /events/{event_id} | Tạo, sửa và hủy sự kiện. Dùng PATCH /api/v1/events/{event_id} để chỉnh sửa hoặc xóa lịch. Khi gửi schedules, đó là danh sách các buổi sẽ còn lại sau khi lưu. Muốn xóa một buổi, bỏ buổi đó khỏi danh sách. Laravel chỉ cho xóa nếu buổi chưa từng có lượt đăng ký. Nếu request không gửi schedules, Laravel giữ nguyên danh sách buổi. Sau khi người tạo xác nhận hủy, app gọi PATCH /api/v1/events/{event_id} với JSON {"status":"cancelled"}. Laravel ghi thời điểm hủy vào events.cancelled_at. Yêu cầu hủy gửi riêng, không kèm dữ liệu chỉnh sửa sự kiện.|
| GET /me/events, GET /me/registrations | Sự kiện đã tạo và đã đăng ký |
| POST /schedules/{schedule_id}/registration, PATCH /schedules/{schedule_id}/registration | Đăng ký và hủy lượt theo buổi |
| GET /schedules/{schedule_id}/registrations | Danh sách người đăng ký của buổi |
| DELETE /events/{event_id} | Xóa vĩnh viễn sự kiện đã hủy đủ điều kiện theo UC17. Trả 403 khi người gọi không phải người tạo, 409 khi sự kiện chưa hủy hoặc vẫn có lượt đăng ký với cancelled_at = null và 404 nếu không tìm thấy sự kiện. |

- Dùng Laravel Validation và Hash để xử lý tài khoản. Sanctum cấp token bằng createToken(), bảo vệ API bằng auth:sanctum và thu hồi token hiện tại khi đăng xuất. Flutter lưu token bằng cơ chế lưu trữ bảo mật.
- Thành công trả data, danh sách phân trang thêm meta và links. Lỗi có code, message và errors nếu có lỗi từng trường. Dùng 401 cho phiên sai, 403 khi thiếu quyền, 404 khi tài nguyên không tồn tại, 409 khi xung đột nghiệp vụ, 422 cho validation và 429 khi vượt giới hạn. Sai thông tin đăng nhập trả 422 với INVALID_CREDENTIALS. Tạo mới trả 201 và cập nhật hoặc xử lý lặp thành công trả 200.
- Ảnh JPG, PNG hoặc WebP tối đa 5 MB. Laravel kiểm tra loại tệp theo nội dung và dung lượng, lưu bằng Storage với tên do server sinh. Trả image_url và avatar_url tuyệt đối, có thể null. Flutter để thư viện tạo multipart boundary. Dùng POST kèm _method=PATCH khi cập nhật multipart. Ghi rõ cách biểu diễn schedules lồng nhau trong multipart. Khi cập nhật, bỏ trường ảnh để giữ, gửi ảnh mới để thay, hoặc cờ remove_image/remove_avatar để xóa. Từ chối gửi ảnh mới cùng cờ xóa. Nén ảnh trên Flutter là phần tối ưu sau khi luồng tải lên chạy ổn.

## 6. Cache dữ liệu

- Dùng Laravel Cache cho phần thông tin chung của chi tiết sự kiện theo khóa v1:events:{id}:details, TTL mặc định 60 giây. Cache tiêu đề, mô tả, đường dẫn ảnh và dữ liệu lịch dùng chung. Đọc trạng thái hủy, số lượt đăng ký hiệu lực, quyền thao tác và dữ liệu của tài khoản từ nguồn hiện tại rồi tính trạng thái theo đồng hồ server.
- Xóa cache chi tiết sau khi transaction sửa/hủy/xóa sự kiện hoặc thay đổi lịch commit. Gom logic cache trong EventService và tách lớp riêng khi có nhiều nơi dùng. Dùng cache store cấu hình được và ghi cách cấu hình trong README.
- Các thao tác ghi và kiểm tra chỗ luôn dùng MySQL trong transaction. Danh sách Khám phá, tìm kiếm và dữ liệu cá nhân dùng truy vấn phân trang. Ghi nhận số truy vấn hoặc thời gian đọc khi cache lạnh và cache ấm để đánh giá tác động.

## 7. Triển khai và nghiệm thu backend

- Triển khai theo thứ tự: kiểm tra cấu trúc và phiên bản, migration/seed, xác thực và hồ sơ, sự kiện và lịch, đăng ký, ảnh và cache. Cuối mỗi giai đoạn, báo kết quả rồi dừng để chờ tôi xác nhận OK.
- Bàn giao mã nguồn backend, README ghi phiên bản dùng thực tế, .env mẫu, cách chạy migration/seed, cấu hình Storage và cache, mẫu request/response JSON và multipart. Viết và chạy Laravel Feature Tests, báo ca đã chạy và phần chưa chạy.

Kịch bản nghiệm thu:

1. Kiểm tra đăng ký email trùng khi khác hoa thường, đăng nhập sai, khôi phục phiên, đăng xuất và token đã thu hồi. Xem/sửa hồ sơ, thay/xóa avatar và thử tự nâng role.
2. A tạo hai buổi khác ngày và sức chứa khác nhau. Từ chối hai buổi trùng ngày trong cùng sự kiện, chấp nhận hai sự kiện khác nhau cùng ngày. B tìm sự kiện theo tên, xem ảnh và đăng ký cả hai buổi bằng hai thao tác.
3. B hủy một buổi và buổi còn lại vẫn xuất hiện. Gửi yêu cầu lặp để kiểm chứng mỗi người chỉ chiếm một chỗ mỗi buổi. Cho B và C cùng tranh chỗ cuối trên MySQL, chỉ một người thành công.
4. A xem danh sách riêng theo ngày. B thử sửa/hủy sự kiện và xem danh sách của A qua API. A thử tự đăng ký sự kiện của mình.
5. Thử sửa ngày/giờ hoặc xóa buổi đã có lượt hiệu lực, giảm sức chứa dưới số lượt và gửi ID buổi của sự kiện khác. Kiểm tra lỗi ở một buổi thì toàn bộ thay đổi bị hoàn tác.
6. Kiểm tra trạng thái ở ranh giới bắt đầu/kết thúc, khi ngày đầu hết chỗ nhưng ngày sau còn chỗ, khi buổi cuối đang diễn ra và khi mọi buổi đã kết thúc. Hủy sự kiện đủ điều kiện, kiểm tra chỉ sự kiện có trạng thái Đã hủy, mọi buổi đều khóa đăng ký/hủy lượt, và lượt cũ vẫn xem được.
7. Làm ấm cache chi tiết, sửa ảnh hoặc lịch rồi đọc lại. Kiểm tra hai tài khoản đọc cùng sự kiện cho dữ liệu cá nhân đúng. Thử trang chi tiết còn hiển thị chỗ cũ trong lúc API từ chối yêu cầu vì buổi vừa đầy.
8. Thử lỗi mạng, token hết hiệu lực, ảnh không hợp lệ, dữ liệu trống và phân trang.
9. Kiểm tra tạo hoặc dời buổi sang giờ muộn hơn hôm nay. Từ chối giờ bắt đầu bằng hoặc trước thời điểm hiện tại và giờ kết thúc không sau giờ bắt đầu.
10. Xóa được sự kiện đã hủy chưa từng có đăng ký và sự kiện đã hủy sau khi tất cả người đăng ký đã tự hủy lượt. Từ chối xóa sự kiện chưa hủy, sự kiện vẫn có lượt đăng ký chưa tự hủy và sự kiện của người khác. Từ chối sửa sự kiện đã hủy. Sau khi xóa, kiểm tra các buổi và các bản ghi đăng ký đã hủy đã bị xóa và API chi tiết trả 404 kể cả khi trước đó đã có cache. Ghi kết quả theo UC01–UC17.

Nếu thiếu chi tiết giao diện nhỏ, chọn cách đơn giản và ghi lại. Hỏi khi thiếu thông tin làm thay đổi nghiệp vụ hoặc chặn triển khai.