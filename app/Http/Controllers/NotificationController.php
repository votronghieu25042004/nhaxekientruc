<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\Booking;
use App\Models\Driver;
use App\Models\Trip;
use Carbon\Carbon;

class NotificationController extends Controller
{
    /**
     * Lấy danh sách thông báo theo phân quyền người dùng (Khách hàng, Admin, Lơ xe, Tài xế)
     */
    public function getNotifications(Request $request)
    {
        $user = Auth::user();
        $userRole = $user ? strtolower(trim((string) ($user->role ?? 'customer'))) : 'customer';
        $requestedPortal = strtolower(trim((string) $request->query('portal', '')));

        // Chỉ Admin mới được xem thông báo theo portal khi đang kiểm tra giao diện Tài xế / Lơ xe.
        // Tài xế, Lơ xe hoặc Khách hàng luôn khóa cứng đúng theo vai trò thực của tài khoản.
        if ($userRole === 'admin' && in_array($requestedPortal, ['driver', 'conductor', 'staff'], true)) {
            $role = $requestedPortal;
        } else {
            $role = $userRole;
        }

        $userIdKey = $user ? (string) $user->id : 'guest';
        $sessionKey = "read_notifications_{$userIdKey}_{$role}";
        $sessionReadIds = session($sessionKey, []);
        if (!is_array($sessionReadIds)) {
            $sessionReadIds = [];
        }

        $notifications = [];

        if ($role === 'admin') {
            // 1. Thông báo vận hành cho Quản trị viên
            $pendingRefunds = Booking::where('refund_status', 'PENDING')
                ->orderBy('created_at', 'desc')
                ->take(3)
                ->get();

            foreach ($pendingRefunds as $b) {
                $notifications[] = [
                    'id' => 'admin_refund_' . $b->id,
                    'type' => 'refund',
                    'icon' => '🚫',
                    'title' => '[Hoàn tiền] Yêu cầu hủy vé #' . $b->booking_code,
                    'content' => "Khách {$b->customer_name} đề nghị hoàn " . number_format($b->refund_amount ?: $b->paid_amount) . "đ. Chờ Admin duyệt!",
                    'detail' => "Khách hàng: {$b->customer_name}\nSố điện thoại: {$b->customer_phone}\nMã vé: #{$b->booking_code}\nSố tiền đề nghị hoàn: " . number_format($b->refund_amount ?: $b->paid_amount) . " VNĐ.\nLý do: " . ($b->refund_reason ?: 'Khách hàng thay đổi lịch trình') . ".\nVui lòng vào mục Hoàn Tiền & Hủy Vé để rà soát và phê duyệt.",
                    'time' => $b->created_at ? $b->created_at->diffForHumans() : 'Vừa xong',
                    'link' => '/admin/refunds',
                    'action_label' => 'Xét Duyệt Hoàn Tiền',
                    'is_read' => in_array('admin_refund_' . $b->id, $sessionReadIds, true),
                ];
            }

            $recentBookings = Booking::with('trip.route')
                ->orderBy('created_at', 'desc')
                ->take(4)
                ->get();

            foreach ($recentBookings as $b) {
                $statusText = $b->payment_status === 'PAID'
                    ? 'Đã thanh toán 100%'
                    : ($b->payment_status === 'DEPOSIT' ? 'Đã đặt cọc 30%' : 'Chờ thanh toán');
                $routeName = $b->trip?->route?->name ?? 'Tuyến liên tỉnh';
                $notifications[] = [
                    'id' => 'admin_booking_' . $b->id,
                    'type' => 'booking',
                    'icon' => '🛡️',
                    'title' => '[Điều hành] Đơn vé mới #' . $b->booking_code,
                    'content' => "{$b->customer_name} ({$b->customer_phone}) đặt {$routeName} — {$statusText}.",
                    'detail' => "Thông báo giám sát hệ thống:\n• Mã đơn: #{$b->booking_code}\n• Hành khách: {$b->customer_name} ({$b->customer_phone})\n• Tuyến: {$routeName}\n• Trạng thái: {$statusText}\n• Tổng tiền: " . number_format($b->total_amount) . " VNĐ (Đã thu: " . number_format($b->paid_amount) . " VNĐ).",
                    'time' => $b->created_at ? $b->created_at->diffForHumans() : 'Gần đây',
                    'link' => '/admin/trips',
                    'action_label' => 'Mở Quản Lý Chuyến & Vé',
                    'is_read' => in_array('admin_booking_' . $b->id, $sessionReadIds, true),
                ];
            }
        } elseif ($role === 'driver') {
            // 2. Thông báo điều phối cho Tài xế
            $todayTripsQuery = Trip::with('route')->whereDate('departure_time', '>=', Carbon::today());
            if ($userRole === 'driver' && $user) {
                $driverRecord = Driver::where('user_id', $user->id)->first()
                    ?? ($user->phone ? Driver::where('phone', $user->phone)->first() : null)
                    ?? ($user->email ? Driver::where('email', $user->email)->first() : null);
                if ($driverRecord) {
                    $assignedQuery = (clone $todayTripsQuery)->where(function ($q) use ($driverRecord) {
                        $q->where('driver_id', $driverRecord->id)
                          ->orWhere('second_driver_id', $driverRecord->id);
                    });
                    if ($assignedQuery->exists()) {
                        $todayTripsQuery = $assignedQuery;
                    }
                }
            }

            $todayTrips = $todayTripsQuery->orderBy('departure_time', 'asc')->take(2)->get();
            foreach ($todayTrips as $t) {
                $depTime = $t->departure_time ? Carbon::parse($t->departure_time)->format('H:i d/m') : '07:00';
                $notifications[] = [
                    'id' => 'driver_trip_' . $t->id,
                    'type' => 'trip',
                    'icon' => '🧑‍✈️',
                    'title' => 'Điều phối chuyến xe #' . $t->trip_code,
                    'content' => "Lộ trình {$t->route?->name}. Xuất bến lúc {$depTime}. Kiểm tra an toàn xe trước giờ chạy!",
                    'detail' => "Bác tài được phân công phụ trách chuyến xe #{$t->trip_code}.\nTuyến: {$t->route?->name}.\nGiờ xuất bến: {$depTime}.\nYêu cầu chuẩn bị:\n• Kiểm tra 8 hạng mục an toàn phương tiện (lốp, phanh, dầu, đèn).\n• Bật GPS trực tuyến và camera hành trình trước khi rời bến 15 phút.",
                    'time' => 'Lịch chạy',
                    'link' => '/driver',
                    'action_label' => 'Mở Bàn Điều Khiển Lái Xe',
                    'is_read' => in_array('driver_trip_' . $t->id, $sessionReadIds, true),
                ];
            }

            $notifications[] = [
                'id' => 'driver_safety',
                'type' => 'safety',
                'icon' => '⚠️',
                'title' => 'Quy định đổi ca lái 4 giờ & An toàn',
                'content' => 'Lưu ý an toàn: Đổi ca lái xe phụ sau 4 tiếng liên tục và nhấn SOS ngay nếu gặp sự cố.',
                'detail' => "Quy chuẩn vận hành Nhà xe Kiến Trúc:\n• Không lái xe liên tục quá 4 giờ.\n• Nghỉ tối thiểu 15 phút sau mỗi chặng dài.\n• Quan sát danh sách lưu ý hành khách say xe trên màn hình Tài xế.",
                'time' => 'Vận hành',
                'link' => '/driver',
                'action_label' => 'Xem Chuyến Của Tôi',
                'is_read' => in_array('driver_safety', $sessionReadIds, true),
            ];
        } elseif ($role === 'conductor' || $role === 'staff') {
            // 3. Thông báo tác nghiệp cho Lơ xe / Phụ xe
            $activeTripQuery = Trip::with('route')->whereIn('status', ['BOARDING', 'READY', 'IN_TRANSIT']);
            if ($userRole !== 'admin' && $user) {
                $myActiveQuery = (clone $activeTripQuery)->where(function ($q) use ($user) {
                    $q->where('conductor_id', $user->id)
                      ->orWhere('second_conductor_id', $user->id);
                });
                if ($myActiveQuery->exists()) {
                    $activeTripQuery = $myActiveQuery;
                }
            }

            $activeTrip = $activeTripQuery->orderBy('departure_time', 'asc')->first()
                ?? Trip::with('route')->whereDate('departure_time', '>=', Carbon::today())->orderBy('departure_time', 'asc')->first();

            if ($activeTrip) {
                $notifications[] = [
                    'id' => 'conductor_pax_' . $activeTrip->id,
                    'type' => 'passenger',
                    'icon' => '🎫',
                    'title' => 'Soát vé & Đón khách #' . $activeTrip->trip_code,
                    'content' => "Chuyến {$activeTrip->route?->name}: dùng camera quét QR check-in và thu nốt 70% với vé cọc.",
                    'detail' => "Chuyến xe #{$activeTrip->trip_code} ({$activeTrip->route?->name}).\nNhiệm vụ Lơ xe:\n• Quét mã QR trên vé điện tử khi hành khách lên xe.\n• Thu 70% phần tiền còn lại (tiền mặt hoặc tạo VietQR động trên màn hình Lơ xe).\n• Chốt ca doanh thu khi kết thúc hành trình.",
                    'time' => 'Ca trực',
                    'link' => '/conductor',
                    'action_label' => 'Mở Cổng Lơ Xe',
                    'is_read' => in_array('conductor_pax_' . $activeTrip->id, $sessionReadIds, true),
                ];
            }

            $notifications[] = [
                'id' => 'conductor_luggage',
                'type' => 'luggage',
                'icon' => '🏷️',
                'title' => 'Kiểm đếm hành lý & Chốt sổ quỹ ca',
                'content' => 'Dán tem hành lý đầy đủ dưới hầm xe và đối soát tiền mặt cuối chuyến.',
                'detail' => "Quy trình chuẩn Lơ xe:\n• Dán tem đôi cho mọi hành lý ký gửi.\n• Kiểm tra kỹ các đơn vé Đã Cọc 30% trước khi xe xuất bến.\n• Lập biên bản chốt ca ngay sau khi hoàn tất trả khách.",
                'time' => 'Quy trình',
                'link' => '/conductor',
                'action_label' => 'Kiểm Tra Chuyến Xe',
                'is_read' => in_array('conductor_luggage', $sessionReadIds, true),
            ];
        } else {
            // 4. Thông báo dành riêng cho Hành khách (không hiển thị cho tài khoản nội bộ)
            if ($user) {
                $userBookings = Booking::with(['trip.route', 'bookingSeats'])
                    ->where(function ($q) use ($user) {
                        $q->where('user_id', $user->id);
                        if (!empty($user->phone)) {
                            $q->orWhere(function ($pq) use ($user) {
                                $pq->whereNull('user_id')->where('customer_phone', $user->phone);
                            });
                        }
                    })
                    ->orderBy('created_at', 'desc')
                    ->take(3)
                    ->get();

                foreach ($userBookings as $b) {
                    $depText = $b->trip?->departure_time ? Carbon::parse($b->trip->departure_time)->format('H:i d/m') : 'Sắp tới';
                    $notifications[] = [
                        'id' => 'cust_b_' . $b->id,
                        'type' => 'ticket',
                        'icon' => '🎫',
                        'title' => 'Vé xe điện tử #' . $b->booking_code,
                        'content' => "Chuyến {$b->trip?->route?->name} khởi hành lúc {$depText}. Bấm để xem mã QR và vé PDF.",
                        'detail' => "Mã vé điện tử: #{$b->booking_code}\nTuyến đường: {$b->trip?->route?->name}\nKhởi hành: {$depText}\nSố ghế đã chọn: " . $b->bookingSeats->pluck('seat_number')->join(', ') . "\n\nVé của quý khách đã được xác thực an toàn trên hệ thống. Quý khách vui lòng có mặt tại điểm đón trước 20 phút và mở mã QR trên điện thoại để bác tài/lơ xe quét mã nhanh chóng.",
                        'time' => $b->created_at ? $b->created_at->diffForHumans() : 'Vừa xong',
                        'link' => '/my-bookings',
                        'action_label' => 'Mở Vé Của Tôi',
                        'is_read' => in_array('cust_b_' . $b->id, $sessionReadIds, true),
                    ];
                }

                $isStudent = (bool) ($user->is_student || str_contains(strtolower($user->email ?? ''), '.edu.vn') || str_contains(strtolower($user->email ?? ''), 'sinhvien'));

                if ($isStudent) {
                    $notifications[] = [
                        'id' => 'cust_promo_student',
                        'type' => 'promo',
                        'icon' => '🎓',
                        'title' => 'Đặc quyền Sinh viên - Giảm 30%',
                        'content' => 'Nhập ngay mã PRO30 hoặc SINHVIEN khi chọn ghế để được giảm ngay 30% giá vé trên mọi chuyến xe!',
                        'detail' => "Chương trình trợ giá sinh viên độc quyền của Nhà xe Kiến Trúc Đà Nẵng:\n\n• Nhập mã ưu đãi PRO30 hoặc SINHVIEN ở bước đặt vé để được giảm ngay 30% trực tiếp vào giá vé.\n• Áp dụng trọn đời cho sinh viên các trường ĐH/CĐ trên mọi chuyến xe.\n• Khi lên xe, quý khách vui lòng xuất trình thẻ sinh viên hoặc ứng dụng sinh viên số.",
                        'time' => 'Ưu đãi sinh viên',
                        'link' => '/',
                        'action_label' => 'Đặt Vé Trợ Giá Ngay',
                        'is_read' => in_array('cust_promo_student', $sessionReadIds, true),
                    ];
                } else {
                    $tier = $user->loyalty_tier ?? 'MEMBER';
                    $tierName = match ($tier) {
                        'DIAMOND' => 'VIP Kim Cương',
                        'GOLD' => 'VIP Vàng',
                        'SILVER' => 'Thân Thiết Bạc',
                        default => 'Hội Viên Thân Thiết',
                    };

                    $notifications[] = [
                        'id' => 'cust_promo_general',
                        'type' => 'promo',
                        'icon' => '⭐',
                        'title' => "Đặc quyền {$tierName} - {$user->name}",
                        'content' => 'Tích lũy điểm thưởng đổi vé miễn phí & trải nghiệm dịch vụ Limousine Cung Điện đẳng cấp!',
                        'detail' => "Kính chào quý khách {$user->name}!\n\n• Hạng thành viên hiện tại của bạn: {$tierName}.\n• Tích điểm thông minh: Mỗi chuyến xe quý khách đi cùng Nhà xe Kiến Trúc sẽ được tích lũy điểm thưởng trực tiếp vào tài khoản để quy đổi vé miễn phí hoặc quà tặng tri ân.\n• Đội xe Limousine đời mới: Đầy đủ tiện nghi đẳng cấp với ghế nằm massage, màn hình giải trí riêng, cổng sạc Type-C siêu nhanh, wifi 5G tốc độ cao và nước suối miễn phí suốt hành trình.",
                        'time' => 'Hội viên',
                        'link' => '/',
                        'action_label' => 'Tìm Chuyến Xe Ngay',
                        'is_read' => in_array('cust_promo_general', $sessionReadIds, true),
                    ];
                }

                $notifications[] = [
                    'id' => 'cust_deposit',
                    'type' => 'info',
                    'icon' => '💵',
                    'title' => 'Chính sách đặt cọc 30% giữ chỗ',
                    'content' => 'Quý khách chỉ cần cọc 30% để khóa giữ chỗ 100%. 70% còn lại thanh toán khi lên xe.',
                    'detail' => "CHÍNH SÁCH ĐẶT CỌC 30% GIỮ CHỖ LINH HOẠT:\n\n1. Khóa giữ chỗ 100%: Quý khách chỉ cần thanh toán trước 30% giá vé qua hình thức quét mã VietQR ngân hàng. Chỗ ngồi được khóa an toàn tuyệt đối trên hệ thống.\n2. Thanh toán phần còn lại khi lên xe: 70% số tiền còn lại quý khách thanh toán trực tiếp cho bác tài hoặc lơ xe bằng tiền mặt hoặc chuyển khoản khi lên xe.\n3. Hủy vé & Hoàn tiền: Quý khách hoàn toàn có thể tự hủy vé trên website trước giờ xe chạy theo quy định hoàn tiền để được nhận lại tiền cọc nhanh chóng.",
                    'time' => 'Hướng dẫn',
                    'link' => '/my-bookings',
                    'action_label' => 'Xem Vé Của Tôi',
                    'is_read' => in_array('cust_deposit', $sessionReadIds, true),
                ];
            } else {
                $notifications = [];
            }
        }

        $unreadCount = count(array_filter($notifications, fn ($n) => !$n['is_read']));

        return response()->json([
            'success' => true,
            'role' => $role,
            'unread_count' => $unreadCount,
            'notifications' => $notifications,
        ]);
    }

    /**
     * Đánh dấu thông báo đã đọc
     */
    public function markAsRead(Request $request)
    {
        $user = Auth::user();
        $userRole = $user ? strtolower(trim((string) ($user->role ?? 'customer'))) : 'customer';
        $requestedPortal = strtolower(trim((string) $request->input('portal', '')));

        if ($userRole === 'admin' && in_array($requestedPortal, ['driver', 'conductor', 'staff'], true)) {
            $role = $requestedPortal;
        } else {
            $role = $userRole;
        }

        $userIdKey = $user ? (string) $user->id : 'guest';
        $sessionKey = "read_notifications_{$userIdKey}_{$role}";

        $id = $request->input('id');
        $all = $request->input('all', false);

        $current = session($sessionKey, []);
        if (!is_array($current)) {
            $current = [];
        }

        if ($all) {
            $ids = $request->input('ids', []);
            if (is_array($ids)) {
                $current = array_unique(array_merge($current, $ids));
            }
        } elseif ($id) {
            $current = array_unique(array_merge($current, [$id]));
        }

        session([$sessionKey => $current]);

        return response()->json([
            'success' => true,
            'role' => $role,
            'read_count' => count($current),
        ]);
    }
}
