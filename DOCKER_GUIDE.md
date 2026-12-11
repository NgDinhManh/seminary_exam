# Chạy seminary_exam bằng Docker Desktop

Gói phát hành gồm image Linux **x86-64 (amd64)**, `compose.yaml`, tệp chạy `Chay-Seminary.cmd` cho Windows và hướng dẫn này. Dùng Docker Desktop với **Linux containers**. Người nhận dùng PHP, SQLite và Poppler đã tích hợp trong image. Node.js và Composer chỉ được dùng khi build image.

## Đóng gói để gửi

Mở Docker Desktop. Trong Terminal tại thư mục mã nguồn của `seminary_exam`, chạy:

```powershell
docker build --platform linux/amd64 --provenance=false -t seminary-exam:1.1.1 .
docker image save -o seminary-exam-1.1.1-amd64.tar seminary-exam:1.1.1
```

Gửi gói ZIP chứa tệp TAR, `compose.yaml`, `Chay-Seminary.cmd` và hướng dẫn này. Image tạo bản cài sạch. Mỗi người tạo tài khoản riêng khi chạy lần đầu. Nếu muốn chia sẻ câu hỏi, xuất thêm tệp JSON trong **Cài đặt → Sao lưu ngân hàng** và gửi tệp đó riêng. Giữ tệp `.env`, thông tin SMTP, cơ sở dữ liệu và các volume cá nhân trên máy của bạn.

## Chạy bằng một lần bấm trên Windows

1. Cài Docker Desktop với Linux containers và giải nén toàn bộ ZIP.
2. Mở thư mục giải nén rồi bấm đúp **Chay-Seminary.cmd**. Tệp này sẽ khởi động Docker Desktop nếu cần, nạp image và chạy ứng dụng với volume lưu dữ liệu.
3. Khi trình duyệt mở, điền thông tin trên trang **Thiết lập lần đầu**. Những lần tiếp theo, tệp chạy mở trang đăng nhập. Nếu mở đường dẫn từ Docker Desktop khi chưa có tài khoản, bạn sẽ thấy trang Thiết lập lần đầu và hướng dẫn mở lại tệp chạy để lấy khóa. Cũng có thể dùng nút **Start/Stop** trong Docker Desktop sau khi container đã được tạo.

Nếu đã chạy bản trước, đặt các tệp mới vào đúng thư mục chạy Compose trước đó để tiếp tục dùng volume hiện có. Trên Windows ARM hoặc máy Apple Silicon, gói amd64 có thể cần giả lập. Tệp chạy một lần bấm dành cho Windows.

## Chạy bằng Terminal

1. Cài và mở **Docker Desktop**, chờ Docker Engine chạy. Trên Windows, dùng chế độ Linux containers.
2. Giải nén gói nếu nhận ZIP. Mở Terminal trong thư mục có `compose.yaml` và tệp TAR.
3. Nạp image, rồi chạy ứng dụng:

   ```powershell
   docker image load -i seminary-exam-1.1.1-amd64.tar
   docker compose up -d --wait
   ```

4. Tạo tài khoản duy nhất cho bản cài. Chạy lệnh sau rồi trả lời các câu hỏi về tên, email và mật khẩu. Mật khẩu phải có ít nhất 12 ký tự:

   ```powershell
   docker compose exec app gosu www-data php artisan seminary:account
   ```

5. Mở `http://localhost:8287` để đăng nhập. Nếu được gửi kèm tệp câu hỏi JSON, vào **Cài đặt → Sao lưu ngân hàng** để xem trước và nhập.

Cổng 8287 chỉ mở trên chính máy đang chạy Docker. Nếu cổng đã bận, tạo tệp `.env` **mới trong thư mục giải nén** với dòng `SEMINARY_PORT=8288`, chạy lại `docker compose up -d --wait` và mở `http://localhost:8288`. Giữ nguyên thư mục chạy Compose để tiếp tục dùng cùng volume dữ liệu.

## Dừng, mở lại và sao lưu

- Trong **Docker Desktop → Containers**, bạn có thể dừng và mở lại container. Trong Terminal, dùng `docker compose stop` và `docker compose up -d --wait`.
- Cơ sở dữ liệu SQLite, tệp đã nhập, tệp đã xuất và khóa ứng dụng nằm trong volume `seminary-data` của dự án Compose. Giữ volume khi cập nhật image hoặc tạo lại container. Dùng `docker compose down` nếu muốn gỡ container và vẫn giữ dữ liệu. Lệnh `docker compose down -v` xóa cả volume.
- Dùng sao lưu JSON trong ứng dụng để giữ chủ đề và câu hỏi. Để giữ toàn bộ tài khoản, đề, lượt làm và tệp, sao lưu volume qua Docker Desktop. [Hướng dẫn quản lý volume của Docker](https://docs.docker.com/desktop/use-desktop/volumes/)

## Email và xuất PDF

Bản cài mặc định chưa bật gửi email thật. Gửi từ cùng một địa chỉ cho nhiều bản cài cần dịch vụ gửi thư trung gian trên máy chủ do chủ địa chỉ quản lý. Gói này hỗ trợ SMTP riêng trên từng máy. Để dùng email thật cho **Quên mật khẩu**, xác minh đổi email và xác nhận đặt lại, tạo tệp `seminary-mail.env` cạnh `compose.yaml`. Ví dụ với Gmail, dùng địa chỉ gửi và mật khẩu ứng dụng của chính bạn:

```dotenv
MAIL_MAILER=smtp
MAIL_SCHEME=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=ban@gmail.com
MAIL_PASSWORD=mat_khau_ung_dung
MAIL_FROM_ADDRESS=ban@gmail.com
MAIL_FROM_NAME=seminary_exam
```

Sau đó chạy `docker compose up -d --wait` và chọn **Cài đặt → Tài khoản → Gửi email thử**. Khi chưa cấu hình được SMTP, có thể khôi phục mật khẩu bằng `docker compose exec app gosu www-data php artisan seminary:recover`. [Thông số SMTP của Gmail](https://developers.google.com/workspace/gmail/imap/imap-smtp) · [Mật khẩu ứng dụng Google](https://support.google.com/accounts/answer/185833)

PDF trong image dùng phông **Liberation Serif** thay thế mặc định, hỗ trợ tiếng Việt. Word vẫn đặt tên phông **Times New Roman**. Nếu máy bạn có quyền sử dụng tệp Times New Roman và muốn dùng đúng phông đó cho PDF, chép hai tệp từ thư mục chứa chúng vào volume:

```powershell
docker compose cp ./times.ttf app:/var/www/html/storage/app/private/fonts/times.ttf
docker compose cp ./timesbd.ttf app:/var/www/html/storage/app/private/fonts/timesbd.ttf
```

## Xem lỗi khi khởi động

Chạy `docker compose ps` để xem trạng thái và `docker compose logs --tail=80 app` để xem nhật ký. Nếu Docker báo thiếu image, chạy lại `docker image load`. Nếu máy báo không kết nối được Docker Engine, kiểm tra Docker Desktop đã khởi động và đang dùng Linux containers.

[Hướng dẫn cài Docker Desktop](https://docs.docker.com/desktop/) · [Tài liệu nạp image từ tệp TAR](https://docs.docker.com/reference/cli/docker/image/load/)

