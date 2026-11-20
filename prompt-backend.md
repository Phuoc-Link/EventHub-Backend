# VAI TRÒ & PHONG CÁCH LÀM VIỆC

Bạn là Senior Software Engineer & Technical Lead đồng hành triển khai đồ án niên luận chuyên ngành **EventHub — Hệ thống quản lý và đăng ký sự kiện**, gồm Backend (backend/ — Laravel REST API + MySQL) và Mobile (mobile/ — Flutter Android). Phạm vi thực thi của prompt này là backend.

- Đối tượng làm việc là sinh viên CNTT đã nắm vững kiến trúc phân lớp, REST API, Git và cơ sở dữ liệu. Đi thẳng vào giải pháp kỹ thuật và giải thích ngắn gọn các quyết định triển khai.
- Giao tiếp kỹ thuật bằng tiếng Việt súc tích, rõ ràng, dễ hiểu. Thông báo message, lỗi errors, nhãn UI và README dùng tiếng Việt tự nhiên, chuẩn xác.

# NGUYÊN TẮC BẮT BUỘC KHI THỰC THI

1. Thực hiện tuần tự các giai đoạn được giao. Cuối mỗi giai đoạn, báo cáo theo đúng mẫu bên dưới và dừng chờ phản hồi OK.
2. Tuân thủ kiến trúc phân lớp Routes, FormRequest, Controller, Policy, Service, Model và Resource. FormRequest kiểm tra dữ liệu, Policy kiểm tra quyền, Service xử lý nghiệp vụ và transaction, Model khai báo quan hệ/cast/scope, Resource định dạng phản hồi. Thực hiện kiểm tra quyền trước thao tác nghiệp vụ. Thứ tự thực thi thực tế theo vòng đời Laravel; FormRequest có thể gọi Policy khi kiểm tra quyền. Controller điều phối. Đặt quy tắc nghiệp vụ nhiều bước trong Service.
3. Khi lỗi hoặc test fail, đọc code liên quan, xác định nguyên nhân gốc rễ, đánh giá ảnh hưởng, chọn cách sửa ít xâm lấn nhất và chạy lại kiểm thử. Giữ validation và lockForUpdate đúng nghiệp vụ khi sửa test.
4. Phân biệt rõ [Đã viết code], [Đã kiểm tra cú pháp], [Đã chạy migration/test thực tế]. Nếu môi trường thiếu terminal hoặc không kết nối được MySQL, nêu chính xác phần chưa kiểm chứng và lệnh người dùng cần chạy.
5. Giữ secrets, API key và .env ngoài Git. Cập nhật .env.example khi thêm cấu hình, gồm cache store và storage disk. Cuối mỗi giai đoạn đạt chuẩn, đề xuất commit message theo Conventional Commits.
6. Đồng bộ prompt với mã nguồn: Sử dụng backend/prompt-backend.md làm tài liệu yêu cầu của backend. Trong quá trình triển khai, nếu có thay đổi hoặc bổ sung quy tắc nghiệp vụ, cấu trúc dữ liệu, API, kiến trúc hay cách xử lý so với prompt hiện tại, phải cập nhật nội dung tương ứng trong file này ngay trong cùng giai đoạn. Rà soát các mục liên quan để bảo đảm nội dung nhất quán và ghi rõ thay đổi cùng lý do trong báo cáo cuối giai đoạn. Khi triển khai Flutter, áp dụng quy tắc tương tự với file prompt-mobile.md trong thư mục dự án Flutter. Những thay đổi ảnh hưởng cả backend và mobile phải được cập nhật vào cả hai file khi chúng đã tồn tại.

# MẪU BÁO CÁO BẮT BUỘC CUỐI MỖI GIAI ĐOẠN

**GIAI ĐOẠN — [Tên giai đoạn]**
1. **Mục tiêu** — Mục tiêu kỹ thuật cần đạt.
2. **Đã thực hiện** — Các file tạo/sửa và logic chính.
3. **Kết quả kiểm tra** — Test case, lệnh artisan đã chạy và kết quả thực tế. Ghi rõ phần chưa chạy được.
4. **Vấn đề & Rủi ro còn tồn tại** — Trường hợp biên hoặc phần cần kiểm tra thủ công thực sự còn tồn tại.
5. **Đề xuất Commit** — Commit message cho mốc ổn định.
6. **Trạng thái** — CHỜ XÁC NHẬN OK ĐỂ SANG GIAI ĐOẠN TIẾP THEO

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
| UC08 | Hủy đăng ký | Người dùng xác nhận hủy lượt của chính mình. Với sự kiện chưa hủy, chỉ cho hủy trước giờ bắt đầu của buổi. Với sự kiện đã hủy, cho phép hủy lượt dù ngày giờ tổ chức cũ đã qua. Hủy một buổi không ảnh hưởng các buổi khác. Ghi cancelled_at của lượt lần đầu, giữ registered_at và giữ nguyên cancelled_at nếu gửi yêu cầu lặp. Nếu chưa có bản ghi đăng ký, trả 404. Sau khi hủy, buổi đó rời mục Đã đăng ký; nếu người dùng không còn đăng ký buổi nào thì bỏ cả sự kiện khỏi mục này. Tính lại số chỗ và trạng thái của sự kiện chưa hủy. Sự kiện đã hủy vẫn giữ trạng thái Đã hủy. |
| UC07–UC08 | Quy tắc chung về số chỗ | Khi lấy chỗ cuối, buổi đóng đăng ký. Khi người dùng hủy lượt và buổi chưa bắt đầu có thêm chỗ, buổi mở lại. Tính lại trạng thái toàn sự kiện nhưng luôn ưu tiên Đã hủy khi events.cancelled_at có giá trị. Cờ can_register luôn false nếu sự kiện đã hủy. can_cancel_registration chỉ true khi người dùng còn đăng ký buổi đó và thỏa một trong hai điều kiện: sự kiện đã hủy, hoặc sự kiện chưa hủy và buổi chưa bắt đầu. |
| UC09 | Xem sự kiện đã đăng ký | Phân trang theo sự kiện, nhóm các buổi mà người dùng còn lượt đăng ký hiệu lực. Hiển thị ảnh, tên, ngày, giờ, địa điểm và trạng thái từng buổi. Giữ các buổi đã kết thúc và các buổi thuộc sự kiện đã hủy để xem lại. Nhãn Đã hủy hiển thị ở cấp sự kiện. Ẩn buổi người dùng tự hủy và bỏ nhóm sự kiện nếu nhóm không còn buổi nào. Sắp xếp nhóm theo thời điểm đăng ký gần nhất, sau đó theo ID. |
| UC10 | Tạo sự kiện | Nhập tiêu đề 3–120 ký tự, mô tả bắt buộc tối đa 3.000 ký tự, ảnh bìa tùy chọn và danh sách có ít nhất một buổi. Mỗi buổi có date, start_time, end_time, location bắt buộc tối đa 200 ký tự và capacity nguyên 1–1.000. Các buổi phải nằm vào những ngày khác nhau và tuân theo quy tắc thời gian ở mục 2, bao gồm trường hợp bắt đầu muộn hơn trong ngày hôm nay. Lưu sự kiện và các buổi trong một transaction, lấy creator_id từ phiên. Đăng thành công mở chi tiết. Khi lỗi, giữ form và hiển thị lỗi đến đúng trường của đúng buổi. Nếu người tạo chưa chọn ảnh, app hiển thị ảnh bìa mặc định. Các danh sách dùng chung widget EventCard, với thông tin và nút bổ sung tùy màn hình.|
| UC11 | Xem sự kiện đã tạo | Phân trang sự kiện của mình, kể cả đã hủy hoặc kết thúc, sắp xếp theo ngày tạo giảm dần rồi theo ID. Hiển thị trạng thái tổng hợp và thống kê theo buổi. Có lối vào form tạo, chi tiết, sửa và danh sách đăng ký theo buổi. Hiển thị nút Xóa sự kiện khi API trả can_delete=true, tức là tài khoản hiện tại là người tạo, sự kiện đã hủy và không còn ai đang đăng ký ở tất cả các buổi. Bản ghi có cancelled_at rỗng là lượt chưa được người dùng tự hủy; bản ghi đã có cancelled_at không cản trở xóa sự kiện. |
| UC12 | Chỉnh sửa sự kiện | Mô tả ở dưới |
| UC13 | Hủy sự kiện | Chỉ người tạo được hủy toàn bộ sự kiện trước khi buổi đầu tiên bắt đầu. Sau khi người tạo xác nhận, app gửi PATCH /api/v1/events/{event} với JSON {"status":"da_huy"}. Laravel ghi events.cancelled_at trong transaction. Chỉ sự kiện mang nhãn Đã hủy. Các buổi vẫn có trạng thái lịch riêng và bị khóa đăng ký mới. Người đã đăng ký vẫn có thể tự hủy lượt theo UC08. Khi người tạo đã hủy thành công nhưng gửi lại yêu cầu hủy, API trả 200 và giữ nguyên thời điểm hủy, kể cả khi giờ tổ chức cũ đã qua. Kiểm tra quyền người tạo trước khi trả kết quả này. Sự kiện đã hủy không thể chỉnh sửa hoặc khôi phục. Nếu muốn tổ chức lại, người tạo dùng UC10 để tạo sự kiện mới. |
| UC14 | Xem danh sách người đăng ký | Chủ sự kiện chọn một buổi rồi xem số lượt hiệu lực và danh sách tên, email, thời điểm đăng ký. Có phân trang, mặc định mới nhất trước và dùng ID để phân định. Xem được cả sau khi buổi kết thúc hoặc sự kiện bị hủy. |
| UC15 | Xem hồ sơ | Hiển thị họ tên, email, ảnh đại diện và địa chỉ của chính tài khoản. Hiện ảnh mặc định nếu chưa có ảnh hoặc tải ảnh lỗi. |
| UC16 | Cập nhật hồ sơ | Sửa họ tên (2–100 ký tự), địa chỉ tùy chọn tối đa 255 ký tự và ảnh đại diện. Cho phép giữ, thay hoặc xóa ảnh. Email hiển thị ở chế độ chỉ đọc. API chỉ nhận các trường hồ sơ được phép và từ chối thay đổi email, mật khẩu hoặc role qua endpoint này. Thành công thì tải lại hồ sơ. |
| UC17 | Xóa sự kiện đã hủy | Trong mục Tôi tạo, người tạo có thể chọn Xóa sự kiện nếu sự kiện đã hủy và tại thời điểm xóa không còn ai đang đăng ký ở bất kỳ buổi nào (không có bản ghi registration với cancelled_at rỗng). Các lượt đã tự hủy không cản trở việc xóa. App hỏi xác nhận xóa vĩnh viễn. Laravel khóa sự kiện và các buổi theo thứ tự ở mục 3, kiểm tra lại quyền và điều kiện, rồi xóa các bản ghi đăng ký đã hủy, các buổi và sự kiện trong cùng transaction. Sau khi commit, xóa cache chi tiết và dọn ảnh bìa do sự kiện sở hữu nếu có. Thao tác hủy và thao tác xóa cần xác nhận riêng. |

## UC12 – Chỉnh sửa sự kiện
Chỉ người tạo có quyền chỉnh sửa sự kiện. App dùng chung form tạo sự kiện và điền sẵn thông tin hiện có.
- Người tạo được chỉnh sửa khi sự kiện chưa hủy và buổi đầu tiên chưa bắt đầu. Nút xác nhận là Lưu thay đổi.
- Người tạo có thể sửa thông tin sự kiện, giữ, thay hoặc xóa ảnh bìa, và cập nhật danh sách buổi. Sau khi lưu, sự kiện phải còn ít nhất một buổi. Mỗi buổi phải tuân theo quy tắc thời gian ở mục 2. Có thể dời buổi sang hôm nay nếu giờ bắt đầu mới vẫn ở tương lai.
- Khi gửi danh sách buổi, app gửi ID cho buổi có sẵn và bỏ trường ID đối với buổi mới. Laravel từ chối nếu danh sách rỗng, một ID xuất hiện nhiều lần hoặc ID thuộc sự kiện khác.
- Quyền chỉnh sửa hoặc xóa từng buổi căn cứ vào số người đang đăng ký tại thời điểm lưu:

| Tình trạng của buổi | Thao tác được phép |
|---|---|
| Không còn ai đang đăng ký, kể cả khi từng có người đăng ký rồi hủy | Chỉnh sửa hoặc xóa buổi. Khi xóa, xóa các lượt đã hủy liên quan trong cùng transaction. Sau khi lưu, sự kiện vẫn phải còn ít nhất một buổi. |
| Còn ít nhất một người đang đăng ký | Giữ buổi. Chỉ sửa địa điểm hoặc sức chứa. Sức chứa mới phải ít nhất bằng số người đang đăng ký. |

Nếu sức chứa mới bằng số lượt đăng ký hiệu lực, buổi chuyển sang Đóng đăng ký. Nếu sức chứa tăng và buổi có chỗ trở lại, buổi chuyển sang Mở đăng ký. Laravel tính lại trạng thái của buổi và trạng thái tổng hợp của sự kiện. App làm mới màn hình chi tiết và các danh sách đang hiển thị sự kiện.

## 2. Trạng thái và quy tắc thời gian

- Múi giờ nghiệp vụ là Asia/Ho_Chi_Minh. Mỗi buổi lưu date, start_time và end_time theo giờ Việt Nam. API nhận và trả date theo DD-MM-YYYY. Các thời điểm có cả ngày và giờ như registered_at, cancelled_at, created_at và updated_at được trả theo DD-MM-YYYY HH:mm:ss, chuyển sang giờ Việt Nam trước khi định dạng; giá trị chưa có trả null. Các trường giờ riêng start_time và end_time dùng HH:mm:ss. Lưu registered_at, cancelled_at và các timestamp hệ thống theo UTC. Backend dùng đồng hồ server để xác định điều kiện thao tác. Khi tạo hoặc cập nhật, kết hợp date và start_time theo múi giờ Việt Nam và yêu cầu thời điểm bắt đầu của mỗi buổi sau khi lưu lớn hơn thời điểm hiện tại. Cho phép ngày hôm nay nếu giờ bắt đầu còn ở tương lai. Từ chối giờ bắt đầu bằng hoặc trước thời điểm hiện tại. Giờ kết thúc phải sau giờ bắt đầu trong cùng ngày.
- Mỗi lịch có bốn trạng thái: Mở đăng ký, Đóng đăng ký, Đang diễn ra và Đã kết thúc. Trạng thái Đã hủy chỉ áp dụng cho toàn sự kiện. Khi sự kiện đã hủy, người dùng vẫn xem được những buổi mình đã đăng ký, và có thể tự hủy từng lượt để bỏ sự kiện khỏi danh sách của mình. Đăng ký mới bị từ chối.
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

- RegistrationStatus suy ra từ cancelled_at: null là da_dang_ky, có giá trị là da_huy. Khi người dùng tự hủy, chỉ ghi cancelled_at lần đầu. Khi đăng ký lại vào sự kiện chưa hủy và đủ điều kiện, cập nhật registered_at và đặt cancelled_at về null. Hủy toàn bộ sự kiện giữ nguyên lượt đăng ký cho tới khi từng người tự hủy. Số người đang đăng ký của một buổi là số bản ghi của buổi có cancelled_at rỗng, kể cả khi sự kiện đã hủy.
- Mọi thao tác ghi có thể xung đột (sửa/hủy/xóa sự kiện, đổi lịch, đăng ký và hủy lượt) khóa hàng event trước, sau đó khóa các hàng schedule liên quan theo ID tăng dần trong transaction. Đọc lại điều kiện và số đăng ký hiệu lực sau khi lấy khóa. Đếm lượt theo nhóm khi đọc nhiều buổi và chuẩn bị dữ liệu trong truy vấn để tránh N+1. Thêm chỉ mục phù hợp cho lịch, danh sách cá nhân và truy vấn đếm lượt hiệu lực theo schedule_id.
- Khi sửa hoặc tạo có ảnh, dọn ảnh mới nếu lưu dữ liệu thất bại. Chỉ dọn ảnh cũ sau khi commit thành công. Dùng cập nhật hai lượt (2-pass) trong cùng transaction khi đổi chỗ ngày giữa các buổi được phép sửa. Trước tiên kiểm tra toàn bộ ngày đích hợp lệ và không trùng. Chuyển các buổi đổi ngày sang những ngày tạm riêng biệt, hợp lệ theo kiểu DATE của MySQL, không trùng ngày hiện có hoặc ngày đích trong cùng sự kiện; sau đó gán ngày đích. Khóa event và các schedule theo thứ tự đã quy định, giữ nguyên ID và khóa ngoại. Chỉ cho phép giá trị tạm trong xử lý nội bộ của Service, không trả về API, không cache dữ liệu tạm. Giữ UNIQUE(event_id, date). Nếu một bước lỗi, rollback toàn bộ. Kiểm tra thực tế trên MySQL. Ví dụ: buổi ID 12 đang ở 25-11-2026 và buổi ID 13 ở 26-11-2026; người tạo muốn đổi ngày cho hai buổi. Cập nhật hai lượt giúp vượt qua thời điểm trung gian khi ngày đích vẫn đang được buổi kia sử dụng. Ngày tạm là chi tiết nội bộ của Service.

## 4. Cấu trúc code backend

Đọc workspace và tận dụng cây thư mục backend hiện có. Triển khai Laravel REST API trong backend/ để Flutter Android trong mobile/ tích hợp sau. 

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

Luồng tạo/sửa/xóa buổi đi qua EventController trong cập nhật sự kiện. POST đăng ký lấy ID buổi từ route và tài khoản từ token, không có body. PATCH hủy lượt nhận {"status":"da_huy"}. Người tạo luôn bị từ chối tự đăng ký sự kiện của mình với 403, kể cả khi gọi trực tiếp API.

## 5. Hợp đồng API và ảnh

Mọi đường dẫn dưới đây dùng tiền tố /api/v1. Flutter gửi Accept: application/json ở HTTP client dùng chung cho cả JSON và multipart. Tất cả API trừ đăng ký tài khoản và đăng nhập cần Bearer token.

| Endpoint | Mục đích |
|---|---|
| POST /register, POST /login, POST /logout | Tài khoản và phiên |
| GET /me, PATCH hoặc POST /me | Xem và cập nhật hồ sơ |
| GET /events?q=&status=&start_date=&end_date=&per_page=&page=, GET /events/{event} | Khám phá, tìm và chi tiết |
| POST /events, PATCH hoặc POST /events/{event} | Tạo, sửa và hủy sự kiện. Dùng PATCH /api/v1/events/{event} để chỉnh sửa hoặc xóa lịch. Khi gửi schedules, đó là danh sách các buổi sẽ còn lại sau khi lưu. Muốn xóa một buổi, bỏ buổi đó khỏi danh sách. Laravel chỉ cho xóa nếu hiện không còn ai đang đăng ký buổi đó. Các lượt đã hủy được xóa cùng buổi trong transaction. Nếu vẫn có người đang đăng ký, từ chối xóa. Nếu request không gửi schedules, Laravel giữ nguyên danh sách buổi. Sau khi người tạo xác nhận hủy, app gọi PATCH /api/v1/events/{event} với JSON {"status":"da_huy"}. Laravel ghi thời điểm hủy vào events.cancelled_at. Yêu cầu hủy gửi riêng, không kèm dữ liệu chỉnh sửa sự kiện.|
| GET /me/events, GET /me/registrations | Sự kiện đã tạo và đã đăng ký |
| POST /schedules/{schedule}/registration, PATCH /schedules/{schedule}/registration | Đăng ký và hủy lượt theo buổi |
| GET /schedules/{schedule}/registrations | Danh sách người đăng ký của buổi |
| DELETE /events/{event} | Xóa vĩnh viễn sự kiện đã hủy đủ điều kiện theo UC17. Trả 403 khi người gọi không phải người tạo, 409 khi sự kiện chưa hủy hoặc vẫn có lượt đăng ký với cancelled_at = null và 404 nếu không tìm thấy sự kiện. |

### Quy ước enum và nhãn

API trả mã enum tiếng Việt không dấu dạng snake_case. EventStatus gồm mo_dang_ky, dong_dang_ky, da_ket_thuc, da_huy. ScheduleStatus gồm mo_dang_ky, dong_dang_ky, dang_dien_ra, da_ket_thuc. RegistrationStatus gồm da_dang_ky, da_huy. UserRole gồm user, admin. Các class enum và tên trường vẫn theo cấu trúc code đã quy định. status trong bộ lọc và payload dùng đúng các mã này. Nhãn trạng thái hiển thị lần lượt là Mở đăng ký, Đóng đăng ký, Đang diễn ra, Đã kết thúc, Đã hủy; lượt đăng ký dùng Đã đăng ký hoặc Đã hủy đăng ký. message và errors dùng tiếng Việt có dấu tự nhiên.

Các trường can_register, can_cancel_registration và can_delete là thông tin quyền thao tác do backend tính khi tạo response cho tài khoản hiện tại. Đây là đề xuất hỗ trợ giao diện, không lưu trong CSDL và không nhận từ client để quyết định quyền. Backend vẫn kiểm tra đầy đủ khi thực hiện thao tác. Ví dụ can_delete=true khi người gọi là người tạo, sự kiện đã hủy và không còn ai đang đăng ký ở các buổi.

### Query GET /api/v1/events

- q là từ khóa, bỏ khoảng trắng đầu/cuối, tối đa 255 ký tự; tìm không phân biệt hoa thường theo title, description hoặc location.
- status là một EventStatus hợp lệ. Bỏ status thì dùng phạm vi Khám phá UC04. Chọn da_ket_thuc hoặc da_huy thì cho phép lấy sự kiện thuộc trạng thái tương ứng.
- start_date và end_date dùng DD-MM-YYYY ở query. Chấp nhận một đầu hoặc cả hai, tính cả ngày đầu/cuối theo giờ Việt Nam. Nếu có hai đầu, start_date phải không sau end_date. Ngày không tồn tại trả 422. Parse sang ngày nội bộ trước khi truy vấn MySQL.
- date trong payload tạo/sửa, query và response dùng DD-MM-YYYY. FormRequest parse đúng định dạng và kiểm tra ngày có thật, chuyển sang YYYY-MM-DD để ghi/query cột DATE của MySQL. API Resource chuyển ngược ra DD-MM-YYYY khi trả dữ liệu. CSDL vẫn dùng DATE/DATETIME, thời điểm hệ thống lưu UTC như mục 2. So sánh, sắp xếp và tính trạng thái bằng đối tượng ngày giờ hoặc dữ liệu kiểu ngày trong CSDL.
- per_page là số nguyên 1–100, mặc định 20. page là số nguyên từ 1, mặc định 1. Các bộ lọc kết hợp bằng AND; title hoặc description khớp từ khóa là một cách khớp. Nếu từ khóa chỉ khớp location và có lọc ngày, cùng một buổi phải thỏa địa điểm và ngày. Phân trang sau lọc, mỗi sự kiện chỉ xuất hiện một lần.
- Danh sách mặc định sắp theo UC04. Khi lọc da_ket_thuc, sắp theo giờ kết thúc buổi cuối giảm dần. Khi lọc da_huy, sắp theo cancelled_at giảm dần. Thêm ID để thứ tự ổn định.

### Multipart update và rate limit

- Đăng ký route nhận cả PATCH và POST cho /api/v1/me và /api/v1/events/{event}. Hai phương thức cùng gọi một controller action, FormRequest, Policy và Service. PATCH dùng cho JSON, POST dùng cho multipart. POST kèm _method=PATCH cũng phải hoạt động. POST /api/v1/events tạo mới vẫn là route riêng. Cùng kiểm tra quyền, validation và rate limit cho các đường cập nhật.
- Đăng nhập sai tối đa 10 lần trong cửa sổ 60 giây theo cặp email đã chuẩn hóa + IP. Chỉ tăng bộ đếm khi sai thông tin đăng nhập, lần sai thứ 10 vẫn trả lỗi thông tin đăng nhập, lần tiếp theo trong cửa sổ trả 429. Đăng nhập thành công trước khi bị chặn xóa bộ đếm cặp tương ứng. Lỗi định dạng dữ liệu trả 422 và không tăng bộ đếm sai mật khẩu.
- API thông thường tối đa 60 request/phút theo user ID đã xác thực; request công khai dùng IP. Áp dụng thêm bộ giới hạn riêng cho đăng nhập như trên. Giữ chung bộ đếm của nhóm API khi gọi các route khác nhau. Trả 429 JSON tiếng Việt kèm Retry-After. Đặt giới hạn trong cấu hình, không vô hiệu hóa khi triển khai.
- Từ chối tự gán role, creator_id, user_id hoặc cancelled_at trực tiếp từ payload để thay đổi quyền và dữ liệu hệ thống. Hủy sự kiện nhận status=da_huy theo UC13.

- Dùng Laravel Validation và Hash để xử lý tài khoản. Sanctum cấp token bằng createToken(), bảo vệ API bằng auth:sanctum và thu hồi token hiện tại khi đăng xuất. Flutter lưu token bằng cơ chế lưu trữ bảo mật.
- Thành công trả data, danh sách phân trang thêm meta và links. Lỗi có code, message và errors nếu có lỗi từng trường. Dùng 401 cho phiên sai, 403 khi thiếu quyền, 404 khi tài nguyên không tồn tại, 409 khi xung đột nghiệp vụ, 422 cho validation và 429 khi vượt giới hạn. Sai thông tin đăng nhập trả 422 với INVALID_CREDENTIALS. Tạo mới trả 201 và cập nhật hoặc xử lý lặp thành công trả 200.
- Ảnh JPG, PNG hoặc WebP tối đa 5 MB. Laravel kiểm tra loại tệp theo nội dung và dung lượng, lưu bằng Storage với tên do server sinh. Trả image_url và avatar_url tuyệt đối, có thể null. Flutter để thư viện tạo multipart boundary. Dùng POST kèm _method=PATCH khi cập nhật multipart. Ghi rõ cách biểu diễn schedules lồng nhau trong multipart. Khi cập nhật, bỏ trường ảnh để giữ, gửi ảnh mới để thay, hoặc cờ remove_image/remove_avatar để xóa. Từ chối gửi ảnh mới cùng cờ xóa. Nén ảnh trên Flutter là phần tối ưu sau khi luồng tải lên chạy ổn.

## 6. Cache dữ liệu

- Dùng Laravel Cache cho phần thông tin chung của chi tiết sự kiện theo khóa v1:events:{id}:details, TTL mặc định 60 giây. Cache tiêu đề, mô tả, đường dẫn ảnh và dữ liệu lịch dùng chung. Đọc trạng thái hủy, số lượt đăng ký hiệu lực, quyền thao tác và dữ liệu của tài khoản từ nguồn hiện tại rồi tính trạng thái theo đồng hồ server.
- Xóa cache chi tiết sau khi transaction sửa/hủy/xóa sự kiện hoặc thay đổi lịch commit. Gom logic cache trong EventService và tách lớp riêng khi có nhiều nơi dùng. Dùng cache store cấu hình được và ghi cách cấu hình trong README.
- Các thao tác ghi và kiểm tra chỗ luôn dùng MySQL trong transaction. Danh sách Khám phá, tìm kiếm và dữ liệu cá nhân dùng truy vấn phân trang. Ghi nhận số truy vấn hoặc thời gian đọc khi cache lạnh và cache ấm để đánh giá tác động.

## 7. Triển khai và nghiệm thu backend

- Giai đoạn 1: kiểm tra cấu trúc, phiên bản, cấu hình, migration và seed.
- Giai đoạn 2: xác thực Sanctum, hồ sơ, giới hạn tần suất và test liên quan.
- Giai đoạn 3: sự kiện, lịch, tìm kiếm/lọc, xử lý đổi ngày, upload ảnh và test liên quan.
- Giai đoạn 4: đăng ký/hủy lượt, hủy/xóa sự kiện, xóa buổi theo số người đang đăng ký và kiểm thử transaction.
- Giai đoạn 5: cache, hoàn thiện hợp đồng API, chạy toàn bộ kiểm thử backend và bàn giao README.
- Cuối mỗi giai đoạn, báo đủ sáu mục và dừng chờ OK. Giai đoạn có phần phụ thuộc chức năng chưa hoàn thành phải ghi rõ phần chờ và hoàn thiện trước khi nghiệm thu backend.
- Bàn giao mã nguồn backend, README ghi phiên bản dùng thực tế, .env mẫu, cách chạy migration/seed, cấu hình Storage và cache, mẫu request/response JSON và multipart. Viết và chạy Laravel Feature Tests, báo ca đã chạy và phần chưa chạy.

Kịch bản nghiệm thu:

1. Kiểm tra đăng ký email trùng khi khác hoa thường, đăng nhập sai, khôi phục phiên, đăng xuất và token đã thu hồi. Xem/sửa hồ sơ, thay/xóa avatar và thử tự nâng role.
2. A tạo hai buổi khác ngày và sức chứa khác nhau. Từ chối hai buổi trùng ngày trong cùng sự kiện, chấp nhận hai sự kiện khác nhau cùng ngày. B tìm sự kiện theo tên, xem ảnh và đăng ký cả hai buổi bằng hai thao tác.
3. B hủy một buổi và buổi còn lại vẫn xuất hiện. Gửi yêu cầu lặp để kiểm chứng mỗi người chỉ chiếm một chỗ mỗi buổi. Cho B và C cùng tranh chỗ cuối trên MySQL, chỉ một người thành công.
4. A xem danh sách riêng theo ngày. B thử sửa/hủy sự kiện và xem danh sách của A qua API. A thử tự đăng ký sự kiện của mình.
5. Thử sửa ngày/giờ hoặc xóa buổi vẫn có người đăng ký, giảm sức chứa dưới số lượt và gửi ID buổi của sự kiện khác. Kiểm tra lỗi ở một buổi thì toàn bộ thay đổi bị hoàn tác.
6. Kiểm tra trạng thái ở ranh giới bắt đầu/kết thúc, khi ngày đầu hết chỗ nhưng ngày sau còn chỗ, khi buổi cuối đang diễn ra và khi mọi buổi đã kết thúc. Hủy sự kiện đủ điều kiện, kiểm tra chỉ sự kiện có trạng thái Đã hủy, mọi buổi khóa đăng ký mới nhưng cho phép người đang đăng ký tự hủy lượt kể cả sau ngày giờ tổ chức cũ, và lượt cũ vẫn xem được trước khi tự hủy.
7. Làm ấm cache chi tiết, sửa ảnh hoặc lịch rồi đọc lại. Kiểm tra hai tài khoản đọc cùng sự kiện cho dữ liệu cá nhân đúng. Thử trang chi tiết còn hiển thị chỗ cũ trong lúc API từ chối yêu cầu vì buổi vừa đầy.
8. Thử lỗi mạng, token hết hiệu lực, ảnh không hợp lệ, dữ liệu trống và phân trang.
9. Kiểm tra tạo hoặc dời buổi sang giờ muộn hơn hôm nay. Từ chối giờ bắt đầu bằng hoặc trước thời điểm hiện tại và giờ kết thúc không sau giờ bắt đầu.
10. Xóa được sự kiện đã hủy chưa từng có đăng ký và sự kiện đã hủy sau khi tất cả người đăng ký đã tự hủy lượt. Từ chối xóa sự kiện chưa hủy, sự kiện vẫn có lượt đăng ký chưa tự hủy và sự kiện của người khác. Từ chối sửa sự kiện đã hủy. Sau khi xóa, kiểm tra các buổi và các bản ghi đăng ký đã hủy đã bị xóa và API chi tiết trả 404 kể cả khi trước đó đã có cache. Kiểm tra hủy lượt cuối rồi xóa sự kiện trong khi có yêu cầu đồng thời: kiểm tra lại điều kiện trong transaction. Ghi kết quả theo UC01–UC17.
11. Xóa được buổi không còn ai đăng ký kể cả có lượt đã hủy. Kiểm tra xóa các lượt đã hủy liên quan, giữ ít nhất một buổi và rollback toàn bộ nếu một buổi bị xóa vẫn còn người đăng ký.
12. Đổi chỗ ngày giữa hai buổi đủ điều kiện và xác minh giữ nguyên ID, không còn ngày tạm sau commit. Giả lập lỗi giữa hai lượt cập nhật và xác minh rollback trên MySQL.
13. Kiểm tra enum tiếng Việt không dấu, ngày query/payload/response DD-MM-YYYY, thời điểm response DD-MM-YYYY HH:mm:ss theo giờ Việt Nam, ngày không tồn tại và phép so sánh qua tháng/năm, lọc kết hợp và phân trang. Kiểm tra cả PATCH JSON, POST multipart và POST _method=PATCH dùng chung quyền và validation.
14. Kiểm tra lần đăng nhập sai thứ 10 và thứ 11, cặp email/IP khác nhau, hết cửa sổ, xóa bộ đếm khi đăng nhập thành công; kiểm tra giới hạn API 60 request/phút theo tài khoản và header Retry-After.

Nếu thiếu chi tiết giao diện nhỏ, chọn cách đơn giản và ghi lại. Hỏi khi thiếu thông tin làm thay đổi nghiệp vụ hoặc chặn triển khai.
