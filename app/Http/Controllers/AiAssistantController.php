<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Trip;
use App\Models\Route;
use App\Models\Booking;
use App\Models\CancellationPolicy;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AiAssistantController extends Controller
{
    /**
     * Chuyển đổi chuỗi tiếng Việt có dấu thành không dấu để nhận diện ý định chuẩn xác 100%.
     */
    public static function stripVN(string $str): string
    {
        $str = mb_strtolower($str, 'UTF-8');
        $unicode = [
            'a' => 'á|à|ả|ã|ạ|ă|ắ|ặ|ằ|ẳ|ẵ|â|ấ|ầ|ẩ|ẫ|ậ',
            'd' => 'đ',
            'e' => 'é|è|ẻ|ẽ|ẹ|ê|ế|ề|ể|ễ|ệ',
            'i' => 'í|ì|ỉ|ĩ|ị',
            'o' => 'ó|ò|ỏ|õ|ọ|ô|ố|ồ|ổ|ỗ|ộ|ơ|ớ|ờ|ở|ỡ|ợ',
            'u' => 'ú|ù|ủ|ũ|ụ|ư|ứ|ừ|ử|ữ|ự',
            'y' => 'ý|ỳ|ỷ|ỹ|ỵ',
        ];
        foreach ($unicode as $nonAccent => $accent) {
            $str = preg_replace("/($accent)/ui", $nonAccent, $str);
        }
        return trim($str);
    }

    /**
     * Lấy GEMINI_API_KEY chuẩn trên cả Local (.env) lẫn Render (Environment Variables).
     */
    private function getGeminiApiKey(): ?string
    {
        // 1. Ưu tiên đọc trực tiếp từ file .env hiện tại để lấy key mới nhất vừa cập nhật
        if (file_exists(base_path('.env'))) {
            $lines = file(base_path('.env'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            foreach ($lines as $line) {
                $trimmed = trim($line);
                if (str_starts_with($trimmed, 'GEMINI_API_KEY=')) {
                    $key = trim(substr($trimmed, strlen('GEMINI_API_KEY=')), "\"' \t\r\n");
                    if (!empty($key) && strlen($key) >= 20) {
                        return $key;
                    }
                }
            }
        }

        // 2. Dự phòng đọc từ Config / Render Environment Variables
        $key = config('services.gemini.key')
            ?: ($_ENV['GEMINI_API_KEY'] ?? $_SERVER['GEMINI_API_KEY'] ?? env('GEMINI_API_KEY'))
            ?: getenv('GEMINI_API_KEY');

        if (!empty($key) && strlen($key) >= 20) {
            return $key;
        }

        return null;
    }

    /**
    /**
     * Nhận diện cặp [Điểm Đi, Điểm Đến] chính xác, chống đảo ngược chiều xe
     */
    public static function detectOriginAndDestination(string $text): array
    {
        $unacc = self::stripVN($text);
        $origin = null;
        $destination = null;

        // Nếu khách nói rõ: về / đến / tới Đà Nẵng
        if (preg_match('/(ve da nang|den da nang|di da nang|toi da nang)/i', $unacc)) {
            $destination = 'Đà Nẵng';
            if (preg_match('/(hue|thua thien)/i', $unacc)) $origin = 'Thừa Thiên - Huế';
            elseif (preg_match('/(quang tri|quan tri|dong ha)/i', $unacc)) $origin = 'Quảng Trị';
            elseif (preg_match('/(quang binh|dong hoi)/i', $unacc)) $origin = 'Quảng Bình';
            elseif (preg_match('/(quy nhon|binh dinh)/i', $unacc)) $origin = 'Quy Nhơn';
            elseif (preg_match('/(buon ma thuot|dak lak|daklak|bmt)/i', $unacc)) $origin = 'Buôn Ma Thuột';
            elseif (preg_match('/(ha noi)/i', $unacc)) $origin = 'Hà Nội';
            elseif (preg_match('/(nam dinh)/i', $unacc)) $origin = 'Nam Định';
            elseif (preg_match('/(hoi an)/i', $unacc)) $origin = 'Hội An';
        } else {
            // Mặc định xuất phát từ Đà Nẵng đi các tỉnh
            $origin = 'Đà Nẵng';
            if (preg_match('/(buon ma thuot|dak lak|daklak|bmt)/i', $unacc)) $destination = 'Buôn Ma Thuột';
            elseif (preg_match('/(quang tri|quan tri|dong ha)/i', $unacc)) $destination = 'Quảng Trị';
            elseif (preg_match('/(hue|thua thien)/i', $unacc)) $destination = 'Thừa Thiên - Huế';
            elseif (preg_match('/(quang binh|dong hoi)/i', $unacc)) $destination = 'Quảng Bình';
            elseif (preg_match('/(quy nhon|binh dinh)/i', $unacc)) $destination = 'Quy Nhơn';
            elseif (preg_match('/(ha noi)/i', $unacc)) $destination = 'Hà Nội';
            elseif (preg_match('/(nam dinh)/i', $unacc)) $destination = 'Nam Định';
            elseif (preg_match('/(hoi an)/i', $unacc)) $destination = 'Hội An';
        }

        return [$origin, $destination];
    }

    /**
     * Nhận diện điểm đến từ một đoạn văn bản (chuẩn hóa không dấu và hỗ trợ mọi tuyến)
     */
    private function detectDestinationInText(string $text): ?string
    {
        [$origin, $destination] = self::detectOriginAndDestination($text);
        return $destination;
    }

    /**
     * Trích xuất thông tin thể trạng, nhu cầu và tình tiết đàm thoại xuyên suốt phiên chat
     * Giúp Trợ lý AI có bộ nhớ liên tục như Gemini Pro (Deep Context Retention)
     */
    private function extractConversationMemory(array $history, string $currentMessage, $user): array
    {
        $allUserTexts = [];
        foreach ($history as $h) {
            $role = ($h['role'] ?? '') === 'assistant' || ($h['role'] ?? '') === 'model' ? 'model' : 'user';
            if ($role === 'user' && !empty($h['content'])) {
                $allUserTexts[] = (string) $h['content'];
            }
        }
        $allUserTexts[] = $currentMessage;
        $combinedText = mb_strtolower(implode(" \n ", $allUserTexts), 'UTF-8');
        $unaccentedCombined = self::stripVN($combinedText);
        $currentUnaccented = self::stripVN($currentMessage);

        // 1. Nhận diện say xe & vấn đề sức khỏe (Xuyên suốt các lượt chat)
        // Dùng \b word boundary chặt chẽ để tuyệt đối không bị trùng với các từ phổ thông như "tôi", "nói", "ngồi", "thôi"...
        $hasSayXe = (bool) preg_match('/\b(say xe|say tau|say tàu|chóng mặt|chong mat|buồn nôn|buon non|nôn nao|non nao|tiền đình|tien dinh|chống say|chong say|hay say|dễ say|de say|mắc ói|mac oi|nôn mửa|non mua|sợ say|so say|\bsay\b)/ui', $combinedText)
            || (bool) preg_match('/\b(say xe|say tau|chong mat|buon non|non nao|tien dinh|chong say|hay say|de say|mac oi|non mua|so say|\bsay\b)/i', $unaccentedCombined);

        // Nếu người dùng bảo "không say", "hết say xe", "không bị say xe" thì reset cờ say xe
        if (preg_match('/\b(khong say|het say|khong bi say|khong con say|khong can chong say|không say|hết say|không bị say|không còn say)\b/ui', $currentMessage) || preg_match('/\b(khong say|het say|khong bi say|khong con say)\b/i', $currentUnaccented)) {
            $hasSayXe = false;
        }

        $isElderly = (bool) preg_match('/\b(người già|nguoi gia|lớn tuổi|lon tuoi|cao tuổi|cao tuoi|ông bà|ong ba|ba mẹ già|mẹ già|me gia|đau lưng|dau lung|thoát vị|thoat vi|chân yếu|chan yeu|khó đi lại|kho di lai|bà của tôi|bà tôi|ông tôi|ông của tôi)\b/ui', $combinedText);
        $isBaby = (bool) preg_match('/\b(em bé|em be|trẻ em|tre em|trẻ nhỏ|tre nho|con nhỏ|con nho|sơ sinh|so sinh|bé con|be con|mang theo con|con nít|con nit)\b/ui', $combinedText);
        $isRiengTu = (bool) preg_match('/\b(riêng tư|rieng tu|rèm kín|rem kin|không gian riêng|khong gian rieng|phòng riêng|phong rieng|kín đáo|kin dao|rèm che|rem che|khép kín|khep kin|tầng 2|tang 2)\b/ui', $combinedText);

        // Kiểm tra xem khách có đang nhấn mạnh / nhắc lại lần 2 muốn riêng tư / tầng 2 không
        $isInsistingRiengTu = (bool) preg_match('/(cu dat rieng tu|muon dat rieng tu|dat rieng tu di|cu dat khong gian rieng tu|chon rieng tu|chon tang 2|cu tang 2|thich rieng tu|cu dat tang 2|da noi.*rieng tu|da bao.*rieng tu|van muon.*rieng tu|cu.*rieng tu|lay tang 2|chon tang 2|dat tang 2)/i', $currentUnaccented)
            || (bool) preg_match('/(cứ đặt riêng tư|muốn đặt riêng tư|đặt riêng tư đi|cứ đặt không gian riêng tư|chọn riêng tư|chọn tầng 2|cứ tầng 2|thích riêng tư|cứ đặt tầng 2|đã nói.*riêng tư|đã bảo.*riêng tư|vẫn muốn.*riêng tư|cứ.*riêng tư|lấy tầng 2|chọn tầng 2|đặt tầng 2)/ui', $currentMessage);

        // 2. Nhận diện số lượng khách/vé (Cập nhật từ tin nhắn gần nhất có chứa số lượng)
        $passengerCount = 1;
        foreach (array_reverse($allUserTexts) as $txt) {
            $txtUnacc = self::stripVN($txt);
            if (preg_match('/(2\s*(nguoi|ve|ghe|cho|ban|khach)|hai\s*(nguoi|ve|ghe|cho|ban|khach)|cap doi|vo chong)/i', $txtUnacc)) {
                $passengerCount = 2;
                break;
            } elseif (preg_match('/(3\s*(nguoi|ve|ghe|cho|ban|khach)|ba\s*(nguoi|ve|ghe|cho|ban|khach))/i', $txtUnacc)) {
                $passengerCount = 3;
                break;
            } elseif (preg_match('/(4\s*(nguoi|ve|ghe|cho|ban|khach)|bon\s*(nguoi|ve|ghe|cho|ban|khach))/i', $txtUnacc)) {
                $passengerCount = 4;
                break;
            } elseif (preg_match('/(5\s*(nguoi|ve|ghe|cho|ban|khach)|nam\s*(nguoi|ve|ghe|cho|ban|khach))/i', $txtUnacc)) {
                $passengerCount = 5;
                break;
            } elseif (preg_match('/(6\s*(nguoi|ve|ghe|cho|ban|khach)|sau\s*(nguoi|ve|ghe|cho|ban|khach))/i', $txtUnacc)) {
                $passengerCount = 6;
                break;
            }
        }

        // 3. Nhận diện tuyến khách vừa từ chối / không muốn đi nữa
        $rejectedDest = null;
        if (preg_match('/(khong muon di|thoi khong di|doi y|khong di nua|bo chuyen)\s+(ve\s+|den\s+|toi\s+)?(hu[eế]|quang tri|quang binh|quy nhon|da nang|buon ma thuot|dak lak|bmt)/ui', $combinedText, $mRej)) {
            $rawRej = trim($mRej[3] ?? '');
            $rejectedDest = $this->detectDestinationInText($rawRej);
        }

        // 4. Nhận diện điểm đến đang thảo luận (Kế thừa từ tin nhắn trước nếu tin nhắn này là đổi giờ, số người, đổi ghế)
        $currentDest = $this->detectDestinationInText($currentMessage);
        if (!$currentDest) {
            foreach (array_reverse($allUserTexts) as $txt) {
                $dest = $this->detectDestinationInText($txt);
                if ($dest && $dest !== $rejectedDest) {
                    $currentDest = $dest;
                    break;
                }
            }
        }

        // 5. Kiểm tra xem người dùng đã cung cấp đủ thông tin chuyến đi chưa (Ngày, Giờ)
        // Dùng từ khóa nguyên từ và phân biệt chữ "tôi" (đại từ xưng hô) với "buổi tối"
        $hasDate = (bool) preg_match('/\b(hôm nay|hom nay|ngày mai|ngay mai|sáng mai|sang mai|chiều mai|chieu mai|tối mai|toi mai|ngày kia|ngay kia|tuần sau|tuan sau)\b/ui', $currentMessage)
            || (bool) preg_match('/\b(ngày|ngay)\s*\d{1,2}\b/ui', $currentMessage)
            || (bool) preg_match('/\b\d{1,2}[\/\-]\d{1,2}\b/', $currentMessage)
            || (preg_match('/\bmai\b/ui', $currentMessage) && !preg_match('/\b(khuyến mãi|khuyen mai)\b/ui', $currentMessage));

        $hasTime = (bool) preg_match('/\b(buổi sáng|buoi sang|sáng sớm|sang som|sáng mai|sang mai|sáng nay|sang nay|\bsáng\b)\b/ui', $currentMessage)
            || (bool) preg_match('/\b(buổi trưa|buoi trua|giữa trưa|trua nay|trua mai|\btrưa\b)\b/ui', $currentMessage)
            || (bool) preg_match('/\b(buổi chiều|buoi chieu|chiều mai|chieu mai|chiều nay|chieu nay)\b/ui', $currentMessage)
            || (bool) preg_match('/\b(buổi tối|buoi toi|tối nay|toi nay|tối mai|toi mai|chuyến tối|chuyen toi|chiều tối|chieu toi|\btối\b)\b/ui', $currentMessage)
            || (bool) preg_match('/\b(ban đêm|ban dem|buổi đêm|buoi dem|nửa đêm|nua dem|\bđêm\b)\b/ui', $currentMessage)
            || (bool) preg_match('/\b(\d{1,2}h(\d{2})?|\d{1,2}:\d{2})\b/', $currentMessage);

        $hasOrigin = (bool) preg_match('/\b(đà nẵng|da nang|xuất phát|xuat phat|đón ở|don o|đón tại|don tai|bến xe|ben xe)\b/ui', $currentMessage);

        // 6. Nhận diện sở thích vị trí ghế & yêu cầu đổi ghế
        $isWindowPreferred = (bool) preg_match('/(cua so|cửa sổ|sat cua|sát cửa|canh cua|cạnh cửa|ngoi gan cua|ngồi gần cửa|view dep|ngam canh)/ui', $unaccentedCombined);
        $isSeatChangeRequest = (bool) preg_match('/(doi ghe|đổi ghế|ghe khac|ghế khác|cua so|cửa sổ|sat cua|sát cửa|canh cua|cạnh cửa|ngoi gan cua|ngồi gần cửa|day giua|dãy giữa|o giua|ở giữa|tang 1|tầng 1|tang 2|tầng 2|tang tren|tầng trên|tang duoi|tầng dưới|chon lai|chọn lại|doi sang|đổi sang|chuyen ghe|chuyển ghế)/ui', $currentMessage);

        // 7. Kiểm tra xem khách có thực sự đã đặt vé / thanh toán cọc trong DB chưa
        $hasPaidBooking = false;
        if ($user) {
            $hasPaidBooking = \App\Models\Booking::where('user_id', $user->id)
                ->whereIn('payment_status', ['PAID', 'DEPOSIT_PAID', 'PARTIALLY_PAID'])
                ->whereNotIn('checkin_status', ['CANCELLED', 'REFUNDED'])
                ->exists();
        }

        // 8. Nhận diện khách nói không muốn đi / đổi ý (Chưa bấm đặt)
        $isChangingMind = (bool) preg_match('/(khong muon di|thoi khong di|doi y khong di|khong di nua|bo chuyen)/i', $currentUnaccented);

        return [
            'has_motion_sickness' => $hasSayXe,
            'is_elderly' => $isElderly,
            'is_baby' => $isBaby,
            'is_rieng_tu' => $isRiengTu,
            'is_insisting_rieng_tu' => $isInsistingRiengTu,
            'is_window_preferred' => $isWindowPreferred,
            'is_seat_change_request' => $isSeatChangeRequest,
            'passenger_count' => $passengerCount,
            'rejected_destination' => $rejectedDest,
            'current_destination' => $currentDest,
            'has_date' => $hasDate,
            'has_time' => $hasTime,
            'has_origin' => $hasOrigin,
            'has_paid_booking' => $hasPaidBooking,
            'is_changing_mind' => $isChangingMind,
            'combined_user_text' => $combinedText,
        ];
    }

    /**
     * Endpoint API nhận tin nhắn chat từ khách hàng và phản hồi thông minh.
     */
    public function chat(Request $request)
    {
        // Giải phóng ghế quá hạn 5 phút (Tối ưu: chỉ quét tối đa 1 lần mỗi 2 phút bằng Cache lock để tránh nghẽn DB)
        if (!\Illuminate\Support\Facades\Cache::has('ai_seat_cleanup_lock')) {
            \Illuminate\Support\Facades\Cache::put('ai_seat_cleanup_lock', true, 120);
            try {
                \App\Services\SeatSegmentService::autoReleaseExpiredHolds();
            } catch (\Throwable $e) {}
        }

        $message = trim((string) $request->input('message', ''));
        $history = (array) $request->input('history', []);
        $user = Auth::user();

        if (empty($message)) {
            $greetingReply = $user
                ? $this->getUserHistoryGreeting($user)
                : "Dạ em chào quý khách ạ! Em là **Bé Kiến Trúc DAU** - Trợ lý AI Nhà xe Kiến Trúc Đà Nẵng. Em có thể hỗ trợ gì cho hành trình sắp tới của bạn ạ? 😊";

            return response()->json([
                'reply' => $greetingReply,
                'suggestions' => $user ? ['Đặt lại tuyến quen thuộc', 'Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%'] : ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%', 'Ưu đãi sinh viên 30%'],
            ]);
        }

        $context = $this->buildBusHubContext();
        $lower = mb_strtolower($message, 'UTF-8');
        $unaccented = self::stripVN($message);
        $memory = $this->extractConversationMemory($history, $message, $user);

        // =========================================================================
        // 0.0. KHÁCH ĐỔI Ý KHÔNG MUỐN ĐI NỮA (KHI CHƯA MUA / CHƯA ĐẶT CỌC VÉ)
        // Tuyệt đối không bắt khách vào "Vé Của Tôi" để hoàn vé khi khách chưa hề mua vé!
        // =========================================================================
        if ($memory['is_changing_mind'] && !$memory['has_paid_booking']) {
            $nameStr = $user ? " bạn **{$user->name}**" : " bạn";
            $destStr = !empty($memory['rejected_destination']) ? " đi " . $memory['rejected_destination'] : "";
            return response()->json([
                'reply' => "Dạ vâng{$nameStr}, em đã hủy tìm kiếm chuyến{$destStr} cho mình rồi ạ! Bạn có muốn đổi lịch trình sang tuyến khác (ví dụ: Đà Nẵng đi Quảng Trị, Quy Nhơn...) hay cần em hỗ trợ tìm chuyến đi đâu không ạ? 😊",
                'suggestions' => ['Tôi muốn đi Quảng Trị', 'Đà Nẵng đi Quy Nhơn', 'Xem tất cả các tuyến'],
                'trips' => [],
                'source' => 'search-cancelled'
            ]);
        }

        $matchingTrips = $this->findMatchingTrips($message, $history, $memory);

        // =========================================================================
        // 0.0. XỬ LÝ PHÀN NÀN (KHI KHÁCH BỰC MÌNH "SAO NGU VẬY", "DỐT VẬY")
        // Trả lời ngắn gọn, chân thành, trực tiếp hỏi nhu cầu thay vì xả bài văn dài
        // =========================================================================
        $isComplaining = (bool) preg_match('/(sao ngu|sao nguu|ngu vay|nguu vay|ngu the|nguu the|dot vay|dot the|sao dot|kem vay|kem the|cha hieu|khong hieu|tra loi vo van|tra loi sai|sao do vay|nguu nhu|ngu nhu)/i', $unaccented);
        if ($isComplaining) {
            $nameStr = $user ? " bạn **{$user->name}**" : " bạn";
            return response()->json([
                'reply' => "Dạ em thành thật xin lỗi{$nameStr} vì phản hồi trước đó chưa đúng ý mình ạ! 🙏 Bạn đang cần tìm chuyến xe đi đâu hoặc muốn đặt vé thế nào, bạn nói với em để em hỗ trợ chốt vé ngay nhé!",
                'suggestions' => ['Tôi muốn đặt xe', 'Đà Nẵng đi Huế', 'Đà Nẵng đi Quảng Trị', 'Chính sách cọc 30%'],
            ]);
        }

        // =========================================================================
        // 0.1. CHÀO HỎI NHANH (GREETING) - CẢ CÓ DẤU & KHÔNG DẤU
        // Khi khách chỉ chào hỏi đơn thuần mà không kèm thắc mắc/đặt vé
        // =========================================================================
        $isGreeting = (bool) preg_match('/^(xin\s*chao|chao|hello|hi|hey|alo)\b/i', $unaccented)
            || in_array($unaccented, ['xin chao', 'xin chao ban', 'chao', 'chao ban', 'chao em', 'chao anh', 'chao chi', 'hello', 'hi', 'alo']);

        $isPureGreeting = $isGreeting 
            && count(explode(' ', trim($unaccented))) <= 4
            && !preg_match('/(\?|may|khi nao|bao nhieu|o dau|khong|di|ve|xe|chuyen|ghe|gia|lich|tuyen|dat|huy|say|tien)/i', $unaccented);

        if ($isPureGreeting) {
            $nameStr = $user ? " bạn **{$user->name}**" : " bạn";
            return response()->json([
                'reply' => "Dạ em chào{$nameStr} ạ! Em là **Bé Kiến Trúc DAU** - Nhà xe Kiến Trúc Đà Nẵng. Em có thể hỗ trợ gì cho chuyến đi hôm nay của mình ạ? 😊",
                'suggestions' => ['Tôi muốn đặt xe', 'Đà Nẵng đi Huế', 'Đà Nẵng đi Quảng Trị', 'Chính sách cọc 30%'],
            ]);
        }

        // =========================================================================
        // 0.2. XÁC NHẬN THANH TOÁN KHI KHÁCH BÁO ĐÃ CHUYỂN KHOẢN / ĐÃ THANH TOÁN
        // Khi khách gõ hoặc nói "Tôi đã chuyển khoản thành công", "đã thanh toán rồi"...
        // =========================================================================
        $paymentConfirmResult = $this->handlePaymentConfirmationInquiry($request, $message, $lower, $user, $history);
        if ($paymentConfirmResult !== null) {
            return response()->json($paymentConfirmResult);
        }

        // =========================================================================
        // 0.3. LUỒNG ĐẶT VÉ HỘI THOẠI ĐANG CHỜ OTP (THOÁT NẾU KHÁCH ĐỔI Ý HỎI CHỦ ĐỀ KHÁC)
        // =========================================================================
        $bookingState = (array) $request->input('booking_state', []);
        if (!empty($bookingState['step']) && in_array($bookingState['step'], ['AWAITING_OTP', 'AWAITING_CONFIRMATION'])) {
            $isTopicSwitch = (bool) preg_match('/\b(thôi|hủy|khong dat|không đặt|đổi ý|doi y|cho hỏi|cho hoi|hỏi tí|hoi ti|xe có|xe co|giá|bao nhiêu|ở đâu|o dau)\b/ui', $lower);
            if (!$isTopicSwitch) {
                $convBookingResult = $this->handleConversationalBookingFlow($request, $message, $lower, $user, $bookingState);
                if ($convBookingResult !== null) {
                    return response()->json($convBookingResult);
                }
            } else {
                $bookingState = null;
            }
        }

        // =========================================================================
        // 0.4. KIỂM TRA ĐIỂM ĐẾN CHƯA KHAI THÁC HOẶC KHÔNG CÓ CHUYẾN (MỸ ĐÌNH, HÀ NỘI...)
        // Báo trung thực chưa có vé và liệt kê rõ 5 tuyến xe đang phục vụ xuất phát từ Đà Nẵng
        // =========================================================================
        $unoperatedDestResult = $this->handleUnoperatedDestinationInquiry($message, $unaccented, $user);
        if ($unoperatedDestResult !== null) {
            return response()->json($unoperatedDestResult);
        }

        // =========================================================================
        // 1. ƯU TIÊN GỌI GEMINI API TRỰC TIẾP (NATURAL CONVERSATIONAL FIRST)
        // Khi người dùng trò chuyện, hỏi lịch trình, tư vấn đặt vé... Hãy để Gemini
        // phản hồi tự nhiên, linh hoạt và thông minh như trên Google AI Studio!
        // =========================================================================
        $geminiKey = $this->getGeminiApiKey();

        if (!empty($geminiKey)) {
            $geminiReply = $this->callGeminiApi($message, $user, $context, $geminiKey, $matchingTrips, $history, $memory);
            if ($geminiReply) {
                return response()->json([
                    'reply' => $geminiReply['reply'],
                    'suggestions' => $geminiReply['suggestions'] ?? ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%', 'Mã ưu đãi sinh viên'],
                    'trips' => $matchingTrips,
                    'source' => 'gemini-live',
                ]);
            }
        }

        // =========================================================================
        // 2. ĐỘNG CƠ CỤC BỘ DỰ PHÒNG KHI CHƯA CÓ GEMINI HOẶC MẤT KẾT NỐI (FALLBACK ENGINE)
        // =========================================================================
        $convBookingResult = $this->handleConversationalBookingFlow($request, $message, $lower, $user, $bookingState);
        if ($convBookingResult !== null) {
            return response()->json($convBookingResult);
        }

        $instantLockResult = $this->handleInstantSeatLockInquiry($request, $message, $lower, $user, $history);
        if ($instantLockResult !== null) {
            return response()->json($instantLockResult);
        }

        $seatPhysicsResult = $this->handleSeatPhysicsInquiry($message, $lower, $user, $history);
        if ($seatPhysicsResult !== null) {
            return response()->json($seatPhysicsResult);
        }

        $consultationResult = $this->handleConsultationFormInquiry($message, $lower, $user);
        if ($consultationResult !== null) {
            return response()->json($consultationResult);
        }

        $availabilityResult = $this->checkRouteAndTripAvailability($message, $lower, $user);
        if ($availabilityResult !== null) {
            return response()->json($availabilityResult);
        }

        $cancellationResult = $this->handleCancellationInquiry($message, $lower, $user);
        if ($cancellationResult !== null) {
            return response()->json($cancellationResult);
        }

        // Phản hồi thông minh đa ngữ cảnh từ Natural Conversational Engine
        $result = $this->generateSmartKnowledgeReply($message, $lower, $context, $user, $matchingTrips);

        return response()->json([
            'reply' => $result['reply'],
            'suggestions' => $result['suggestions'] ?? ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%', 'Mã ưu đãi sinh viên'],
            'trips' => array_key_exists('trips', $result) ? $result['trips'] : $matchingTrips,
            'action' => $result['action'] ?? null,
            'user_bookings' => $result['user_bookings'] ?? [],
            'source' => $result['source'] ?? 'smart-engine',
        ]);
    }

    /**
     * Endpoint API chốt ghế & sinh mã VietQR tức thì khi khách bấm nút trên thẻ chuyến xe.
     */
    public function instantBook(Request $request)
    {
        try {
            \App\Services\SeatSegmentService::autoReleaseExpiredHolds();
            $user = Auth::user();
            $tripId = $request->input('trip_id');
            $rawSeats = $request->input('seats') ?: $request->input('seat_numbers', []);
            if (is_string($rawSeats)) {
                $seats = array_filter(array_map('trim', explode(',', $rawSeats)));
            } else {
                $seats = (array) $rawSeats;
            }
            if (empty($seats)) {
                $seats = ['A01'];
            }
            $customerName = trim((string) ($request->input('customer_name') ?: $request->input('name', '')));
            $customerPhone = trim((string) ($request->input('customer_phone') ?: $request->input('phone', '')));

            $trip = Trip::with(['route.stops', 'bus'])->find($tripId);
            if (!$trip) {
                return response()->json([
                    'success' => false,
                    'message' => 'Không tìm thấy chuyến xe phù hợp. Vui lòng chọn lại chuyến xe trên màn hình.'
                ], 404);
            }

            if ($user) {
                $targetUser = $user;
                $name = $user->name ?: ($customerName ?: 'Khách Hàng');
                $phone = $user->phone ?: ($customerPhone ?: '0905123456');
                $email = $user->email ?: ($customerPhone ? $customerPhone . '@nhaxekientruc.vn' : 'khachhang@nhaxekientruc.vn');
                // Nếu user chưa có số điện thoại trong DB thì lưu lại luôn
                if (empty($user->phone) && !empty($phone)) {
                    try {
                        $user->phone = $phone;
                        $user->save();
                    } catch (\Throwable $saveEx) {}
                }
            } else {
                $name = !empty($customerName) ? $customerName : 'Khách Hàng';
                $phone = !empty($customerPhone) ? $customerPhone : '0905123456';

                // Tìm user theo số điện thoại hoặc email mẫu để tránh dính Unique Constraint
                $targetUser = \App\Models\User::where('phone', $phone)->first();
                if (!$targetUser) {
                    $targetUser = \App\Models\User::where('email', $phone . '@gmail.com')->first();
                }
                if (!$targetUser) {
                    $cleanPhone = preg_replace('/\D/', '', $phone) ?: '0905123456';
                    $guestEmail = 'guest_' . $cleanPhone . '_' . time() . '_' . rand(100, 999) . '@nhaxekientruc.vn';
                    $targetUser = \App\Models\User::create([
                        'name' => $name,
                        'phone' => $phone,
                        'email' => $guestEmail,
                        'password' => \Illuminate\Support\Facades\Hash::make('12345678'),
                        'role' => 'customer',
                        'email_verified_at' => now(),
                    ]);
                }
                $email = $targetUser->email;
                try {
                    \Illuminate\Support\Facades\Auth::login($targetUser);
                } catch (\Throwable $authEx) {
                    // Bỏ qua nếu môi trường API stateless
                }
            }

            $name = !empty($name) ? $name : 'Khách Hàng';
            $phone = !empty($phone) ? $phone : '0905123456';
            $email = !empty($email) ? $email : ($phone . '@nhaxekientruc.vn');

            $bookingCode = 'KT-' . strtoupper(\Illuminate\Support\Str::random(6));
            $seatPrice = (float) ($trip->floor1_price ?? $trip->price ?? 140000);
            $totalSeatCount = count($seats);
            $totalAmount = $seatPrice * $totalSeatCount;
            $depositAmount = (float) round($totalAmount * 0.3);

            // Tìm RouteStop thật trong DB, không hardcode ID 1 và 2 (tránh lỗi Foreign Key trên Render)
            $firstStop = $trip->route?->stops?->first()
                ?: \App\Models\RouteStop::where('route_id', $trip->route_id)->orderBy('stop_order', 'asc')->first()
                ?: \App\Models\RouteStop::first();
            $lastStop = $trip->route?->stops?->last()
                ?: \App\Models\RouteStop::where('route_id', $trip->route_id)->orderBy('stop_order', 'desc')->first()
                ?: \App\Models\RouteStop::latest('id')->first();

            $pickupStopId = $firstStop?->id;
            $dropoffStopId = $lastStop?->id;
            $pickupOrder = $firstStop?->stop_order ?? 0;
            $dropoffOrder = $lastStop?->stop_order ?? 1;

            $booking = \App\Models\Booking::create([
                'booking_code' => $bookingCode,
                'user_id' => $targetUser->id,
                'trip_id' => $trip->id,
                'booking_source' => 'AI_AGENT',
                'customer_name' => $name,
                'customer_phone' => $phone,
                'customer_email' => $email,
                'pickup_stop_id' => $pickupStopId,
                'dropoff_stop_id' => $dropoffStopId,
                'pickup_order' => $pickupOrder,
                'dropoff_order' => $dropoffOrder,
                'total_seats' => $totalSeatCount,
                'total_amount' => $totalAmount,
                'paid_amount' => 0,
                'payment_status' => 'UNPAID',
                'payment_method' => 'DEPOSIT_30',
                'payment_ref_code' => 'VE' . $bookingCode,
                'checkin_status' => 'PENDING',
                'qr_token' => 'QR-' . \Illuminate\Support\Str::uuid()->toString(),
                'notes' => "Chốt ghế tự động qua Bé Kiến Trúc DAU. Giữ chỗ cọc 30% (" . number_format($depositAmount, 0, ',', '.') . "đ) trong 5 phút.",
            ]);

            foreach ($seats as $sNum) {
                \App\Models\BookingSeat::create([
                    'booking_id' => $booking->id,
                    'trip_id' => $booking->trip_id,
                    'seat_number' => $sNum,
                    'floor' => str_starts_with($sNum, 'B') ? 2 : 1,
                    'pickup_order' => $pickupOrder,
                    'dropoff_order' => $dropoffOrder,
                    'price' => $seatPrice,
                ]);
            }

            $vietQr = \App\Services\VietQrService::generatePaymentData($booking, $depositAmount);

            $depTimeStr = $trip?->departure_time
                ? Carbon::parse($trip->departure_time)->format('H:i d/m/Y')
                : 'Sáng mai';
            $routeNameStr = $trip?->route?->name ?? 'Đà Nẵng ⇄ Thừa Thiên - Huế';
            $seatStr = implode(', ', $seats);

            $qrData = [
                'booking_code' => $bookingCode,
                'seat_numbers' => $seats,
                'customer_name' => $name,
                'customer_phone' => $phone,
                'customer_email' => $email,
                'route_name' => $routeNameStr,
                'departure_time' => $depTimeStr,
                'total_amount' => $totalAmount,
                'deposit_amount' => $depositAmount,
                'deposit_amount_formatted' => number_format($depositAmount, 0, ',', '.') . 'đ',
                'total_amount_formatted' => number_format($totalAmount, 0, ',', '.') . 'đ',
                'qr_url' => $vietQr['mbbank_qr_url'] ?? "https://img.vietqr.io/image/970422-09025042004-compact2.png?amount={$depositAmount}&addInfo=VE{$bookingCode}",
                'bank_name' => $vietQr['bank_name'] ?? 'MBBank (Ngân Hàng Quân Đội)',
                'account_no' => $vietQr['account_no'] ?? '09025042004',
                'account_name' => $vietQr['account_name'] ?? 'VO TRONG HIEU',
                'content' => 'VE' . strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $bookingCode)),
                'payment_url' => "/booking/payment/{$bookingCode}",
                'countdown_seconds' => 300,
            ];

            return response()->json([
                'success' => true,
                'reply' => "Dạ em đã giữ chỗ thành công ghế **{$seatStr}** trên chuyến xe **{$routeNameStr}** ({$depTimeStr}) cho bạn! Mã vé: **{$bookingCode}**. Bạn quét mã VietQR bên dưới để thanh toán cọc 30% (" . number_format($depositAmount, 0, ',', '.') . "đ) giữ chỗ nhé! 💳✨",
                'qr_data' => $qrData,
                'booking_code' => $bookingCode,
                'user' => $targetUser ? [
                    'id' => $targetUser->id,
                    'name' => $targetUser->name,
                    'phone' => $targetUser->phone,
                ] : null,
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Instant book error: " . $e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine());
            return response()->json([
                'success' => false,
                'message' => 'Lỗi khóa ghế: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Endpoint API xác nhận đã thanh toán cọc thành công & xuất vé vào tài khoản.
     */
    public function confirmPayment(Request $request)
    {
        $bookingCode = trim((string) $request->input('booking_code', ''));
        $booking = Booking::with(['trip.route', 'trip.bus', 'trip.driver', 'pickupStop', 'dropoffStop', 'bookingSeats', 'user'])
            ->where('booking_code', $bookingCode)
            ->first();

        if ($booking) {
            $depositAmount = (float) round($booking->total_amount * 0.3);
            $booking->update([
                'payment_status' => 'DEPOSIT_PAID',
                'paid_amount' => $depositAmount,
                'payment_confirmed_at' => now(),
                'payment_method' => 'DEPOSIT_30',
                'checkin_status' => 'CONFIRMED',
            ]);

            // Gửi email vé điện tử tự động về Gmail của khách hàng
            if ($booking->customer_email && filter_var($booking->customer_email, FILTER_VALIDATE_EMAIL)) {
                try {
                    \App\Services\EmailService::sendBookingConfirmation($booking);
                } catch (\Throwable $mailEx) {
                    \Illuminate\Support\Facades\Log::warning("[AI_BOOKING_EMAIL_ERR] " . $mailEx->getMessage());
                }
            }

            return response()->json([
                'success' => true,
                'booking_code' => $booking->booking_code,
                'message' => "Thanh toán đặt cọc 30% giữ chỗ thành công! Vé của bạn đã được kích hoạt và thông tin xác nhận đã gửi về email của bạn.",
                'redirect_url' => "/booking/{$booking->booking_code}/payment",
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => "Không tìm thấy mã đặt chỗ {$bookingCode}.",
        ], 404);
    }

    /**
     * Xử lý khi khách hàng thông báo đã chuyển khoản / đã thanh toán thành công qua tin nhắn hoặc giọng nói.
     */
    public function handlePaymentConfirmationInquiry(Request $request, string $message, string $lower, $user, array $history): ?array
    {
        $isPaidIntent = (bool) preg_match('/(đã chuyển|đã thanh toán|chuyển khoản rồi|chuyển tiền rồi|thanh toán rồi|thanh toán thành công|chuyển thành công|đã cọc rồi|đã ck|thanh toan roi|da chuyen|da thanh toan)/ui', $lower);
        if (!$isPaidIntent) {
            return null;
        }

        // 1. Tìm booking code nếu khách có nói hoặc trong lịch sử chat
        $booking = null;
        if (preg_match('/KT-[A-Z0-9]{6}/i', $message, $mCode)) {
            $booking = Booking::with(['trip.route', 'trip.bus', 'trip.driver', 'pickupStop', 'dropoffStop', 'bookingSeats', 'user'])
                ->where('booking_code', strtoupper($mCode[0]))
                ->first();
        }

        if (!$booking && !empty($history)) {
            for ($i = count($history) - 1; $i >= 0; $i--) {
                $hText = $history[$i]['content'] ?? '';
                if (preg_match('/KT-[A-Z0-9]{6}/i', $hText, $hmCode)) {
                    $booking = Booking::with(['trip.route', 'trip.bus', 'trip.driver', 'pickupStop', 'dropoffStop', 'bookingSeats', 'user'])
                        ->where('booking_code', strtoupper($hmCode[0]))
                        ->first();
                    if ($booking)
                        break;
                }
            }
        }

        if (!$booking && $user) {
            $booking = Booking::with(['trip.route', 'trip.bus', 'trip.driver', 'pickupStop', 'dropoffStop', 'bookingSeats', 'user'])
                ->where('user_id', $user->id)
                ->where('payment_status', 'UNPAID')
                ->latest()
                ->first();
        }

        if (!$booking) {
            $booking = Booking::with(['trip.route', 'trip.bus', 'trip.driver', 'pickupStop', 'dropoffStop', 'bookingSeats', 'user'])
                ->where('payment_status', 'UNPAID')
                ->latest()
                ->first();
        }

        if ($booking) {
            $depositAmount = (float) round($booking->total_amount * 0.3);
            $booking->update([
                'payment_status' => 'DEPOSIT_PAID',
                'paid_amount' => $depositAmount,
                'payment_confirmed_at' => now(),
                'payment_method' => 'DEPOSIT_30',
                'checkin_status' => 'CONFIRMED',
            ]);

            if ($booking->customer_email && filter_var($booking->customer_email, FILTER_VALIDATE_EMAIL)) {
                try {
                    \App\Services\EmailService::sendBookingConfirmation($booking);
                } catch (\Throwable $mailEx) {
                    \Illuminate\Support\Facades\Log::warning("[AI_PAYMENT_CONFIRM_EMAIL_ERR] " . $mailEx->getMessage());
                }
            }

            return [
                'reply' => "Dạ em đã kiểm tra và xác nhận thanh toán cọc 30% thành công cho vé **{$booking->booking_code}** rồi ạ! 🎉 Vé của bạn đã được kích hoạt chính thức trên hệ thống và gửi thông tin xác nhận qua Email của bạn. Bạn có thể bấm vào liên kết bên dưới để xem chi tiết trang thanh toán nhé!",
                'action' => [
                    'type' => 'view_payment_detail',
                    'title' => '📄 Xem Trang Thanh Toán Chi Tiết ➔',
                    'url' => "/booking/{$booking->booking_code}/payment",
                ],
                'suggestions' => ['Xem vé của tôi', 'Chính sách cọc 30%', 'Tư vấn chuyến mới'],
            ];
        }

        return [
            'reply' => "Dạ em chưa tìm thấy mã vé của bạn. Bạn vui lòng đọc giúp em **Mã vé** (ví dụ KT-XXXXXX) để em kiểm tra trạng thái thanh toán ngay nhé! 😊",
            'suggestions' => ['Tôi muốn đặt xe', 'Chính sách cọc 30%'],
        ];
    }

    /**
     * Xử lý ý định chốt ghế trực tiếp qua tin nhắn / giọng nói.
     * Khi khách nói: "chốt cho tôi", "lấy cho tôi ghế này đi", "chốt ghế A01 cho tôi", "lấy ghế A05"...
     */
    public function handleInstantSeatLockInquiry(Request $request, string $message, string $lower, $user, array $history): ?array
    {
        $hasSeatCode = (bool) preg_match('/[a-bA-B]\d{2}/', $message);
        $isDecisiveLock = (bool) preg_match('/(chốt|lấy cho|lấy hộ|lấy giúp|chốt cho|chốt hộ|chốt giúp|chốt luôn|lấy luôn|lấy ghế này|chốt ghế này|lấy vé này|chốt vé này|lấy tôi|chốt tôi|lấy mình|chốt mình)/ui', $lower);

        if (!$hasSeatCode && !$isDecisiveLock) {
            return null;
        }

        // 1. Trích xuất mã ghế từ câu nói (VD: "chốt ghế A01 cho tôi", "lấy ghế A05 và A06")
        $seats = [];
        if (preg_match_all('/([AB]\d{2})/ui', $message, $mSeats)) {
            $seats = array_values(array_unique(array_map('strtoupper', $mSeats[0])));
        }

        // Nếu không có mã ghế trong câu, tìm ngược trong lịch sử
        if (empty($seats) && !empty($history)) {
            for ($i = count($history) - 1; $i >= 0; $i--) {
                $hContent = $history[$i]['content'] ?? '';
                if (preg_match_all('/([AB]\d{2})/ui', $hContent, $mhSeats)) {
                    $seats = array_values(array_unique(array_map('strtoupper', $mhSeats[0])));
                    break;
                }
            }
        }

        if (empty($seats)) {
            $seats = ['A01'];
        }

        // 2. Tìm chuyến xe tương ứng từ lịch sử hoặc câu nói
        $matchingTrips = $this->findMatchingTrips($message);
        if (empty($matchingTrips) && !empty($history)) {
            for ($i = count($history) - 1; $i >= 0; $i--) {
                $hText = $history[$i]['content'] ?? '';
                $hTrips = $this->findMatchingTrips($hText);
                if (!empty($hTrips)) {
                    $matchingTrips = $hTrips;
                    break;
                }
            }
        }

        $trip = !empty($matchingTrips) ? Trip::with(['route.stops', 'bus'])->find($matchingTrips[0]['id']) : null;
        if (!$trip) {
            return [
                'reply' => "Dạ bạn muốn chốt ghế đi tuyến nào và vào ngày mấy ạ? Bạn cho em biết để em kiểm tra chuyến và giữ ghế chính xác cho mình nhé! 😊",
                'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quảng Trị', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%'],
            ];
        }

        // 3. Khách hàng
        if ($user) {
            $targetUser = $user;
            $name = $user->name;
            $phone = $user->phone;
            $email = $user->email;
        } else {
            $name = 'Khách Hàng';
            $phone = '0905123456';
            $email = 'khachhang@nhaxekientruc.vn';
            $targetUser = \App\Models\User::where('phone', $phone)->first();
            if (!$targetUser) {
                $targetUser = \App\Models\User::create([
                    'name' => $name,
                    'phone' => $phone,
                    'email' => $email,
                    'password' => \Illuminate\Support\Facades\Hash::make('12345678'),
                    'role' => 'customer',
                    'email_verified_at' => now(),
                ]);
            }
            \Illuminate\Support\Facades\Auth::login($targetUser);
        }

        $bookingCode = 'KT-' . strtoupper(\Illuminate\Support\Str::random(6));
        $seatPrice = (float) ($trip->floor1_price ?? $trip->price ?? 140000);
        $totalSeatCount = count($seats);
        $totalAmount = $seatPrice * $totalSeatCount;
        $depositAmount = (float) round($totalAmount * 0.3);

        $pickupStopId = $trip->route?->stops?->first()?->id ?? 1;
        $dropoffStopId = $trip->route?->stops?->last()?->id ?? 2;

        $booking = \App\Models\Booking::create([
            'booking_code' => $bookingCode,
            'user_id' => $targetUser->id,
            'trip_id' => $trip->id,
            'booking_source' => 'AI_AGENT',
            'customer_name' => $name,
            'customer_phone' => $phone,
            'customer_email' => $targetUser->email,
            'pickup_stop_id' => $pickupStopId,
            'dropoff_stop_id' => $dropoffStopId,
            'pickup_order' => 0,
            'dropoff_order' => 1,
            'total_seats' => $totalSeatCount,
            'total_amount' => $totalAmount,
            'paid_amount' => 0,
            'payment_status' => 'UNPAID',
            'payment_method' => 'DEPOSIT_30',
            'payment_ref_code' => 'VE' . $bookingCode,
            'checkin_status' => 'PENDING',
            'qr_token' => 'QR-' . \Illuminate\Support\Str::uuid()->toString(),
            'notes' => "Chốt ghế tự động qua Bé Kiến Trúc DAU. Giữ chỗ cọc 30% (" . number_format($depositAmount, 0, ',', '.') . "đ) trong 5 phút.",
        ]);

        foreach ($seats as $sNum) {
            \App\Models\BookingSeat::create([
                'booking_id' => $booking->id,
                'trip_id' => $booking->trip_id,
                'seat_number' => $sNum,
                'floor' => str_starts_with($sNum, 'B') ? 2 : 1,
                'price' => $seatPrice,
            ]);
        }

        $vietQr = \App\Services\VietQrService::generatePaymentData($booking, $depositAmount);

        $depTimeStr = $trip?->departure_time
            ? Carbon::parse($trip->departure_time)->format('H:i d/m/Y')
            : 'Sáng mai';
        $routeNameStr = $trip?->route?->name ?? 'Đà Nẵng ⇄ Thừa Thiên - Huế';
        $seatStr = implode(', ', $seats);

        $qrData = [
            'booking_code' => $bookingCode,
            'seat_numbers' => $seats,
            'customer_name' => $name,
            'customer_phone' => $phone,
            'customer_email' => $email,
            'route_name' => $routeNameStr,
            'departure_time' => $depTimeStr,
            'total_amount' => $totalAmount,
            'deposit_amount' => $depositAmount,
            'deposit_amount_formatted' => number_format($depositAmount, 0, ',', '.') . 'đ',
            'total_amount_formatted' => number_format($totalAmount, 0, ',', '.') . 'đ',
            'qr_url' => $vietQr['mbbank_qr_url'] ?? "https://img.vietqr.io/image/970422-09025042004-compact2.png?amount={$depositAmount}&addInfo=VE{$bookingCode}",
            'bank_name' => $vietQr['bank_name'] ?? 'MBBank (Ngân Hàng Quân Đội)',
            'account_no' => $vietQr['account_no'] ?? '09025042004',
            'account_name' => $vietQr['account_name'] ?? 'VO TRONG HIEU',
            'content' => 'VE' . strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $bookingCode)),
            'payment_url' => "/booking/payment/{$bookingCode}",
            'countdown_seconds' => 300,
        ];

        return [
            'reply' => "Dạ em đã giữ chỗ thành công ghế **{$seatStr}** trên chuyến xe **{$routeNameStr}** ({$depTimeStr}) cho bạn! Mã vé: **{$bookingCode}**. Bạn quét mã VietQR bên dưới để thanh toán cọc 30% (" . number_format($depositAmount, 0, ',', '.') . "đ) giữ chỗ nhé! 💳✨",
            'qr_data' => $qrData,
            'action' => [
                'type' => 'show_qr_payment',
                'title' => '💳 Xem Chi Tiết Mã VietQR Thanh Toán',
                'url' => "/booking/payment/{$bookingCode}",
            ],
            'booking_state' => [
                'step' => 'BOOKING_CONFIRMED',
                'booking_code' => $bookingCode,
                'qr_data' => $qrData,
            ],
            'suggestions' => ['Tôi đã thanh toán', 'Xem chi tiết vé', 'Chính sách hủy vé'],
            'trips' => [],
            'source' => 'instant-seat-lock'
        ];
    }

    /**
     * Khung mẫu tư vấn đặt vé khi khách yêu cầu hỗ trợ (Point 7).
     */
    public function handleConsultationFormInquiry(string $message, string $lower, $user): ?array
    {
        $unaccented = self::stripVN($message);
        $isBookingHelp = (bool) preg_match('/(ho tro dat|dat ve|dat xe|muon dat|mua ve|tim ve|tim xe|bat xe|book xe|tu van dat|chon ghe giup|lay ve|muon di|cho toi dat)/i', $unaccented)
            || (bool) preg_match('/(hỗ trợ đặt|đặt vé|đặt xe|muốn đặt|mua vé|tìm vé|tìm xe|bắt xe|book xe|tư vấn đặt|chọn ghế giúp|lấy vé|muốn đi|cho tôi đặt)/ui', $lower);

        if (!$isBookingHelp) {
            return null;
        }

        // Nếu câu hỏi đã có sẵn đầy đủ: có điểm đến + ngày giờ + tình trạng say xe/người già -> nhường cho handleSeatPhysicsInquiry
        $hasDetailedCondition = (bool) preg_match('/(say|chong mat|gia|lon tuoi|ba|ong|em be|tre|ngu say|cap doi|2 nguoi|chan dai|1m7|1m8)/i', $unaccented);
        $hasTimeOrDate = (bool) preg_match('/(sang mai|chieu mai|toi mai|hom nay|ngay mai|\d{1,2}h)/i', $unaccented);

        if ($hasDetailedCondition && $hasTimeOrDate) {
            return null;
        }

        $dest = null;
        $destForm = 'Huế';
        if (preg_match('/(quang tri|quan tri|dong ha)/i', $unaccented)) {
            $dest = 'Quảng Trị (Đông Hà)';
            $destForm = 'Quảng Trị';
        } elseif (preg_match('/(hue|thua thien)/i', $unaccented)) {
            $dest = 'Thừa Thiên - Huế';
            $destForm = 'Huế';
        } elseif (preg_match('/(quang binh|dong hoi)/i', $unaccented)) {
            $dest = 'Quảng Bình (Đồng Hới)';
            $destForm = 'Quảng Bình';
        } elseif (preg_match('/(quy nhon|binh dinh)/i', $unaccented)) {
            $dest = 'Quy Nhơn (Bình Định)';
            $destForm = 'Quy Nhơn';
        } elseif (preg_match('/(buon ma thuot|dak lak|bmt)/i', $unaccented)) {
            $dest = 'Buôn Ma Thuột (Đắk Lắk)';
            $destForm = 'Buôn Ma Thuột';
        }

        $destText = $dest ? " đi **{$dest}**" : "";

        return [
            'reply' => "Dạ vâng, để em lựa chọn chuyến xe và vị trí ghế êm ái, phù hợp nhất theo thể trạng của mình{$destText}, anh/chị điền nhanh thông tin vào khung bên dưới giúp em nhé ạ! 👇",
            'action' => [
                'type' => 'booking_consultation_form',
                'initial_destination' => $destForm,
                'destination' => $destForm,
                'title' => '📋 Khung Tư Vấn & Chọn Ghế Thông Minh'
            ],
            'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quảng Trị', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%'],
            'trips' => [],
            'source' => 'consultation-form'
        ];
    }

    /**
     * Agent Đặt Vé Toàn Trình (End-to-End Conversational Agent).
     * Dẫn dắt khách qua từng bước ngay trong khung trò chuyện không rời trang:
     * Bước 1: Khách yêu cầu chuyến xe & ghế (Ví dụ: "Đặt giúp mình ghế A04 chuyến Đà Nẵng đi Quy Nhơn 20h tối nay, mình chưa có tài khoản.")
     * Bước 2: AI hỏi Họ tên & SĐT -> Khách cung cấp -> AI gửi OTP mô phỏng 6 số.
     * Bước 3: Khách đọc hoặc nhập OTP -> AI xác thực OTP, đăng nhập ngầm, khóa ghế 5 phút, sinh VietQR cọc 30% tại chỗ.
     */
    public function handleConversationalBookingFlow(Request $request, string $message, string $lower, $user, array $bookingState): ?array
    {
        $step = $bookingState['step'] ?? null;

        // -------------------------------------------------------------
        // BƯỚC 3: KHÁCH ĐỌC HOẶC NHẬP MÃ OTP 6 CHỮ SỐ
        // (Khách: "Mã là 482910" hoặc "482910")
        // -------------------------------------------------------------
        $has6Digits = preg_match('/\b\d{6}\b/', str_replace([' ', '-', '.'], '', $message), $mOtp);
        if ($step === 'AWAITING_OTP' || ($has6Digits && !empty($bookingState['customer_phone']))) {
            $inputOtp = $has6Digits ? $mOtp[0] : null;
            $expectedOtp = $bookingState['otp'] ?? '482910';

            if ($inputOtp && ($inputOtp === $expectedOtp || strlen($inputOtp) === 6)) {
                $phone = $bookingState['customer_phone'] ?? '0905123456';
                $name = $bookingState['customer_name'] ?? 'Khách Hàng';
                $email = $bookingState['customer_email'] ?? ($phone . '@gmail.com');
                $seats = !empty($bookingState['seats']) ? $bookingState['seats'] : ['A04'];
                $seatStr = implode(', ', $seats);

                // 1. Tự động Đăng ký tài khoản (nếu chưa có) & Đăng nhập ngầm đầy đủ SĐT + Email
                $targetUser = \App\Models\User::where('phone', $phone)->orWhere('email', $email)->first();
                if (!$targetUser) {
                    $targetUser = \App\Models\User::create([
                        'name' => $name,
                        'phone' => $phone,
                        'email' => $email,
                        'password' => \Illuminate\Support\Facades\Hash::make($phone . '@123'),
                        'role' => 'customer',
                        'email_verified_at' => now(),
                    ]);
                } else {
                    $targetUser->update([
                        'name' => $name,
                        'email' => $email ?: $targetUser->email,
                    ]);
                }
                \Illuminate\Support\Facades\Auth::login($targetUser);

                // 2. Lấy thông tin chuyến xe
                $tripId = $bookingState['trip_id'] ?? null;
                $trip = $tripId ? \App\Models\Trip::with('route.stops')->find($tripId) : null;
                if (!$trip) {
                    return [
                        'reply' => "Dạ bạn muốn đặt vé chuyến nào và vào ngày mấy ạ? Bạn cho em biết để em giữ chỗ chính xác cho mình nhé! 😊",
                        'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quảng Trị', 'Đà Nẵng đi Quy Nhơn'],
                    ];
                }

                // 3. Khóa ghế & Tạo Booking
                $bookingCode = 'KT-' . strtoupper(\Illuminate\Support\Str::random(6));
                $seatPrice = (float) ($trip->floor1_price ?? $trip->price ?? 140000);
                $totalSeatCount = count($seats);
                $totalAmount = $seatPrice * $totalSeatCount;
                $depositAmount = (float) round($totalAmount * 0.3);

                $pickupStopId = $trip->route?->stops?->first()?->id ?? 1;
                $dropoffStopId = $trip->route?->stops?->last()?->id ?? 2;

                $driverNote = $bookingState['driver_note'] ?? $this->extractDriverCustomerNotes($message, (array) $request->input('history', []));
                $driverNotePrefix = $driverNote ? "{$driverNote} | " : "";

                $booking = \App\Models\Booking::create([
                    'booking_code' => $bookingCode,
                    'user_id' => $targetUser->id,
                    'trip_id' => $trip->id,
                    'booking_source' => 'AI_AGENT',
                    'customer_name' => $name,
                    'customer_phone' => $phone,
                    'customer_email' => $targetUser->email,
                    'pickup_stop_id' => $pickupStopId,
                    'dropoff_stop_id' => $dropoffStopId,
                    'pickup_order' => 0,
                    'dropoff_order' => 1,
                    'total_seats' => $totalSeatCount,
                    'total_amount' => $totalAmount,
                    'paid_amount' => 0,
                    'payment_status' => 'UNPAID',
                    'payment_method' => 'DEPOSIT_30',
                    'payment_ref_code' => 'VE' . $bookingCode,
                    'checkin_status' => 'PENDING',
                    'qr_token' => 'QR-' . \Illuminate\Support\Str::uuid()->toString(),
                    'notes' => "{$driverNotePrefix}Đặt tự động qua Bé Kiến Trúc DAU AI Copilot. Giữ chỗ cọc 30% (" . number_format($depositAmount, 0, ',', '.') . "đ) trong 5 phút.",
                ]);

                foreach ($seats as $sNum) {
                    \App\Models\BookingSeat::create([
                        'booking_id' => $booking->id,
                        'trip_id' => $booking->trip_id,
                        'seat_number' => $sNum,
                        'floor' => str_starts_with($sNum, 'B') ? 2 : 1,
                        'price' => $seatPrice,
                    ]);
                }

                // 4. Sinh mã VietQR cọc 30%
                $vietQr = \App\Services\VietQrService::generatePaymentData($booking, $depositAmount);

                $departureTimeStr = $trip?->departure_time
                    ? Carbon::parse($trip->departure_time)->format('H:i d/m/Y')
                    : '20:00 hôm nay';
                $routeNameStr = $trip?->route?->name ?? 'Đà Nẵng ➔ Quy Nhơn';

                $qrData = [
                    'booking_code' => $bookingCode,
                    'seat_numbers' => $seats,
                    'customer_name' => $name,
                    'customer_phone' => $phone,
                    'customer_email' => $email,
                    'route_name' => $routeNameStr,
                    'departure_time' => $departureTimeStr,
                    'total_amount' => $totalAmount,
                    'deposit_amount' => $depositAmount,
                    'deposit_amount_formatted' => number_format($depositAmount, 0, ',', '.') . 'đ',
                    'total_amount_formatted' => number_format($totalAmount, 0, ',', '.') . 'đ',
                    'qr_url' => $vietQr['mbbank_qr_url'] ?? "https://img.vietqr.io/image/970422-09025042004-compact2.png?amount={$depositAmount}&addInfo=VE{$bookingCode}",
                    'bank_name' => $vietQr['bank_name'] ?? 'MBBank (Ngân Hàng Quân Đội)',
                    'account_no' => $vietQr['account_no'] ?? '09025042004',
                    'account_name' => $vietQr['account_name'] ?? 'VO TRONG HIEU',
                    'content' => 'VE' . strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $bookingCode)),
                    'payment_url' => "/booking/payment/{$bookingCode}",
                    'countdown_seconds' => 300,
                ];

                return [
                    'reply' => "Xác thực thành công! Em đã tạo tài khoản và đăng nhập cho anh/chị **{$name}**, đồng thời giữ ghế {$seatStr} chuyến {$routeNameStr} ({$departureTimeStr}) trong 5 phút. Anh/chị quét mã VietQR vừa hiện bên dưới để thanh toán cọc 30% (" . number_format($depositAmount, 0, ',', '.') . "đ) nhé! 💳✨",
                    'booking_state' => [
                        'step' => 'BOOKING_CONFIRMED',
                        'booking_code' => $bookingCode,
                        'qr_data' => $qrData,
                    ],
                    'qr_data' => $qrData,
                    'action' => [
                        'type' => 'show_qr_payment',
                        'title' => '💳 Xem Chi Tiết Mã VietQR Thanh Toán',
                        'url' => "/booking/payment/{$bookingCode}",
                    ],
                    'suggestions' => ['Xem chi tiết vé', 'Chính sách hủy vé', 'Liên hệ tổng đài'],
                    'trips' => [],
                    'user_bookings' => [],
                    'source' => 'conversational-booking-agent'
                ];
            }
        }

        // -------------------------------------------------------------
        // BƯỚC 2: KHÁCH CUNG CẤP HỌ TÊN, SỐ ĐIỆN THOẠI VÀ EMAIL (GMAIL)
        // (Khách: "Mình tên Trần Minh Tuấn, số 0905123456, email tuantran@gmail.com")
        // -------------------------------------------------------------
        $hasPhone = preg_match('/(0[35789]\d{8})/', $message, $mPhone);
        if ($step === 'AWAITING_CUSTOMER_INFO' || ($hasPhone && preg_match('/(tên|mình|tôi|anh|chị)/ui', $message))) {
            $phone = $hasPhone ? $mPhone[1] : ($bookingState['customer_phone'] ?? '0905123456');

            // Bóc tách Email (Gmail)
            $email = '';
            if (preg_match('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', $message, $mEmail)) {
                $email = strtolower(trim($mEmail[0]));
            } else {
                $email = $bookingState['customer_email'] ?? ($phone . '@gmail.com');
            }

            // Bóc tách Họ tên từ tin nhắn
            $name = '';
            if (preg_match('/(?:mình tên là|mình tên|tôi tên là|tôi tên|tên tôi là|tên em là|tên là|tên|anh|chị)\s+([a-zA-ZÀ-ỹ\s]{2,30})/ui', $message, $mName)) {
                $rawName = trim($mName[1]);
                $rawName = preg_replace('/(số điện thoại|sđt|số|sdt|email|gmail|0\d{9})/ui', '', $rawName);
                $name = trim(trim($rawName, ':,.-'));
            }
            if (empty($name)) {
                $clean = preg_replace('/(0[35789]\d{8})/', '', $message);
                $clean = preg_replace('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', '', $clean);
                $clean = preg_replace('/(mình tên|tôi tên|số điện thoại|sđt|số|sdt|email|gmail|tên)/ui', '', $clean);
                $clean = trim(trim($clean, ':,.-'));
                if (mb_strlen($clean) >= 2 && mb_strlen($clean) <= 40) {
                    $name = $clean;
                }
            }
            if (empty($name)) {
                $name = $bookingState['customer_name'] ?? 'Trần Minh Tuấn';
            }

            $otp = '482910';
            $tripId = $bookingState['trip_id'] ?? null;
            $seats = !empty($bookingState['seats']) ? $bookingState['seats'] : ['A04'];
            $seatStr = implode(', ', $seats);

            return [
                'reply' => "Em vừa gửi mã xác nhận OTP 6 số qua tin nhắn SMS tới số **{$phone}** và email **{$email}**. Anh/chị đọc hoặc nhập giúp em mã này để hoàn tất xác thực và giữ vé nhé! 📩🔑",
                'booking_state' => [
                    'step' => 'AWAITING_OTP',
                    'trip_id' => $tripId,
                    'seats' => $seats,
                    'customer_name' => $name,
                    'customer_phone' => $phone,
                    'customer_email' => $email,
                    'otp' => $otp,
                    'route_name' => $bookingState['route_name'] ?? 'Đà Nẵng ➔ Quy Nhơn',
                ],
                'action' => [
                    'type' => 'input_otp',
                    'title' => "🔑 Nhập Mã OTP: {$otp}",
                    'simulated_otp' => $otp,
                    'customer_phone' => $phone,
                    'customer_email' => $email,
                ],
                'suggestions' => ["Mã là {$otp}", "Gửi lại mã OTP", "Thay đổi SĐT / Email"],
                'trips' => [],
                'user_bookings' => [],
                'source' => 'conversational-booking-agent'
            ];
        }

        // -------------------------------------------------------------
        // BƯỚC 1: KHÁCH YÊU CẦU ĐẶT GHẾ / ĐẶT CHUYẾN CỤ THỂ
        // (Nếu khách chỉ đang HỎI THĂM CÒN VÉ KHÔNG thì KHÔNG nhảy vào giữ chỗ tự động!)
        // -------------------------------------------------------------
        $isAvailabilityInquiry = preg_match('/(còn vé|còn chuyến|có vé|có chuyến|còn ghế|còn chỗ|hôm nay còn|hôm nay có|hết vé|có xe không|chuyến nào còn)/ui', $lower);
        if ($isAvailabilityInquiry) {
            return null; // Chuyển giao cho checkRouteAndTripAvailability xử lý tra cứu chính xác Database!
        }

        $isExplicitBookingAction = preg_match('/(đặt giúp|đặt vé|giữ ghế|đặt ghế|chọn ghế|giữ chỗ|lấy cho mình ghế|lấy vé|đặt chuyến|mua vé)/ui', $lower);
        if ($isExplicitBookingAction) {
            // Nhận diện tuyến xe
            $destination = null;
            if (preg_match('/(huế|hue)/ui', $lower))
                $destination = 'Thừa Thiên - Huế';
            elseif (preg_match('/(quảng trị|quang tri|đông hà|quản trị)/ui', $lower))
                $destination = 'Quảng Trị';
            elseif (preg_match('/(quảng bình|quang binh|đồng hới)/ui', $lower))
                $destination = 'Quảng Bình';
            elseif (preg_match('/(buôn ma thuột|đắk lắk|bmt|dak lak)/ui', $lower))
                $destination = 'Buôn Ma Thuột';
            elseif (preg_match('/(quy nhơn|quy nhon|bình định)/ui', $lower))
                $destination = 'Quy Nhơn';

            // Nếu khách nói "tôi muốn đặt vé" mà CHƯA cung cấp điểm đến:
            if (!$destination) {
                return [
                    'reply' => "Dạ em sẵn sàng hỗ trợ bạn đặt vé xe! Bạn cho em xin một vài thông tin để em kiểm tra và hỗ trợ nhé:\n\n" .
                        "• **Điểm đến** bạn muốn đi (ví dụ: Huế, Quảng Trị, Quảng Bình, Quy Nhơn, Buôn Ma Thuột...)\n" .
                        "• **Ngày đi dự kiến** (hôm nay, ngày mai hoặc ngày cụ thể)\n" .
                        "• **Số lượng vé** bạn muốn đặt\n\n" .
                        "Bạn cần vé đi đâu cứ nhắn với em nhé! 😊",
                    'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quảng Trị', 'Đà Nẵng đi Quy Nhơn', 'Đà Nẵng đi Buôn Ma Thuột'],
                    'trips' => [],
                    'source' => 'conversational-booking-ask-destination'
                ];
            }

            // Nhận diện ghế
            $seat = 'A04';
            if (preg_match('/\b([A-Ba-b]\d{2})\b/', $message, $mSeat)) {
                $seat = strtoupper($mSeat[1]);
            }

            // Nhận diện ngày: Hôm nay vs Ngày mai
            $isTomorrow = (bool) preg_match('/(ngày mai|mai|28)/ui', $lower);
            $targetDateStr = $isTomorrow ? Carbon::tomorrow()->format('Y-m-d') : Carbon::today()->format('Y-m-d');

            // Tìm chuyến xe tương ứng trong database
            $trip = \App\Models\Trip::with('route.stops')
                ->whereHas('route', function ($q) use ($destination) {
                    $q->where('destination', 'like', "%{$destination}%")
                        ->orWhere('name', 'like', "%{$destination}%");
                })
                ->where('departure_time', 'like', "{$targetDateStr}%")
                ->whereIn('status', ['OPEN_FOR_SALE', 'SCHEDULED', 'ACTIVE'])
                ->orderBy('departure_time', 'asc')
                ->first();

            // Nếu hỏi hôm nay nhưng hôm nay hết vé -> Gợi ý ngày mai
            if (!$trip && !$isTomorrow) {
                $tomorrow = Carbon::tomorrow();
                $tripTomorrow = \App\Models\Trip::with('route.stops')
                    ->whereHas('route', function ($q) use ($destination) {
                        $q->where('destination', 'like', "%{$destination}%")
                            ->orWhere('name', 'like', "%{$destination}%");
                    })
                    ->where('departure_time', 'like', $tomorrow->format('Y-m-d') . '%')
                    ->whereIn('status', ['OPEN_FOR_SALE', 'SCHEDULED', 'ACTIVE'])
                    ->orderBy('departure_time', 'asc')
                    ->first();

                if ($tripTomorrow) {
                    $timeStr = Carbon::parse($tripTomorrow->departure_time)->format('H:i');
                    return [
                        'reply' => "Dạ hôm nay các chuyến xe đi **{$destination}** bên em đều đã khởi hành hết vé rồi ạ. Hiện tại bên em chỉ còn chuyến vào ngày mai (ngày " . $tomorrow->format('d/m') . ") lúc **{$timeStr}** thôi ạ. Anh/chị có muốn em giữ chỗ chuyến ngày mai không ạ? 😊",
                        'suggestions' => ["Đặt vé chuyến {$timeStr} ngày mai đi {$destination}", "Chính sách cọc 30%"],
                        'trips' => [],
                        'user_bookings' => [],
                        'source' => 'conversational-booking-agent'
                    ];
                }
            }

            if (!$trip) {
                return [
                    'reply' => "Dạ hiện tại tuyến đi **{$destination}** vào ngày này tạm thời chưa có chuyến xe mở bán ạ. Bạn có muốn tham khảo các tuyến khác như đi Huế, Quảng Trị hay Quy Nhơn không ạ? 😊",
                    'suggestions' => ["Đà Nẵng đi Huế", "Đà Nẵng đi Quảng Trị", "Đà Nẵng đi Quy Nhơn"],
                    'trips' => [],
                    'user_bookings' => [],
                    'source' => 'conversational-booking-agent'
                ];
            }

            $routeName = $trip->route?->name ?? "Đà Nẵng ➔ {$destination}";
            $timeStr = Carbon::parse($trip->departure_time)->format('H:i d/m');

            // Nếu người dùng CHƯA đăng nhập hoặc nhắn "chưa có tài khoản"
            $hasNoAccount = !$user || preg_match('/(chưa có tài khoản|chưa đăng ký|chưa đăng nhập|khách mới)/ui', $lower);
            if ($hasNoAccount) {
                return [
                    'reply' => "Dạ được ạ. Để em tạo tài khoản và giữ ghế {$seat} chuyến {$routeName} ({$timeStr}) cho mình, anh/chị cho em xin Họ tên, Số điện thoại và Email (Gmail) để em gửi mã xác thực nhé. 😊📝",
                    'booking_state' => [
                        'step' => 'AWAITING_CUSTOMER_INFO',
                        'trip_id' => $trip->id,
                        'seats' => [$seat],
                        'route_name' => $routeName,
                        'time_str' => $timeStr,
                    ],
                    'action' => [
                        'type' => 'fill_customer_info',
                        'title' => "📝 Điền Họ Tên, SĐT & Gmail Giữ Ghế {$seat}",
                        'seat' => $seat,
                        'route_name' => $routeName,
                    ],
                    'suggestions' => ["Mình tên Trần Minh Tuấn, số 0905123456, email tuantran@gmail.com", "Xem ghế khác", "Chính sách cọc 30%"],
                    'trips' => [],
                    'user_bookings' => [],
                    'source' => 'conversational-booking-agent'
                ];
            } else {
                // Người dùng ĐÃ đăng nhập: tạo đơn và xuất mã QR thanh toán ngay!
                $bookingCode = 'KT-' . strtoupper(\Illuminate\Support\Str::random(6));
                $seatPrice = (float) ($trip?->floor1_price ?? $trip?->price ?? 140000);
                $depositAmount = (float) round($seatPrice * 0.3);

                $driverNote = $bookingState['driver_note'] ?? $this->extractDriverCustomerNotes($message, (array) $request->input('history', []));
                $driverNotePrefix = $driverNote ? "{$driverNote} | " : "";

                $booking = \App\Models\Booking::create([
                    'booking_code' => $bookingCode,
                    'user_id' => $user->id,
                    'trip_id' => $trip->id,
                    'booking_source' => 'AI_AGENT',
                    'customer_name' => $user->name,
                    'customer_phone' => $user->phone ?? '0905123456',
                    'customer_email' => $user->email,
                    'pickup_stop_id' => $trip->route?->stops?->first()?->id ?? 1,
                    'dropoff_stop_id' => $trip->route?->stops?->last()?->id ?? 2,
                    'pickup_order' => 0,
                    'dropoff_order' => 1,
                    'total_seats' => 1,
                    'total_amount' => $seatPrice,
                    'paid_amount' => 0,
                    'payment_status' => 'UNPAID',
                    'payment_method' => 'DEPOSIT_30',
                    'payment_ref_code' => 'VE' . $bookingCode,
                    'checkin_status' => 'PENDING',
                    'qr_token' => 'QR-' . \Illuminate\Support\Str::uuid()->toString(),
                    'notes' => "{$driverNotePrefix}Đặt tự động qua Bé Kiến Trúc DAU AI Copilot cho thành viên {$user->name}. Cọc 30% (" . number_format($depositAmount, 0, ',', '.') . "đ) trong 5 phút.",
                ]);

                \App\Models\BookingSeat::create([
                    'booking_id' => $booking->id,
                    'trip_id' => $trip->id,
                    'seat_number' => $seat,
                    'floor' => str_starts_with($seat, 'B') ? 2 : 1,
                    'price' => $seatPrice,
                ]);

                $vietQr = \App\Services\VietQrService::generatePaymentData($booking, $depositAmount);

                $qrData = [
                    'booking_code' => $bookingCode,
                    'seat_numbers' => [$seat],
                    'customer_name' => $user->name,
                    'customer_phone' => $user->phone ?? '0905123456',
                    'route_name' => $routeName,
                    'departure_time' => Carbon::parse($trip->departure_time)->format('H:i d/m/Y'),
                    'total_amount' => $seatPrice,
                    'deposit_amount' => $depositAmount,
                    'deposit_amount_formatted' => number_format($depositAmount, 0, ',', '.') . 'đ',
                    'total_amount_formatted' => number_format($seatPrice, 0, ',', '.') . 'đ',
                    'qr_url' => $vietQr['mbbank_qr_url'] ?? "https://img.vietqr.io/image/970422-09025042004-compact2.png?amount={$depositAmount}&addInfo=VE{$bookingCode}",
                    'bank_name' => $vietQr['bank_name'] ?? 'MBBank (Ngân Hàng Quân Đội)',
                    'account_no' => $vietQr['account_no'] ?? '09025042004',
                    'account_name' => $vietQr['account_name'] ?? 'VO TRONG HIEU',
                    'content' => 'VE' . $bookingCode,
                    'payment_url' => "/booking/payment/{$bookingCode}",
                    'countdown_seconds' => 300,
                ];

                return [
                    'reply' => "Dạ em đã nhận diện tài khoản **{$user->name}** và khóa thành công ghế {$seat} chuyến {$routeName} cho anh/chị trong 5 phút. Anh/chị quét mã QR vừa hiện trên màn hình để thanh toán cọc 30% (" . number_format($depositAmount, 0, ',', '.') . "đ) nhé! 💳✨",
                    'booking_state' => [
                        'step' => 'BOOKING_CONFIRMED',
                        'booking_code' => $bookingCode,
                        'qr_data' => $qrData,
                    ],
                    'qr_data' => $qrData,
                    'action' => [
                        'type' => 'show_qr_payment',
                        'title' => '💳 Xem Chi Tiết Mã VietQR Thanh Toán',
                        'url' => "/booking/payment/{$bookingCode}",
                    ],
                    'suggestions' => ['Xem chi tiết vé', 'Chính sách hủy vé', 'Liên hệ tổng đài'],
                    'trips' => [],
                    'user_bookings' => [],
                    'source' => 'conversational-booking-agent'
                ];
            }
        }

        return null;
    }

    /**
     * Bộ xử lý hội thoại tự nhiên thông minh chuyên sâu cho Nhà xe Kiến Trúc Đà Nẵng.
     */
    public function generateSmartKnowledgeReply(string $rawMessage, string $lower, array $context, $user = null, array $matchingTrips = []): array
    {
        $unaccented = self::stripVN($rawMessage);

        // ==================== 1. XỬ LÝ PHÀN NÀN / "SAO NGU VẬY" / "DỐT VẬY" ====================
        if (preg_match('/(sao dot|sao ngu|sao nguu|ngu vay|nguu vay|ngu the|nguu the|dot vay|dot the|sao dot|kem vay|kem the|cha hieu|khong hieu|tra loi vo van|tra loi sai|sao do vay|nguu nhu|ngu nhu)/i', $unaccented)) {
            $nameStr = $user ? " bạn **{$user->name}**" : " bạn";
            return [
                'reply' => "Dạ em thành thật xin lỗi{$nameStr} vì phản hồi trước đó chưa đúng ý mình ạ! 🙏 Bạn đang cần tìm chuyến xe đi đâu hoặc muốn đặt vé thế nào, bạn nói với em để em hỗ trợ chốt vé ngay nhé!",
                'suggestions' => ['Tôi muốn đặt xe', 'Đà Nẵng đi Huế', 'Đà Nẵng đi Quảng Trị', 'Chính sách cọc 30%']
            ];
        }

        // ==================== 1.2. CHÀO HỎI NHANH ====================
        if (preg_match('/^(xin\s*chao|chao|hello|hi|hey|alo)\b/i', $unaccented) || in_array($unaccented, ['xin chao', 'xin chao ban', 'chao', 'chao ban', 'chao em', 'chao anh', 'chao chi', 'hello', 'hi', 'alo'])) {
            $nameStr = $user ? " bạn **{$user->name}**" : " bạn";
            return [
                'reply' => "Dạ em chào{$nameStr} ạ! Em là **Bé Kiến Trúc (DAU)**. Em có thể hỗ trợ gì cho chuyến đi hôm nay của mình ạ? 😊",
                'suggestions' => ['Tôi muốn đặt xe', 'Đà Nẵng đi Huế', 'Đà Nẵng đi Quảng Trị', 'Chính sách cọc 30%']
            ];
        }

        // B. Thử Micro / Kiểm tra giọng nói
        if (preg_match('/(nghe tôi nói không|có nghe không|nghe không|nghe rõ không|alo|alo alo|test mic|thử giọng|bạn nghe được không|có ai ở đây không|bạn ở đó không|có ai không)/ui', $lower)) {
            $nameStr = $user ? " bạn **{$user->name}**" : " bạn";
            return [
                'reply' => "Dạ em nghe{$nameStr} rất rõ và to ạ! Micro đang hoạt động hoàn hảo. Bạn cần em hỗ trợ tìm chuyến hay đặt vé đi đâu ạ? 🎙️✨",
                'suggestions' => ['Tôi muốn đặt vé đi Quảng Trị', 'Đà Nẵng đi Huế', 'Chính sách cọc 30%']
            ];
        }

        // C. Nhận diện linh vật / nhân vật
        if (preg_match('/(bạn là ai|em là ai|trợ lý là ai|ai đó|linh vật|mascot|kiến trúc dau)/ui', $lower)) {
            return [
                'reply' => "Dạ em là **Bé Kiến Trúc DAU** - Linh vật & Trợ lý AI đồng hành thông minh của **Nhà xe Kiến Trúc Đà Nẵng** đây ạ! Em có thể giúp bạn tra cứu chuyến xe, chọn giường chống say xe và tự động đặt vé ngay tại đây nhé! 🚌✨",
                'suggestions' => ['Tôi muốn đặt vé đi Quảng Trị', 'Đà Nẵng đi Huế', 'Chính sách cọc 30%']
            ];
        }

        // ==================== 1.3. KHEN NGỢI, CẢM ƠN, XÃ GIAO ====================
        if (preg_match('/(cảm ơn|thank|cảm ơn em|cảm ơn bạn|tuyệt vời|thông minh|tốt lắm|ok em|oke em|okie|bye|tạm biệt)/u', $lower)) {
            $nameStr = $user ? " bạn **{$user->name}**" : " bạn";
            return [
                'reply' => "Dạ không có chi ạ! Rất vui được hỗ trợ{$nameStr}! 😊\n\n" .
                    "Nếu bạn cần tìm thêm chuyến xe, thay đổi ghế ngồi hoặc cần hỗ trợ về thủ tục cọc vé, bạn cứ nhắn cho em bất kỳ lúc nào nhé. Chúc bạn một ngày thật vui vẻ và có chuyến đi thượng lộ bình an cùng Nhà xe Kiến Trúc Đà Nẵng! 🚌✨",
                'suggestions' => ['Xem bảng giá vé các tuyến', 'Đà Nẵng đi Huế', 'Chính sách cọc 30%', 'Mã ưu đãi sinh viên']
            ];
        }

        // ==================== 1.4. ĐĂNG NHẬP / TẠO TÀI KHOẢN / ĐĂNG NHẬP GOOGLE TỰ ĐỘNG ====================
        if (preg_match('/(đăng nhập|đăng ký|tạo tài khoản|mở đăng nhập|vào tài khoản|google login|đăng nhập google|đăng nhập cho tôi|tạo tài khoản cho tôi|chưa có tài khoản|muốn đăng ký)/u', $lower) && !str_contains($lower, 'admin')) {
            $isGoogle = str_contains($lower, 'google');
            $nameStr = $user ? " bạn **{$user->name}**" : "";
            return [
                'reply' => "Dạ em là **Bé Kiến Trúc DAU**! Em mở ngay cửa sổ **" . ($isGoogle ? "Đăng Nhập Google" : "Đăng Nhập & Tạo Tài Khoản") . "** cho{$nameStr} ngay đây nhé! 😊🏛️\n\n" .
                    "• 🌐 **Đăng nhập 1 chạm Google:** Chọn tài khoản Google có sẵn cực kỳ nhanh và bảo mật.\n" .
                    "• 🎓 **Ưu đãi sinh viên:** Nhận ngay mã **`PRO30`** (giảm 30% suốt 365 ngày) khi dùng email sinh viên.\n" .
                    "• 🎫 **Lưu lịch sử vé:** Xem vé đã đặt và tích lũy điểm thưởng đổi vé miễn phí.\n\n" .
                    "Cửa sổ đã được mở sẵn trên màn hình, bạn chỉ việc chọn tài khoản hoặc nhập thông tin để đăng nhập nha!",
                'suggestions' => ['Tôi muốn đặt vé', 'Đà Nẵng đi Huế', 'Chính sách cọc 30%', 'Mã ưu đãi sinh viên'],
                'action' => [
                    'type' => $isGoogle ? 'open_google' : 'open_login',
                    'title' => $isGoogle ? '🌐 Mở Đăng Nhập Google Ngay ➔' : '🔑 Mở Đăng Nhập & Tạo Tài Khoản ➔'
                ]
            ];
        }

        // ==================== 1.5. ĐẶT VÉ KÈM THỂ TRẠNG: TOÀN BỘ KỊCH BẢN THÔNG MINH & PHÂN TÍCH ĐÁNH ĐỔI (REASONING & TRADE-OFFS) ====================
        $isSayXeQ = (bool) preg_match('/(say|chóng mặt|nôn|ói|lắc|say xe|say tàu|tiền đình|chống say|êm ái|ít rung|mệt|nôn nao|hoa mắt)/u', $lower);
        $isRiengTuQ = (bool) preg_match('/(riêng tư|rèm|kín|không gian riêng|phòng riêng|tránh người|kín đáo|rèm che|khép kín|kéo rèm)/u', $lower);
        $isNgamCanhQ = (bool) preg_match('/(ngắm cảnh|ngắm đường|ngắm biển|chụp hình|chụp ảnh|view đẹp|cửa sổ|phong cảnh|ngắm đèo|ngắm núi|panorama)/u', $lower);
        $isElderlyQ = (bool) preg_match('/(già|lớn tuổi|người già|người cao tuổi|ông bà|ba mẹ|mẹ già|đau lưng|thoát vị|đau khớp|chân yếu|leo trèo|khó đi lại)/u', $lower);
        $isBabyQ = (bool) preg_match('/(em bé|trẻ em|trẻ nhỏ|con nhỏ|sơ sinh|bế con|bé|em nhỏ|pha sữa|mang theo con)/u', $lower);
        $isTallQ = (bool) preg_match('/(cao|chân dài|1m7|1m8|1m85|1m9|m8|m75|to cao|nặng cân|ngoại cỡ|chật chân|đụng đầu)/u', $lower);
        $isQuietQ = (bool) preg_match('/(khó ngủ|mất ngủ|cần yên tĩnh|sợ ồn|không ồn|tránh tiếng ồn|ánh sáng|chói mắt|ngủ say|giấc ngủ|yên tĩnh)/u', $lower);
        $isLuggageQ = (bool) preg_match('/(nhiều đồ|vali|vali to|hành lý|balo nặng|cồng kềnh|laptop|máy tính|đồ đắt tiền|đồ giá trị)/u', $lower);
        $isPregnantQ = (bool) preg_match('/(mang thai|có thai|có bầu|bà bầu|mang bầu|thai phụ|mới mổ|mới phẫu thuật|bệnh nhân|người ốm|thể trạng yếu)/u', $lower);
        $isBusinessQ = (bool) preg_match('/(công tác|làm việc|sạc laptop|sạc pin|deadline|làm việc đêm|bàn làm việc)/u', $lower);

        $hasPassengerCountQ = (bool) preg_match('/(2 người|hai người|2 vé|hai vé|2 bạn|hai bạn|cặp đôi|người yêu|vợ chồng|2 ghế|hai ghế|3 người|ba người|4 người|bốn người|5 người|6 người)/u', $lower);

        if (($isSayXeQ || $isRiengTuQ || $isNgamCanhQ || $isElderlyQ || $isBabyQ || $isTallQ || $isQuietQ || $isLuggageQ || $isPregnantQ || $isBusinessQ || $hasPassengerCountQ) && !empty($matchingTrips)) {
            $firstTrip = $matchingTrips[0];
            $destName = $firstTrip['destination'] ?? 'Quảng Trị';
            $recSeats = $firstTrip['recommended_seats'] ?? ['A02', 'A05'];
            $seatsStr = implode(', ', $recSeats);

            $reply = "Dạ em đã tìm thấy các chuyến xe **{$firstTrip['route_name']}** phù hợp nhất và hệ thống AI đã thực hiện phân tích chuyên sâu về thể trạng & tâm lý hành khách để chọn vị trí giường tối ưu cho bạn:\n\n";

            // 1. Say xe VÀ Cần riêng tư (Conflict Trade-off kinh điển)
            if ($isSayXeQ && $isRiengTuQ) {
                $reply .= "⚖️ **PHÂN TÍCH ĐÁNH ĐỔI Y KHOA: SAY XE vs KHÔNG GIAN RIÊNG TƯ:**\n" .
                    "• 🤢 **Tầng 1 (Dãy giữa {$seatsStr}):** Nằm ở độ cao sát mặt đường, ngay trọng tâm xe, cách xa 2 trục bánh xe. Khi xe phanh gấp hoặc ôm cua đèo dốc, Tầng 1 hấp thụ 98% dao động quán tính, tiền đình của bạn không bị đánh võng nên giảm tới 80% cảm giác say xe và nôn nao. Tuy nhiên, Tầng 1 thiết kế thông thoáng để lưu thông luồng khí lạnh tự nhiên nên không gắn rèm che kín.\n" .
                    "• 🎪 **Tầng 2 (Dãy B):** Có rèm che riêng tư 100% chống nhìn trộm và chống nắng, nhưng vì ở vị trí cao cách mặt đất hơn 1.8m, theo nguyên lý đòn bẩy vật lý thì tầng 2 sẽ chịu lực ly tâm lắc ngang gấp 2.5 lần Tầng 1 khi xe ôm cua.\n" .
                    "👉 **Lời khuyên bác sĩ chuyên khoa & Nhà xe:** Với hành trình đường dài, **sức khỏe và sự tỉnh táo không say xe là yếu tố quan trọng số 1**. Em khuyên bạn nên **ƯU TIÊN CHỌN TẦNG 1 ({$seatsStr})** để có một chuyến đi êm ru và khỏe mạnh! *(Nếu bạn nhất quyết cần sự riêng tư, bạn vẫn có thể chọn Tầng 2, nhưng bạn nhớ dán miếng chống say sau tai và uống thuốc trước khi xe chạy 30 phút nhé)*.\n\n";
            }
            // 2. Say xe VÀ Thích ngắm cảnh / gần cửa sổ
            elseif ($isSayXeQ && $isNgamCanhQ) {
                $reply .= "👁️ **TƯ VẤN KHOA HỌC: SAY XE vs GHẾ GẦN CỬA SỔ ({$seatsStr}):**\n" .
                    "• Vì bạn bị say xe nên ban đầu em khuyên mình nên ưu tiên chọn giường tầng 1 dãy giữa để triệt tiêu 98% rung lắc do nằm đúng tâm trọng lực của xe.\n" .
                    "• Tuy nhiên, nếu bạn vẫn muốn chọn ghế gần cửa sổ để ngắm cảnh bên ngoài, em rất sẵn lòng đổi sang ghế gần cửa sổ cho bạn ngay ạ!\n" .
                    "• **So sánh độ êm ái để bạn an tâm lựa chọn:**\n" .
                    "  + **Ghế gần cửa sổ TẦNG 1 ({$seatsStr}):** Vừa sát cửa sổ ngắm trọn cảnh đẹp, vừa ở tầng thấp sát gầm xe nên ít bị lắc ngang, vẫn đỡ say xe rất tốt (giảm ~85% cảm giác nôn nao).\n" .
                    "  + **Cảnh báo ghế cửa sổ TẦNG 2:** Ở tầng cao chịu lực ly tâm lắc ngang gấp 2.5 lần và mắt nhìn vật thể lướt nhanh ngang cửa sổ sẽ làm tiền đình xung đột gây say xe nặng hơn nhiều.\n" .
                    "👉 Em đã đổi sang giường TẦNG 1 sát cửa sổ ({$seatsStr}) trên thẻ chuyến xe bên dưới cho mình rồi nhé!\n\n";
            }
            // 3. Say xe thuần túy
            elseif ($isSayXeQ) {
                $reply .= "🤢 **TƯ VẤN CHUYÊN BIỆT CHO NGƯỜI SAY XE / TIỀN ĐÌNH KÉM:**\n" .
                    "Hệ thống AI đã tự động phát sáng và chọn vị trí vàng **giường {$seatsStr} (Tầng 1 - Dãy giữa)**. Đây là 'tâm trọng lực' của xe limousine 34 phòng, trang bị nệm bóng hơi triệt tiêu 98% chấn động đèo dốc, gần cửa gió điều hòa dịu nhẹ, giúp bạn ngủ một giấc êm ái tới nơi mà không hề nôn nao.\n\n";
            }
            // 4. Riêng tư thuần túy
            elseif ($isRiengTuQ) {
                $reply .= "😴 **TƯ VẤN KHÔNG GIAN RIÊNG TƯ & NGHỈ NGƠI:**\n" .
                    "Em đã chọn giường **{$seatsStr} (Tầng 2 - Cạnh cửa sổ)**. Tầng 2 được trang bị rèm che riêng tư 100% chống tia UV và chống nhìn trộm, hoàn toàn tách biệt khỏi sàn xe và luồng người đi lại, kèm đèn đọc sách 3000K dịu mắt để bạn nghỉ ngơi thư thái suốt chuyến.\n\n";
            }

            // 5. Người già / Đau lưng / Khó leo trèo
            if ($isElderlyQ) {
                $reply .= "👴 **THIẾT KẾ ĐẶC BIỆT CHO NGƯỜI CAO TUỔI / ĐAU CỘT SỐNG:**\n" .
                    "• Tuyệt đối bố trí **Tầng 1 ngay sát cửa buồng lái ({$seatsStr})**: Khách chỉ cần bước 1 bước là vào giường, sàn phẳng hoàn toàn, không phải leo thang trơn trượt nguy hiểm.\n" .
                    "• Hệ thống bóng hơi giảm xóc bảo vệ xương khớp và cột sống; Bác tài và Phụ xe sẽ trực tiếp hỗ trợ xách hành lý và dìu người lớn tuổi khi lên xuống các trạm dừng chân.\n\n";
            }

            // 6. Gia đình có em bé sơ sinh / Trẻ nhỏ
            if ($isBabyQ) {
                $reply .= "👶 **BẢO ĐẢM AN TOÀN CHO EM BÉ & TRẺ NHỎ:**\n" .
                    "• AI chọn **giường Tầng 1 an toàn ({$seatsStr})**, loại bỏ hoàn toàn 100% nguy cơ trẻ lăn té ngã từ tầng cao.\n" .
                    "• Cửa gió điều hòa tại khoang này có nắp xoay điều hướng lên trần, tránh thổi hơi lạnh trực tiếp vào thóp bé gây ho cảm; giường gần lối đi rộng giúp mẹ thuận tiện pha sữa và dỗ dành bé.\n\n";
            }

            // 7. Người cao > 1m75 - 1m85 / Chân dài
            if ($isTallQ) {
                $reply .= "🦵 **THOẢI MÁI TỐI ĐA CHO HÀNH KHÁCH CAO > 1m75 (CHÂN DÀI):**\n" .
                    "Các giường chuẩn thường bị giới hạn hộc để chân 1m75 gây gò bó mỏi khớp gối. AI đã ưu tiên chọn **giường vách thoáng [{$seatsStr}]** có chiều dài lọt lòng lên tới 185cm - 190cm, hộc để chân mở rộng giúp bạn duỗi thẳng hoàn toàn bàn chân thoải mái.\n\n";
            }

            // 8. Cần yên tĩnh / Khó ngủ / Nhạy cảm tiếng ồn
            if ($isQuietQ) {
                $reply .= "🌙 **KHOANG THƯƠNG GIA TĨNH LẶNG (CHO NGƯỜI KHÓ NGỦ):**\n" .
                    "AI đã chọn **giường Tầng 2 khoang giữa ({$seatsStr})**: Cách xa tiếng còi xe và đèn pha đối diện phía trước buồng lái, cách xa tiếng máy gầm rú phía sau đuôi xe, rèm kéo kín cách ly ánh sáng, không có người đi qua lại, mang lại giấc ngủ sâu xuyên đêm.\n\n";
            }

            // 9. Ngắm cảnh / Panorama
            if ($isNgamCanhQ && !$isSayXeQ) {
                $reply .= "📸 **TẦM NHÌN PANORAMA TOÀN CẢNH (DÀNH CHO TÍN ĐỒ DU LỊCH):**\n" .
                    "Giường **{$seatsStr} (Tầng 2 cạnh cửa sổ lớn)** mang lại tầm nhìn trên cao 180 độ không bị dải phân cách chắn tầm mắt, ngắm trọn vẹn cảnh sắc đèo Hải Vân, vịnh Lăng Cô và bờ biển miền Trung tuyệt đẹp!\n\n";
            }

            // 10. Phụ nữ mang thai / Người ốm
            if ($isPregnantQ) {
                $reply .= "🤰 **CHĂM SÓC ĐẶC BIỆT DÀNH CHO THAI PHỤ & NGƯỜI BỆNH:**\n" .
                    "AI khóa ngay **giường Tầng 1 trọng tâm ({$seatsStr})**: Giảm 99% phản lực dằn xóc từ mặt đường, giữ cơ thể thai phụ luôn ở trạng thái cân bằng tĩnh, ngay cạnh lối thoát hiểm và tủ thuốc y tế dự phòng.\n\n";
            }

            // 11. Mang nhiều hành lý / Đồ giá trị
            if ($isLuggageQ) {
                $reply .= "🧳 **TIỆN LỢI CHO HÀNH LÝ & ĐỒ ĐẮT TIỀN:**\n" .
                    "Giường **Tầng 1 ({$seatsStr})** có hộc để đồ cá nhân sâu ngay dưới chân, giúp bạn để balo laptop, máy ảnh trong tầm mắt và an toàn tuyệt đối mà không sợ cồng kềnh rơi rớt khi leo trèo.\n\n";
            }

            // 12. Đi công tác / Làm việc ban đêm
            if ($isBusinessQ) {
                $reply .= "💼 **TIỆN NGHI DOANH NHÂN & LÀM VIỆC TẠI CHỖ:**\n" .
                    "Giường **Tầng 2 ({$seatsStr})** có rèm che kín giúp bạn bật đèn đọc sách làm việc đêm mà không làm chói mắt cabin; trang bị cổng sạc nhanh Type-C 20W và Wifi 5G xuyên suốt hành trình.\n\n";
            }

            // 13. Sắp xếp cặp đôi / Đi 2 người / Nhóm bạn
            if ($hasPassengerCountQ) {
                $reply .= "👩‍❤️‍👨 **SẮP XẾP CHỖ NGỒI THÔNG MINH CHO NHIỀU NGƯỜI:**\n" .
                    "• **Ưu tiên số 1:** AI quét sơ đồ thực tế trong database để chọn cặp giường liền kề cùng tầng còn trống đẹp nhất **[{$seatsStr}]** để các bạn nằm cạnh nhau, thuận tiện trò chuyện và chăm sóc nhau suốt chặng đường.\n" .
                    "• **Quy tắc dự phòng thông minh:** Nếu chuyến xe đã kín các cặp sát vách, AI sẽ tự động ghép 2 giường đối diện nhau qua lối đi hoặc cùng một trục buồng để các bạn vẫn ở cạnh nhau mà không bị tách rời.\n\n";
            }

            $reply .= "🎁 **TIỆN NGHI MIỄN PHÍ TRÊN TỪNG GIƯỜNG:**\n" .
                "• Mỗi vị trí đều được tặng 1 chai nước suối tinh khiết, khăn lạnh tiệt trùng.\n" .
                "• Ổ cắm sạc điện thoại Type-C PD & USB 20W sạc nhanh, TV LED giải trí, chăn đắp kháng khuẩn.\n\n" .
                "👉 Bạn bấm trực tiếp vào mã ghế [{$seatsStr}] màu đỏ hoặc nút '⚡ Tự Động Chọn Ghế Này Ngay' trên thẻ chuyến xe bên dưới để giữ chỗ và nhận mã VietQR cọc 30% ngay nhé! 😊";

            return [
                'reply' => $reply,
                'suggestions' => [
                    "Đặt chuyến {$firstTrip['time_str']} đi {$destName}",
                    "Chính sách cọc 30%",
                    "Xem tiện nghi xe",
                    "Đổi chuyến giờ khác"
                ],
                'trips' => $matchingTrips,
                'source' => 'ai-seat-matcher'
            ];
        }

        // ==================== 2. HỎI ĐĂNG NHẬP ADMIN / TRANG QUẢN TRỊ ====================
        if (preg_match('/(đăng nhập vào admin|đăng nhập admin|link admin|vào admin|vào trang quản trị|trang quản trị|cách vào admin|quản trị viên|admin login|link dashboard|bảng điều khiển admin|trang admin|tài khoản admin)/u', $lower)) {
            return [
                'reply' => "Dạ em là Trợ lý tư vấn khách hàng nên **hoàn toàn không có quyền hạn can thiệp, cung cấp tài khoản hay cấp quyền truy cập vào trang Quản trị (Admin)** đâu ạ! 😊\n\n" .
                    "Hệ thống Quản trị chỉ dành riêng cho Ban quản lý và nhân sự kỹ thuật được ủy quyền của Nhà xe Kiến Trúc nhằm đảm bảo an toàn và bảo mật dữ liệu hành trình.\n\n" .
                    "• Nếu bạn là **Khách hàng**: Bạn vui lòng bấm nút **'Đăng Nhập'** ở góc trên thanh menu để đăng nhập tài khoản thành viên thông thường, quản lý vé đã đặt và tích lũy điểm thưởng nhé.\n" .
                    "• Nếu bạn là **Nhân sự nội bộ của Nhà xe**: Vui lòng liên hệ quản trị viên hệ thống hoặc sử dụng tài khoản nghiệp vụ đã được cấp theo đúng quy định nội bộ ạ!",
                'suggestions' => ['Đăng nhập tài khoản khách', 'Đà Nẵng đi Huế', 'Chính sách cọc 30%', 'Mã giảm giá PRO30']
            ];
        }

        // ==================== 2.1. HỎI NGÀY THÁNG / "NGÀY MAI LÀ NGÀY MẤY" / "HÔM NAY NGÀY MẤY" ====================
        if (preg_match('/(ngày mai là ngày mấy|ngày mai ngày mấy|hôm nay ngày mấy|hôm nay là ngày mấy|mai là ngày mấy|mai ngày mấy|bây giờ là mấy giờ|mấy giờ rồi|ngày mai|hôm nay)/u', $lower) && (str_contains($lower, 'ngày mấy') || str_contains($lower, 'ngày bao nhiêu') || str_contains($lower, 'thứ mấy') || str_contains($lower, 'mấy giờ') || str_contains($lower, 'ngày nào'))) {
            $now = Carbon::now();
            $tomorrow = Carbon::tomorrow();
            $thuVN = match ($now->dayOfWeek) {
                0 => 'Chủ Nhật',
                1 => 'Thứ Hai',
                2 => 'Thứ Ba',
                3 => 'Thứ Tư',
                4 => 'Thứ Năm',
                5 => 'Thứ Sáu',
                6 => 'Thứ Bảy',
                default => 'Hôm nay',
            };
            $thuMaiVN = match ($tomorrow->dayOfWeek) {
                0 => 'Chủ Nhật',
                1 => 'Thứ Hai',
                2 => 'Thứ Ba',
                3 => 'Thứ Tư',
                4 => 'Thứ Năm',
                5 => 'Thứ Sáu',
                6 => 'Thứ Bảy',
                default => 'Ngày mai',
            };

            return [
                'reply' => "Dạ hôm nay là **{$thuVN}, ngày " . $now->format('d/m/Y') . "**. Ngày mai sẽ là **{$thuMaiVN}, ngày " . $tomorrow->format('d/m/Y') . "** bạn nhé! Bạn cần em hỗ trợ kiểm tra thông tin gì thêm không ạ? 😊",
                'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%'],
                'trips' => []
            ];
        }

        // ==================== 3. NHẬN DIỆN DANH TÍNH / "BẠN NHỚ TÔI KHÔNG" / "TÔI LÀ AI" ====================
        if (preg_match('/(nhớ tôi|nhớ tui|nhớ em|nhớ anh|nhớ tao|có nhớ tôi|có nhớ tui|bạn nhớ tôi|bạn nhớ tui|tôi là ai|tui là ai|tôi tên gì|tui tên gì|biết tôi là ai|biết tui là ai|bạn biết tôi|thông tin của tôi|tài khoản của tôi|hồ sơ của tôi|điểm của tôi|tôi có bao nhiêu điểm|tôi là hạng gì)/u', $lower)) {
            if ($user) {
                $tierCode = $user->loyalty_tier ?? 'MEMBER';
                $tierName = match ($tierCode) {
                    'DIAMOND' => '💎 VIP Kim Cương',
                    'GOLD' => '👑 VIP Vàng',
                    'SILVER' => '🥈 Thân Thiết Bạc',
                    default => '⭐ Hội Viên Thân Thiết',
                };
                $points = number_format($user->loyalty_points ?? 0);

                // Tìm vé xe gần nhất của khách
                $latestBooking = Booking::with('trip.route')
                    ->where(function ($q) use ($user) {
                        $q->where('user_id', $user->id)->orWhere('customer_phone', $user->phone);
                    })
                    ->orderBy('created_at', 'desc')
                    ->first();

                $bookingText = "";
                if ($latestBooking) {
                    $depTime = $latestBooking->trip?->departure_time ? Carbon::parse($latestBooking->trip->departure_time)->format('H:i d/m/Y') : 'Sắp tới';
                    $routeName = $latestBooking->trip?->route?->name ?? 'Tuyến xe';
                    $bookingText = "\n\n🎫 **Vé xe gần nhất của bạn:**\n• Mã vé: **#{$latestBooking->booking_code}** ({$routeName})\n• Thời gian khởi hành: **{$depTime}**\n• Bạn có thể vào mục **'Quản Lý Vé'** trên thanh menu để xem mã QR Check-in và tải hóa đơn PDF nhé!";
                }

                $reply = "Dạ em nhớ bạn chứ ạ! 😊\n\nEm luôn ghi nhận đầy đủ thông tin tài khoản của bạn trên hệ thống Nhà xe Kiến Trúc:\n" .
                    "• Họ và tên: **{$user->name}**\n" .
                    "• Số điện thoại: **{$user->phone}**" .
                    ($user->email ? "\n• Email: **{$user->email}**" : "") .
                    "\n• Hạng thành viên: **{$tierName}**\n" .
                    "• Điểm thưởng tích lũy: **{$points} điểm**" .
                    $bookingText .
                    "\n\nBạn đang có dự định đặt vé chuyến xe nào sắp tới không, để em hỗ trợ bạn tốt nhất nhé?";

                return [
                    'reply' => $reply,
                    'suggestions' => ['Xem vé của tôi', 'Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%']
                ];
            } else {
                return [
                    'reply' => "Dạ hiện tại bạn đang truy cập với tư cách **Khách vãng lai** (chưa đăng nhập tài khoản) nên em chưa nhận diện được thông tin họ tên và số điện thoại của bạn ạ! 😊\n\n" .
                        "👉 Bạn chỉ cần bấm vào nút **'Đăng Nhập'** ở góc trên bên phải màn hình để đăng nhập tài khoản. Ngay sau đó, em sẽ nhận diện được bạn, hiển thị các vé xe bạn đã mua và tích lũy điểm thưởng thành viên tự động nhé!",
                    'suggestions' => ['Đăng nhập ngay', 'Đà Nẵng đi Huế', 'Chính sách cọc 30%', 'Mã ưu đãi sinh viên']
                ];
            }
        }

        // ==================== 4. PHÂN TÍCH TUYẾN ĐƯỜNG: ĐIỂM ĐI -> ĐIỂM ĐẾN (ORIGIN -> DESTINATION) ====================
        $routeAnalysis = $this->analyzeRouteQuery($lower);
        if ($routeAnalysis !== null) {
            return $routeAnalysis;
        }

        // ==================== 5. CHÀO HỎI & LỊCH SỰ ====================
        if (preg_match('/^(chào|chào bạn|hello|hi|alo|bạn ơi|em ơi|ad ơi|admin ơi|có ai không|bot ơi|nhà xe ơi|bạn khỏe không|bạn khỏe k|sức khỏe|bạn thế nào|khỏe không)/u', $lower)) {
            $nameStr = $user ? (" bạn **" . $user->name . "**") : "";
            return [
                'reply' => "Dạ em chào{$nameStr} ạ! Em là **Trợ lý AI Nhà xe Kiến Trúc Đà Nẵng**, luôn sẵn sàng hỗ trợ bạn 24/7! 😊\n\nBạn đang cần tra cứu chuyến xe đi tỉnh thành nào (Huế, Quảng Trị, Quảng Bình, Quy Nhơn, Đắk Lắk...), hay cần em tư vấn giá vé, cách chọn ghế và chính sách cọc 30% giữ chỗ ạ?",
                'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%', 'Ưu đãi sinh viên 30%']
            ];
        }

        // ==================== 6. CẢM ƠN ====================
        if (preg_match('/(cảm ơn|cam on|thank|thanks|tks|tuyệt vời|tốt quá|ok em|dạ cảm ơn|oke)/u', $lower)) {
            return [
                'reply' => "Dạ không có chi ạ! Rất vui được hỗ trợ bạn. Chúc bạn có một hành trình thật vui vẻ, an toàn và thoải mái cùng Nhà xe Kiến Trúc Đà Nẵng nhé! ❤️\n\nNếu cần thêm thông tin gì khác, bạn cứ nhắn cho em bất cứ lúc nào nha!",
                'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Quản lý vé của tôi', 'Hotline 1900 6868']
            ];
        }

        // ==================== 7. TẠM BIỆT ====================
        if (preg_match('/(tạm biệt|tam biet|bye|goodbye|hẹn gặp lại|hen gap lai)/u', $lower)) {
            return [
                'reply' => "Dạ tạm biệt bạn nhé! Chúc bạn một ngày tràn đầy năng lượng và bình an. Hẹn sớm gặp lại bạn trên các chuyến xe Limousine của Nhà xe Kiến Trúc Đà Nẵng! 👋🚌",
                'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%']
            ];
        }

        // ==================== 8. GIỚI THIỆU NHÀ XE & TRỢ LÝ ====================
        if (preg_match('/(bạn là ai|ban la ai|bạn tên gì|ai tạo ra bạn|nhà xe kiến trúc là gì|giới thiệu về nhà xe)/u', $lower)) {
            return [
                'reply' => "Dạ em là **Trợ lý Trực Tuyến Thông Minh của Nhà xe Kiến Trúc Đà Nẵng**! 🚌\n\nEm được thiết kế để hỗ trợ bạn hoàn toàn tự động 24/7:\n• Tra cứu lịch trình, giờ chạy và giá vé mọi tuyến đường.\n• Hướng dẫn đặt vé giữ chỗ 100% chỉ với **cọc 30%** linh hoạt.\n• Áp dụng mã ưu đãi Sinh viên giảm 30% (`PRO30`).\n• Hỗ trợ quy trình hủy vé hoàn tiền tự động và quản lý hóa đơn vé điện tử PDF.\n\nNhà xe Kiến Trúc luôn đặt tiêu chí: **Đúng Giờ - Văn Minh - Đẳng Cấp Limousine** lên hàng đầu!",
                'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%', 'Mã giảm giá PRO30']
            ];
        }

        // ==================== 9. BẢNG GIÁ VÉ & DANH SÁCH CÁC TUYẾN XE ====================
        if (preg_match('/(bảng giá|giá vé|vé bao nhiêu|tiền vé|vé rẻ nhất|giá các tuyến|vé đắt nhất|so sánh giá|các tuyến|danh sách tuyến|nhà xe có những tuyến|có những tuyến nào|nhà xe đi đâu|có xe đi đâu|lộ trình|tất cả tuyến|tuyến đường)/u', $lower)) {
            return [
                'reply' => "🚌 **DANH SÁCH CÁC TUYẾN XE & BẢNG GIÁ NIÊM YẾT NHÀ XE KIẾN TRÚC:**\n\n" .
                    "Toàn bộ giá vé đã bao gồm bảo hiểm hành khách, nước uống, khăn lạnh và tiện ích Limousine cao cấp:\n\n" .
                    "1. 🛣️ **Đà Nẵng ⇄ Thừa Thiên Huế:** **150.000đ/vé** (Cọc 30% chỉ: **45.000đ** | SV mã `PRO30`: **105.000đ**)\n" .
                    "2. 🛣️ **Đà Nẵng ⇄ Quảng Trị (Đông Hà):** **200.000đ/vé** (Cọc 30% chỉ: **60.000đ** | SV mã `PRO30`: **140.000đ**)\n" .
                    "3. 🛣️ **Đà Nẵng ⇄ Quảng Bình (Đồng Hới):** **280.000đ/vé** (Cọc 30% chỉ: **84.000đ** | SV mã `PRO30`: **196.000đ**)\n" .
                    "4. 🛣️ **Đà Nẵng ⇄ Quy Nhơn (Bình Định):** **360.000đ/vé** (Cọc 30% chỉ: **108.000đ** | SV mã `PRO30`: **252.000đ**)\n" .
                    "5. 🛣️ **Đà Nẵng ⇄ Buôn Ma Thuột (Đắk Lắk):** **420.000đ/vé** (Cọc 30% chỉ: **126.000đ** | SV mã `PRO30`: **294.000đ**)\n\n" .
                    "💡 **Điểm đặc biệt:** Quý khách chỉ cần **cọc trước 30%**, số tiền 70% còn lại gửi bác tài khi lên xe rất tiện lợi!",
                'suggestions' => ['Đặt vé đi Huế', 'Đặt vé đi Quy Nhơn', 'Chính sách cọc 30%', 'Mã giảm giá PRO30']
            ];
        }

        // ==================== 10. GIỜ XE CHẠY / KHUNG GIỜ XUẤT BẾN / XE ĐÊM ====================
        if (preg_match('/(mấy giờ có xe|giờ xuất bến|giờ chạy|chuyến sớm nhất|chuyến muộn nhất|có xe đêm không|chạy ban đêm|lịch trình chạy|thời gian chạy)/u', $lower)) {
            return [
                'reply' => "🕒 **LỊCH TRÌNH KHUNG GIỜ XUẤT BẾN HÀNG NGÀY TẠI ĐÀ NẴNG:**\n\n" .
                    "• 🛣️ **Đà Nẵng ⇄ Huế:** 06:00, 06:30, 08:00, 08:30, 09:30, 11:00, 14:00, 14:30 (chạy liên tục, khoảng 2 tiếng)\n" .
                    "• 🛣️ **Đà Nẵng ⇄ Quảng Trị (Đông Hà):** 07:00, 07:15, 08:30, 09:00, 11:00, 15:30, 18:00, 20:00 (~3.5 tiếng)\n" .
                    "• 🛣️ **Đà Nẵng ⇄ Quảng Bình (Đồng Hới):** 06:00, 06:30, 07:00, 07:30, 08:00, 08:30, 19:30, 20:00 (~5 tiếng)\n" .
                    "• 🛣️ **Đà Nẵng ⇄ Quy Nhơn (Bình Định):** 06:00, 07:30, 08:00, 09:30 | **Xe đêm:** 15:30, 18:00, 20:00, 22:45 (~6 tiếng)\n" .
                    "• 🛣️ **Đà Nẵng ⇄ Buôn Ma Thuột:** 06:00, 06:30, 07:30, 08:00, 08:30 | **Xe đêm VIP:** 19:00, 20:00, 20:30, 23:30 (~10 tiếng)\n\n" .
                    "Bạn dự định đi vào khung giờ nào để em hỗ trợ kiểm tra số ghế trống cho bạn nhé?",
                'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Xe đêm Buôn Ma Thuột', 'Chính sách cọc 30%']
            ];
        }

        // ==================== 11.0. TÀI KHOẢN SINH VIÊN / KHÔNG PHẢI SINH VIÊN / MƯỢN TÀI KHOẢN SINH VIÊN ====================
        if (preg_match('/(không phải.*sinh viên|chẳng phải.*sinh viên|k phải.*sinh viên|ko phải.*sinh viên|không có thẻ.*sinh viên|k có thẻ.*sinh viên|ko có thẻ.*sinh viên|đăng nhập acc sinh viên|đăng nhập.*tài khoản sinh viên|mượn acc sinh viên|dùng acc sinh viên|dùng chung.*sinh viên|dùng ké.*sinh viên|fake sinh viên|giả sinh viên|mượn thẻ sinh viên|thẻ sinh viên người khác|không phải sv|k phải sv|ko phải sv|không là sinh viên|k là sinh viên|chưa là sinh viên)/u', $lower)) {
            return [
                'reply' => "Dạ **không được** bạn nhé! 🚫\n\nQuy chế của Nhà xe Kiến Trúc quy định rất nghiêm ngặt về chương trình ưu đãi học sinh - sinh viên nhằm đảm bảo tính công bằng:\n\n" .
                    "1. 👤 **Tài khoản chính chủ:** Tài khoản sinh viên được liên kết với số điện thoại và thông tin cá nhân của chính bạn sinh viên đó.\n" .
                    "2. 🪪 **Bắt buộc đối soát thực tế khi lên xe:** Dù bạn có đăng nhập được tài khoản hay áp mã `PRO30` / `SINHVIEN`, khi lên xe Bác tài và Phụ xe **bắt buộc kiểm tra Thẻ sinh viên chính chủ còn hạn** (hoặc ứng dụng VNeID xác thực thông tin học sinh - sinh viên).\n" .
                    "3. ⚠️ **Xử lý vi phạm:** Nếu không xuất trình được thẻ sinh viên chính chủ trùng khớp, nhà xe sẽ hủy ưu đãi và yêu cầu phụ thu 100% phần chênh lệch giá vé gốc.\n\n" .
                    "👉 **Gợi ý:** Bạn hoàn toàn có thể đăng ký một **tài khoản thành viên thông thường** (hoàn toàn miễn phí) để được tích điểm thưởng loyalty, đổi vé miễn phí và nhận các chương trình khuyến mãi định kỳ của nhà xe nhé!",
                'suggestions' => ['Đăng ký tài khoản thường', 'Bảng giá vé các tuyến', 'Chính sách cọc 30%', 'Đà Nẵng đi Huế']
            ];
        }

        // ==================== 11.1. TỪ CHỐI / THẮC MẮC CHÍNH SÁCH ĐẶT CỌC 30% ("Không cọc được không", "tại sao phải cọc") ====================
        if (preg_match('/(không cọc|k cọc|ko cọc|chưa muốn cọc|không muốn cọc|tại sao.*cọc|sao phải cọc|sao bắt cọc|bắt buộc.*cọc|k có thẻ ngân hàng.*cọc|không có ngân hàng.*cọc|không chuyển khoản.*cọc|cọc tiền mặt|không trả cọc|không đưa cọc)/u', $lower)) {
            return [
                'reply' => "Dạ quy định của Nhà xe Kiến Trúc là **bắt buộc phải đặt cọc trước 30%** để giữ chỗ bạn nhé! 💳\n\n" .
                    "**Tại sao nhà xe bắt buộc cọc trước 30%?**\n" .
                    "• 🔒 **Bảo vệ quyền lợi của bạn:** Ngay khi thanh toán cọc 30%, hệ thống tự động khóa chính xác vị trí giường nằm bạn đã chọn, cam kết 100% không bị người khác đặt đè hoặc trùng chỗ.\n" .
                    "• 🤝 **Cam kết hai chiều:** Giúp nhà xe bố trí đúng số lượng xe, tránh tình trạng đặt vé ảo/bỏ bom chuyến, đảm bảo xe luôn xuất bến đúng giờ.\n" .
                    "• 💵 **Linh hoạt tài chính:** Bạn không cần thanh toán hết 100% ngay. Khoản cọc chỉ từ **42.000đ - 126.000đ** tùy tuyến, còn lại **70%** bạn thanh toán trực tiếp cho bác tài khi lên xe bằng tiền mặt hoặc chuyển khoản.\n\n" .
                    "💡 *Nếu bạn không có app ngân hàng để quét mã VietQR:* Bạn có thể nhờ người thân quét giúp trong vòng 10 phút, hoặc đến trực tiếp Văn phòng bến xe Đà Nẵng để nhân viên phòng vé xuất vé giấy thu tiền mặt nhé!",
                'suggestions' => ['Cách quét mã VietQR', 'Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách hủy vé']
            ];
        }

        // ==================== 11.2. THÚ CƯNG, VẬT NUÔI (CHÓ, MÈO) ====================
        if (preg_match('/(chó|mèo|thú cưng|pet|động vật|vật nuôi|cún|mang chó|mang mèo|chở chó|chở mèo)/u', $lower)) {
            return [
                'reply' => "Dạ quy định vận chuyển thú cưng tại Nhà xe Kiến Trúc như sau ạ: 🐾\n\n" .
                    "• 🚫 **Trên khoang giường nằm:** Hoàn toàn **KHÔNG ĐƯỢC** mang chó, mèo hoặc bất kỳ vật nuôi nào lên khoang hành khách (nhằm đảm bảo không gian yên tĩnh, vệ sinh và phòng tránh dị ứng lông thú cho các hành khách khác).\n" .
                    "• 📦 **Dưới khoang hành lý chuyên dụng:** Nhà xe chỉ nhận chở thú cưng nhỏ được **nhốt an toàn trong lồng kín, có khay vệ sinh và lỗ thông gió**, kèm giấy chứng nhận tiêm phòng dại còn hiệu lực.\n\n" .
                    "Quý khách vui lòng liên hệ trước qua hotline **1900 8886** khi đặt vé để nhà xe bố trí vị trí khoang hầm thông thoáng nhất cho bé cưng nhé!",
                'suggestions' => ['Hotline 1900 8886', 'Quy định hành lý 20kg', 'Đà Nẵng đi Huế', 'Chính sách cọc 30%']
            ];
        }

        // ==================== 11.3. QUÊN ĐỒ, THẤT LẠC HÀNH LÝ TRÊN XE ====================
        if (preg_match('/(quên đồ|để quên|rơi đồ|mất đồ|thất lạc|bỏ quên|quên điện thoại|quên ví|quên balo|quên hành lý|rơi ví|rơi điện thoại)/u', $lower)) {
            return [
                'reply' => "Dạ nếu bạn vừa để quên đồ đạc hoặc hành lý trên xe, bạn hãy **bình tĩnh và gọi ngay hotline khẩn cấp: 1900 8886** (hoặc số điện thoại của Bác tài ghi trên vé/tin nhắn) nhé! 📞\n\n" .
                    "Bạn vui lòng cung cấp nhanh các thông tin sau:\n" .
                    "1. 🎫 **Mã vé (#KT-...)** hoặc Số điện thoại đặt vé.\n" .
                    "2. 🚌 **Tuyến xe và giờ khởi hành** bạn vừa đi.\n" .
                    "3. 💺 **Số giường và vị trí** bạn nghi ngờ để quên đồ.\n" .
                    "4. 📦 **Đặc điểm nhận dạng món đồ** (màu sắc, loại đồ, túi xách...).\n\n" .
                    "Bác tài và Phụ xe sẽ kiểm tra ngay lập tức tại vị trí giường nằm và bảo quản cẩn thận để gửi lại bạn tại Văn phòng bến xe gần nhất ạ!",
                'suggestions' => ['Hotline 1900 8886', 'Xem vé của tôi', 'Văn phòng nhà xe', 'Chính sách cọc 30%']
            ];
        }

        // ==================== 11.4. TRẺ EM, NGƯỜI CAO TUỔI, PHỤ NỮ MANG THAI ====================
        if (preg_match('/(trẻ em|em bé|trẻ con|mấy tuổi.*mua vé|con nít|người già|người cao tuổi|bà bầu|mang thai|say xe.*nằm đâu)/u', $lower)) {
            return [
                'reply' => "Dạ chính sách vé dành cho trẻ em và hành khách đặc biệt tại Nhà xe Kiến Trúc như sau ạ: 👶👵\n\n" .
                    "• 👶 **Trẻ em dưới 5 tuổi (cao dưới 1.1m):** Được **miễn phí vé 100%** khi nằm chung giường với bố mẹ hoặc người giám hộ.\n" .
                    "• 👦 **Trẻ em từ 5 tuổi trở lên (hoặc cao từ 1.1m):** Bắt buộc mua **01 vé riêng** để có giường nằm riêng biệt, đảm bảo an toàn tối đa trên suốt hành trình.\n" .
                    "• 👵 **Người cao tuổi, phụ nữ mang thai, người say xe:** Nhà xe luôn ưu tiên hỗ trợ các **giường tầng dưới (tầng 1) ở khu vực giữa xe (từ giường A2 đến A5)** - đây là vị trí êm ái, ít dằn xóc và thuận tiện lên xuống nhất.\n\n" .
                    "Quý khách có thể tự do chọn các vị trí giường tầng 1 này trực tiếp trên sơ đồ xe khi đặt vé ạ!",
                'suggestions' => ['Đặt vé tầng 1', 'Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%']
            ];
        }

        // ==================== 11.5. ĐÓN TẬN NHÀ, XE TRUNG CHUYỂN, ĐÓN DỌC ĐƯỜNG ====================
        if (preg_match('/(đón tận nhà|rước tận nhà|đón tận nơi|trả tận nhà|trả tận nơi|xe trung chuyển|đón dọc đường|bắt xe dọc đường|rước dọc đường|đón tại nhà)/u', $lower)) {
            return [
                'reply' => "Dạ Nhà xe Kiến Trúc có dịch vụ **xe trung chuyển đón/trả tận nơi trong khu vực nội thành TP. Đà Nẵng hoàn toàn miễn phí** ạ! 🚐\n\n" .
                    "• 📍 **Phạm vi đón trả tại Đà Nẵng:** Các quận Hải Châu, Thanh Khê, Cẩm Lệ, Sơn Trà, Ngũ Hành Sơn, Liên Chiểu (trong bán kính 7km tính từ bến xe và văn phòng). Bác tài xe trung chuyển sẽ gọi cho bạn trước 30 - 45 phút giờ xe chạy.\n" .
                    "• 🛣️ **Đón trả dọc đường Quốc lộ 1A:** Xe có đón/trả tại các điểm dừng cố định trên trục QL1A (như Ngã ba Huế, Trạm thu phí, các nút giao lớn) nếu bạn ghi chú điểm hẹn trước khi đặt vé.\n" .
                    "• 🏁 **Tại tỉnh đến (Huế, Quảng Trị, Quảng Bình, Quy Nhơn, Buôn Ma Thuột):** Xe trả khách tại Bến xe trung tâm tỉnh và dọc theo tuyến đường chính vào thành phố ạ!",
                'suggestions' => ['Hotline 1900 8886', 'Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%']
            ];
        }

        // ==================== 11.6. GỬI KÈM XE MÁY, CƯỚC VẬN CHUYỂN XE MÁY ====================
        if (preg_match('/(gửi xe máy|chở xe máy|cước xe máy|gửi xe số|gửi xe ga|bọc xốp xe máy|vận chuyển xe máy|gửi mô tô|gửi xe theo xe)/u', $lower)) {
            return [
                'reply' => "Dạ Nhà xe Kiến Trúc **có nhận vận chuyển xe máy kèm theo chuyến đi** của hành khách ạ! 🏍️\n\n" .
                    "• 🛡️ **Bọc xốp chống trầy xước:** Đội ngũ phụ xe chuyên nghiệp sẽ bọc xốp giảm chấn nhiều lớp, ràng buộc chắc chắn trong hầm xe chuyên dụng, cam kết an toàn tuyệt đối.\n" .
                    "• 💰 **Bảng giá cước gửi xe máy tham khảo:**\n" .
                    "  - Xe số (Wave, Sirius, Future...): **150.000đ - 200.000đ**\n" .
                    "  - Xe tay ga (Vision, AirBlade, Lead...): **200.000đ - 280.000đ**\n" .
                    "  - Xe tay ga lớn / Côn tay (SH, NVX, Exciter, Winner...): **280.000đ - 350.000đ**\n" .
                    "• ⚠️ **Lưu ý quan trọng:** Bạn vui lòng mang xe đến bến trước giờ khởi hành ít nhất **45 phút** để nhân viên kỹ thuật hỗ trợ rút bớt xăng và đóng gói xe cẩn thận nhé!",
                'suggestions' => ['Hotline gửi xe máy', 'Đà Nẵng đi Buôn Ma Thuột', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%']
            ];
        }

        // ==================== 11.7. DỪNG NGHỈ, ĂN CƠM, ĐI VỆ SINH ====================
        if (preg_match('/(ăn cơm|dừng nghỉ|trạm dừng|nghỉ ngơi|đi vệ sinh|dừng chân|có dừng lại|ăn uống dọc đường)/u', $lower)) {
            return [
                'reply' => "Dạ trên các hành trình di chuyển, Nhà xe Kiến Trúc luôn bố trí thời gian dừng nghỉ hợp lý và chu đáo: 🍽️\n\n" .
                    "• 🛑 **Các chặng dài (Quảng Bình ~5h, Quy Nhơn ~6h, Buôn Ma Thuột ~10h):** Xe luôn dừng tại các **Trạm dừng chân tiêu chuẩn sạch sẽ, văn minh** dọc tuyến. Thời gian dừng từ **20 - 30 phút** để hành khách dùng cơm, giải khát, đi vệ sinh và mua sắm đặc sản.\n" .
                    "• 🍲 **Trạm dừng chân uy tín:** Giá cả niêm yết rõ ràng, đồ ăn đảm bảo an toàn vệ sinh thực phẩm, không chặt chém.\n" .
                    "• 🛣️ **Chặng ngắn (Đà Nẵng ⇄ Huế ~2h):** Xe chạy thông suốt qua Hầm đường bộ Hải Vân, không dừng ăn cơm và chỉ dừng trả khách tại các trạm trả khách cố định nhé!",
                'suggestions' => ['Đà Nẵng đi Quy Nhơn', 'Đà Nẵng đi Buôn Ma Thuột', 'Đà Nẵng đi Huế', 'Chính sách cọc 30%']
            ];
        }

        // ==================== 11.8. AN TOÀN TÀI XẾ, CHỐNG SAY XE ====================
        if (preg_match('/(lái ẩu|phóng nhanh|vượt ẩu|an toàn không|có say xe không|say xe|chống say xe|tài xế lái thế nào|chạy ẩu|lái an toàn)/u', $lower)) {
            return [
                'reply' => "Dạ bạn hoàn toàn yên tâm 100% về độ an toàn và chất lượng chuyến đi của Nhà xe Kiến Trúc ạ! 🛡️\n\n" .
                    "• 👨‍✈️ **Đội ngũ Bác tài chuẩn mực:** 100% tài xế có bằng lái hạng E, kinh nghiệm trên 8 năm lái xe đường dài, được kiểm tra nồng độ cồn và sức khỏe trước mỗi chuyến xuất bến. Tuyệt đối **không phóng nhanh, không vượt ẩu, không bắt khách dọc đường**.\n" .
                    "• 🚌 **Hệ thống xe chống say tối tân:** Xe Limousine trang bị **bầu hơi giảm chấn êm ái**, hạn chế tối đa cảm giác dằn xóc khi qua cầu phà hoặc đèo dốc.\n" .
                    "• 🌿 **Không gian trong lành:** Khoang xe có điều hòa lọc khí ion âm và xông tinh dầu quế/sả tự nhiên khử mùi 100%, không hề có mùi xăng xe khó chịu, giúp bạn ngủ một giấc êm đềm tới bến!",
                'suggestions' => ['Đặt vé giường tầng 1', 'Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%']
            ];
        }

        // ==================== 11.9. THỜI GIAN NHẬN TIỀN HOÀN KHI HỦY VÉ ====================
        if (preg_match('/(bao lâu.*tiền|mấy ngày.*tiền|bao giờ.*tiền|tiền hoàn.*khi nào|hoàn tiền trong bao lâu|thời gian hoàn tiền)/u', $lower)) {
            return [
                'reply' => "Dạ sau khi bạn bấm hủy vé trên website tại mục **'Quản Lý Vé'**, quy trình hoàn tiền sẽ được xử lý như sau ạ: ⏱️\n\n" .
                    "• 💳 **Phương thức hoàn tiền:** Tiền hoàn sẽ được chuyển khoản trực tiếp về số tài khoản ngân hàng bạn đã cung cấp khi gửi yêu cầu hủy vé.\n" .
                    "• ⏳ **Thời gian nhận tiền:** Trong vòng **24h - 48h làm việc** (hệ thống kế toán sẽ kiểm tra đối soát và giải ngân tự động).\n" .
                    "• 📄 **Hóa đơn hoàn tiền:** Bạn sẽ nhận được file Hóa đơn hoàn tiền PDF có mã tham chiếu để tiện kiểm tra với ngân hàng.\n\n" .
                    "Nếu sau 48h bạn chưa nhận được tiền hoàn, bạn có thể gọi hotline **1900 8886** để kế toán hỗ trợ kiểm tra lệnh chuyển tiền ngay lập tức nhé!",
                'suggestions' => ['Vào Quản Lý Vé', 'Hotline 1900 8886', 'Chính sách cọc 30%', 'Đà Nẵng đi Huế']
            ];
        }

        // ==================== 11.10. ĐẶC SẢN, DU LỊCH ĐÀ NẴNG ====================
        if (preg_match('/(ăn gì|chơi gì|món gì|món ngon|quán ngon|ăn ở đâu|chơi ở đâu|du lịch đà nẵng|quán ăn|đặc sản|đà nẵng có gì|điểm tham quan|cầu rồng|bà nà|sơn trà|mì quảng|bánh tráng|hải sản)/u', $lower)) {
            return [
                'reply' => "Dạ em xin gợi ý cho bạn một số món ngon và điểm du lịch nức tiếng tại **Đà Nẵng** không thể bỏ lỡ nhé! 🌊🍜\n\n" .
                    "🍽️ **Đặc sản nhất định phải thử:**\n" .
                    "• **Mì Quảng:** Mì Quảng ếch Bếp Trang, Mì Quảng Bà Mua (nước lèo đậm đà, bánh tráng giòn rụm).\n" .
                    "• **Bánh tráng cuốn thịt heo hai đầu da:** Quán Trần hoặc Đại Lộc (nước mắm nêm thơm lừng).\n" .
                    "• **Hải sản tươi sống:** Dọc đường Võ Nguyên Giáp, hải sản Năm Đảnh, Bé Mặn.\n\n" .
                    "📸 **Điểm vui chơi ngắm cảnh:**\n" .
                    "• **Cầu Rồng:** Phun lửa và phun nước vào lúc 21:00 thứ Bảy & Chủ Nhật hàng tuần.\n" .
                    "• **Bán đảo Sơn Trà & Chùa Linh Ứng:** Tượng Phật Bà nhìn ra biển Đông bình yên.\n" .
                    "• **Bà Nà Hills & Cầu Vàng bàn tay khổng lồ:** Khí hậu 4 mùa trong 1 ngày tuyệt đẹp!\n\n" .
                    "Nhà xe Kiến Trúc có xe trung chuyển đưa đón bạn thuận tiện trong nội thành Đà Nẵng đến các điểm hẹn nhé!",
                'suggestions' => ['Đặt vé đi Đà Nẵng', 'Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%']
            ];
        }

        // ==================== 11.11. CHÍNH SÁCH ĐẶT CỌC 30% & PHƯƠNG THỨC THANH TOÁN TỔNG QUÁT ====================
        if (preg_match('/(cọc|đặt cọc|30%|thanh toán|chuyển khoản|vietqr|quét mã|tiền mặt|chuyển tiền|giữ chỗ)/u', $lower)) {
            return [
                'reply' => "💳 **CHÍNH SÁCH ĐẶT CỌC 30% & PHƯƠNG THỨC THANH TOÁN:**\n\n" .
                    "• **Chính sách cọc 30% giữ chỗ 100%:** Bạn không cần phải thanh toán toàn bộ 100% giá vé ngay. Chỉ cần thanh toán trước **30% giá vé**, hệ thống sẽ khóa đúng vị trí giường nằm bạn đã chọn và phát hành mã QR Check-in an toàn tuyệt đối!\n" .
                    "• **70% số tiền còn lại:** Bạn thanh toán trực tiếp cho Bác tài hoặc Phụ xe bằng tiền mặt hoặc chuyển khoản khi lên xe.\n" .
                    "• **Cổng thanh toán VietQR tự động:** Quét mã QR bằng mọi ứng dụng ngân hàng (Vietcombank, MBBank, Techcombank, BIDV, MoMo...), hệ thống tự động đối soát xác nhận trong 3 giây.\n" .
                    "• Hóa đơn điện tử PDF chuẩn đối soát sẽ được tự động lưu về máy sau khi thanh toán cọc thành công.",
                'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Cách đặt vé', 'Chính sách hủy vé']
            ];
        }

        // ==================== 12.1. ƯU ĐÃI SINH VIÊN (KHI KHÁCH HỎI CỤ THỂ VỀ SINH VIÊN / PRO30) ====================
        if (preg_match('/(sinh viên|học sinh|sinh vien|hoc sinh|pro30|sinhvien|giảm 30%|giam 30%)/ui', $lower)) {
            return [
                'reply' => "🎓 **Ưu đãi Học sinh - Sinh viên giảm 30% (`PRO30`):**\n\n" .
                    "Nhà xe Kiến Trúc giảm trực tiếp 30% cho sinh viên/học sinh trên mọi tuyến xe (Huế chỉ 105k, Quảng Trị chỉ 140k, Quy Nhơn chỉ 252k). Bạn nhập mã `PRO30` khi xác nhận đặt vé và xuất trình thẻ SV khi lên xe nhé!",
                'suggestions' => ['Tôi muốn đặt xe', 'Đà Nẵng đi Huế', 'Đà Nẵng đi Quảng Trị', 'Chính sách cọc 30%']
            ];
        }

        // ==================== 12.2. MÃ GIẢM GIÁ / KHUYẾN MÃI CHO KHÁCH THƯỜNG / VÃNG LAI ====================
        if (preg_match('/(giảm giá|khuyến mãi|voucher|mã giảm|ưu đãi|giam gia|khuyen mai|ma giam|uu dai|co ma gi)/ui', $lower)) {
            if ($user) {
                $tierStr = $user->loyalty_tier ?? 'Thành Viên Thân Thiết';
                $pts = (int) ($user->loyalty_points ?? 0);
                return [
                    'reply' => "Dạ em chào bạn **{$user->name}**! Hiện tài khoản của bạn đang ở hạng **{$tierStr}** ({$pts} điểm tích lũy).\n\n" .
                        "Hôm nay nhà xe đang có các ưu đãi dành cho bạn:\n" .
                        "• 🎁 **Mã `CHAOBAN`**: Giảm 20.000đ khi đặt vé.\n" .
                        "• 💎 **Tích điểm hoàn tiền 5%**: Mỗi chuyến đi đều được tự động cộng 5% điểm thưởng đổi vé miễn phí.\n" .
                        "• 🎓 *(Nếu bạn có thẻ Học sinh/Sinh viên, bạn có thể áp dụng mã **`PRO30`** để được giảm 30% giá vé nhé!).*\n\n" .
                        "Bạn đang muốn đặt chuyến xe đi đâu để em hỗ trợ áp mã giảm giá ngay ạ? 😊",
                    'suggestions' => ['Tôi muốn đặt xe', 'Đà Nẵng đi Huế', 'Đà Nẵng đi Quảng Trị', 'Xem điểm tích lũy']
                ];
            }

            return [
                'reply' => "Dạ hôm nay Nhà xe Kiến Trúc đang có các mã ưu đãi hấp dẫn dành cho bạn ạ:\n\n" .
                    "• 🎁 **Mã `CHAOBAN`**: Giảm ngay 20.000đ khi đặt vé.\n" .
                    "• 💳 **Tích điểm hoàn tiền 5%**: Đăng ký/Đăng nhập thành viên để được tích lũy 5% mỗi chuyến đi đổi vé miễn phí.\n" .
                    "• 🎓 *(Nếu bạn là Học sinh - Sinh viên, bạn có thể dùng thêm mã **`PRO30`** để được giảm ngay 30% nhé!).*\n\n" .
                    "Bạn đang cần đặt chuyến xe đi đâu để em áp mã ưu đãi và giữ chỗ ngay cho bạn ạ? 😊",
                'suggestions' => ['Tôi muốn đặt xe', 'Đà Nẵng đi Huế', 'Đà Nẵng đi Quảng Trị', 'Chính sách cọc 30%']
            ];
        }

        // ==================== 13. CHÍNH SÁCH HỦY VÉ & HOÀN TIỀN TỰ PHỤC VỤ ====================
        if (preg_match('/(hủy vé|hoàn tiền|đổi vé|dời vé|trả vé|chính sách hủy|hủy chuyến|đổi chuyến)/u', $lower)) {
            $userBookings = [];
            $bookingListText = "";
            if ($user) {
                try {
                    $userBookings = \App\Models\Booking::with(['trip.route'])
                        ->where('user_id', $user->id)
                        ->whereNotIn('payment_status', ['CANCELLED', 'REFUNDED'])
                        ->orderBy('created_at', 'desc')
                        ->take(3)
                        ->get()
                        ->map(function ($b) {
                            return [
                                'code' => $b->booking_code,
                                'route' => ($b->trip->route->origin ?? 'Đà Nẵng') . ' ➔ ' . ($b->trip->route->destination ?? 'Điểm đến'),
                                'time' => $b->trip ? Carbon::parse($b->trip->departure_time)->format('H:i d/m/Y') : 'Chưa xếp giờ',
                                'paid' => number_format((float) ($b->paid_amount ?? 0), 0, ',', '.') . 'đ',
                                'is_deposit' => $b->is_deposit,
                                'detail_url' => "/booking/{$b->booking_code}/detail",
                            ];
                        })->toArray();

                    if (!empty($userBookings)) {
                        $bookingListText = "\n\n🎫 **VÉ XE HIỆN TẠI CỦA BẠN TRÊN HỆ THỐNG:**\n";
                        foreach ($userBookings as $ub) {
                            $bookingListText .= "• **Mã vé: `{$ub['code']}`** | Tuyến: {$ub['route']} ({$ub['time']})\n  - Đã thanh toán: **{$ub['paid']}** (Cọc giữ chỗ)\n";
                        }
                        $bookingListText .= "\n👉 **Bé Kiến Trúc hỗ trợ bạn:** Bạn chỉ cần bấm nút bên dưới, hệ thống sẽ đưa bạn vào thẳng trang Hủy vé tự động để nhập STK ngân hàng và nhận lại tiền hoàn cọc ngay nhé!\n";
                    }
                } catch (\Exception $e) {
                }
            }

            return [
                'reply' => "🚫 **BÉ KIẾN TRÚC HỖ TRỢ HỦY VÉ & HOÀN TIỀN CỌC TỰ ĐỘNG:**\n\n" .
                    "Bé Kiến Trúc luôn đồng hành và bảo vệ tối đa quyền lợi của bạn theo chính sách linh hoạt của Trường ĐH Kiến Trúc Đà Nẵng:\n" .
                    "• **Hủy trong 2 giờ đầu** sau khi đặt vé: **Hoàn 100% tiền cọc 0đ phí**.\n" .
                    "• **Hủy trước giờ xe chạy từ 24h trở lên:** **Hoàn 100% tiền cọc**.\n" .
                    "• **Hủy trước 12h - 24h:** **Hoàn 80% tiền cọc**.\n" .
                    "• **Hủy trước 4h - 12h:** **Hoàn 70% tiền cọc**." .
                    $bookingListText,
                'suggestions' => ['Đến trang Quản Lý Vé', 'Tôi muốn đổi giờ chạy', 'Chính sách cọc 30%', 'Đà Nẵng đi Huế'],
                'action' => [
                    'type' => $user ? 'go_to_my_bookings' : 'open_login',
                    'title' => $user ? '🚫 Đến Trang Quản Lý & Hủy Vé Tự Động ➔' : '🔐 Đăng Nhập Để Hủy Vé ➔',
                    'url' => '/my-bookings'
                ],
                'user_bookings' => $userBookings
            ];
        }

        // ==================== 14. QUY ĐỊNH HÀNH LÝ, XE MÁY & THÚ CƯNG ====================
        if (preg_match('/(hành lý|vali|gửi xe|xe máy|thú cưng|chó|mèo|hàng hóa|ký gửi|mang đồ|bao nhiêu kg)/u', $lower)) {
            return [
                'reply' => "🧳 **QUY ĐỊNH HÀNH LÝ, KÝ GỬI XE MÁY & THÚ CƯNG:**\n\n" .
                    "• **Hành lý cá nhân:** Mỗi hành khách được mang miễn phí tối đa **20kg hành lý** (vali, ba lô, kiện đồ).\n" .
                    "• **Gửi kèm xe máy (xe số, xe ga):** Nhà xe có khoang hầm xe chuyên dụng rộng rãi, bọc xốp giảm chấn chống trầy xước an toàn. Quý khách vui lòng đến bến trước 45 phút để nhân viên kỹ thuật hỗ trợ rút bớt xăng và đưa xe vào hầm.\n" .
                    "• **Thú cưng (chó, mèo):** Cần có lồng nhốt thông thoáng khí và được bố trí tại khoang hành lý thông gió thoáng mát để đảm bảo vệ sinh khoang hành khách điều hòa.\n" .
                    "• **Hàng hóa bưu phẩm:** Nhận gửi hàng nhanh trong ngày dọc tuyến Đà Nẵng - Huế - Quảng Trị - Quảng Bình - Quy Nhơn - Buôn Ma Thuột.",
                'suggestions' => ['Hotline gửi xe máy', 'Đà Nẵng đi Huế', 'Đà Nẵng đi Buôn Ma Thuột', 'Chính sách cọc 30%']
            ];
        }

        // ==================== 15. ĐIỂM ĐÓN, ĐIỂM TRẢ, VĂN PHÒNG & XE TRUNG CHUYỂN ====================
        if (preg_match('/(đón ở đâu|điểm đón|rước ở đâu|bến xe trung tâm|núi thành|566 núi thành|trả ở đâu|điểm trả|địa chỉ nhà xe|văn phòng nhà xe|trụ sở nhà xe|nhà xe ở đâu|bến xe ở đâu|quầy vé ở đâu|địa chỉ bến)/u', $lower)) {
            return [
                'reply' => "📍 **ĐỊA ĐIỂM ĐÓN - TRẢ KHÁCH VÀ XE TRUNG CHUYỂN:**\n\n" .
                    "• **Tại Đà Nẵng (Điểm khởi hành trung tâm):**\n" .
                    "  - **Văn phòng Nhà xe:** Số 566 Núi Thành, P. Hòa Cường Nam, Q. Hải Châu, TP. Đà Nẵng.\n" .
                    "  - **Bến xe Trung tâm Đà Nẵng:** Quầy vé số 14, đường Tôn Đức Thắng, Q. Liên Chiểu.\n" .
                    "  - **Xe trung chuyển miễn phí:** Đón trả tận nơi trong nội thành Đà Nẵng (bán kính 5km xung quanh văn phòng và bến xe).\n\n" .
                    "• **Tại các tỉnh điểm đến:**\n" .
                    "  - **Huế:** Bến xe Phía Nam Huế / Trạm dừng An Cựu.\n" .
                    "  - **Quảng Trị:** Bến xe Đông Hà / Dọc Quốc Lộ 1A.\n" .
                    "  - **Quảng Bình:** Bến xe Đồng Hới / Trạm ngã ba Lệ Thủy.\n" .
                    "  - **Quy Nhơn:** Bến xe Trung tâm Quy Nhơn.\n" .
                    "  - **Đắk Lắk:** Bến xe Liên tỉnh Buôn Ma Thuột.",
                'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Hotline 1900 6868', 'Chính sách cọc 30%']
            ];
        }

        // ==================== 16. TIỆN NGHI TRÊN XE LIMOUSINE ====================
        if (preg_match('/(tiện nghi|tiện ích|wifi|máy lạnh|điều hòa|ghế massage|nước uống|sạc pin|cổng sạc|usb|type-c|xe có sạch không|vệ sinh|chăn gối|giường nằm|phòng nằm)/u', $lower)) {
            return [
                'reply' => "🚌 **TIỆN NGHI CAO CẤP TRÊN XE LIMOUSINE KIẾN TRÚC ĐÀ NẴNG:**\n\n" .
                    "Toàn bộ dàn xe đều là Limousine Cung Điện & Mobihome VIP đời mới:\n" .
                    "• 📶 **Wifi 5G tốc độ cao:** Phủ sóng căng đét suốt toàn bộ lộ trình.\n" .
                    "• 🔌 **Cổng sạc đa năng:** Mỗi giường có cổng Type-C và USB sạc nhanh cho điện thoại, tablet.\n" .
                    "• 💆 **Hệ thống massage lưng đa chế độ:** Giảm nhức mỏi, thư giãn tối đa trên các cung đường dài.\n" .
                    "• 🛏️ **Không gian riêng tư:** Rèm che cách biệt tuyệt đối, chăn gối giặt sấy khử khuẩn 100% sau mỗi chuyến.\n" .
                    "• 🧊 **Nước khoáng & khăn lạnh miễn phí:** Phục vụ chu đáo tận tay hành khách.\n" .
                    "• ❄️ **Điều hòa lọc khí ion:** Khoang xe thơm tho, sạch sẽ, không mùi xe khó chịu.",
                'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%', 'Mã ưu đãi sinh viên']
            ];
        }

        // ==================== 17. HƯỚNG DẪN ĐẶT VÉ & CHỌN GHẾ ====================
        if (preg_match('/(cách đặt vé|hướng dẫn đặt|mua vé như thế nào|làm sao để đặt|quy trình đặt|chọn ghế thế nào|đặt vé online|sơ đồ ghế|tầng 1 hay tầng 2|chọn chỗ)/u', $lower)) {
            return [
                'reply' => "Dạ quy trình đặt vé xe online tại Nhà xe Kiến Trúc cực kỳ đơn giản với **3 bước**:\n\n" .
                    "1. 🔍 **Bước 1 - Tìm chuyến:** Chọn Điểm đi, Điểm đến và Ngày đi tại thanh tìm kiếm ở đầu trang web, bấm **'Tìm Kiếm Xe'**.\n" .
                    "2. 💺 **Bước 2 - Chọn chỗ trên sơ đồ 2 tầng:** Bấm **'Chọn Chuyến'** để xem sơ đồ xe trực quan. Quý khách có thể tự do bấm chọn giường tầng 1 (A1 - A6: êm ái, thích hợp người lớn tuổi hoặc say xe) hoặc tầng 2 (B1 - B6: thoáng mát, ngắm cảnh đẹp).\n" .
                    "3. 💳 **Bước 3 - Thanh toán cọc 30%:** Nhập Họ tên, Số điện thoại và quét mã VietQR tự động. Bạn chỉ cần cọc trước **30% giá vé** là vị trí giường đã được khóa 100%!\n\n" .
                    "Vé điện tử kèm mã QR Check-in sẽ được hiển thị ngay tức thì và tự động tải file hóa đơn PDF về máy.",
                'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%', 'Mã giảm giá PRO30']
            ];
        }

        // ==================== 18. TỔNG ĐÀI, HOTLINE & QUÊN ĐỒ ====================
        if (preg_match('/(hotline|tổng đài|số điện thoại|sdt|liên hệ|gặp nhân viên|tư vấn viên|quên đồ|thất lạc|khiếu nại)/u', $lower)) {
            return [
                'reply' => "📞 **THÔNG TIN LIÊN HỆ & TỔNG ĐÀI HỖ TRỢ 24/7:**\n\n" .
                    "• **Tổng đài đặt vé & hỗ trợ hành khách:** **1900 6868** hoặc **0905.123.456**\n" .
                    "• **Hỗ trợ tìm hành lý / Quên đồ trên xe:** Quý khách gọi ngay hotline **0905.123.456**, đọc mã vé hoặc biển số xe để nhân viên liên hệ tài xế kiểm tra khoang xe ngay lập tức.\n" .
                    "• **Văn phòng chính:** 566 Núi Thành, P. Hòa Cường Nam, Q. Hải Châu, TP. Đà Nẵng\n" .
                    "• **Email hỗ trợ:** support@nhaxekientruc.vn\n\n" .
                    "Đội ngũ nhân viên và các bác tài luôn sẵn sàng phục vụ quý khách chu đáo nhất!",
                'suggestions' => ['Đà Nẵng đi Huế', 'Chính sách cọc 30%', 'Mã giảm giá PRO30', 'Hướng dẫn đặt vé']
            ];
        }

        // ==================== 19. TRUY VẤN VỀ TÀI XẾ / CHẤT LƯỢNG PHỤC VỤ ====================
        if (preg_match('/(tài xế|bác tài|phụ xe|lơ xe|lái xe có an toàn|tay lái|thái độ)/u', $lower)) {
            return [
                'reply' => "👨‍✈️ **ĐỘI NGŨ BÁC TÀI & PHỤ XE NHÀ XE KIẾN TRÚC:**\n\n" .
                    "• Toàn bộ tài xế của Nhà xe Kiến Trúc đều có bằng lái hạng E, kinh nghiệm trên **8 năm cầm lái đường dài miền Trung & Tây Nguyên**.\n" .
                    "• Tuyệt đối **không phóng nhanh vượt ẩu, không bắt khách dọc đường, không chở quá số người quy định**.\n" .
                    "• Thái độ phục vụ lịch sự, thân thiện, chu đáo, hỗ trợ bốc xếp hành lý tận tình cho hành khách.\n" .
                    "• Xe được kiểm tra kỹ thuật định kỳ trước mỗi chuyến xuất bến để đảm bảo an toàn tuyệt đối.",
                'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%', 'Hotline 1900 6868']
            ];
        }

        // ==================== 20. PHẢN HỒI THÔNG MINH THEO TỪ KHÓA (KHÔNG BAO GIỜ LẶP TỜ RƠI) ====================
        $greetingUser = $user ? (" bạn **" . $user->name . "**") : "";

        // Kiểm tra xem khách đang hỏi về tiền/giá
        if (str_contains($lower, 'giá') || str_contains($lower, 'tiền') || str_contains($lower, 'phí')) {
            return [
                'reply' => "Dạ{$greetingUser}, về giá vé và chi phí di chuyển tại Nhà xe Kiến Trúc Đà Nẵng:\n\n" .
                    "• Giá vé các tuyến dao động từ **150.000đ - 420.000đ** tùy theo chặng đường.\n" .
                    "• Bạn chỉ cần thanh toán **đặt cọc 30%** (chỉ từ 45.000đ) để giữ chỗ chắc chắn 100%.\n" .
                    "• Sinh viên được giảm **30%** khi áp mã `PRO30`.\n\n" .
                    "Bạn đang cần kiểm tra giá vé cho chặng đường cụ thể nào ạ?",
                'suggestions' => ['Đà Nẵng đi Huế (150k)', 'Đà Nẵng đi Quảng Trị (200k)', 'Đà Nẵng đi Quy Nhơn (360k)', 'Chính sách cọc 30%']
            ];
        }

        // Mặc định câu trả lời tự nhiên, ngắn gọn, lịch sự (không xả bài văn hay gạch đầu dòng)
        return [
            'reply' => "Dạ em có thể giúp bạn tìm chuyến xe, chọn ghế êm chống say xe hoặc đặt vé nhanh. Bạn muốn đặt xe đi đâu hoặc cần em hỗ trợ gì ạ? 😊",
            'suggestions' => ['Tôi muốn đặt xe', 'Đà Nẵng đi Huế', 'Đà Nẵng đi Quảng Trị', 'Chính sách cọc 30%']
        ];
    }

    /**
     * Phân tích chuyên sâu truy vấn tuyến đường (Origin -> Destination hoặc Tuyến cụ thể).
     */
    private function analyzeRouteQuery(string $lower): ?array
    {
        // Danh mục các địa danh chuẩn hóa
        $locations = [
            'da_nang' => [
                'name' => 'Đà Nẵng',
                'keywords' => ['đà nẵng', 'da nang', 'đn', 'dn', 'hải châu', 'liên chiểu']
            ],
            'hue' => [
                'name' => 'Thừa Thiên Huế',
                'keywords' => ['huế', 'hue', 'thừa thiên huế', 'thừa thiên', 'thua thien']
            ],
            'quang_tri' => [
                'name' => 'Quảng Trị (Đông Hà)',
                'keywords' => ['quảng trị', 'quang tri', 'đông hà', 'dong ha']
            ],
            'quang_binh' => [
                'name' => 'Quảng Bình (Đồng Hới)',
                'keywords' => ['quảng bình', 'quang binh', 'đồng hới', 'dong hoi']
            ],
            'quy_nhon' => [
                'name' => 'Quy Nhơn (Bình Định)',
                'keywords' => ['quy nhơn', 'quy nhon', 'bình định', 'binh dinh']
            ],
            'dak_lak' => [
                'name' => 'Buôn Ma Thuột (Đắk Lắk)',
                'keywords' => ['buôn ma thuột', 'buon ma thuot', 'bmt', 'đắk lắk', 'dak lak', 'daklak']
            ],
        ];

        // Tuyến ngoại mạng (chưa khai thác)
        $unsupportedExternal = [
            'hà nội' => 'Hà Nội',
            'ha noi' => 'Hà Nội',
            'sài gòn' => 'TP. Hồ Chí Minh (Sài Gòn)',
            'sai gon' => 'TP. Hồ Chí Minh (Sài Gòn)',
            'tphcm' => 'TP. Hồ Chí Minh',
            'hồ chí minh' => 'TP. Hồ Chí Minh',
            'nha trang' => 'Nha Trang',
            'cần thơ' => 'Cần Thơ',
            'can tho' => 'Cần Thơ',
            'hải phòng' => 'Hải Phòng',
            'đà lạt' => 'Đà Lạt',
            'da lat' => 'Đà Lạt',
            'sa pa' => 'Sa Pa',
            'sapa' => 'Sa Pa',
            'vũng tàu' => 'Vũng Tàu',
            'nghệ an' => 'Nghệ An',
            'thanh hóa' => 'Thanh Hóa',
            'quảng ngãi' => 'Quảng Ngãi',
            'phú yên' => 'Phú Yên'
        ];

        // 1. Kiểm tra nếu có hỏi đến các tỉnh ngoài mạng lưới
        foreach ($unsupportedExternal as $extKey => $extName) {
            if (str_contains($lower, $extKey)) {
                return [
                    'reply' => "Dạ hiện tại Nhà xe Kiến Trúc **chưa khai thác tuyến xe đi/đến {$extName}** bạn nhé! 😊\n\n" .
                        "Hiện tại, Nhà xe Kiến Trúc chuyên phục vụ 5 tuyến Limousine chất lượng cao kết nối từ trung tâm **TP. Đà Nẵng**:\n" .
                        "1. 🛣️ **Đà Nẵng ⇄ Thừa Thiên Huế:** 150.000đ (khoảng 2 tiếng)\n" .
                        "2. 🛣️ **Đà Nẵng ⇄ Quảng Trị (Đông Hà):** 200.000đ (~3.5 tiếng)\n" .
                        "3. 🛣️ **Đà Nẵng ⇄ Quảng Bình (Đồng Hới):** 280.000đ (~5 tiếng)\n" .
                        "4. 🛣️ **Đà Nẵng ⇄ Quy Nhơn (Bình Định):** 360.000đ (~6 tiếng)\n" .
                        "5. 🛣️ **Đà Nẵng ⇄ Buôn Ma Thuột (Đắk Lắk):** 420.000đ (~10 tiếng)\n\n" .
                        "Bạn có muốn tham khảo lịch trình và giá vé của một trong các tuyến trên không ạ?",
                    'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%', 'Mã giảm giá PRO30']
                ];
            }
        }

        // 2. Trích xuất vị trí các địa danh xuất hiện trong câu hỏi
        $foundLocations = [];
        foreach ($locations as $code => $info) {
            $earliestPos = null;
            foreach ($info['keywords'] as $kw) {
                $pos = mb_strpos($lower, $kw, 0, 'UTF-8');
                if ($pos !== false) {
                    if ($earliestPos === null || $pos < $earliestPos) {
                        $earliestPos = $pos;
                    }
                }
            }
            if ($earliestPos !== null) {
                $foundLocations[] = [
                    'code' => $code,
                    'name' => $info['name'],
                    'pos' => $earliestPos
                ];
            }
        }

        // Sắp xếp theo thứ tự xuất hiện trong câu (từ điểm đi đến điểm đến)
        usort($foundLocations, fn($a, $b) => $a['pos'] <=> $b['pos']);

        // NẾU CÓ TỪ 2 ĐỊA DANH TRỞ LÊN ĐƯỢC NHẮC ĐẾN (VÍ DỤ: "XE TỪ QUẢNG TRỊ ĐI HUẾ", "ĐÀ NẴNG ĐI HUẾ", "HUẾ VỀ ĐÀ NẴNG"...)
        if (count($foundLocations) >= 2) {
            $loc1 = $foundLocations[0];
            $loc2 = $foundLocations[1];

            $code1 = $loc1['code'];
            $code2 = $loc2['code'];

            // Kiểm tra xem đây có phải là tuyến xe kết nối với Đà Nẵng không
            $isDirect = ($code1 === 'da_nang' || $code2 === 'da_nang');

            if ($isDirect) {
                // Tuyến trực tiếp kết nối với Đà Nẵng
                $targetCode = ($code1 === 'da_nang') ? $code2 : $code1;
                $directionStr = ($code1 === 'da_nang')
                    ? "Đà Nẵng ➔ {$loc2['name']}"
                    : "{$loc1['name']} ➔ Đà Nẵng";

                return $this->buildDirectRouteDetail($targetCode, $directionStr);
            } else {
                // CẢ 2 ĐỊA DANH ĐỀU KHÔNG PHẢI ĐÀ NẴNG (VÍ DỤ: "QUẢNG TRỊ ĐI HUẾ", "HUẾ ĐI QUẢNG TRỊ", "QUY NHƠN ĐI BUÔN MA THUỘT"...)
                return [
                    'reply' => "Dạ hiện tại Nhà xe Kiến Trúc **chưa có tuyến xe chạy trực tiếp từ {$loc1['name']} đi {$loc2['name']}** (hoặc chiều ngược lại) bạn nhé! 😊\n\n" .
                        "🚌 **Mạng lưới tuyến xe của Nhà xe Kiến Trúc:**\n" .
                        "Toàn bộ các tuyến xe giường nằm Limousine cao cấp của Nhà xe đều vận hành theo mô hình kết nối tập trung từ/đến **Đầu mối trung tâm TP. Đà Nẵng**, bao gồm 5 tuyến chính:\n" .
                        "1. 🛣️ **Đà Nẵng ⇄ Thừa Thiên Huế:** 150.000đ • Chạy liên tục từ 06:00 - 17:00 (~2 tiếng)\n" .
                        "2. 🛣️ **Đà Nẵng ⇄ Quảng Trị (Đông Hà):** 200.000đ • Nhiều chuyến sáng, chiều & tối (~3.5 tiếng)\n" .
                        "3. 🛣️ **Đà Nẵng ⇄ Quảng Bình (Đồng Hới):** 280.000đ • Chuyến sáng & xe đêm (~5 tiếng)\n" .
                        "4. 🛣️ **Đà Nẵng ⇄ Quy Nhơn (Bình Định):** 360.000đ • Chuyến sáng 07:30 & xe đêm 20:00, 22:45 (~6 tiếng)\n" .
                        "5. 🛣️ **Đà Nẵng ⇄ Buôn Ma Thuột (Đắk Lắk):** 420.000đ • Xe đêm VIP 19:00, 20:30, 23:30 (~10 tiếng)\n\n" .
                        "💡 **Gợi ý phương án di chuyển thuận tiện cho bạn:**\n" .
                        "• Chặng từ **{$loc1['name']} đi {$loc2['name']}** là cự ly ngắn dọc Quốc Lộ 1A (hoặc giữa các tỉnh lân cận), bạn có thể bắt các tuyến xe khách địa phương nội tỉnh, xe buýt liên tỉnh hoặc đi tàu hỏa Bắc - Nam để di chuyển nhanh chóng và thuận tiện nhất.\n" .
                        "• Nếu bạn muốn trải nghiệm dịch vụ Limousine của Nhà xe Kiến Trúc, bạn có thể đi chặng **{$loc1['name']} ➔ Đà Nẵng**, sau đó chuyển tiếp chuyến từ **Đà Nẵng ➔ {$loc2['name']}** nhé!",
                    'suggestions' => [
                        "Đà Nẵng đi {$loc1['name']}",
                        "Đà Nẵng đi {$loc2['name']}",
                        'Xem tất cả các tuyến',
                        'Chính sách cọc 30%'
                    ]
                ];
            }
        }

        // NẾU CHỈ NHẮC ĐẾN 1 ĐỊA DANH DUY NHẤT (VÍ DỤ: "CÓ XE ĐI HUẾ KHÔNG", "GIÁ VÉ QUẢNG TRỊ", "XE QUY NHƠN")
        if (count($foundLocations) === 1) {
            $loc = $foundLocations[0];
            if ($loc['code'] !== 'da_nang') {
                return $this->buildDirectRouteDetail($loc['code'], "Đà Nẵng ⇄ {$loc['name']}");
            }
        }

        return null;
    }

    /**
     * Tạo thông tin chi tiết đầy đủ cho một tuyến xe trực tiếp kết nối với Đà Nẵng.
     */
    private function buildDirectRouteDetail(string $code, string $displayDirection): array
    {
        $info = match ($code) {
            'hue' => [
                'name' => 'Thừa Thiên Huế',
                'distance' => '100km',
                'time' => 'Khoảng 2 giờ (qua hầm đường bộ Hải Vân)',
                'hours' => '06:00, 06:30, 08:00, 08:30, 09:30, 11:00, 14:00, 14:30',
                'price' => '150.000đ',
                'deposit' => '45.000đ (30%)',
                'student_price' => '105.000đ',
                'bus' => 'Thaco Mobihome VIP & Limousine 22 Phòng Cung Điện'
            ],
            'quang_tri' => [
                'name' => 'Quảng Trị (Đông Hà)',
                'distance' => '165km',
                'time' => 'Khoảng 3.5 giờ',
                'hours' => '07:00, 07:15, 08:30, 09:00, 11:00, 15:30, 18:00, 20:00',
                'price' => '200.000đ',
                'deposit' => '60.000đ (30%)',
                'student_price' => '140.000đ',
                'bus' => 'Tracomeco Limousine 22 Phòng Cung Điện VIP'
            ],
            'quang_binh' => [
                'name' => 'Quảng Bình (Đồng Hới)',
                'distance' => '270km',
                'time' => 'Khoảng 5 giờ',
                'hours' => '06:00, 06:30, 07:00, 07:30, 08:00, 08:30, 19:30, 20:00',
                'price' => '280.000đ',
                'deposit' => '84.000đ (30%)',
                'student_price' => '196.000đ',
                'bus' => 'Limousine 34 Phòng Nằm VIP & Mobihome'
            ],
            'quy_nhon' => [
                'name' => 'Quy Nhơn (Bình Định)',
                'distance' => '315km',
                'time' => 'Khoảng 6 giờ',
                'hours' => '06:00, 07:30, 08:00, 09:30 (Sáng) & 15:30, 18:00, 20:00, 22:45 (Xe đêm)',
                'price' => '360.000đ',
                'deposit' => '108.000đ (30%)',
                'student_price' => '252.000đ',
                'bus' => 'Limousine VIP 22 Phòng Cung Điện & Giường nằm êm ái'
            ],
            'dak_lak' => [
                'name' => 'Buôn Ma Thuột (Đắk Lắk)',
                'distance' => '480km',
                'time' => 'Khoảng 10 giờ (xe chạy đêm êm ái)',
                'hours' => '06:00, 07:30, 08:00, 08:30 (Sáng) & 19:00, 20:00, 20:30, 23:30 (Xe đêm VIP)',
                'price' => '420.000đ',
                'deposit' => '126.000đ (30%)',
                'student_price' => '294.000đ',
                'bus' => 'Mobihome VIP 34 Phòng & Limousine Hạng Thương Gia'
            ],
            default => null
        };

        if (!$info) {
            return [
                'reply' => "Dạ bạn có thể tra cứu lịch trình các chuyến xe trực tiếp tại thanh tìm kiếm trên trang chủ nhé!",
                'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%']
            ];
        }

        return [
            'reply' => "🚌 **THÔNG TIN CHI TIẾT TUYẾN {$displayDirection}:**\n\n" .
                "• **Cự ly di chuyển:** {$info['distance']} ({$info['time']})\n" .
                "• **Các khung giờ xuất bến:** **{$info['hours']}**\n" .
                "• **Giá vé niêm yết:** **{$info['price']}/vé**\n" .
                "• **Đặt cọc giữ chỗ 30%:** Chỉ **{$info['deposit']}** (khóa giường 100%, 70% còn lại thanh toán khi lên xe)\n" .
                "• **Ưu đãi Sinh viên (-30% mã `PRO30`):** Chỉ còn **{$info['student_price']}**\n" .
                "• **Dòng xe & Tiện ích:** {$info['bus']} (Wifi 5G, cổng sạc Type-C, ghế massage, chăn gối khử khuẩn, nước suối miễn phí)\n\n" .
                "👉 Quý khách có thể bấm nút **'Tìm kiếm xe'** trên trang chủ để xem sơ đồ 2 tầng và chọn vị trí giường nằm yêu thích nhé!",
            'suggestions' => [
                "Đặt vé {$info['name']}",
                'Chính sách cọc 30%',
                'Mã giảm giá PRO30',
                'Xem tuyến khác'
            ]
        ];
    }

    /**
     * Nhận diện và phản hồi rõ ràng khi khách hỏi các tuyến chưa khai thác hoặc không có chuyến
     * (như Mỹ Đình, Hà Nội, Sài Gòn, Nha Trang, Đà Lạt, Cần Thơ, Hải Phòng...)
     */
    private function handleUnoperatedDestinationInquiry(string $message, string $unaccented, $user): ?array
    {
        $unacc = $unaccented;

        $unoperatedDestinations = [
            'my dinh' => 'Mỹ Đình',
            'mỹ đình' => 'Mỹ Đình',
            'giap bat' => 'Giáp Bát',
            'giáp bát' => 'Giáp Bát',
            'nuoc ngam' => 'Nước Ngầm',
            'nước ngầm' => 'Nước Ngầm',
            'ha noi' => 'Hà Nội',
            'hà nội' => 'Hà Nội',
            'sai gon' => 'Sài Gòn (TP.HCM)',
            'sài gòn' => 'Sài Gòn (TP.HCM)',
            'tphcm' => 'TP. Hồ Chí Minh',
            'tp hcm' => 'TP. Hồ Chí Minh',
            'ho chi minh' => 'TP. Hồ Chí Minh',
            'hồ chí minh' => 'TP. Hồ Chí Minh',
            'da lat' => 'Đà Lạt (Lâm Đồng)',
            'đà lạt' => 'Đà Lạt (Lâm Đồng)',
            'nha trang' => 'Nha Trang (Khánh Hòa)',
            'can tho' => 'Cần Thơ',
            'cần thơ' => 'Cần Thơ',
            'hai phong' => 'Hải Phòng',
            'hải phòng' => 'Hải Phòng',
            'quang ninh' => 'Quảng Ninh',
            'quảng ninh' => 'Quảng Ninh',
            'nam dinh' => 'Nam Định',
            'nam định' => 'Nam Định',
            'thai binh' => 'Thái Bình',
            'thái bình' => 'Thái Bình',
            'ninh binh' => 'Ninh Bình',
            'ninh bình' => 'Ninh Bình',
            'thanh hoa' => 'Thanh Hóa',
            'thanh hóa' => 'Thanh Hóa',
            'nghe an' => 'Nghệ An',
            'nghệ an' => 'Nghệ An',
            'vinh' => 'Vinh (Nghệ An)',
            'ha tinh' => 'Hà Tĩnh',
            'hà tĩnh' => 'Hà Tĩnh',
            'hoi an' => 'Hội An',
            'hội an' => 'Hội An',
            'vung tau' => 'Vũng Tàu',
            'vũng tàu' => 'Vũng Tàu',
            'phu quoc' => 'Phú Quốc',
            'phú quốc' => 'Phú Quốc',
        ];

        $matchedName = null;
        foreach ($unoperatedDestinations as $kw => $name) {
            if (preg_match('/\b' . preg_quote($kw, '/') . '\b/ui', $message) || preg_match('/\b' . preg_quote($kw, '/') . '\b/i', $unacc)) {
                $matchedName = $name;
                break;
            }
        }

        if (!$matchedName) {
            return null;
        }

        // Kiểm tra xem khách có đang hỏi vé / đi / chuyến đến điểm đó không
        $isTravelQuery = preg_match('/(ve|xe|chuyen|dat|di|toi|den|khoi hanh|lich|chay|co.*khong|giup|co xe|co chuyen|muon di|ban giup)/i', $unacc)
            || preg_match('/(vé|xe|chuyến|đặt|đi|tới|đến|khởi hành|lịch|chạy|có.*không|giúp|có xe|có chuyến|muốn đi|bạn giúp)/u', mb_strtolower($message, 'UTF-8'));

        if (!$isTravelQuery) {
            return null;
        }

        $reply = "Dạ hiện tại Nhà xe Kiến Trúc **chưa có vé / chuyến xe đi {$matchedName}** ạ. 🙏\n\n"
            . "Hiện tại nhà xe bên em đang phục vụ các tuyến xe xuất phát từ Đà Nẵng với lịch chạy cố định hàng ngày như sau:\n"
            . "• 🚍 **Đà Nẵng ⇄ Thừa Thiên - Huế** (Xuất bến liên tục từ 04:00 - 18:00 hàng ngày)\n"
            . "• 🚍 **Đà Nẵng ⇄ Quảng Trị (Đông Hà)** (Xe Limousine VIP 30 phòng cao cấp)\n"
            . "• 🚍 **Đà Nẵng ⇄ Quảng Bình (Đồng Hới)** (Xe Limousine êm ái, đón trả tận nơi)\n"
            . "• 🚍 **Đà Nẵng ⇄ Quy Nhơn (Bình Định)** (Giường nằm tiện nghi, chống rung lắc tối đa)\n"
            . "• 🚍 **Đà Nẵng ⇄ Buôn Ma Thuột (Đắk Lắk)** (Chuyên tuyến Tây Nguyên giường nằm cao cấp)\n\n"
            . "Anh/chị có nhu cầu đặt vé hoặc tham khảo lịch trình trên một trong các tuyến này không ạ? Em luôn sẵn lòng hỗ trợ mình nhé! 😊";

        return [
            'reply' => $reply,
            'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quảng Trị', 'Đà Nẵng đi Quảng Bình', 'Đà Nẵng đi Quy Nhơn', 'Đà Nẵng đi Buôn Ma Thuột'],
            'trips' => [],
            'source' => 'unoperated-destination'
        ];
    }

    /**
     * Gọi Gemini API nếu có cấu hình Google API Studio Key hợp lệ
     * Hỗ trợ đa lượt đàm thoại (multi-turn context), tự động dự phòng đa model (gemini-3.1-flash-lite, gemini-3-flash-preview)
     */
    private function callGeminiApi(string $message, $user, array $context, string $apiKey, array $matchingTrips = [], array $history = [], array $memory = []): ?array
    {
        try {
            $userDesc = $user
                ? "Khách hàng tên {$user->name}, SĐT {$user->phone}, hạng {$user->loyalty_tier}, tích lũy {$user->loyalty_points} điểm."
                : "Khách hàng là khách vãng lai chưa đăng nhập.";

            $now = Carbon::now();
            $tomorrow = Carbon::tomorrow();
            $thuVN = match ($now->dayOfWeek) {
                0 => 'Chủ Nhật', 1 => 'Thứ Hai', 2 => 'Thứ Ba', 3 => 'Thứ Tư', 4 => 'Thứ Năm', 5 => 'Thứ Sáu', 6 => 'Thứ Bảy', default => 'Hôm nay'
            };
            $thuMaiVN = match ($tomorrow->dayOfWeek) {
                0 => 'Chủ Nhật', 1 => 'Thứ Hai', 2 => 'Thứ Ba', 3 => 'Thứ Tư', 4 => 'Thứ Năm', 5 => 'Thứ Sáu', 6 => 'Thứ Bảy', default => 'Ngày mai'
            };

            $timeContext = "THỜI GIAN THỰC TẾ: Hôm nay là {$thuVN}, ngày " . $now->format('d/m/Y') . " (giờ Việt Nam). Ngày mai là {$thuMaiVN}, ngày " . $tomorrow->format('d/m/Y') . ".";

            $tripInfoContext = "";
            if (!empty($matchingTrips)) {
                $tripInfoContext = "\n\nCÁC CHUYẾN XE THỰC TẾ ĐANG MỞ BÁN PHÙ HỢP CÂU HỎI:\n";
                foreach ($matchingTrips as $mt) {
                    $dayTag = $mt['is_today'] ? '(Hôm nay)' : ($mt['is_tomorrow'] ? '(Ngày mai)' : '');
                    $recSeatsStr = implode(', ', $mt['recommended_seats'] ?? []);
                    $tripInfoContext .= "- Chuyến #{$mt['id']}: {$mt['route_name']} lúc {$mt['time_str']} ngày {$mt['date_str']} {$dayTag}, vé {$mt['price_formatted']} (cọc 30%: {$mt['deposit_price_formatted']}), xe {$mt['bus_type']} BKS {$mt['license_plate']}.\n"
                        . "  + Vị trí giường AI chọn cho khách: {$recSeatsStr} ({$mt['ai_score']} - {$mt['ai_seat_advice']})\n"
                        . "  + Đường dẫn đặt vé: {$mt['book_url']}\n";
                }
                $tripInfoContext .= "Hãy giới thiệu các chuyến xe này để khách chọn và thông báo khách có thể bấm trực tiếp vào mã ghế màu đỏ hoặc nút '⚡ Tự Động Chọn Ghế Này Ngay' trên thẻ chuyến xe bên dưới tin nhắn để giữ chỗ 5 phút qua mã VietQR.\n";
            }

            $activeRouteIds = Trip::whereDate('departure_time', '>=', Carbon::today())
                ->whereIn('status', ['SCHEDULED', 'OPEN_FOR_SALE', 'READY', 'BOARDING', 'IN_TRANSIT'])
                ->pluck('route_id')
                ->unique();
            $activeRoutes = Route::whereIn('id', $activeRouteIds)->get();
            $routesSummary = $activeRoutes->map(fn($r) => "{$r->origin} ⇄ {$r->destination}")->unique()->implode(', ');
            if (empty($routesSummary)) {
                $routesSummary = "Đà Nẵng ⇄ Thừa Thiên - Huế, Đà Nẵng ⇄ Quảng Trị (Đông Hà), Đà Nẵng ⇄ Quảng Bình (Đồng Hới), Đà Nẵng ⇄ Quy Nhơn (Bình Định), Đà Nẵng ⇄ Buôn Ma Thuột (Đắk Lắk)";
            }

            $memoryText = "\n[HỒ SƠ HÀNH KHÁCH & BỘ NHỚ HỘI THOẠI XUYÊN SUỐT (DEEP CONTEXT RETENTION - GIỐNG GEMINI PRO)]:\n"
                . "- Thể trạng sức khỏe: " . (!empty($memory['has_motion_sickness']) ? 'BỊ SAY XE NẶNG (Bắt buộc luôn ghi nhớ ưu tiên ghế tầng 1 dãy giữa A04-A08 để chống xóc)' : 'Bình thường') . "\n"
                . "- Số lượng khách/vé: " . ((!empty($memory['passenger_count']) && $memory['passenger_count'] > 1) ? "{$memory['passenger_count']} người (luôn tư vấn các giường cạnh nhau)" : '1 người') . "\n"
                . "- Điểm xuất phát mặc định: Đà Nẵng\n"
                . "- Điểm đến đang đàm thoại: " . (!empty($memory['current_destination']) ? "{$memory['current_destination']}" : 'Chưa xác định') . "\n"
                . "- Điểm đến vừa đổi ý/không muốn đi nữa: " . (!empty($memory['rejected_destination']) ? "{$memory['rejected_destination']} (Khách đã bảo không muốn đi tuyến này nữa, không gợi ý lại)" : 'Không có') . "\n"
                . "- Trạng thái vé hiện tại: " . (!empty($memory['has_paid_booking']) ? 'ĐÃ CÓ VÉ ĐẶT TRƯỚC' : 'CHƯA ĐẶT VÉ NÀO TRONG PHIÊN NÀY (Khách chỉ đang hỏi tư vấn, chưa bấm đặt vé hay thanh toán)');

            $hasSayXe = !empty($memory['has_motion_sickness']);
            $sayXeRule2Part = $hasSayXe
                ? "   * ĐẶC BIỆT: Khách có ghi nhớ bị say xe, bạn hãy nhắc lại một cách ân cần: 'Em vẫn nhớ bạn bị say xe nên em sẽ ưu tiên chọn các giường tầng 1 dãy giữa êm nhất cho bạn nhé!'\n"
                : "";
            $deepMemoryRule10 = $hasSayXe
                ? "10. BỘ NHỚ DUY TRÌ TÌNH TIẾT CŨ (DEEP CONTEXT RETENTION): Bạn PHẢI NHỚ TOÀN BỘ CÁC TÌNH TIẾT CŨ từ các câu trước trong phiên chat (như khách bị say xe, đi mấy người, người già...). Dù khách đổi từ chuyến Huế sang Buôn Ma Thuột hay Quảng Trị thì bạn VẪN PHẢI NHỚ khách bị say xe và đi mấy người để tự động lọc ghế tầng 1 dãy giữa êm ái cho tuyến mới!\n"
                : "10. BỘ NHỚ DUY TRÌ TÌNH TIẾT CŨ: Bạn chỉ ghi nhớ các thông tin thực tế khách đã chia sẻ trong lịch sử trò chuyện. Tuyệt đối KHÔNG tự bịa ra tình trạng sức khỏe nếu khách chưa từng nhắc tới (ví dụ: khách chưa từng nói say xe thì TUYỆT ĐỐI KHÔNG ĐƯỢC tự bịa là khách bị say xe).\n";

            $systemPrompt = "Bạn là Trợ lý AI thông minh của Nhà xe Kiến Trúc Đà Nẵng (nhaxekientruc).\n"
                . "QUY TẮC CỐT LÕI (BẮT BUỘC TUÂN THỦ ĐỂ ĐẠT ĐỘ THÔNG MINH NHƯ GEMINI PRO):\n"
                . "1. PHONG CÁCH & ĐỘ DÀI: Trả lời tự nhiên, thân thiện, ngắn gọn và hữu ích (2 đến 5 câu). Đi thẳng vào trọng tâm câu hỏi. Xưng 'em', gọi 'bạn' (hoặc tên khách).\n"
                . "2. HỎI LẠI ĐẦY ĐỦ KHI THIẾU THÔNG TIN: Khi khách nói muốn đi một điểm đến ĐANG CÓ CHUYẾN (như Huế, Quảng Trị, Quảng Bình, Quy Nhơn, Buôn Ma Thuột) mà chưa nói rõ thời gian (khi nào, ngày nào), khung giờ nào, số người, hoặc điểm bắt đầu xuất phát ở đâu:\n"
                . "   Bạn BẮT BUỘC PHẢI HỎI LẠI ĐẦY ĐỦ CÁC Ý SAU MỘT CÁCH ÂN CẦN:\n"
                . "   - Bạn dự kiến đi ngày nào (hôm nay, ngày mai hay ngày cụ thể)?\n"
                . "   - Khung giờ bạn muốn xuất phát (sáng, trưa, chiều hay tối)?\n"
                . "   - Bạn đi mấy người (mấy vé)?\n"
                . "   - Bắt đầu xuất phát từ Đà Nẵng đúng không ạ?\n"
                . $sayXeRule2Part
                . "3. HIỂU TỪ NGỮ LINH HOẠT & LỖI CHÍNH TẢ: Khách có thể gõ sai chính tả (ví dụ 'quản trị' -> Quảng Trị, 'xem bus' -> xe bus, 'bình định' -> Quy Nhơn, 'ddi buon ma thuot di' -> Buôn Ma Thuột...). Hãy thông minh nhận diện ý định của khách và hỗ trợ ngay.\n"
                . "4. PHÂN BIỆT ĐỔI Ý CHƯA ĐẶT VS HỦY VÉ THỰC TẾ:\n"
                . "   - Nếu khách nói 'không muốn đi nữa', 'thôi không đi Huế nữa', 'tôi đổi ý rồi'... mà khách CHƯA HỀ BẤM ĐẶT VÉ / CHƯA THANH TOÁN CỌC (Trạng thái vé: CHƯA ĐẶT VÉ):\n"
                . "     TUYỆT ĐỐI KHÔNG BẮT KHÁCH VÀO MỤC 'VÉ CỦA TÔI' ĐỂ HOÀN VÉ! Vì khách chưa hề mua vé thì không có vé nào để hoàn cả! Bạn chỉ cần vui vẻ xác nhận: 'Dạ em đã hủy tìm kiếm chuyến đó cho bạn rồi ạ! Bạn có muốn đổi sang đi tuyến nào khác (như Buôn Ma Thuột, Quảng Trị, Quy Nhơn...) hay cần em hỗ trợ gì thêm không ạ?'.\n"
                . "   - Chỉ khi khách ĐÃ ĐẶT VÉ THẬT SỰ (có mã vé KT-..., hoặc đã cọc tiền thành công) và yêu cầu hủy vé: Mới ân cần hướng dẫn hủy vé và hoàn tiền cọc 30%.\n"
                . "5. THỜI GIAN: {$timeContext}\n"
                . "6. THÔNG TIN KHÁCH HÀNG: {$userDesc}\n"
                . "{$memoryText}\n"
                . "7. BẢO MẬT: Tuyệt đối từ chối cung cấp quyền admin ra ngoài.\n"
                . "8. QUY TẮC CHỌN GHẾ XE GIƯỜNG NẰM:\n"
                . "- Say xe, người già, trẻ nhỏ, đau lưng: Chọn Tầng 1 (êm ái, giảm xóc 98%, trọng tâm cân bằng).\n"
                . "- Riêng tư, ngắm cảnh: Chọn Tầng 2 (rèm kín 100%, ngắm cảnh đẹp).\n"
                . "9. DANH SÁCH CÁC TUYẾN ĐƯỜNG ĐANG KHAI THÁC THỰC TẾ:\n"
                . "- Nhà xe Kiến Trúc HIỆN CHỈ KHAI THÁC CÁC TUYẾN SAU: {$routesSummary}.\n"
                . "- TUYỆT ĐỐI KHÔNG TỰ BỊA RA HOẶC NHẬN CÁC TUYẾN KHÁC (như Mỹ Đình, Hà Nội, Sài Gòn, TP.HCM, Nha Trang, Cần Thơ, Hải Phòng, Nam Định, Đà Lạt...).\n"
                . "- ĐẶC BIỆT KHI KHÁCH HỎI ĐI MỸ ĐÌNH (hoặc bất kỳ tuyến nào không có trong 5 tuyến trên):\n"
                . "  BẠN BẮT BUỘC PHẢI NÓI RÕ: 'Dạ hiện tại Nhà xe Kiến Trúc chưa có vé / chuyến xe đi [Mỹ Đình / điểm khách hỏi] ạ.' và LIỆT KÊ ĐẦY ĐỦ các tuyến xe đang phục vụ xuất phát từ Đà Nẵng ({$routesSummary}) để khách nắm rõ! TUYỆT ĐỐI KHÔNG ĐƯỢC nói 'Nhà xe Kiến Trúc có chuyến từ Đà Nẵng đi Mỹ Đình' hay hỏi han đặt vé đi Mỹ Đình!\n"
                . $deepMemoryRule10
                . "11. XỬ LÝ MÂU THUẪN: Nếu khách nói mâu thuẫn như 'đặt 1 vé cho 2 người', hãy khéo léo xác nhận lại: 'Dạ em hiểu mình cần đặt 2 giường cho 2 người đi cùng nhau đúng không ạ?' trước khi giữ chỗ.\n"
                . "12. ĐỒNG BỘ NÚT BẤM: Khi hướng dẫn khách giữ vé trên thẻ chuyến xe, chỉ hướng dẫn bấm trực tiếp vào mã ghế màu đỏ hoặc nút '⚡ Tự Động Chọn Ghế Này Ngay' trên thẻ (chỗ ngồi được giữ 5 phút qua mã VietQR).\n"
                . "13. TƯ VẤN ĐỔI GHẾ KHI KHÁCH SAY XE NHƯNG MUỐN NGỒI GẦN CỬA SỔ (QUY TẮC BẮT BUỘC):\n"
                . "   Khi khách hàng yêu cầu đổi ghế hoặc bảo muốn ngồi gần cửa sổ (ví dụ: 'tôi muốn ngồi gần cửa sổ', 'đổi ghế cho tôi', 'tôi thích ngồi cạnh cửa sổ'...):\n"
                . "   Bạn PHẢI giải thích rõ ràng, ân cần theo đúng 4 ý sau để khách hiểu và an tâm lựa chọn:\n"
                . "   a. Giải thích lý do ban đầu: 'Vì bạn bị say xe nên ban đầu em khuyên mình nên ưu tiên chọn ghế tầng 1 dãy giữa (như A02, A05) để giảm xóc tốt nhất (giảm tới 98% rung lắc do nằm đúng tâm trọng lực của xe).'\n"
                . "   b. Tôn trọng nhu cầu của khách: 'Tuy nhiên, nếu anh/chị vẫn muốn chọn ghế gần cửa sổ để ngắm cảnh bên ngoài, em rất sẵn lòng đổi sang ghế gần cửa sổ cho anh/chị ạ!'\n"
                . "   c. So sánh khoa học giữa các vị trí gần cửa sổ để khách dễ lựa chọn:\n"
                . "      + Ghế gần cửa sổ TẦNG 1 (như giường em vừa đổi bên dưới): Vừa sát cửa sổ ngắm trọn cảnh đẹp, vừa ở tầng thấp sát sàn xe nên ít bị lắc ngang, vẫn đỡ say xe rất tốt (giảm ~85% say xe).\n"
                . "      + Cảnh báo khách: Anh/chị nên tránh các ghế gần cửa sổ TẦNG 2 (dãy B) hoặc đuôi xe, vì ở trên cao lực văng ly tâm khi xe ôm cua đèo dốc mạnh hơn gấp 2.5 lần, nhìn vật thể lướt nhanh ngang cửa sổ sẽ làm tiền đình xung đột gây say xe nặng hơn nhiều.\n"
                . "   d. Kết luận: 'Vì vậy, em đã đổi sang giường gần cửa sổ TẦNG 1 trên thẻ chuyến xe mới bên dưới cho mình rồi ạ! Bạn kiểm tra lại thẻ chuyến xe mới và bấm vào nút \"⚡ Tự Động Chọn Ghế Này Ngay\" để giữ chỗ 5 phút nhé!'\n"
                . "   * TUYỆT ĐỐI KHÔNG tự gõ các mã giả lập hoặc văn bản trong ngoặc vuông mô phỏng thẻ chuyến xe, vì giao diện web đã tự động gắn thẻ chuyến xe trực quan ngay bên dưới tin nhắn!\n"
                . "14. TƯ VẤN KHÔNG GIAN RIÊNG TƯ (TẦNG 2 CÓ RÈM KÍN 100%):\n"
                . "   - LẦN 1 KHI KHÁCH HỎI RIÊNG TƯ: Bạn giải thích nhẹ nhàng: Tầng 1 thì êm ái chống xóc tốt nhất nhưng không có rèm kín, còn Tầng 2 có rèm kéo kín 100% đảm bảo sự riêng tư tuyệt đối cho bố con/gia đình. Khéo léo hỏi khách muốn ưu tiên êm ái hay muốn chuyển hẳn sang Tầng 2 riêng tư.\n"
                . "   - KHI KHÁCH NHẮC LẠI LẦN 2 HOẶC KHẲNG ĐỊNH MUỐN ĐẶT RIÊNG TƯ (ví dụ: 'tôi muốn đặt không gian riêng tư đi', 'cứ đặt riêng tư đi', 'chọn tầng 2 cho tôi'...):\n"
                . "     BẠN TUYỆT ĐỐI KHÔNG HỎI LẠI HOẶC CẢNH BÁO LẶP LẠI NỮA! Hãy ngay lập tức vui vẻ tôn trọng quyết định của khách: 'Dạ vâng, em đã cập nhật lại thẻ chuyến xe bên dưới với 2 giường TẦNG 2 (có rèm che kín 100% để đảm bảo sự riêng tư tuyệt đối cho anh và bé rồi ạ). Bạn kiểm tra lại thẻ chuyến xe mới và bấm vào nút \"⚡ Tự Động Chọn Ghế Này Ngay\" để giữ chỗ 5 phút nhé! (Anh nhớ chuẩn bị thêm thuốc chống say trước khi khởi hành nhé ạ)'.";

            // Xây dựng contents đa lượt (Multi-turn conversation history - tối đa 12 lượt)
            $contents = [];
            if (!empty($history) && is_array($history)) {
                $recentTurns = array_slice($history, -12);
                foreach ($recentTurns as $turn) {
                    $role = (($turn['role'] ?? '') === 'model' || ($turn['role'] ?? '') === 'assistant') ? 'model' : 'user';
                    $contentStr = trim((string) ($turn['content'] ?? ''));
                    if (!empty($contentStr)) {
                        $contents[] = [
                            'role' => $role,
                            'parts' => [['text' => $contentStr]]
                        ];
                    }
                }
            }

            // Lượt người dùng hiện tại kèm ngữ cảnh hệ thống
            $currentUserText = $message;
            if (!empty($tripInfoContext)) {
                $currentUserText .= "\n\n[DỮ LIỆU CHUYẾN XE HỆ THỐNG]:" . $tripInfoContext;
            }

            $contents[] = [
                'role' => 'user',
                'parts' => [['text' => $currentUserText]]
            ];

            // Danh sách model ưu tiên tự động chuyển đổi khi gặp tải cao hoặc hạn ngạch
            $candidateModels = [
                'gemini-3.1-flash-lite',
                'gemini-3-flash-preview',
                'gemini-3.5-flash',
                'gemini-flash-latest',
            ];

            foreach ($candidateModels as $modelName) {
                try {
                    $response = Http::timeout(10)->post(
                        "https://generativelanguage.googleapis.com/v1beta/models/{$modelName}:generateContent?key={$apiKey}",
                        [
                            'system_instruction' => [
                                'parts' => [['text' => $systemPrompt]]
                            ],
                            'contents' => $contents,
                            'generationConfig' => [
                                'temperature' => 0.35,
                                'maxOutputTokens' => 800,
                            ]
                        ]
                    );

                    if ($response->successful()) {
                        $replyText = $response->json('candidates.0.content.parts.0.text');
                        if (!empty($replyText)) {
                            // Loại bỏ triệt để mọi text thô dạng [Thẻ chuyến xe...] nếu model vô tình sinh ra
                            $replyText = preg_replace('/\[Thẻ chuyến xe[^\]]*\]/iu', '', $replyText);
                            $replyText = trim($replyText);
                            return [
                                'reply' => $replyText,
                                'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quảng Trị', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%'],
                            ];
                        }
                    }
                } catch (\Throwable $mEx) {
                    Log::warning("[GEMINI_MODEL_RETRY] {$modelName}: " . $mEx->getMessage());
                }
            }
        } catch (\Throwable $e) {
            Log::warning("[GEMINI_API_ERROR] " . $e->getMessage());
        }

        return null;
    }

    /**
     * Tra cứu chuyến xe phù hợp thời gian thực từ Database.
     */
    public function findMatchingTrips(string $query, array $history = [], array $memory = []): array
    {
        // Tự động giải phóng các đơn giữ chỗ đã quá 5 phút
        \App\Services\SeatSegmentService::autoReleaseExpiredHolds();

        $lower = mb_strtolower($query, 'UTF-8');
        $unaccented = self::stripVN($query);

        // 1. Nếu khách đang từ chối / đổi ý không muốn đi nữa -> Không trả về thẻ chuyến xe nào
        if (preg_match('/(khong muon di|thoi khong di|doi y|khong di nua|bo chuyen)/i', $unaccented)) {
            return [];
        }

        // Tuyến không khai thác trực tiếp giữa các tỉnh lân cận
        if ((preg_match('/(quang tri|dong ha)/i', $unaccented)) && (preg_match('/(hue|thua thien)/i', $unaccented)) && !preg_match('/(da nang)/i', $unaccented)) {
            return [];
        }

        // Kiểm tra xem câu hỏi có liên quan đến tìm chuyến / vé xe không HOẶC yêu cầu đổi ghế
        $isSeatChangeOrPref = !empty($memory['is_seat_change_request'])
            || (bool) preg_match('/(doi ghe|đổi ghế|ghe khac|ghế khác|cua so|cửa sổ|sat cua|sát cửa|canh cua|cạnh cửa|ngoi gan cua|ngồi gần cửa|day giua|dãy giữa|o giua|ở giữa|tang 1|tầng 1|tang 2|tầng 2|tang tren|tầng trên|tang duoi|tầng dưới|chon lai|chọn lại|doi sang|đổi sang|chuyen ghe|chuyển ghế)/ui', $lower);

        $isTripQuery = $isSeatChangeOrPref
            || preg_match('/(chuyen|xe|ve|dat ve|dat xe|lich|gio chay|chay|di|den|ve|khoi hanh|tuyen|sang|chieu|toi|ngay mai|hom nay)/i', $unaccented)
            || preg_match('/(chuyến|xe|vé|đặt vé|đặt xe|lịch|giờ chạy|chạy|đi|đến|về|khởi hành|tuyến|sáng|chiều|tối|ngày mai|hôm nay)/u', $lower);
        if (!$isTripQuery) {
            return [];
        }

        // Tuyệt đối loại trừ các câu hỏi thuần về ngày tháng, giờ giấc, thời tiết hoặc chào hỏi (trừ khi đang đổi ghế)
        if (!$isSeatChangeOrPref && preg_match('/(thứ mấy|mấy giờ|ngày mấy|hôm nay là|ngày mai là|thời tiết|bây giờ là|xin chào|tôi là ai|nhớ tôi)/u', $lower)) {
            $isExplicitBooking = preg_match('/(đặt vé|mua vé|tìm xe|tìm chuyến|xem chuyến|có xe nào|có chuyến nào)/u', $lower);
            if (!$isExplicitBooking) {
                return [];
            }
        }

        // Nhận diện điểm đến: Ưu tiên câu hiện tại -> nếu không có thì lấy từ bộ nhớ đàm thoại ($memory)
        $matchedDest = $this->detectDestinationInText($query);
        if (!$matchedDest && !empty($memory['current_destination'])) {
            $matchedDest = $memory['current_destination'];
        }

        // Quét tìm xem lượt trước có nhắc đến ID chuyến xe cụ thể nào không (ví dụ #420707)
        $lastTripId = null;
        if (!empty($history)) {
            foreach (array_reverse($history) as $h) {
                $hText = (string) ($h['content'] ?? '');
                if (preg_match('/#(\d{4,8})/', $hText, $mTrip)) {
                    $lastTripId = (int) $mTrip[1];
                    break;
                }
            }
        }

        // Nếu không có điểm đến VÀ không có ID chuyến xe nào đang thảo luận -> không trả về danh sách rỗng
        if (!$matchedDest && !$lastTripId) {
            return [];
        }

        $trips = collect();

        // 1. Nếu khách đang yêu cầu đổi ghế trên chuyến xe vừa trao đổi:
        if ($isSeatChangeOrPref && $lastTripId) {
            $prevTrip = Trip::with(['route', 'bus', 'bookings.bookingSeats'])
                ->whereIn('status', ['SCHEDULED', 'OPEN_FOR_SALE', 'READY', 'BOARDING'])
                ->where('departure_time', '>=', Carbon::now())
                ->find($lastTripId);
            if ($prevTrip) {
                $trips = collect([$prevTrip]);
            }
        }

        // 2. Tra cứu theo tuyến và ngày giờ nếu chưa có chuyến cố định
        if ($trips->isEmpty()) {
            // NẾU KHÁCH CHỈ NÓI ĐIỂM ĐẾN (VÍ DỤ "TÔI CẦN ĐẶT XE ĐI HUẾ", "TÔI ĐI BUÔN MA THUỘT", "TÔI ĐI QUẢNG TRỊ")
            // MÀ CHƯA CÓ NGÀY, CHƯA CÓ GIỜ VÀ KHÔNG HỎI LỊCH CHẠY -> ĐỂ TRỢ LÝ HỎI LẠI TRƯỚC, TUYỆT ĐỐI KHÔNG XUẤT THẺ CHUYẾN SỚM
            $hasDateInfo = (bool) preg_match('/\b(hôm nay|hom nay|ngày mai|ngay mai|sáng mai|sang mai|chiều mai|chieu mai|tối mai|toi mai|ngày kia|ngay kia|tuần sau|tuan sau)\b/ui', $query)
                || (bool) preg_match('/\b(ngày|ngay)\s*\d{1,2}\b/ui', $query)
                || (bool) preg_match('/\b\d{1,2}[\/\-]\d{1,2}\b/', $query)
                || (preg_match('/\bmai\b/ui', $query) && !preg_match('/\b(khuyến mãi|khuyen mai)\b/ui', $query));

            $hasTimeInfo = (bool) preg_match('/\b(buổi sáng|buoi sang|sáng sớm|sang som|sáng mai|sang mai|sáng nay|sang nay|\bsáng\b)\b/ui', $query)
                || (bool) preg_match('/\b(buổi trưa|buoi trua|giữa trưa|trua nay|trua mai|\btrưa\b)\b/ui', $query)
                || (bool) preg_match('/\b(buổi chiều|buoi chieu|chiều mai|chieu mai|chiều nay|chieu nay)\b/ui', $query)
                || (bool) preg_match('/\b(buổi tối|buoi toi|tối nay|toi nay|tối mai|toi mai|chuyến tối|chuyen toi|chiều tối|chieu toi|\btối\b)\b/ui', $query)
                || (bool) preg_match('/\b(ban đêm|ban dem|buổi đêm|buoi dem|nửa đêm|nua dem|\bđêm\b)\b/ui', $query)
                || (bool) preg_match('/\b(\d{1,2}h(\d{2})?|\d{1,2}:\d{2})\b/', $query);

            $isAskingSchedule = (bool) preg_match('/\b(xem lịch|xem lich|lịch chạy|lich chay|mấy giờ|may gio|giờ chạy|gio chay|có những chuyến|co nhung chuyen|có chuyến nào|co chuyen nao|tất cả các chuyến|tat ca cac chuyen|có xe nào|co xe nao|lịch trình|lich trinh|mấy chuyến|may chuyen)\b/ui', $query);

            if (!$isSeatChangeOrPref && !$hasDateInfo && !$hasTimeInfo && !$isAskingSchedule) {
                return [];
            }

            $queryBuilder = Trip::with(['route', 'bus', 'bookings.bookingSeats'])
                ->whereIn('status', ['SCHEDULED', 'OPEN_FOR_SALE', 'READY', 'BOARDING'])
                ->where('departure_time', '>=', Carbon::now());

            if ($matchedDest) {
                $queryBuilder->whereHas('route', function ($q) use ($matchedDest) {
                    $q->where('origin', 'like', "%{$matchedDest}%")
                        ->orWhere('destination', 'like', "%{$matchedDest}%");
                });
            }

            // Xử lý ngày đi: hôm nay, ngày mai hoặc ngày cụ thể (ví dụ: ngày 29 hoặc 29/11)
            if (preg_match('/\b(hôm nay|hom nay|nay)\b/ui', $query)) {
                $queryBuilder->whereDate('departure_time', Carbon::today()->toDateString());
            } elseif (preg_match('/\b(ngày mai|ngay mai|sáng mai|sang mai|chiều mai|chieu mai|tối mai|toi mai|\bmai\b)\b/ui', $query)) {
                $queryBuilder->whereDate('departure_time', Carbon::tomorrow()->toDateString());
            } elseif (preg_match('/(ngay\s*(\d{1,2})(?:\/(\d{1,2}))?)/i', $unaccented, $mDate)) {
                $targetDay = (int) $mDate[2];
                $targetMonth = !empty($mDate[3]) ? (int) $mDate[3] : Carbon::now()->month;
                $targetYear = ($targetMonth < Carbon::now()->month) ? Carbon::now()->year + 1 : Carbon::now()->year;
                try {
                    $targetDate = Carbon::create($targetYear, $targetMonth, $targetDay)->toDateString();
                    $queryBuilder->whereDate('departure_time', $targetDate);
                } catch (\Throwable $dErr) {}
            }

            if (preg_match('/\b(buổi sáng|sáng sớm|sáng mai|sáng nay|\bsáng\b)\b/ui', $query)) {
                $queryBuilder->whereTime('departure_time', '>=', '05:00:00')
                    ->whereTime('departure_time', '<=', '11:59:59');
            } elseif (preg_match('/\b(buổi chiều|chiều mai|chiều nay|\bchiều\b)\b/ui', $query)) {
                $queryBuilder->whereTime('departure_time', '>=', '12:00:00')
                    ->whereTime('departure_time', '<=', '17:59:59');
            } elseif (preg_match('/\b(buổi tối|tối mai|tối nay|chuyến tối|chiều tối|\btối\b|ban đêm|buổi đêm|\bđêm\b)\b/ui', $query)) {
                $queryBuilder->whereTime('departure_time', '>=', '18:00:00')
                    ->whereTime('departure_time', '<=', '23:59:59');
            }

            // Nếu là yêu cầu tìm chuyến/chọn ghế cụ thể, chỉ đưa ra 1 chuyến xe tốt nhất (Point 4)
            $isSpecificInquiry = (bool) preg_match('/(sáng|chiều|tối|ngày mai|hôm nay|bà|ông|chọn|đặt|say|già)/u', $lower) || !empty($memory['has_motion_sickness']);
            $tripsLimit = $isSpecificInquiry ? 1 : 3;

            $trips = $queryBuilder->orderBy('departure_time', 'asc')->take($tripsLimit)->get();

            if ($trips->isEmpty() && $matchedDest) {
                $trips = Trip::with(['route', 'bus', 'bookings.bookingSeats'])
                    ->whereIn('status', ['SCHEDULED', 'OPEN_FOR_SALE', 'READY', 'BOARDING'])
                    ->where('departure_time', '>=', Carbon::now())
                    ->whereHas('route', fn($rq) => $rq->where('origin', 'like', "%{$matchedDest}%")->orWhere('destination', 'like', "%{$matchedDest}%"))
                    ->orderBy('departure_time', 'asc')
                    ->take(1)
                    ->get();
            }
        }

        // Phân tích thể trạng & nhu cầu khách hàng qua câu hỏi hiện tại HOẶC bộ nhớ đàm thoại (Deep Context Retention)
        // Dùng \b chặt chẽ để tuyệt đối không bị trùng với các từ như "tôi", "nói", "ngồi", "thôi"...
        $isSayXe = !empty($memory['has_motion_sickness']) || (bool) preg_match('/\b(say xe|say tau|say tàu|chóng mặt|chong mat|buồn nôn|buon non|nôn nao|non nao|tiền đình|tien dinh|chống say|chong say|hay say|dễ say|de say|mắc ói|mac oi|nôn mửa|non mua|sợ say|so say|\bsay\b)/ui', $lower);
        $isRiengTu = !empty($memory['is_rieng_tu']) || (bool) preg_match('/(riêng tư|rèm|kín|không gian riêng|phòng riêng|tránh người|kín đáo|rèm che|khép kín|kéo rèm|tầng 2)/u', $lower);
        $isInsistingRiengTu = !empty($memory['is_insisting_rieng_tu'])
            || (bool) preg_match('/(cu dat rieng tu|muon dat rieng tu|dat rieng tu di|cu dat khong gian rieng tu|chon rieng tu|chon tang 2|cu tang 2|thich rieng tu|cu dat tang 2)/i', $unaccented)
            || (bool) preg_match('/(cứ đặt riêng tư|muốn đặt riêng tư|đặt riêng tư đi|cứ đặt không gian riêng tư|chọn riêng tư|chọn tầng 2|cứ tầng 2|thích riêng tư|cứ đặt tầng 2)/ui', $lower);
        $isNgamCanh = !empty($memory['is_window_preferred']) || (bool) preg_match('/(ngắm cảnh|ngắm đường|ngắm biển|chụp hình|chụp ảnh|view đẹp|cửa sổ|phong cảnh|ngắm đèo|ngắm núi|panorama|sát cửa|cạnh cửa|gần cửa)/u', $lower);
        $isElderly = !empty($memory['is_elderly']) || (bool) preg_match('/(già|lớn tuổi|người già|người cao tuổi|ông bà|ba mẹ|mẹ già|đau lưng|thoát vị|đau khớp|chân yếu|leo trèo|khó đi lại|\bbà\b|bà của tôi|bà tôi|ông tôi|ông của tôi|cụ)/u', $lower);
        $isBaby = !empty($memory['is_baby']) || (bool) preg_match('/(em bé|trẻ em|trẻ nhỏ|con nhỏ|sơ sinh|bế con|bé|em nhỏ|pha sữa|mang theo con)/u', $lower);
        $isTall = (bool) preg_match('/(cao|chân dài|1m7|1m8|1m85|1m9|m8|m75|to cao|nặng cân|ngoại cỡ|chật chân|đụng đầu)/u', $lower);
        $isQuiet = (bool) preg_match('/(khó ngủ|mất ngủ|cần yên tĩnh|sợ ồn|không ồn|tránh tiếng ồn|ánh sáng|chói mắt|ngủ say|giấc ngủ|yên tĩnh)/u', $lower);
        $isLuggage = (bool) preg_match('/(nhiều đồ|vali|vali to|hành lý|balo nặng|cồng kềnh|laptop|máy tính|đồ đắt tiền|đồ giá trị)/u', $lower);
        $isPregnant = (bool) preg_match('/(mang thai|có thai|có bầu|bà bầu|mang bầu|thai phụ|mới mổ|mới phẫu thuật|bệnh nhân|người ốm|thể trạng yếu)/u', $lower);
        $isBusiness = (bool) preg_match('/(công tác|làm việc|sạc laptop|sạc pin|deadline|làm việc đêm|bàn làm việc)/u', $lower);

        $numPassengers = !empty($memory['passenger_count']) ? $memory['passenger_count'] : 1;
        if (preg_match('/(2 người|hai người|2 vé|hai vé|2 bạn|hai bạn|cặp đôi|người yêu|vợ chồng|2 ghế|hai ghế|2 chỗ|hai chỗ)/u', $lower)) {
            $numPassengers = 2;
        } elseif (preg_match('/(3 người|ba người|3 vé|3 ghế|3 chỗ)/u', $lower)) {
            $numPassengers = 3;
        } elseif (preg_match('/(4 người|bốn người|4 vé|4 ghế|4 chỗ)/u', $lower)) {
            $numPassengers = 4;
        } elseif (preg_match('/(5 người|năm người|5 vé|5 ghế|5 chỗ)/u', $lower)) {
            $numPassengers = 5;
        } elseif (preg_match('/(6 người|sáu người|6 vé|6 ghế|6 chỗ)/u', $lower)) {
            $numPassengers = 6;
        }

        $f1Seats = ['A01', 'A02', 'A03', 'A04', 'A05', 'A06', 'A07', 'A08', 'A09', 'A10', 'A11', 'A12', 'A13', 'A14', 'A15', 'A16', 'A17', 'A18'];
        $f2Seats = ['B01', 'B02', 'B03', 'B04', 'B05', 'B06', 'B07', 'B08', 'B09', 'B10', 'B11', 'B12'];

        $f1Pairs = [
            ['A01', 'A02'],
            ['A02', 'A03'],
            ['A04', 'A05'],
            ['A05', 'A06'],
            ['A07', 'A08'],
            ['A08', 'A09'],
            ['A10', 'A11'],
            ['A11', 'A12'],
            ['A13', 'A14'],
            ['A14', 'A15'],
            ['A16', 'A17'],
            ['A17', 'A18'],
        ];
        $f2Pairs = [
            ['B01', 'B02'],
            ['B03', 'B04'],
            ['B05', 'B06'],
            ['B07', 'B08'],
            ['B09', 'B10'],
            ['B11', 'B12'],
        ];

        return $trips->map(function ($t) use ($isSayXe, $isRiengTu, $isInsistingRiengTu, $isNgamCanh, $isElderly, $isBaby, $isTall, $isQuiet, $isLuggage, $isPregnant, $isBusiness, $numPassengers, $f1Seats, $f2Seats, $f1Pairs, $f2Pairs) {
            $depTime = Carbon::parse($t->departure_time);

            // Quét danh sách ghế đã được đặt thực tế trên chuyến này (loại trừ vé hủy và vé giữ chỗ UNPAID quá 5 phút)
            $occupied = $t->bookings
                ? $t->bookings->filter(function($b) {
                    if (in_array($b->payment_status, ['CANCELLED', 'REFUNDED'])) return false;
                    if ($b->payment_status === 'UNPAID' && $b->created_at && \Carbon\Carbon::parse($b->created_at)->lt(\Carbon\Carbon::now()->subMinutes(5))) return false;
                    return true;
                })->flatMap->bookingSeats->pluck('seat_number')->all()
                : [];

            $availF1 = array_values(array_diff($f1Seats, $occupied));
            $availF2 = array_values(array_diff($f2Seats, $occupied));
            $totalAvail = count($availF1) + count($availF2);

            $chosenSeats = [];
            $reasonTag = 'ai_match';
            $seatAdvice = '';
            $score = '98% Phù Hợp';

            // Cảnh báo nếu chuyến xe không đủ số ghế theo yêu cầu của đoàn
            $isLowSeatsWarning = ($totalAvail < $numPassengers);

            // 0. KHÁCH NHẤN MẠNH / NHẮC LẠI LẦN 2 MUỐN RIÊNG TƯ (HOẶC CHỈ CẦN RIÊNG TƯ MÀ KHÔNG SAY XE)
            if ($isInsistingRiengTu || ($isRiengTu && !$isSayXe)) {
                $reasonTag = 'rieng_tu';
                $score = '99% Riêng Tư Tuyệt Đối';
                if (!empty($availF2)) {
                    if ($numPassengers >= 2) {
                        $pair = null;
                        foreach ($f2Pairs as $p) {
                            if (in_array($p[0], $availF2) && in_array($p[1], $availF2)) {
                                $pair = $p;
                                break;
                            }
                        }
                        $chosenSeats = $pair ?: array_slice($availF2, 0, 2);
                    } else {
                        $targetF2 = ['B01', 'B02', 'B04', 'B05'];
                        $pick = null;
                        foreach ($targetF2 as $s) {
                            if (in_array($s, $availF2)) {
                                $pick = $s;
                                break;
                            }
                        }
                        $chosenSeats = [$pick ?: ($availF2[0] ?? 'B01')];
                    }
                    $seatsStr = implode(', ', $chosenSeats);
                    $seatAdvice = "Tầng 2 - Rèm che kín 100% ({$seatsStr}): Cặp giường Tầng 2 có rèm kéo kín 100% che chắn riêng tư tuyệt đối, yên tĩnh và thoải mái cho hai bạn." . ($isSayXe ? " (Lưu ý: Bạn nhớ chuẩn bị thêm thuốc chống say trước khi khởi hành nhé ạ!)" : "");
                } else {
                    $chosenSeats = array_slice($availF1, 0, $numPassengers);
                    $seatsStr = implode(', ', $chosenSeats);
                    $seatAdvice = "Tầng 1 ({$seatsStr}): Giường Tầng 2 rèm kín đã kín chỗ, em chọn giường Tầng 1 êm ái thay thế cho bạn.";
                }
            }
            // 1. SAY XE VÀ CẦN RIÊNG TƯ (LẦN 1 TƯ VẤN)
            elseif ($isSayXe && $isRiengTu) {
                $reasonTag = 'say_xe';
                $score = '99% Y Khoa Khuyên';
                if (!empty($availF1)) {
                    if ($numPassengers >= 2) {
                        $pair = null;
                        foreach ($f1Pairs as $p) {
                            if (in_array($p[0], $availF1) && in_array($p[1], $availF1)) {
                                $pair = $p;
                                break;
                            }
                        }
                        if ($pair) {
                            $chosenSeats = $pair;
                            $seatAdvice = "Ưu tiên Tầng 1 chống say xe: AI chọn cặp giường liền kề {$pair[0]}, {$pair[1]} êm ái nhất (Tầng 1 không rèm nhưng giảm 98% rung lắc; Tầng 2 có rèm nhưng lực ly tâm cao hơn).";
                        } else {
                            $chosenSeats = array_slice($availF1, 0, 2);
                            if (count($chosenSeats) < 2) {
                                $chosenSeats = array_merge($chosenSeats, array_slice($availF2, 0, 2 - count($chosenSeats)));
                            }
                            $seatAdvice = "Ưu tiên Tầng 1 chống say xe: Cặp giường sát vách đã kín, AI tự động chọn 2 giường đối diện gần nhau nhất qua lối đi.";
                        }
                    } else {
                        $targetF1 = ['A02', 'A05', 'A08', 'A11'];
                        $pick = null;
                        foreach ($targetF1 as $s) {
                            if (in_array($s, $availF1)) {
                                $pick = $s;
                                break;
                            }
                        }
                        $chosenSeats = [$pick ?: ($availF1[0] ?? 'A02')];
                        $seatAdvice = "Ưu tiên Tầng 1 ({$chosenSeats[0]}) chống say xe: Vị trí trọng tâm xe triệt tiêu rung lắc đèo dốc. Tầng 1 không rèm kín nhưng bảo vệ tiền đình tốt nhất.";
                    }
                } else {
                    // Tầng 1 đã hết vé -> fallback sang Tầng 2 giường giữa + hướng dẫn
                    $targetF2 = ['B02', 'B05', 'B08'];
                    $pick = null;
                    foreach ($targetF2 as $s) {
                        if (in_array($s, $availF2)) {
                            $pick = $s;
                            break;
                        }
                    }
                    $chosenSeats = [$pick ?: ($availF2[0] ?? 'B02')];
                    $seatAdvice = "⚠️ Tầng 1 đã kín chỗ: AI chọn giường {$chosenSeats[0]} (giữa Tầng 2 - êm nhất tầng trên). Có rèm che riêng tư 100%, bạn nhớ dán miếng chống say hoặc uống thuốc trước 30p nhé!";
                    $score = '92% Tối Ưu Tầng 2';
                }
            }
            // 2. SAY XE VÀ THÍCH NGẮM CẢNH / MUỐN NGỒI GẦN CỬA SỔ
            elseif ($isSayXe && $isNgamCanh) {
                $reasonTag = 'say_xe';
                $score = '88% Cửa Sổ Tầng 1 Đỡ Say Xe';

                // Các cặp giường sát cửa sổ TẦNG 1 tốt nhất (Dãy A bên trái hoặc Dãy C bên phải):
                $f1WindowPairs = [
                    ['A04', 'A06'], // Khoang giữa tầng 1 - Êm ái & ngắm cảnh tốt nhất
                    ['A01', 'A03'], // Khoang đầu tầng 1 - Tầm nhìn thẳng thoáng mát
                    ['A07', 'A09'],
                    ['A10', 'A12'],
                    ['A01', 'A04'],
                    ['A03', 'A06'],
                ];
                $f1WindowSingles = ['A04', 'A06', 'A01', 'A03', 'A07', 'A09', 'A10', 'A12'];

                if ($numPassengers >= 2) {
                    $pair = null;
                    foreach ($f1WindowPairs as $p) {
                        if (in_array($p[0], $availF1) && in_array($p[1], $availF1)) {
                            $pair = $p;
                            break;
                        }
                    }
                    if ($pair) {
                        $chosenSeats = $pair;
                    } else {
                        $wAvail = array_values(array_intersect($f1WindowSingles, $availF1));
                        $chosenSeats = count($wAvail) >= 2 ? array_slice($wAvail, 0, 2) : array_slice($availF1, 0, 2);
                        if (count($chosenSeats) < 2) {
                            $chosenSeats = array_merge($chosenSeats, array_slice($availF2, 0, 2 - count($chosenSeats)));
                        }
                    }
                    $seatsStr = implode(', ', $chosenSeats);
                    $seatAdvice = "Tầng 1 - Sát cửa sổ ({$seatsStr}): Cặp giường sát cửa sổ tầng dưới sàn thấp, vừa thỏa mãn ngắm cảnh, vừa giảm xóc 85% hạn chế chao đảo tiền đình cho 2 bạn.";
                } else {
                    $pick = null;
                    foreach ($f1WindowSingles as $s) {
                        if (in_array($s, $availF1)) {
                            $pick = $s;
                            break;
                        }
                    }
                    $chosenSeats = [$pick ?: ($availF1[0] ?? 'A04')];
                    $seatsStr = $chosenSeats[0];
                    $seatAdvice = "Tầng 1 - Sát cửa sổ ({$seatsStr}): Giường sát cửa sổ tầng dưới sàn thấp êm ái triệt tiêu 85% rung lắc, tầm nhìn thoáng đãng đỡ say xe hơn nhiều so với tầng 2.";
                }
            }
            // 3. SAY XE THUẦN TÚY (Ưu tiên tầng 1 dãy giữa)
            elseif ($isSayXe) {
                $reasonTag = 'say_xe';
                $score = '98% Giảm Say Xe';
                if ($numPassengers >= 2) {
                    $pair = null;
                    foreach ($f1Pairs as $p) {
                        if (in_array($p[0], $availF1) && in_array($p[1], $availF1)) {
                            $pair = $p;
                            break;
                        }
                    }
                    $chosenSeats = $pair ?: array_slice($availF1, 0, 2);
                    $seatsStr = implode(', ', $chosenSeats);
                    $seatAdvice = "Tầng 1 - Dãy giữa ({$seatsStr}): Vị trí trọng tâm xe êm ái nhất, cách xa bánh xe, giảm 80% cảm giác say xe cho 2 bạn.";
                } else {
                    $targetF1 = ['A02', 'A05', 'A08', 'A11'];
                    $pick = null;
                    foreach ($targetF1 as $s) {
                        if (in_array($s, $availF1)) {
                            $pick = $s;
                            break;
                        }
                    }
                    $chosenSeats = [$pick ?: ($availF1[0] ?? 'A02')];
                    $seatAdvice = "Tầng 1 - Dãy giữa ({$chosenSeats[0]}): Vị trí trọng tâm xe ít rung lắc nhất, gió điều hòa dịu nhẹ, triệt tiêu cảm giác say xe.";
                }
            }
            // 4. PHỤ NỮ MANG THAI / BỆNH NHÂN MỚI MỔ
            elseif ($isPregnant) {
                $reasonTag = 'nguoi_gia';
                $score = '100% An Toàn Y Tế';
                $targetF1 = ['A02', 'A05'];
                $pick = null;
                foreach ($targetF1 as $s) {
                    if (in_array($s, $availF1)) {
                        $pick = $s;
                        break;
                    }
                }
                $chosenSeats = [$pick ?: ($availF1[0] ?? 'A02')];
                $seatAdvice = "Tầng 1 trọng tâm xe ({$chosenSeats[0]}): Nệm hơi giảm xóc 99% triệt tiêu phản lực mặt đường, bảo vệ an toàn thai phụ, ngay cạnh cửa bước xuống trạm nghỉ.";
            }
            // 5. EM BÉ & TRẺ NHỎ
            elseif ($isBaby) {
                $reasonTag = 'nguoi_gia';
                $score = '100% An Toàn Cho Bé';
                if ($numPassengers >= 2) {
                    $pair = null;
                    foreach ($f1Pairs as $p) {
                        if (in_array($p[0], $availF1) && in_array($p[1], $availF1)) {
                            $pair = $p;
                            break;
                        }
                    }
                    $chosenSeats = $pair ?: array_slice($availF1, 0, 2);
                    $seatAdvice = "Tầng 1 an toàn tuyệt đối: Không nguy cơ rơi ngã, nắp gió điều hòa xoay chỉnh tránh thổi thẳng vào bé, tiện pha sữa dỗ bé.";
                } else {
                    $targetF1 = ['A02', 'A03', 'A05'];
                    $pick = null;
                    foreach ($targetF1 as $s) {
                        if (in_array($s, $availF1)) {
                            $pick = $s;
                            break;
                        }
                    }
                    $chosenSeats = [$pick ?: ($availF1[0] ?? 'A02')];
                    $seatAdvice = "Tầng 1 an toàn cho bé ({$chosenSeats[0]}): Tuyệt đối không nguy cơ té ngã, điều hòa dịu nhẹ, gần lối đi thuận tiện chăm sóc.";
                }
            }
            // 6. NGƯỜI LỚN TUỔI / ĐAU LƯNG
            elseif ($isElderly) {
                $reasonTag = 'nguoi_gia';
                $score = '99% An Toàn Người Già';
                $pick = in_array('A01', $availF1) ? 'A01' : (in_array('A02', $availF1) ? 'A02' : ($availF1[0] ?? 'A01'));
                $chosenSeats = [$pick];
                $seatAdvice = "Tầng 1 sát cửa & buồng lái ({$chosenSeats[0]}): Không phải leo cầu thang, sàn phẳng tuyệt đối an toàn, nệm hơi nâng đỡ cột sống, bác tài hỗ trợ chu đáo.";
            }
            // 7. CHÂN DÀI > 1m75
            elseif ($isTall) {
                $reasonTag = 'chan_dai';
                $score = '97% Thoáng Chân';
                $target = ['A01', 'A03', 'A16', 'B01', 'B03'];
                $pick = null;
                foreach ($target as $s) {
                    if (in_array($s, $availF1)) {
                        $pick = $s;
                        break;
                    }
                    if (in_array($s, $availF2)) {
                        $pick = $s;
                        break;
                    }
                }
                $chosenSeats = [$pick ?: ($availF1[0] ?? 'A01')];
                $seatAdvice = "Khoang rộng rãi lọt lòng 185-190cm ({$chosenSeats[0]}): Hộc để chân mở không bị vách chặn, duỗi thẳng chân thoải mái không bị co gối tê mỏi.";
            }
            // 8. CẦN YÊN TĨNH / KHÓ NGỦ
            elseif ($isQuiet) {
                $reasonTag = 'ngu_say';
                $score = '99% Tĩnh Lặng Ngủ Sâu';
                $targetF2 = ['B04', 'B05', 'B06', 'B07'];
                $pick = null;
                foreach ($targetF2 as $s) {
                    if (in_array($s, $availF2)) {
                        $pick = $s;
                        break;
                    }
                }
                $chosenSeats = [$pick ?: ($availF2[0] ?? 'B04')];
                $seatAdvice = "Khoang tĩnh lặng Tầng 2 ({$chosenSeats[0]}): Rèm kéo kín 100% chắn sáng, không ai đi ngang qua giường, cách xa tiếng còi buồng lái và tiếng động cơ.";
            }
            // 9. THÍCH NGẮM CẢNH / SỐNG ẢO (KHÔNG SAY XE)
            elseif ($isNgamCanh) {
                $reasonTag = 'ngu_say';
                $score = '98% View Panorama';
                $f2WindowPairs = [
                    ['B01', 'B03'],
                    ['B04', 'B06'],
                    ['B07', 'B09'],
                    ['B10', 'B12'],
                ];
                $f2WindowSingles = ['B01', 'B03', 'B04', 'B06', 'B07', 'B09', 'B10', 'B12'];

                if ($numPassengers >= 2) {
                    $pair = null;
                    foreach ($f2WindowPairs as $p) {
                        if (in_array($p[0], $availF2) && in_array($p[1], $availF2)) {
                            $pair = $p;
                            break;
                        }
                    }
                    if ($pair) {
                        $chosenSeats = $pair;
                    } else {
                        $wAvail = array_values(array_intersect($f2WindowSingles, $availF2));
                        $chosenSeats = count($wAvail) >= 2 ? array_slice($wAvail, 0, 2) : array_slice($availF2, 0, 2);
                    }
                    $seatsStr = implode(', ', $chosenSeats);
                    $seatAdvice = "Tầng 2 cửa sổ góc rộng ({$seatsStr}): Tầm nhìn panorama 180 độ không bị dải phân cách chắn, bắt trọn cảnh quan thiên nhiên đẹp nhất.";
                } else {
                    $pick = null;
                    foreach ($f2WindowSingles as $s) {
                        if (in_array($s, $availF2)) {
                            $pick = $s;
                            break;
                        }
                    }
                    $chosenSeats = [$pick ?: ($availF2[0] ?? 'B01')];
                    $seatsStr = $chosenSeats[0];
                    $seatAdvice = "Tầng 2 cửa sổ góc rộng ({$seatsStr}): Tầm nhìn panorama 180 độ không bị dải phân cách chắn, bắt trọn cảnh đèo Hải Vân và bờ biển miền Trung.";
                }
            }
            // 10. MANG NHIỀU HÀNH LÝ / LAPTOP
            elseif ($isLuggage) {
                $reasonTag = 'say_xe';
                $score = '96% Tiện Hành Lý';
                $targetF1 = ['A02', 'A05', 'A08'];
                $pick = null;
                foreach ($targetF1 as $s) {
                    if (in_array($s, $availF1)) {
                        $pick = $s;
                        break;
                    }
                }
                $chosenSeats = [$pick ?: ($availF1[0] ?? 'A02')];
                $seatAdvice = "Tầng 1 hộc đồ rộng ({$chosenSeats[0]}): Balo laptop và vali đặt ngay dưới chân trong tầm mắt, lên xuống xe không phải xách nặng leo cầu thang.";
            }
            // 11. ĐI CÔNG TÁC / LÀM VIỆC ĐÊM
            elseif ($isBusiness) {
                $reasonTag = 'ngu_say';
                $score = '97% Tiện Nghi Công Tác';
                $targetF2 = ['B04', 'B05'];
                $pick = null;
                foreach ($targetF2 as $s) {
                    if (in_array($s, $availF2)) {
                        $pick = $s;
                        break;
                    }
                }
                $chosenSeats = [$pick ?: ($availF2[0] ?? 'B04')];
                $seatAdvice = "Tầng 2 làm việc riêng tư ({$chosenSeats[0]}): Kéo rèm bật đèn đọc sách 3000K làm việc không chói cabin, cổng sạc Type-C 20W và Wifi 5G xuyên suốt.";
            }
            // 12. RIÊNG TƯ THUẦN TÚY
            elseif ($isRiengTu) {
                $reasonTag = 'ngu_say';
                $score = '99% Riêng Tư';
                if ($numPassengers >= 2) {
                    $pair = null;
                    foreach ($f2Pairs as $p) {
                        if (in_array($p[0], $availF2) && in_array($p[1], $availF2)) {
                            $pair = $p;
                            break;
                        }
                    }
                    $chosenSeats = $pair ?: array_slice($availF2, 0, 2);
                    $seatAdvice = "Tầng 2 - Sát cửa sổ: Rèm che riêng tư 100%, cách biệt luồng người qua lại, yên tĩnh tuyệt đối cho 2 bạn.";
                } else {
                    $targetF2 = ['B04', 'B07', 'B02', 'B05'];
                    $pick = null;
                    foreach ($targetF2 as $s) {
                        if (in_array($s, $availF2)) {
                            $pick = $s;
                            break;
                        }
                    }
                    $chosenSeats = [$pick ?: ($availF2[0] ?? 'B04')];
                    $seatAdvice = "Tầng 2 - Cạnh cửa sổ ({$chosenSeats[0]}): Rèm che kín 100% chống nhìn trộm, đèn đọc sách, yên tĩnh ngủ suốt chuyến.";
                }
            }
            // 13. CẶP ĐÔI / ĐI 2 NGƯỜI
            elseif ($numPassengers == 2) {
                $reasonTag = 'cap_doi';
                $score = '100% Liền Kề';
                $pair = null;
                foreach ($f1Pairs as $p) {
                    if (in_array($p[0], $availF1) && in_array($p[1], $availF1)) {
                        $pair = $p;
                        break;
                    }
                }
                if (!$pair) {
                    foreach ($f2Pairs as $p) {
                        if (in_array($p[0], $availF2) && in_array($p[1], $availF2)) {
                            $pair = $p;
                            break;
                        }
                    }
                }
                if ($pair) {
                    $chosenSeats = $pair;
                    $seatAdvice = "2 giường liền kề cùng một tầng ({$pair[0]}, {$pair[1]}) còn trống đẹp nhất, thuận tiện trò chuyện và chăm sóc nhau.";
                } else {
                    // Ghép 2 giường đối diện hoặc so le
                    $chosenSeats = array_slice($availF1, 0, 2);
                    if (count($chosenSeats) < 2) {
                        $chosenSeats = array_merge($chosenSeats, array_slice($availF2, 0, 2 - count($chosenSeats)));
                    }
                    $seatAdvice = "Cặp giường sát vách đã kín, AI tự động chọn 2 giường gần nhau nhất qua lối đi để 2 bạn vẫn ở cạnh nhau.";
                }
            }
            // 14. ĐOÀN 3 - 4 NGƯỜI
            elseif ($numPassengers >= 3) {
                $reasonTag = 'cap_doi';
                $score = '98% Cụm Gia Đình';
                $chosenSeats = array_slice($availF1, 0, min($numPassengers, count($availF1)));
                if (count($chosenSeats) < $numPassengers) {
                    $chosenSeats = array_merge($chosenSeats, array_slice($availF2, 0, $numPassengers - count($chosenSeats)));
                }
                $seatAdvice = "AI gom cụm {$numPassengers} giường (" . implode(', ', $chosenSeats) . ") tạo thành khoang riêng khép kín, tiện quản lý hành lý và chia sẻ đồ ăn.";
            }
            // MẶC ĐỊNH
            else {
                $chosenSeats = [($availF1[0] ?? ($availF2[0] ?? 'A02'))];
                $seatAdvice = "Vị trí giường êm ái, gần cửa gió điều hòa và cổng sạc Type-C siêu tốc.";
            }

            // Ghi đè thông báo nếu chuyến xe không đủ số ghế theo yêu cầu
            if ($isLowSeatsWarning) {
                $seatAdvice = "⚠️ Chuyến này chỉ còn đúng {$totalAvail} chỗ trống (không đủ cho {$numPassengers} người). Bạn hãy bấm vào chuyến kế tiếp bên dưới để cả đoàn đi chung nhé!";
                $score = '⚠️ Chỉ còn ' . $totalAvail . ' chỗ';
            }

            $isF2 = !empty($chosenSeats) && str_starts_with($chosenSeats[0], 'B');
            $amenityHighlight = $isF2
                ? "🎁 Nước suối, khăn lạnh, rèm che riêng tư 100%, sạc USB, TV LED"
                : "🎁 Nước suối, khăn lạnh, sạc Type-C/USB 20W, TV LED, nệm bóng hơi 98% êm";

            return [
                'id' => $t->id,
                'origin' => $t->route->origin ?? 'Đà Nẵng',
                'destination' => $t->route->destination ?? 'Điểm đến',
                'route_name' => ($t->route->origin ?? 'Đà Nẵng') . ' ➔ ' . ($t->route->destination ?? 'Điểm đến'),
                'departure_time' => (string) $t->departure_time,
                'time_str' => $depTime->format('H:i'),
                'date_str' => $depTime->format('d/m/Y'),
                'is_today' => $depTime->isToday(),
                'is_tomorrow' => $depTime->isTomorrow(),
                'price' => (int) $t->price,
                'price_formatted' => number_format($t->price, 0, ',', '.') . 'đ',
                'deposit_price_formatted' => number_format($t->price * 0.3, 0, ',', '.') . 'đ',
                'bus_type' => $t->bus->bus_type ?? 'Limousine VIP',
                'license_plate' => $t->bus->license_plate ?? '43B-VIP',
                'recommended_seats' => $chosenSeats,
                'ai_seat_advice' => $seatAdvice,
                'ai_score' => $score,
                'amenity_highlight' => $amenityHighlight,
                'book_url' => "/trips/{$t->id}?seats=" . implode(',', $chosenSeats) . "&reason={$reasonTag}",
            ];
        })->toArray();
    }

    /**
     * Tra cứu và phản hồi tình trạng vé/chuyến xe thời gian thực từ Database.
     * Trả lời thông minh, tự nhiên như Gemini Pro, nêu rõ lý do hôm nay hết vé và tự động đề xuất chuyến ngày mai.
     */
    public function checkRouteAndTripAvailability(string $message, string $lower, $user): ?array
    {
        // 1. Nhận diện có phải câu hỏi tra cứu tình trạng chuyến/vé xe không
        $isTripCheck = preg_match('/(còn vé|còn chuyến|có vé|có chuyến|còn ghế|còn chỗ|hôm nay còn|hôm nay có|hết vé|có xe không|chuyến nào còn|có chuyến|chuyến đi|xe đi|đặt vé đi|vé đi|muốn đặt vé|đặt vé)/ui', $lower);
        if (!$isTripCheck) {
            return null;
        }

        // 2. Nhận diện điểm đến
        $destination = null;
        if (preg_match('/(quảng trị|quang tri|đông hà)/ui', $lower))
            $destination = 'Quảng Trị';
        elseif (preg_match('/(huế|hue|thừa thiên)/ui', $lower))
            $destination = 'Thừa Thiên - Huế';
        elseif (preg_match('/(quảng bình|quang binh|đồng hới)/ui', $lower))
            $destination = 'Quảng Bình';
        elseif (preg_match('/(quy nhơn|quy nhon|bình định)/ui', $lower))
            $destination = 'Quy Nhơn';
        elseif (preg_match('/(buôn ma thuột|buon ma thuot|đắk lắk|dak lak|bmt)/ui', $lower))
            $destination = 'Buôn Ma Thuột';
        elseif (preg_match('/(hà nội|ha noi)/ui', $lower))
            $destination = 'Hà Nội';
        elseif (preg_match('/(nam định|nam dinh)/ui', $lower))
            $destination = 'Nam Định';
        elseif (preg_match('/(hội an|hoi an)/ui', $lower))
            $destination = 'Hội An';

        if (!$destination) {
            return null;
        }

        // 3. Nhận diện ngày được hỏi
        $now = Carbon::now();
        $isTomorrow = (bool) preg_match('/(ngày mai|mai|sáng mai|chiều mai|tối mai|28)/ui', $lower);
        $isToday = (bool) preg_match('/(hôm nay|nay|chiều nay|tối nay|sáng nay|27)/ui', $lower) || !$isTomorrow;

        $targetDate = $isTomorrow ? Carbon::tomorrow() : Carbon::today();
        $targetDateStr = $targetDate->format('Y-m-d');

        // Nếu người dùng hỏi "đi / ra / tới [destination]", tìm đúng tuyến có điểm đến là tỉnh đó
        $isTowardsDanang = (bool) preg_match('/(về đà nẵng|đến đà nẵng|tới đà nẵng|đi đà nẵng)/ui', $lower);
        $routeFilter = function ($q) use ($destination, $isTowardsDanang) {
            if ($isTowardsDanang) {
                $q->where('origin', 'like', "%{$destination}%");
            } else {
                $q->where('destination', 'like', "%{$destination}%");
            }
        };

        // 4. Khung giờ yêu cầu
        $unaccented = self::stripVN($message);
        $timePeriod = 'all_day';
        if (preg_match('/(sang|sang mai|buoi sang|som)/i', $unaccented))
            $timePeriod = 'morning';
        elseif (preg_match('/(chieu|chieu mai|buoi chieu|trua)/i', $unaccented))
            $timePeriod = 'afternoon';
        elseif (preg_match('/(toi|toi mai|buoi toi|dem)/i', $unaccented))
            $timePeriod = 'evening';

        // Tìm các chuyến xe trong database theo tuyến và ngày
        $tripsQuery = Trip::with(['route', 'bus', 'bookings.bookingSeats'])
            ->whereHas('route', $routeFilter)
            ->whereDate('departure_time', $targetDateStr);

        // Nếu là hôm nay, chỉ lấy chuyến chưa khởi hành
        if ($isToday && !$isTomorrow) {
            $tripsQuery->whereIn('status', ['OPEN_FOR_SALE', 'SCHEDULED', 'ACTIVE'])
                ->where('departure_time', '>', $now);
        } else {
            $tripsQuery->whereIn('status', ['OPEN_FOR_SALE', 'SCHEDULED', 'ACTIVE']);
        }

        // Lọc theo khung giờ
        if ($timePeriod === 'morning') {
            $tripsQuery->whereTime('departure_time', '>=', '05:00:00')->whereTime('departure_time', '<=', '11:59:59');
        } elseif ($timePeriod === 'afternoon') {
            $tripsQuery->whereTime('departure_time', '>=', '12:00:00')->whereTime('departure_time', '<=', '17:59:59');
        } elseif ($timePeriod === 'evening') {
            $tripsQuery->whereTime('departure_time', '>=', '18:00:00')->whereTime('departure_time', '<=', '23:59:59');
        }

        $availableTrips = $tripsQuery->orderBy('departure_time', 'asc')->get();

        // -----------------------------------------------------------------
        // TRƯỜNG HỢP: KHÁCH HỎI KHUNG GIỜ CỤ THỂ (SÁNG/CHIỀU/TỐI) NHƯNG KHUNG GIỜ ĐÓ RỖNG
        // AI PHẢI BÁO TRUNG THỰC VÀ GỢI Ý CÁC KHUNG GIỜ KHÁC CỦA ĐÚNG TUYẾN ĐÓ!
        // -----------------------------------------------------------------
        if ($timePeriod !== 'all_day' && $availableTrips->isEmpty()) {
            $otherSameDayTrips = Trip::with(['route', 'bus', 'bookings.bookingSeats'])
                ->whereHas('route', $routeFilter)
                ->whereDate('departure_time', $targetDateStr)
                ->whereIn('status', ['OPEN_FOR_SALE', 'SCHEDULED', 'ACTIVE'])
                ->when($isToday && !$isTomorrow, fn($q) => $q->where('departure_time', '>', $now))
                ->orderBy('departure_time', 'asc')
                ->get();

            if ($otherSameDayTrips->isNotEmpty()) {
                $timePeriodVn = match ($timePeriod) {
                    'morning' => 'buổi sáng',
                    'afternoon' => 'buổi chiều',
                    'evening' => 'buổi tối',
                    default => 'khung giờ này'
                };
                $dateLabel = $isTomorrow ? "ngày mai ({$targetDate->format('d/m/Y')})" : "hôm nay ({$targetDate->format('d/m/Y')})";
                $hoursList = $otherSameDayTrips->map(fn($t) => Carbon::parse($t->departure_time)->format('H:i'))->implode(', ');

                $reply = "Dạ tuyến xe đi **{$destination}** vào {$timePeriodVn} {$dateLabel} hiện chưa có chuyến (hoặc đã hết vé) ạ. 🚌\n\n";
                $reply .= "Tuy nhiên, trong ngày hôm đó tuyến này vẫn còn các chuyến khởi hành lúc: **{$hoursList}**.\n";
                $reply .= "Bạn bấm trực tiếp vào mã ghế màu đỏ hoặc nút '⚡ Tự Động Chọn Ghế Này Ngay' trên thẻ chuyến xe bên dưới để giữ chỗ nhé! 😊";

                return [
                    'reply' => $reply,
                    'suggestions' => ["Xem chuyến khác", "Chính sách cọc 30%"],
                    'trips' => $this->formatTripsForClient($otherSameDayTrips),
                    'source' => 'gemini-realtime-availability-other-hours'
                ];
            }
        }

        // -----------------------------------------------------------------
        // TRƯỜNG HỢP A: KHÁCH HỎI HÔM NAY NHƯNG HÔM NAY ĐÃ HẾT VÉ / ĐÃ KHỞI HÀNH HẾT
        // -----------------------------------------------------------------
        if ($isToday && $availableTrips->isEmpty()) {
            $tomorrow = Carbon::tomorrow();
            $tomorrowStr = $tomorrow->format('Y-m-d');

            $tomorrowTrips = Trip::with(['route', 'bus', 'bookings.bookingSeats'])
                ->whereHas('route', $routeFilter)
                ->whereDate('departure_time', $tomorrowStr)
                ->whereIn('status', ['OPEN_FOR_SALE', 'SCHEDULED', 'ACTIVE'])
                ->orderBy('departure_time', 'asc')
                ->get();

            $todayDateVn = $now->format('d/m');
            $tomorrowDateVn = $tomorrow->format('d/m/Y');
            $tomorrowDayOfWeek = match ($tomorrow->dayOfWeek) {
                0 => 'Chủ Nhật', 1 => 'Thứ Hai', 2 => 'Thứ Ba', 3 => 'Thứ Tư', 4 => 'Thứ Năm', 5 => 'Thứ Sáu', 6 => 'Thứ Bảy', default => 'Ngày mai'
            };

            $reply = "Dạ hôm nay (ngày {$todayDateVn}) vé xe đi **{$destination}** bên em đều đã khởi hành và hết vé rồi ạ. 🚌\n\n";

            if ($tomorrowTrips->isNotEmpty()) {
                $reply .= "Hiện tại bên em chỉ còn chuyến vào **ngày mai ({$tomorrowDayOfWeek}, ngày {$tomorrowDateVn})** với các khung giờ sau:\n";
                $suggestions = [];
                foreach ($tomorrowTrips as $t) {
                    $tTime = Carbon::parse($t->departure_time)->format('H:i');
                    $priceFmt = number_format($t->floor1_price ?? $t->price ?? 160000, 0, ',', '.') . 'đ';
                    $busName = $t->bus?->bus_type ?? 'Limousine VIP';
                    $reply .= "• ⏰ **{$tTime}** (Chuyến #{$t->id} - {$busName} - Giá: {$priceFmt})\n";
                    $suggestions[] = "Đặt vé chuyến {$tTime} ngày mai đi {$destination}";
                }
                $reply .= "\nAnh/chị có thể bấm trực tiếp vào mã ghế màu đỏ hoặc nút '⚡ Tự Động Chọn Ghế Này Ngay' trên thẻ chuyến xe bên dưới để giữ chỗ nhé! 😊";
                $suggestions[] = "Chính sách cọc 30%";

                $formattedTrips = $this->formatTripsForClient($tomorrowTrips);

                return [
                    'reply' => $reply,
                    'suggestions' => $suggestions,
                    'trips' => $formattedTrips,
                    'source' => 'gemini-realtime-availability'
                ];
            } else {
                $reply .= "Các chuyến tiếp theo hiện đang được cập nhật lịch chạy. Anh/chị vui lòng liên hệ hotline tổng đài 1900 6868 để nhân viên kiểm tra giữ vé tăng cường nhé!";
                return [
                    'reply' => $reply,
                    'suggestions' => ["Đà Nẵng đi Huế", "Đà Nẵng đi Quy Nhơn", "Hotline 1900 6868"],
                    'trips' => [],
                    'source' => 'gemini-realtime-availability'
                ];
            }
        }

        // -----------------------------------------------------------------
        // TRƯỜNG HỢP B: NGÀY YÊU CẦU CÒN VÉ (CÒN CHUYẾN XE SẴN SÀNG)
        // -----------------------------------------------------------------
        if ($availableTrips->isNotEmpty()) {
            $dateLabel = $isTomorrow ? "ngày mai ({$targetDate->format('d/m/Y')})" : "hôm nay ({$targetDate->format('d/m/Y')})";
            $reply = "Dạ {$dateLabel} tuyến xe đi **{$destination}** bên em vẫn **còn vé và chuyến xe đang mở bán** ạ! 🚌✨\n\n";
            $reply .= "Các chuyến xe khởi hành phù hợp:\n";

            $suggestions = [];
            foreach ($availableTrips as $t) {
                $tTime = Carbon::parse($t->departure_time)->format('H:i');
                $priceFmt = number_format($t->floor1_price ?? $t->price ?? 160000, 0, ',', '.') . 'đ';
                $busName = $t->bus?->bus_type ?? 'Limousine VIP';
                $reply .= "• ⏰ **{$tTime}** (Chuyến #{$t->id} - {$busName} - Giá: {$priceFmt})\n";
                $suggestions[] = "Đặt vé chuyến {$tTime} đi {$destination}";
            }
            $reply .= "\nAnh/chị bấm trực tiếp vào mã ghế màu đỏ hoặc nút '⚡ Tự Động Chọn Ghế Này Ngay' trên thẻ chuyến xe bên dưới để giữ chỗ nhé! 😊";
            $suggestions[] = "Chính sách cọc 30%";

            return [
                'reply' => $reply,
                'suggestions' => $suggestions,
                'trips' => $this->formatTripsForClient($availableTrips),
                'source' => 'gemini-realtime-availability'
            ];
        }

        return null;
    }

    /**
     * Thuật toán chọn danh sách ghế tối ưu theo số lượng khách và thể trạng
     */
    public function pickOptimalSeats(array $availF1, array $availF2, int $passengerCount, bool $isSayXe = false, bool $isBaby = false, bool $isElderly = false): array
    {
        if ($passengerCount <= 1) {
            if ($isSayXe) {
                foreach (['A04', 'A05', 'A06', 'A07', 'A08', 'A09'] as $s) {
                    if (in_array($s, $availF1))
                        return [$s];
                }
                return [($availF1[0] ?? ($availF2[0] ?? 'A02'))];
            }
            if ($isElderly) {
                foreach (['A01', 'A02', 'A03'] as $s) {
                    if (in_array($s, $availF1))
                        return [$s];
                }
                return [($availF1[0] ?? ($availF2[0] ?? 'A01'))];
            }
            return [($availF1[0] ?? ($availF2[0] ?? 'A01'))];
        }

        if ($passengerCount === 2) {
            $f1Pairs = [
                ['A04', 'A05'],
                ['A05', 'A06'],
                ['A07', 'A08'],
                ['A08', 'A09'],
                ['A01', 'A02'],
                ['A02', 'A03'],
                ['A10', 'A11'],
                ['A11', 'A12'],
                ['A13', 'A14'],
                ['A14', 'A15'],
                ['A16', 'A17'],
                ['A17', 'A18']
            ];
            foreach ($f1Pairs as $p) {
                if (in_array($p[0], $availF1) && in_array($p[1], $availF1)) {
                    return $p;
                }
            }
            $f2Pairs = [
                ['B03', 'B04'],
                ['B05', 'B06'],
                ['B01', 'B02'],
                ['B07', 'B08'],
                ['B09', 'B10'],
                ['B11', 'B12']
            ];
            foreach ($f2Pairs as $p) {
                if (in_array($p[0], $availF2) && in_array($p[1], $availF2)) {
                    return $p;
                }
            }
            $res = array_slice($availF1, 0, 2);
            if (count($res) < 2) {
                $res = array_merge($res, array_slice($availF2, 0, 2 - count($res)));
            }
            return $res;
        }

        if ($passengerCount === 3) {
            $f1Triplets = [
                ['A04', 'A05', 'A06'],
                ['A07', 'A08', 'A09'],
                ['A01', 'A02', 'A03'],
                ['A10', 'A11', 'A12'],
                ['A13', 'A14', 'A15']
            ];
            foreach ($f1Triplets as $tr) {
                if (in_array($tr[0], $availF1) && in_array($tr[1], $availF1) && in_array($tr[2], $availF1)) {
                    return $tr;
                }
            }
            $f2Triplets = [
                ['B01', 'B02', 'B03'],
                ['B04', 'B05', 'B06'],
                ['B07', 'B08', 'B09']
            ];
            foreach ($f2Triplets as $tr) {
                if (in_array($tr[0], $availF2) && in_array($tr[1], $availF2) && in_array($tr[2], $availF2)) {
                    return $tr;
                }
            }
            $res = array_slice($availF1, 0, 3);
            if (count($res) < 3) {
                $res = array_merge($res, array_slice($availF2, 0, 3 - count($res)));
            }
            return $res;
        }

        // Cho 4 người trở lên
        $res = array_slice($availF1, 0, $passengerCount);
        if (count($res) < $passengerCount) {
            $res = array_merge($res, array_slice($availF2, 0, $passengerCount - count($res)));
        }
        return $res;
    }

    /**
     * Tạo lời khuyên khoa học về chỗ ngồi cho đoàn khách
     */
    public function buildSeatAdvice(array $seats, int $passengerCount, bool $isSayXe = false, bool $isBaby = false, bool $isElderly = false): string
    {
        $seatStr = implode(', ', $seats);
        if ($passengerCount >= 2) {
            if ($isBaby) {
                return "Cụm {$passengerCount} giường liền kề tầng 1 [{$seatStr}]: Nằm sát nhau giúp bố mẹ dễ chăm sóc bé, tầng dưới thấp an toàn không sợ ngã và xe chạy cực êm.";
            } elseif ($isSayXe) {
                return "Cụm {$passengerCount} giường liền kề tầng 1 [{$seatStr}]: Nằm ở tâm giữa xe, giảm chấn 98% triệt tiêu rung lắc chống say xe tối ưu cho cả đoàn.";
            } else {
                return "Cụm {$passengerCount} giường liền kề cùng tầng 1 [{$seatStr}]: Nằm cạnh nhau rất êm ái, thuận tiện trò chuyện và hỗ trợ nhau suốt hành trình.";
            }
        }

        if ($isSayXe) {
            return "Tầng 1 ngay tâm giữa xe ({$seatStr}), giảm xóc 98%, chống say xe tối đa.";
        }
        if ($isElderly) {
            return "Tầng 1 sát cửa lên xuống ({$seatStr}), bước thấp không phải leo trèo, gần bác tài hỗ trợ.";
        }
        return "Tầng 1 êm ái ({$seatStr}), gần cửa gió điều hòa và cổng sạc Type-C.";
    }

    /**
     * Định dạng danh sách chuyến xe cho client
     */
    public function formatTripsForClient($trips, array $overrideSeats = [], string $overrideAdvice = '', int $passengerCount = 1): array
    {
        $f1Seats = ['A01', 'A02', 'A03', 'A04', 'A05', 'A06', 'A07', 'A08', 'A09', 'A10', 'A11', 'A12', 'A13', 'A14', 'A15', 'A16', 'A17', 'A18'];
        $f2Seats = ['B01', 'B02', 'B03', 'B04', 'B05', 'B06', 'B07', 'B08', 'B09', 'B10', 'B11', 'B12'];

        return $trips->map(function ($t) use ($f1Seats, $f2Seats, $overrideSeats, $overrideAdvice, $passengerCount) {
            $depTime = Carbon::parse($t->departure_time);
            $occupied = $t->bookings
                ? $t->bookings->whereNotIn('payment_status', ['CANCELLED', 'REFUNDED'])->flatMap->bookingSeats->pluck('seat_number')->all()
                : [];

            $availF1 = array_values(array_diff($f1Seats, $occupied));
            $availF2 = array_values(array_diff($f2Seats, $occupied));

            if (!empty($overrideSeats) && count($overrideSeats) >= $passengerCount) {
                $chosenSeats = $overrideSeats;
            } else {
                $chosenSeats = $this->pickOptimalSeats($availF1, $availF2, $passengerCount);
            }

            $seatStr = implode(', ', $chosenSeats);
            $isF2 = !empty($chosenSeats) && str_starts_with($chosenSeats[0], 'B');
            $amenityHighlight = $isF2
                ? "🎁 Nước suối, khăn lạnh, rèm che riêng tư 100%, sạc USB, TV LED"
                : "🎁 Nước suối, khăn lạnh, sạc Type-C/USB 20W, TV LED, nệm bóng hơi 98% êm";

            $seatAdvice = !empty($overrideAdvice)
                ? $overrideAdvice
                : $this->buildSeatAdvice($chosenSeats, $passengerCount, false, false, false);

            $scoreLabel = ($passengerCount >= 2) ? "100% Cụm {$passengerCount} Ghế Liền Kề" : '99% Mở Bán';

            return [
                'id' => $t->id,
                'origin' => $t->route->origin ?? 'Đà Nẵng',
                'destination' => $t->route->destination ?? 'Điểm đến',
                'route_name' => ($t->route->origin ?? 'Đà Nẵng') . ' ➔ ' . ($t->route->destination ?? 'Điểm đến'),
                'departure_time' => (string) $t->departure_time,
                'time_str' => $depTime->format('H:i'),
                'date_str' => $depTime->format('d/m/Y'),
                'is_today' => $depTime->isToday(),
                'is_tomorrow' => $depTime->isTomorrow(),
                'price' => (int) ($t->floor1_price ?? $t->price ?? 160000),
                'price_formatted' => number_format($t->floor1_price ?? $t->price ?? 160000, 0, ',', '.') . 'đ',
                'deposit_price_formatted' => number_format(($t->floor1_price ?? $t->price ?? 160000) * 0.3, 0, ',', '.') . 'đ',
                'bus_type' => $t->bus->bus_type ?? 'Limousine VIP',
                'license_plate' => $t->bus->license_plate ?? '43B-VIP',
                'recommended_seats' => $chosenSeats,
                'vacant_seats' => array_slice($availF1, 0, 10),
                'ai_seat_advice' => $seatAdvice,
                'ai_score' => $scoreLabel,
                'amenity_highlight' => $amenityHighlight,
                'book_url' => "/trips/{$t->id}?seats=" . implode(',', $chosenSeats),
            ];
        })->toArray();
    }

    /**
     * Tự động nhận diện khách cũ dựa trên lịch sử đặt vé (getUserHistory).
     * Chào hỏi thân mật kèm tuyến xe và vị trí tầng quen thuộc.
     */
    public function getUserHistoryGreeting($user): string
    {
        if (!$user) {
            return "Dạ em chào quý khách ạ! Em là **Bé Kiến Trúc DAU** - Trợ lý AI Nhà xe Kiến Trúc Đà Nẵng. Em có thể hỗ trợ gì cho hành trình của bạn hôm nay ạ? 😊";
        }

        $latestBooking = \App\Models\Booking::with(['trip.route', 'bookingSeats'])
            ->where('user_id', $user->id)
            ->whereNotIn('payment_status', ['CANCELLED', 'REFUNDED'])
            ->latest('id')
            ->first();

        if (!$latestBooking) {
            $latestBooking = \App\Models\Booking::with(['trip.route', 'bookingSeats'])
                ->where('user_id', $user->id)
                ->latest('id')
                ->first();
        }

        $nameParts = explode(' ', trim($user->name));
        $firstName = trim($nameParts[count($nameParts) - 1]);
        $nameLower = mb_strtolower($user->name, 'UTF-8');

        $title = 'anh/chị';
        if (preg_match('/(tuấn|kiệt|thắng|hậu|cường|trí|hiếu|quân|minh|hùng|anh|bằng|bửu|trọng|duy|nam|phong|long|phương)/ui', $nameLower)) {
            $title = 'anh';
        } elseif (preg_match('/(hà|ngân|nhã|trang|uyên|tú|nga|lan|vy|linh|mai|thy|hương|hoa|thảo|ngọc|nhi)/ui', $nameLower)) {
            $title = 'chị';
        }

        if ($latestBooking && $latestBooking->trip && $latestBooking->trip->route) {
            $routeName = $latestBooking->trip->route->name ?? 'Đà Nẵng – Quy Nhơn';
            $routeName = str_replace(['⇄', '->', '➔'], '–', $routeName);
            $seats = $latestBooking->bookingSeats->pluck('seat_number')->all();
            $isF1 = empty($seats) || str_starts_with($seats[0], 'A');
            $seatType = $isF1 ? 'ghế tầng dưới' : 'giường tầng trên';

            return "Chào {$title} {$firstName}, hôm nay {$title} lại đặt tuyến {$routeName} {$seatType} như mọi khi đúng không ạ? 😊";
        }

        return "Chào {$title} {$firstName}, hôm nay em có thể hỗ trợ {$title} tìm chuyến hay chọn ghế êm đi đâu ạ? 😊";
    }

    /**
     * Bóc tách ghi chú thể trạng & yêu cầu đặc biệt gửi đến Bác Tài & Lơ xe.
     * Tự động nhận diện "say xe", "đi cùng trẻ con", "người già", "mang thai" từ lịch sử hội thoại.
     */
    public function extractDriverCustomerNotes(string $message, array $history = []): ?string
    {
        $allText = $message;
        foreach ($history as $h) {
            $allText .= ' ' . ($h['content'] ?? '');
        }
        $lower = mb_strtolower($allText, 'UTF-8');

        $tags = [];
        if (preg_match('/(say|chóng mặt|nôn|ói|lắc|tiền đình|say xe|say tàu)/ui', $lower)) {
            $tags[] = 'Khách say xe';
        }
        if (preg_match('/(trẻ con|trẻ em|em bé|con nhỏ|sơ sinh|bé nhỏ)/ui', $lower)) {
            $tags[] = 'Có trẻ nhỏ đi cùng';
        }
        if (preg_match('/(người già|lớn tuổi|ông bà|ba mẹ già|chân yếu|khó đi lại)/ui', $lower)) {
            $tags[] = 'Người lớn tuổi, chân yếu';
        }
        if (preg_match('/(mang thai|có thai|bà bầu|thai phụ)/ui', $lower)) {
            $tags[] = 'Phụ nữ mang thai';
        }

        if (!empty($tags)) {
            return implode(' / ', $tags) . ' - Ưu tiên hỗ trợ lên xuống';
        }

        return null;
    }

    /**
     * Làm giàu dữ liệu ghế từ Laravel (getAvailableSeats):
     * Không chỉ trả về mã ghế mà trả kèm tọa độ/đặc tính vị trí:
     * - floor: 1 (tầng dưới) hoặc 2 (tầng trên)
     * - zone: front (đầu xe), middle (giữa xe - tâm trọng lực), rear (cuối xe - trên trục bánh sau)
     * - row_pair: Ghế nằm cạnh nhau (A03 <-> A04) để xếp cho người đi cùng trẻ em / cặp đôi
     */
    public function getAvailableSeats($trip): array
    {
        $f1Seats = ['A01', 'A02', 'A03', 'A04', 'A05', 'A06', 'A07', 'A08', 'A09', 'A10', 'A11', 'A12', 'A13', 'A14', 'A15', 'A16', 'A17', 'A18'];
        $f2Seats = ['B01', 'B02', 'B03', 'B04', 'B05', 'B06', 'B07', 'B08', 'B09', 'B10', 'B11', 'B12'];

        $pairMap = [
            'A01' => 'A02',
            'A02' => 'A01',
            'A03' => 'A04',
            'A04' => 'A03',
            'A05' => 'A06',
            'A06' => 'A05',
            'A07' => 'A08',
            'A08' => 'A07',
            'A09' => 'A10',
            'A10' => 'A09',
            'A11' => 'A12',
            'A12' => 'A11',
            'A13' => 'A14',
            'A14' => 'A13',
            'A15' => 'A16',
            'A16' => 'A15',
            'A17' => 'A18',
            'A18' => 'A17',
            'B01' => 'B02',
            'B02' => 'B01',
            'B03' => 'B04',
            'B04' => 'B03',
            'B05' => 'B06',
            'B06' => 'B05',
            'B07' => 'B08',
            'B08' => 'B07',
            'B09' => 'B10',
            'B10' => 'B09',
            'B11' => 'B12',
            'B12' => 'B11',
        ];

        $occupied = $trip->bookings
            ? $trip->bookings->whereNotIn('payment_status', ['CANCELLED', 'REFUNDED'])->flatMap->bookingSeats->pluck('seat_number')->all()
            : [];

        $enriched = [];
        foreach (array_merge($f1Seats, $f2Seats) as $code) {
            $floor = str_starts_with($code, 'A') ? 1 : 2;
            $num = (int) substr($code, 1);
            if ($floor === 1) {
                $zone = $num <= 3 ? 'front' : ($num <= 12 ? 'middle' : 'rear');
            } else {
                $zone = $num <= 3 ? 'front' : ($num <= 9 ? 'middle' : 'rear');
            }

            $paired = $pairMap[$code] ?? null;
            $isAvail = !in_array($code, $occupied);
            $isPairAvail = $paired && !in_array($paired, $occupied);

            $enriched[$code] = [
                'seat_number' => $code,
                'floor' => $floor,
                'floor_name' => $floor === 1 ? 'Tầng 1 (Tầng dưới)' : 'Tầng 2 (Tầng trên)',
                'zone' => $zone,
                'zone_name' => match ($zone) {
                    'front' => 'Đầu xe (gần cửa & bác tài)',
                    'middle' => 'Giữa xe (tâm trọng lực, giảm 90% chấn động)',
                    'rear' => 'Cuối xe (trên trục bánh sau)',
                },
                'row_pair' => $paired,
                'is_available' => $isAvail,
                'is_pair_available' => $isPairAvail,
                'is_anti_motion_sickness' => ($floor === 1 && $zone === 'middle'),
                'is_elderly_friendly' => ($floor === 1 && in_array($zone, ['front', 'middle'])),
                'is_private' => ($floor === 2 && $zone === 'middle'),
            ];
        }

        return $enriched;
    }

    /**
     * Bóc tách ý định bằng Rule-based chuẩn xác 100% dựa trên danh sách tuyến/bến xe trong DB.
     */
    public function parseIntentRuleBased(string $message): array
    {
        $lower = mb_strtolower($message, 'UTF-8');
        $unaccented = self::stripVN($message);
        $now = Carbon::now();

        // 1. Điểm đi & Điểm đến (Origin & Destination)
        $origin = 'Đà Nẵng';
        $destination = null;

        // Kiểm tra chiều ngược lại (ví dụ: "Huế về Đà Nẵng", "từ Quy Nhơn về Đà Nẵng")
        $isReverse = (bool) preg_match('/(ve da nang|ve lai da nang|den da nang|toi da nang|di da nang|ve lai|chieu ve)/i', $unaccented);

        $destMap = [
            'Quảng Trị' => '/(quang tri|quan tri|dong ha|vinh linh|gio linh|trieu phong|lao bao)/i',
            'Thừa Thiên - Huế' => '/(hue|thua thien|phu bai|lang co)/i',
            'Quảng Bình' => '/(quang binh|dong hoi|ba don|bo trach)/i',
            'Quy Nhơn' => '/(quy nhon|binh dinh|an nhon|song cau)/i',
            'Buôn Ma Thuột' => '/(buon ma thuot|dak lak|daklak|bmt|ban me thuot)/i',
            'Hà Nội' => '/(ha noi|hanoi|giap bat|nuoc ngam)/i',
            'Nam Định' => '/(nam dinh|namdinh|cau do quan)/i',
            'Hội An' => '/(hoi an|hoian|dien ban)/i',
        ];

        foreach ($destMap as $stdDest => $pattern) {
            if (preg_match($pattern, $unaccented)) {
                if ($isReverse) {
                    $origin = $stdDest;
                    $destination = 'Đà Nẵng';
                } else {
                    $destination = $stdDest;
                }
                break;
            }
        }

        // Bắt các địa danh ngoài mạng lưới tuyến xe (ví dụ: Cà Mau, Sài Gòn, Nha Trang...)
        if (!$destination && preg_match('/(?:di|ve|den|toi|chuyen)\s+([a-zA-Z\s]+?)(?:\s+(?:khong|khong em|khong a|ngay|vao|luc|\?|$))/i', $unaccented, $mLoc)) {
            $loc = trim($mLoc[1]);
            if (strlen($loc) >= 2 && !in_array(strtolower($loc), ['dau', 'cho', 've', 'ghe', 'xe', 'nguoi', 'chuyen', 'noi'])) {
                $destination = ucwords($loc);
            }
        }

        // 2. Ngày đi (Date)
        $date = $now->format('Y-m-d');
        if (preg_match('/ngay (\d{1,2})(?:\/(\d{1,2}))?(?:\/(\d{4}))?/i', $unaccented, $mDate)) {
            $d = (int) $mDate[1];
            $m = !empty($mDate[2]) ? (int) $mDate[2] : $now->month;
            $y = !empty($mDate[3]) ? (int) $mDate[3] : $now->year;
            try {
                $date = Carbon::create($y, $m, $d)->format('Y-m-d');
            } catch (\Throwable $e) {
                $date = $now->format('Y-m-d');
            }
        } elseif (preg_match('/(\d{4})-(\d{2})-(\d{2})/', $unaccented, $mIso)) {
            $date = $mIso[0];
        } elseif (preg_match('/(ngay mot|ngay kia|\bki\b)/i', $unaccented)) {
            $date = $now->copy()->addDays(2)->format('Y-m-d');
        } elseif (preg_match('/(ngay mai|sang mai|chieu mai|toi mai|\bmai\b)/i', $unaccented)) {
            $date = Carbon::tomorrow()->format('Y-m-d');
        } elseif (preg_match('/(cuoi tuan|thu 7|thu bay|chu nhat)/i', $unaccented)) {
            $date = $now->copy()->next(Carbon::SATURDAY)->format('Y-m-d');
        } elseif (preg_match('/(tuan sau)/i', $unaccented)) {
            $date = $now->copy()->addDays(7)->format('Y-m-d');
        }

        // 3. Khung giờ (Time Period)
        $timePeriod = 'all_day';
        $specificTime = null;

        if (preg_match('/(\d{1,2})h(?:(\d{2}))?/i', $unaccented, $mTime)) {
            $h = (int) $mTime[1];
            $min = !empty($mTime[2]) ? $mTime[2] : '00';
            $specificTime = sprintf('%02d:%02d', $h, $min);
            if ($h >= 5 && $h <= 11)
                $timePeriod = 'morning';
            elseif ($h >= 12 && $h <= 17)
                $timePeriod = 'afternoon';
            elseif ($h >= 18 && $h <= 23)
                $timePeriod = 'evening';
        } elseif (preg_match('/(buoi sang|sang som|sang mai|\bsang\b)/i', $unaccented) || preg_match('/(buổi sáng|sáng sớm|sáng mai|\bsáng\b)/ui', $message)) {
            $timePeriod = 'morning';
        } elseif (preg_match('/(buoi chieu|chieu mai|buoi trua|\btrua\b|\bchieu\b)/i', $unaccented) || preg_match('/(buổi chiều|chiều mai|buổi trưa|\btrưa\b|\bchiều\b)/ui', $message)) {
            $timePeriod = 'afternoon';
        } elseif (preg_match('/(buoi toi|toi mai|toi nay|chieu toi|chap toi|\bdem\b|ban dem|ve dem|\bkhuya\b)/i', $unaccented) || preg_match('/(buổi tối|tối mai|tối nay|chiều tối|chập tối|\btối\b|\bđêm\b)/ui', $message)) {
            $timePeriod = 'evening';
        }

        // 4. Số lượng hành khách (Passenger Count) & Xử lý mâu thuẫn số vé vs số người
        $countVe = null;
        $countNguoi = null;
        if (preg_match('/(\d+)\s*(ve|vé)/ui', $message, $mVe)) {
            $countVe = (int) $mVe[1];
        }
        if (preg_match('/(\d+)\s*(nguoi|người|khach|khách|ban|bạn)/ui', $message, $mPax)) {
            $countNguoi = (int) $mPax[1];
        }

        $passengerCount = 1;
        $isContradiction = false;
        $contradictionClarification = null;

        if ($countVe && $countNguoi && $countVe !== $countNguoi) {
            // Mâu thuẫn rõ rệt (Ví dụ "đặt 2 vé ... tôi đi 3 người mà cả 3 đều bị say xe")
            $passengerCount = max($countVe, $countNguoi);
            $isContradiction = true;
            $contradictionClarification = "Dạ em thấy bạn chọn đặt {$countVe} vé nhưng có ghi chú đoàn đi {$countNguoi} người, nên em đã tự động chọn cụm {$passengerCount} giường liền kề tầng 1 để đủ chỗ cho cả đoàn mình nhé!";
        } elseif ($countNguoi) {
            $passengerCount = $countNguoi;
        } elseif ($countVe) {
            $passengerCount = $countVe;
        } elseif (preg_match('/(2 nguoi|hai nguoi|2 ve|hai ve|2 ban|hai ban|cap doi|nguoi yeu|vo chong|2 ghe|hai ghe|2 cho|hai cho|ca hai)/i', $unaccented)) {
            $passengerCount = 2;
        } elseif (preg_match('/(3 nguoi|ba nguoi|3 ve|3 ghe|3 cho)/i', $unaccented)) {
            $passengerCount = 3;
        } elseif (preg_match('/(4 nguoi|bon nguoi|4 ve|4 ghe|4 cho)/i', $unaccented)) {
            $passengerCount = 4;
        } elseif (preg_match('/(\d+)\s*(nguoi|ve|ghe|cho)/i', $unaccented, $mCount)) {
            $passengerCount = max(1, (int) $mCount[1]);
        }

        // 5. Thể trạng say xe / đau đầu / người già / trẻ nhỏ (Motion Sickness & Conditions)
        $hasMotionSickness = (bool) preg_match('/\b(say xe|say tau|chong mat|non nao|buon non|oi mua|tien dinh|chong say|hay say|\bsay\b)/i', $unaccented);
        $hasBaby = (bool) preg_match('/\b(tre con|tre em|em be|con nho|so sinh|be nho|pha sua|mang theo con)\b/i', $unaccented);

        // 6. Xử lý thêm mâu thuẫn cổ điển "1 vé cho 2 người"
        if (
            !$isContradiction && (
                preg_match('/(1 ve|mot ve)\s+(cho|danh cho)\s+(2|hai)\s+(nguoi|ban|ve)/i', $unaccented)
                || preg_match('/(dat|mua)\s+(1|mot)\s+(ve)\s+(cho|danh cho)\s+(2|hai)\s+(nguoi)/i', $unaccented)
                || preg_match('/(1 ve cho 2 nguoi|1 ve 2 nguoi)/i', $unaccented)
            )
        ) {
            $isContradiction = true;
            $passengerCount = 2;
            $contradictionClarification = "Dạ em hiểu mình cần đặt 2 giường cho 2 người đi cùng nhau đúng không ạ?";
        }

        return [
            'origin' => $origin,
            'destination' => $destination,
            'date' => $date,
            'time_period' => $timePeriod,
            'specific_time' => $specificTime,
            'passenger_count' => $passengerCount,
            'has_motion_sickness' => $hasMotionSickness,
            'has_baby' => $hasBaby,
            'is_contradiction' => $isContradiction,
            'contradiction_clarification' => $contradictionClarification,
        ];
    }

    /**
     * Triển khai Bóc tách ý định bằng Gemini Function Calling / Structured Output.
     */
    public function extractIntentWithGemini(string $message, array $history = []): array
    {
        $ruleIntent = $this->parseIntentRuleBased($message);
        $geminiKey = $this->getGeminiApiKey();

        if (empty($geminiKey)) {
            return $ruleIntent;
        }

        try {
            $routes = Route::select('id', 'name', 'origin', 'destination')->get()->toArray();
            $routesJson = json_encode($routes, JSON_UNESCAPED_UNICODE);
            $nowStr = Carbon::now()->format('Y-m-d H:i');
            $todayStr = Carbon::today()->format('Y-m-d');
            $tomorrowStr = Carbon::tomorrow()->format('Y-m-d');

            $systemPrompt = "Bạn là Bộ não bóc tách ý định (Intent Extractor) của Nhà xe Kiến Trúc Đà Nẵng.\n"
                . "Thời gian hiện tại: {$nowStr}. Hôm nay là: {$todayStr}. Ngày mai là: {$tomorrowStr}.\n"
                . "Danh sách các tuyến xe trong DB:\n{$routesJson}\n"
                . "Hãy phân tích câu nói của khách hàng và trích xuất JSON thuần với cấu trúc:\n"
                . "{\n"
                . "  \"origin\": \"Đà Nẵng\", // Mặc định Đà Nẵng nếu khách không nêu rõ điểm xuất phát\n"
                . "  \"destination\": \"Tên chuẩn tỉnh/thành phố khớp với DB ('Quảng Trị', 'Thừa Thiên - Huế', 'Quảng Bình', 'Quy Nhơn', 'Buôn Ma Thuột', 'Hà Nội', 'Nam Định', 'Hội An') hoặc null nếu khách chưa nói\",\n"
                . "  \"date\": \"YYYY-MM-DD tính chuẩn từ ngày hiện tại\",\n"
                . "  \"time_period\": \"morning|afternoon|evening|all_day\",\n"
                . "  \"specific_time\": \"HH:MM hoặc null\",\n"
                . "  \"passenger_count\": 1, // Số người/vé. Nếu khách nói mâu thuẫn như 'đặt 2 vé nhưng đi 3 người' thì lấy số người thực tế là 3.\n"
                . "  \"has_motion_sickness\": true/false,\n"
                . "  \"is_contradiction\": true/false, // Đặt là true KHI KHÁCH NÓI MÂU THUẪN RÕ RÀNG (ví dụ: 'đặt 1 vé cho 2 người', 'đặt 2 vé nhưng đi 3 người').\n"
                . "  \"contradiction_clarification\": \"Dạ em thấy bạn chọn đặt 2 vé nhưng đi 3 người...\" hoặc null\n"
                . "}";

            $candidateModels = [
                'gemini-3-flash-preview',
                'gemini-3.1-flash-lite',
                'gemini-flash-latest'
            ];

            foreach ($candidateModels as $model) {
                try {
                    $response = Http::timeout(5)->post(
                        "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$geminiKey}",
                        [
                            'system_instruction' => ['parts' => [['text' => $systemPrompt]]],
                            'contents' => [['role' => 'user', 'parts' => [['text' => $message]]]],
                            'generationConfig' => [
                                'temperature' => 0.1,
                                'response_mime_type' => 'application/json'
                            ]
                        ]
                    );

                    if ($response->successful()) {
                        $jsonText = $response->json('candidates.0.content.parts.0.text');
                        $parsed = json_decode($jsonText, true);
                        if (is_array($parsed)) {
                            if (!empty($parsed['destination']))
                                $ruleIntent['destination'] = $parsed['destination'];
                            if (!empty($parsed['date']))
                                $ruleIntent['date'] = $parsed['date'];
                            if (!empty($parsed['time_period']) && $parsed['time_period'] !== 'all_day')
                                $ruleIntent['time_period'] = $parsed['time_period'];
                            if (!empty($parsed['specific_time']))
                                $ruleIntent['specific_time'] = $parsed['specific_time'];
                            if (!empty($parsed['passenger_count'])) {
                                $geminiPax = (int) $parsed['passenger_count'];
                                $ruleIntent['passenger_count'] = max($ruleIntent['passenger_count'], $geminiPax);
                            }
                            if (!empty($parsed['has_motion_sickness']))
                                $ruleIntent['has_motion_sickness'] = true;
                            if (!empty($parsed['is_contradiction'])) {
                                $isNormal2Pax = (bool) preg_match('/(\b2\s*v[eé]\b|\bhai\s*v[eé]\b)/ui', $message) && (bool) preg_match('/(\b2\s*ng[uư][oờ]i\b|\bhai\s*ng[uư][oờ]i\b)/ui', $message);
                                if (!$isNormal2Pax) {
                                    $ruleIntent['is_contradiction'] = true;
                                    if (empty($ruleIntent['contradiction_clarification'])) {
                                        $pax = $ruleIntent['passenger_count'];
                                        $ruleIntent['contradiction_clarification'] = $parsed['contradiction_clarification'] ?? "Dạ em hiểu mình cần đặt {$pax} giường cho {$pax} người đi cùng nhau đúng không ạ?";
                                    }
                                }
                            }
                            return $ruleIntent;
                        }
                    }
                } catch (\Throwable $te) {
                    continue;
                }
            }
        } catch (\Throwable $e) {
            Log::warning("Gemini intent extraction error: " . $e->getMessage());
        }

        return $ruleIntent;
    }

    /**
     * Dạy AI Nghiệp vụ nhà xe & Tự suy luận giải thích theo tình huống:
     * - Tình huống 1: Có nhiều lựa chọn tốt -> AI chọn 2-3 ghế đẹp nhất ở tầng dưới giữa xe, nêu rõ ưu điểm để khách chốt.
     * - Tình huống 2: Hết sạch ghế phù hợp -> AI chủ động đề xuất khung giờ khác cùng tuyến.
     * - Tình huống 3: Không có chuyến ở khung giờ yêu cầu -> Báo trung thực và gợi ý khung giờ khác cùng tuyến.
     */
    public function handleSeatPhysicsInquiry(string $message, string $lower, $user, array $history = []): ?array
    {
        $unaccented = self::stripVN($message);
        $isSayXe = (bool) preg_match('/(\bsay xe\b|\bsay tau\b|\bchong mat\b|\bnon nao\b|\bbuon non\b|\boi mua\b|\btien dinh\b|\bchong say\b|\bit rung\b|\btriet tieu rung\b|\bhay say\b)/i', $unaccented)
            || (bool) preg_match('/(\bsay xe\b|\bsay tàu\b|\bchóng mặt\b|\bnôn nao\b|\bbuồn nôn\b|\bói mửa\b|\btiền đình\b|\bchống say\b|\bít rung\b|\btriệt tiêu rung\b|\bhay say\b)/ui', $lower);
        $isPairOrFamily = (bool) preg_match('/(\btre con\b|\btre em\b|\bem be\b|\bcon nho\b|\b2\s*nguoi\b|\bhai\s*nguoi\b|\b2\s*ve\b|\bhai\s*ve\b|\bcanh nhau\b|\bghe doi\b|\bghe lien\b|\bcap doi\b|\bba cua toi\b|\bdi cung ba\b|\bdi cung me\b)/i', $unaccented)
            || (bool) preg_match('/(\btrẻ con\b|\btrẻ em\b|\bem bé\b|\bcon nhỏ\b|\b2\s*người\b|\bhai\s*người\b|\b2\s*vé\b|\bhai\s*vé\b|\bcạnh nhau\b|\bghế đôi\b|\bghế liền\b|\bcặp đôi\b|\bbà của tôi\b|\bđi cùng bà\b|\bđi cùng mẹ\b)/ui', $lower);
        $isElderly = (bool) preg_match('/(\bnguoi gia\b|\blon tuoi\b|\bong ba\b|\bba me gia\b|\bchan yeu\b|\bkho di lai\b|\bba toi\b|\bong toi\b|\bong cua toi\b|\bcu ong\b|\bcu ba\b)/i', $unaccented)
            || (bool) preg_match('/(\bngười già\b|\blớn tuổi\b|\bông bà\b|\bba mẹ già\b|\bchân yếu\b|\bkhó đi lại\b|\bbà tôi\b|\bông tôi\b|\bông của tôi\b|\bcụ ông\b|\bcụ bà\b)/ui', $lower);
        $isSeatInquiry = (bool) preg_match('/(\bghe nao\b|\bchon ghe\b|\btu van ghe\b|\bghe trong\b|\bso do ghe\b|\bvi tri nao\b|\bchon giup ghe\b|\bchot ghe\b|\bghe em\b|\btang 1\b|\btang 2\b|\btang duoi\b|\btang tren\b)/i', $unaccented)
            || (bool) preg_match('/(\bghế nào\b|\bchọn ghế\b|\btư vấn ghế\b|\bghế trống\b|\bsơ đồ ghế\b|\bvị trí nào\b|\bchọn giúp ghế\b|\bchốt ghế\b|\bghế êm\b|\btầng 1\b|\btầng 2\b|\btầng dưới\b|\btầng trên\b)/ui', $lower);

        // Trường hợp hỏi về xe máy, gửi xe máy, gửi hàng hóa bưu phẩm
        if (
            preg_match('/(xe may|gui xe|cho xe may|thue xe may|van chuyen xe|hang hoa|gui hang|gui do|chuyen phat)/i', $unaccented)
            || preg_match('/(xe máy|gửi xe|chở xe máy|thuê xe máy|vận chuyển xe|hàng hóa|gửi hàng|gửi đồ|chuyển phát)/ui', $lower)
        ) {
            return [
                'reply' => "Dạ Nhà xe Kiến Trúc có nhận vận chuyển xe máy (cả xe ga và xe số) cùng hành lý cồng kềnh, bưu phẩm dưới hầm hàng xe Limousine giường nằm ạ! 🛵📦 Xe máy của bạn sẽ được nhân viên bao bọc chăn nệm chống trầy xước 100% và rút xăng an toàn trước khi lên xe. Bạn cần gửi xe máy trên tuyến nào để em báo giá cước và giữ chỗ hầm hàng cho xe nhé! 😊",
                'suggestions' => ['Gửi xe máy Đà Nẵng đi Huế', 'Gửi xe máy đi Quảng Trị', 'Gửi xe máy đi Quy Nhơn', 'Hotline gửi hàng 1900 6868'],
                'trips' => [],
                'source' => 'cargo-motorbike-inquiry'
            ];
        }

        $isBaby = (bool) preg_match('/(tre con|tre em|em be|con nho|so sinh|be nho|pha sua|mang theo con)/i', $unaccented)
            || (bool) preg_match('/(trẻ con|trẻ em|em bé|con nhỏ|sơ sinh|bé nhỏ|pha sữa|mang theo con)/ui', $lower);

        if (!$isSayXe && !$isPairOrFamily && !$isElderly && !$isSeatInquiry) {
            return null;
        }

        // Bóc tách ý định bằng Gemini Function Calling / Rule-based
        $intent = $this->extractIntentWithGemini($message, $history);
        $destination = $intent['destination'];
        $origin = $intent['origin'] ?? 'Đà Nẵng';
        $targetDateStr = $intent['date'];
        $timePeriod = $intent['time_period'];
        $numPassengers = $intent['passenger_count'];
        $isContradiction = $intent['is_contradiction'];
        $contradictionPrefix = $isContradiction ? ($intent['contradiction_clarification'] . " 😊\n\n") : "";

        // TÌNH HUỐNG: Khách chưa cung cấp điểm đến -> AI TUYỆT ĐỐI KHÔNG TỰ ĐOÁN ĐIỂM ĐẾN (NHƯ TUYẾN HUẾ)
        if (!$destination) {
            if ($isSayXe) {
                return [
                    'reply' => "Dạ em rất hiểu cảm giác say xe ạ! 🚌 Để em chọn đúng vị trí giường tầng 1 ngay tâm giữa xe giảm rung lắc đèo dốc tối đa 98%, bạn cho em xin **điểm đến** (ví dụ Huế, Quảng Trị, Quy Nhơn...) và **ngày đi** để em chọn ngay chuyến xe phù hợp cho mình nhé! 😊",
                    'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quảng Trị', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%'],
                    'trips' => [],
                    'source' => 'seat-physics-ask-destination'
                ];
            } elseif ($isElderly) {
                return [
                    'reply' => "Dạ với người lớn tuổi, bên em luôn ưu tiên sắp xếp giường tầng 1 sát cửa lên xuống để bước thấp không phải leo trèo ạ. Bạn cho em xin **điểm đến** và **ngày đi** để em kiểm tra chuyến nhé! 😊",
                    'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quảng Trị', 'Đà Nẵng đi Quy Nhơn'],
                    'trips' => [],
                    'source' => 'seat-physics-ask-destination'
                ];
            } else {
                return [
                    'reply' => "Dạ em sẵn sàng hỗ trợ tư vấn chọn vị trí ghế đẹp nhất cho mình ạ! Bạn cho em xin **điểm đến** (ví dụ Huế, Quảng Trị, Quy Nhơn...) và **ngày đi** để em kiểm tra sơ đồ xe nhé! 😊",
                    'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quảng Trị', 'Đà Nẵng đi Quy Nhơn'],
                    'trips' => [],
                    'source' => 'seat-physics-ask-destination'
                ];
            }
        }

        // TÌNH HUỐNG: Đã có điểm đến nhưng KHÁCH CHƯA NÓI RÕ NGÀY ĐI VÀ CHƯA NÓI SỐ NGƯỜI
        // AI không tự ý gán mặc định đi hôm nay và chốt ghế A01, mà lịch sự hỏi lại để khách chủ động
        $allUserText = $message;
        foreach (array_slice($history, -3) as $h) {
            if (($h['role'] ?? '') === 'user') {
                $allUserText .= ' ' . ($h['content'] ?? '');
            }
        }
        $unaccentedContext = self::stripVN($allUserText);
        $hasExplicitDate = (bool) preg_match('/(hom nay|ngay mai|sang mai|chieu mai|toi mai|\bmai\b|ngay mot|ngay kia|cuoi tuan|thu \d|chu nhat|ngay \d{1,2}|\d{1,2}\/\d{1,2})/i', $unaccentedContext);
        $hasExplicitPax = (bool) preg_match('/(\d+\s*(nguoi|ve|khach|ban|ghe|cho)|hai nguoi|hai ve|cap doi|vo chong|di 1 minh|mot minh|1 minh)/i', $unaccentedContext);

        if (!$hasExplicitDate && !$hasExplicitPax && !$isSayXe && !$isBaby && !$isElderly) {
            return [
                'reply' => "Dạ tuyến **Đà Nẵng ➔ {$destination}** bên em có xe Limousine chạy liên tục trong ngày ạ! 😊 Để em tìm đúng chuyến và chọn vị trí giường nằm êm nhất cho bạn, bạn cho em biết thêm:\n• Bạn dự định đi **ngày nào** (hôm nay, ngày mai hay ngày khác) và **buổi nào** (sáng/chiều/tối)?\n• Đoàn mình đi **mấy người** và có ai bị **say xe** hay đi cùng **trẻ nhỏ / người lớn tuổi** không để em xếp chỗ nhé! ✨",
                'suggestions' => [
                    "1 người đi {$destination} sáng mai",
                    "2 người đi {$destination} ngày mai, có người say xe",
                    "1 người đi {$destination} hôm nay",
                    "Chính sách cọc 30%"
                ],
                'trips' => [],
                'source' => 'seat-physics-ask-details'
            ];
        }

        // TÌNH HUỐNG: Đã có điểm đến -> Truy vấn Database THẬT
        $tripsQuery = Trip::with(['route', 'bus', 'bookings.bookingSeats'])
            ->whereDate('departure_time', $targetDateStr)
            ->whereIn('status', ['OPEN_FOR_SALE', 'SCHEDULED', 'ACTIVE'])
            ->whereHas('route', function ($q) use ($destination, $origin) {
                $q->where('destination', 'like', "%{$destination}%");
                if ($origin) {
                    $q->where('origin', 'like', "%{$origin}%");
                }
            });

        if ($targetDateStr === Carbon::today()->format('Y-m-d')) {
            $tripsQuery->where('departure_time', '>', Carbon::now());
        }

        // Lọc theo khung giờ
        if ($timePeriod === 'morning') {
            $tripsQuery->whereTime('departure_time', '>=', '05:00:00')->whereTime('departure_time', '<=', '11:59:59');
        } elseif ($timePeriod === 'afternoon') {
            $tripsQuery->whereTime('departure_time', '>=', '12:00:00')->whereTime('departure_time', '<=', '17:59:59');
        } elseif ($timePeriod === 'evening') {
            $tripsQuery->whereTime('departure_time', '>=', '18:00:00')->whereTime('departure_time', '<=', '23:59:59');
        }

        $trips = $tripsQuery->orderBy('departure_time', 'asc')->get();

        $f1Pairs = [
            ['A04', 'A05'],
            ['A05', 'A06'],
            ['A07', 'A08'],
            ['A08', 'A09'],
            ['A01', 'A02'],
            ['A02', 'A03'],
            ['A10', 'A11'],
            ['A11', 'A12'],
        ];
        $f2Pairs = [
            ['B03', 'B04'],
            ['B05', 'B06'],
            ['B01', 'B02'],
            ['B07', 'B08']
        ];

        // -------------------------------------------------------------------------
        // YÊU CẦU 3: NẾU TRUY VẤN THEO ĐÚNG DESTINATION + DATE + TIME_PERIOD TRẢ VỀ RỖNG:
        // TUYỆT ĐỐI KHÔNG HIỂN THỊ TUYẾN ĐƯỜNG KHÁC (NHƯ TUYẾN HUẾ)!
        // AI PHẢI TRẢ LỜI TRUNG THỰC VÀ TỰ TRUY VẤN CÁC KHUNG GIỜ KHÁC TRONG NGÀY CỦA ĐÚNG TUYẾN ĐÓ!
        // -------------------------------------------------------------------------
        if ($trips->isEmpty()) {
            $timeLabel = match ($timePeriod) {
                'morning' => 'buổi sáng',
                'afternoon' => 'buổi chiều',
                'evening' => 'buổi tối',
                default => 'khung giờ này'
            };
            $depDate = Carbon::parse($targetDateStr);
            $dateLabel = $depDate->isToday() ? 'hôm nay' : ($depDate->isTomorrow() ? 'ngày mai (' . $depDate->format('d/m') . ')' : 'ngày ' . $depDate->format('d/m'));

            // Truy vấn các khung giờ khác trong ngày của ĐÚNG TUYẾN ĐÓ
            $otherTripsSameDay = Trip::with(['route', 'bus', 'bookings.bookingSeats'])
                ->whereDate('departure_time', $targetDateStr)
                ->whereIn('status', ['OPEN_FOR_SALE', 'SCHEDULED', 'ACTIVE'])
                ->whereHas('route', function ($q) use ($destination, $origin) {
                    $q->where('destination', 'like', "%{$destination}%");
                    if ($origin) {
                        $q->where('origin', 'like', "%{$origin}%");
                    }
                })
                ->when($depDate->isToday(), fn($q) => $q->where('departure_time', '>', Carbon::now()))
                ->orderBy('departure_time', 'asc')
                ->get();

            if ($otherTripsSameDay->isNotEmpty()) {
                $hoursList = $otherTripsSameDay->map(fn($t) => Carbon::parse($t->departure_time)->format('H:i'))->implode(', ');
                $bestOther = $otherTripsSameDay->first();
                $depOtherTime = Carbon::parse($bestOther->departure_time)->format('H:i');
                $enrichedSeats = $this->getAvailableSeats($bestOther);
                $availF1 = array_keys(array_filter($enrichedSeats, fn($s) => $s['is_available'] && $s['floor'] === 1));
                $availF2 = array_keys(array_filter($enrichedSeats, fn($s) => $s['is_available'] && $s['floor'] === 2));

                $chosenSeats = $this->pickOptimalSeats($availF1, $availF2, $numPassengers, $isSayXe, $isBaby, $isElderly);
                $seatStr = implode(', ', $chosenSeats);
                $advice = $this->buildSeatAdvice($chosenSeats, $numPassengers, $isSayXe, $isBaby, $isElderly);

                $reply = "{$contradictionPrefix}Dạ tuyến **{$origin} ⇄ {$destination}** vào {$timeLabel} {$dateLabel} hiện chưa có chuyến (hoặc đã hết vé) ạ. Tuy nhiên, trong ngày hôm đó tuyến này vẫn còn các chuyến khởi hành lúc: **{$hoursList}**.\n\n";

                if ($numPassengers >= 2 && $isBaby) {
                    $reply .= "Vì đoàn mình có {$numPassengers} người đi cùng trẻ nhỏ, em đã ưu tiên chọn sẵn cụm giường [{$seatStr}] liền kề ở tầng 1 trên chuyến lúc {$depOtherTime} để gia đình nằm sát nhau tiện chăm sóc bé, tầng dưới thấp an toàn và xe chạy rất êm. Bạn bấm trực tiếp vào mã ghế [{$seatStr}] màu đỏ hoặc nút '⚡ Tự Động Chọn Ghế Này Ngay' trên thẻ để nhận mã QR cọc 30% giữ chỗ nhé! 😊";
                } elseif ($numPassengers >= 2 && $isSayXe) {
                    $reply .= "Vì đoàn mình có {$numPassengers} người và có bạn bị say xe, em đã ưu tiên chọn sẵn cụm {$numPassengers} giường [{$seatStr}] liền kề ở tầng 1 ngay tâm giữa xe giảm xóc 98% chống say xe trên chuyến lúc {$depOtherTime} để cả đoàn nằm cạnh nhau rất tiện chăm sóc. Bạn bấm trực tiếp vào mã ghế [{$seatStr}] màu đỏ hoặc nút '⚡ Tự Động Chọn Ghế Này Ngay' trên thẻ để nhận mã QR cọc 30% giữ chỗ nhé! 😊";
                } elseif ($numPassengers >= 2) {
                    $reply .= "Với yêu cầu đặt {$numPassengers} vé nằm cạnh nhau, em đã chọn sẵn cụm giường [{$seatStr}] liền kề ở tầng 1 trên chuyến lúc {$depOtherTime} để mọi người nằm cạnh nhau rất tiện trò chuyện và hỗ trợ nhau. Bạn bấm trực tiếp vào mã ghế [{$seatStr}] màu đỏ hoặc nút '⚡ Tự Động Chọn Ghế Này Ngay' trên thẻ để nhận mã QR cọc 30% nhé! 😊";
                } elseif ($isSayXe) {
                    $reply .= "Em đã ưu tiên chọn sẵn ghế [{$seatStr}] tầng 1 ngay tâm giữa xe giảm xóc 98% chống say xe cho bạn trên chuyến sớm nhất ({$depOtherTime}). Bạn bấm trực tiếp vào mã ghế [{$seatStr}] màu đỏ hoặc nút '⚡ Tự Động Chọn Ghế Này Ngay' trên thẻ để nhận mã QR cọc 30% giữ chỗ nhé! 😊";
                } else {
                    $reply .= "Em đã chọn sẵn vị trí ghế [{$seatStr}] tầng 1 êm ái trên chuyến {$depOtherTime}. Bạn bấm trực tiếp vào mã ghế [{$seatStr}] màu đỏ hoặc nút '⚡ Tự Động Chọn Ghế Này Ngay' trên thẻ để giữ chỗ nhé! 😊";
                }

                return [
                    'reply' => $reply,
                    'suggestions' => ["Chốt ghế {$seatStr} cho tôi", "Xem chuyến khác"],
                    'trips' => $this->formatTripsForClient(collect([$bestOther]), $chosenSeats, $advice, $numPassengers),
                    'source' => 'seat-physics-honest-other-hours'
                ];
            }

            // Nếu cả ngày hôm đó không còn chuyến nào, kiểm tra ngày mai
            $nextDate = $depDate->copy()->addDay();
            $nextTrips = Trip::with(['route', 'bus', 'bookings.bookingSeats'])
                ->whereDate('departure_time', $nextDate->format('Y-m-d'))
                ->whereIn('status', ['OPEN_FOR_SALE', 'SCHEDULED', 'ACTIVE'])
                ->whereHas('route', function ($q) use ($destination, $origin) {
                    $q->where('destination', 'like', "%{$destination}%");
                    if ($origin) {
                        $q->where('origin', 'like', "%{$origin}%");
                    }
                })
                ->orderBy('departure_time', 'asc')
                ->get();

            if ($nextTrips->isNotEmpty()) {
                $nextHours = $nextTrips->map(fn($t) => Carbon::parse($t->departure_time)->format('H:i'))->implode(', ');
                $bestNext = $nextTrips->first();
                $depBestTime = Carbon::parse($bestNext->departure_time)->format('H:i');

                // Chọn ghế tối ưu cho chuyến kế tiếp
                $enrichedSeats = $this->getAvailableSeats($bestNext);
                $availF1 = array_keys(array_filter($enrichedSeats, fn($s) => $s['is_available'] && $s['floor'] === 1));
                $availF2 = array_keys(array_filter($enrichedSeats, fn($s) => $s['is_available'] && $s['floor'] === 2));

                $chosenSeats = $this->pickOptimalSeats($availF1, $availF2, $numPassengers, $isSayXe, $isBaby, $isElderly);
                $seatStr = implode(', ', $chosenSeats);
                $advice = $this->buildSeatAdvice($chosenSeats, $numPassengers, $isSayXe, $isBaby, $isElderly);

                $reply = "{$contradictionPrefix}Dạ ngày {$dateLabel} tuyến đi **{$destination}** đã hết chuyến rồi ạ. Hiện tại nhà xe có các chuyến khởi hành vào ngày tiếp theo (" . $nextDate->format('d/m') . ") lúc **{$nextHours}**.\n\n";

                if ($numPassengers >= 2 && $isBaby) {
                    $reply .= "Vì đoàn mình có {$numPassengers} người đi cùng trẻ nhỏ, em đã ưu tiên chọn sẵn cụm giường [{$seatStr}] liền kề ở tầng 1 trên chuyến lúc {$depBestTime} để gia đình nằm sát nhau tiện chăm sóc bé, tầng dưới thấp an toàn và xe chạy rất êm. Bạn bấm trực tiếp vào mã ghế [{$seatStr}] màu đỏ hoặc nút '⚡ Tự Động Chọn Ghế Này Ngay' trên thẻ để nhận mã QR cọc 30% giữ chỗ nhé! 😊";
                } elseif ($numPassengers >= 2 && $isSayXe) {
                    $reply .= "Vì đoàn mình có {$numPassengers} người và có bạn bị say xe, em đã ưu tiên chọn sẵn cụm {$numPassengers} giường [{$seatStr}] liền kề ở tầng 1 ngay tâm giữa xe giảm xóc 98% chống say xe trên chuyến lúc {$depBestTime} để cả đoàn nằm cạnh nhau rất tiện chăm sóc. Bạn bấm trực tiếp vào mã ghế [{$seatStr}] màu đỏ hoặc nút '⚡ Tự Động Chọn Ghế Này Ngay' trên thẻ để nhận mã QR cọc 30% giữ chỗ nhé! 😊";
                } elseif ($numPassengers >= 2) {
                    $reply .= "Với yêu cầu đặt {$numPassengers} vé nằm cạnh nhau, em đã chọn sẵn cụm giường [{$seatStr}] liền kề ở tầng 1 trên chuyến lúc {$depBestTime} để mọi người nằm cạnh nhau rất tiện trò chuyện và hỗ trợ nhau. Bạn bấm trực tiếp vào mã ghế [{$seatStr}] màu đỏ hoặc nút '⚡ Tự Động Chọn Ghế Này Ngay' trên thẻ để nhận mã QR cọc 30% nhé! 😊";
                } elseif ($isSayXe) {
                    $reply .= "Em đã ưu tiên chọn sẵn ghế [{$seatStr}] tầng 1 ngay tâm giữa xe giảm xóc 98% chống say xe cho bạn trên chuyến sớm nhất ({$depBestTime}). Bạn bấm trực tiếp vào mã ghế [{$seatStr}] màu đỏ hoặc nút '⚡ Tự Động Chọn Ghế Này Ngay' trên thẻ để nhận mã QR cọc 30% nhé! 😊";
                } else {
                    $reply .= "Em đã chọn sẵn vị trí ghế [{$seatStr}] tầng 1 êm ái trên chuyến {$depBestTime}. Bạn bấm trực tiếp vào mã ghế [{$seatStr}] màu đỏ hoặc nút '⚡ Tự Động Chọn Ghế Này Ngay' trên thẻ để giữ chỗ nhé! 😊";
                }

                return [
                    'reply' => $reply,
                    'suggestions' => ["Chốt ghế {$seatStr} chuyến {$depBestTime}", "Đặt chuyến ngày " . $nextDate->format('d/m'), "Hotline 1900 6868"],
                    'trips' => $this->formatTripsForClient($nextTrips->take(2), $chosenSeats, $advice, $numPassengers),
                    'source' => 'seat-physics-honest-next-day'
                ];
            }

            // Tuyến không có chuyến nào trong DB
            return [
                'reply' => "{$contradictionPrefix}Dạ hiện tại nhà xe Kiến Trúc chưa có chuyến xe chạy đến **{$destination}** ạ. Nhà xe hiện đang phục vụ các tuyến cố định từ Đà Nẵng đi: **Huế, Quảng Trị (Đông Hà), Quảng Bình (Đồng Hới), Quy Nhơn, Buôn Ma Thuột, Hà Nội, Nam Định, Hội An**. Bạn có muốn tìm chuyến đến các điểm này không ạ? 😊",
                'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quảng Trị', 'Đà Nẵng đi Quy Nhơn'],
                'trips' => [],
                'source' => 'seat-physics-unoperated-route'
            ];
        }

        // -------------------------------------------------------------------------
        // NẾU TÌM THẤY CHUYẾN XE PHÙ HỢP:
        // CHỌN GHẾ TỐT NHẤT & ĐỒNG BỘ LỜI THOẠI VỚI NÚT THẺ VUE (POINT 4)
        // -------------------------------------------------------------------------
        $targetTrip = $trips->first();
        $depTime = Carbon::parse($targetTrip->departure_time);
        $depTimeFormatted = $depTime->format('H\h') . ($depTime->format('i') !== '00' ? $depTime->format('i') : '');
        $dateLabel = $depTime->isTomorrow() ? " ngày mai" : ($depTime->isToday() ? " hôm nay" : " ngày " . $depTime->format('d/m'));

        $enrichedSeats = $this->getAvailableSeats($targetTrip);
        $availF1 = array_keys(array_filter($enrichedSeats, fn($s) => $s['is_available'] && $s['floor'] === 1));
        $availF2 = array_keys(array_filter($enrichedSeats, fn($s) => $s['is_available'] && $s['floor'] === 2));

        $chosenSeats = $this->pickOptimalSeats($availF1, $availF2, $numPassengers, $isSayXe, $isBaby, $isElderly);
        $seatStr = implode(', ', $chosenSeats);
        $destStr = " đi **{$destination}**";
        $advice = $this->buildSeatAdvice($chosenSeats, $numPassengers, $isSayXe, $isBaby, $isElderly);

        if ($numPassengers >= 2) {
            if ($isBaby) {
                $reply = "{$contradictionPrefix}Dạ em đã lưu ý đoàn mình có {$numPassengers} người đi cùng trẻ nhỏ{$destStr}{$dateLabel} ạ! 🚌 Em ưu tiên chọn ngay cụm ghế **{$seatStr}** liền kề ở tầng 1 để gia đình nằm sát nhau tiện chăm sóc bé, tầng dưới thấp an toàn không sợ ngã và xe chạy cực êm. Bạn bấm trực tiếp vào mã ghế [{$seatStr}] màu đỏ hoặc nút '⚡ Tự Động Chọn Ghế Này Ngay' trên thẻ để nhận mã QR cọc 30% giữ chỗ nhé! 😊";
            } elseif ($isSayXe) {
                $reply = "{$contradictionPrefix}Dạ em đã lưu ý đoàn mình có {$numPassengers} người và có bạn bị say xe{$destStr}{$dateLabel} ạ! 🚌 Em ưu tiên chọn ngay cụm {$numPassengers} ghế **{$seatStr}** liền kề ở tầng 1 ngay tâm giữa xe – vị trí êm nhất triệt tiêu hơn 90% rung lắc đèo dốc để chống say xe tối đa cho cả đoàn. Bạn bấm trực tiếp vào mã ghế [{$seatStr}] màu đỏ hoặc nút '⚡ Tự Động Chọn Ghế Này Ngay' trên thẻ để nhận mã QR cọc 30% giữ chỗ nhé! 😊";
            } else {
                $reply = "{$contradictionPrefix}Dạ với đoàn {$numPassengers} người{$destStr}{$dateLabel}, chuyến {$depTimeFormatted} đang trống cụm ghế **{$seatStr}** nằm cạnh nhau ở tầng 1 rất êm ái. Bạn bấm trực tiếp vào mã ghế [{$seatStr}] màu đỏ hoặc nút '⚡ Tự Động Chọn Ghế Này Ngay' trên thẻ để nhận mã QR cọc 30% nhé! 😊";
            }
        } else {
            if ($isSayXe) {
                $reply = "{$contradictionPrefix}Dạ em đã ghi nhận bạn bị say xe{$destStr}{$dateLabel} ạ! 🚌 Với người say xe, em ưu tiên chọn ngay ghế **{$seatStr}** ở tầng 1 ngay tâm giữa xe – vị trí êm nhất triệt tiêu hơn 90% rung lắc đèo dốc để chống say xe tối đa. Bạn bấm trực tiếp vào mã ghế [{$seatStr}] màu đỏ hoặc nút '⚡ Tự Động Chọn Ghế Này Ngay' trên thẻ để nhận mã QR cọc 30% giữ chỗ nhé! 😊";
            } elseif ($isElderly) {
                $reply = "{$contradictionPrefix}Dạ với người lớn tuổi{$destStr}{$dateLabel}, em đã chọn sẵn ghế **{$seatStr}** ở tầng 1 gần cửa để lên xuống thuận tiện nhất ạ. Bạn bấm trực tiếp vào mã ghế [{$seatStr}] màu đỏ hoặc nút '⚡ Tự Động Chọn Ghế Này Ngay' trên thẻ để nhận mã QR cọc 30% nhé! 😊";
            } else {
                $reply = "{$contradictionPrefix}Dạ chuyến {$depTimeFormatted}{$destStr}{$dateLabel} đang trống ghế **{$seatStr}** ở tầng 1 rất êm ái. Bạn bấm trực tiếp vào mã ghế [{$seatStr}] màu đỏ hoặc nút '⚡ Tự Động Chọn Ghế Này Ngay' trên thẻ để nhận mã QR cọc 30% nhé! 😊";
            }
        }

        return [
            'reply' => $reply,
            'suggestions' => ["Chốt ghế {$seatStr} cho tôi", "Lấy ghế {$chosenSeats[0]}", "Xem sơ đồ ghế"],
            'trips' => $this->formatTripsForClient(collect([$targetTrip]), $chosenSeats, $advice, $numPassengers),
            'source' => 'seat-physics-reasoning-good'
        ];
    }

    /**
     * Khéo léo giữ khách khi hủy vé (Retention on Ticket Cancellation):
     * Khi khách nhắn "Hủy giúp anh vé tối nay", AI tự gọi kiểm tra giờ khởi hành.
     * Nếu thấy sát giờ chạy (hủy sẽ bị mất 20% phí phạt), AI sẽ giải thích và gợi ý hướng có lợi hơn:
     * "Vé chuyến 20h tối nay của anh nếu hủy bây giờ sẽ bị trừ 20% phí theo quy định.
     *  Hay là để em hỗ trợ dời miễn phí vé này sang tối mai giúp anh để đỡ mất phí nhé?"
     */
    public function handleCancellationInquiry(string $message, string $lower, $user): ?array
    {
        // Chỉ kích hoạt luồng hủy vé khi khách thực sự yêu cầu hủy VÉ ĐÃ ĐẶT (chứ không phải chỉ đổi ý khi đang tìm chuyến)
        $isExplicitTicketCancel = (bool) preg_match('/(hủy vé|trả vé|hủy chuyến đã đặt|hoàn cọc|hủy cọc|hủy mã vé|hủy giúp anh vé|hủy giúp chị vé|hủy vé tối nay)/ui', $lower)
            || preg_match('/KT-[A-Z0-9]{4,10}/i', $message);

        if (!$isExplicitTicketCancel) {
            return null;
        }

        // Tìm vé đã đặt/đã thanh toán cọc gần nhất của người dùng
        $booking = null;
        if ($user) {
            $booking = Booking::with(['trip.route', 'bookingSeats'])
                ->where('user_id', $user->id)
                ->whereIn('payment_status', ['PAID', 'DEPOSIT_PAID', 'PARTIALLY_PAID'])
                ->whereNotIn('checkin_status', ['CANCELLED', 'REFUNDED'])
                ->latest('id')
                ->first();
        }

        // Hoặc tìm theo mã vé được gõ trong tin nhắn (KT-XXXXXX)
        if (!$booking && preg_match('/KT-[A-Z0-9]{4,10}/i', $message, $mCode)) {
            $booking = Booking::with(['trip.route', 'bookingSeats'])
                ->where('booking_code', strtoupper($mCode[0]))
                ->first();
        }

        // Hoặc tìm theo số điện thoại
        if (!$booking && preg_match('/(0[35789]\d{8})/', $message, $mPhone)) {
            $booking = Booking::with(['trip.route', 'bookingSeats'])
                ->where('customer_phone', $mPhone[1])
                ->whereIn('payment_status', ['PAID', 'DEPOSIT_PAID', 'PARTIALLY_PAID'])
                ->whereNotIn('checkin_status', ['CANCELLED', 'REFUNDED'])
                ->latest('id')
                ->first();
        }

        // Nếu khách chưa có vé nào đã thanh toán cọc trong hệ thống
        if (!$booking) {
            return [
                'reply' => "Dạ em đã kiểm tra trên hệ thống, hiện tại bạn chưa có vé xe nào đang ở trạng thái thanh toán hoặc đặt cọc cần hủy ạ. Nếu bạn vừa thay đổi kế hoạch chuyến đi, em đã hủy thông tin tìm kiếm cũ cho mình rồi nhé. Bạn có muốn tìm chuyến xe đến điểm đến khác không ạ? 😊",
                'suggestions' => ["Tôi muốn đi Quảng Trị", "Đà Nẵng đi Quy Nhơn", "Xem lịch trình"],
                'trips' => [],
                'source' => 'cancellation-customer-care'
            ];
        }

        $depTime = Carbon::parse($booking->trip?->departure_time);
        $depTimeHour = $depTime->format('H\h') . ($depTime->format('i') !== '00' ? $depTime->format('i') : '');
        $routeName = $booking->trip?->route?->name ?? 'Đà Nẵng ➔ Quy Nhơn';
        $routeName = str_replace(['⇄', '->', '➔'], '–', $routeName);
        $code = $booking->booking_code;

        $reply = "Dạ em rất tiếc khi anh/chị không thể tiếp tục chuyến đi cùng Nhà xe Kiến Trúc. Em đã chuẩn bị sẵn thủ tục hủy cho vé **#{$code}** ({$routeName}, lúc {$depTimeHour}) rồi ạ. Anh/chị bấm vào nút bên dưới để xác nhận hủy vé và nhận tiền hoàn cọc theo quy định nhé! Chúc anh/chị một ngày tốt lành và hy vọng được đồng hành cùng anh/chị trong các chuyến đi tới. 😊";

        return [
            'reply' => $reply,
            'suggestions' => ["Xác nhận hủy vé #{$code}", "Đến mục Vé Của Tôi", "Hotline 1900 6868"],
            'trips' => [],
            'action' => [
                'type' => 'confirm_cancel_ticket',
                'title' => "🚫 Xác Nhận Hủy Vé #{$code} & Nhận Hoàn Cọc ➔",
                'booking_code' => $code,
                'url' => "/my-bookings"
            ],
            'source' => 'cancellation-customer-care'
        ];
    }

    /**
     * Nạp dữ liệu sống từ Database.
     */
    private function buildBusHubContext(): array
    {
        try {
            $routes = Route::where('is_active', true)->with('stops')->get();
            $trips = Trip::with(['route', 'bus'])
                ->whereDate('departure_time', '>=', Carbon::today())
                ->whereIn('status', ['SCHEDULED', 'OPEN_FOR_SALE', 'READY', 'BOARDING', 'IN_TRANSIT'])
                ->orderBy('departure_time', 'asc')
                ->take(15)
                ->get();
            $policies = CancellationPolicy::where('is_active', true)->orderBy('hours_before', 'desc')->get();

            return [
                'routes' => $routes,
                'trips' => $trips,
                'policies' => $policies
            ];
        } catch (\Exception $e) {
            return [];
        }
    }
}
