# 🚍 Nhà Xe Kiến Trúc (`nhaxekientruc`) - Hệ Thống Đặt Vé Xe Khách Trực Tuyến, Trợ Lý AI & Quản Lý Vận Tải

<p align="center">
  <img src="https://img.shields.io/badge/Laravel-12.x-FF2D20?style=for-the-badge&logo=laravel&logoColor=white" alt="Laravel 12" />
  <img src="https://img.shields.io/badge/Vue.js-3.x-4FC08D?style=for-the-badge&logo=vuedotjs&logoColor=white" alt="Vue 3" />
  <img src="https://img.shields.io/badge/Inertia.js-SPA-9553E9?style=for-the-badge&logo=inertia&logoColor=white" alt="Inertia.js" />
  <img src="https://img.shields.io/badge/Tailwind_CSS-4.x-38B2AC?style=for-the-badge&logo=tailwind-css&logoColor=white" alt="Tailwind CSS 4" />
  <img src="https://img.shields.io/badge/Gemini_AI-Function_Calling-2563EB?style=for-the-badge&logo=google-gemini&logoColor=white" alt="Gemini AI" />
  <img src="https://img.shields.io/badge/VietQR_%26_SePay-Auto_Payment-059669?style=for-the-badge" alt="VietQR SePay" />
</p>

---

## 📖 1. Giới thiệu tổng quan

**Nhà Xe Kiến Trúc (`nhaxekientruc`)** là nền tảng số hóa đặt vé và điều hành vận tải hành khách liên tỉnh xuất bến từ trung tâm **Đà Nẵng** kết nối các tỉnh miền Trung & Tây Nguyên (**Thừa Thiên - Huế, Quảng Trị, Quảng Bình, Quy Nhơn, Buôn Ma Thuột** cùng dữ liệu mạng lưới mở rộng). Hệ thống kết nối đồng bộ giữa **Hành khách**, **Ban Quản Trị**, **Tài xế**, **Lơ xe / Tiếp viên** và **Nhân viên soát vé**.

### Tính năng nổi bật

* **🤖 Trợ lý AI Đa kênh (Chat + Voice Call):**
  * Tích hợp **Google Gemini API (Function Calling + Slot-filling)** kết hợp bộ xử lý dự phòng theo ngữ cảnh (`AiAssistantController`), ghi nhớ tuyến đường, ngày/giờ, số hành khách và nhu cầu đặc biệt (say xe, người cao tuổi, em bé, riêng tư rèm che, ghép cặp, ngồi tách).
  * Tự động tư vấn vị trí giường 2 tầng có giải thích công thái học/y tế, mở sơ đồ giường trực tiếp trong khung chat, áp dụng mã giảm giá và **khóa chỗ sinh mã VietQR giữ chỗ 5 phút**.
  * Hỗ trợ **gọi thoại AI trực tiếp trên trình duyệt** (Web Speech API STT/TTS tiếng Việt) kèm cơ chế lọc tiếng dội (**Acoustic Echo Cancellation**) và chuyển tiếp **Live Chat 2 chiều sang Admin (`/admin/chats`)** theo thời gian thực.
* **🎟️ Đặt vé & Thanh toán VietQR / SePay tự động:**
  * Chọn giường nằm 2 tầng trực quan, chọn điểm đón/trả theo từng trạm dừng (`RouteStop`), linh hoạt thanh toán **100%** hoặc **đặt cọc 30%** (70% còn lại thanh toán cho lơ xe/tài xế khi lên xe bằng tiền mặt hoặc quét VietQR tại chỗ).
  * Tự động đối soát giao dịch ngân hàng qua **SePay Webhook / Polling**, tự giải phóng giữ chỗ `UNPAID` sau **5 phút**, cấp thẻ lên xe QR điện tử, gửi email xác nhận và lưu trữ hóa đơn PDF vào thư mục `PDF/`.
* **🎓 Đặc quyền Sinh viên (`.edu.vn`) & Gói Hội Viên:**
  * Hỗ trợ các gói hội viên (`ECO` -20%, `PRO` -30%, `ULTRA` -40%), ưu đãi sinh viên (`SINHVIEN0DONG` vé 0đ 1 ghế chuyến đầu, `SINHVIEN30` -30%, `SINHVIEN10` -10%, `CHAOBAOMOI`, `TETSUMVAY`) và tích điểm thưởng thành viên (`reward_points`).
* **🔄 Hủy vé & Hoàn tiền theo bậc thang (`RefundPolicyService`):**
  * Tính toán minh bạch trên số tiền thực đóng (`paid_amount`): ân hạn trong **2 giờ đầu** hoặc trước giờ chạy **> 24h** hoàn **100%**; trước **12–24h** hoàn **50%**; **< 12h** không hoàn tự động; chặn hủy/hoàn sau khi vé đã check-in lên xe. Tự động tạo VietQR hoàn tiền cho Admin duyệt và gửi biên nhận qua email.
* **🗺️ Theo dõi GPS thời gian thực & Điều hành đội xe:**
  * Bản đồ **Leaflet + OSRM** theo dõi vị trí xe trực tuyến (`/trips/{id}/live-tracking`, `/admin/tracking`), báo cáo SOS khẩn cấp, quản lý bảo dưỡng/nhiên liệu/chi phí cố định, bán vé tại quầy **POS** (`/admin/pos`) và đối soát tiền mặt vs VietQR từng ca chạy.
* **📷 Soát vé QR Camera & Đón khách dọc đường:**
  * Quét QR check-in siêu tốc bằng camera (`html5-qrcode`) tại `/scanner`, `/conductor`, `/driver`; hỗ trợ bán vé dọc đường, đổi ghế, đánh dấu vắng mặt (`NO_SHOW`), thu tiền phần còn lại qua VietQR và tổng kết ca.

---

## 🖥️ 2. Các phân hệ chức năng chính

| Phân hệ | Đường dẫn (Route) | Chức năng chính |
| :--- | :--- | :--- |
| **🌐 Cổng Hành Khách** | `/`, `/schedules`, `/trips`, `/trips/{id}` | Tìm chuyến theo tuyến/ngày, xem lịch trình, chọn giường 2 tầng & điểm đón/trả, áp voucher/điểm thưởng, đặt cọc 30% hoặc thanh toán 100%. |
| **💳 Thanh Toán & Vé Của Tôi** | `/booking/{code}/payment`, `/booking/{code}/detail`, `/my-bookings`, `/trips/{id}/live-tracking` | Quét VietQR/MoMo tự động, đếm ngược giữ chỗ 5 phút, xem mã QR lên xe, gửi yêu cầu hoàn tiền, theo dõi GPS và gửi đánh giá tài xế. |
| **🔐 Tài khoản & Xác thực OTP** | `/login`, `/register` | Đăng nhập mật khẩu/OTP Email hoặc SĐT, đăng ký xác thực OTP (Google Apps Script Webhook / Brevo / Resend / SMTP & eSMS VoiceOTP), quên mật khẩu OTP, cập nhật hồ sơ & gói hội viên. |
| **👑 Quản Trị (Admin Portal)** | `/admin`, `/admin/pos`, `/admin/trips`, `/admin/routes`, `/admin/buses`, `/admin/drivers`, `/admin/customers`, `/admin/finance`, `/admin/refunds`, `/admin/invoices`, `/admin/chats`, `/admin/pricing`, `/admin/tracking`, `/admin/fleet-inventory`, `/admin/roles`, `/admin/logs` | Thống kê KPI, bán vé quầy POS, điều phối chuyến & gán tài xế, quản lý đội xe/giá động/voucher/chính sách hoàn tiền, đối soát tài chính tiền mặt & VietQR, duyệt hoàn vé, kho hóa đơn PDF, nhắn tin trực tiếp với khách và Audit Logs. |
| **🧑‍✈️ Cổng Bác Tài** | `/driver`, `/driver/history` | Nhận/từ chối chuyến, kiểm tra xe trước giờ chạy, cập nhật GPS & trạng thái trạm dừng, đổi ca lái 4 tiếng, báo cáo chi phí/sự cố/SOS, hỗ trợ soát QR & thu tiền. |
| **📋 Cổng Tiếp Viên & Lơ Xe** | `/conductor`, `/staff`, `/staff/manifest` | Danh sách đón/trả tại bến & dọc đường, quét QR check-in, bán vé dọc đường (tiền mặt/VietQR), thu 70% còn lại qua VietQR, đổi ghế, xử lý vắng mặt & chốt ca. |
| **📷 Soát Vé QR Camera** | `/scanner` | Giao diện quét camera / nhập mã kiểm tra vé và check-in nhanh tại cửa bến. |
| **🤖 Trợ Lý AI & API** | Nút nổi toàn trang, `/api/ai/*`, `/api/*` | Chat & Voice AI đặt vé, tra cứu/hủy vé hoàn tiền, đồng bộ chat trực tiếp với Admin (`support-thread`), và REST API tuyến/chuyến/đặt vé/kiểm tra vé. |

---

## 🛠️ 3. Công nghệ sử dụng (Tech Stack)

* **Backend:** PHP `^8.2`, Laravel `^12.0`, Inertia Laravel `^3.3`, `chillerlan/php-qrcode`.
* **Frontend:** Vue `^3.5` (Composition API & `<script setup>`), `@inertiajs/vue3`, Tailwind CSS `^4.3`, Vite `^7.0`, `lucide-vue-next`, `leaflet`, `html5-qrcode`, `qrcode.vue`.
* **Cơ sở dữ liệu:** MySQL / **TiDB Cloud** (SSL) và **SQLite** (đồng bộ đầy đủ dữ liệu mẫu tại `database/nhaxekientruc.sql` và `database/database.sqlite`).
* **AI & Tích hợp ngoài:** Google Gemini API (`v1beta`), Web Speech API, VietQR (`img.vietqr.io`) + SePay, eSMS (SMS & VoiceOTP), Google Apps Script Mail Relay (`google_apps_script_relay.js`), OSRM Routing.
* **Triển khai Cloud:** Docker (`Dockerfile` PHP 8.2 + Node 20 multi-stage build, chạy cổng `10000` cho Render).

---

## 🚀 4. Hướng dẫn cài đặt & Khởi chạy

### Yêu cầu hệ thống
* PHP `>= 8.2` (cài đặt extension `pdo_mysql`, `pdo_sqlite`, `mbstring`, `bcmath`)
* Composer
* Node.js `>= 20.x` & NPM

### Các bước cài đặt nhanh (Local)

1. **Clone repository:**
   ```bash
   git clone https://github.com/votronghieu25042004/nhaxekientruc.git
   cd nhaxekientruc
   ```

2. **Cài đặt thư viện PHP & JavaScript:**
   ```bash
   composer install
   npm install
   ```

3. **Cấu hình môi trường (`.env`):**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
   Cấu hình thông tin trong `.env` tùy môi trường sử dụng:
   * **Database:** MySQL/TiDB (`DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`) hoặc SQLite (`DB_CONNECTION=sqlite`).
   * **AI Gemini:** `GEMINI_API_KEY` (có thể thêm `GEMINI_API_KEY_BACKUP` / `GEMINI_API_KEYS`).
   * **Thanh toán & Thông báo:** `VIETQR_*`, `SEPAY_API_TOKEN`, `EMAIL_WEBHOOK_URL` (hoặc SMTP/Brevo/Resend), `ESMS_*`.

4. **Khởi tạo Cơ sở dữ liệu:**
   * **Cách 1 (Khuyên dùng - SQLite có sẵn hoặc Migration + Seeder):**
     ```bash
     php artisan migrate --seed
     ```
     *(Hoặc dùng trực tiếp file `database/database.sqlite` đã đồng bộ sẵn toàn bộ dữ liệu).*
   * **Cách 2 (Import MySQL / XAMPP):**
     Import file `database/nhaxekientruc.sql` vào phpMyAdmin hoặc chạy:
     ```bash
     php database/import_to_mysql.php
     ```

5. **Biên dịch giao diện Frontend:**
   ```bash
   npm run build
   ```
   *(Hoặc chạy song song lúc phát triển: `composer run dev`)*.

6. **Khởi chạy máy chủ:**
   ```bash
   php artisan serve --port=8080
   ```
   Truy cập hệ thống tại **`http://127.0.0.1:8080`**.

---

## ⏰ 5. Tác vụ nền & Email Webhook (Tùy chọn)

* **Nhắc giờ khởi hành trước 45 phút:**
  ```bash
  php artisan bus:send-reminders
  ```
  (Đã đăng ký chạy mỗi 5 phút trong `routes/console.php`, kích hoạt bằng `php artisan schedule:work`).
* **Gửi Email qua Google Apps Script (khi deploy Render Cloud):**
  Triển khai mã nguồn trong `google_apps_script_relay.js` thành Web App và gán URL vào biến môi trường `EMAIL_WEBHOOK_URL`.

---

## 📄 Bản quyền
Dự án thuộc quyền phát triển và quản lý của **Võ Trọng Hiếu & Nhà Xe Kiến Trúc (`nhaxekientruc`)**.
