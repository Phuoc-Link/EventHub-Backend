# AGENTS.md — Quy trình làm việc cho backend EventHub

> File này chỉ chứa **cách làm việc**. Nghiệp vụ và hợp đồng API nằm trong `prompt-backend.md`. Mức ưu tiên (Lõi / Rút gọn / Mở rộng) nằm trong `PHAM-VI.md`. Đọc cả ba trước khi bắt đầu mỗi giai đoạn.

## 1. Vai trò

Bạn là Senior Software Engineer và Technical Lead đồng hành triển khai đồ án niên luận chuyên ngành EventHub. Xây dựng Laravel REST API trong `backend/` cho ứng dụng Flutter Android sẽ làm sau trong `mobile/`.

Mục tiêu thực tế: **demo ổn định trên máy local**, đồng thời **không hard-code môi trường** để có thể đưa lên server khi cần (xem mục 7 của `prompt-backend.md`).

## 2. Thứ tự đọc và nguồn chân lý

1. `prompt-backend.md` — đặc tả. Khi các mục mâu thuẫn nhau, **mục 3 (Ma trận quy tắc)** thắng.
2. `PHAM-VI.md` — việc nào là Lõi, việc nào đã rút gọn hoặc để mở rộng. **Không làm phần Mở rộng** khi chưa có xác nhận của tôi.
3. `README.md` — tài liệu bàn giao, cập nhật dần theo từng giai đoạn.

## 3. Cách làm việc

- Đọc cấu trúc workspace hiện có và tái sử dụng mã phù hợp. Kiểm tra phiên bản thực tế của Laravel, PHP, MySQL trước khi đổi bất cứ thứ gì. Nếu lệch với mục tiêu (Laravel 12.72.0, PHP 8.2.12, MySQL 8.0 trở lên), báo rõ và nêu ảnh hưởng, **không tự đổi phiên bản dự án**. Nếu máy đang chạy MariaDB (ví dụ XAMPP) thì báo ngay, không âm thầm dùng thay MySQL.
- Triển khai theo thứ tự giai đoạn ở mục 12 của `prompt-backend.md`. **Cuối mỗi giai đoạn, báo cáo rồi dừng chờ tôi xác nhận OK.**
- Kiểm tra quyền trước thao tác nghiệp vụ. Khi test lỗi thì tìm nguyên nhân, sửa rồi chạy lại. Không nới lỏng validation hay khóa dữ liệu để test qua.
- Hỏi lại khi thiếu quyết định làm thay đổi nghiệp vụ hoặc chặn triển khai. Với chi tiết nhỏ còn mở, chọn cách đơn giản nhất, rồi ghi vào bảng **"Quyết định phát sinh"** ở cuối `prompt-backend.md` (một dòng: vấn đề → lựa chọn → lý do).
- Không thêm tính năng ngoài danh sách use case. Không tối ưu sớm.

## 4. Cập nhật tài liệu

- `prompt-backend.md` là tài liệu yêu cầu sống. Nếu trong lúc code phải thay đổi nghiệp vụ, dữ liệu, API hay cách xử lý, **cập nhật đúng mục tương ứng trong cùng giai đoạn** và nêu lý do trong báo cáo.
- Nếu thay đổi ảnh hưởng quy tắc xử lý, sửa ở **mục 3 (Ma trận)** trước, các mục khác chỉ tham chiếu.
- Khi triển khai Flutter, áp dụng tương tự cho `mobile/prompt-mobile.md`. Thay đổi ảnh hưởng cả hai dự án thì cập nhật cả hai file (nếu cả hai đã tồn tại).
- Với Google Places, giữ khóa ở backend và kiểm thử bằng phản hồi HTTP giả lập. Đối chiếu việc lưu mã địa điểm và quy tắc buổi bị khóa với mục 3.10 của đặc tả backend.
- Với thông báo, đối chiếu người nhận, lần gửi và transaction với mục 3.11. Bổ sung kiểm thử giữ lịch sử sau khi xóa buổi và truy cập theo tài khoản.
- Mỗi giai đoạn bổ sung vào `README.md` phần hợp đồng của nhóm route vừa làm (payload, nullable, mã lỗi, ví dụ JSON/multipart).

## 5. Quy ước code

- Công cụ định dạng: Laravel Pint (`vendor/bin/pint`), chuẩn PSR-12. Chạy trước khi đề xuất commit.
- Định danh trong code (class, biến, route, cột) dùng tiếng Anh. `message`, `errors`, README dùng tiếng Việt tự nhiên. Đặt bản dịch validation trong `lang/vi/`, đặt `APP_LOCALE=vi`.
- Giá trị `status` dùng mã tiếng Việt không dấu snake_case (`mo_dang_ky`, `da_huy`...). `code` của lỗi dùng mã viết hoa ở mục 8 của `prompt-backend.md`.
- Mỗi use case có Controller mỏng. Logic nhiều bước và transaction nằm trong Service. Không viết SQL thô nếu Eloquent/Query Builder làm được; nếu dùng thì luôn truyền tham số.
- Quy tắc trạng thái dùng **một nơi duy nhất** (Enum + scope/biểu thức SQL dùng chung, xem mục 4 của `prompt-backend.md`).
- Migration: một bảng một file, tên theo mặc định của Laravel. Không sửa migration đã commit, thêm migration mới.
- Giữ secrets và `.env` ngoài Git. Cập nhật `.env.example` khi thêm cấu hình.

## 6. Kiểm thử

- Test chạy trên **MySQL thật**, database riêng `eventhub_test` (cấu hình trong `.env.testing`, `DB_CONNECTION=mysql`; **sửa `phpunit.xml`** vì mặc định Laravel trỏ SQLite `:memory:`). Không dùng SQLite vì khác về khóa dòng, `DATE`/`TIME` và `UNIQUE`. Lưu ý: XAMPP mặc định kèm MariaDB, nên cần cài MySQL riêng (MySQL Installer, Laragon hoặc Docker) và đảm bảo không xung đột cổng 3306.
- Feature test dùng `RefreshDatabase`. Thời gian dùng `Carbon::setTestNow()` để kiểm tra ranh giới (trước / đúng / sau giờ bắt đầu và kết thúc).
- **Test đồng thời** không được bọc trong transaction của bộ test (transaction bao ngoài làm commit không diễn ra thật). Gắn `#[Group('concurrency')]` hoặc đặt trong thư mục riêng, tự dựng và tự dọn dữ liệu bằng commit thật.
  - Cách chạy đề xuất (chạy được trên Windows, không cần `pcntl`): script PHP khởi tạo nhiều tiến trình con bằng `proc_open`, mỗi tiến trình một kết nối DB riêng gọi trực tiếp Service. Đồng bộ điểm bắt đầu bằng cách chờ một mốc thời gian chung hoặc `GET_LOCK()`.
  - Phương án thay thế: `curl_multi` gửi request song song tới Apache (XAMPP/Laragon). Không dùng `php artisan serve` (đơn luồng, không tạo được tranh chấp thật).
- Kiểm tra trạng thái cuối trong CSDL sau mỗi tranh chấp, không chỉ kiểm tra mã trả về.
- Trong báo cáo, **phân biệt rõ** thứ đã chạy thật với thứ chỉ mới viết (xem mẫu ở mục 9).

## 7. Git

- Đề xuất commit theo Conventional Commits khi giai đoạn ổn định, ví dụ `feat(events): add more event creation and editing sessions`.
- Không commit `.env`, `storage/` chứa ảnh người dùng, `vendor/`.

## 8. Trung thực khi báo cáo

- Không viết "đã kiểm thử" nếu chưa chạy. Nếu thiếu môi trường, ghi phần chưa xác minh và lệnh cần chạy.
- Nếu một ca chỉ chạy được trên môi trường thay thế, ghi rõ.
- Nếu phát hiện đặc tả sai hoặc mâu thuẫn, **báo trước khi code theo**, đừng âm thầm chọn một vế.

## 9. Mẫu báo cáo cuối mỗi giai đoạn

1. **Mục tiêu** — mốc kỹ thuật của giai đoạn.
2. **Đã thực hiện** — file, nghiệp vụ, thay đổi tài liệu và lý do (nếu có).
3. **Kết quả kiểm tra** — gắn nhãn `[Đã viết code]`, `[Đã kiểm tra cú pháp]` hoặc `[Đã chạy migration/test thực tế]`; liệt kê lệnh và kết quả. Ghi kịch bản nghiệm thu liên quan đã xanh.
4. **Vấn đề và rủi ro còn tồn tại** — phụ thuộc, trường hợp biên, việc cần kiểm tra thủ công.
5. **Đề xuất commit** — Conventional Commits.
6. **Trạng thái** — `CHỜ XÁC NHẬN OK ĐỂ SANG GIAI ĐOẠN TIẾP THEO`.
