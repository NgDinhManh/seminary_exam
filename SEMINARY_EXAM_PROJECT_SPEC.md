# Đặc tả dự án web ôn thi Đại chủng viện

Tài liệu tổng hợp chức năng và quy trình nghiệp vụ của dự án cá nhân `seminary_exam`. Các mục ghi **Đề xuất** là phương án để duyệt trước khi triển khai.

## 1. Mục tiêu và phạm vi

Ứng dụng phục vụ việc ôn phần thi tổng hợp Đại chủng viện. Người dùng có thể quản lý ngân hàng câu hỏi, nhập đề có sẵn, tạo bài ôn theo nhu cầu, luyện đề tổng hợp 100 câu, xuất đề để in và xem lại lịch sử. Các chủ đề ban đầu có thể gồm Giáo lý, Kinh Thánh, Giáo Hội, Giáo luật, Xã hội và Tiếng Anh. Người dùng chủ động quản lý danh mục này.

Ứng dụng có hai loại đề:

| Loại đề | Cấu hình |
| --- | --- |
| Đề chuẩn 100 câu | Đúng 100 câu. Người dùng tự đặt số câu theo chủ đề và có thể lưu nhiều mẫu. Hiện chưa có cơ cấu chủ đề cố định. |
| Đề ôn tập tùy chọn | Người dùng chọn một hoặc nhiều chủ đề, tổng số câu hoặc số câu từng chủ đề, cùng thời gian và cách sắp xếp. |

Hai loại đề tự tạo đều có thể dùng online hoặc in. **Đề ôn lại** là loại riêng sinh từ câu sai, câu bỏ trống hoặc cả hai nhóm của một lượt làm đề chính. Loại này không có trong màn Tạo đề. Một đề có thể được làm nhiều lần và xuất nhiều định dạng từ lịch sử.

## 2. Ngân hàng câu hỏi và chủ đề

- Mỗi câu thuộc một chủ đề chính, có đúng bốn lựa chọn A, B, C, D và đúng một lựa chọn đúng. Lựa chọn phải có nghĩa độc lập. Các phương án như “Tất cả các ý trên” hoặc “Đáp án A và B đúng” cần được sửa trước khi đưa vào ngân hàng sử dụng.
- Thông tin bổ sung gồm lời giải và nguồn tham chiếu, chẳng hạn tên tài liệu, trang, số câu trong tài liệu, đoạn Kinh Thánh hoặc số mục Giáo lý.
- Ngân hàng lọc theo tệp nguồn, chủ đề và trạng thái **Bản nháp**, **Chưa có đáp án**, **Sẵn sàng**, **Đã lưu trữ**. Ô Tệp nguồn gợi ý các tệp của tài khoản khi mở và lọc theo tên khi gõ. Câu vẫn tìm được theo tệp đã nhập sau khi tạo phiên bản mới. Menu của từng câu và thanh quản lý các câu đã chọn trên trang hỗ trợ chuyển sang Bản nháp, Sẵn sàng, Lưu trữ và Khôi phục. Câu lưu trữ giữ trạng thái nội dung để khôi phục. Câu đã từng có đáp án không thể chuyển về **Chưa có đáp án**.
- Câu lưu trữ được loại khỏi lần sinh đề mới. Các đề cũ vẫn dùng phiên bản đã lưu. Nếu chủ đề của câu đã lưu trữ, cần khôi phục chủ đề hoặc chuyển câu sang chủ đề đang dùng trước khi khôi phục câu.
- Khi nội dung câu và bốn lựa chọn giữ nguyên, màn Sửa hiển thị đáp án ở chế độ chỉ đọc. Dùng **Đính chính đáp án** hoặc **Bổ sung đáp án** để cập nhật phiên bản hiện tại. Khi đổi nội dung câu hoặc lựa chọn, màn Sửa cho chọn đáp án cho phiên bản mới.
- Xóa vĩnh viễn chỉ áp dụng khi mọi phiên bản đều không liên kết với đề, lịch sử sử dụng trong đề đã xóa, lô nhập hoặc lịch sử đáp án. Màn xem trước liệt kê các câu đủ điều kiện và lý do giữ các câu còn lại. Người dùng có thể xóa phần đủ điều kiện hoặc lưu trữ cả nhóm bằng thao tác riêng. Khi chọn nhiều câu, mỗi lượt xóa yêu cầu mật khẩu hiện tại và cụm xác nhận theo số câu xóa. Máy chủ kiểm tra lại danh sách và thực hiện trong một giao dịch.
- Người dùng có thể thêm, đổi tên và sắp xếp chủ đề. **Đề xuất.** Khi bỏ một chủ đề đã có câu, cho phép chuyển câu sang chủ đề khác hoặc lưu trữ chủ đề. Đề đã tạo giữ tên chủ đề và nội dung theo bản lưu của đề.
- Khi xáo trộn A–D, đáp án đúng đi theo nội dung lựa chọn. Ví dụ, lựa chọn C trong ngân hàng có thể trở thành A trong đề và bảng đáp án của đề ghi A.

Mỗi chủ đề có thể có nhiều từ viết tắt hoặc cụm nhận diện. Đổi tên và sửa cụm nhận diện giữ nguyên các câu đang thuộc chủ đề. Có thể xóa chủ đề chưa sử dụng. Với chủ đề đang có câu hỏi hoặc được tham chiếu từ tài liệu, mẫu đề hay lịch sử, dùng lưu trữ. Có thể chuyển các câu sang một chủ đề đang sử dụng và lưu trữ chủ đề cũ trong cùng thao tác.

## 3. Nhập câu hỏi từ tài liệu

### Sáu ảnh mẫu

| Ảnh | Điểm cần hỗ trợ |
| --- | --- |
| 1 | Câu hỏi in đậm, có tham chiếu Giáo lý và nhiều dòng. Một lựa chọn cũng có thể kéo dài qua nhiều dòng. |
| 2 | Trong cùng trang có lựa chọn xếp dọc và xếp hai cột theo từng câu. Khi đọc theo hàng có thể gặp A, C, B, D. Ghép nội dung theo ký hiệu A–D. |
| 3 | Nội dung lựa chọn đúng được tô đỏ. Màu là dấu hiệu để đề xuất đáp án ở màn xem trước. |
| 4 | Tiêu đề câu màu xanh và cả bốn ký hiệu A–D đều in đậm. Cần tách định dạng của tiêu đề và ký hiệu khỏi định dạng riêng của nội dung lựa chọn. |
| 5 | Tiêu đề câu màu xanh lá và số câu bắt đầu từ 1043 trong phần minh họa. Giữ số câu nguồn để đối chiếu, kể cả khi tài liệu bắt đầu từ số khác 1. |
| 6 | Bảng đáp án ghép số và chữ như `1B`, có cả giá trị ngoài A–D như `42E` đến `46E`. Kiểm tra theo câu tương ứng trong cùng bộ đề nguồn và đưa giá trị E vào danh sách cần xử lý. |

### Quy trình nhập

1. Tải Word `.docx` hoặc PDF có lớp văn bản và chọn chủ đề mặc định nếu muốn. Nhập tay luôn có sẵn.
2. Tách các câu hỏi, lựa chọn và số câu gốc. Hỗ trợ lựa chọn dài qua nhiều dòng và bố cục hai cột khi nhận diện được nhãn A–D. Khi một file chứa nhiều đề đánh số lại, ghép bảng đáp án trong từng đề. Nếu ranh giới giữa các đề chưa rõ, người dùng xác nhận cách ghép ở màn xem trước.
3. **Đề xuất.** Cho phép chọn cách tài liệu đánh dấu đáp án, gồm màu, in đậm, dấu hiệu khác có thể nhận diện hoặc bảng đáp án. Hệ thống chỉ điền đáp án đề xuất khi tín hiệu xác định được một lựa chọn. Khi dấu trực tiếp và bảng đáp án cho kết quả khác nhau, hiển thị cả hai để người dùng đối chiếu.
4. Xem trước, sửa nội dung, gán chủ đề theo lô hoặc từng câu và xác nhận đáp án. Đánh dấu các câu thiếu lựa chọn, có lựa chọn ngoài A–D, thiếu đáp án, nhiều đáp án, có dấu hiệu trùng hoặc có cách ghép chưa rõ. Với đáp án E, kiểm tra tài liệu gốc. Nếu câu gốc có năm lựa chọn thì cần biên tập thành một câu bốn lựa chọn hợp lệ hoặc bỏ qua câu đó. Nếu bảng đáp án ghi nhầm, xác nhận lại lựa chọn đúng từ nguồn.
5. Lưu các câu hợp lệ đã duyệt. Có thể lưu nháp câu cần xử lý tiếp. Câu có chủ đề và đủ bốn lựa chọn hợp lệ nhưng thiếu đáp án có thể lưu với trạng thái **Chưa có đáp án**, theo từng câu hoặc theo lựa chọn trên trang duyệt. Ngân hàng có bộ lọc theo trạng thái này. **Đề xuất.** Khi thấy câu trùng, hiển thị câu đã có để người dùng chọn giữ câu hiện tại, cập nhật hoặc bỏ qua mục nhập.

Trang **Nhập tài liệu** nhận Word và PDF có lớp văn bản. Với PDF, hệ thống trích chữ theo bố cục, dò nhãn A–D và bảng đáp án dạng chữ (ví dụ `1B` hoặc `1. B`). Khi đáp án chỉ được đánh dấu bằng màu hoặc kiểu chữ, người dùng đối chiếu tệp PDF nguồn và xác nhận lại ở màn hình duyệt. PDF không có lớp văn bản cần OCR trước khi nhập. Lô PDF hỗ trợ tải nguồn và đọc lại như lô Word. Hệ thống giữ ranh giới trang để bỏ dòng đầu/chân trang lặp, kể cả khi số trang thay đổi. Có thể nhập mẫu dòng bỏ qua theo từng tài liệu. Khi đọc lại, hệ thống cho xem trước thay đổi và chỉ cập nhật các câu đang chờ duyệt.

### Duyệt theo trang và quản lý lô nhập

- Dùng **Thu hồi câu hỏi đã nhập** trong menu từng tài liệu hoặc sau khi lọc theo **Tệp nguồn** ở Ngân hàng câu hỏi. Cách thứ hai cũng áp dụng khi đã xóa tệp nguồn. Modal xem trước áp dụng cho mọi câu đã lưu của đúng lô, kể cả ở các trang khác. Xác nhận bằng mật khẩu hiện tại và cụm `THU HỒI N CÂU`.
- Câu chỉ thuộc lô này và chưa từng dùng trong đề, chưa có lịch sử đáp án được xóa vĩnh viễn. Dòng duyệt tương ứng chuyển sang Bỏ qua và bỏ liên kết với câu. Các câu có lịch sử đề, lượt dùng, lịch sử đáp án hoặc còn thuộc lô khác được lưu trữ. Đề cũ, kết quả làm bài, tệp nguồn và câu chờ duyệt được giữ. Máy chủ kiểm tra lại phạm vi và liên kết trước khi áp dụng toàn bộ lượt thu hồi trong một giao dịch.

- Lựa chọn A–D tự động trong Word được khôi phục từ định nghĩa đánh số, gồm quy tắc bắt đầu lại và các đoạn chuyển cột. Nếu nhãn chưa xác định được, màn duyệt hiển thị đoạn tương ứng để đối chiếu.
- Khi nội dung câu khớp cụm nhận diện của đúng một chủ đề đang sử dụng, chủ đề đó được đề xuất. Nếu không khớp, dùng chủ đề mặc định của lô. Nếu khớp nhiều chủ đề, người dùng chọn chủ đề ở màn duyệt.
- Có thể bật tự nhận diện câu tiếng Anh trên chủ đề đang dùng. Hệ thống ưu tiên cụm nhận diện cụ thể trong nội dung câu. Khi không có cụm nhận diện, hệ thống xét cả câu hỏi và bốn lựa chọn để gợi ý Tiếng Anh, kể cả với câu ngắn. Dấu tiếng Việt hoặc từ/cụm tiếng Việt không dấu thường gặp loại trừ gợi ý theo ngôn ngữ. Nếu các dấu hiệu gợi ý nhiều chủ đề, màn duyệt yêu cầu chọn. Màn duyệt hiển thị lý do gán và cho phép sửa. Chủ đề Tiếng Anh dùng cùng quy tắc đổi tên, lưu trữ và xóa như các chủ đề khác.
- Mỗi trang có tối đa 10 câu. Bảng thao tác chung áp dụng chủ đề hoặc đáp án đúng cho các câu chờ được chọn. Có thể lưu sẵn sàng, lưu nháp hoặc bỏ qua theo nhóm. Câu chưa hợp lệ ở lại màn duyệt và hiển thị lý do.
- Danh sách tài liệu có tìm kiếm, lọc theo tình trạng, phân trang trên và dưới khi có nhiều trang, và menu để duyệt, tải nguồn, đọc lại, lưu trữ, khôi phục hoặc xóa. Có thể chọn nhiều tài liệu trên cùng một trang. Hộp thoại xóa nêu số câu chờ duyệt sẽ mất và số câu đã lưu được giữ. Xóa nhiều tài liệu yêu cầu mật khẩu hiện tại và cụm xác nhận theo số lượng.
- Xóa tài liệu loại lô khỏi danh sách, xóa tệp nguồn cùng dữ liệu chờ duyệt và mục bỏ qua. Nếu lô đã có câu lưu, giữ tên nguồn, số câu nguồn và liên kết đến phiên bản đã lưu để tiếp tục lọc trong ngân hàng. Nếu kho tệp lỗi, yêu cầu dọn tệp được giữ để thử lại. 
- Đọc lại dùng file nguồn để xem trước các thay đổi. Khi xác nhận, chỉ cập nhật các câu đang chờ có thay đổi. Nếu số lượng hoặc thứ tự số câu nguồn thay đổi, cần nhập lô mới để đối chiếu.

## 4. Cấu hình và sinh đề

1. Chọn **Đề chuẩn 100 câu** hoặc **Đề ôn tập tùy chọn**. Có thể bắt đầu từ mẫu đã lưu hoặc nhập cấu hình mới.
2. Chọn chủ đề, số câu, thời gian nếu có và cách hiển thị. Với đề chuẩn, tổng chỉ tiêu các chủ đề phải đúng 100. Với đề tùy chọn, có thể chọn tổng số trong nhóm chủ đề hoặc đặt chỉ tiêu riêng cho từng chủ đề.
3. Kiểm tra số câu sẵn sàng. Nếu thiếu, hiển thị số câu yêu cầu và số câu hiện có để điều chỉnh cấu hình.
4. Chọn câu theo quy tắc ít gặp. Mỗi câu xuất hiện tối đa một lần trong cùng một đề.
5. Sắp câu theo nhóm chủ đề hoặc xáo trộn toàn đề. Đảo lựa chọn A–D là tùy chọn riêng. Lưu thứ tự cuối cùng để có thể dùng lại từ lịch sử.
6. Bắt đầu làm online hoặc xuất một đề mới để in. Mẫu lưu cấu hình. Mỗi lần sinh đề mới từ mẫu tạo một bộ câu cụ thể để đưa vào lịch sử.

## 5. Ưu tiên câu ít gặp

Mỗi câu có hai bộ đếm. Một bộ đếm dành cho **Đề chuẩn 100 câu** và một bộ đếm dành cho **Đề ôn tập tùy chọn**.

| Khi tạo đề mới | Số lượt dùng để chọn câu |
| --- | --- |
| Đề chuẩn 100 câu, ưu tiên trong loại đề hiện tại | Số lượt trong đề chuẩn 100 câu |
| Đề ôn tập tùy chọn, ưu tiên trong loại đề hiện tại | Số lượt trong đề ôn tập tùy chọn |
| Bật ưu tiên tránh lặp trên cả hai loại đề | Tổng số lượt của hai bộ đếm |

Cả đề online và đề in đều có thể chọn phạm vi ưu tiên. Trong tập câu hợp lệ, lấy các câu có số lượt thấp nhất trước, chọn ngẫu nhiên giữa các câu cùng số lượt. Nếu cấu hình có chỉ tiêu riêng cho từng chủ đề, áp dụng quy tắc trong từng chủ đề. Ví dụ, câu X có 2 lượt đề chuẩn và 0 lượt đề tùy chọn. Câu Y có 0 lượt đề chuẩn và 1 lượt đề tùy chọn. Khi ưu tiên theo loại hiện tại, đề chuẩn chọn Y trước và đề tùy chọn chọn X trước. Khi ưu tiên trên cả hai loại, đề online và đề in đều chọn Y trước vì Y có tổng 1 lượt và X có tổng 2 lượt.

**Thời điểm ghi lượt.** Mỗi câu được cộng một lượt vào bộ đếm tương ứng khi một đề chuẩn hoặc đề ôn tập tùy chọn được tạo thành công. Tùy chọn dùng tổng chỉ ảnh hưởng cách chọn câu. Tải lại, làm lại, xuất thêm hoặc xóa lượt, tệp và cả đề đều giữ số lượt đã ghi.

Đề ôn lại có lịch sử riêng và nằm ngoài hai bộ đếm. Tên đề mới chứa tên đề chính. Có thể làm lại cùng bộ câu qua menu Thao tác, và các lượt làm Đề ôn lại không sinh thêm đề ôn.

## 6. Làm bài và xem kết quả

- Màn làm bài có bảng số câu, trạng thái đã trả lời, đánh dấu để xem lại và tự lưu lựa chọn. Nếu bài có giới hạn thời gian, khi tải lại trang hoặc tiếp tục bài cũ vẫn dùng thời điểm hết giờ ban đầu.
- Nộp bài khi hoàn thành. **Đề xuất.** Tự nộp khi hết giờ và chấm các lựa chọn đã lưu. Bài bỏ dở còn thời gian có thể tiếp tục từ lịch sử.
- Hiển thị số câu đúng, sai, bỏ trống, điểm và kết quả theo chủ đề. **Đề xuất.** Mỗi câu đúng tính một điểm, phần trăm dựa trên tổng số câu. Kết quả từng câu gồm lựa chọn đã chọn, đáp án đúng và lời giải nếu có.
- Từ kết quả, có thể làm lại toàn bộ đề hoặc tạo bài ôn từ các câu trả lời sai. **Đề xuất.** Cho phép dùng kết quả hiện hành khi xác định câu sai, kể cả kết quả đã được chấm lại sau đính chính.

## 7. Xuất file và lịch sử

Đề có thể xuất Word hoặc PDF. **Đề xuất.** Có ba kiểu xuất gồm chỉ đề, đề kèm bảng đáp án cuối file, hoặc đề và đáp án thành hai file riêng. Bản Word phục vụ chỉnh sửa trước khi in. Bản PDF dùng để in trực tiếp. Hai định dạng cùng lấy thứ tự câu và lựa chọn từ đề đã lưu. Khi dàn trang, hạn chế ngắt một câu qua hai trang.

Khi tạo đề để in, người dùng có thể bật **Cho phép lấy câu chưa có đáp án**. Tùy chọn mặc định tắt và áp dụng cùng các chỉ tiêu chủ đề và quy tắc ưu tiên hiện có. Bảng đáp án ghi **Chưa có đáp án** ở vị trí tương ứng. Đề có thể làm online sau khi mọi phiên bản câu hỏi trong đề đã có đáp án. Từ **Các câu hỏi của đề**, người dùng có thể mở đúng phiên bản để bổ sung. Các bản xuất trước đó được lưu trong lịch sử.

Trong Chi tiết đề, mục Các lượt xuất cho phép tạo và tải lại Word hoặc PDF theo từng bố cục. Màn Tạo đề có lựa chọn Xuất đề để in và hiển thị bản xuất trong Chi tiết đề sau khi tạo thành công. Các bản xuất dùng khổ A4, Times New Roman 12 pt, lề trên 1,5 cm và ba lề còn lại 1 cm. Đoạn văn có khoảng cách trước 0 pt, sau 2 pt và giãn dòng 1,2. Lựa chọn A–D bắt đầu cùng lề với câu hỏi và tự bố trí 1, 2 hoặc 4 cột theo độ rộng. Với 2 cột, A–B ở bên trái và C–D ở bên phải. Bảng đáp án ghi chữ A–D theo đúng thứ tự lựa chọn trong bộ đề đã lưu.

Mỗi mục lịch sử lưu thời gian tạo, loại đề, cấu hình, tên chủ đề, nội dung và thứ tự câu hỏi, nội dung và thứ tự lựa chọn, đáp án tại lúc tạo, cùng danh sách lượt làm và bản xuất nếu có. Mỗi lượt làm lưu lựa chọn, thời điểm bắt đầu, trạng thái và kết quả của chính lượt đó.

| Từ lịch sử | Hành động |
| --- | --- |
| Đề đã làm online | Xem kết quả, làm lại cùng đề hoặc xuất Word/PDF để in |
| Đề đã tạo để in | Tải lại, xuất định dạng khác hoặc bắt đầu làm online đúng bộ đề đó |
| Bài đang làm | Tiếp tục lượt cũ nếu còn thời gian |
| Đề đã làm nhiều lần | Xem riêng kết quả từng lượt |

**Đề xuất.** Hành động “Làm lại đề” mở một lượt mới, dùng cùng câu và cùng thứ tự. Hành động “Tạo đề mới từ cấu hình này” sinh một bộ câu mới theo quy tắc ưu tiên hiện tại. Nếu cần theo dõi việc ôn trên giấy, có thể bổ sung ghi điểm thủ công ở giai đoạn sau.

- Có thể đặt tên khi sinh đề. Màn Mẫu đề chuẩn cho phép áp dụng, sửa và xóa mẫu. Cấu hình của đề đã sinh được lưu độc lập.
- Kết quả hiển thị 10 câu mỗi trang và lọc đồng thời các nhóm đúng, sai và chưa trả lời. Có thể tạo bài ôn từ câu sai, câu bỏ trống hoặc cả hai nhóm trong kết quả hoặc lịch sử.
- Khi sửa đề, tên hiển thị có thể đổi và thời gian mới áp dụng cho lượt bắt đầu sau đó. Nếu đề đã có lượt làm hoặc bản xuất, thay đổi thứ tự hoặc cách đảo A–D tạo bản đề riêng với cùng bộ câu. Đề chưa sử dụng có thể sửa tại chỗ. Đề chuẩn hoặc đề ôn tập tùy chọn chỉ xóa vĩnh viễn khi còn 0 lượt làm và 0 lượt xuất. Đề ôn lại có thể xóa cùng mọi lượt làm, lượt xuất và các đề ôn phát sinh từ dữ liệu cũ. Khi xóa một lượt làm, mọi đề ôn phát sinh từ lượt đó cũng được liệt kê và xóa. Chi tiết đề cho xem trước và xóa riêng từng lượt hoặc theo nhóm. Xóa hàng loạt, xóa kèm đề ôn hoặc xóa cả đề yêu cầu mật khẩu hiện tại và cụm xác nhận. Xóa lượt xuất dọn tất cả tệp trên máy chủ của lượt đó. Nếu kho tệp tạm thời lỗi, hệ thống lưu yêu cầu dọn để thử lại.

- Danh sách đề hiển thị tên, kiểu, số câu, thời điểm tạo và menu thao tác. Có thể tìm theo tên, lọc kiểu, lọc đề có ít nhất một trong các chủ đề đã chọn và sắp xếp theo thời điểm tạo. Có thể lọc từ ngày hoặc đến hết ngày tạo theo giờ Việt Nam.
- Trang Chi tiết đề hiển thị cấu hình, số câu theo từng chủ đề tại lúc sinh đề và các lượt làm. Các thao tác xem kết quả, tiếp tục và tạo bài ôn theo lượt nằm ở đây.

- Từ Chi tiết đề, nút **Các câu hỏi của đề** mở nội dung câu và thứ tự lựa chọn đã lưu khi tạo đề. Có thể lọc theo chủ đề đã lưu và tìm trong nội dung câu hỏi. Đáp án đúng được tô xanh mặc định theo thứ tự lựa chọn của đề, áp dụng bản đính chính mới nhất nếu có. Ô **Hiển thị đáp án** cho phép bật hoặc tắt phần đánh dấu. Mỗi trang hiển thị 10 câu. Danh sách có từ hai trang trở lên hiển thị thanh điều hướng ở đầu và cuối.

## Cài đặt và bảo toàn dữ liệu

### Một tài khoản trên mỗi máy

- Khi chia sẻ ứng dụng, dùng một bản cài riêng với cơ sở dữ liệu và kho tệp trống, cấu hình `.env` và khóa ứng dụng riêng. Có thể gửi thêm tệp ngân hàng JSON để người nhận nhập sau khi tạo tài khoản.
- Mỗi bản cài chạy cục bộ và có một tài khoản. Mở **Thiết lập lần đầu** từ trang đăng nhập trên chính máy đang chạy ứng dụng. Khi đã có tài khoản, cả trang thiết lập và lệnh `php artisan seminary:account` đều dừng việc tạo thêm. Mật khẩu tối thiểu 12 ký tự. Các trang vẫn kiểm tra quyền theo tài khoản đăng nhập. Khi tài khoản duy nhất được thay thế, tài liệu nhập, đề, mẫu đề và bộ đếm cũ được gắn lại cho tài khoản mới. Lượt làm và bản xuất đi cùng đề. Trong lúc chưa có tài khoản, các bản ghi này có thể để trống `user_id`.
- Trong **Cài đặt → Tài khoản**, bấm **Gửi email thử** và kiểm tra thư đã đến. Đặt `APP_URL` đúng địa chỉ cục bộ bạn dùng để mở ứng dụng. Trong `.env`, đặt `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` và thiết lập kết nối theo nhà cung cấp. Cấu hình mẫu `MAIL_MAILER=log` chỉ dùng phát triển. Sau khi sửa cấu hình, chạy `php artisan config:clear` nếu từng lưu bộ nhớ đệm cấu hình, rồi khởi động lại tiến trình chạy ứng dụng.
- **Quên mật khẩu?** gửi liên kết có thời hạn đến email đăng nhập. Mở liên kết trên máy đang chạy app. Khi không gửi được thư, chạy `php artisan seminary:recover` ngay trong thư mục bản cài và nhập mật khẩu mới qua lời nhắc ẩn. Đổi mật khẩu trong web yêu cầu mật khẩu hiện tại. Cả hai đường khôi phục và thao tác đổi đều thu hồi phiên đăng nhập cũ.
- Đổi email cần mật khẩu hiện tại, mã gửi đến email cũ rồi mã gửi đến email mới. Email cũ vẫn có hiệu lực cho tới khi xác minh cả hai. Mã hết hạn sau 10 phút và tối đa 5 lần thử. Sau khi đổi, đăng nhập lại bằng email mới.

### Xuất, chia sẻ và nhập ngân hàng câu hỏi

1. Vào **Cài đặt → Sao lưu ngân hàng → Tải tệp JSON**. Định dạng `seminary_exam_question_bank` phiên bản 1 nhóm câu theo chủ đề. Chủ đề có tên, thứ tự, cụm nhận diện, nhận diện Tiếng Anh và trạng thái lưu trữ. Câu hỏi có nội dung hiện hành, bốn ô đáp án, đáp án đúng sau đính chính hoặc giá trị trống, trạng thái, lời giải và nguồn tham chiếu. Tệp chỉ mang nội dung có thể chia sẻ, không chứa ID cơ sở dữ liệu, tài khoản, đề, mẫu đề, lượt làm, điểm, lịch sử sửa, tệp Word/PDF hoặc bộ đếm.
2. Trên máy nhận, chọn tệp rồi bấm **Xem trước khi nhập**. Máy chủ kiểm tra định dạng và báo vị trí câu có lỗi. Chủ đề trùng tên có thể dùng chung hoặc tạo tên hậu tố `(nhập 2)`. Câu giống nội dung, thứ tự A–D và đáp án trong chủ đề đích được bỏ qua. Với câu cùng nội dung và lựa chọn nhưng khác đáp án, có thể chọn nhập một bản riêng. Sau khi đổi lựa chọn, cập nhật bản xem trước.
3. Bấm **Xác nhận nhập** để thêm chủ đề và câu. Ngân hàng hiện có được giữ. Nếu tệp, lựa chọn hoặc dữ liệu đích đã thay đổi, cần xem trước lại. Giới hạn tệp của ứng dụng là 20 MB, đồng thời chịu giới hạn tải lên của PHP. Khi muốn gom hai chủ đề, dùng chức năng chuyển câu trong Quản lý chủ đề.

### Đặt lại hệ thống

1. Mở **Cài đặt → Đặt lại hệ thống** và đối chiếu các số lượng. Tải bản sao ngân hàng nếu muốn giữ chủ đề và câu. Bản sao này chỉ phục hồi ngân hàng.
2. Nhập mật khẩu hiện tại, gõ đúng `ĐẶT LẠI TOÀN BỘ`, rồi nhập mã gửi đến email đăng nhập. Mã dùng một lần, hết hạn sau 10 phút, giới hạn 5 lần nhập sai và gắn với phiên cùng bản xem trước. Nếu không gửi được mã hoặc dữ liệu đã đổi, cần xử lý và xem trước lại.
3. Ứng dụng tuần tự hóa các thao tác trên bản cài để tránh ghi đồng thời khi đặt lại. Dữ liệu học tập được xóa trong một giao dịch, bao gồm chủ đề, câu hỏi và lịch sử đáp án, đề và mẫu, lượt làm/lượt xuất, lô nhập và bộ đếm. Tệp nguồn và tệp xuất trong kho riêng của ứng dụng được dọn sau khi giao dịch thành công. Nếu còn tệp chờ, hệ thống báo và tác vụ dọn hiện có thử lại. Các tệp đã tải về máy người dùng vẫn còn. Tài khoản, cấu hình và cấu trúc cơ sở dữ liệu được giữ. Sau khi hoàn tất, đăng nhập lại bằng tài khoản hiện tại.

## Trang chủ Tổng quan

- Sau khi đăng nhập, trang chủ hiển thị lượt đang làm gần nhất còn thời gian, tài liệu và câu chờ duyệt, câu chưa có đáp án và kết quả đã nộp gần nhất. Các thẻ dẫn trực tiếp đến màn hình tương ứng.
- Ngân hàng có bốn số theo trạng thái câu hỏi và biểu đồ theo từng chủ đề đang dùng. Biểu đồ theo chủ đề phân biệt câu sẵn sàng, chưa có đáp án, bản nháp và câu lưu trữ.
- Biểu đồ hoạt động thống kê số đề tạo, tài liệu nhập, lượt nộp và lượt xuất còn trong hệ thống theo ngày Bangkok. Một lượt xuất gồm nhiều tệp vẫn chỉ tính một lượt. Bộ lọc 7, 30 và 90 ngày áp dụng cho biểu đồ hoạt động và kết quả, mặc định 30 ngày. Khoảng 7 ngày hiển thị theo ngày, các khoảng dài hơn gom theo từng nhóm tối đa 7 ngày.
- Biểu đồ kết quả hiển thị tối đa 12 lượt đã nộp gần nhất, có lọc theo kiểu đề và liên kết đến kết quả. Tỷ lệ dùng số câu đúng theo đáp án sau đính chính chia tổng số câu, kể cả câu bỏ trống. Hoạt động gần đây hiển thị 5 sự kiện mới nhất của tài khoản, độc lập với khoảng lọc.

## 8. Đính chính đáp án sau khi đã sử dụng đề

Trong Ngân hàng câu hỏi, mở **Đính chính đáp án**, chọn phiên bản cần sửa, đối chiếu bốn lựa chọn và chọn đáp án đúng mới. Lý do đính chính là thông tin bắt buộc. Lịch sử của phiên bản hiển thị lựa chọn đúng trước và sau, lý do và thời điểm thay đổi. Hệ thống tự quy đổi chữ A–D theo thứ tự lựa chọn của từng đề.

| Tình huống | Cách xử lý đề xuất |
| --- | --- |
| Tạo đề mới | Dùng đáp án đã sửa trong ngân hàng. |
| Mở đề cũ và làm online | Dùng đúng câu và thứ tự đã lưu. Khi nộp, chấm theo đáp án đính chính áp dụng cho câu trong đề đó. |
| Bài đã nộp | Lưu điểm đã ghi nhận lúc nộp và tính thêm điểm sau đính chính từ lựa chọn người dùng đã lưu. Hiển thị câu thay đổi và cả hai kết quả nếu điểm khác nhau. |
| Tải lại bản in đã xuất | Cho tải đúng bản cũ trong lịch sử. Nếu muốn dùng đáp án mới, xuất bản cập nhật với cùng câu và thứ tự, có ngày đính chính để dễ phân biệt. |
| File đã tải hoặc bản giấy đã in | Dùng bản xuất cập nhật hoặc bảng đáp án đã đính chính để đối chiếu. |
| Sửa nội dung làm đổi nghĩa câu hoặc lựa chọn | Dùng phiên bản câu mới cho đề mới. Với đề cũ, chỉ chấm lại nếu có đính chính xác định được đáp án cho chính câu và các lựa chọn đã xuất hiện lúc đó. |

Ví dụ, một lượt đề 100 câu được chấm 77/100. Sau đó phát hiện câu 18 có đáp án đúng là C trong đề đã lưu, còn đáp án dùng lúc chấm là B. Nếu người dùng đã chọn C, lịch sử hiển thị **78/100 sau đính chính**, kèm điểm lúc nộp là **77/100**. Nếu người dùng từng chọn B, điểm sau đính chính giảm một điểm. Việc đính chính áp dụng cả khi một đề đã được làm nhiều lượt. Bộ đếm xuất hiện dựa trên việc sinh đề và không thay đổi theo việc sửa đáp án.

## 9. Thứ tự triển khai đề xuất

| Giai đoạn | Phạm vi | Mốc sử dụng |
| --- | --- | --- |
| 1. Đưa tài liệu Word vào để ôn | Quản lý chủ đề, nhập tay, nhập Word có xem trước và duyệt, tạo đề tùy chọn và mẫu đề 100 câu, hai bộ đếm, làm online, chấm điểm và lịch sử có làm lại | Dùng được ngân hàng nhập từ tài liệu thật để ôn hằng ngày |
| 2. Đề in, PDF nguồn và đính chính | Nhập PDF có lớp văn bản, xuất Word/PDF, mở đề in để làm online, xuất đề online từ lịch sử, bản đáp án cập nhật và chấm lại sau đính chính | Dùng lại cùng đề qua cả hai hình thức và xử lý được sai sót đáp án |
| 3. Mở rộng theo nhu cầu | Thống kê tiến bộ theo chủ đề, ghi điểm đề giấy, quản lý câu cần ôn và OCR nếu phát sinh nhiều PDF scan | Theo dõi điểm yếu và xử lý thêm các dạng tài liệu thực tế |

Ngay giai đoạn 1, lưu bản nội dung đề, lựa chọn từng lượt và điểm lúc nộp để hỗ trợ đính chính về sau. Dùng file Word gốc có đáp án in đậm, tô màu và bảng đáp án làm đầu vào kiểm tra cho chức năng nhập. Sáu ảnh hiện có xác định các bố cục cần hỗ trợ.

## 10. Các quyết định đề xuất cần duyệt

- Hiển thị điểm sau đính chính làm kết quả hiện hành và giữ điểm lúc nộp để đối chiếu.
- Dùng một điểm cho mỗi câu đúng. Chỉ tiêu theo chủ đề và giới hạn thời gian do người dùng đặt cho từng mẫu.

Các quy tắc đã chốt gồm bốn lựa chọn A–D với một đáp án đúng, hai bộ đếm theo loại đề, tùy chọn dùng tổng khi sinh đề online hoặc đề in mới, ghi lượt một lần khi sinh đề thành công, nhiều mẫu đề chuẩn với tổng 100 câu, và khả năng in hoặc làm online lại từ lịch sử.

## 11. Thiết kế cơ sở dữ liệu

Dự án dùng PHP 8.5, Laravel 13 và SQLite. Giao diện dùng Inertia 2, React 19, TypeScript, Tailwind CSS 4 và Vite. PHPWord đọc và xuất Word. Dompdf dùng để xuất PDF. Tính năng nhập PDF dùng `pdftotext` có sẵn trên máy chủ, tìm trong PATH hoặc trong thư mục chuẩn của Git for Windows. Nếu dùng đường dẫn cài đặt khác, đặt biến môi trường `PDFTOTEXT_BINARY` thành đường dẫn tới chương trình. PHPUnit dùng cho kiểm thử nghiệp vụ và Pint dùng để định dạng PHP. Ngân hàng câu hỏi phục vụ một dự án cá nhân. Mẫu đề, đề đã sinh và lô nhập tài liệu gắn với tài khoản thông qua bảng `users`. Lượt làm và bản xuất thuộc tài khoản thông qua đề đã sinh.

| Bảng | Dữ liệu và quan hệ chính |
| --- | --- |
| `topics` | Tên duy nhất, thứ tự hiển thị và thời điểm lưu trữ chủ đề. |
| `questions` | Định danh ổn định của câu, chủ đề hiện tại và trạng thái nháp, sẵn sàng hoặc lưu trữ. |
| `question_revisions` | Phiên bản nội dung đánh số theo câu, gồm đề bài, bốn ô lựa chọn, đáp án ban đầu, lời giải và nguồn. Câu nháp có thể còn thiếu lựa chọn hoặc đáp án. |
| `answer_corrections` | Nhật ký đính chính cho một phiên bản câu, lưu đáp án trước và sau, lý do và thời điểm. |
| `exam_templates` | Mẫu của người dùng, có tên, loại đề và cấu hình sinh đề lưu dưới dạng JSON. |
| `exams` | Bộ đề đã sinh, lưu chủ sở hữu, mẫu nguồn nếu có, loại đề, cấu hình tại lúc tạo, giới hạn thời gian và mốc sử dụng lần đầu. |
| `exam_questions` | Từng vị trí trong đề, trỏ đến đúng phiên bản câu, giữ tên chủ đề tại lúc tạo, thứ tự lựa chọn và đáp án hiệu lực lúc tạo đề. |
| `exam_attempts` | Từng lần làm của cùng đề, với thời điểm bắt đầu, hết hạn, nộp, số câu đúng lúc nộp và các vị trí đánh dấu xem lại. |
| `exam_answers` | Lựa chọn đã lưu theo lượt làm và câu trong đề. Một lượt chỉ có một lựa chọn hiện hành cho mỗi câu. Giá trị đúng hoặc sai tại lúc nộp được giữ để đối chiếu. |
| `document_imports` và `document_import_items` | Tệp gốc, từng câu tách được theo vị trí, số câu nguồn, nội dung đề xuất, vấn đề cần duyệt và phiên bản câu đã lưu sau khi chấp nhận. |
| `exam_exports` | Lịch sử xuất theo định dạng và bố cục, lưu đường dẫn các tệp và bảng đáp án của bản xuất. |

### Cấu hình mẫu và đề đã sinh

Cấu hình mẫu lưu danh sách chủ đề đã chọn theo thứ tự, chế độ chia theo tổng hoặc chỉ tiêu từng chủ đề, số câu, thời gian, cách sắp xếp câu, tùy chọn đảo lựa chọn và phạm vi ưu tiên ít gặp. Sau khi sinh đề, lưu lại cấu hình đã dùng và kết quả chọn câu. Tên chủ đề tại thời điểm tạo được giữ trong từng vị trí của đề. Khi đổi hoặc xóa mẫu, lịch sử đề vẫn dựa vào cấu hình đã lưu của chính đề đó.

### Giữ lịch sử và chấm lại

- Khi sửa nội dung câu, tạo phiên bản mới. Đề cũ tiếp tục đọc nội dung từ phiên bản đã gắn vào đề. Xáo trộn chỉ làm thay đổi thứ tự hiển thị. Ví dụ, nếu thứ tự lưu là C, A, D, B thì ký hiệu A trên màn hình tương ứng với lựa chọn C gốc. Lưu lựa chọn gốc để đối chiếu với đáp án và các lần đính chính.
- Đính chính áp dụng cho đúng phiên bản nội dung và có thể tính lại từ lựa chọn đã lưu. Điểm lúc nộp và kết quả lúc nộp của từng câu được giữ để xem lại. Câu bỏ trống được suy ra từ các vị trí trong đề chưa có câu trả lời.
- Khóa ngoại ghép ràng buộc phiên bản phải thuộc đúng câu và câu trả lời phải thuộc cùng đề với lượt làm. Khóa duy nhất ngăn một câu xuất hiện hai lần trong đề, hai câu cùng vị trí và hai lựa chọn đồng thời cho cùng một câu trong một lượt.

### Nguồn dữ liệu cho hai số lượt xuất hiện

Bảng `exam_question_usage` lưu hai số lượt theo tài khoản, câu hỏi và loại đề, được cập nhật trong giao dịch sinh đề. Migration nhập lại số lượt từ tất cả đề chuẩn và đề ôn tập tùy chọn còn lưu. Dữ liệu bộ đếm giữ nguyên khi xóa đề hoặc sửa phiên bản câu. `counted_at` lưu mốc sử dụng lần đầu để quản lý bản đề đã sử dụng. Bảng `exam_export_cleanup` giữ các thư mục bản xuất cần dọn lại khi kho tệp gặp lỗi. Laravel Scheduler thử dọn các thư mục chờ mỗi 10 phút.

### Quy tắc kiểm tra khi triển khai tính năng

CSDL giới hạn mã lựa chọn trong A–D. Tầng nghiệp vụ kiểm tra bốn lựa chọn đầy đủ trước khi chuyển câu sang sẵn sàng, đáp án có nghĩa độc lập, thứ tự hiển thị là hoán vị của bốn lựa chọn, và tổng chỉ tiêu đề chuẩn đúng 100. Cấu hình mẫu cần kiểm tra chủ đề và số câu còn sẵn sàng lúc sinh đề. Tệp nguồn và tệp xuất dùng vùng lưu trữ riêng của ứng dụng.
