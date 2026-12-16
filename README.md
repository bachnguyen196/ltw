# Quản lý người vận chuyển

Website PHP thuần, MySQL, Bootstrap và JavaScript. Quản trị viên quản lý hồ sơ người vận chuyển; tài xế đăng ký và cập nhật hồ sơ cá nhân.

## Chạy website

Tải **Code → Download ZIP** từ GitHub, giải nén rồi mở **start.bat**. Lần đầu chương trình tải PHP/MySQL, tạo CSDL và 40 hồ sơ ban đầu, sau đó mở trình duyệt. Máy cần Windows 10/11 64-bit, Internet trong lần chạy đầu và khoảng 2 GB trống.

- Quản trị viên: `admin` / `admin123`.
- Tài xế: `taixe` / `taixe123`.
- Dừng chương trình bằng **stop.bat**. Dữ liệu được giữ cho lần sau.

Nếu dùng Git:

```powershell
git clone https://github.com/bachnguyen196/ltw.git
cd ltw
.\start.bat
```

## Cấu trúc

```text
ltw/
├── assets/              CSS, JavaScript, hình ảnh và thư viện
├── includes/            Kết nối CSDL và các hàm PHP dùng chung
│   └── setup/           Khởi tạo dữ liệu và chuẩn bị PHP/MySQL
├── storage/             Ảnh hồ sơ tải lên
├── admin.php            Trang quản trị
├── driver.php           Trang tài xế
├── api.php              Xử lý AJAX
├── login.php            Đăng nhập, đăng ký
├── logout.php           Đăng xuất
├── index.php            Trang vào hệ thống
├── media.php            Đọc ảnh hồ sơ
├── config.php           Cấu hình CSDL
├── database.sql         Cấu trúc các bảng
├── health.php           Kiểm tra máy chủ đang chạy
├── router.php           Định tuyến máy chủ PHP
├── start.bat / start.ps1 Khởi động
└── stop.bat / stop.ps1   Dừng chương trình
```

## Chức năng

Quản trị viên thêm, sửa, xóa mềm, khôi phục và xét duyệt hồ sơ; quản lý giấy tờ, phương tiện, khu vực hoạt động và tài khoản. Tài xế hoàn thiện hồ sơ rồi gửi xét duyệt. Mã tài xế cấp tự động. Mỗi tài xế đăng ký một khu vực; bản đồ hiển thị tâm khu vực đó.

Form được tạo trong `assets/js/app.js`. JavaScript gửi `FormData` bằng `fetch` tới `api.php`; PHP kiểm tra và truy vấn MySQL, trả JSON để cập nhật giao diện. Các nhánh chính là `driver-save`, `driver-delete` và `driver-restore`.

## Dữ liệu và môi trường

Môi trường đã tải nằm trong `%LOCALAPPDATA%\NguoiVanChuyen`. Địa chỉ web ghi tại `.runtime/url.txt`; đường dẫn CSDL và log MySQL ghi tại `.runtime/portable-location.txt`. Giữ nguyên vị trí thư mục dự án để dùng lại cùng CSDL. Lần khởi động sau không ghi đè hồ sơ hoặc đặt lại mật khẩu.

Gói tải về nằm trong `.runtime/packages`, được kiểm tra SHA256 trước khi giải nén. Không đưa thư mục này, ảnh trong `storage`, `config.local.php` hoặc bản sao CSDL đang dùng lên GitHub.

Muốn chuẩn bị bản chạy offline, mở PowerShell tại thư mục dự án và chạy `./start.bat -Package`. File ZIP được tạo cạnh thư mục dự án. Mang ZIP sang máy khác, giải nén và chạy `start.bat`. Nền bản đồ cần Internet; các thao tác quản lý dùng CSDL cục bộ.
