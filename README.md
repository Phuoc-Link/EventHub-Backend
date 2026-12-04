# EventHub — Backend

EventHub là API Laravel cho ứng dụng Flutter Android quản lý và đăng ký sự kiện miễn phí. Hợp đồng API chi tiết và quy tắc nghiệp vụ nằm trong [đặc tả backend](prompt-backend.md).

## Môi trường

| Thành phần | Phiên bản |
|---|---|
| Laravel | 12.72.0 |
| PHP CLI | 8.2.12 |
| Laravel Sanctum | 4.4.0 |
| Máy chủ cơ sở dữ liệu | MySQL Community Server 8.0.44 trong môi trường kiểm thử. Yêu cầu MySQL 8.0 trở lên, InnoDB |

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
php artisan storage:link
php artisan serve --host=0.0.0.0 --port=8000
```

Mỗi bảng có một migration `create_*` riêng (`users`, `events`, `schedules`, `registrations`). Nếu CSDL dev được tạo bằng các migration `add_eventhub_fields_*` cũ, bảng `migrations` vẫn ghi tên file cũ, nên `php artisan migrate` sẽ báo bảng đã tồn tại. Chạy `php artisan migrate:fresh --seed` thay thế. Lệnh này xóa toàn bộ dữ liệu của CSDL đích, vì vậy chỉ dùng trên CSDL dev hoặc demo.

Dùng `GET http://localhost:8000/up` để kiểm tra ứng dụng đang chạy. Trong Thunder Client trên cùng máy, bắt đầu từ `http://localhost:8000/api/v1`. Để nạp tài khoản và sự kiện mẫu, làm theo phần [Dữ liệu demo](#dữ-liệu-demo).

### Chuyển từ local lên máy chủ

| Hạng mục | Local | Máy chủ |
|---|---|---|
| Ứng dụng | `APP_ENV=local`. Có thể bật `APP_DEBUG=true` | `APP_ENV=production` và `APP_DEBUG=false` |
| Cơ sở dữ liệu | MySQL 8.0+, CSDL `eventhub` hoặc CSDL dành riêng cho demo | MySQL 8.0+, thông tin kết nối và tài khoản lấy từ `.env` của máy chủ |
| Máy chủ HTTP | `php artisan serve --host=0.0.0.0 --port=8000` hoặc Apache. Với Apache, trỏ thư mục web vào `public/` | Apache/Nginx chuyển PHP qua PHP-FPM. Trỏ thư mục web vào `public/` và cấp quyền ghi cho `storage/`, `bootstrap/cache/` |
| `APP_URL` | Dùng `http://localhost:8000` cho Thunder Client trên máy phát triển, `http://10.0.2.2:8000` cho trình giả lập Android hoặc `http://<IP-LAN>:8000` cho điện thoại thật | URL HTTPS thật. Flutter thêm `/api/v1` vào URL này khi cấu hình `baseUrl` |
| Ảnh công khai | `IMAGE_DISK=public` và `php artisan storage:link` | Dùng cùng cấu hình public disk. Xem cách ánh xạ thư mục bên dưới nếu máy chủ hạn chế tạo liên kết |
| Cache, phiên và hàng đợi | `CACHE_STORE=file`, `SESSION_DRIVER=file`, `QUEUE_CONNECTION=sync` | Có thể giữ cấu hình local hoặc dùng `database` cho cache và phiên. Dữ liệu chi tiết sự kiện đọc từ MySQL |
| Dọn token hết hạn | Chạy `php artisan sanctum:prune-expired --hours=24` khi cần hoặc `php artisan schedule:work` | Đặt cron chạy `php artisan schedule:run` mỗi phút trong thư mục backend để kích hoạt lịch dọn hằng ngày |

Sau khi điền `.env` trên máy chủ, thiết lập `APP_KEY` một lần cho bản cài mới. Chạy các lệnh sau từ thư mục backend.

```sh
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan storage:link
php artisan config:cache
php artisan route:cache
```

Sau khi đổi `APP_URL`, chạy lại `php artisan config:cache` nếu đang dùng cache cấu hình. Với Android dùng HTTP trên môi trường dev, cấu hình ứng dụng cho phép cleartext tới địa chỉ backend. Điện thoại thật cần cùng mạng với máy chạy backend và kết nối được tới cổng phục vụ HTTP.

### Ảnh công khai

Khi `IMAGE_DISK=public`, ảnh bìa nằm trong `storage/app/public/events/` và avatar nằm trong `storage/app/public/avatars/`. Lệnh `php artisan storage:link` nối `public/storage` với `storage/app/public`. Nếu máy chủ hạn chế tạo liên kết, cấu hình web server ánh xạ riêng `/storage/` tới `storage/app/public/` và phục vụ đường dẫn này dưới dạng tệp tĩnh.

API trả URL đầy đủ từ `APP_URL` và đường dẫn ảnh, ví dụ `http://10.0.2.2:8000/storage/events/cover.png`. Có thể mở trực tiếp URL của `image_url` hoặc `avatar_url` trên trình duyệt mà không cần Bearer token. Để gán ảnh cho tài khoản hoặc sự kiện, tải ảnh qua API cập nhật tương ứng. Khi trường là `null` hoặc tải ảnh thất bại, Flutter dùng ảnh mặc định.

### Dữ liệu demo

`DemoSeeder` chạy trong môi trường `local` hoặc `testing`. Ba tài khoản mẫu cùng dùng mật khẩu `password123`.

| Tài khoản | Vai trò trong demo |
|---|---|
| `owner@eventhub.test` | Chủ các sự kiện mẫu. Dùng để cập nhật lịch, xem người đăng ký, hủy và xóa sự kiện |
| `user1@eventhub.test` | Người tham gia. Dùng để đăng ký, hủy đăng ký và xem lịch đã đăng ký |
| `user2@eventhub.test` | Người tham gia thứ hai. Dùng để đối chiếu số chỗ và quyền truy cập |

`php artisan db:seed` bổ sung dữ liệu mẫu vào CSDL đã chạy migration và giữ các tài khoản, sự kiện mẫu còn tồn tại. Muốn lấy lại đủ các trạng thái theo giờ Việt Nam hiện tại, dùng một CSDL demo riêng và chạy ngay trước buổi trình bày.

```powershell
php artisan migrate:fresh --seed
```

Lệnh `migrate:fresh` xóa mọi bảng và dữ liệu trong CSDL đích. Hãy xác nhận `DB_DATABASE` đang trỏ tới CSDL dành riêng cho demo trước khi chạy.

| Sự kiện mẫu | Cách kiểm tra |
|---|---|
| Hội thảo Công nghệ EventHub | Sự kiện hai buổi còn chỗ. Tài khoản tham gia mở chi tiết để đăng ký, hủy đăng ký hoặc đăng ký lại từng buổi |
| Thực hành Thiết kế API | Buổi có sức chứa 1 và đã đầy. `user1` thử đăng ký và nhận `409 SCHEDULE_FULL` |
| Tọa đàm Đang diễn ra | Chi tiết hiển thị buổi `dang_dien_ra` khi kiểm tra trong khoảng giờ đã seed |
| Gặp gỡ Cộng đồng | Sự kiện đã kết thúc. Dùng bộ lọc `status=da_ket_thuc` để tìm |
| Chuỗi Chia sẻ Hai ngày | Buổi đầu đã kết thúc, buổi sau còn mở. Chủ thử sửa mô tả hoặc buổi sau |
| Seminar Đã hủy còn đăng ký | DELETE trả `409 EVENT_HAS_ACTIVE_REGISTRATIONS`. `user1` có thể tự hủy đăng ký trước khi chủ thử xóa lại |
| Buổi giao lưu Đã hủy | Sự kiện đã hết đăng ký có hiệu lực. Chủ thử DELETE và nhận `200 {"data":null}` |

Ảnh mẫu trong `database/seeders/images/` được chép sang public disk. Mở chi tiết sự kiện hoặc hồ sơ mẫu, lấy URL và kiểm tra tải ảnh trên thiết bị demo. Mục 7 của [checklist demo](PHAM-VI.md#7-checklist-demo) có các bước kiểm tra trước buổi trình bày.

<details>
<summary>Ảnh mẫu tạo bằng ImageGen và prompt tương ứng</summary>

Hai ảnh bìa được lưu dưới dạng JPG 768 × 432. Avatar của chủ sự kiện mẫu là JPG 256 × 256.

`eventhub-demo-workshop.jpg`

```text
Use case: photorealistic-natural. Asset type: a landscape mobile event card cover demo photo for a Vietnamese university workshop. A small university technology workshop in a warm bright Vietnamese campus classroom, photographed candidly from mid-room, student attendees from behind and an instructor softly in the background. Laptop screens and whiteboard have no legible content. Warm daylight, natural wood, a few teal accents, clean editorial photography with a strong clear subject grouping at thumbnail size, framing that works cropped to 16:9. No readable text, no logos, no watermark.
```

`eventhub-demo-community.jpg`

```text
Use case: photorealistic-natural. Asset type: a landscape mobile event card cover demo photo for a student community meetup. Small welcoming university meetup in Vietnam, candid wide photograph of young adult student volunteers collaborating around a table on an outdoor covered campus terrace, soft green garden in background. Casual, sunlight, vivid but natural muted indigo and green accents, balanced 16:9 landscape composition and clear shapes at thumbnail size. Faces can be candid; avoid posing, readable lettering, logos, watermarks.
```

`eventhub-demo-owner.jpg`

```text
Use case: photorealistic-natural. Asset type: a square sample avatar for a fictitious Vietnamese campus event organizer. Friendly Vietnamese young adult woman with a simple dark teal shirt in clean professional head-and-shoulders photograph, gentle smile, face centered with breathing room on all sides for circular crop. Soft natural window illumination, simple warm light neutral background, understated editorial photography. No text, no logos, no watermark.
```

</details>

## Kiểm thử trên MySQL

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

`phpunit.xml` đặt `DB_DATABASE=eventhub_test`. Bộ kiểm thử gồm lược đồ, hợp đồng API, quyền thao tác, ranh giới giờ Việt Nam và UTC, cùng các ca đồng thời C1–C3. [DemoSeederTest](tests/Feature/DemoSeederTest.php) kiểm tra bảy tình huống mẫu và việc giữ dữ liệu khi seed lại. Các kịch bản N1–N14 nằm trong [mục 11 của đặc tả](prompt-backend.md#11-kịch-bản-nghiệm-thu).

## Hợp đồng chung

Các API nghiệp vụ dùng tiền tố `/api/v1`. Gửi `Accept: application/json`. Mã trạng thái nghiệp vụ dùng tiếng Việt không dấu. `code` của lỗi là mã viết hoa để Flutter xử lý. `message` và nội dung trong `errors` dùng tiếng Việt.

### Thành công

```json
{"data":{"id":12}}
```

Khi thao tác thành công không có dữ liệu trả về, `data` là `null`. ID, sức chứa, số đếm và `version` là số nguyên JSON. Các cờ `can_*` là boolean.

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

PATCH JSON với `{"address":null,"remove_avatar":true}` xóa địa chỉ và ảnh. Gửi ít nhất một trường cần thay đổi. `full_name` dài 2–100 ký tự và `address` dài tối đa 255 ký tự. Bỏ trường để giữ giá trị hiện tại. Các trường `email`, `password` và `role` bị từ chối.

Tải ảnh bằng multipart. Ví dụ bằng PowerShell với `curl.exe`:

```powershell
curl.exe -X POST "http://localhost:8000/api/v1/me" -H "Accept: application/json" -H "Authorization: Bearer <token>" -F "_method=PATCH" -F "full_name=Nguyễn An" -F "avatar=@avatar.png"
```

Có thể bỏ phần `_method=PATCH` để gửi POST trực tiếp. Cờ xóa là `true`/`false` trong JSON, `1`/`0` trong multipart. Gửi ảnh mới kèm cờ xóa đang bật, gửi trường ngoài hợp đồng hoặc gửi ảnh sai loại hay quá 5.120 KiB trả `422`. Laravel nhận JPG, PNG và WebP. Cả body vượt giới hạn nhận trả `413`. `address` và `avatar_url` có thể là `null`. Ảnh có URL công khai tuyệt đối và tải được bằng GET.

Thiếu token, token hết hạn hoặc đã thu hồi trả `401/UNAUTHENTICATED`. Giới hạn chung mặc định 60 request/phút. Lần nhập sai thông tin đăng nhập thứ 10 vẫn trả `422`. Lần tiếp theo trong cửa sổ 60 giây trả `429/TOO_MANY_REQUESTS` kèm `Retry-After`. Đăng nhập thành công trước ngưỡng xóa bộ đếm sai của cặp email và IP.

### Cấu hình và vận hành

- Bản hiện tại dùng bcrypt. Mật khẩu lúc đăng ký phải có ít nhất 8 ký tự. Đăng ký và đăng nhập đều từ chối mật khẩu dài quá 72 byte UTF-8 hoặc chứa ký tự NUL.
- `API_RATE_LIMIT_PER_MINUTE` mặc định `60`, tính theo IP cho route công khai và theo ID người dùng cho route yêu cầu token. `LOGIN_MAX_ATTEMPTS` và `LOGIN_DECAY_SECONDS` mặc định `10` và `60`. Dùng `CACHE_STORE=file` cho môi trường demo.
- Token Sanctum được kiểm tra theo `expires_at` của từng token. `SANCTUM_TOKEN_PREFIX` điều chỉnh tiền tố token nếu cần. Flutter lưu token trong bộ lưu trữ bảo mật.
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

`GET /events` nhận `q`, `status`, `start_date`, `end_date` và `page`. `q` tối đa 255 ký tự. Tìm chuỗi con không phân biệt hoa thường hoặc dấu trong tên, mô tả hoặc địa điểm. Ngày lọc dùng `DD-MM-YYYY` và tính cả hai đầu. Nếu vừa tìm địa điểm vừa lọc ngày, hai điều kiện có thể khớp ở hai buổi khác nhau của cùng sự kiện. Bỏ `status` để xem sự kiện chưa hủy và còn buổi chưa kết thúc. Có thể lọc `mo_dang_ky`, `dong_dang_ky`, `da_ket_thuc` hoặc `da_huy`.

Ví dụ `GET /api/v1/events?q=hoi%20thao&status=mo_dang_ky&page=1`. Mỗi thẻ có `id`, `title`, `image_url`, `status`, `created_at`, `cancelled_at` và `representative_schedule`. Buổi đại diện gồm `id`, `date`, `start_time`, `end_time` và `location`. Việc chọn buổi đại diện dựa trên toàn bộ lịch nên buổi này có thể nằm ngoài khoảng ngày lọc hoặc đã đầy khi buổi khác vẫn còn chỗ. `GET /me/events?page=1` trả lịch và cờ `can_edit`, `can_cancel_event`, `can_delete`. Sự kiện của chủ xếp theo `created_at` giảm dần, rồi ID giảm dần.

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

Tiêu đề dài 3–120 ký tự và mô tả tối đa 3.000 ký tự. Sự kiện có từ 1 đến 30 buổi trên các ngày khác nhau. Mỗi buổi cần địa điểm tối đa 200 ký tự và sức chứa nguyên từ 1 đến 1.000. Buổi mới hoặc buổi được sửa phải bắt đầu sau thời điểm gửi yêu cầu theo giờ Việt Nam. Giờ kết thúc phải sau giờ bắt đầu trong cùng ngày.

`version` bắt đầu từ 1. Để cập nhật, lấy `version` từ chi tiết và gửi ít nhất một trường cần sửa trong `title`, `description`, `schedules`, `image`, `remove_image`. Ví dụ PATCH cập nhật mô tả với `{"version":1,"description":"Chương trình đã cập nhật."}`. Mỗi lần cập nhật thành công trả `version` mới.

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

### Google Maps cho địa điểm từng buổi

Chạy `php artisan migrate` để thêm cột `schedules.google_place_id`. Điền `GOOGLE_PLACES_API_KEY` trong môi trường Laravel để bật gợi ý. Trên Google Cloud, bật Places API (New) và cấu hình thanh toán, giới hạn khóa và theo dõi số lượt gọi. Khi dùng cache cấu hình, xây lại cache sau khi thay đổi biến môi trường. [Thiết lập Google Places](https://developers.google.com/maps/documentation/places/web-service/usage-and-billing)

| API | Dữ liệu |
|---|---|
| `POST /api/v1/places/autocomplete` | Bearer token và JSON `{"query":"Nhà văn hóa"}`. `200` trả `data` là danh sách tối đa 5 mục `place_id`, `main_text`, `secondary_text`. Gợi ý rỗng trả `data: []`. `422` cho từ khóa sai, `429` khi quá giới hạn, `503 PLACES_UNAVAILABLE` khi chưa cấu hình hoặc Google gặp lỗi. |
| Tạo và cập nhật sự kiện | Trong mỗi phần tử của `schedules`, `location` vẫn bắt buộc và do chủ nhập. Gửi `google_place_id` để liên kết hoặc `null` để gỡ. Áp dụng cho cả JSON và `schedules` dạng JSON trong multipart. |

Client cũ bỏ qua `google_place_id` giữ mã khi `location` giữ nguyên, hoặc bỏ mã khi thay địa điểm. Lịch đã bắt đầu hoặc kết thúc vẫn phải giữ nguyên cả địa điểm và mã. `schedules[]` trong các phản hồi đầy đủ trả mã dạng chuỗi hoặc `null`.

Chỉ lưu mã địa điểm Google và phần địa chỉ do chủ nhập. Công bố điều khoản sử dụng và chính sách quyền riêng tư của EventHub khi cung cấp tính năng Places cho người dùng. [Chính sách hiển thị và lưu dữ liệu Google Places](https://developers.google.com/maps/documentation/places/web-service/policies)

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

## Thông báo trong app

Chạy `php artisan migrate` để tạo bảng `notifications`. API dùng Bearer token và phục vụ người nhận đang đăng nhập.

| API | Dữ liệu trả về |
|---|---|
| `GET /api/v1/notifications?page=1` | Danh sách phân trang từ mới đến cũ. |
| `GET /api/v1/notifications/unread-count` | `data.unread_count` là số thông báo có `read_at: null`. |
| `PATCH /api/v1/notifications/{id}/read` | Body rỗng. Trả dòng thông báo với `read_at` của lần đầu đọc. Mã người khác gửi lên trả `404`. |
| `PATCH /api/v1/notifications/read-all` | Body rỗng. Trả `data.unread_count` sau khi đánh dấu những dòng chưa đọc của tài khoản. |

Mỗi dòng có `id`, `type`, `message`, `schedule_id`, `event_id`, `created_at`, `read_at`. `event_id` suy ra từ buổi nếu buổi còn tồn tại. Thời điểm trả theo giờ Việt Nam với định dạng `DD-MM-YYYY HH:mm:ss`.

- `schedule_registered` báo cho chủ khi một đăng ký được tạo hoặc được kích hoạt lại.
- `event_cancelled` báo một lần cho mỗi người đang còn đăng ký sự kiện.
- `schedule_updated` báo cho người còn đăng ký buổi có thay đổi về lịch hoặc địa điểm. Một lần sửa nhiều trường cho cùng buổi tạo một thông báo cho mỗi người nhận.

Xóa buổi đặt `schedule_id` về `null` và giữ lại nội dung. Có thể thử bằng hai tài khoản: khách đăng ký hai buổi, chủ sửa một buổi rồi hủy sự kiện. Sau khi khách hủy các đăng ký và chủ xóa sự kiện, khách vẫn đọc được thông báo cũ.

## Đối chiếu chức năng UC01–UC18

Các đường dẫn bên dưới dùng tiền tố `/api/v1`. Bộ kiểm thử thực thi các yêu cầu qua API Laravel. Lý do chọn các quy tắc về trạng thái, quyền và dữ liệu hiển thị được ghi trong [mục 3.9 của đặc tả](prompt-backend.md#39-quyết-định-nghiệp-vụ-có-chủ-ý).

| ID | API | Kết quả đối chiếu trong kiểm thử |
|---|---|---|
| UC01 | `POST /register` | Chuẩn hóa email, tạo hồ sơ và từ chối email trùng. [AuthTest](tests/Feature/AuthTest.php#L16), [ConcurrentRegistrationTest](tests/Feature/ConcurrentRegistrationTest.php#L15) |
| UC02 | `POST /login` | Token Bearer và hồ sơ khi thông tin đúng, lỗi chung khi nhập sai, hạn 30 ngày. [AuthTest](tests/Feature/AuthTest.php#L76), [kiểm tra hạn token](tests/Feature/AuthTest.php#L88) |
| UC03 | `POST /logout` | Thu hồi đúng token gửi trong yêu cầu. [AuthTest](tests/Feature/AuthTest.php#L111) |
| UC04 | `GET /events` | Chọn buổi đại diện, đổi trạng thái đúng mốc thời gian và phân trang. [EventReadTest](tests/Feature/EventReadTest.php#L17) |
| UC05 | `GET /events?q=…&status=…` | Kết hợp từ khóa, trạng thái và khoảng ngày. Link phân trang giữ bộ lọc. [EventReadTest](tests/Feature/EventReadTest.php#L17), [kiểm tra phân trang](tests/Feature/EventReadTest.php#L161) |
| UC06 | `GET /events/{event}` | Chi tiết có người tạo, lịch, đăng ký của người xem và các cờ thao tác. [EventReadTest](tests/Feature/EventReadTest.php#L77) |
| UC07 | `POST /schedules/{schedule}/registration` | Đăng ký hai buổi độc lập. Gửi lặp trả cùng đăng ký. Hai người tranh chỗ cuối chỉ một người thành công. [RegistrationWriteTest](tests/Feature/RegistrationWriteTest.php#L32), [EventConcurrencyTest](tests/Feature/EventConcurrencyTest.php#L72) |
| UC08 | `PATCH /schedules/{schedule}/registration` | Hủy một buổi giữ đăng ký ở buổi khác. Yêu cầu hủy lặp giữ mốc giờ. [RegistrationWriteTest](tests/Feature/RegistrationWriteTest.php#L32) |
| UC09 | `GET /me/registrations` | Phân trang theo sự kiện, chỉ hiển thị các buổi còn đăng ký của người gọi. [RegistrationReadTest](tests/Feature/RegistrationReadTest.php#L21) |
| UC10 | `POST /events` | Tạo nhiều buổi, từ chối ngày trùng và lưu ảnh bìa công khai. [EventWriteTest](tests/Feature/EventWriteTest.php#L34), [RegistrationWriteTest](tests/Feature/RegistrationWriteTest.php#L32) |
| UC11 | `GET /me/events` | Lịch và cờ thao tác của sự kiện do người dùng tạo. [EventReadTest](tests/Feature/EventReadTest.php#L126) |
| UC12 | `PATCH /events/{event}` hoặc `POST /events/{event}` | Chặn form cũ, giữ ID buổi có đăng ký khi đổi lịch và khóa buổi đã bắt đầu. [EventWriteTest](tests/Feature/EventWriteTest.php#L122), [RegistrationWriteTest](tests/Feature/RegistrationWriteTest.php#L195) |
| UC13 | `PATCH /events/{event}` với `status=da_huy` | Hủy sự kiện còn buổi sửa được. Giữ các đăng ký còn hiệu lực và thời điểm hủy khi gửi lặp. [EventLifecycleTest](tests/Feature/EventLifecycleTest.php#L34) |
| UC14 | `GET /schedules/{schedule}/registrations` | Chỉ chủ xem được thông tin người còn đăng ký. Phân trang sau khi lọc. [RegistrationReadTest](tests/Feature/RegistrationReadTest.php#L124) |
| UC15 | `GET /me` | Token hợp lệ trả hồ sơ của tài khoản hiện tại. [ProfileTest](tests/Feature/ProfileTest.php#L27) |
| UC16 | `PATCH /me` hoặc `POST /me` | Cập nhật từng phần, giữ/thay/xóa avatar và từ chối trường được bảo vệ. [ProfileTest](tests/Feature/ProfileTest.php#L37) |
| UC17 | `DELETE /events/{event}` | Chỉ xóa sau khi hủy sự kiện và hết đăng ký còn hiệu lực. Dọn ảnh bìa và trả 404 khi xóa lặp. [EventLifecycleTest](tests/Feature/EventLifecycleTest.php#L98) |
| UC18 | `GET /notifications`, `GET /notifications/unread-count`, `PATCH /notifications/{id}/read`, `PATCH /notifications/read-all` | Xem và đánh dấu thông báo của người nhận. Kiểm tra thông báo phát sinh từ đăng ký, sửa lịch và hủy sự kiện. |
