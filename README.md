# Nhà Xe Kiến Trúc (`nhaxekientruc`)

**Hệ thống Đặt vé Xe khách Trực tuyến, Trợ lý AI Đa kênh và Quản lý Điều hành Vận tải**

<p align="left">
  <img src="https://img.shields.io/badge/Laravel-12.x-FF2D20?style=flat-square&logo=laravel&logoColor=white" alt="Laravel 12" />
  <img src="https://img.shields.io/badge/Vue.js-3.x-4FC08D?style=flat-square&logo=vuedotjs&logoColor=white" alt="Vue 3" />
  <img src="https://img.shields.io/badge/Inertia.js-SPA-9553E9?style=flat-square&logo=inertia&logoColor=white" alt="Inertia.js" />
  <img src="https://img.shields.io/badge/Tailwind_CSS-4.x-06B6D4?style=flat-square&logo=tailwindcss&logoColor=white" alt="Tailwind CSS 4" />
  <img src="https://img.shields.io/badge/Gemini_AI-Function_Calling-1A73E8?style=flat-square&logo=googlegemini&logoColor=white" alt="Gemini AI" />
  <img src="https://img.shields.io/badge/Payment-VietQR_%26_SePay-059669?style=flat-square" alt="VietQR SePay" />
  <img src="https://img.shields.io/badge/PHPUnit-27%2F27_Passing-16A34A?style=flat-square" alt="PHPUnit 27/27 Passing" />
</p>

---

## 1. Thông tin Đồ án

| Hạng mục | Nội dung |
| :--- | :--- |
| **Tên hệ thống** | Nhà Xe Kiến Trúc (`nhaxekientruc`) |
| **Đề tài** | Xây dựng hệ thống đặt vé xe khách trực tuyến tích hợp Trợ lý AI và quản lý điều hành vận tải |
| **Sinh viên thực hiện** | Võ Trọng Hiếu — MSSV: `2251220108` |
| **Đơn vị** | Khoa Công nghệ Thông tin — Trường Đại học Kiến trúc Đà Nẵng |
| **Phiên bản hiện tại** | `v3.0.0` (đồng bộ giữa nhánh `main` và `develop`) |

---

## 2. Giới thiệu tổng quan & Tính năng cốt lõi

**Nhà Xe Kiến Trúc** là nền tảng web số hóa toàn diện quy trình đặt vé trực tuyến, tư vấn hành khách bằng AI và điều hành vận tải liên tỉnh xuất bến từ trung tâm **Đà Nẵng** kết nối các tỉnh miền Trung và Tây Nguyên (**Thừa Thiên - Huế, Quảng Trị, Quảng Bình, Quy Nhơn, Buôn Ma Thuột** cùng mạng lưới tuyến mở rộng). Hệ thống vận hành thống nhất cho **5 vai trò**: Hành khách, Quản trị viên (Admin), Tài xế, Lơ xe / Tiếp viên và Nhân viên soát vé.

### Các tính năng chính

* **Đặt vé giường nằm 2 tầng & Thanh toán VietQR / SePay tự động:**
  * Chọn vị trí giường trực quan theo sơ đồ 2 tầng, chọn điểm đón/trả theo từng trạm dừng (`RouteStop`), áp dụng mã giảm giá/gói hội viên/điểm thưởng.
  * Hỗ trợ thanh toán **100%** hoặc **đặt cọc 30%** (70% còn lại thanh toán trực tuyến qua VietQR trước khi lên xe hoặc thanh toán tiền mặt/VietQR trực tiếp cho lơ xe).
  * Khóa ghế giữ chỗ **5 phút** chống đặt trùng bằng giao dịch cơ sở dữ liệu (`lockForUpdate()`), đối soát giao dịch tự động qua **SePay Webhook / Polling**, tự động cấp mã QR lên xe, gửi email xác nhận và lưu hóa đơn PDF trong thư mục `PDF/`.
* **Trợ lý AI Đa kênh (Chat + Voice Call):**
  * Tích hợp **Google Gemini API (Function Calling + Slot-filling)** kết hợp bộ xử lý dự phòng theo ngữ cảnh (`AiAssistantController`), ghi nhớ tuyến đường, ngày/giờ, số lượng khách và nhu cầu đặc biệt (say xe, người lớn tuổi, trẻ em, riêng tư rèm che, đi theo cặp).
  * Tư vấn vị trí giường 2 tầng kèm giải thích công thái học, mở sơ đồ giường trực tiếp trong khung chat, áp dụng ưu đãi và sinh mã VietQR giữ chỗ 5 phút.
  * Hỗ trợ gọi thoại trực tiếp trên trình duyệt (Web Speech API STT/TTS tiếng Việt) kèm cơ chế lọc tiếng dội (**Acoustic Echo Cancellation**) và chuyển tiếp **Live Chat 2 chiều** sang trang Quản trị (`/admin/chats`) theo thời gian thực.
* **Phân quyền RBAC 5 vai trò & Bảo mật nghiệp vụ:**
  * Kiểm soát truy cập chặt chẽ theo vai trò tại tầng middleware (`RoleMiddleware`) và phân tách quyền sở hữu đơn vé (`Booking::userCanAccess()`), ngăn chặn truy cập chéo hoặc thao tác trái phép giữa khách vãng lai, hành khách và nội bộ vận hành.
* **Chính sách Hủy vé & Hoàn tiền theo bậc thang (`RefundPolicyService`):**
  * Tính hoàn tiền minh bạch dựa trên số tiền thực đóng (`paid_amount`): ân hạn trong **2 giờ đầu** hoặc trước giờ chạy **> 24 giờ** hoàn **100%**; từ **12–24 giờ** hoàn **50%**; **< 12 giờ** không hoàn tự động; chặn hủy vé sau khi đã check-in. Tự động sinh mã VietQR hoàn tiền cho Admin duyệt và gửi biên nhận email.
* **Đặc quyền Sinh viên (`.edu.vn`) & Gói Hội Viên:**
  * Hỗ trợ các gói hội viên (`ECO` -20%, `PRO` -30%, `ULTRA` -40%), ưu đãi sinh viên (`SINHVIEN0DONG`, `SINHVIEN30`, `SINHVIEN10`, `CHAOBAOMOI`, `TETSUMVAY`) và tích lũy điểm thưởng (`reward_points`).
* **Điều hành GPS thời gian thực & Soát vé QR Camera:**
  * Bản đồ **Leaflet + OSRM** giám sát hành trình trực tuyến (`/trips/{id}/live-tracking`, `/admin/tracking`), cảnh báo SOS khẩn cấp, quản lý bảo dưỡng/nhiên liệu/chi phí vận hành, bán vé quầy **POS** (`/admin/pos`) và đối soát doanh thu tiền mặt vs VietQR.
  * Quét QR check-in bằng camera (`html5-qrcode`) tại `/scanner`, `/conductor`, `/driver`; hỗ trợ bán vé dọc đường, đổi ghế, xử lý vắng mặt (`NO_SHOW`), thu 70% còn lại và chốt ca.

---

## 3. Các phân hệ chức năng

| Phân hệ | Đường dẫn (Route) | Chức năng chính |
| :--- | :--- | :--- |
| **Cổng Hành khách** | `/`, `/schedules`, `/trips`, `/trips/{id}` | Tìm chuyến theo tuyến/ngày, tra cứu lịch trình, chọn giường 2 tầng và trạm đón/trả, áp voucher/gói hội viên, đặt cọc 30% hoặc thanh toán 100%. |
| **Thanh toán & Quản lý vé** | `/booking/{code}/payment`, `/booking/{code}/detail`, `/my-bookings`, `/trips/{id}/live-tracking` | Quét VietQR/MoMo tự động, đếm ngược giữ chỗ 5 phút, thanh toán nốt 70%, xem thẻ lên xe QR, yêu cầu hoàn tiền, theo dõi GPS và đánh giá tài xế. |
| **Tài khoản & Xác thực OTP** | `/login`, `/register` | Đăng nhập mật khẩu/OTP qua Email hoặc SĐT, đăng ký xác thực OTP (Google Apps Script / Brevo / Resend / SMTP & eSMS VoiceOTP), khôi phục mật khẩu, hồ sơ cá nhân. |
| **Quản trị (Admin Portal)** | `/admin`, `/admin/pos`, `/admin/trips`, `/admin/routes`, `/admin/buses`, `/admin/drivers`, `/admin/customers`, `/admin/finance`, `/admin/refunds`, `/admin/invoices`, `/admin/chats`, `/admin/pricing`, `/admin/tracking`, `/admin/fleet-inventory`, `/admin/roles`, `/admin/logs` | Thống kê KPI, bán vé quầy POS, điều phối chuyến và tài xế, quản lý đội xe/giá động/voucher/hoàn tiền, đối soát tài chính tiền mặt & VietQR, kho hóa đơn PDF, Live Chat và Audit Logs. |
| **Cổng Tài xế (Driver)** | `/driver`, `/driver/history` | Nhận/từ chối chuyến, kiểm tra an toàn xe trước giờ chạy, cập nhật GPS và trạng thái trạm dừng, đổi ca lái 4 giờ, báo cáo chi phí/sự cố/SOS, hỗ trợ soát QR. |
| **Cổng Lơ xe / Tiếp viên** | `/conductor`, `/staff`, `/staff/manifest` | Danh sách đón/trả tại bến và dọc đường, quét QR check-in, bán vé dọc đường (tiền mặt/VietQR), thu 70% còn lại qua VietQR, đổi ghế, đánh dấu vắng mặt và chốt ca. |
| **Soát vé QR Camera** | `/scanner` | Giao diện quét camera / nhập mã kiểm tra hợp lệ và check-in nhanh tại cửa bến. |
| **Trợ lý AI & REST API** | `/api/ai/*`, `/api/*` | Chat & Voice AI đặt vé/tra cứu/hủy vé, đồng bộ luồng hỗ trợ trực tiếp với Admin (`support-thread`) và REST API nghiệp vụ tuyến/chuyến/đơn vé. |

---

## 4. Công nghệ sử dụng (Tech Stack)

| Lớp hệ thống | Công nghệ & Thư viện |
| :--- | :--- |
| **Backend** | PHP `>= 8.2`, Laravel `12.x`, Inertia Laravel `3.x`, `chillerlan/php-qrcode` |
| **Frontend** | Vue `3.5` (Composition API & `<script setup>`), `@inertiajs/vue3`, Tailwind CSS `4.x`, Vite `7.x`, `lucide-vue-next`, `leaflet`, `html5-qrcode`, `qrcode.vue` |
| **Cơ sở dữ liệu** | MySQL / TiDB Cloud (SSL) và SQLite (`database/nhaxekientruc.sql`, `database/database.sqlite`) |
| **AI & Dịch vụ tích hợp** | Google Gemini API (`v1beta`), Web Speech API, VietQR (`img.vietqr.io`), SePay Webhook, eSMS (SMS & VoiceOTP), Google Apps Script Mail Relay, OSRM Routing |
| **Kiểm thử & Triển khai** | PHPUnit `11.x`, Docker multi-stage build (PHP 8.2 + Node 20, cổng `10000` cho Render Cloud) |

---

## 5. Quản lý Mã nguồn & Tiến độ Phát triển (Git Workflow)

Dự án áp dụng mô hình **Git Flow tinh gọn** phù hợp với quy trình phát triển đồ án chuyên nghiệp:

* **Chiến lược nhánh (Branching):**
  * `main`: Nhánh phát hành ổn định (*production-ready*), chỉ tiếp nhận mã nguồn đã hoàn thiện và vượt qua kiểm thử.
  * `develop`: Nhánh tích hợp phát triển chính; mọi tính năng mới và bản sửa lỗi được commit tuần tự, rà soát và kiểm thử trước khi hợp nhất (`fast-forward merge`) sang `main`.
* **Quy ước Commit:** Các commit được chia nhỏ theo từng chức năng/bản vá với thông điệp mô tả rõ ngữ cảnh (hơn **170 commit** xuyên suốt tiến độ thực hiện đồ án).
* **Các mốc phát hành (Release Tags):**

| Phiên bản | Giai đoạn & Nội dung hoàn thiện chính |
| :--- | :--- |
| **`v1.0.0`** | Xây dựng nền tảng web đặt vé 4 vai trò, xác thực OTP, thanh toán VietQR cọc 30% và tối ưu giao diện đa thiết bị. |
| **`v2.0.0`** | Tích hợp Trợ lý AI Gemini (Function Calling + Voice Call), đối soát tự động SePay, chính sách hoàn tiền bậc thang và Live Chat Admin. |
| **`v3.0.0`** | Bản hoàn thiện đồ án: siết chặt RBAC 5 vai trò, đồng bộ chính xác số tiền VietQR/tài chính, chuẩn hóa múi giờ `Asia/Ho_Chi_Minh`, chuẩn hóa thương hiệu và đạt `27/27` kiểm thử PHPUnit. |

---

## 6. Kiểm thử Tự động (Automated Testing)

Hệ thống được xác minh bằng bộ kiểm thử tích hợp PHPUnit bao phủ bảo mật phân quyền, tính toán tài chính VietQR và các quy trình nghiệp vụ cốt lõi:

| Bộ kiểm thử (Test Suite) | Trọng tâm kiểm tra | Trạng thái |
| :--- | :--- | :--- |
| `tests/Feature/AccessControlSecurityTest.php` | Phân quyền RBAC 5 vai trò, bảo vệ route quản trị/vận hành, quyền sở hữu đơn vé, khóa cửa hậu đăng nhập nhanh | Pass |
| `tests/Feature/BookingQrAmountConsistencyTest.php` | Đồng bộ số tiền thực thanh toán, mã VietQR cọc 30% / trả 100% / thu nốt 70%, chặn cộng dồn giảm giá sai | Pass |
| `tests/Feature/AuditFixesRegressionTest.php` | Kiểm thử hồi quy vận hành Admin/Tài xế/Lơ xe, gói hội viên `ECO`, múi giờ `Asia/Ho_Chi_Minh` và đối soát | Pass |
| `tests/Feature/GraduationThesisVerificationTest.php` | Xác minh end-to-end luồng đặt vé, hoàn tiền bậc thang và tính toàn vẹn dữ liệu đồ án | Pass |

**Tổng kết:** `27/27` test case đạt (`185 assertions`, `0` lỗi).

Chạy toàn bộ bộ kiểm thử cục bộ:
```bash
php artisan test
```

---

## 7. Cấu trúc Thư mục chính

```text
nhaxekientruc/
├── app/
│   ├── Console/Commands/       # Tác vụ nền (nhắc lịch khởi hành, tự giải phóng giữ chỗ)
│   ├── Http/
│   │   ├── Controllers/        # Controller theo từng phân hệ (Admin, Driver, Conductor, AI, API...)
│   │   └── Middleware/         # RoleMiddleware kiểm soát phân quyền RBAC 5 vai trò
│   ├── Models/                 # Eloquent Models (User, Trip, Booking, Bus, Route, RouteStop...)
│   └── Services/               # RefundPolicyService, TripScheduleService, OtpService...
├── config/                     # Cấu hình hệ thống & tri thức nghiệp vụ AI (bus_knowledge.php)
├── database/                   # Migrations, Seeders, bản sao lưu SQL & SQLite
├── resources/js/               # Giao diện Vue 3 + Inertia.js (Pages & Components)
├── routes/                     # Định tuyến web.php, api.php, console.php
├── tests/Feature/              # Bộ kiểm thử tự động PHPUnit (27 test cases)
├── Dockerfile                  # Cấu hình đóng gói triển khai Cloud
└── google_apps_script_relay.js # Script trung chuyển email OTP/xác nhận vé
```

---

## 8. Hướng dẫn Cài đặt & Khởi chạy (Local)

### Yêu cầu môi trường
* PHP `>= 8.2` (bật các extension: `pdo_mysql`, `pdo_sqlite`, `mbstring`, `bcmath`, `openssl`)
* Composer `>= 2.x`
* Node.js `>= 20.x` và NPM

### Các bước cài đặt

1. **Clone mã nguồn:**
   ```bash
   git clone https://github.com/votronghieu25042004/nhaxekientruc.git
   cd nhaxekientruc
   ```

2. **Cài đặt phụ thuộc Backend & Frontend:**
   ```bash
   composer install
   npm install
   ```

3. **Khởi tạo tệp cấu hình `.env`:**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
   Cập nhật các biến môi trường cần thiết trong `.env`:
   * **Cơ sở dữ liệu:** MySQL/TiDB Cloud (`DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`) hoặc SQLite (`DB_CONNECTION=sqlite`).
   * **Trợ lý AI Gemini:** `GEMINI_API_KEY` (tùy chọn thêm `GEMINI_API_KEY_BACKUP` / `GEMINI_API_KEYS`).
   * **Thanh toán & Thông báo:** `VIETQR_*`, `SEPAY_API_TOKEN`, `EMAIL_WEBHOOK_URL` (hoặc SMTP/Brevo/Resend), `ESMS_*`.

4. **Khởi tạo Cơ sở dữ liệu & Dữ liệu mẫu:**
   * **Cách 1 (Migration & Seeder):**
     ```bash
     php artisan migrate --seed
     ```
     *(Hoặc sử dụng trực tiếp cơ sở dữ liệu SQLite đã đồng bộ sẵn tại `database/database.sqlite`).*
   * **Cách 2 (Import MySQL / XAMPP):**
     Import tệp `database/nhaxekientruc.sql` qua phpMyAdmin hoặc chạy:
     ```bash
     php database/import_to_mysql.php
     ```

5. **Biên dịch tài nguyên Frontend:**
   ```bash
   npm run build
   ```
   *(Trong chế độ phát triển song song, chạy `composer run dev`).*

6. **Khởi chạy máy chủ:**
   ```bash
   php artisan serve --port=8080
   ```
   Truy cập ứng dụng tại `http://127.0.0.1:8080`.

---

## 9. Tác vụ nền & Triển khai Cloud

* **Nhắc giờ khởi hành trước 45 phút:**
  ```bash
  php artisan bus:send-reminders
  ```
  Tác vụ đã được lập lịch chạy định kỳ mỗi 5 phút trong `routes/console.php` (kích hoạt bằng `php artisan schedule:work`).
* **Trung chuyển Email qua Google Apps Script (triển khai Render Cloud):**
  Triển khai mã nguồn tại `google_apps_script_relay.js` thành Web App và khai báo URL vào biến môi trường `EMAIL_WEBHOOK_URL`.

---

## Bản quyền

Dự án được phát triển và quản lý bởi **Võ Trọng Hiếu** — Khoa Công nghệ Thông tin, Trường Đại học Kiến trúc Đà Nẵng.
