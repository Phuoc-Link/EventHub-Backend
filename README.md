# EventHub — Backend

EventHub là API Laravel cho ứng dụng Flutter Android quản lý sự kiện miễn phí. Mục 12 của [đặc tả backend](prompt-backend.md) chia công việc thành từng giai đoạn. Giai đoạn 1 chuẩn bị cơ sở dữ liệu, thời gian nghiệp vụ, mã trạng thái và cấu trúc phản hồi chung.

## Môi trường

| Thành phần | Phiên bản |
|---|---|
| Laravel | 12.72.0 |
| PHP CLI | 8.2.12 |
| Laravel Sanctum | 4.4.0 |
| Máy chủ cơ sở dữ liệu | MySQL Community Server 8.0 trở lên, InnoDB |

Bật các phần mở rộng PHP theo yêu cầu Composer, gồm `pdo_mysql` và `mbstring`. Nếu dùng PHP hoặc Apache từ XAMPP, hãy trỏ kết nối `mysql` của Laravel đến máy chủ MySQL riêng.

### Cài đặt local

Chạy trong thư mục `backend` bằng PowerShell. Nếu chưa có `.env`, chép mẫu và tạo khóa ứng dụng.

```powershell
composer install
if (-not (Test-Path .env)) {
    Copy-Item .env.example .env
    php artisan key:generate
}
```

Chuẩn bị CSDL `eventhub` trên MySQL với charset `utf8mb4`, collation `utf8mb4_unicode_ci` và tài khoản có quyền trên CSDL đó. Điền `DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` và `DB_PASSWORD` trong `.env`. Dùng `APP_TIMEZONE=UTC` và `APP_LOCALE=vi`.

```powershell
php artisan migrate
php artisan db:seed
php artisan serve
```

Nếu CSDL đã được tạo trước khi gộp migration, chạy `php artisan migrate` để cập nhật tại chỗ. Bốn migration gộp giữ tên các file bổ sung trường, nên Laravel bỏ qua những file đã được ghi nhận là đã chạy. Các bản ghi lịch sử của migration tạo bảng khung vẫn có thể nằm trong bảng `migrations`. Muốn hoàn tác cả các migration tạo bảng khung, dùng mã ở commit trước khi gộp.

Seed khung tạo `owner@eventhub.test`, `user1@eventhub.test` và `user2@eventhub.test` (mật khẩu mẫu `password123`) trong môi trường local hoặc testing. Seed giữ các tài khoản đã tồn tại. Dùng `GET /up` để kiểm tra ứng dụng đang chạy.

## Kiểm thử nền tảng

Chuẩn bị CSDL MySQL riêng `eventhub_test` và tài khoản có quyền trên CSDL này. Chép mẫu nếu chưa có `.env.testing`, điền thông tin kết nối và tạo khóa ứng dụng kiểm thử nếu chưa có.

```powershell
if (-not (Test-Path .env.testing)) { Copy-Item .env.testing.example .env.testing }
php artisan key:generate --env=testing
```

Xác nhận phiên bản và cấu hình từ chính kết nối kiểm thử trước khi chạy lại migration.

```powershell
php artisan tinker --env=testing --execute="dump(DB::selectOne('SELECT DATABASE() AS db_name, VERSION() AS version, @@version_comment AS product, @@session.default_storage_engine AS engine, @@session.sql_mode AS sql_mode, @@session.time_zone AS time_zone, @@session.transaction_isolation AS isolation_level'))"
```

Kết quả mong đợi gồm CSDL `eventhub_test`, MySQL 8.0 trở lên, `InnoDB`, strict mode, `+00:00` và `REPEATABLE-READ`. Lệnh `migrate:fresh` xóa các bảng trong CSDL đích. Chỉ chạy lệnh sau khi xác nhận đây là CSDL kiểm thử riêng.

```powershell
php artisan migrate:fresh --seed --env=testing
php vendor/phpunit/phpunit/phpunit
php vendor/bin/pint --test
```

`phpunit.xml` đặt `DB_DATABASE=eventhub_test`. Các kiểm thử Giai đoạn 1 bao phủ migration và seed, ranh giới giờ Việt Nam và UTC, định dạng ngày giờ, cấu trúc JSON, phân trang và lỗi chung. Các kịch bản N1–N14 dùng khi triển khai các chức năng tương ứng trong đặc tả.

## Hợp đồng chung

Các API nghiệp vụ dùng tiền tố `/api/v1`. Gửi `Accept: application/json`. Mã trạng thái nghiệp vụ dùng tiếng Việt không dấu. `code` của lỗi là mã viết hoa để Flutter xử lý. `message` và nội dung trong `errors` dùng tiếng Việt.

### Thành công

```json
{"data":{"id":12}}
```

Khi thao tác thành công không có dữ liệu trả về, `data` là `null`.

### Phân trang

Truyền `page` là số nguyên dương qua query, mặc định là 1. Mỗi trang tối đa 20 kết quả. `data`, `meta` và `links` là các trường cùng cấp. Link giữ tham số lọc.

```json
{
  "data":[{"id":12}],
  "meta":{"current_page":1,"per_page":20,"last_page":1,"total":1},
  "links":{
    "first":"http://localhost:8000/api/v1/events?q=demo&page=1",
    "last":"http://localhost:8000/api/v1/events?q=demo&page=1",
    "prev":null,
    "next":null
  }
}
```

Khi vượt trang cuối, `data` là `[]`, `current_page` giữ trang yêu cầu và `prev`, `next` là `null`. Khi danh sách không có kết quả, `last_page` bằng 1 và `total` bằng 0.

### Lỗi

```json
{
  "code":"VALIDATION_FAILED",
  "message":"Dữ liệu gửi lên không hợp lệ.",
  "errors":{"schedules.0.capacity":["sức chứa của buổi phải là số nguyên."]}
}
```

`errors` chỉ xuất hiện khi có lỗi gắn với trường dữ liệu. HTTP 429 giữ header `Retry-After` theo giây. HTTP 500 trả thông báo chung và giữ chi tiết ở phía máy chủ. Nếu máy chủ HTTP từ chối body trước Laravel, Flutter xử lý theo HTTP 413 kể cả khi body ngoài định dạng JSON.

| HTTP | Mã hoặc quy tắc |
|---|---|
| 401 | `UNAUTHENTICATED` |
| 403 | `FORBIDDEN` |
| 404 | `NOT_FOUND` |
| 409 | Mã xung đột theo từng nghiệp vụ ở mục 3 của đặc tả |
| 413 | `PAYLOAD_TOO_LARGE` do Laravel trả |
| 422 | `VALIDATION_FAILED` hoặc mã nghiệp vụ đã nêu trong đặc tả |
| 429 | `TOO_MANY_REQUESTS` |
| 500 | `INTERNAL_ERROR` |

Lỗi HTTP từ khung ứng dụng còn có `BAD_REQUEST` (400), `METHOD_NOT_ALLOWED` (405) và `HTTP_ERROR` cho lỗi HTTP khác. HTTP 405 giữ header `Allow`.

### Ngày và giờ

API nhận ngày dạng `DD-MM-YYYY` và giờ dạng `HH:mm:ss`. Lịch buổi lưu ngày và giờ theo `Asia/Ho_Chi_Minh`. Timestamp hệ thống lưu UTC và trả `DD-MM-YYYY HH:mm:ss` theo giờ Việt Nam. Timestamp chưa có giá trị trả `null`.

## Tài khoản và hồ sơ

Các đường dẫn dưới đây nằm dưới `/api/v1`. Gửi `Accept: application/json`. Với request JSON, gửi thêm `Content-Type: application/json`.

| Method và đường dẫn | Request | Phản hồi thành công |
|---|---|---|
| `POST /register` | JSON có `full_name`, `email`, `password`, `password_confirmation` | `201`, `data` là hồ sơ |
| `POST /login` | JSON có `email`, `password` | `200`, `data` gồm `token`, `token_type`, `expires_at` và `user` |
| `GET /me` | Bearer token | `200`, `data` là hồ sơ của người gọi |
| `PATCH /me` | Bearer token và JSON chứa trường cần cập nhật | `200`, `data` là hồ sơ sau cập nhật |
| `POST /me` | Bearer token và multipart. Có thể kèm `_method=PATCH` | `200`, `data` là hồ sơ sau cập nhật |
| `POST /logout` | Bearer token, body rỗng | `200`, `{"data":null}`. Chỉ thu hồi token đã gửi |

### Ví dụ đăng ký và đăng nhập

```json
{"full_name":"Nguyễn An","email":"An@example.com","password":"mat-khau-mau","password_confirmation":"mat-khau-mau"}
```

Phản hồi của `POST /register`. `GET /me` và hai cách cập nhật hồ sơ trả cùng cấu trúc.

```json
{"data":{"id":12,"full_name":"Nguyễn An","email":"an@example.com","role":"user","avatar_url":null,"address":null}}
```

Gửi `{"email":"an@example.com","password":"mat-khau-mau"}` tới `POST /login`. Phản hồi ví dụ:

```json
{
  "data":{
    "token":"12|token-duoc-cap",
    "token_type":"Bearer",
    "expires_at":"22-12-2026 10:30:00",
    "user":{"id":12,"full_name":"Nguyễn An","email":"an@example.com","role":"user","avatar_url":null,"address":null}
  }
}
```

Đăng nhập cấp token có hạn 30 ngày. Sau đó gửi `Authorization: Bearer <token>` để gọi `/me` hoặc `/logout`. `expires_at` là giờ Việt Nam. Email được cắt khoảng trắng và chuyển chữ thường. Email trùng trả `422/VALIDATION_FAILED` tại `errors.email`. Sai email hoặc mật khẩu hợp lệ về định dạng trả `422/INVALID_CREDENTIALS`.

### Ví dụ cập nhật hồ sơ

PATCH JSON với `{"address":null,"remove_avatar":true}` xóa địa chỉ và ảnh. Gửi tên qua `full_name` và địa chỉ qua `address`. Bỏ trường để giữ giá trị hiện tại.

Tải ảnh bằng multipart. Ví dụ bằng PowerShell với `curl.exe`:

```powershell
curl.exe -X POST "http://localhost:8000/api/v1/me" -H "Accept: application/json" -H "Authorization: Bearer <token>" -F "_method=PATCH" -F "full_name=Nguyễn An" -F "avatar=@avatar.png"
```

Có thể bỏ phần `_method=PATCH` để gửi POST trực tiếp. Cờ xóa là `true`/`false` trong JSON, `1`/`0` trong multipart. Gửi ảnh mới kèm cờ xóa đang bật, gửi trường ngoài hợp đồng hoặc gửi ảnh sai loại hay quá 5.120 KiB trả `422`. Laravel nhận JPG, PNG và WebP. Cả body vượt giới hạn nhận trả `413`. `address` và `avatar_url` có thể là `null`. Ảnh có URL công khai tuyệt đối và tải được bằng GET.

Thiếu token, token hết hạn hoặc đã thu hồi trả `401/UNAUTHENTICATED`. Giới hạn chung mặc định 60 request/phút. Lần nhập sai thông tin đăng nhập thứ 10 vẫn trả `422`. Lần tiếp theo trong cửa sổ 60 giây trả `429/TOO_MANY_REQUESTS` kèm `Retry-After`. Đăng nhập thành công trước ngưỡng xóa bộ đếm sai của cặp email và IP.

### Cấu hình và vận hành

- Bản hiện tại dùng bcrypt. Mật khẩu lúc đăng ký phải có ít nhất 8 ký tự. Đăng ký và đăng nhập đều từ chối mật khẩu dài quá 72 byte UTF-8 hoặc chứa ký tự NUL.
- `API_RATE_LIMIT_PER_MINUTE` mặc định `60`, tính theo IP cho route công khai và theo ID người dùng cho route yêu cầu token. `LOGIN_MAX_ATTEMPTS` và `LOGIN_DECAY_SECONDS` mặc định `10` và `60`. Dùng `CACHE_STORE=file` cho môi trường demo.
- Token Sanctum dùng `expires_at` của từng token. Flutter lưu token trong bộ lưu trữ bảo mật. Lệnh `php artisan sanctum:prune-expired --hours=24` được lên lịch hằng ngày. Có thể chạy lệnh này trực tiếp khi demo local.
- `IMAGE_DISK` mặc định `public`. Với ổ đĩa local, chạy `php artisan storage:link`. Cấu hình `APP_URL` theo địa chỉ truy cập từ thiết bị. Khi chạy cổng 8000 trên máy phát triển, trình giả lập Android dùng `http://10.0.2.2:8000`, còn thiết bị thật dùng địa chỉ LAN của máy. Khi triển khai, dùng URL HTTPS của máy chủ.
- Đặt `upload_max_filesize` và `post_max_size` tối thiểu `8M` để Laravel nhận được ảnh vượt nhẹ giới hạn 5 MB và trả lỗi `422` đúng trường. Đặt `display_errors=Off` để cảnh báo của PHP khi nhận body quá lớn không lẫn vào JSON API. Nếu dùng Nginx, cấu hình `client_max_body_size` phù hợp. PHP CLI và Apache có thể dùng tệp `php.ini` khác nhau.

## Sự kiện và lịch

Các URL sau dùng tiền tố `/api/v1`. Gửi `Accept: application/json` và `Authorization: Bearer <token>`.

| Method và đường dẫn | Chức năng | Kết quả |
|---|---|---|
| `GET /events` | Khám phá, tìm và lọc sự kiện | `200`, thẻ sự kiện và phân trang |
| `GET /me/events` | Sự kiện do tài khoản đang đăng nhập tạo | `200`, danh sách có lịch và phân trang |
| `GET /events/{event}` | Mở chi tiết kể cả sự kiện đã hủy hoặc kết thúc | `200`, chi tiết sự kiện |
| `POST /events` | Tạo sự kiện bằng JSON hoặc POST multipart | `201`, chi tiết sự kiện |
| `PATCH /events/{event}` hoặc `POST /events/{event}` | Cập nhật bằng PATCH JSON hoặc POST multipart, có thể kèm `_method=PATCH` | `200`, chi tiết sự kiện |
| `PATCH /events/{event}` | Hủy sự kiện bằng PATCH JSON với `{"status":"da_huy"}` | `200`, chi tiết sự kiện |
| `DELETE /events/{event}` | Xóa sự kiện đã hủy bằng yêu cầu có body rỗng | `200`, `{"data":null}` |

### Danh sách và chi tiết

`GET /events` nhận `q`, `status`, `start_date`, `end_date` và `page`. Tìm chuỗi con không phân biệt hoa thường hoặc dấu trong tên, mô tả hoặc địa điểm. Ngày lọc dùng `DD-MM-YYYY` và tính cả hai đầu. Nếu vừa tìm địa điểm vừa lọc ngày, hai điều kiện có thể khớp ở hai buổi khác nhau của cùng sự kiện. Bỏ `status` để xem sự kiện chưa hủy và còn buổi chưa kết thúc. Có thể lọc `mo_dang_ky`, `dong_dang_ky`, `da_ket_thuc` hoặc `da_huy`.

Ví dụ `GET /api/v1/events?q=hoi%20thao&status=mo_dang_ky&page=1`. Mỗi thẻ có `id`, `title`, `image_url`, `status`, `created_at`, `cancelled_at` và `representative_schedule`. Buổi đại diện có thể nằm ngoài khoảng ngày lọc vì được chọn từ toàn bộ lịch. `GET /me/events?page=1` trả lịch của từng sự kiện và cờ `can_edit`, `can_cancel_event`, `can_delete` ở cấp sự kiện.

Chi tiết trả thêm `description`, `creator`, `version`, `updated_at`, `schedules` và các cờ cấp sự kiện. `creator` có `id`, `full_name`, `email` và `avatar_url`. Email hiển thị cho tài khoản đã đăng nhập để liên hệ. Mỗi buổi có `id`, `date`, `start_time`, `end_time`, `location`, `capacity`, `registered_count`, `remaining_slots`, `status`, `my_registration`, `can_register` và `can_cancel_registration`. Khi có đăng ký, `my_registration` gồm `id`, `schedule_id`, `status`, `registered_at` và `cancelled_at`. `image_url`, `avatar_url`, `cancelled_at` và `my_registration` có thể là `null` khi chưa có giá trị tương ứng.

### Tạo và cập nhật

Ví dụ JSON cho `POST /events`. Thay ngày và giờ mẫu bằng thời điểm tương lai.

```json
{
  "title": "Hội thảo EventHub",
  "description": "Giới thiệu đồ án và hỏi đáp.",
  "schedules": [
    {"date":"25-12-2026","start_time":"09:00:00","end_time":"11:00:00","location":"Hội trường A","capacity":30}
  ]
}
```

Sự kiện có 1–30 buổi và mỗi ngày tối đa một buổi. Giờ kết thúc phải sau giờ bắt đầu trong cùng ngày. `version` bắt đầu từ 1. Ví dụ PATCH cập nhật mô tả với `{"version":1,"description":"Chương trình đã cập nhật."}`. Mỗi lần cập nhật thành công trả `version` mới.

Nếu gửi `schedules` khi cập nhật, gửi toàn bộ lịch tương lai và lịch đã qua cần giữ. Buổi đang diễn ra hoặc đã kết thúc phải giữ nguyên toàn bộ dữ liệu. Buổi cũ giữ `id`, buổi mới bỏ `id`. Bỏ một buổi khỏi danh sách là yêu cầu xóa buổi. Chủ có thể đổi lịch khi sự kiện chưa hủy và có buổi chưa bắt đầu, kể cả buổi tương lai đã đầy. Buổi còn người đăng ký giữ nguyên ID và các đăng ký khi đổi lịch.

Để tạo hoặc cập nhật cùng ảnh, chọn **Body → Form** trong Thunder Client hoặc gửi multipart tương đương. Dùng tên trường file `image`, JPG/PNG/WebP tối đa 5.120 KiB. Gửi `schedules` bằng một trường văn bản chứa mảng JSON.

```powershell
curl.exe -X POST "http://localhost:8000/api/v1/events/12" -H "Accept: application/json" -H "Authorization: Bearer <token>" -F "_method=PATCH" -F "version=2" -F "image=@cover.jpg"
```

Có thể gửi POST trực tiếp bằng cách bỏ `_method=PATCH`. Bỏ file và cờ xóa để giữ ảnh. Xóa ảnh bằng `remove_image:true` trong PATCH JSON hoặc `remove_image=1` trong multipart. Chọn một thao tác khi muốn thay hoặc xóa ảnh. `image_url` là URL công khai hoặc `null`.

| Mã HTTP | Kỳ vọng khi thử |
|---|---|
| `401` | Token thiếu hoặc hết hiệu lực. |
| `403` | Người cập nhật không phải chủ. |
| `404` | ID sự kiện không tồn tại. |
| `409` | Form cũ nhận `EVENT_VERSION_CONFLICT`. Sự kiện đã hủy nhận `EVENT_CANCELLED`. Sự kiện hết buổi sửa được nhận `EVENT_LOCKED`. Đổi hoặc bỏ buổi đã bắt đầu nhận `SCHEDULE_NOT_EDITABLE`. Xóa buổi còn đăng ký nhận `SCHEDULE_HAS_ACTIVE_REGISTRATIONS`. Giảm sức chứa dưới số đăng ký nhận `CAPACITY_BELOW_ACTIVE_REGISTRATIONS`. |
| `422` | Giá trị hoặc payload không hợp lệ. Lỗi buổi có khóa như `errors["schedules.0.date"]` hoặc `errors["schedules.0.id"]`. |
| `413` | Cả body vượt giới hạn nhận. |

## Đăng ký buổi, hủy đăng ký và quản lý sự kiện đã hủy

Trong Thunder Client, dùng `Authorization: Bearer <token>` của từng tài khoản và `Accept: application/json`. Lấy `event` và `schedule` từ `data.id` và `data.schedules[].id` của API chi tiết. Với PATCH, chọn **Body → JSON**.

| Method và đường dẫn | Request | Kết quả |
|---|---|---|
| `POST /schedules/{schedule}/registration` | Body rỗng. Dùng tài khoản tham gia | `201` cho đăng ký mới, `200` khi gửi lại hoặc đăng ký lại |
| `PATCH /schedules/{schedule}/registration` | `{"status":"da_huy_dang_ky"}`. Dùng tài khoản đã đăng ký | `200`, đăng ký sau khi hủy |
| `GET /me/registrations?page=1` | Dùng tài khoản tham gia | `200`, phân trang theo sự kiện |
| `GET /schedules/{schedule}/registrations?page=1` | Dùng tài khoản chủ sự kiện | `200`, phân trang theo người đăng ký của buổi |
| `PATCH /events/{event}` | `{"status":"da_huy"}`. Dùng tài khoản chủ sự kiện | `200`, chi tiết sau khi hủy sự kiện |
| `DELETE /events/{event}` | Body rỗng. Dùng tài khoản chủ sự kiện | `200`, `{"data":null}` |

Ví dụ phản hồi từ API đăng ký buổi. `my_registration` trong chi tiết dùng cùng cấu trúc với đối tượng bên trong `data`.

```json
{"data":{"id":31,"schedule_id":12,"status":"da_dang_ky","registered_at":"23-11-2026 14:30:00","cancelled_at":null}}
```

Hủy đăng ký trả `status=da_huy_dang_ky` và thời điểm hủy ở `cancelled_at`. Gửi lại cùng thao tác hủy giữ nguyên các mốc giờ. Đăng ký lại khi buổi còn mở dùng lại ID, cập nhật `registered_at` và đặt `cancelled_at=null`. Đăng ký đã có còn hiệu lực vẫn được trả về với `200` khi gửi lại POST. Các thao tác đăng ký giữ nguyên `version` của sự kiện.

`GET /me/registrations` trả `id`, `title`, `image_url`, `status`, `created_at`, `cancelled_at` và `schedules` của mỗi sự kiện. Mảng lịch chỉ gồm các buổi người gọi còn đăng ký, kể cả khi buổi đã kết thúc hoặc sự kiện đã hủy. `status` cấp sự kiện tính theo toàn bộ lịch. Danh sách xếp theo thời điểm đăng ký còn hiệu lực gần nhất giảm dần, rồi ID sự kiện giảm dần.

`GET /schedules/{schedule}/registrations` chỉ trả những người còn đăng ký. Mỗi phần tử `data` có dạng sau. `meta.total` là tổng số đăng ký còn hiệu lực của buổi. Danh sách xếp theo `registered_at` giảm dần, rồi ID đăng ký giảm dần.

```json
{"id":31,"user":{"id":7,"full_name":"Nguyễn An","email":"an@example.com"},"registered_at":"23-11-2026 14:30:00"}
```

Chủ có thể hủy sự kiện khi còn buổi chưa bắt đầu, kể cả buổi đã đầy. Hủy lần đầu tăng `version` một lần. Gửi lại yêu cầu hủy giữ cả `version` và thời điểm hủy. Các đăng ký còn hiệu lực được giữ để người tham gia tự hủy, kể cả sau giờ tổ chức cũ. Sau khi hết đăng ký còn hiệu lực, chủ có thể xóa sự kiện. Ảnh bìa do ứng dụng quản lý được dọn sau khi CSDL lưu xong và không còn sự kiện nào dùng ảnh đó.

| HTTP | Trường hợp |
|---|---|
| `403 FORBIDDEN` | Chủ tự đăng ký buổi, hoặc người khác hủy/xóa sự kiện hay xem danh sách người đăng ký |
| `404 NOT_FOUND` | Sự kiện hoặc buổi không tồn tại, người gọi chưa từng đăng ký buổi cần hủy, hoặc yêu cầu xóa bị gửi lại |
| `409 EVENT_CANCELLED` | Đăng ký mới hoặc đăng ký lại ở sự kiện đã hủy |
| `409 SCHEDULE_ALREADY_STARTED` | Đăng ký mới hoặc hủy đăng ký ở sự kiện chưa hủy khi buổi đã bắt đầu |
| `409 SCHEDULE_FULL` | Buổi đã đủ số người đăng ký |
| `409 EVENT_LOCKED` | Hủy sự kiện chưa hủy khi không còn buổi nào chưa bắt đầu |
| `409 EVENT_NOT_CANCELLED` | Yêu cầu xóa sự kiện chưa hủy |
| `409 EVENT_HAS_ACTIVE_REGISTRATIONS` | Yêu cầu xóa sự kiện còn người đăng ký |
| `422 VALIDATION_FAILED` | Sai mã `status`, gửi trường thừa, gửi thao tác hủy bằng multipart hoặc gửi `page` không hợp lệ |

### Kiểm thử đồng thời

Trên MySQL kiểm thử đã cấu hình, chạy `php vendor/phpunit/phpunit/phpunit --filter EventConcurrencyTest`. C1 kiểm tra hai tài khoản tranh chỗ cuối, C2 kiểm tra hai yêu cầu đăng ký cùng tài khoản, C3 kiểm tra hai form cập nhật cùng `version`. Mỗi ca gửi hai yêu cầu bằng hai tiến trình có kết nối MySQL riêng và kiểm tra dữ liệu cuối trong CSDL.
