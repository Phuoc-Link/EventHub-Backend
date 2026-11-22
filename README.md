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
