# Quản lý người vận chuyển

Ứng dụng PHP thuần và MySQL, có phân quyền quản trị viên và người vận chuyển. Giao diện sử dụng Bootstrap; các thao tác quản lý gửi bằng AJAX.

## Chạy chương trình

Tải trên GitHub: chọn **Code → Download ZIP**, giải nén toàn bộ, rồi nhấp đúp **`CHAY-MAY-TRUONG.cmd`**. File này luôn chọn PHP/MySQL riêng, kể cả máy trường đã có XAMPP. Có thể dùng Git:

```powershell
git clone https://github.com/bachnguyen196/ltw.git
cd ltw
.\CHAY-MAY-TRUONG.cmd
```

Repository chứa đủ mã nguồn, Bootstrap/Leaflet, SQL, chương trình tự tạo 40 hồ sơ ban đầu và bộ setup PHP/MySQL. Không cần chép CSDL hay ảnh hồ sơ từ máy nhà. Lần chạy đầu từ GitHub cần Internet để tải PHP/MySQL; các lần sau dùng gói đã lưu.

1. Trên Windows 10/11 64-bit, mở `KHOI-DONG.cmd`.
2. Nếu máy chưa có XAMPP, chương trình tự tải PHP và MySQL từ nhà phát hành, kiểm tra SHA256, giải nén, tạo CSDL, nạp dữ liệu ban đầu và mở web. Lần đầu cần Internet và khoảng 2 GB trống; các lần sau dùng môi trường đã lưu.
3. Mở `DUNG-WEB.cmd` để dừng web và MySQL riêng của dự án. MySQL/XAMPP dùng chung với dự án khác không bị dừng.

### Mang sang máy trường, chạy không cần Internet

1. Trên máy nhà có Internet, nhấp đúp `CHUAN-BI-MAY-TRUONG.cmd`.
2. Chờ thông báo `DA TAO`. File `NguoiVanChuyen-may-truong-<thời điểm>.zip` nằm cạnh thư mục dự án. File này chứa mã nguồn, PHP, MySQL, DLL VC++ và chương trình tạo dữ liệu ban đầu; nếu máy nhà có `scripts/data.json` và ảnh trong `storage`, chúng cũng được đưa vào bản mang đi.
3. Chép ZIP vào USB. Trên máy trường, **giải nén toàn bộ ZIP** vào thư mục có quyền ghi; mở thư mục `PHP`, nhấp đúp `KHOI-DONG.cmd`. Không chạy trực tiếp trong cửa sổ xem ZIP.
4. Bộ đóng gói bật chế độ portable: dùng MySQL riêng, tự chọn cổng trống 3307–3320; web tự chọn 8080–8090 rồi mở trình duyệt. Không cần cài XAMPP, Git, Composer hay thêm PHP vào PATH.

Thư viện giao diện đã có sẵn. Nền bản đồ cần Internet; thêm, sửa, xóa và dữ liệu hồ sơ vẫn chạy cục bộ khi mất mạng.

Mật khẩu của bản dữ liệu ban đầu: `admin` / `admin123`; tài xế `taixe` / `taixe123`. Nếu đã đổi mật khẩu trên một máy, lần khởi động tiếp theo không đặt lại. Chương trình chỉ nạp dữ liệu ban đầu vào CSDL trống, không ghi đè hồ sơ đang dùng. Bộ ZIP không tự xuất các thay đổi CSDL mới nhất trên máy nhà; muốn mang các thay đổi đó cần cập nhật bản dữ liệu trước khi đóng gói.

Khi tải trực tiếp từ GitHub, chương trình tự tạo 40 hồ sơ giả lập và ảnh minh họa trong lần chạy đầu; mã người vận chuyển vẫn cấp tự động theo thứ tự. Không đưa ảnh hồ sơ, bản sao CSDL đang dùng, mật khẩu MySQL hay gói môi trường dung lượng lớn vào repository. Các gói môi trường được tải bằng `scripts/runtime-packages.json` và kiểm tra SHA256. Có thể đổi mật khẩu tài khoản sau khi đăng nhập.

### Môi trường được lưu ở đâu?

- Gói tải về và DLL mang đi: `.runtime/packages/` trong dự án.
- PHP/MySQL đã giải nén: `%LOCALAPPDATA%\NguoiVanChuyen\tools`.
- CSDL, cấu hình và log riêng từng bản sao: `%LOCALAPPDATA%\NguoiVanChuyen\instances\<mã đường dẫn dự án>`.
- `.runtime/portable-location.txt` ghi đường dẫn dữ liệu thực tế. Dừng web không xóa CSDL. Giữ nguyên vị trí thư mục dự án để các lần sau dùng lại cùng CSDL.

Nếu chỉ tải mã nguồn và máy còn thiếu VC++, bộ khởi động tải bộ cài Microsoft có chữ ký hợp lệ; Windows có thể yêu cầu quyền Admin. Bản ZIP chuẩn bị ở máy nhà có kèm DLL để hạn chế phụ thuộc này. Nếu máy trường chặn chạy PowerShell hoặc file `.exe`, cần giảng viên/nhân viên phòng máy cho phép chạy ứng dụng; script không vượt qua hạn chế của máy.

Có thể ép dùng môi trường riêng bằng `KHOI-DONG.cmd -Portable`. Tham số `-NoBrowser` khởi động mà không tự mở trình duyệt.

Thông tin kết nối nằm trong config.php. Tài khoản được lưu cục bộ trong .runtime/login.txt và .runtime/driver-login.txt. Không chia sẻ thư mục .runtime.

Với Apache, đặt dự án trong htdocs, bật mod_rewrite và AllowOverride để áp dụng .htaccess. Với PHP development server, bộ khởi động sử dụng router.php.

## Cấu trúc

```text
PHP/
├── admin.php             Trang quản trị
├── driver.php            Hồ sơ người vận chuyển
├── login.php             Đăng nhập và đăng ký
├── logout.php            Đăng xuất
├── index.php             Chọn trang theo phiên đăng nhập
├── api.php               Xử lý yêu cầu AJAX
├── media.php             Đọc ảnh có kiểm tra quyền
├── config.php            Cấu hình MySQL
├── database.sql          Cấu trúc cơ sở dữ liệu
├── includes/
│   ├── bootstrap.php     Phiên, PDO và phân quyền
│   ├── fields.php        Kiểm tra dữ liệu và ảnh
│   ├── driver-model.php  Nghiệp vụ hồ sơ và mã tự động
│   └── head.php          Meta và CSS dùng chung
├── assets/
│   ├── css/style.css     Giao diện
│   ├── js/               Xử lý giao diện và AJAX
│   ├── images/           Hình ảnh dùng chung
│   └── vendor/           Bootstrap và Leaflet
├── storage/              Ảnh hồ sơ tải lên
├── scripts/
│   ├── start.ps1         Khởi động máy chủ
│   ├── stop.ps1          Dừng máy chủ
│   ├── runtime.ps1       Tải và chuẩn bị PHP/MySQL portable
│   ├── runtime-packages.json Phiên bản và SHA256 gói môi trường
│   ├── runtime-db.php    Khởi tạo mật khẩu MySQL riêng
│   ├── bundle.ps1        Đóng gói bản mang đi chạy offline
│   ├── install.php       Khởi tạo ứng dụng
│   ├── migrate.php       Cập nhật cấu trúc CSDL
│   └── seed-data.php     Dữ liệu ban đầu trên máy mới
├── health.php            Kiểm tra đúng máy chủ của dự án
├── router.php            Định tuyến và bảo vệ file nội bộ
├── KHOI-DONG.cmd          Khởi động
├── CHAY-MAY-TRUONG.cmd    Chạy bằng PHP/MySQL riêng trên máy trường
├── CHUAN-BI-MAY-TRUONG.cmd Đóng gói mang đi
└── DUNG-WEB.cmd           Dừng web
```

## Chức năng

Quản trị viên quản lý danh sách, thêm, sửa, xóa mềm, khôi phục, xét duyệt hồ sơ và quản lý khu vực. Người vận chuyển đăng ký, hoàn thiện thông tin, tải giấy tờ và gửi xét duyệt.

Mã người vận chuyển do máy chủ cấp tự động; không sửa mã đã cấp. Số điện thoại không được trùng. Khi xóa, hồ sơ chuyển vào thùng rác và tài khoản không được truy cập; dữ liệu liên quan vẫn được giữ để khôi phục.

Mỗi người vận chuyển có một khu vực hoạt động. Bản đồ dùng chung một dấu ghim tại tâm mỗi khu vực, không phải vị trí GPS của từng người. Nền bản đồ cần Internet; các chức năng quản lý dùng dữ liệu cục bộ.

Dữ liệu khởi tạo phục vụ chạy thử trên máy mới. Ảnh minh họa tài liệu không phải giấy tờ đã được xác minh.

## Luồng xử lý

Form → JavaScript lấy FormData → fetch gọi api.php → PHP kiểm tra và truy vấn MySQL → JSON → JavaScript cập nhật bảng.

- Form thêm/sửa: assets/js/app.js, hàm driverEditor.
- Gửi AJAX: assets/js/app.js, hàm api và sự kiện submit của editorForm.
- Thêm/sửa: api.php, nhánh driver-save.
- Xóa/khôi phục: api.php, nhánh driver-delete và driver-restore.
- Cấp mã: includes/driver-model.php, hàm nextDriverCode.
- Truy vấn PDO: includes/bootstrap.php, hàm query.
