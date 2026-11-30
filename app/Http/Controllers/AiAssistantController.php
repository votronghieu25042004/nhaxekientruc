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
     * Bộ phân tích ngày giờ tiếng Việt thống nhất (loại bỏ hardcode 27/28, phân biệt Thứ 7 vs Chủ Nhật).
     */
    public static function parseVietnameseDateAndTime(string $text): array
    {
        $lower = mb_strtolower($text, 'UTF-8');
        $unaccented = self::stripVN($text);
        $now = Carbon::now('Asia/Ho_Chi_Minh');

        $date = $now->format('Y-m-d');
        $hasExplicitDate = false;

        if (preg_match('/\bngay\s+(\d{1,2})(?:\/(\d{1,2}))?(?:\/(\d{4}))?\b/i', $unaccented, $mDate) || preg_match('/\b(\d{1,2})\/(\d{1,2})(?:\/(\d{4}))?\b/', $unaccented, $mDate)) {
            $d = (int) $mDate[1];
            $m = !empty($mDate[2]) ? (int) $mDate[2] : $now->month;
            $y = !empty($mDate[3]) ? (int) $mDate[3] : ($m < $now->month ? $now->year + 1 : $now->year);
            try {
                $parsed = Carbon::create($y, $m, $d, 0, 0, 0, 'Asia/Ho_Chi_Minh');
                if ($parsed->day === $d && $parsed->month === $m) {
                    $date = $parsed->format('Y-m-d');
                    $hasExplicitDate = true;
                }
            } catch (\Throwable $e) {
            }
        } elseif (preg_match('/\b(\d{4})-(\d{2})-(\d{2})\b/', $unaccented, $mIso)) {
            $date = $mIso[0];
            $hasExplicitDate = true;
        } elseif (preg_match('/\b(ngay mot|ngay kia)\b/i', $unaccented)) {
            $date = $now->copy()->addDays(2)->format('Y-m-d');
            $hasExplicitDate = true;
        } elseif (preg_match('/\b(ngay mai|sang mai|chieu mai|toi mai)\b/i', $unaccented) || (preg_match('/\bmai\b/i', $unaccented) && !preg_match('/\b(khuyen mai|thoai mai)\b/i', $unaccented))) {
            $date = $now->copy()->addDay()->format('Y-m-d');
            $hasExplicitDate = true;
        } elseif (preg_match('/\b(chu nhat|\bcn\b)\b/i', $unaccented)) {
            $date = ($now->isSunday() ? $now : $now->copy()->next(Carbon::SUNDAY))->format('Y-m-d');
            $hasExplicitDate = true;
        } elseif (preg_match('/\b(thu 7|thu bay|cuoi tuan)\b/i', $unaccented)) {
            $date = ($now->isSaturday() ? $now : $now->copy()->next(Carbon::SATURDAY))->format('Y-m-d');
            $hasExplicitDate = true;
        } elseif (preg_match('/\bthu\s*([2-6])\b/i', $unaccented, $mDow)) {
            $dowMap = [
                '2' => Carbon::MONDAY,
                '3' => Carbon::TUESDAY,
                '4' => Carbon::WEDNESDAY,
                '5' => Carbon::THURSDAY,
                '6' => Carbon::FRIDAY,
            ];
            $targetDow = $dowMap[$mDow[1]] ?? Carbon::MONDAY;
            $date = ($now->dayOfWeek === $targetDow ? $now : $now->copy()->next($targetDow))->format('Y-m-d');
            $hasExplicitDate = true;
        } elseif (preg_match('/\btuan sau\b/i', $unaccented)) {
            $date = $now->copy()->addDays(7)->format('Y-m-d');
            $hasExplicitDate = true;
        } elseif (preg_match('/\b(hom nay|bua nay|sang nay|chieu nay|toi nay)\b/i', $unaccented)) {
            $date = $now->format('Y-m-d');
            $hasExplicitDate = true;
        }

        $timePeriod = 'all_day';
        $specificTime = null;
        $hasTime = false;

        if (preg_match('/\b(\d{1,2})\s*(?:h|:)\s*(\d{2})?\b/i', $unaccented, $mTime)) {
            $h = (int) $mTime[1];
            $min = !empty($mTime[2]) ? $mTime[2] : '00';
            if ($h >= 0 && $h <= 23 && (int) $min >= 0 && (int) $min <= 59) {
                $specificTime = sprintf('%02d:%02d', $h, $min);
                $hasTime = true;
                if ($h >= 5 && $h <= 11) {
                    $timePeriod = 'morning';
                } elseif ($h >= 12 && $h <= 17) {
                    $timePeriod = 'afternoon';
                } else {
                    $timePeriod = 'evening';
                }
            }
        } elseif (preg_match('/\b(buoi sang|sang som|sang mai|sang nay|\bsang\b)\b/i', $unaccented) || preg_match('/\b(buổi sáng|sáng sớm|sáng mai|sáng nay|\bsáng\b)\b/ui', $lower)) {
            $timePeriod = 'morning';
            $hasTime = true;
        } elseif (preg_match('/\b(buoi chieu|chieu mai|chieu nay|buoi trua|trua nay|trua mai|\btrua\b|\bchieu\b)\b/i', $unaccented) || preg_match('/\b(buổi chiều|chiều mai|chiều nay|buổi trưa|\btrưa\b|\bchiều\b)\b/ui', $lower)) {
            $timePeriod = 'afternoon';
            $hasTime = true;
        } elseif (preg_match('/\b(buoi toi|toi mai|toi nay|chuyen toi|chieu toi|ban dem|buoi dem|nua dem|\bdem\b|\bkhuya\b)\b/i', $unaccented) || preg_match('/\b(buổi tối|tối mai|tối nay|chuyến tối|chiều tối|\btối\b|\bđêm\b)\b/ui', $lower)) {
            $timePeriod = 'evening';
            $hasTime = true;
        }

        return [
            'date' => $date,
            'has_date' => $hasExplicitDate,
            'time_period' => $timePeriod,
            'specific_time' => $specificTime,
            'has_time' => $hasTime,
        ];
    }

    /**
     * Phân tích chuyên sâu cặp [Điểm Đi, Điểm Đến] kèm cờ xác định khách đã nêu rõ điểm xuất phát
     * hay cặp tỉnh không đi qua trung tâm Đà Nẵng (VD: Quảng Trị đi Huế, TP.HCM đi Huế).
     */
    public static function analyzeOriginDestinationContext(string $text): array
    {
        $unacc = self::stripVN($text);

        $coreProvinces = [
            'Đà Nẵng'          => '/\b(da nang|dn|ben xe trung tam da nang|566 nui thanh|hai chau|thanh khe|lien chieu|cam le|son tra|ngu hanh son)\b/i',
            'Thừa Thiên - Huế' => '/\b(thua thien|hue|phu bai|lang co)\b/i',
            'Quảng Trị'        => '/\b(quang tri|quan tri|dong ha|vinh linh|gio linh)\b/i',
            'Quảng Bình'       => '/\b(quang binh|dong hoi|ba don|le thuy)\b/i',
            'Quy Nhơn'         => '/\b(quy nhon|binh dinh|an nhon)\b/i',
            'Buôn Ma Thuột'    => '/\b(buon ma thuot|dak lak|daklak|bmt|ban me thuot)\b/i',
        ];

        $externalHubs = [
            'TP. Hồ Chí Minh' => '/\b(tp\.?\s*hcm|tphcm|hcm|ho chi minh|sai gon|sgn)\b/i',
            'Hà Nội'         => '/\b(ha noi|my dinh|giap bat|nuoc ngam)\b/i',
            'Đà Lạt'         => '/\b(da lat|dalat|lam dong)\b/i',
            'Nha Trang'      => '/\b(nha trang|khanh hoa)\b/i',
            'Hải Phòng'      => '/\b(hai phong)\b/i',
            'Cần Thơ'        => '/\b(can tho)\b/i',
            'Vũng Tàu'       => '/\b(vung tau)\b/i',
            'Nghệ An'        => '/\b(nghe an|\bvinh\b)\b/i',
            'Thanh Hóa'      => '/\b(thanh hoa)\b/i',
            'Hà Tĩnh'        => '/\b(ha tinh)\b/i',
            'Phú Yên'        => '/\b(phu yen|tuy hoa)\b/i',
            'Gia Lai'        => '/\b(gia lai|pleiku)\b/i',
        ];

        $mentions = [];
        foreach (array_merge($coreProvinces, $externalHubs) as $stdName => $pattern) {
            if (preg_match($pattern, $unacc, $m, PREG_OFFSET_CAPTURE)) {
                $mentions[] = [
                    'name' => $stdName,
                    'pos' => $m[0][1],
                    'len' => strlen($m[0][0]),
                    'is_external' => isset($externalHubs[$stdName]),
                ];
            }
        }
        usort($mentions, fn($a, $b) => $a['pos'] <=> $b['pos']);

        $origin = null;
        $destination = null;
        $originExplicit = false;
        $unsupportedPair = false;
        $externalOrigin = null;
        $externalDest = null;

        if (count($mentions) >= 2) {
            // Ưu tiên kiểm tra giới từ "từ <A>" và "đi/đến/tới/về/ra/vào <B>"
            $fromMention = null;
            $toMention = null;
            foreach ($mentions as $loc) {
                $before = substr($unacc, max(0, $loc['pos'] - 25), min(25, $loc['pos']));
                if (preg_match('/\b(tu|xuat phat tu|xuat phat o|bat dau tu|bat dau o|don o|don tai|di tu)\s*$/i', $before)) {
                    $fromMention = $loc;
                } elseif (preg_match('/\b(di|den|toi|ve|ra|vao|xuong|len|qua)\s*$/i', $before)) {
                    $toMention = $loc;
                }
            }

            if ($fromMention && $toMention && $fromMention['name'] !== $toMention['name']) {
                $originLoc = $fromMention;
                $destLoc = $toMention;
            } elseif ($fromMention) {
                $originLoc = $fromMention;
                $other = array_values(array_filter($mentions, fn($x) => $x['name'] !== $fromMention['name']));
                $destLoc = $other[0] ?? $mentions[1];
            } elseif ($toMention && count($mentions) >= 2) {
                $destLoc = $toMention;
                $other = array_values(array_filter($mentions, fn($x) => $x['name'] !== $toMention['name']));
                $originLoc = $other[0] ?? $mentions[0];
            } else {
                $originLoc = $mentions[0];
                $destLoc = $mentions[1];
            }

            $origin = $originLoc['name'];
            $destination = $destLoc['name'];
            $originExplicit = true;

            if ($originLoc['is_external']) {
                $externalOrigin = $origin;
                $unsupportedPair = true;
            }
            if ($destLoc['is_external']) {
                $externalDest = $destination;
                $unsupportedPair = true;
            }
            if (!$originLoc['is_external'] && !$destLoc['is_external'] && $origin !== 'Đà Nẵng' && $destination !== 'Đà Nẵng') {
                // Ví dụ: Quảng Trị -> Huế hoặc Quy Nhơn -> Huế (chưa chạy thẳng không qua Đà Nẵng)
                $unsupportedPair = true;
            }
        } elseif (count($mentions) === 1) {
            $single = $mentions[0];
            $before = substr($unacc, max(0, $single['pos'] - 25), min(25, $single['pos']));
            $isSingleAsOrigin = (bool) preg_match('/\b(tu|xuat phat tu|xuat phat o|bat dau tu|bat dau o)\s*$/i', $before);

            if ($single['is_external']) {
                $unsupportedPair = true;
                if ($isSingleAsOrigin) {
                    $origin = $single['name'];
                    $externalOrigin = $single['name'];
                    $originExplicit = true;
                } else {
                    $destination = $single['name'];
                    $externalDest = $single['name'];
                }
            } elseif ($single['name'] === 'Đà Nẵng') {
                if (preg_match('/\b(ve da nang|ve lai da nang|den da nang|toi da nang|vao da nang|ra da nang|xuong da nang|di da nang)\b/i', $unacc)) {
                    $destination = 'Đà Nẵng';
                } else {
                    $origin = 'Đà Nẵng';
                    $originExplicit = true;
                }
            } else {
                if ($isSingleAsOrigin) {
                    $origin = $single['name'];
                    $originExplicit = true;
                    // Chiều từ tỉnh đó về Đà Nẵng nếu khách nói "từ Huế về" / "từ Huế..."
                    if (preg_match('/\bve\b/i', $unacc)) {
                        $destination = 'Đà Nẵng';
                    }
                } else {
                    $destination = $single['name'];
                    $origin = 'Đà Nẵng';
                    // Chỉ coi là đã rõ điểm xuất phát Đà Nẵng nếu câu nói nhắc Đà Nẵng hoặc ngụ ý rõ từ Đà Nẵng đi tỉnh (vd "từ ĐN", "bến xe trung tâm")
                    $originExplicit = false;
                }
            }
        }

        return [
            'origin' => $origin,
            'destination' => $destination,
            'origin_explicit' => $originExplicit,
            'unsupported_pair' => $unsupportedPair,
            'external_origin' => $externalOrigin,
            'external_destination' => $externalDest,
        ];
    }

    /**
     * Nhận diện cặp [Điểm Đi, Điểm Đến] chính xác theo đúng thứ tự / giới từ, chống đảo ngược chiều xe.
     */
    public static function detectOriginAndDestination(string $text): array
    {
        $ctx = self::analyzeOriginDestinationContext($text);
        return [$ctx['origin'], $ctx['destination']];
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
     * Chỉ gợi ý ghế cụ thể khi khách thật sự hỏi về ghế/giường/vị trí/thể trạng hoặc yêu cầu chọn/chốt ghế.
     * Tránh tự ý đính kèm ghế (A01, A02...) khi khách mới hỏi thông tin chuyến xe, giờ chạy hoặc điểm tích lũy.
     */
    public static function wantsSeatRecommendation(string $message, array $memory = []): bool
    {
        $lower = mb_strtolower($message, 'UTF-8');
        $unaccented = self::stripVN($message);

        if (!empty($memory['is_seat_change_request'])) {
            return true;
        }

        // Nhắc trực tiếp mã ghế (A05, B02...) hoặc hỏi ghế/giường/tầng/vị trí/sơ đồ
        if (preg_match('/\b([AB]\d{2})\b/i', $unaccented)) {
            return true;
        }
        if (preg_match('/\b(ghe|giuong|cho ngoi|so do|tang 1|tang 2|tang duoi|tang tren|canh cua|sat cua|cua so|giua xe|dau xe|cuoi xe|cho nao|vi tri|chon giup|goi y ghe|tu van ghe|chon ghe|chot ghe|giu ghe|giu cho|dat ghe|ghe trong|con ghe)\b/i', $unaccented)) {
            return true;
        }

        // Nêu nhu cầu thể trạng / đoàn nhiều người cần AI chọn vị trí phù hợp
        if (preg_match('/\b(say xe|say tau|chong mat|buon non|tien dinh|rieng tu|rem che|kin dao|nguoi gia|lon tuoi|cao tuoi|ong ba|em be|tre em|tre nho|mang thai|co bau|ba bau|thai phu|chan dai|yen tinh|kho ngu|vali to)\b/i', $unaccented)) {
            return true;
        }

        if (preg_match('/\b(\d+\s*(ghe|cho|nguoi)|hai\s*(ghe|cho|nguoi)|ba\s*(ghe|cho|nguoi)|bon\s*(ghe|cho|nguoi)|cap doi|vo chong|gia dinh)\b/i', $unaccented)) {
            return true;
        }

        // Nếu trong lịch sử trước đó khách đã đề cập thể trạng say xe/ghế VÀ câu hiện tại đang hỏi chuyến
        if (
            (!empty($memory['has_motion_sickness']) || !empty($memory['is_elderly']) || !empty($memory['is_baby']) || !empty($memory['is_rieng_tu']))
            && preg_match('/\b(dat ve|chuyen|xe|ve|di|ve|tang|chot)\b/i', $unaccented)
        ) {
            return true;
        }

        return false;
    }

    /**
     * Chuẩn hóa tên địa danh khi Gemini gọi tool để khớp chính xác cột origin/destination trong DB.
     */
    private static function normalizeLocationFilter(?string $raw): ?string
    {
        if (empty($raw)) {
            return null;
        }
        $clean = trim(preg_replace('/\([^)]*\)/', '', $raw));
        $unacc = self::stripVN($clean);

        if (str_contains($unacc, 'hue') || str_contains($unacc, 'thua thien')) return 'Huế';
        if (str_contains($unacc, 'quang tri') || str_contains($unacc, 'dong ha')) return 'Quảng Trị';
        if (str_contains($unacc, 'quang binh') || str_contains($unacc, 'dong hoi')) return 'Quảng Bình';
        if (str_contains($unacc, 'quy nhon') || str_contains($unacc, 'binh dinh')) return 'Quy Nhơn';
        if (str_contains($unacc, 'buon ma thuot') || str_contains($unacc, 'dak lak') || str_contains($unacc, 'daklak') || str_contains($unacc, 'bmt')) return 'Buôn Ma Thuột';
        if (str_contains($unacc, 'da nang')) return 'Đà Nẵng';

        return $clean;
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
        $isPolicyOrHypothetical = (bool) preg_match('/\b(nếu|neu|giả sử|gia su|trường hợp|truong hop|có được|co duoc|hoàn|hoan|phí hủy|phi huy|chính sách|chinh sach)\b/ui', $currentMessage)
            || str_contains($currentMessage, '?');

        if (!$isPolicyOrHypothetical && preg_match('/(khong muon di|thoi khong di|doi y|khong di nua|bo chuyen)\s+(ve\s+|den\s+|toi\s+)?(hu[eế]|quang tri|quang binh|quy nhon|da nang|buon ma thuot|dak lak|bmt)/ui', $combinedText, $mRej)) {
            $rawRej = trim($mRej[3] ?? '');
            $rejectedDest = $this->detectDestinationInText($rawRej);
        }

        // 4. Nhận diện điểm đi & điểm đến đang thảo luận (Kế thừa từ tin nhắn trước)
        $odCtx = self::analyzeOriginDestinationContext($currentMessage);
        $currentOrigin = $odCtx['origin'];
        $currentDest = $odCtx['destination'];
        $hasExplicitOrigin = $odCtx['origin_explicit'];

        // Rà ngược các lượt user trước để gom đủ cặp Origin + Destination & Origin Explicit
        foreach (array_reverse($allUserTexts) as $txt) {
            $tCtx = self::analyzeOriginDestinationContext($txt);
            if ($tCtx['origin_explicit']) {
                $hasExplicitOrigin = true;
                if (!$currentOrigin && $tCtx['origin']) {
                    $currentOrigin = $tCtx['origin'];
                }
            }
            if (!$currentDest && $tCtx['destination'] && $tCtx['destination'] !== $rejectedDest) {
                $currentDest = $tCtx['destination'];
                if (!$currentOrigin) {
                    $currentOrigin = $tCtx['origin'];
                }
            }
            if ($currentDest && $currentOrigin && $hasExplicitOrigin) {
                break;
            }
        }

        // 5. Ghi nhớ ngày đi, khung giờ và điểm đón/trả xuyên suốt các lượt hội thoại
        $travelDate = null;
        $travelTimePeriod = 'all_day';
        $travelSpecificTime = null;
        $hasDate = false;
        $hasTime = false;
        foreach (array_reverse($allUserTexts) as $txt) {
            $dtTurn = self::parseVietnameseDateAndTime($txt);
            if (!$hasDate && !empty($dtTurn['has_date'])) {
                $hasDate = true;
                $travelDate = $dtTurn['date'];
            }
            if (!$hasTime && !empty($dtTurn['has_time'])) {
                $hasTime = true;
                $travelTimePeriod = $dtTurn['time_period'];
                $travelSpecificTime = $dtTurn['specific_time'];
            }
            if ($hasDate && $hasTime) {
                break;
            }
        }

        $hasExplicitPassengerCount = (bool) preg_match('/\b(\d+\s*(nguoi|ve|ghe|cho|khach|ban)|hai\s*(nguoi|ve)|ba\s*(nguoi|ve)|bon\s*(nguoi|ve)|mot\s*minh|1\s*minh|di\s*rieng|cap doi|vo chong|gia dinh)\b/i', $unaccentedCombined);
        $hasPickupOrDropoff = (bool) preg_match('/\b(don tai|don o|ben xe|van phong|566 nui thanh|trung chuyen|hai chau|thanh khe|lien chieu|cam le|son tra|ngu hanh son|an cuu|phia nam|lang co|phu bai|dong ha|dong hoi|ql1a|quoc lo)\b/i', $unaccentedCombined);
        $hasOrigin = $hasExplicitOrigin;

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

        // 8. Nhận diện khách nói thực sự hủy tìm kiếm chuyến / phủ nhận tuyến (LOẠI TRỪ câu hỏi chính sách hoàn cọc)
        $isChangingMind = !$isPolicyOrHypothetical
            && (bool) preg_match('/\b(khong muon di|thoi khong di|doi y khong di|khong di nua|bo chuyen|khong dat nua|thoi khong dat|ko dat nua|k dat nua|khong di.*dau|co di.*dau|huy tim|dung tim)\b/i', $currentUnaccented);

        return [
            'has_motion_sickness' => $hasSayXe,
            'is_elderly' => $isElderly,
            'is_baby' => $isBaby,
            'is_rieng_tu' => $isRiengTu,
            'is_insisting_rieng_tu' => $isInsistingRiengTu,
            'is_window_preferred' => $isWindowPreferred,
            'is_seat_change_request' => $isSeatChangeRequest,
            'passenger_count' => $passengerCount,
            'has_passenger_count' => $hasExplicitPassengerCount,
            'rejected_destination' => $rejectedDest,
            'current_origin' => $currentOrigin,
            'current_destination' => $currentDest,
            'origin_explicit' => $hasExplicitOrigin,
            'unsupported_pair' => $odCtx['unsupported_pair'],
            'has_date' => $hasDate,
            'has_time' => $hasTime,
            'travel_date' => $travelDate,
            'travel_time_period' => $travelTimePeriod,
            'travel_specific_time' => $travelSpecificTime,
            'has_pickup_dropoff' => $hasPickupOrDropoff,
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
        // 0.0. KHÁCH ĐỔI Ý / PHỦ NHẬN / HỦY TÌM CHUYẾN (LUÔN TRẢ trips: [])
        // =========================================================================
        if ($memory['is_changing_mind']) {
            $nameStr = $user ? " bạn **{$user->name}**" : " bạn";
            $destStr = !empty($memory['rejected_destination']) ? " đi " . $memory['rejected_destination'] : "";
            return response()->json([
                'reply' => "Dạ vâng{$nameStr}, em đã hủy tìm kiếm chuyến{$destStr} cho mình rồi ạ! Khi nào bạn cần tìm tuyến khác hay hỗ trợ thông tin gì cứ nhắn em nhé. 😊",
                'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%'],
                'trips' => [],
                'source' => 'search-cancelled'
            ]);
        }

        // =========================================================================
        // 0.0. XỬ LÝ PHÀN NÀN (KHI KHÁCH BỰC MÌNH "SAO NGU VẬY", "DỐT VẬY")
        // =========================================================================
        $isComplaining = (bool) preg_match('/(sao ngu|sao nguu|ngu vay|nguu vay|ngu the|nguu the|dot vay|dot the|sao dot|kem vay|kem the|cha hieu|khong hieu|tra loi vo van|tra loi sai|sao do vay|nguu nhu|ngu nhu)/i', $unaccented);
        if ($isComplaining) {
            $nameStr = $user ? " bạn **{$user->name}**" : " bạn";
            return response()->json([
                'reply' => "Dạ em thành thật xin lỗi{$nameStr} vì phản hồi trước đó chưa đúng ý mình ạ! 🙏 Bạn đang cần tìm chuyến xe đi đâu hoặc cần hỗ trợ gì, bạn nói rõ giúp em để em xử lý ngay nhé!",
                'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%'],
                'trips' => [],
            ]);
        }

        // =========================================================================
        // 0.1. CHÀO HỎI NHANH (GREETING) - CHỈ CHÀO ĐƠN THUẦN, KHÔNG CHẶN CÂU HỎI KÈM THEO
        // =========================================================================
        $isGreeting = (bool) preg_match('/^(xin\s*chao|chao|hello|hi|hey|alo)\b/i', $unaccented)
            || in_array($unaccented, ['xin chao', 'xin chao ban', 'chao', 'chao ban', 'chao em', 'chao anh', 'chao chi', 'hello', 'hi', 'alo']);

        $isPureGreeting = $isGreeting
            && count(explode(' ', trim($unaccented))) <= 4
            && !preg_match('/(\?|may|khi nao|bao nhieu|o dau|khong|di|ve|xe|chuyen|ghe|gia|lich|tuyen|dat|huy|say|tien|muon|can|mua|gio|cuoi|thu|hoan|coc)/i', $unaccented);

        if ($isPureGreeting) {
            $nameStr = $user ? " bạn **{$user->name}**" : " bạn";
            return response()->json([
                'reply' => "Dạ em chào{$nameStr} ạ! Em là **Bé Kiến Trúc DAU** - Nhà xe Kiến Trúc Đà Nẵng. Em có thể hỗ trợ gì cho chuyến đi hôm nay của mình ạ? 😊",
                'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%', 'Ưu đãi sinh viên'],
                'trips' => [],
            ]);
        }

        // =========================================================================
        // 0.2. XÁC NHẬN THANH TOÁN KHI KHÁCH BÁO ĐÃ CHUYỂN KHOẢN / ĐÃ THANH TOÁN
        // Đối soát thực tế qua SePay/DB theo đúng mã vé (chống thanh toán khống)
        // =========================================================================
        $paymentConfirmResult = $this->handlePaymentConfirmationInquiry($request, $message, $lower, $user, $history);
        if ($paymentConfirmResult !== null) {
            return response()->json($paymentConfirmResult);
        }

        // =========================================================================
        // 0.3. LUỒNG ĐẶT VÉ HỘI THOẠI ĐANG CHỜ OTP / NHẬP THÔNG TIN (THOÁT KHI ĐỔI CHỦ ĐỀ)
        // =========================================================================
        $bookingState = (array) $request->input('booking_state', []);
        if (!empty($bookingState['step']) && in_array($bookingState['step'], ['AWAITING_OTP', 'AWAITING_CUSTOMER_INFO', 'AWAITING_CONFIRMATION'])) {
            $isTopicSwitch = (bool) preg_match('/\b(thôi|hủy|khong dat|không đặt|đổi ý|doi y|cho hỏi|cho hoi|hỏi tí|hoi ti|xe có|xe co|giá|bao nhiêu|ở đâu|o dau|chính sách|chinh sach|hoàn tiền|hoan tien|điểm tích lũy|tài khoản)\b/ui', $lower);
            if (!$isTopicSwitch) {
                $convBookingResult = $this->handleConversationalBookingFlow($request, $message, $lower, $user, $bookingState);
                if ($convBookingResult !== null) {
                    return response()->json($convBookingResult);
                }
            } else {
                $bookingState = [];
            }
        }

        // =========================================================================
        // 0.4. KIỂM TRA ĐIỂM ĐẾN / CHẶNG CHƯA KHAI THÁC (MỸ ĐÌNH, HÀ NỘI, SÀI GÒN, ĐÀ LẠT, QUẢNG TRỊ ➔ HUẾ...)
        // =========================================================================
        $odCheck = self::analyzeOriginDestinationContext($message);
        $isPolicyOrItemQuery = (bool) preg_match('/\b(diem tich luy|chinh sach|hoan tien|xe may|thu cung|hanh ly)\b/i', $unaccented);
        if (!empty($odCheck['unsupported_pair']) && !$isPolicyOrItemQuery) {
            $uOrig = $odCheck['origin'] ?: 'điểm đón này';
            $uDest = $odCheck['destination'] ?: 'điểm đến này';
            $hubHint = ($odCheck['origin'] && !$odCheck['external_origin'] && $odCheck['destination'] && !$odCheck['external_destination'])
                ? "\n\nHiện Nhà xe Kiến Trúc chuyên chạy các tuyến cố định 2 chiều xuất phát/kết nối trung tâm **Đà Nẵng ⇄ Huế / Quảng Trị / Quảng Bình / Quy Nhơn / Buôn Ma Thuột**, chưa mở bán vé chặng thẳng **{$uOrig} ➔ {$uDest}** không qua Đà Nẵng ạ."
                : "\n\nHiện Nhà xe Kiến Trúc chỉ khai thác 5 tuyến cố định 2 chiều kết nối từ **Đà Nẵng** (đi **Huế, Quảng Trị, Quảng Bình, Quy Nhơn, Buôn Ma Thuột**), chưa phục vụ tuyến **{$uOrig} ➔ {$uDest}** ạ.";

            return response()->json([
                'reply' => "Dạ rất tiếc, hiện tại Nhà xe Kiến Trúc **chưa có chuyến xe chạy tuyến {$uOrig} ➔ {$uDest}** ạ. 🙏{$hubHint}\n\nAnh/chị có cần tìm chuyến xuất phát từ **Đà Nẵng** đi các tỉnh trên không ạ?",
                'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quảng Trị', 'Đà Nẵng đi Quy Nhơn'],
                'trips' => [],
                'source' => 'unoperated-route-pair',
            ]);
        }

        $unoperatedDestResult = $this->handleUnoperatedDestinationInquiry($message, $unaccented, $user);
        if ($unoperatedDestResult !== null) {
            return response()->json($unoperatedDestResult);
        }

        // Chỉ tra cứu sẵn thẻ chuyến xe khi khách thật sự đang hỏi tuyến/lịch/chuyến đi
        $isNonTripTopic = (bool) preg_match('/\b(diem tich luy|tich diem|hang the|hang thanh vien|toi la ai|nho toi|lich su dat|ho so|voucher|ma giam|uu dai|thu cung|cho meo|hanh ly|quen do|mat do|that lac|tre em|em be|hoan tien|chinh sach|quy dinh|xe may|gui hang|wifi|tien nghi|bac tai|tai xe|hotline|tong dai|van phong|dia chi|khieu nai|sao.*tre|xe tre|cham|doi mat khau|dang nhap)\b/i', $unaccented)
            && !preg_match('/\b(tim xe|tim chuyen|dat ve|dat xe|xem lich|lich chay|co chuyen nao|co xe nao|chon ghe|doi ghe)\b/i', $unaccented);
        $matchingTrips = $isNonTripTopic ? [] : $this->findMatchingTrips($message, $history, $memory);

        // =========================================================================
        // 1. ƯU TIÊN GỌI GEMINI API KÈM FUNCTION CALLING (ACTIONABLE AI)
        // =========================================================================
        $geminiKey = $this->getGeminiApiKey();

        if (!empty($geminiKey)) {
            $geminiReply = $this->callGeminiApi($message, $user, $context, $geminiKey, $matchingTrips, $history, $memory);
            if ($geminiReply) {
                $replyLower = mb_strtolower((string) ($geminiReply['reply'] ?? ''), 'UTF-8');
                $looksLikeClarifyOrRefusal = (bool) preg_match('/(xin lỗi|hủy tìm kiếm|dự định xuất phát từ đâu|chưa khai thác|không có dịch vụ|chưa có chuyến|cho em hỏi thêm|bạn muốn đi ngày nào)/u', $replyLower);
                $attachedTrips = array_key_exists('trips', $geminiReply)
                    ? $geminiReply['trips']
                    : (($isNonTripTopic || $looksLikeClarifyOrRefusal) ? [] : $matchingTrips);

                $payload = [
                    'reply' => $geminiReply['reply'],
                    'suggestions' => $geminiReply['suggestions'] ?? ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%', 'Ưu đãi sinh viên'],
                    'trips' => $attachedTrips,
                    'source' => $geminiReply['source'] ?? 'gemini-live',
                ];
                if (!empty($geminiReply['qr_data'])) {
                    $payload['qr_data'] = $geminiReply['qr_data'];
                }
                if (!empty($geminiReply['action'])) {
                    $payload['action'] = $geminiReply['action'];
                }
                if (!empty($geminiReply['booking_state'])) {
                    $payload['booking_state'] = $geminiReply['booking_state'];
                }
                return response()->json($payload);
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
            'suggestions' => $result['suggestions'] ?? ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%', 'Ưu đãi sinh viên'],
            'trips' => array_key_exists('trips', $result) ? $result['trips'] : $matchingTrips,
            'action' => $result['action'] ?? null,
            'user_bookings' => $result['user_bookings'] ?? [],
            'source' => $result['source'] ?? 'smart-engine',
        ]);
    }

    /**
     * Helper dùng chung tạo Booking an toàn qua AI:
     * - Chống trùng ghế (Double Booking) trong DB transaction
     * - Tính đúng giá Tầng 1 (A) vs Tầng 2 (B)
     * - Tự động áp dụng ưu đãi Sinh viên 30% (SINHVIEN30) nếu đủ điều kiện
     * - Không tự động Auth::login() chiếm tài khoản người khác
     */
    private function createSafeAiBooking(
        Trip $trip,
        array $seats,
        array $customer,
        $authUser = null,
        string $notesPrefix = '',
        ?string $voucherCode = null,
        ?int $pickupStopId = null,
        ?int $dropoffStopId = null
    ): array {
        $seats = array_values(array_unique(array_filter(array_map(fn($s) => strtoupper(trim((string) $s)), $seats))));
        if (empty($seats)) {
            $seats = ['A01'];
        }

        $trip->loadMissing(['route.stops', 'bus']);

        $name = trim((string) ($customer['name'] ?? ($authUser?->name ?? 'Khách Hàng')));
        $phone = trim((string) ($customer['phone'] ?? ($authUser?->phone ?? '')));
        $email = trim((string) ($customer['email'] ?? ($authUser?->email ?? '')));

        if (empty($phone)) {
            return [
                'success' => false,
                'reason' => 'missing_phone',
                'message' => 'Vui lòng cung cấp số điện thoại để hệ thống giữ ghế và gửi mã vé cho bạn.',
            ];
        }

        if (empty($email)) {
            $cleanPhone = preg_replace('/\D/', '', $phone) ?: 'guest';
            $email = "guest_{$cleanPhone}@nhaxekientruc.vn";
        }

        $stops = $trip->route?->stops ? $trip->route->stops->sortBy('stop_order')->values() : collect();
        $firstStop = ($pickupStopId ? $stops->firstWhere('id', $pickupStopId) : null)
            ?: $stops->first()
            ?: \App\Models\RouteStop::where('route_id', $trip->route_id)->orderBy('stop_order', 'asc')->first()
            ?: \App\Models\RouteStop::first();
        $lastStop = ($dropoffStopId ? $stops->firstWhere('id', $dropoffStopId) : null)
            ?: $stops->last()
            ?: \App\Models\RouteStop::where('route_id', $trip->route_id)->orderBy('stop_order', 'desc')->first()
            ?: \App\Models\RouteStop::latest('id')->first();

        $resolvedPickupId = $firstStop?->id;
        $resolvedDropoffId = $lastStop?->id;
        $pickupOrder = $firstStop?->stop_order ?? 0;
        $dropoffOrder = $lastStop?->stop_order ?? 1;

        $baseF1 = (float) ($trip->floor1_price ?? $trip->base_price ?? $trip->price ?? 150000);
        $baseF2 = (float) ($trip->floor2_price ?: max(50000, $baseF1 - 10000));

        $emailLower = strtolower($email);
        $isStudentEligible = ($authUser && !empty($authUser->is_student))
            || str_contains($emailLower, '.edu.vn')
            || str_contains($emailLower, 'sinhvien')
            || in_array(strtoupper((string) $voucherCode), ['SINHVIEN', 'SINHVIEN30', 'SVVN']);

        $appliedVoucher = null;
        $discountRatio = 0.0;
        $maxDiscount = 150000.0;
        if ($isStudentEligible) {
            $svVoucher = \App\Models\Voucher::where('code', 'SINHVIEN30')->where('is_active', true)->first();
            if ($svVoucher) {
                $appliedVoucher = 'SINHVIEN30';
                $discountRatio = ((float) ($svVoucher->discount_value ?: 30)) / 100.0;
                $maxDiscount = (float) ($svVoucher->max_discount ?: 150000);
            } else {
                $appliedVoucher = 'SINHVIEN30';
                $discountRatio = 0.30;
            }
        }

        return \Illuminate\Support\Facades\DB::transaction(function () use (
            $trip, $seats, $authUser, $name, $phone, $email,
            $resolvedPickupId, $resolvedDropoffId, $pickupOrder, $dropoffOrder,
            $baseF1, $baseF2, $appliedVoucher, $discountRatio, $maxDiscount, $notesPrefix
        ) {
            $occupied = \App\Services\SeatSegmentService::getAllBookedSeatsForTrip($trip->id);
            $conflicted = array_values(array_intersect($seats, $occupied));
            if (!empty($conflicted)) {
                $allSeats = array_merge(
                    array_map(fn($i) => sprintf('A%02d', $i), range(1, 18)),
                    array_map(fn($i) => sprintf('B%02d', $i), range(1, 12))
                );
                $avail = array_values(array_diff($allSeats, $occupied));
                return [
                    'success' => false,
                    'reason' => 'seat_conflict',
                    'conflict_seats' => $conflicted,
                    'available_seats' => $avail,
                    'message' => 'Ghế ' . implode(', ', $conflicted) . ' đã có hành khách khác đặt hoặc đang giữ chỗ. Vui lòng chọn ghế khác (gợi ý trống: ' . implode(', ', array_slice($avail, 0, 5)) . ').',
                ];
            }

            $seatFares = [];
            $subtotal = 0.0;
            foreach ($seats as $sNum) {
                $isF2 = str_starts_with($sNum, 'B');
                $fare = $isF2 ? $baseF2 : $baseF1;
                $seatFares[$sNum] = $fare;
                $subtotal += $fare;
            }

            $discountAmount = 0.0;
            if ($appliedVoucher && $discountRatio > 0) {
                $discountAmount = min($maxDiscount, round($subtotal * $discountRatio));
            }
            $totalAmount = max(0, $subtotal - $discountAmount);
            $depositAmount = (float) round($totalAmount * 0.3);

            $bookingCode = 'KT-' . strtoupper(\Illuminate\Support\Str::random(6));
            $prefix = trim($notesPrefix) ? (trim($notesPrefix) . ' | ') : '';
            $voucherNote = $appliedVoucher ? " | Áp dụng {$appliedVoucher} (-" . number_format($discountAmount, 0, ',', '.') . "đ)" : '';

            $booking = \App\Models\Booking::create([
                'booking_code' => $bookingCode,
                'user_id' => $authUser?->id,
                'trip_id' => $trip->id,
                'booking_source' => 'AI_AGENT',
                'customer_name' => $name,
                'customer_phone' => $phone,
                'customer_email' => $email,
                'pickup_stop_id' => $resolvedPickupId,
                'dropoff_stop_id' => $resolvedDropoffId,
                'pickup_order' => $pickupOrder,
                'dropoff_order' => $dropoffOrder,
                'total_seats' => count($seats),
                'voucher_code' => $appliedVoucher,
                'discount_amount' => $discountAmount,
                'total_amount' => $totalAmount,
                'paid_amount' => 0,
                'payment_status' => 'UNPAID',
                'payment_method' => 'DEPOSIT_30',
                'payment_ref_code' => 'VE' . $bookingCode,
                'checkin_status' => 'PENDING',
                'qr_token' => 'QR-' . \Illuminate\Support\Str::uuid()->toString(),
                'notes' => "{$prefix}Đặt qua Trợ lý AI Nhà xe Kiến Trúc. Cọc 30% (" . number_format($depositAmount, 0, ',', '.') . "đ) giữ chỗ 5 phút{$voucherNote}.",
            ]);

            $discountPerSeat = count($seats) > 0 ? round($discountAmount / count($seats)) : 0;
            foreach ($seats as $sNum) {
                \App\Models\BookingSeat::create([
                    'booking_id' => $booking->id,
                    'trip_id' => $booking->trip_id,
                    'seat_number' => $sNum,
                    'floor' => str_starts_with($sNum, 'B') ? 2 : 1,
                    'pickup_order' => $pickupOrder,
                    'dropoff_order' => $dropoffOrder,
                    'price' => max(0, $seatFares[$sNum] - $discountPerSeat),
                ]);
            }

            $vietQr = \App\Services\VietQrService::generatePaymentData($booking, $depositAmount);
            $depTimeStr = $trip->departure_time
                ? Carbon::parse($trip->departure_time)->format('H:i d/m/Y')
                : 'Sắp khởi hành';
            $routeNameStr = $trip->route?->name ?? 'Đà Nẵng ⇄ Miền Trung';

            $qrData = [
                'booking_code' => $bookingCode,
                'seat_numbers' => $seats,
                'customer_name' => $name,
                'customer_phone' => $phone,
                'customer_email' => $email,
                'route_name' => $routeNameStr,
                'departure_time' => $depTimeStr,
                'voucher_code' => $appliedVoucher,
                'discount_amount' => $discountAmount,
                'total_amount' => $totalAmount,
                'deposit_amount' => $depositAmount,
                'deposit_amount_formatted' => number_format($depositAmount, 0, ',', '.') . 'đ',
                'total_amount_formatted' => number_format($totalAmount, 0, ',', '.') . 'đ',
                'qr_url' => $vietQr['mbbank_qr_url'] ?? "https://img.vietqr.io/image/970422-09025042004-compact2.png?amount={$depositAmount}&addInfo=VE{$bookingCode}",
                'bank_name' => $vietQr['bank_name'] ?? 'MBBank (Ngân Hàng Quân Đội)',
                'account_no' => $vietQr['account_no'] ?? '09025042004',
                'account_name' => $vietQr['account_name'] ?? 'VO TRONG HIEU',
                'content' => 'VE' . strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $bookingCode)),
                'payment_url' => "/booking/{$bookingCode}/payment",
                'countdown_seconds' => 300,
                'created_ts' => now()->timestamp * 1000,
            ];

            return [
                'success' => true,
                'booking' => $booking,
                'qr_data' => $qrData,
                'seats' => $seats,
                'applied_voucher' => $appliedVoucher,
                'discount_amount' => $discountAmount,
                'deposit_amount' => $depositAmount,
                'total_amount' => $totalAmount,
                'route_name' => $routeNameStr,
                'departure_time' => $depTimeStr,
            ];
        });
    }

    /**
     * Endpoint API chốt ghế & sinh mã VietQR tức thì khi khách bấm nút trên thẻ chuyến xe.
     */
    public function instantBook(Request $request)
    {
        try {
            if (!\Illuminate\Support\Facades\Cache::has('ai_seat_cleanup_lock')) {
                \Illuminate\Support\Facades\Cache::put('ai_seat_cleanup_lock', true, 120);
                \App\Services\SeatSegmentService::autoReleaseExpiredHolds();
            }

            $user = Auth::user();
            $tripId = $request->input('trip_id');
            $rawSeats = $request->input('seats') ?: $request->input('seat_numbers', []);
            $seats = is_string($rawSeats)
                ? array_filter(array_map('trim', explode(',', $rawSeats)))
                : (array) $rawSeats;

            $customerName = trim((string) ($request->input('customer_name') ?: $request->input('name', '')));
            $customerPhone = trim((string) ($request->input('customer_phone') ?: $request->input('phone', '')));
            $customerEmail = trim((string) ($request->input('customer_email') ?: $request->input('email', '')));
            $voucherCode = trim((string) $request->input('voucher_code', ''));
            $pickupStopId = $request->input('pickup_stop_id') ? (int) $request->input('pickup_stop_id') : null;
            $dropoffStopId = $request->input('dropoff_stop_id') ? (int) $request->input('dropoff_stop_id') : null;

            $trip = Trip::with(['route.stops', 'bus'])->find($tripId);
            if (!$trip) {
                return response()->json([
                    'success' => false,
                    'message' => 'Không tìm thấy chuyến xe phù hợp. Vui lòng chọn lại chuyến xe trên màn hình.'
                ], 404);
            }

            $phone = $user?->phone ?: $customerPhone;
            if (empty($phone)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Vui lòng nhập số điện thoại liên hệ để giữ ghế và nhận mã vé VietQR.'
                ], 422);
            }

            $res = $this->createSafeAiBooking($trip, $seats, [
                'name' => $customerName ?: ($user?->name ?? 'Khách Hàng'),
                'phone' => $phone,
                'email' => $customerEmail ?: ($user?->email ?? ''),
            ], $user, 'Chốt ghế tức thì từ thẻ chuyến xe', $voucherCode ?: null, $pickupStopId, $dropoffStopId);

            if (!$res['success']) {
                return response()->json([
                    'success' => false,
                    'message' => $res['message'],
                    'conflict_seats' => $res['conflict_seats'] ?? [],
                ], 409);
            }

            $seatStr = implode(', ', $res['seats']);
            $discountText = $res['applied_voucher'] ? " (đã áp ưu đãi **{$res['applied_voucher']}** giảm " . number_format($res['discount_amount'], 0, ',', '.') . "đ)" : '';

            return response()->json([
                'success' => true,
                'reply' => "Dạ em đã giữ chỗ thành công ghế **{$seatStr}** trên chuyến xe **{$res['route_name']}** ({$res['departure_time']}){$discountText}! Mã vé: **{$res['booking']->booking_code}**. Bạn quét mã VietQR bên dưới để thanh toán cọc 30% (" . number_format($res['deposit_amount'], 0, ',', '.') . "đ) giữ chỗ nhé! 💳✨",
                'qr_data' => $res['qr_data'],
                'booking_code' => $res['booking']->booking_code,
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'phone' => $user->phone,
                ] : null,
            ]);
        } catch (\Throwable $e) {
            Log::error("Instant book error: " . $e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine());
            return response()->json([
                'success' => false,
                'message' => 'Lỗi khóa ghế: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Endpoint API kiểm tra thanh toán thực tế (chỉ xác nhận khi SePay/DB thực sự ghi nhận giao dịch).
     */
    public function confirmPayment(Request $request)
    {
        $bookingCode = strtoupper(trim((string) $request->input('booking_code', '')));
        if (empty($bookingCode)) {
            return response()->json([
                'success' => false,
                'message' => 'Vui lòng cung cấp mã đặt chỗ để kiểm tra thanh toán.',
            ], 422);
        }

        $booking = Booking::where('booking_code', $bookingCode)->first();
        if (!$booking) {
            return response()->json([
                'success' => false,
                'message' => "Không tìm thấy mã đặt chỗ {$bookingCode}.",
            ], 404);
        }

        $statusRes = app(\App\Http\Controllers\TripController::class)->checkPaymentStatus(new Request(), $booking->booking_code);
        $statusData = json_decode($statusRes->getContent(), true) ?: [];

        if (!empty($statusData['is_paid'])) {
            return response()->json([
                'success' => true,
                'booking_code' => $booking->booking_code,
                'message' => "Thanh toán đặt cọc thành công! Vé {$booking->booking_code} đã được kích hoạt và gửi về email của bạn.",
                'redirect_url' => "/booking/{$booking->booking_code}/payment",
            ]);
        }

        return response()->json([
            'success' => false,
            'booking_code' => $booking->booking_code,
            'message' => "Hệ thống chưa ghi nhận tiền chuyển khoản cho vé {$booking->booking_code}. Vui lòng chuyển khoản đúng nội dung VE" . str_replace('-', '', $booking->booking_code) . " rồi thử kiểm tra lại sau 5-10 giây.",
            'redirect_url' => "/booking/{$booking->booking_code}/payment",
        ], 402);
    }

    /**
     * Xử lý khi khách hàng báo đã chuyển khoản qua chat: CHỈ kiểm tra trạng thái thực tế từ SePay/DB
     * theo đúng mã vé trong tin nhắn/lịch sử hoặc đơn của chính user đang đăng nhập (chống thanh toán khống).
     */
    public function handlePaymentConfirmationInquiry(Request $request, string $message, string $lower, $user, array $history): ?array
    {
        $isPaidIntent = (bool) preg_match('/(đã chuyển|đã thanh toán|chuyển khoản rồi|chuyển tiền rồi|thanh toán rồi|thanh toán thành công|chuyển thành công|đã cọc rồi|đã ck|thanh toan roi|da chuyen|da thanh toan)/ui', $lower);
        if (!$isPaidIntent) {
            return null;
        }

        $booking = null;
        if (preg_match('/KT-[A-Z0-9]{4,10}/i', $message, $mCode)) {
            $booking = Booking::where('booking_code', strtoupper($mCode[0]))->first();
        }

        if (!$booking && !empty($history)) {
            for ($i = count($history) - 1; $i >= 0; $i--) {
                $hText = (string) ($history[$i]['content'] ?? '');
                if (preg_match('/KT-[A-Z0-9]{4,10}/i', $hText, $hmCode)) {
                    $booking = Booking::where('booking_code', strtoupper($hmCode[0]))->first();
                    if ($booking) {
                        break;
                    }
                }
            }
        }

        if (!$booking && $user) {
            $booking = Booking::where('user_id', $user->id)
                ->whereIn('payment_status', ['UNPAID', 'DEPOSIT_PAID', 'PAID'])
                ->latest('id')
                ->first();
        }

        if (!$booking) {
            return [
                'reply' => "Dạ để em kiểm tra giao dịch chuyển khoản chính xác cho mình, anh/chị vui lòng cung cấp **Mã vé** (ví dụ `KT-XXXXXX`) hoặc bấm nút **🔄 Kiểm tra ngay** trên khung mã VietQR nhé! 😊",
                'suggestions' => ['Tôi muốn đặt xe', 'Chính sách cọc 30%'],
            ];
        }

        $statusRes = app(\App\Http\Controllers\TripController::class)->checkPaymentStatus(new Request(), $booking->booking_code);
        $statusData = json_decode($statusRes->getContent(), true) ?: [];

        if (!empty($statusData['is_paid'])) {
            return [
                'reply' => "Dạ hệ thống đã xác nhận nhận thanh toán thành công cho vé **{$booking->booking_code}** rồi ạ! 🎉 Vé điện tử đã kích hoạt chính thức và gửi về email của bạn. Bạn bấm bên dưới để xem trang thanh toán chi tiết nhé!",
                'action' => [
                    'type' => 'view_payment_detail',
                    'title' => '📄 Xem Trang Thanh Toán Chi Tiết ➔',
                    'url' => "/booking/{$booking->booking_code}/payment",
                ],
                'suggestions' => ['Xem vé của tôi', 'Chính sách cọc 30%', 'Tư vấn chuyến mới'],
            ];
        }

        $cleanCode = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $booking->booking_code));
        return [
            'reply' => "Dạ em vừa đối soát cổng thanh toán MBBank/SePay nhưng chưa thấy tiền vào cho vé **{$booking->booking_code}** ạ. ⏳ Anh/chị kiểm tra lại giúp em nội dung chuyển khoản phải ghi đúng **`VE{$cleanCode}`**, sau đó đợi 5–10 giây rồi bấm nút **🔄 Kiểm tra ngay** trên thẻ QR hoặc mở trang thanh toán chi tiết bên dưới nhé!",
            'action' => [
                'type' => 'view_payment_detail',
                'title' => '📄 Xem Trang Thanh Toán Chi Tiết ➔',
                'url' => "/booking/{$booking->booking_code}/payment",
            ],
            'suggestions' => ["Kiểm tra lại vé {$booking->booking_code}", 'Hotline 1900 6067'],
        ];
    }

    /**
     * Endpoint Admin/Staff gửi email nhắc khởi hành 45 phút hàng loạt từ bảng điều khiển AI.
     */
    public function autoNotify(Request $request)
    {
        $user = Auth::user();
        if (!$user || !in_array($user->role, ['admin', 'staff'])) {
            return response()->json(['success' => false, 'message' => 'Bạn không có quyền thực hiện thao tác này.'], 403);
        }

        $isAll = $request->boolean('is_all', false);
        $busFilter = trim((string) $request->input('bus_filter', 'ALL'));

        $query = Booking::with(['trip.route', 'trip.bus', 'trip.driver', 'pickupStop', 'dropoffStop', 'bookingSeats'])
            ->whereIn('payment_status', ['PAID', 'DEPOSIT_PAID', 'PARTIALLY_PAID'])
            ->whereNotIn('checkin_status', ['CANCELLED', 'REFUNDED'])
            ->whereNull('reminder_sent_at')
            ->whereHas('trip', function ($q) use ($isAll, $busFilter) {
                $q->whereDate('departure_time', Carbon::today('Asia/Ho_Chi_Minh'))
                    ->where('departure_time', '>=', Carbon::now('Asia/Ho_Chi_Minh'));
                if (!$isAll && $busFilter !== 'ALL' && !empty($busFilter)) {
                    $q->whereHas('bus', fn($bq) => $bq->where('license_plate', $busFilter));
                }
            });

        $bookings = $query->take(50)->get();
        $sentCount = 0;
        foreach ($bookings as $bk) {
            try {
                if (\App\Services\EmailService::sendDepartureReminderManual($bk)) {
                    $sentCount++;
                }
            } catch (\Throwable $e) {
                Log::warning("[AI_AUTO_NOTIFY_ERR] {$bk->booking_code}: " . $e->getMessage());
            }
        }

        return response()->json([
            'success' => true,
            'real_sent' => $sentCount,
            'message' => $sentCount > 0
                ? "Đã gửi thành công {$sentCount} email nhắc khởi hành 45 phút qua hệ thống Relay!"
                : "Hiện không có hành khách nào chưa nhận thông báo nhắc giờ xuất bến hôm nay.",
        ]);
    }

    /**
     * Xử lý ý định chốt ghế trực tiếp qua tin nhắn / giọng nói.
     */
    public function handleInstantSeatLockInquiry(Request $request, string $message, string $lower, $user, array $history): ?array
    {
        $hasSeatCode = (bool) preg_match('/\b[AB]\d{2}\b/i', $message);
        $isDecisiveLock = (bool) preg_match('/(chốt|lấy cho|lấy hộ|lấy giúp|chốt cho|chốt hộ|chốt giúp|chốt luôn|lấy luôn|lấy ghế này|chốt ghế này|lấy vé này|chốt vé này|lấy tôi|chốt tôi|lấy mình|chốt mình)/ui', $lower);

        if (!$hasSeatCode && !$isDecisiveLock) {
            return null;
        }

        $seats = [];
        if (preg_match_all('/\b([AB]\d{2})\b/ui', $message, $mSeats)) {
            $seats = array_values(array_unique(array_map('strtoupper', $mSeats[0])));
        }
        if (empty($seats) && !empty($history)) {
            for ($i = count($history) - 1; $i >= 0; $i--) {
                $hContent = (string) ($history[$i]['content'] ?? '');
                if (preg_match_all('/\b([AB]\d{2})\b/ui', $hContent, $mhSeats)) {
                    $seats = array_values(array_unique(array_map('strtoupper', $mhSeats[0])));
                    break;
                }
            }
        }

        $memory = $this->extractConversationMemory($history, $message, $user);
        $matchingTrips = $this->findMatchingTrips($message, $history, $memory);
        if (empty($matchingTrips) && !empty($history)) {
            for ($i = count($history) - 1; $i >= 0; $i--) {
                $hText = (string) ($history[$i]['content'] ?? '');
                $hTrips = $this->findMatchingTrips($hText, $history, $memory);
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

        if (empty($seats)) {
            $seats = !empty($matchingTrips[0]['recommended_seats']) ? $matchingTrips[0]['recommended_seats'] : ['A04'];
        }

        $extractedPhone = null;
        if (preg_match('/(0[35789]\d{8})/', $message, $mPh)) {
            $extractedPhone = $mPh[1];
        }
        $extractedName = null;
        if (preg_match('/(?:tên là|tên|mình tên|anh tên|chị tên)\s+([a-zA-ZÀ-ỹ\s]{2,30})/ui', $message, $mNm)) {
            $extractedName = trim(preg_replace('/(sđt|sdt|số|email|gmail|0\d{9})/ui', '', $mNm[1]));
        }
        $extractedEmail = null;
        if (preg_match('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', $message, $mEm)) {
            $extractedEmail = strtolower($mEm[0]);
        }

        $routeName = $trip->route?->name ?? 'Đà Nẵng ⇄ Miền Trung';
        $timeStr = Carbon::parse($trip->departure_time)->format('H:i d/m');
        $seatStr = implode(', ', $seats);

        if (!$user && empty($extractedPhone)) {
            return [
                'reply' => "Dạ em đã chọn sẵn ghế **{$seatStr}** chuyến **{$routeName}** ({$timeStr}) cho mình rồi ạ! Anh/chị vui lòng cung cấp **Họ tên, Số điện thoại và Email** để em khóa ghế an toàn và gửi mã QR thanh toán cọc 30% nhé! 😊📝",
                'booking_state' => [
                    'step' => 'AWAITING_CUSTOMER_INFO',
                    'trip_id' => $trip->id,
                    'seats' => $seats,
                    'route_name' => $routeName,
                    'time_str' => $timeStr,
                ],
                'action' => [
                    'type' => 'fill_customer_info',
                    'title' => "📝 Nhập Thông Tin Giữ Ghế {$seatStr}",
                    'seat' => $seatStr,
                    'route_name' => $routeName,
                ],
                'suggestions' => ['Xem ghế khác', 'Chính sách cọc 30%'],
                'trips' => [],
                'source' => 'instant-seat-lock-need-info'
            ];
        }

        $phoneToUse = $user?->phone ?: $extractedPhone;
        if (empty($phoneToUse)) {
            return [
                'reply' => "Tài khoản của bạn chưa cập nhật Số điện thoại. Bạn nhắn giúp em SĐT (VD: `0905xxxxxx`) để em chốt ghế **{$seatStr}** ngay nhé! 😊",
                'booking_state' => [
                    'step' => 'AWAITING_CUSTOMER_INFO',
                    'trip_id' => $trip->id,
                    'seats' => $seats,
                    'route_name' => $routeName,
                    'time_str' => $timeStr,
                ],
            ];
        }

        $driverNote = $this->extractDriverCustomerNotes($message, $history) ?? '';
        $res = $this->createSafeAiBooking($trip, $seats, [
            'name' => $user?->name ?: ($extractedName ?: 'Khách Hàng'),
            'phone' => $phoneToUse,
            'email' => $user?->email ?: ($extractedEmail ?: ''),
        ], $user, $driverNote);

        if (!$res['success']) {
            return [
                'reply' => "⚠️ " . $res['message'],
                'suggestions' => !empty($res['available_seats']) ? ["Chốt ghế {$res['available_seats'][0]}", 'Xem chuyến khác'] : ['Xem chuyến khác'],
                'trips' => $matchingTrips,
                'source' => 'seat-conflict'
            ];
        }

        $discountNote = $res['applied_voucher'] ? " (đã áp ưu đãi **{$res['applied_voucher']}** giảm " . number_format($res['discount_amount'], 0, ',', '.') . "đ)" : '';

        return [
            'reply' => "Dạ em đã giữ chỗ thành công ghế **" . implode(', ', $res['seats']) . "** trên chuyến xe **{$res['route_name']}** ({$res['departure_time']}){$discountNote}! Mã vé: **{$res['booking']->booking_code}**. Bạn quét mã VietQR bên dưới để thanh toán cọc 30% (" . number_format($res['deposit_amount'], 0, ',', '.') . "đ) trong 5 phút nhé! 💳✨",
            'qr_data' => $res['qr_data'],
            'action' => [
                'type' => 'show_qr_payment',
                'title' => '💳 Xem Chi Tiết Mã VietQR Thanh Toán',
                'url' => "/booking/{$res['booking']->booking_code}/payment",
            ],
            'booking_state' => [
                'step' => 'BOOKING_CONFIRMED',
                'booking_code' => $res['booking']->booking_code,
                'qr_data' => $res['qr_data'],
            ],
            'suggestions' => ['Xem chi tiết vé', 'Chính sách hủy vé', 'Hotline 1900 6067'],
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

        $dtParsed = self::parseVietnameseDateAndTime($message);
        $hasDetailedCondition = (bool) preg_match('/(say|chong mat|gia|lon tuoi|ba|ong|em be|tre|ngu say|cap doi|2 nguoi|3 nguoi|4 nguoi|chan dai|1m7|1m8)/i', $unaccented);

        if ($hasDetailedCondition && ($dtParsed['has_date'] || $dtParsed['has_time'])) {
            return null;
        }

        [, $destForm] = self::detectOriginAndDestination($message);
        $destText = $destForm ? " đi **{$destForm}**" : "";

        return [
            'reply' => "Dạ vâng, để em lựa chọn chuyến xe và vị trí ghế êm ái, phù hợp nhất theo thể trạng của mình{$destText}, anh/chị điền nhanh thông tin vào khung bên dưới giúp em nhé ạ! 👇",
            'action' => [
                'type' => 'booking_consultation_form',
                'initial_destination' => $destForm ?: 'Huế',
                'destination' => $destForm ?: 'Huế',
                'title' => '📋 Khung Tư Vấn & Chọn Ghế Thông Minh'
            ],
            'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quảng Trị', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%'],
            'trips' => [],
            'source' => 'consultation-form'
        ];
    }

    /**
     * Agent Đặt Vé Toàn Trình (End-to-End Conversational Agent) bảo mật & xác thực OTP thật qua Cache/Email.
     */
    public function handleConversationalBookingFlow(Request $request, string $message, string $lower, $user, array $bookingState): ?array
    {
        $step = $bookingState['step'] ?? null;

        // -------------------------------------------------------------
        // BƯỚC 3: XÁC THỰC OTP THẬT TỪ CACHE (KHÔNG CHẤP NHẬN BẤT KỲ 6 SỐ NGẪU NHIÊN NÀO)
        // -------------------------------------------------------------
        $has6Digits = preg_match('/\b\d{6}\b/', str_replace([' ', '-', '.'], '', $message), $mOtp);
        if ($step === 'AWAITING_OTP' && $has6Digits && !empty($bookingState['customer_phone'])) {
            $inputOtp = $mOtp[0];
            $phone = $bookingState['customer_phone'];
            $cleanPhone = preg_replace('/\D/', '', $phone);
            $cacheKey = "ai_booking_otp_{$cleanPhone}";
            $expectedOtp = \Illuminate\Support\Facades\Cache::get($cacheKey);

            if (!$expectedOtp || !hash_equals((string) $expectedOtp, (string) $inputOtp)) {
                return [
                    'reply' => "❌ Mã OTP không chính xác hoặc đã hết hạn (5 phút). Anh/chị vui lòng kiểm tra lại mã OTP đã gửi về email **{$bookingState['customer_email']}** hoặc nhắn **`gửi lại mã`** nhé!",
                    'booking_state' => $bookingState,
                    'suggestions' => ['Gửi lại mã OTP', 'Thay đổi SĐT / Email', 'Thôi không đặt nữa'],
                ];
            }

            \Illuminate\Support\Facades\Cache::forget($cacheKey);

            $name = $bookingState['customer_name'] ?? 'Khách Hàng';
            $email = $bookingState['customer_email'] ?? '';
            $seats = !empty($bookingState['seats']) ? $bookingState['seats'] : ['A04'];
            $tripId = $bookingState['trip_id'] ?? null;
            $trip = $tripId ? Trip::with('route.stops')->find($tripId) : null;

            if (!$trip) {
                return [
                    'reply' => "Dạ chuyến xe trước đó không còn mở bán. Bạn cho em biết tuyến và ngày đi mới để em giữ chỗ lại giúp mình nhé! 😊",
                    'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quảng Trị', 'Đà Nẵng đi Quy Nhơn'],
                ];
            }

            $driverNote = $bookingState['driver_note'] ?? ($this->extractDriverCustomerNotes($message, (array) $request->input('history', [])) ?? '');
            $res = $this->createSafeAiBooking($trip, $seats, [
                'name' => $name,
                'phone' => $phone,
                'email' => $email,
            ], $user, $driverNote);

            if (!$res['success']) {
                return [
                    'reply' => "⚠️ " . $res['message'],
                    'suggestions' => !empty($res['available_seats']) ? ["Chọn ghế {$res['available_seats'][0]}", 'Xem chuyến khác'] : ['Xem chuyến khác'],
                ];
            }

            return [
                'reply' => "✅ Xác thực OTP thành công! Em đã giữ ghế **" . implode(', ', $res['seats']) . "** chuyến **{$res['route_name']}** ({$res['departure_time']}) cho anh/chị **{$name}** trong 5 phút. Anh/chị quét mã VietQR bên dưới để thanh toán cọc 30% (" . number_format($res['deposit_amount'], 0, ',', '.') . "đ) nhé! 💳✨",
                'booking_state' => [
                    'step' => 'BOOKING_CONFIRMED',
                    'booking_code' => $res['booking']->booking_code,
                    'qr_data' => $res['qr_data'],
                ],
                'qr_data' => $res['qr_data'],
                'action' => [
                    'type' => 'show_qr_payment',
                    'title' => '💳 Xem Chi Tiết Mã VietQR Thanh Toán',
                    'url' => "/booking/{$res['booking']->booking_code}/payment",
                ],
                'suggestions' => ['Xem chi tiết vé', 'Chính sách hủy vé', 'Hotline 1900 6067'],
                'trips' => [],
                'user_bookings' => [],
                'source' => 'conversational-booking-agent'
            ];
        }

        // Gửi lại OTP nếu đang ở bước AWAITING_OTP
        if ($step === 'AWAITING_OTP' && preg_match('/(gửi lại|gui lai|resend)/ui', $lower) && !empty($bookingState['customer_phone'])) {
            $phone = $bookingState['customer_phone'];
            $email = $bookingState['customer_email'] ?? '';
            $cleanPhone = preg_replace('/\D/', '', $phone);
            $otp = (string) random_int(100000, 999999);
            \Illuminate\Support\Facades\Cache::put("ai_booking_otp_{$cleanPhone}", $otp, now()->addMinutes(5));

            if (!empty($email) && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                try {
                    \App\Services\EmailService::sendRawHtml(
                        $email,
                        "[Nhà xe Kiến Trúc] Mã OTP xác nhận giữ chỗ: {$otp}",
                        "<p>Xin chào <strong>{$bookingState['customer_name']}</strong>,</p><p>Mã OTP xác nhận giữ chỗ của quý khách là: <strong style='font-size:20px;color:#b91c1c;'>{$otp}</strong> (hiệu lực 5 phút).</p>"
                    );
                } catch (\Throwable $e) {
                }
            }

            return [
                'reply' => "Em đã gửi lại mã OTP mới qua Email **{$email}** (hiệu lực 5 phút). Anh/chị kiểm tra hộp thư rồi nhập mã 6 số vào đây giúp em nhé! 📩",
                'booking_state' => $bookingState,
                'suggestions' => ['Thay đổi SĐT / Email', 'Thôi không đặt nữa'],
            ];
        }

        // -------------------------------------------------------------
        // BƯỚC 2: KHÁCH CUNG CẤP HỌ TÊN, SỐ ĐIỆN THOẠI VÀ EMAIL
        // -------------------------------------------------------------
        $hasPhone = preg_match('/(0[35789]\d{8})/', $message, $mPhone);
        if ($step === 'AWAITING_CUSTOMER_INFO' && ($hasPhone || !empty($bookingState['customer_phone']))) {
            if (!$hasPhone && empty($bookingState['customer_phone'])) {
                return [
                    'reply' => "Anh/chị vui lòng nhập kèm **Số điện thoại 10 số** (VD: `0905xxxxxx`) và Email để em gửi mã OTP xác thực giữ chỗ nhé! 📱",
                    'booking_state' => $bookingState,
                ];
            }

            $phone = $hasPhone ? $mPhone[1] : $bookingState['customer_phone'];
            $email = '';
            if (preg_match('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', $message, $mEmail)) {
                $email = strtolower(trim($mEmail[0]));
            } else {
                $email = $bookingState['customer_email'] ?? '';
            }

            $name = '';
            if (preg_match('/(?:mình tên là|mình tên|tôi tên là|tôi tên|tên tôi là|tên em là|tên là|tên|anh|chị)\s+([a-zA-ZÀ-ỹ\s]{2,30})/ui', $message, $mName)) {
                $rawName = trim(preg_replace('/(số điện thoại|sđt|số|sdt|email|gmail|0\d{9})/ui', '', $mName[1]));
                $name = trim(trim($rawName, ':,.-'));
            }
            if (empty($name)) {
                $clean = preg_replace('/(0[35789]\d{8})|[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}|(mình tên|tôi tên|số điện thoại|sđt|số|sdt|email|gmail|tên)/ui', '', $message);
                $clean = trim(trim($clean, ':,.-'));
                if (mb_strlen($clean) >= 2 && mb_strlen($clean) <= 40) {
                    $name = $clean;
                }
            }
            if (empty($name)) {
                $name = $bookingState['customer_name'] ?? 'Quý Khách';
            }

            if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return [
                    'reply' => "Dạ em đã nhận SĐT **{$phone}** của anh/chị **{$name}**. Anh/chị cho em xin thêm **Email (Gmail)** để hệ thống gửi mã xác thực OTP và vé điện tử cho mình nhé! 📧",
                    'booking_state' => array_merge($bookingState, [
                        'step' => 'AWAITING_CUSTOMER_INFO',
                        'customer_name' => $name,
                        'customer_phone' => $phone,
                    ]),
                    'suggestions' => ['Thôi không đặt nữa'],
                ];
            }

            $otp = (string) random_int(100000, 999999);
            $cleanPhone = preg_replace('/\D/', '', $phone);
            \Illuminate\Support\Facades\Cache::put("ai_booking_otp_{$cleanPhone}", $otp, now()->addMinutes(5));

            $emailSent = false;
            try {
                $emailSent = \App\Services\EmailService::sendRawHtml(
                    $email,
                    "[Nhà xe Kiến Trúc] Mã OTP xác nhận giữ chỗ: {$otp}",
                    "<p>Xin chào <strong>{$name}</strong>,</p><p>Mã OTP xác nhận giữ chỗ cho SĐT <strong>{$phone}</strong> là: <strong style='font-size:20px;color:#b91c1c;'>{$otp}</strong> (hiệu lực 5 phút).</p>"
                );
            } catch (\Throwable $e) {
                Log::warning("[AI_OTP_EMAIL_ERR] " . $e->getMessage());
            }

            $tripId = $bookingState['trip_id'] ?? null;
            $seats = !empty($bookingState['seats']) ? $bookingState['seats'] : ['A04'];
            $otpChannelMsg = $emailSent
                ? "Em vừa gửi mã xác nhận OTP 6 số tới email **{$email}** (hiệu lực 5 phút)."
                : "Hệ thống đang xử lý gửi mã OTP tới **{$email}** (nếu chưa thấy trong hộp thư chính, vui lòng kiểm tra mục Thư rác/Spam hoặc bấm gửi lại).";

            return [
                'reply' => "{$otpChannelMsg} Anh/chị nhập mã 6 chữ số đó vào đây để hoàn tất xác thực và khóa ghế nhé! 📩🔑",
                'booking_state' => [
                    'step' => 'AWAITING_OTP',
                    'trip_id' => $tripId,
                    'seats' => $seats,
                    'customer_name' => $name,
                    'customer_phone' => $phone,
                    'customer_email' => $email,
                    'route_name' => $bookingState['route_name'] ?? 'Đà Nẵng ⇄ Miền Trung',
                ],
                'action' => [
                    'type' => 'input_otp',
                    'title' => "🔑 Nhập Mã OTP đã gửi về {$email}",
                    'customer_phone' => $phone,
                    'customer_email' => $email,
                ],
                'suggestions' => ["Gửi lại mã OTP", "Thay đổi SĐT / Email"],
                'trips' => [],
                'user_bookings' => [],
                'source' => 'conversational-booking-agent'
            ];
        }

        // -------------------------------------------------------------
        // BƯỚC 1: KHÁCH YÊU CẦU ĐẶT GHẾ / ĐẶT CHUYẾN CỤ THỂ (HỖ TRỢ ĐOÀN 1-6 NGƯỜI)
        // -------------------------------------------------------------
        $isAvailabilityInquiry = preg_match('/(còn vé|còn chuyến|có vé|có chuyến|còn ghế|còn chỗ|hôm nay còn|hôm nay có|hết vé|có xe không|chuyến nào còn)/ui', $lower);
        if ($isAvailabilityInquiry) {
            return null;
        }

        $isExplicitBookingAction = preg_match('/(đặt giúp|đặt vé|giữ ghế|đặt ghế|chọn ghế|giữ chỗ|lấy cho mình ghế|lấy vé|đặt chuyến|mua vé)/ui', $lower);
        if ($isExplicitBookingAction) {
            [$origin, $destination] = self::detectOriginAndDestination($message);

            if (!$destination) {
                return [
                    'reply' => "Dạ em sẵn sàng hỗ trợ bạn đặt vé xe! Bạn cho em xin một vài thông tin để em kiểm tra và hỗ trợ nhé:\n\n" .
                        "• **Điểm đến** bạn muốn đi (Huế, Quảng Trị, Quảng Bình, Quy Nhơn, Buôn Ma Thuột)\n" .
                        "• **Ngày đi & Khung giờ dự kiến**\n" .
                        "• **Số lượng vé** bạn muốn đặt\n\n" .
                        "Bạn cần vé đi đâu cứ nhắn với em nhé! 😊",
                    'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quảng Trị', 'Đà Nẵng đi Quy Nhơn', 'Đà Nẵng đi Buôn Ma Thuột'],
                    'trips' => [],
                    'source' => 'conversational-booking-ask-destination'
                ];
            }

            $dtParsed = self::parseVietnameseDateAndTime($message);
            $targetDateStr = $dtParsed['date'];

            $tripQuery = Trip::with(['route.stops', 'bus', 'bookings.bookingSeats'])
                ->whereHas('route', function ($q) use ($origin, $destination) {
                    $q->where('destination', 'like', "%{$destination}%");
                    if ($origin) {
                        $q->where('origin', 'like', "%{$origin}%");
                    }
                })
                ->whereDate('departure_time', $targetDateStr)
                ->whereIn('status', ['OPEN_FOR_SALE', 'SCHEDULED', 'READY', 'BOARDING']);

            if ($targetDateStr === Carbon::today('Asia/Ho_Chi_Minh')->format('Y-m-d')) {
                $tripQuery->where('departure_time', '>', Carbon::now('Asia/Ho_Chi_Minh'));
            }
            if ($dtParsed['time_period'] === 'morning') {
                $tripQuery->whereTime('departure_time', '>=', '05:00:00')->whereTime('departure_time', '<=', '11:59:59');
            } elseif ($dtParsed['time_period'] === 'afternoon') {
                $tripQuery->whereTime('departure_time', '>=', '12:00:00')->whereTime('departure_time', '<=', '17:59:59');
            } elseif ($dtParsed['time_period'] === 'evening') {
                $tripQuery->whereTime('departure_time', '>=', '18:00:00')->whereTime('departure_time', '<=', '23:59:59');
            }

            $trip = $tripQuery->orderBy('departure_time', 'asc')->first();

            if (!$trip && !$dtParsed['has_date']) {
                $tomorrow = Carbon::tomorrow('Asia/Ho_Chi_Minh');
                $tripTomorrow = Trip::with(['route.stops', 'bus'])
                    ->whereHas('route', function ($q) use ($origin, $destination) {
                        $q->where('destination', 'like', "%{$destination}%");
                        if ($origin) {
                            $q->where('origin', 'like', "%{$origin}%");
                        }
                    })
                    ->whereDate('departure_time', $tomorrow->format('Y-m-d'))
                    ->whereIn('status', ['OPEN_FOR_SALE', 'SCHEDULED', 'READY', 'BOARDING'])
                    ->orderBy('departure_time', 'asc')
                    ->first();

                if ($tripTomorrow) {
                    $timeStr = Carbon::parse($tripTomorrow->departure_time)->format('H:i');
                    return [
                        'reply' => "Dạ hôm nay các chuyến đi **{$destination}** bên em đã xuất bến hết rồi ạ. Hiện tại còn chuyến vào ngày mai (" . $tomorrow->format('d/m') . ") lúc **{$timeStr}**. Anh/chị có muốn em giữ chỗ chuyến ngày mai không ạ? 😊",
                        'suggestions' => ["Đặt vé chuyến {$timeStr} ngày mai đi {$destination}", "Chính sách cọc 30%"],
                        'trips' => [],
                        'source' => 'conversational-booking-agent'
                    ];
                }
            }

            if (!$trip) {
                return [
                    'reply' => "Dạ hiện tại tuyến **{$origin} ➔ {$destination}** vào ngày {$targetDateStr} tạm thời chưa có chuyến mở bán ạ. Bạn có muốn tham khảo các tuyến hoặc ngày khác không ạ? 😊",
                    'suggestions' => ["Đà Nẵng đi Huế", "Đà Nẵng đi Quảng Trị", "Đà Nẵng đi Quy Nhơn"],
                    'trips' => [],
                    'source' => 'conversational-booking-agent'
                ];
            }

            $seats = [];
            if (preg_match_all('/\b([AB]\d{2})\b/ui', $message, $mSeats)) {
                $seats = array_values(array_unique(array_map('strtoupper', $mSeats[0])));
            }
            if (empty($seats)) {
                $intentRule = $this->parseIntentRuleBased($message);
                $numPax = max(1, (int) ($intentRule['passenger_count'] ?? 1));
                $enrichedSeats = $this->getAvailableSeats($trip);
                $availF1 = array_keys(array_filter($enrichedSeats, fn($s) => $s['is_available'] && $s['floor'] === 1));
                $availF2 = array_keys(array_filter($enrichedSeats, fn($s) => $s['is_available'] && $s['floor'] === 2));
                $seats = $this->pickOptimalSeats($availF1, $availF2, $numPax, $intentRule['has_motion_sickness'], $intentRule['has_baby'], false);
            }
            $seatStr = implode(', ', $seats);

            $routeName = $trip->route?->name ?? "{$origin} ➔ {$destination}";
            $timeStr = Carbon::parse($trip->departure_time)->format('H:i d/m');

            $hasNoAccount = !$user || preg_match('/(chưa có tài khoản|chưa đăng ký|chưa đăng nhập|khách mới)/ui', $lower);
            if ($hasNoAccount) {
                return [
                    'reply' => "Dạ được ạ! Để giữ ghế **{$seatStr}** chuyến **{$routeName}** ({$timeStr}), anh/chị cho em xin **Họ tên, Số điện thoại và Email** để em gửi mã OTP xác nhận giữ chỗ nhé. 😊📝",
                    'booking_state' => [
                        'step' => 'AWAITING_CUSTOMER_INFO',
                        'trip_id' => $trip->id,
                        'seats' => $seats,
                        'route_name' => $routeName,
                        'time_str' => $timeStr,
                    ],
                    'action' => [
                        'type' => 'fill_customer_info',
                        'title' => "📝 Nhập Họ Tên, SĐT & Email Giữ Ghế {$seatStr}",
                        'seat' => $seatStr,
                        'route_name' => $routeName,
                    ],
                    'suggestions' => ["Xem ghế khác", "Chính sách cọc 30%"],
                    'trips' => [],
                    'source' => 'conversational-booking-agent'
                ];
            }

            if (empty($user->phone)) {
                return [
                    'reply' => "Tài khoản **{$user->name}** chưa cập nhật Số điện thoại. Anh/chị nhắn giúp em SĐT (VD: `0905xxxxxx`) để em chốt ghế **{$seatStr}** ngay nhé! 😊",
                    'booking_state' => [
                        'step' => 'AWAITING_CUSTOMER_INFO',
                        'trip_id' => $trip->id,
                        'seats' => $seats,
                        'route_name' => $routeName,
                        'time_str' => $timeStr,
                        'customer_name' => $user->name,
                        'customer_email' => $user->email,
                    ],
                ];
            }

            $driverNote = $bookingState['driver_note'] ?? ($this->extractDriverCustomerNotes($message, (array) $request->input('history', [])) ?? '');
            $res = $this->createSafeAiBooking($trip, $seats, [
                'name' => $user->name,
                'phone' => $user->phone,
                'email' => $user->email,
            ], $user, $driverNote);

            if (!$res['success']) {
                return [
                    'reply' => "⚠️ " . $res['message'],
                    'suggestions' => !empty($res['available_seats']) ? ["Đặt ghế {$res['available_seats'][0]}", 'Xem chuyến khác'] : ['Xem chuyến khác'],
                ];
            }

            $discountNote = $res['applied_voucher'] ? " (đã áp ưu đãi **{$res['applied_voucher']}** giảm " . number_format($res['discount_amount'], 0, ',', '.') . "đ)" : '';

            return [
                'reply' => "Dạ em đã nhận diện tài khoản **{$user->name}** và khóa thành công ghế **" . implode(', ', $res['seats']) . "** chuyến **{$res['route_name']}** ({$res['departure_time']}){$discountNote} trong 5 phút. Anh/chị quét mã VietQR bên dưới để thanh toán cọc 30% (" . number_format($res['deposit_amount'], 0, ',', '.') . "đ) nhé! 💳✨",
                'booking_state' => [
                    'step' => 'BOOKING_CONFIRMED',
                    'booking_code' => $res['booking']->booking_code,
                    'qr_data' => $res['qr_data'],
                ],
                'qr_data' => $res['qr_data'],
                'action' => [
                    'type' => 'show_qr_payment',
                    'title' => '💳 Xem Chi Tiết Mã VietQR Thanh Toán',
                    'url' => "/booking/{$res['booking']->booking_code}/payment",
                ],
                'suggestions' => ['Xem chi tiết vé', 'Chính sách hủy vé', 'Hotline 1900 6067'],
                'trips' => [],
                'user_bookings' => [],
                'source' => 'conversational-booking-agent'
            ];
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
                'reply' => "Dạ em mở ngay cửa sổ **" . ($isGoogle ? "Đăng Nhập Google" : "Đăng Nhập & Tạo Tài Khoản") . "** cho{$nameStr} ngay đây nhé! 😊🏛️\n\n" .
                    "• 🌐 **Đăng nhập 1 chạm Google:** Nhanh chóng & bảo mật.\n" .
                    "• 🎓 **Ưu đãi sinh viên:** Vé 0đ chuyến đầu (`SINHVIEN0DONG`) và giảm 30% (`SINHVIEN30`) với email `.edu.vn`.\n" .
                    "• 🎫 **Quản lý vé:** Theo dõi QR lên xe và tích điểm thưởng.",
                'suggestions' => ['Tôi muốn đặt vé', 'Đà Nẵng đi Huế', 'Chính sách cọc 30%', 'Ưu đãi sinh viên SINHVIEN30'],
                'action' => [
                    'type' => $isGoogle ? 'open_google' : 'open_login',
                    'title' => $isGoogle ? '🌐 Mở Đăng Nhập Google Ngay ➔' : '🔑 Mở Đăng Nhập & Tạo Tài Khoản ➔'
                ]
            ];
        }

        // ==================== 1.5. ĐẶT VÉ KÈM THỂ TRẠNG: TƯ VẤN SÚC TÍCH, DỄ ĐỌC TRÊN MOBILE ====================
        $isSayXeQ = (bool) preg_match('/\b(say xe|say tàu|chóng mặt|buồn nôn|nôn nao|tiền đình|chống say|ít rung|nôn mửa)\b/u', $lower);
        $isRiengTuQ = (bool) preg_match('/(riêng tư|rèm|kín|không gian riêng|phòng riêng|kín đáo|rèm che|khép kín|tầng 2)/u', $lower);
        $isNgamCanhQ = (bool) preg_match('/(ngắm cảnh|ngắm đường|ngắm biển|view đẹp|cửa sổ|phong cảnh|panorama)/u', $lower);
        $isElderlyQ = (bool) preg_match('/(người già|lớn tuổi|cao tuổi|ông bà|ba mẹ|mẹ già|đau lưng|thoát vị|chân yếu)/u', $lower);
        $isBabyQ = (bool) preg_match('/(em bé|trẻ em|trẻ nhỏ|con nhỏ|sơ sinh|bế con|pha sữa)/u', $lower);
        $isTallQ = (bool) preg_match('/(chân dài|1m7|1m8|1m85|1m9|cao lớn|đụng đầu)/u', $lower);
        $isQuietQ = (bool) preg_match('/(khó ngủ|mất ngủ|yên tĩnh|sợ ồn|ánh sáng|ngủ say)/u', $lower);
        $isLuggageQ = (bool) preg_match('/(nhiều đồ|vali|hành lý|cồng kềnh|laptop)/u', $lower);
        $isPregnantQ = (bool) preg_match('/(mang thai|có thai|có bầu|bà bầu|thai phụ|mới mổ)/u', $lower);
        $isBusinessQ = (bool) preg_match('/(công tác|làm việc|sạc laptop|deadline)/u', $lower);

        $hasPassengerCountQ = (bool) preg_match('/(2 người|hai người|2 vé|hai vé|cặp đôi|vợ chồng|3 người|ba người|4 người|bốn người|5 người|6 người)/u', $lower);

        if (($isSayXeQ || $isRiengTuQ || $isNgamCanhQ || $isElderlyQ || $isBabyQ || $isTallQ || $isQuietQ || $isLuggageQ || $isPregnantQ || $isBusinessQ || $hasPassengerCountQ) && !empty($matchingTrips)) {
            $firstTrip = $matchingTrips[0];
            $destName = $firstTrip['destination'] ?? 'Quảng Trị';
            $recSeats = $firstTrip['recommended_seats'] ?? ['A04'];
            $seatsStr = implode(', ', $recSeats);

            $notes = [];
            if ($isSayXeQ && $isRiengTuQ) {
                $notes[] = "• ⚖️ **Say xe vs Riêng tư:** Em ưu tiên chọn **Tầng 1 ({$seatsStr})** giảm 98% rung lắc chống say xe (Tầng 2 có rèm kín nhưng dễ say hơn). Nếu vẫn muốn Tầng 2 rèm kín, bạn nhắn **'chọn tầng 2'** để em đổi ngay nhé!";
            } elseif ($isSayXeQ && $isNgamCanhQ) {
                $notes[] = "• 👁️ **Say xe & Ngắm cảnh:** Em chọn giường **Tầng 1 sát cửa sổ ({$seatsStr})** vừa ngắm cảnh thoáng, vừa giảm ~85% xóc say xe.";
            } elseif ($isSayXeQ) {
                $notes[] = "• 🤢 **Chống say xe:** Chọn giường **Tầng 1 dãy giữa ({$seatsStr})** tại tâm trọng lực, giảm 98% rung lắc đèo dốc.";
            } elseif ($isRiengTuQ) {
                $notes[] = "• 😴 **Không gian riêng tư:** Chọn giường **Tầng 2 ({$seatsStr})** có rèm kéo kín 100% tách biệt hoàn toàn.";
            }
            if ($isElderlyQ) {
                $notes[] = "• 👴 **Người cao tuổi:** Bố trí Tầng 1 bước thấp sát cửa, không phải leo thang.";
            }
            if ($isBabyQ) {
                $notes[] = "• 👶 **Em bé đi cùng:** Tầng 1 an toàn tuyệt đối chống rơi ngã, gió điều hòa dịu, tiện pha sữa chăm bé.";
            }
            if ($isPregnantQ) {
                $notes[] = "• 🤰 **Thai phụ:** Tầng 1 trọng tâm xe êm ái nhất, gần cửa tiện dừng nghỉ.";
            }
            if ($isTallQ) {
                $notes[] = "• 🦵 **Người cao >1m75:** Khoang dài thoáng chân 185–190cm.";
            }
            if ($isQuietQ || $isBusinessQ) {
                $notes[] = "• 🌙 **Yên tĩnh / Công tác:** Đèn đọc sách dịu mắt, sạc nhanh Type-C 20W, Wifi 5G suốt tuyến.";
            }
            if ($isLuggageQ) {
                $notes[] = "• 🧳 **Hành lý:** Tầng 1 có hộc đồ dưới chân, không cần xách nặng leo thang.";
            }
            if ($hasPassengerCountQ) {
                $notes[] = "• 👥 **Xếp chỗ theo đoàn:** Đã gom cụm giường **[{$seatsStr}]** liền kề cạnh nhau trên sơ đồ.";
            }

            $adviceBody = implode("\n", array_slice($notes, 0, 4));
            $reply = "Dạ em đã chọn sẵn vị trí tối ưu **[{$seatsStr}]** trên chuyến **{$firstTrip['route_name']}** ({$firstTrip['time_str']} ngày {$firstTrip['date_str']}):\n\n"
                . $adviceBody . "\n\n"
                . "👉 Bạn bấm trực tiếp vào ghế **[{$seatsStr}]** hoặc nút **'⚡ Tự Động Chọn Ghế Này Ngay'** bên dưới để giữ chỗ cọc 30% nhé! 😊";

            return [
                'reply' => $reply,
                'suggestions' => [
                    "Chốt ghế {$seatsStr} cho tôi",
                    "Chính sách cọc 30%",
                    "Đổi chuyến giờ khác",
                    "Hotline 1900 6067"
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
                'suggestions' => ['Đăng nhập tài khoản khách', 'Đà Nẵng đi Huế', 'Chính sách cọc 30%', 'Ưu đãi SV SINHVIEN30']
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
                'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Quản lý vé của tôi', 'Hotline 1900 6067']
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
                'reply' => "Dạ em là **Trợ lý Trực Tuyến Thông Minh của Nhà xe Kiến Trúc Đà Nẵng**! 🚌\n\nEm được thiết kế để hỗ trợ bạn hoàn toàn tự động 24/7:\n• Tra cứu lịch trình, giờ chạy và giá vé mọi tuyến đường.\n• Hướng dẫn đặt vé giữ chỗ 100% chỉ với **cọc 30%** linh hoạt.\n• Áp dụng mã ưu đãi Sinh viên giảm 30% (`SINHVIEN30`).\n• Hỗ trợ quy trình hủy vé hoàn tiền tự động và quản lý hóa đơn vé điện tử PDF.\n\nNhà xe Kiến Trúc luôn đặt tiêu chí: **Đúng Giờ - Văn Minh - Đẳng Cấp Limousine** lên hàng đầu!",
                'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%', 'Ưu đãi SV SINHVIEN30']
            ];
        }

        // ==================== 9. BẢNG GIÁ VÉ & DANH SÁCH CÁC TUYẾN XE ====================
        if (preg_match('/(bảng giá|giá vé|vé bao nhiêu|tiền vé|vé rẻ nhất|giá các tuyến|vé đắt nhất|so sánh giá|các tuyến|danh sách tuyến|nhà xe có những tuyến|có những tuyến nào|nhà xe đi đâu|có xe đi đâu|lộ trình|tất cả tuyến|tuyến đường)/u', $lower)) {
            return [
                'reply' => "🚌 **DANH SÁCH CÁC TUYẾN XE & BẢNG GIÁ NIÊM YẾT NHÀ XE KIẾN TRÚC:**\n\n" .
                    "Toàn bộ giá vé đã bao gồm bảo hiểm hành khách, nước uống, khăn lạnh và tiện ích Limousine cao cấp:\n\n" .
                    "1. 🛣️ **Đà Nẵng ⇄ Thừa Thiên Huế:** **150.000đ/vé** (Cọc 30% chỉ: **45.000đ** | SV mã `SINHVIEN30`: **105.000đ**)\n" .
                    "2. 🛣️ **Đà Nẵng ⇄ Quảng Trị (Đông Hà):** **200.000đ/vé** (Cọc 30% chỉ: **60.000đ** | SV mã `SINHVIEN30`: **140.000đ**)\n" .
                    "3. 🛣️ **Đà Nẵng ⇄ Quảng Bình (Đồng Hới):** **280.000đ/vé** (Cọc 30% chỉ: **84.000đ** | SV mã `SINHVIEN30`: **196.000đ**)\n" .
                    "4. 🛣️ **Đà Nẵng ⇄ Quy Nhơn (Bình Định):** **360.000đ/vé** (Cọc 30% chỉ: **108.000đ** | SV mã `SINHVIEN30`: **252.000đ**)\n" .
                    "5. 🛣️ **Đà Nẵng ⇄ Buôn Ma Thuột (Đắk Lắk):** **420.000đ/vé** (Cọc 30% chỉ: **126.000đ** | SV mã `SINHVIEN30`: **294.000đ**)\n\n" .
                    "💡 **Điểm đặc biệt:** Quý khách chỉ cần **cọc trước 30%**, số tiền 70% còn lại gửi bác tài khi lên xe rất tiện lợi!",
                'suggestions' => ['Đặt vé đi Huế', 'Đặt vé đi Quy Nhơn', 'Chính sách cọc 30%', 'Ưu đãi SV SINHVIEN30']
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
                    "2. 🪪 **Bắt buộc đối soát thực tế khi lên xe:** Dù bạn có đăng nhập được tài khoản hay áp mã `SINHVIEN30` / `SINHVIEN`, khi lên xe Bác tài và Phụ xe **bắt buộc kiểm tra Thẻ sinh viên chính chủ còn hạn** (hoặc ứng dụng VNeID xác thực thông tin học sinh - sinh viên).\n" .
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
                    "Quý khách vui lòng liên hệ trước qua hotline **1900 6067** khi đặt vé để nhà xe bố trí vị trí khoang hầm thông thoáng nhất cho bé cưng nhé!",
                'suggestions' => ['Hotline 1900 6067', 'Quy định hành lý 20kg', 'Đà Nẵng đi Huế', 'Chính sách cọc 30%']
            ];
        }

        // ==================== 11.3. QUÊN ĐỒ, THẤT LẠC HÀNH LÝ TRÊN XE ====================
        if (preg_match('/(quên đồ|để quên|rơi đồ|mất đồ|thất lạc|bỏ quên|quên điện thoại|quên ví|quên balo|quên hành lý|rơi ví|rơi điện thoại)/u', $lower)) {
            return [
                'reply' => "Dạ nếu bạn vừa để quên đồ đạc hoặc hành lý trên xe, bạn hãy **bình tĩnh và gọi ngay hotline khẩn cấp: 1900 6067** (hoặc số điện thoại của Bác tài ghi trên vé/tin nhắn) nhé! 📞\n\n" .
                    "Bạn vui lòng cung cấp nhanh các thông tin sau:\n" .
                    "1. 🎫 **Mã vé (#KT-...)** hoặc Số điện thoại đặt vé.\n" .
                    "2. 🚌 **Tuyến xe và giờ khởi hành** bạn vừa đi.\n" .
                    "3. 💺 **Số giường và vị trí** bạn nghi ngờ để quên đồ.\n" .
                    "4. 📦 **Đặc điểm nhận dạng món đồ** (màu sắc, loại đồ, túi xách...).\n\n" .
                    "Bác tài và Phụ xe sẽ kiểm tra ngay lập tức tại vị trí giường nằm và bảo quản cẩn thận để gửi lại bạn tại Văn phòng bến xe gần nhất ạ!",
                'suggestions' => ['Hotline 1900 6067', 'Xem vé của tôi', 'Văn phòng nhà xe', 'Chính sách cọc 30%']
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
                'suggestions' => ['Hotline 1900 6067', 'Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%']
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
                    "Nếu sau 48h bạn chưa nhận được tiền hoàn, bạn có thể gọi hotline **1900 6067** để kế toán hỗ trợ kiểm tra lệnh chuyển tiền ngay lập tức nhé!",
                'suggestions' => ['Vào Quản Lý Vé', 'Hotline 1900 6067', 'Chính sách cọc 30%', 'Đà Nẵng đi Huế']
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

        // ==================== 12.1. ƯU ĐÃI SINH VIÊN (KHI KHÁCH HỎI CỤ THỂ VỀ SINH VIÊN / SINHVIEN30) ====================
        if (preg_match('/(sinh viên|học sinh|sinh vien|hoc sinh|pro30|sinhvien|giảm 30%|giam 30%)/ui', $lower)) {
            return [
                'reply' => "🎓 **Ưu đãi Học sinh - Sinh viên giảm 30% (`SINHVIEN30`):**\n\n" .
                    "Nhà xe Kiến Trúc giảm trực tiếp 30% cho sinh viên/học sinh trên mọi tuyến xe (Huế chỉ 105k, Quảng Trị chỉ 140k, Quy Nhơn chỉ 252k). Bạn nhập mã `SINHVIEN30` (hoặc `SINHVIEN0DONG` vé 0đ lần đầu nếu đủ điều kiện) khi xác nhận đặt vé và xuất trình thẻ SV / email `.edu.vn` khi lên xe nhé!",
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
                        "• 🎁 **Mã `CHAOBAOMOI`**: Giảm giá dành cho thành viên mới khi đặt vé.\n" .
                        "• 💎 **Tích điểm hoàn tiền 5%**: Mỗi chuyến đi đều được tự động cộng 5% điểm thưởng đổi vé miễn phí.\n" .
                        "• 🎓 *(Nếu bạn có thẻ Học sinh/Sinh viên, bạn có thể áp dụng mã **`SINHVIEN30`** để được giảm 30% hoặc **`SINHVIEN0DONG`** vé 0đ lần đầu nhé!).*\n\n" .
                        "Bạn đang muốn đặt chuyến xe đi đâu để em hỗ trợ áp mã giảm giá ngay ạ? 😊",
                    'suggestions' => ['Tôi muốn đặt xe', 'Đà Nẵng đi Huế', 'Đà Nẵng đi Quảng Trị', 'Xem điểm tích lũy']
                ];
            }

            return [
                'reply' => "Dạ hôm nay Nhà xe Kiến Trúc đang có các mã ưu đãi hấp dẫn dành cho bạn ạ:\n\n" .
                    "• 🎁 **Mã `CHAOBAOMOI`**: Ưu đãi dành cho thành viên mới khi đặt vé.\n" .
                    "• 💳 **Tích điểm hoàn tiền 5%**: Đăng ký/Đăng nhập thành viên để được tích lũy 5% mỗi chuyến đi đổi vé miễn phí.\n" .
                    "• 🎓 *(Nếu bạn là Học sinh - Sinh viên, bạn có thể dùng thêm mã **`SINHVIEN30`** để được giảm ngay 30% nhé!).*\n\n" .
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
                'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Hotline 1900 6067', 'Chính sách cọc 30%']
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
                'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%', 'Ưu đãi SV SINHVIEN30']
            ];
        }

        // ==================== 18. TỔNG ĐÀI, HOTLINE & QUÊN ĐỒ ====================
        if (preg_match('/(hotline|tổng đài|số điện thoại|sdt|liên hệ|gặp nhân viên|tư vấn viên|quên đồ|thất lạc|khiếu nại)/u', $lower)) {
            return [
                'reply' => "📞 **THÔNG TIN LIÊN HỆ & TỔNG ĐÀI HỖ TRỢ 24/7:**\n\n" .
                    "• **Tổng đài đặt vé & hỗ trợ hành khách:** **1900 6067**\n" .
                    "• **Hỗ trợ tìm hành lý / Quên đồ trên xe:** Quý khách gọi ngay hotline **1900 6067**, đọc mã vé hoặc biển số xe để nhân viên liên hệ tài xế kiểm tra khoang xe ngay lập tức.\n" .
                    "• **Văn phòng chính:** 566 Núi Thành, P. Hòa Cường Nam, Q. Hải Châu, TP. Đà Nẵng\n" .
                    "• **Email hỗ trợ:** support@nhaxekientruc.vn\n\n" .
                    "Đội ngũ nhân viên và các bác tài luôn sẵn sàng phục vụ quý khách chu đáo nhất!",
                'suggestions' => ['Đà Nẵng đi Huế', 'Chính sách cọc 30%', 'Ưu đãi SV SINHVIEN30', 'Hướng dẫn đặt vé']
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
                'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%', 'Hotline 1900 6067']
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
                    "• Sinh viên được giảm **30%** khi áp mã `SINHVIEN30`.\n\n" .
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

        // Hỗ trợ các điểm dừng dọc QL1A thuộc phạm vi tuyến Quy Nhơn / Buôn Ma Thuột (Quảng Ngãi)
        if (str_contains($lower, 'quảng ngãi') || str_contains($lower, 'quang ngai')) {
            return [
                'reply' => "Dạ tuyến **Đà Nẵng ⇄ Quy Nhơn** và **Đà Nẵng ⇄ Buôn Ma Thuột** chạy dọc trục Quốc lộ 1A có đi qua địa phận **Quảng Ngãi** ạ! 🚌\n\n"
                    . "• Nhà xe nhận đón/trả khách tại các điểm cố định dọc Quốc lộ 1A (khu vực Ngã ba Trà Bồng, TP. Quảng Ngãi, Đức Phổ) nếu quý khách đặt vé tuyến Đà Nẵng ⇄ Quy Nhơn và ghi chú điểm đón/trả.\n"
                    . "• Bạn vui lòng chọn tuyến **Đà Nẵng ⇄ Quy Nhơn** hoặc gọi tổng đài **1900 6067** để được xếp điểm dừng chính xác nhé!",
                'suggestions' => ['Đà Nẵng đi Quy Nhơn', 'Hotline 1900 6067', 'Chính sách cọc 30%'],
            ];
        }

        // Tuyến ngoại mạng thực sự (chưa khai thác)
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
            'phú yên' => 'Phú Yên',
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
                    'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%', 'Ưu đãi SV SINHVIEN30']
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
     * Tạo thông tin chi tiết đầy đủ cho một tuyến xe kết nối với Đà Nẵng (đọc giá & giờ chạy THỰC TẾ từ DB trips).
     */
    private function buildDirectRouteDetail(string $code, string $displayDirection): array
    {
        $meta = match ($code) {
            'hue'        => ['name' => 'Thừa Thiên Huế',          'keyword' => 'Huế',           'fallback_price' => 150000, 'bus' => 'Thaco Mobihome VIP & Limousine 22 Phòng'],
            'quang_tri'  => ['name' => 'Quảng Trị (Đông Hà)',     'keyword' => 'Quảng Trị',     'fallback_price' => 200000, 'bus' => 'Tracomeco Limousine 22 Phòng Cung Điện VIP'],
            'quang_binh' => ['name' => 'Quảng Bình (Đồng Hới)',   'keyword' => 'Quảng Bình',    'fallback_price' => 280000, 'bus' => 'Limousine 34 Phòng Nằm VIP & Mobihome'],
            'quy_nhon'   => ['name' => 'Quy Nhơn (Bình Định)',    'keyword' => 'Quy Nhơn',      'fallback_price' => 360000, 'bus' => 'Limousine VIP 22 Phòng Cung Điện'],
            'dak_lak'    => ['name' => 'Buôn Ma Thuột (Đắk Lắk)', 'keyword' => 'Buôn Ma Thuột', 'fallback_price' => 420000, 'bus' => 'Mobihome VIP 34 Phòng & Limousine Thương Gia'],
            default      => null,
        };

        if (!$meta) {
            return [
                'reply' => "Dạ bạn có thể tra cứu lịch trình các chuyến xe trực tiếp tại thanh tìm kiếm trên trang chủ nhé!",
                'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%']
            ];
        }

        $isReverse = !str_starts_with($displayDirection, 'Đà Nẵng');
        $route = Route::where(function ($q) use ($meta, $isReverse) {
            if ($isReverse) {
                $q->where('origin', 'like', "%{$meta['keyword']}%")->where('destination', 'like', '%Đà Nẵng%');
            } else {
                $q->where('origin', 'like', '%Đà Nẵng%')->where('destination', 'like', "%{$meta['keyword']}%");
            }
        })->first();

        $liveTrips = $route
            ? Trip::where('route_id', $route->id)
                ->whereDate('departure_time', '>=', Carbon::today('Asia/Ho_Chi_Minh'))
                ->whereIn('status', ['SCHEDULED', 'OPEN_FOR_SALE', 'READY', 'BOARDING'])
                ->orderBy('departure_time', 'asc')
                ->take(12)
                ->get()
            : collect();

        $hoursList = $liveTrips->isNotEmpty()
            ? $liveTrips->map(fn($t) => Carbon::parse($t->departure_time)->format('H:i'))->unique()->values()->implode(', ')
            : 'Đang cập nhật lịch xuất bến hôm nay';

        $f1Price = $liveTrips->isNotEmpty()
            ? (float) ($liveTrips->min('floor1_price') ?: $liveTrips->min('base_price') ?: $meta['fallback_price'])
            : (float) $meta['fallback_price'];
        $f2Price = $liveTrips->isNotEmpty()
            ? (float) ($liveTrips->min('floor2_price') ?: max(50000, $f1Price - 10000))
            : max(50000, $f1Price - 10000);

        $depositF1 = number_format(round($f1Price * 0.3), 0, ',', '.') . 'đ';
        $studentF1 = number_format(round($f1Price * 0.7), 0, ',', '.') . 'đ';
        $distance = $route?->distance_km ? "{$route->distance_km}km" : 'Liên tỉnh';
        $duration = $route?->estimated_hours ? "Khoảng {$route->estimated_hours} giờ" : 'Theo lộ trình';

        return [
            'reply' => "🚌 **THÔNG TIN TUYẾN {$displayDirection} (DỮ LIỆU TRỰC TIẾP):**\n\n" .
                "• **Cự ly & Thời gian:** {$distance} ({$duration})\n" .
                "• **Giờ xuất bến đang mở bán:** **{$hoursList}**\n" .
                "• **Giá vé niêm yết:** Tầng 1: **" . number_format($f1Price, 0, ',', '.') . "đ** • Tầng 2: **" . number_format($f2Price, 0, ',', '.') . "đ**\n" .
                "• **Đặt cọc giữ chỗ 30%:** Chỉ từ **{$depositF1}** (70% còn lại thanh toán khi lên xe)\n" .
                "• **Ưu đãi Sinh viên (-30% mã `SINHVIEN30`):** Chỉ còn **{$studentF1}**\n" .
                "• **Dòng xe:** {$meta['bus']} (Wifi 5G, sạc Type-C, nước suối & khăn lạnh miễn phí).",
            'suggestions' => [
                "Đặt vé {$meta['name']}",
                'Chính sách cọc 30%',
                'Ưu đãi sinh viên SINHVIEN30',
                'Hotline 1900 6067'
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
            'hcm' => 'TP. Hồ Chí Minh',
            'ho chi minh' => 'TP. Hồ Chí Minh',
            'hồ chí minh' => 'TP. Hồ Chí Minh',
            'da lat' => 'Đà Lạt (Lâm Đồng)',
            'đà lạt' => 'Đà Lạt (Lâm Đồng)',
            'dalat' => 'Đà Lạt (Lâm Đồng)',
            'nha trang' => 'Nha Trang (Khánh Hòa)',
            'phu yen' => 'Phú Yên (Tuy Hòa)',
            'phú yên' => 'Phú Yên (Tuy Hòa)',
            'tuy hoa' => 'Phú Yên (Tuy Hòa)',
            'tuy hòa' => 'Phú Yên (Tuy Hòa)',
            'pleiku' => 'Pleiku (Gia Lai)',
            'gia lai' => 'Pleiku (Gia Lai)',
            'kon tum' => 'Kon Tum',
            'kontum' => 'Kon Tum',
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
     * Gọi Gemini API nếu có cấu hình Google API Studio Key hợp lệ.
     * Hỗ trợ 4 Function Calling Tools + 2-turn synthesis (search_trips, get_trip_seat_details,
     * get_my_account_and_bookings, lock_seats_and_create_qr), đa lượt đàm thoại (-24 turns) & dự phòng đa model.
     */
    private function callGeminiApi(string $message, $user, array $context, string $apiKey, array $matchingTrips = [], array $history = [], array $memory = []): ?array
    {
        try {
            $knowledge = config('bus_knowledge', []);
            $hotline = $knowledge['brand']['hotline'] ?? '1900 6067';
            $wantsSeat = self::wantsSeatRecommendation($message, $memory);

            $userDesc = $user
                ? "Khách hàng đã đăng nhập: {$user->name}, SĐT: " . ($user->phone ?: 'chưa có') . ", Email: {$user->email}, SV: " . (!empty($user->is_student) ? 'Có (ưu đãi SINHVIEN30 giảm 30%)' : 'Không') . ", hạng {$user->loyalty_tier}, {$user->loyalty_points} điểm."
                : "Khách hàng là khách vãng lai chưa đăng nhập.";

            $now = Carbon::now('Asia/Ho_Chi_Minh');
            $tomorrow = $now->copy()->addDay();
            $thuMap = [0 => 'Chủ Nhật', 1 => 'Thứ Hai', 2 => 'Thứ Ba', 3 => 'Thứ Tư', 4 => 'Thứ Năm', 5 => 'Thứ Sáu', 6 => 'Thứ Bảy'];
            $timeContext = "Hôm nay là {$thuMap[$now->dayOfWeek]} ngày {$now->format('d/m/Y')} (hiện tại {$now->format('H:i')} giờ VN). Ngày mai là {$thuMap[$tomorrow->dayOfWeek]} ngày {$tomorrow->format('d/m/Y')}.";

            $tripInfoContext = "";
            if (!empty($matchingTrips)) {
                $tripInfoContext = "\n\nCÁC CHUYẾN XE THỰC TẾ ĐANG MỞ BÁN PHÙ HỢP CÂU HỎI:\n";
                foreach ($matchingTrips as $mt) {
                    $dayTag = $mt['is_today'] ? '(Hôm nay)' : ($mt['is_tomorrow'] ? '(Ngày mai)' : '');
                    $availCount = $mt['available_count'] ?? 'còn chỗ';
                    $f2Text = !empty($mt['floor2_price_formatted']) ? ", Tầng 2: {$mt['floor2_price_formatted']}" : '';
                    $tripInfoContext .= "- [trip_id={$mt['id']}] {$mt['route_name']} lúc {$mt['time_str']} ngày {$mt['date_str']} {$dayTag}, giá {$mt['price_formatted']}{$f2Text} (cọc 30%: {$mt['deposit_price_formatted']}), xe {$mt['bus_type']} BKS {$mt['license_plate']}, còn {$availCount} chỗ trống.\n";
                    if ($wantsSeat && !empty($mt['recommended_seats'])) {
                        $recSeatsStr = implode(', ', $mt['recommended_seats']);
                        $tripInfoContext .= "  + Ghế AI đề xuất: {$recSeatsStr} ({$mt['ai_score']} - {$mt['ai_seat_advice']})\n";
                    }
                }
                if ($wantsSeat) {
                    $tripInfoContext .= "Khách đang hỏi/chọn ghế: hãy tư vấn vị trí ghế phù hợp và hướng dẫn bấm chọn ghế trên thẻ hoặc chốt vé giúp khách.\n";
                } else {
                    $tripInfoContext .= "QUAN TRỌNG: Khách CHƯA hỏi chọn ghế — CHỈ giới thiệu giờ xuất bến, tuyến đường, giá vé và số chỗ trống; KHÔNG tự bịa hay liệt kê mã ghế (A01, B02...) và KHÔNG nhắc bấm 'mã ghế màu đỏ' hay 'Tự Động Chọn Ghế Này Ngay'.\n";
                }
            }

            // Nạp tuyến đường và các trạm dừng thực tế từ $context (buildBusHubContext)
            $activeRoutes = !empty($context['routes']) ? $context['routes'] : collect();
            $routesSummary = $activeRoutes->isNotEmpty()
                ? $activeRoutes->map(function ($r) {
                    $stopsStr = $r->stops && $r->stops->isNotEmpty()
                        ? ' [Trạm: ' . $r->stops->pluck('stop_name')->implode(' → ') . ']'
                        : '';
                    return "{$r->origin} ⇄ {$r->destination}{$stopsStr}";
                })->implode("\n  • ")
                : "Đà Nẵng ⇄ Thừa Thiên - Huế, Đà Nẵng ⇄ Quảng Trị (Đông Hà), Đà Nẵng ⇄ Quảng Bình (Đồng Hới), Đà Nẵng ⇄ Quy Nhơn (Bình Định), Đà Nẵng ⇄ Buôn Ma Thuột (Đắk Lắk)";

            // Cơ sở tri thức nghiệp vụ chuẩn hóa từ config/bus_knowledge.php
            $policiesText = implode("\n", array_map(
                fn($k, $v) => "- " . strtoupper($k) . ": {$v}",
                array_keys($knowledge['policies'] ?? []),
                array_values($knowledge['policies'] ?? [])
            ));
            $enrouteText = implode("\n", array_map(
                fn($k, $v) => "- " . ucfirst($k) . ": {$v}",
                array_keys($knowledge['enroute_stops_ql1a'] ?? []),
                array_values($knowledge['enroute_stops_ql1a'] ?? [])
            ));

            $knownOrigin = !empty($memory['origin_explicit']) ? ($memory['current_origin'] ?? 'Chưa rõ') : 'CHƯA XÁC NHẬN (khách chưa nói xuất phát từ Đà Nẵng hay tỉnh nào khác)';
            $knownDest = !empty($memory['current_destination']) ? $memory['current_destination'] : 'CHƯA RÕ';
            $knownDate = !empty($memory['has_date']) ? ($memory['travel_date'] ?? 'Đã nêu ngày') : 'CHƯA RÕ (chưa nói đi ngày nào)';
            $knownTime = !empty($memory['has_time']) ? (($memory['travel_specific_time'] ?? $memory['travel_time_period']) ?: 'Đã nêu giờ') : 'CHƯA RÕ (chưa nói buổi sáng/chiều/tối hay giờ cụ thể)';
            $knownPax = !empty($memory['has_passenger_count']) ? "{$memory['passenger_count']} người" : 'CHƯA RÕ (chưa nói mấy người)';
            $knownPickup = !empty($memory['has_pickup_dropoff']) ? 'Đã nêu điểm đón/trả' : 'CHƯA RÕ (chưa nói điểm đón & điểm trả mong muốn)';

            $memoryText = "\n[HỒ SƠ HÀNH KHÁCH & TIẾN ĐỘ THÔNG TIN CHUYẾN ĐI (SLOT-FILLING)]:\n"
                . "- Điểm xuất phát: {$knownOrigin}\n"
                . "- Điểm đến: {$knownDest}\n"
                . "- Ngày đi: {$knownDate} | Khung giờ: {$knownTime}\n"
                . "- Số hành khách: {$knownPax}\n"
                . "- Điểm đón/trả: {$knownPickup}\n"
                . "- Thể trạng sức khỏe: " . (!empty($memory['has_motion_sickness']) ? 'BỊ SAY XE (ưu tiên tầng 1 dãy giữa A04-A08)' : 'Chưa ghi nhận say xe') . "\n"
                . "- Điểm đến vừa từ chối: " . (!empty($memory['rejected_destination']) ? $memory['rejected_destination'] : 'Không có') . "\n"
                . "- Trạng thái đặt vé: " . (!empty($memory['has_paid_booking']) ? 'ĐÃ CÓ VÉ ĐẶT TRƯỚC' : 'CHƯA ĐẶT VÉ TRONG PHIÊN NÀY');

            $hasSayXe = !empty($memory['has_motion_sickness']);
            $sayXeRule = $hasSayXe
                ? "KHÁCH BỊ SAY XE: Luôn ghi nhớ ưu tiên giường tầng 1 dãy giữa êm nhất (A04-A08)."
                : "KHÔNG TỰ BỊA SAY XE: Khách chưa từng nói say xe thì tuyệt đối không được tự bịa ra khách bị say xe.";

            $seatRule = $wantsSeat
                ? "KHÁCH ĐANG HỎI VỀ GHẾ / ĐẶT CHỖ: Giải thích ngắn gọn lý do chọn ghế theo thể trạng/nhu cầu của khách."
                : "KHÔNG TỰ ĐỀ XUẤT GHẾ KHI CHƯA HỎI: Khách CHƯA hỏi về ghế thì tuyệt đối KHÔNG liệt kê mã ghế (A01, B02...) và KHÔNG giục bấm 'mã ghế màu đỏ' hay 'Tự Động Chọn Ghế Này Ngay'. Nếu khách hỏi điểm tích lũy/chính sách/tuyến chưa khai thác, tuyệt đối KHÔNG tự gợi ý hay liệt kê các chuyến xe khác không liên quan.";

            $systemPrompt = "Bạn là Trợ lý AI thông minh của Nhà xe Kiến Trúc Đà Nẵng (nhaxekientruc).\n"
                . "THỜI GIAN: {$timeContext}\n"
                . "KHÁCH HÀNG: {$userDesc}\n"
                . "THÔNG TIN LIÊN HỆ CHUẨN: Tổng đài **{$hotline}** | VP: 566 Núi Thành, Hải Châu, Đà Nẵng | Quầy 14 Bến xe Trung tâm Đà Nẵng.\n"
                . "MÃ ƯU ĐÃI THẬT TRONG HỆ THỐNG: Vé 0đ SV lần đầu `SINHVIEN0DONG`, SV giảm 30% `SINHVIEN30` (hoặc `SINHVIEN`, cần email .edu.vn / thẻ SV), SV giảm 10% `SINHVIEN10`, Thành viên mới `CHAOBAOMOI`. KHÔNG quảng cáo mã giả `PRO30` cho sinh viên.\n"
                . "{$memoryText}\n\n"
                . "TUYẾN XE & TRẠM DỪNG THỰC TẾ ĐANG MỞ BÁN:\n  • {$routesSummary}\n\n"
                . "CHÍNH SÁCH & TRI THỨC NHÀ XE:\n{$policiesText}\n"
                . "ĐIỂM ĐÓN/TRẢ DỌC TUYẾN:\n{$enrouteText}\n"
                . "- Đón trung chuyển nội thành ĐN: " . ($knowledge['brand']['shuttle_policy'] ?? '') . "\n\n"
                . "QUY TẮC BẮT BUỘC:\n"
                . "1. NGẮN GỌN & ĐÚNG TRỌNG TÂM: Trả lời tối đa 3–6 dòng súc tích (dưới 150 từ), đúng trọng tâm câu hỏi. Xưng 'em', gọi 'bạn' hoặc 'anh/chị'. TUYỆT ĐỐI KHÔNG in mã nội bộ như `#420739` hoặc `[trip_id=...]` vào câu trả lời cho khách.\n"
                . "2. TƯ VẤN HỎI ĐỦ THÔNG TIN TRƯỚC KHI ĐỀ XUẤT CHUYẾN (QUAN TRỌNG): Nếu khách chỉ nói chung chung (VD: 'tôi muốn đi Huế', 'cho tôi đặt xe') mà trong [TIẾN ĐỘ THÔNG TIN CHUYẾN ĐI] vẫn còn thiếu **Điểm xuất phát** HOẶC **Thời gian đi (ngày/giờ)**, TUYỆT ĐỐI KHÔNG tự đoán mặc định xuất phát từ Đà Nẵng hay tự gọi `search_trips` ra giờ 06:00 sáng mai! Hãy hỏi lại tự nhiên & gọn gàng CHỈ những mục còn thiếu: (a) Bắt đầu đi từ đâu (Đà Nẵng hay tỉnh khác — lưu ý nhà xe chỉ có trục kết nối từ Đà Nẵng đi 5 tỉnh, không chạy thẳng từ Quảng Trị/TP.HCM đi Huế); (b) Dự kiến đi ngày nào, buổi nào; (c) Đi mấy người & điểm đón/điểm đến mong muốn; (d) Có lưu ý gì đặc biệt không (say xe, trẻ em, người lớn tuổi, nhiều hành lý, gửi xe máy)? Chỉ gọi `search_trips` khi khách đã cho rõ Điểm đi + Điểm đến + Thời gian (hoặc khi khách chủ động hỏi lịch/giá vé cụ thể).\n"
                . "3. {$seatRule}\n"
                . "4. CHIỀU XE CHÍNH XÁC: Tôn trọng chiều xe khách hỏi (ví dụ từ Huế về Đà Nẵng là chiều ngược lại, không trả nhầm Đà Nẵng đi Huế).\n"
                . "5. ĐỔI Ý vs HỦY VÉ: Nếu khách chưa đặt vé mà nói đổi ý tìm tuyến khác, chỉ hủy tìm kiếm. Nếu khách hỏi chính sách hoàn tiền cọc, giải thích rõ quy định hoàn tiền cọc.\n"
                . "6. {$sayXeRule}\n"
                . "7. XE MÁY & HÀNG HÓA (CHÍNH XÁC): Nhà xe KHÔNG cho thuê xe máy tự lái, NHƯNG CÓ NHẬN VẬN CHUYỂN / GỬI KÈM XE MÁY dưới hầm xe giường nằm (xe số 150k–200k, tay ga 200k–280k, PKL 280k–350k; bọc xốp chống trầy, rút xăng an toàn, mang xe ra bến trước 45p). Khi khách hỏi 'bạn có xe máy không' / 'gửi xe máy', trả lời đúng cả hai vế này.\n"
                . "8. KHÔNG BỊA TUYẾN & KHÔNG SPAM CHUYẾN: Tuyệt đối không nhận tuyến chưa có chuyến (Hà Nội, Mỹ Đình, Sài Gòn, Nha Trang, Đà Lạt, hay chặng Quảng Trị -> Huế). Khi khách hỏi điểm tích lũy, hạng thẻ, chính sách hoặc tuyến chưa mở, CHỈ trả lời đúng nội dung đó — KHÔNG tự ý chèn danh sách các chuyến xe đang có.\n"
                . "9. GỌI CÔNG CỤ (FUNCTION CALLING): Dùng `get_my_account_and_bookings` khi khách hỏi điểm tích lũy/hạng/vé của mình; dùng `search_trips` CHỈ khi khách đã cho rõ điểm đi + điểm đến + thời gian (hoặc hỏi bảng giờ tuyến); dùng `get_trip_seat_details` khi khách hỏi ghế trống/tầng 1/tầng 2; dùng `lock_seats_and_create_qr` khi khách chốt ghế kèm SĐT.\n"
                . "10. GỢI Ý ĐỘNG: Kết thúc mỗi câu trả lời văn bản bằng đúng 1 dòng cuối `[GỢI_Ý: câu 1 | câu 2 | câu 3]` sát ngữ cảnh hiện tại. Không viết `[Thẻ chuyến xe...]` trong text.";

            // Lịch sử hội thoại lên tới 24 lượt
            $contents = [];
            if (!empty($history) && is_array($history)) {
                $recentTurns = array_slice($history, -24);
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

            $currentUserText = $message;
            if (!empty($tripInfoContext)) {
                $currentUserText .= "\n\n[DỮ LIỆU CHUYẾN XE HỆ THỐNG]:" . $tripInfoContext;
            }
            $contents[] = [
                'role' => 'user',
                'parts' => [['text' => $currentUserText]]
            ];

            // Khai báo 4 Tools chuẩn Google Gemini REST Function Calling
            $tools = [[
                'functionDeclarations' => [
                    [
                        'name' => 'search_trips',
                        'description' => 'Chỉ gọi khi khách thật sự hỏi tìm chuyến xe, giờ chạy hoặc đặt vé theo tuyến đi/đến và ngày đi.',
                        'parameters' => [
                            'type' => 'OBJECT',
                            'properties' => [
                                'origin' => ['type' => 'STRING', 'description' => 'Điểm xuất phát (VD: Đà Nẵng, Huế, Quảng Trị, Quảng Bình, Quy Nhơn, Buôn Ma Thuột)'],
                                'destination' => ['type' => 'STRING', 'description' => 'Điểm đến'],
                                'date' => ['type' => 'STRING', 'description' => 'Ngày đi định dạng YYYY-MM-DD'],
                                'time_period' => ['type' => 'STRING', 'description' => 'morning | afternoon | evening | all_day'],
                                'passenger_count' => ['type' => 'INTEGER', 'description' => 'Số hành khách (mặc định 1)'],
                            ],
                            'required' => ['destination'],
                        ],
                    ],
                    [
                        'name' => 'get_trip_seat_details',
                        'description' => 'Lấy danh sách ghế Tầng 1 và Tầng 2 còn trống thực tế, kèm giá vé từng tầng của một chuyến xe cụ thể.',
                        'parameters' => [
                            'type' => 'OBJECT',
                            'properties' => [
                                'trip_id' => ['type' => 'INTEGER', 'description' => 'ID nội bộ trip_id của chuyến xe (nếu có)'],
                                'destination' => ['type' => 'STRING', 'description' => 'Điểm đến nếu chưa có trip_id'],
                                'date' => ['type' => 'STRING', 'description' => 'Ngày đi YYYY-MM-DD'],
                                'time_hhmm' => ['type' => 'STRING', 'description' => 'Giờ chạy (VD: 14:00) nếu khách nêu giờ'],
                            ],
                        ],
                    ],
                    [
                        'name' => 'get_my_account_and_bookings',
                        'description' => 'Tra cứu chính xác thông tin tài khoản, hạng thành viên, điểm tích lũy, trạng thái sinh viên và các vé đã đặt của khách hiện tại.',
                        'parameters' => [
                            'type' => 'OBJECT',
                            'properties' => [
                                'include_bookings' => ['type' => 'BOOLEAN', 'description' => 'Có lấy danh sách vé gần nhất không'],
                            ],
                        ],
                    ],
                    [
                        'name' => 'lock_seats_and_create_qr',
                        'description' => 'Khóa ghế thực tế trong database và xuất mã VietQR cọc 30% ngay khi khách chốt đặt ghế cụ thể và đã có trip_id cùng số điện thoại khách hàng.',
                        'parameters' => [
                            'type' => 'OBJECT',
                            'properties' => [
                                'trip_id' => ['type' => 'INTEGER', 'description' => 'trip_id nội bộ của chuyến xe'],
                                'seat_codes' => [
                                    'type' => 'ARRAY',
                                    'items' => ['type' => 'STRING'],
                                    'description' => 'Danh sách mã ghế cần chốt (VD: ["A05"] hoặc ["A04","A05"])',
                                ],
                                'customer_name' => ['type' => 'STRING', 'description' => 'Họ tên hành khách'],
                                'customer_phone' => ['type' => 'STRING', 'description' => 'Số điện thoại liên hệ 10 số'],
                                'customer_email' => ['type' => 'STRING', 'description' => 'Email hành khách (nếu có)'],
                                'voucher_code' => ['type' => 'STRING', 'description' => 'Mã giảm giá (VD: SINHVIEN30)'],
                                'notes' => ['type' => 'STRING', 'description' => 'Ghi chú thể trạng/trạm đón cho tài xế'],
                            ],
                            'required' => ['trip_id', 'seat_codes', 'customer_phone'],
                        ],
                    ],
                ],
            ]];

            // Danh sách model hợp lệ chuẩn Google Gemini API
            $candidateModels = [
                'gemini-3-flash-preview',
                'gemini-3.1-flash-lite-preview',
                'gemini-2.5-flash',
                'gemini-2.0-flash',
            ];

            $parseAndFormatReply = function (string $rawReply, array $defaultSuggestions) {
                $dynamicSuggestions = null;
                if (preg_match('/\[GỢI_Ý\s*:\s*([^\]]+)\]/iu', $rawReply, $mSug)) {
                    $partsSug = array_values(array_filter(array_map('trim', explode('|', $mSug[1]))));
                    if (!empty($partsSug)) {
                        $dynamicSuggestions = array_slice($partsSug, 0, 4);
                    }
                    $rawReply = str_replace($mSug[0], '', $rawReply);
                }
                $rawReply = preg_replace('/\[Thẻ chuyến xe[^\]]*\]/iu', '', $rawReply);
                // Bảo vệ bổ sung: xóa chuỗi kỹ thuật [trip_id=...] nếu AI lỡ in ra
                $rawReply = preg_replace('/\[trip_id\s*=\s*\d+\]\s*/iu', '', $rawReply);
                $rawReply = trim($rawReply);

                return [
                    'reply' => $rawReply,
                    'suggestions' => !empty($dynamicSuggestions) ? $dynamicSuggestions : $defaultSuggestions,
                ];
            };

            foreach ($candidateModels as $modelName) {
                try {
                    $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$modelName}:generateContent?key={$apiKey}";
                    $response = Http::timeout(12)->post($endpoint, [
                        'system_instruction' => ['parts' => [['text' => $systemPrompt]]],
                        'contents' => $contents,
                        'tools' => $tools,
                        'generationConfig' => [
                            'temperature' => 0.3,
                            'maxOutputTokens' => 700,
                        ]
                    ]);

                    if (!$response->successful()) {
                        Log::warning("[GEMINI_HTTP_ERR] {$modelName}: HTTP " . $response->status());
                        continue;
                    }

                    $modelContent = $response->json('candidates.0.content') ?? [];
                    $parts = $modelContent['parts'] ?? [];
                    $functionCallPart = null;
                    $replyText = '';

                    foreach ($parts as $p) {
                        if (!empty($p['thought'])) {
                            continue;
                        }
                        if (!empty($p['functionCall'])) {
                            $functionCallPart = $p['functionCall'];
                        } elseif (!empty($p['text'])) {
                            $replyText .= ($replyText ? "\n" : '') . $p['text'];
                        }
                    }

                    // Xử lý khi Gemini gọi Function Calling tool
                    if ($functionCallPart) {
                        $fnName = $functionCallPart['name'] ?? '';
                        $fnArgs = (array) ($functionCallPart['args'] ?? []);

                        // Tool chốt ghế trực tiếp: thực thi DB transaction và trả VietQR ngay
                        if ($fnName === 'lock_seats_and_create_qr') {
                            $toolTripId = (int) ($fnArgs['trip_id'] ?? ($matchingTrips[0]['id'] ?? 0));
                            $toolTrip = $toolTripId ? Trip::with(['route.stops', 'bus'])->find($toolTripId) : null;
                            if ($toolTrip) {
                                $toolSeats = !empty($fnArgs['seat_codes']) ? (array) $fnArgs['seat_codes'] : ['A04'];
                                $toolPhone = trim((string) ($fnArgs['customer_phone'] ?? ($user?->phone ?? '')));
                                if (!empty($toolPhone)) {
                                    $res = $this->createSafeAiBooking($toolTrip, $toolSeats, [
                                        'name' => trim((string) ($fnArgs['customer_name'] ?? ($user?->name ?? 'Khách Hàng'))),
                                        'phone' => $toolPhone,
                                        'email' => trim((string) ($fnArgs['customer_email'] ?? ($user?->email ?? ''))),
                                    ], $user, trim((string) ($fnArgs['notes'] ?? 'Chốt qua Gemini Tool')), $fnArgs['voucher_code'] ?? null);

                                    if ($res['success']) {
                                        $seatStr = implode(', ', $res['seats']);
                                        $discountNote = $res['applied_voucher'] ? " (đã áp ưu đãi **{$res['applied_voucher']}** giảm " . number_format($res['discount_amount'], 0, ',', '.') . "đ)" : '';
                                        return [
                                            'reply' => "Dạ em đã khóa thành công ghế **{$seatStr}** chuyến **{$res['route_name']}** ({$res['departure_time']}){$discountNote}! Mã vé: **{$res['booking']->booking_code}**. Bạn quét mã VietQR bên dưới để thanh toán cọc 30% (" . number_format($res['deposit_amount'], 0, ',', '.') . "đ) trong 5 phút nhé! 💳✨",
                                            'qr_data' => $res['qr_data'],
                                            'booking_state' => [
                                                'step' => 'BOOKING_CONFIRMED',
                                                'booking_code' => $res['booking']->booking_code,
                                                'qr_data' => $res['qr_data'],
                                            ],
                                            'action' => [
                                                'type' => 'show_qr_payment',
                                                'title' => '💳 Xem Chi Tiết Mã VietQR Thanh Toán',
                                                'url' => "/booking/{$res['booking']->booking_code}/payment",
                                            ],
                                            'suggestions' => ['Xem chi tiết vé', 'Chính sách hủy vé', "Hotline {$hotline}"],
                                            'trips' => [],
                                            'source' => 'gemini-function-calling',
                                        ];
                                    }

                                    return [
                                        'reply' => "⚠️ " . $res['message'],
                                        'suggestions' => !empty($res['available_seats']) ? ["Chốt ghế {$res['available_seats'][0]}", 'Xem chuyến khác'] : ['Xem chuyến khác'],
                                        'trips' => $matchingTrips,
                                        'source' => 'gemini-function-calling-conflict',
                                    ];
                                }
                            }
                        }

                        // Các tool tra cứu dữ liệu (Multi-turn Tool Execution -> trả kết quả để Gemini tự diễn đạt)
                        $toolPayload = ['ok' => false, 'message' => 'Không tìm thấy dữ liệu phù hợp'];
                        $toolTrips = null;
                        $toolFallbackReply = null;
                        $toolFallbackSuggestions = ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%'];

                        if ($fnName === 'get_my_account_and_bookings') {
                            $toolTrips = []; // Tuyệt đối không gắn thẻ chuyến xe khi khách hỏi tài khoản/điểm tích lũy
                            if ($user) {
                                $recentBookings = Booking::with(['trip.route', 'bookingSeats'])
                                    ->where(function ($q) use ($user) {
                                        $q->where('user_id', $user->id);
                                        if (!empty($user->phone)) {
                                            $q->orWhere('customer_phone', $user->phone);
                                        }
                                    })
                                    ->orderBy('created_at', 'desc')
                                    ->take(3)
                                    ->get()
                                    ->map(fn($b) => [
                                        'booking_code' => $b->booking_code,
                                        'route' => $b->trip?->route?->name ?? 'Tuyến xe',
                                        'departure_time' => $b->trip?->departure_time ? Carbon::parse($b->trip->departure_time)->format('H:i d/m/Y') : null,
                                        'seats' => $b->bookingSeats->pluck('seat_number')->all(),
                                        'payment_status' => $b->payment_status,
                                        'total_amount' => (int) $b->total_amount,
                                    ])->all();

                                $toolPayload = [
                                    'ok' => true,
                                    'logged_in' => true,
                                    'name' => $user->name,
                                    'loyalty_tier' => $user->loyalty_tier ?? 'MEMBER',
                                    'loyalty_points' => (int) ($user->loyalty_points ?? 0),
                                    'is_student' => !empty($user->is_student),
                                    'recent_bookings' => $recentBookings,
                                ];
                                if (preg_match('/\b(quen do|quen vi|mat do|that lac|roi do)\b/i', self::stripVN($message))) {
                                    $latestRef = !empty($recentBookings[0]['booking_code']) ? " (vé gần nhất: **{$recentBookings[0]['booking_code']}**)" : '';
                                    $toolFallbackReply = "Dạ anh/chị hãy bình tĩnh và gọi ngay tổng đài khẩn cấp **{$hotline}** (hoặc **0905.123.456**){$latestRef} để điều hành liên hệ trực tiếp bác tài và phụ xe kiểm tra lại khoang giường ngay lập tức ạ! 📞";
                                    $toolFallbackSuggestions = ["Hotline {$hotline}", 'Kiểm tra vé của tôi'];
                                } else {
                                    $toolFallbackReply = "Dạ anh/chị **{$user->name}**, tài khoản của mình đang ở hạng **" . ($user->loyalty_tier ?? 'MEMBER') . "** với **" . number_format((int) ($user->loyalty_points ?? 0)) . " điểm tích lũy** ạ.";
                                    $toolFallbackSuggestions = ['Đổi điểm ưu đãi', 'Xem vé của tôi', 'Đà Nẵng đi Huế'];
                                }
                            } else {
                                $toolPayload = ['ok' => true, 'logged_in' => false, 'message' => 'Khách chưa đăng nhập tài khoản.'];
                                $toolFallbackReply = "Dạ hiện tại mình đang dùng tài khoản khách vãng lai chưa đăng nhập nên chưa xem được điểm tích lũy ạ. Bạn bấm **Đăng nhập** ở góc trên để kiểm tra điểm và vé của mình nhé!";
                                $toolFallbackSuggestions = ['Đăng nhập ngay', 'Đà Nẵng đi Huế', 'Chính sách cọc 30%'];
                            }
                        } elseif ($fnName === 'search_trips') {
                            $unaccMsg = self::stripVN($message);
                            $isOffTopicForSearch = (bool) preg_match('/\b(sao.*tre|xe tre|khiếu nại|khieu nai|tai sao|quên đồ|quen do|xe may|thu cung|huy ve|hoan tien|chinh sach|cam on|khong dat|khong di)\b/i', $unaccMsg)
                                && !preg_match('/\b(tim xe|tim chuyen|dat ve|xem lich|lich chay|co chuyen nao|co xe nao)\b/i', $unaccMsg);
                            $isExplicitScheduleAsk = (bool) preg_match('/\b(lich chay|may gio|gio chay|co chuyen nao|co xe nao|con ve khong|con cho khong|gia ve|hom nay|ngay mai|thu \d|chu nhat|cuoi tuan|sang|chieu|toi)\b/i', $unaccMsg);
                            $hasValidOriginSlot = !empty($memory['origin_explicit']) || !empty($fnArgs['origin']) && self::normalizeLocationFilter($fnArgs['origin']) === 'Đà Nẵng' && $isExplicitScheduleAsk;
                            $hasValidTimeSlot = !empty($memory['has_date']) || !empty($memory['has_time']) || $isExplicitScheduleAsk;

                            if ($isOffTopicForSearch) {
                                $toolTrips = [];
                                $toolPayload = [
                                    'ok' => false,
                                    'wrong_tool' => true,
                                    'message' => 'Khách KHÔNG hỏi tìm chuyến mà đang phản ánh/hỏi dịch vụ. Hãy trả lời trực tiếp câu hỏi hoặc xin lỗi và hỗ trợ đúng vấn đề của khách, KHÔNG rủ đặt chuyến mới.',
                                ];
                                $toolFallbackReply = "Dạ em ghi nhận phản hồi của anh/chị ạ. Để được hỗ trợ xử lý nhanh nhất về tình trạng chuyến xe, anh/chị vui lòng cung cấp mã vé (`KT-...`) hoặc gọi tổng đài **{$hotline}** để bộ phận điều hành kiểm tra trực tiếp giúp mình nhé! 🙏";
                                $toolFallbackSuggestions = ["Hotline {$hotline}", 'Kiểm tra vé của tôi', 'Chính sách hỗ trợ'];
                            } elseif (!$hasValidOriginSlot || !$hasValidTimeSlot) {
                                $missingList = [];
                                if (empty($memory['origin_explicit'])) {
                                    $missingList[] = 'Điểm xuất phát (từ Đà Nẵng hay tỉnh/thành nào khác như Quảng Trị, TP.HCM...?) & Điểm trả';
                                }
                                if (empty($memory['has_date']) && empty($memory['has_time'])) {
                                    $missingList[] = 'Ngày đi & khung giờ (sáng/chiều/tối)';
                                }
                                if (empty($memory['has_passenger_count'])) {
                                    $missingList[] = 'Số lượng người / vé';
                                }
                                if (empty($memory['has_pickup_dropoff'])) {
                                    $missingList[] = 'Điểm đón / điểm trả cụ thể & lưu ý (say xe, trẻ nhỏ, hành lý, gửi xe máy...)';
                                }
                                $toolTrips = [];
                                $toolPayload = [
                                    'ok' => false,
                                    'needs_clarification' => true,
                                    'destination' => self::normalizeLocationFilter($fnArgs['destination'] ?? ($memory['current_destination'] ?? null)),
                                    'missing_slots' => $missingList,
                                    'note' => 'Khách chưa xác nhận rõ điểm xuất phát và/hoặc thời gian đi. Không tự tìm chuyến mặc định; hãy hỏi gọn những thông tin còn thiếu.',
                                ];
                                $toolFallbackReply = "Dạ để em tìm đúng chuyến xe đi **" . ($toolPayload['destination'] ?: 'điểm đến mình chọn') . "** phù hợp nhất, anh/chị cho em xin thêm thông tin nhé:\n• **Điểm đi & đến:** Mình xuất phát từ **Đà Nẵng** hay tỉnh khác ạ? Và đón/trả tại điểm nào?\n• **Thời gian:** Dự kiến đi ngày nào, buổi nào?\n• **Số người & Lưu ý:** Đi mấy người, có ai say xe/đi cùng trẻ nhỏ hay gửi kèm hành lý/xe máy không ạ?";
                                $toolFallbackSuggestions = ['Từ Đà Nẵng ngày mai, 1 người', 'Từ Đà Nẵng sáng nay đi Huế', 'Xem lịch trình Đà Nẵng đi Huế'];
                            } else {
                                $fOrigin = self::normalizeLocationFilter($fnArgs['origin'] ?? ($memory['current_origin'] ?? 'Đà Nẵng'));
                                $fDest = self::normalizeLocationFilter($fnArgs['destination'] ?? ($memory['current_destination'] ?? null));
                                $fDate = $fnArgs['date'] ?? ($memory['travel_date'] ?? $now->format('Y-m-d'));
                                $fPeriod = ($fnArgs['time_period'] ?? 'all_day') !== 'all_day' ? $fnArgs['time_period'] : ($memory['travel_time_period'] ?? 'all_day');
                                $fPax = max(1, (int) ($fnArgs['passenger_count'] ?? ($memory['passenger_count'] ?? 1)));

                                if ($fDest) {
                                    $q = Trip::with(['route', 'bus', 'bookings.bookingSeats'])
                                        ->whereIn('status', ['SCHEDULED', 'OPEN_FOR_SALE', 'READY', 'BOARDING'])
                                        ->where('departure_time', '>=', Carbon::now('Asia/Ho_Chi_Minh'))
                                        ->whereDate('departure_time', $fDate)
                                        ->whereHas('route', function ($rq) use ($fOrigin, $fDest) {
                                            $rq->where('destination', 'like', "%{$fDest}%");
                                            if (!empty($fOrigin)) {
                                                $rq->where('origin', 'like', "%{$fOrigin}%");
                                            }
                                        });
                                    if ($fPeriod === 'morning') {
                                        $q->whereTime('departure_time', '>=', '05:00:00')->whereTime('departure_time', '<=', '11:59:59');
                                    } elseif ($fPeriod === 'afternoon') {
                                        $q->whereTime('departure_time', '>=', '12:00:00')->whereTime('departure_time', '<=', '17:59:59');
                                    } elseif ($fPeriod === 'evening') {
                                        $q->whereTime('departure_time', '>=', '18:00:00')->whereTime('departure_time', '<=', '23:59:59');
                                    }
                                    $found = $q->orderBy('departure_time', 'asc')->take(4)->get();

                                    if ($found->isNotEmpty()) {
                                        $formatted = $this->formatTripsForClient($found, [], '', $fPax, $wantsSeat);
                                        $toolTrips = $formatted;
                                        $toolPayload = [
                                            'ok' => true,
                                            'wants_seat_advice' => $wantsSeat,
                                            'trips' => array_map(fn($t) => [
                                                'trip_id' => $t['id'],
                                                'route' => $t['route_name'],
                                                'time' => $t['time_str'],
                                                'date' => $t['date_str'],
                                                'price' => $t['price_formatted'],
                                                'floor2_price' => $t['floor2_price_formatted'] ?? null,
                                                'available_count' => $t['available_count'] ?? null,
                                                'bus_type' => $t['bus_type'],
                                                'recommended_seats' => $wantsSeat ? ($t['recommended_seats'] ?? []) : [],
                                            ], $formatted),
                                        ];
                                        $first = $formatted[0];
                                        $lines = array_map(fn($t) => "• ⏰ **{$t['time_str']}** — {$t['bus_type']} — Giá **{$t['price_formatted']}** (còn " . ($t['available_count'] ?? 'nhiều') . " chỗ)", $formatted);
                                        $toolFallbackReply = "Dạ tuyến **{$first['route_name']}** ngày **{$first['date_str']}** bên em có các chuyến sau:\n\n"
                                            . implode("\n", $lines)
                                            . ($wantsSeat
                                                ? "\n\nBạn bấm chọn ghế trên thẻ bên dưới để giữ chỗ cọc 30% nhé! 🚌"
                                                : "\n\nBạn xem giờ nào phù hợp để em kiểm tra chỗ trống chi tiết hoặc hỗ trợ giữ chỗ giúp bạn nhé! 😊");
                                        $toolFallbackSuggestions = $wantsSeat
                                            ? ["Chốt ghế " . implode(', ', $first['recommended_seats']) . " cho tôi", "Chính sách cọc 30%"]
                                            : ["Tư vấn chọn ghế chuyến {$first['time_str']}", "Chính sách cọc 30%", "Hotline {$hotline}"];
                                    } else {
                                        $toolTrips = [];
                                        $toolPayload = ['ok' => false, 'message' => "Không còn chuyến {$fOrigin} -> {$fDest} trong khung giờ/ngày {$fDate}."];
                                    }
                                }
                            }
                        } elseif ($fnName === 'get_trip_seat_details') {
                            $targetTripId = (int) ($fnArgs['trip_id'] ?? 0);
                            $qSeat = Trip::with(['route', 'bus', 'bookings.bookingSeats'])
                                ->whereIn('status', ['SCHEDULED', 'OPEN_FOR_SALE', 'READY', 'BOARDING'])
                                ->where('departure_time', '>=', Carbon::now('Asia/Ho_Chi_Minh'));
                            if ($targetTripId > 0) {
                                $seatTrip = $qSeat->find($targetTripId);
                            } else {
                                $sDest = self::normalizeLocationFilter($fnArgs['destination'] ?? ($memory['current_destination'] ?? null));
                                $sDate = $fnArgs['date'] ?? $now->format('Y-m-d');
                                $sTime = $fnArgs['time_hhmm'] ?? null;
                                if ($sDest) {
                                    $qSeat->whereHas('route', fn($rq) => $rq->where('destination', 'like', "%{$sDest}%"))
                                        ->whereDate('departure_time', $sDate);
                                    if ($sTime) {
                                        $qSeat->whereTime('departure_time', 'like', substr($sTime, 0, 5) . '%');
                                    }
                                    $seatTrip = $qSeat->orderBy('departure_time', 'asc')->first();
                                } else {
                                    $seatTrip = null;
                                }
                            }

                            if ($seatTrip) {
                                $enriched = $this->getAvailableSeats($seatTrip);
                                $availF1 = array_values(array_keys(array_filter($enriched, fn($s) => $s['is_available'] && $s['floor'] === 1)));
                                $availF2 = array_values(array_keys(array_filter($enriched, fn($s) => $s['is_available'] && $s['floor'] === 2)));
                                $toolTrips = $this->formatTripsForClient(collect([$seatTrip]), [], '', (int) ($memory['passenger_count'] ?? 1), true);
                                $f1Price = (float) ($seatTrip->floor1_price ?? $seatTrip->base_price ?? $seatTrip->price ?? 150000);
                                $f2Price = (float) ($seatTrip->floor2_price ?: max(50000, $f1Price - 10000));
                                $toolPayload = [
                                    'ok' => true,
                                    'trip_id' => $seatTrip->id,
                                    'route' => ($seatTrip->route->origin ?? '') . ' ➔ ' . ($seatTrip->route->destination ?? ''),
                                    'departure' => Carbon::parse($seatTrip->departure_time)->format('H:i d/m/Y'),
                                    'floor1_price' => number_format($f1Price, 0, ',', '.') . 'đ',
                                    'floor2_price' => number_format($f2Price, 0, ',', '.') . 'đ',
                                    'floor1_available_seats' => array_slice($availF1, 0, 12),
                                    'floor2_available_seats' => array_slice($availF2, 0, 12),
                                ];
                                $toolFallbackReply = "Chuyến **{$toolPayload['route']}** lúc **{$toolPayload['departure']}** hiện còn **" . count($availF1) . " ghế Tầng 1** (" . implode(', ', array_slice($availF1, 0, 6)) . ") giá **{$toolPayload['floor1_price']}** và **" . count($availF2) . " ghế Tầng 2** (" . implode(', ', array_slice($availF2, 0, 6)) . ") giá **{$toolPayload['floor2_price']}** ạ. Bạn muốn chọn ghế nào để em giữ chỗ giúp mình nhé! 😊";
                                $toolFallbackSuggestions = !empty($availF1) ? ["Chốt ghế {$availF1[0]} cho tôi", "Chính sách cọc 30%"] : ["Chính sách cọc 30%"];
                            }
                        }

                        // Gửi Tool Response lại cho Gemini (Turn 2) — giữ nguyên $parts (kèm thoughtSignature nếu có)
                        $turn2Contents = $contents;
                        $turn2Contents[] = [
                            'role' => 'model',
                            'parts' => $parts,
                        ];
                        $fnResp = [
                            'name' => $fnName,
                            'response' => ['result' => $toolPayload],
                        ];
                        if (!empty($functionCallPart['id'])) {
                            $fnResp['id'] = $functionCallPart['id'];
                        }
                        $turn2Contents[] = [
                            'role' => 'user',
                            'parts' => [['functionResponse' => $fnResp]],
                        ];

                        try {
                            $turn2Res = Http::timeout(15)->post($endpoint, [
                                'system_instruction' => ['parts' => [['text' => $systemPrompt]]],
                                'contents' => $turn2Contents,
                                'tools' => $tools,
                                'generationConfig' => [
                                    'temperature' => 0.3,
                                    'maxOutputTokens' => 650,
                                ]
                            ]);

                            if ($turn2Res->successful()) {
                                $t2Parts = $turn2Res->json('candidates.0.content.parts') ?? [];
                                $t2Text = '';
                                foreach ($t2Parts as $tp) {
                                    if (!empty($tp['thought'])) {
                                        continue;
                                    }
                                    if (!empty($tp['text'])) {
                                        $t2Text .= ($t2Text ? "\n" : '') . $tp['text'];
                                    }
                                }
                                $t2Text = trim($t2Text);
                                if (!empty($t2Text)) {
                                    $formattedOut = $parseAndFormatReply($t2Text, $toolFallbackSuggestions);
                                    return [
                                        'reply' => $formattedOut['reply'],
                                        'suggestions' => $formattedOut['suggestions'],
                                        'trips' => $toolTrips ?? [],
                                        'source' => 'gemini-tool-' . $fnName,
                                    ];
                                }
                            }
                        } catch (\Throwable $t2Ex) {
                            Log::warning("[GEMINI_TURN2_ERR] {$modelName}: " . $t2Ex->getMessage());
                        }

                        if (!empty($toolFallbackReply)) {
                            return [
                                'reply' => $toolFallbackReply,
                                'suggestions' => $toolFallbackSuggestions,
                                'trips' => $toolTrips ?? [],
                                'source' => 'gemini-tool-' . $fnName . '-fallback',
                            ];
                        }
                    }

                    if (!empty($replyText)) {
                        $defaultSugs = !empty($matchingTrips)
                            ? ($wantsSeat ? ['Chốt ghế gợi ý ngay', 'Đổi giờ khởi hành', 'Chính sách cọc 30%'] : ['Tư vấn chọn ghế phù hợp', 'Chính sách cọc 30%', "Hotline {$hotline}"])
                            : ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%', 'Ưu đãi sinh viên SINHVIEN30'];

                        return $parseAndFormatReply($replyText, $defaultSugs);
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
     * Helper chọn đủ $numPassengers ghế ưu tiên theo danh sách ưu tiên, hỗ trợ đoàn > 2 người ở mọi nhánh.
     */
    private function selectPreferredSeatsFromPool(array $primaryPool, array $fallbackPool, array $preferredSingles, array $preferredPairs, int $numPassengers): array
    {
        $numPassengers = max(1, $numPassengers);
        if ($numPassengers === 1) {
            foreach ($preferredSingles as $s) {
                if (in_array($s, $primaryPool)) {
                    return [$s];
                }
            }
            if (!empty($primaryPool)) {
                return [$primaryPool[0]];
            }
            return !empty($fallbackPool) ? [$fallbackPool[0]] : ['A04'];
        }

        $chosen = [];
        if ($numPassengers >= 2) {
            foreach ($preferredPairs as $pair) {
                if (in_array($pair[0], $primaryPool) && in_array($pair[1], $primaryPool)) {
                    $chosen = $pair;
                    break;
                }
            }
        }

        // Bổ sung đủ số lượng ghế nếu đoàn > 2 người hoặc chưa tìm được cặp ưu tiên
        if (count($chosen) < $numPassengers) {
            foreach ($preferredSingles as $s) {
                if (in_array($s, $primaryPool) && !in_array($s, $chosen)) {
                    $chosen[] = $s;
                    if (count($chosen) >= $numPassengers) {
                        break;
                    }
                }
            }
        }
        if (count($chosen) < $numPassengers) {
            foreach ($primaryPool as $s) {
                if (!in_array($s, $chosen)) {
                    $chosen[] = $s;
                    if (count($chosen) >= $numPassengers) {
                        break;
                    }
                }
            }
        }
        if (count($chosen) < $numPassengers) {
            foreach ($fallbackPool as $s) {
                if (!in_array($s, $chosen)) {
                    $chosen[] = $s;
                    if (count($chosen) >= $numPassengers) {
                        break;
                    }
                }
            }
        }

        return array_slice($chosen, 0, $numPassengers);
    }

    /**
     * Tra cứu chuyến xe phù hợp thời gian thực từ Database.
     */
    public function findMatchingTrips(string $query, array $history = [], array $memory = []): array
    {
        $lower = mb_strtolower($query, 'UTF-8');
        $unaccented = self::stripVN($query);

        // 1. Nếu khách thực sự hủy tìm kiếm chuyến / phủ nhận hoặc đang hỏi dịch vụ phi-chuyến-xe -> Không trả về thẻ chuyến xe
        if (!empty($memory['is_changing_mind'])) {
            return [];
        }

        // Chặn dứt điểm các câu phủ nhận, phàn nàn, hỏi chính sách, hỏi đồ thất lạc, xe máy, thú cưng... trừ khi có từ khóa tìm/chốt chuyến rõ ràng
        $hasExplicitTripSearchVerb = (bool) preg_match('/\b(tim xe|tim chuyen|dat ve|dat xe|xem lich|lich chay|co chuyen nao|co xe nao|con ve|chon ghe|doi ghe|chot ghe|giu cho)\b/i', $unaccented);
        if (
            !$hasExplicitTripSearchVerb
            && preg_match('/\b(khong dat|khong di|co di.*dau|tre|cham|quen do|that lac|xe may|thu cung|cho meo|hanh ly|wifi|tien nghi|chinh sach|quy dinh|hoan tien|huy ve|bac tai|tai xe|van phong|dia chi|hotline|tong dai|dang nhap|khuyen mai|voucher|diem tich luy|cam on|xin loi|nham roi)\b/i', $unaccented)
        ) {
            return [];
        }

        // Tuyến không khai thác trực tiếp giữa các tỉnh lân cận
        if ((preg_match('/(quang tri|dong ha)/i', $unaccented)) && (preg_match('/(hue|thua thien)/i', $unaccented)) && !preg_match('/(da nang)/i', $unaccented)) {
            return [];
        }

        $isSeatChangeOrPref = !empty($memory['is_seat_change_request'])
            || (bool) preg_match('/(doi ghe|đổi ghế|ghe khac|ghế khác|cua so|cửa sổ|sat cua|sát cửa|canh cua|cạnh cửa|ngoi gan cua|ngồi gần cửa|day giua|dãy giữa|o giua|ở giữa|tang 1|tầng 1|tang 2|tầng 2|tang tren|tầng trên|tang duoi|tầng dưới|chon lai|chọn lại|doi sang|đổi sang|chuyen ghe|chuyển ghế)/ui', $lower);

        $dtParsed = self::parseVietnameseDateAndTime($query);

        $isTripQuery = $isSeatChangeOrPref
            || $dtParsed['has_date']
            || $dtParsed['has_time']
            || preg_match('/\b(chuyen|xe|ve|dat ve|dat xe|lich|gio chay|chay|khoi hanh|tuyen)\b/i', $unaccented)
            || preg_match('/\b(chuyến|xe|vé|đặt vé|đặt xe|lịch|giờ chạy|chạy|khởi hành|tuyến)\b/u', $lower);
        if (!$isTripQuery) {
            return [];
        }

        if (!$isSeatChangeOrPref && preg_match('/(thứ mấy|mấy giờ rồi|ngày mấy|hôm nay là|ngày mai là|thời tiết|bây giờ là|xin chào|tôi là ai|nhớ tôi|điểm tích lũy|bao nhiêu điểm|hạng gì)/u', $lower)) {
            $isExplicitBooking = preg_match('/(đặt vé|mua vé|tìm xe|tìm chuyến|xem chuyến|có xe nào|có chuyến nào)/u', $lower);
            if (!$isExplicitBooking) {
                return [];
            }
        }

        // Nhận diện chính xác Điểm đi & Điểm đến (chống đảo ngược Huế -> Đà Nẵng thành Đà Nẵng -> Huế)
        [$matchedOrigin, $matchedDest] = self::detectOriginAndDestination($query);
        if (!$matchedDest && !empty($memory['current_destination'])) {
            $matchedDest = $memory['current_destination'];
            $matchedOrigin = $memory['current_origin'] ?? 'Đà Nẵng';
        }

        $lastTripId = null;
        if ($isSeatChangeOrPref && !empty($history)) {
            foreach (array_reverse($history) as $h) {
                $hText = (string) ($h['content'] ?? '');
                if (preg_match('/#(\d{4,8})/', $hText, $mTrip)) {
                    $lastTripId = (int) $mTrip[1];
                    break;
                }
            }
        }

        if (!$matchedDest && !$lastTripId) {
            return [];
        }

        $trips = collect();

        if ($isSeatChangeOrPref && $lastTripId) {
            $prevTrip = Trip::with(['route', 'bus', 'bookings.bookingSeats'])
                ->whereIn('status', ['SCHEDULED', 'OPEN_FOR_SALE', 'READY', 'BOARDING'])
                ->where('departure_time', '>=', Carbon::now('Asia/Ho_Chi_Minh'))
                ->find($lastTripId);
            if ($prevTrip) {
                $trips = collect([$prevTrip]);
            }
        }

        if ($trips->isEmpty()) {
            $hasDateInfo = $dtParsed['has_date'];
            $hasTimeInfo = $dtParsed['has_time'];
            $isAskingSchedule = (bool) preg_match('/\b(xem lịch|xem lich|lịch chạy|lich chay|mấy giờ|may gio|giờ chạy|gio chay|có những chuyến|co nhung chuyen|có chuyến nào|co chuyen nao|tất cả các chuyến|tat ca cac chuyen|có xe nào|co xe nao|lịch trình|lich trinh|mấy chuyến|may chuyen)\b/ui', $query);

            if (!$isSeatChangeOrPref && !$hasDateInfo && !$hasTimeInfo && !$isAskingSchedule) {
                return [];
            }

            $now = Carbon::now('Asia/Ho_Chi_Minh');
            $queryBuilder = Trip::with(['route', 'bus', 'bookings.bookingSeats'])
                ->whereIn('status', ['SCHEDULED', 'OPEN_FOR_SALE', 'READY', 'BOARDING'])
                ->where('departure_time', '>=', $now);

            if ($matchedDest) {
                $queryBuilder->whereHas('route', function ($q) use ($matchedOrigin, $matchedDest) {
                    $q->where('destination', 'like', "%{$matchedDest}%");
                    if ($matchedOrigin) {
                        $q->where('origin', 'like', "%{$matchedOrigin}%");
                    }
                });
            }

            if ($hasDateInfo) {
                $queryBuilder->whereDate('departure_time', $dtParsed['date']);
            }

            if ($dtParsed['time_period'] === 'morning') {
                $queryBuilder->whereTime('departure_time', '>=', '05:00:00')->whereTime('departure_time', '<=', '11:59:59');
            } elseif ($dtParsed['time_period'] === 'afternoon') {
                $queryBuilder->whereTime('departure_time', '>=', '12:00:00')->whereTime('departure_time', '<=', '17:59:59');
            } elseif ($dtParsed['time_period'] === 'evening') {
                $queryBuilder->whereTime('departure_time', '>=', '18:00:00')->whereTime('departure_time', '<=', '23:59:59');
            }

            $isSpecificInquiry = (bool) preg_match('/(sáng|chiều|tối|ngày mai|hôm nay|bà|ông|chọn|đặt|say|già)/u', $lower) || !empty($memory['has_motion_sickness']);
            $tripsLimit = $isSpecificInquiry ? 1 : 3;

            $trips = $queryBuilder->orderBy('departure_time', 'asc')->take($tripsLimit)->get();

            if ($trips->isEmpty() && $matchedDest) {
                $trips = Trip::with(['route', 'bus', 'bookings.bookingSeats'])
                    ->whereIn('status', ['SCHEDULED', 'OPEN_FOR_SALE', 'READY', 'BOARDING'])
                    ->where('departure_time', '>=', $now)
                    ->whereHas('route', function ($rq) use ($matchedOrigin, $matchedDest) {
                        $rq->where('destination', 'like', "%{$matchedDest}%");
                        if ($matchedOrigin) {
                            $rq->where('origin', 'like', "%{$matchedOrigin}%");
                        }
                    })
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

        $wantsSeat = self::wantsSeatRecommendation($query, $memory);

        return $trips->map(function ($t) use ($wantsSeat, $isSayXe, $isRiengTu, $isInsistingRiengTu, $isNgamCanh, $isElderly, $isBaby, $isTall, $isQuiet, $isLuggage, $isPregnant, $isBusiness, $numPassengers, $f1Seats, $f2Seats, $f1Pairs, $f2Pairs) {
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

            $baseF1 = (float) ($t->floor1_price ?? $t->base_price ?? $t->price ?? 150000);
            $baseF2 = (float) ($t->floor2_price ?: max(50000, $baseF1 - 10000));

            // Nếu khách CHƯA hỏi ghế: chỉ trả thông tin chuyến xe (giờ, giá, loại xe, số chỗ trống), KHÔNG tự bịa/chọn sẵn ghế!
            if (!$wantsSeat) {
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
                    'price' => (int) $baseF1,
                    'price_formatted' => number_format($baseF1, 0, ',', '.') . 'đ',
                    'floor2_price_formatted' => number_format($baseF2, 0, ',', '.') . 'đ',
                    'deposit_price_formatted' => number_format(round($baseF1 * 0.3), 0, ',', '.') . 'đ',
                    'available_count' => $totalAvail,
                    'bus_type' => $t->bus->bus_type ?? 'Limousine VIP',
                    'license_plate' => $t->bus->license_plate ?? '43B-VIP',
                    'recommended_seats' => [],
                    'vacant_seats' => [],
                    'ai_seat_advice' => '',
                    'ai_score' => null,
                    'wants_seats' => false,
                    'book_url' => "/trips/{$t->id}",
                ];
            }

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
                    $chosenSeats = $this->selectPreferredSeatsFromPool($availF2, $availF1, ['B01', 'B02', 'B04', 'B05'], $f2Pairs, $numPassengers);
                    $seatsStr = implode(', ', $chosenSeats);
                    $seatAdvice = "Tầng 2 - Rèm che kín 100% ({$seatsStr}): Giường Tầng 2 có rèm kéo kín 100% che chắn riêng tư tuyệt đối, yên tĩnh và thoải mái." . ($isSayXe ? " (Lưu ý: Bạn nhớ chuẩn bị thêm thuốc chống say trước khi khởi hành nhé ạ!)" : "");
                } else {
                    $chosenSeats = $this->selectPreferredSeatsFromPool($availF1, [], ['A02', 'A05'], $f1Pairs, $numPassengers);
                    $seatsStr = implode(', ', $chosenSeats);
                    $seatAdvice = "Tầng 1 ({$seatsStr}): Giường Tầng 2 rèm kín đã kín chỗ, em chọn giường Tầng 1 êm ái thay thế cho bạn.";
                }
            }
            // 1. SAY XE VÀ CẦN RIÊNG TƯ (LẦN 1 TƯ VẤN)
            elseif ($isSayXe && $isRiengTu) {
                $reasonTag = 'say_xe';
                $score = '99% Y Khoa Khuyên';
                if (!empty($availF1)) {
                    $chosenSeats = $this->selectPreferredSeatsFromPool($availF1, $availF2, ['A02', 'A05', 'A08', 'A11'], $f1Pairs, $numPassengers);
                    $seatsStr = implode(', ', $chosenSeats);
                    $seatAdvice = "Ưu tiên Tầng 1 chống say xe ({$seatsStr}): Tầng 1 giảm 98% rung lắc êm ái nhất (không rèm kín); Tầng 2 có rèm kín nhưng lực ly tâm cao hơn.";
                } else {
                    $chosenSeats = $this->selectPreferredSeatsFromPool($availF2, [], ['B02', 'B05', 'B08'], $f2Pairs, $numPassengers);
                    $seatsStr = implode(', ', $chosenSeats);
                    $seatAdvice = "⚠️ Tầng 1 đã kín chỗ: AI chọn giường {$seatsStr} (giữa Tầng 2 - êm nhất tầng trên). Có rèm che riêng tư 100%, bạn nhớ dán miếng chống say trước 30p nhé!";
                    $score = '92% Tối Ưu Tầng 2';
                }
            }
            // 2. SAY XE VÀ THÍCH NGẮM CẢNH / MUỐN NGỒI GẦN CỬA SỔ
            elseif ($isSayXe && $isNgamCanh) {
                $reasonTag = 'say_xe';
                $score = '88% Cửa Sổ Tầng 1 Đỡ Say Xe';
                $f1WindowPairs = [['A04', 'A06'], ['A01', 'A03'], ['A07', 'A09'], ['A10', 'A12'], ['A01', 'A04'], ['A03', 'A06']];
                $f1WindowSingles = ['A04', 'A06', 'A01', 'A03', 'A07', 'A09', 'A10', 'A12'];
                $chosenSeats = $this->selectPreferredSeatsFromPool($availF1, $availF2, $f1WindowSingles, $f1WindowPairs, $numPassengers);
                $seatsStr = implode(', ', $chosenSeats);
                $seatAdvice = "Tầng 1 - Sát cửa sổ ({$seatsStr}): Giường sát cửa sổ tầng dưới sàn thấp vừa ngắm cảnh đẹp, vừa giảm xóc 85% hạn chế say xe.";
            }
            // 3. SAY XE THUẦN TÚY (Ưu tiên tầng 1 dãy giữa)
            elseif ($isSayXe) {
                $reasonTag = 'say_xe';
                $score = '98% Giảm Say Xe';
                $chosenSeats = $this->selectPreferredSeatsFromPool($availF1, $availF2, ['A02', 'A05', 'A08', 'A11'], $f1Pairs, $numPassengers);
                $seatsStr = implode(', ', $chosenSeats);
                $seatAdvice = "Tầng 1 - Dãy giữa ({$seatsStr}): Vị trí trọng tâm xe êm ái nhất, cách xa bánh xe, giảm 80% cảm giác say xe.";
            }
            // 4. PHỤ NỮ MANG THAI / BỆNH NHÂN MỚI MỔ
            elseif ($isPregnant) {
                $reasonTag = 'nguoi_gia';
                $score = '100% An Toàn Y Tế';
                $chosenSeats = $this->selectPreferredSeatsFromPool($availF1, $availF2, ['A02', 'A05'], $f1Pairs, $numPassengers);
                $seatsStr = implode(', ', $chosenSeats);
                $seatAdvice = "Tầng 1 trọng tâm xe ({$seatsStr}): Nệm hơi giảm xóc 99% triệt tiêu phản lực mặt đường, an toàn tối đa và thuận tiện lên xuống.";
            }
            // 5. EM BÉ & TRẺ NHỎ
            elseif ($isBaby) {
                $reasonTag = 'nguoi_gia';
                $score = '100% An Toàn Cho Bé';
                $chosenSeats = $this->selectPreferredSeatsFromPool($availF1, $availF2, ['A02', 'A03', 'A05'], $f1Pairs, $numPassengers);
                $seatsStr = implode(', ', $chosenSeats);
                $seatAdvice = "Tầng 1 an toàn cho bé ({$seatsStr}): Tuyệt đối không nguy cơ rơi ngã, điều hòa dịu nhẹ, thuận tiện chăm sóc bé.";
            }
            // 6. NGƯỜI LỚN TUỔI / ĐAU LƯNG
            elseif ($isElderly) {
                $reasonTag = 'nguoi_gia';
                $score = '99% An Toàn Người Già';
                $chosenSeats = $this->selectPreferredSeatsFromPool($availF1, $availF2, ['A01', 'A02', 'A03'], $f1Pairs, $numPassengers);
                $seatsStr = implode(', ', $chosenSeats);
                $seatAdvice = "Tầng 1 sát cửa & buồng lái ({$seatsStr}): Không phải leo cầu thang, sàn phẳng tuyệt đối an toàn, bác tài hỗ trợ chu đáo.";
            }
            // 7. CHÂN DÀI > 1m75
            elseif ($isTall) {
                $reasonTag = 'chan_dai';
                $score = '97% Thoáng Chân';
                $chosenSeats = $this->selectPreferredSeatsFromPool(array_merge($availF1, $availF2), [], ['A01', 'A03', 'A16', 'B01', 'B03'], $f1Pairs, $numPassengers);
                $seatsStr = implode(', ', $chosenSeats);
                $seatAdvice = "Khoang rộng rãi 185-190cm ({$seatsStr}): Hộc để chân mở giúp duỗi thẳng chân thoải mái không bị tê mỏi.";
            }
            // 8. CẦN YÊN TĨNH / KHÓ NGỦ
            elseif ($isQuiet) {
                $reasonTag = 'ngu_say';
                $score = '99% Tĩnh Lặng Ngủ Sâu';
                $chosenSeats = $this->selectPreferredSeatsFromPool($availF2, $availF1, ['B04', 'B05', 'B06', 'B07'], $f2Pairs, $numPassengers);
                $seatsStr = implode(', ', $chosenSeats);
                $seatAdvice = "Khoang tĩnh lặng Tầng 2 ({$seatsStr}): Rèm kéo kín 100% chắn sáng, cách xa tiếng còi buồng lái và tiếng động cơ.";
            }
            // 9. THÍCH NGẮM CẢNH / SỐNG ẢO (KHÔNG SAY XE)
            elseif ($isNgamCanh) {
                $reasonTag = 'ngu_say';
                $score = '98% View Panorama';
                $f2WindowPairs = [['B01', 'B03'], ['B04', 'B06'], ['B07', 'B09'], ['B10', 'B12']];
                $f2WindowSingles = ['B01', 'B03', 'B04', 'B06', 'B07', 'B09', 'B10', 'B12'];
                $chosenSeats = $this->selectPreferredSeatsFromPool($availF2, $availF1, $f2WindowSingles, $f2WindowPairs, $numPassengers);
                $seatsStr = implode(', ', $chosenSeats);
                $seatAdvice = "Tầng 2 cửa sổ góc rộng ({$seatsStr}): Tầm nhìn panorama 180 độ không bị dải phân cách chắn, bắt trọn cảnh sắc thiên nhiên.";
            }
            // 10. MANG NHIỀU HÀNH LÝ / LAPTOP
            elseif ($isLuggage) {
                $reasonTag = 'say_xe';
                $score = '96% Tiện Hành Lý';
                $chosenSeats = $this->selectPreferredSeatsFromPool($availF1, $availF2, ['A02', 'A05', 'A08'], $f1Pairs, $numPassengers);
                $seatsStr = implode(', ', $chosenSeats);
                $seatAdvice = "Tầng 1 hộc đồ rộng ({$seatsStr}): Balo laptop và vali đặt ngay trong tầm mắt, không phải xách nặng leo cầu thang.";
            }
            // 11. ĐI CÔNG TÁC / LÀM VIỆC ĐÊM
            elseif ($isBusiness) {
                $reasonTag = 'ngu_say';
                $score = '97% Tiện Nghi Công Tác';
                $chosenSeats = $this->selectPreferredSeatsFromPool($availF2, $availF1, ['B04', 'B05'], $f2Pairs, $numPassengers);
                $seatsStr = implode(', ', $chosenSeats);
                $seatAdvice = "Tầng 2 làm việc riêng tư ({$seatsStr}): Kéo rèm bật đèn đọc sách, cổng sạc nhanh Type-C 20W và Wifi 5G xuyên suốt.";
            }
            // 12. RIÊNG TƯ THUẦN TÚY
            elseif ($isRiengTu) {
                $reasonTag = 'ngu_say';
                $score = '99% Riêng Tư';
                $chosenSeats = $this->selectPreferredSeatsFromPool($availF2, $availF1, ['B04', 'B07', 'B02', 'B05'], $f2Pairs, $numPassengers);
                $seatsStr = implode(', ', $chosenSeats);
                $seatAdvice = "Tầng 2 rèm kín 100% ({$seatsStr}): Che chắn riêng tư chống nhìn trộm, cách biệt luồng người qua lại.";
            }
            // 13. CẶP ĐÔI / ĐOÀN >= 2 NGƯỜI
            elseif ($numPassengers >= 2) {
                $reasonTag = 'cap_doi';
                $score = $numPassengers === 2 ? '100% Liền Kề' : '98% Cụm Gia Đình';
                $chosenSeats = $this->pickOptimalSeats($availF1, $availF2, $numPassengers, $isSayXe, $isBaby, $isElderly);
                $seatAdvice = "AI gom cụm {$numPassengers} giường (" . implode(', ', $chosenSeats) . ") liền kề cùng tầng thuận tiện chăm sóc và trò chuyện suốt chặng đường.";
            }
            // MẶC ĐỊNH
            else {
                $chosenSeats = [($availF1[0] ?? ($availF2[0] ?? 'A02'))];
                $seatAdvice = "Vị trí giường êm ái, gần cửa gió điều hòa và cổng sạc Type-C siêu tốc.";
            }

            if ($isLowSeatsWarning) {
                $seatAdvice = "⚠️ Chuyến này chỉ còn đúng {$totalAvail} chỗ trống (không đủ cho {$numPassengers} người). Bạn hãy bấm vào chuyến kế tiếp bên dưới để cả đoàn đi chung nhé!";
                $score = '⚠️ Chỉ còn ' . $totalAvail . ' chỗ';
            }

            $isF2 = !empty($chosenSeats) && str_starts_with($chosenSeats[0], 'B');
            $baseF1 = (float) ($t->floor1_price ?? $t->base_price ?? $t->price ?? 150000);
            $baseF2 = (float) ($t->floor2_price ?: max(50000, $baseF1 - 10000));
            $displayPrice = $isF2 ? $baseF2 : $baseF1;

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
                'price' => (int) $displayPrice,
                'price_formatted' => number_format($displayPrice, 0, ',', '.') . 'đ',
                'deposit_price_formatted' => number_format(round($displayPrice * 0.3), 0, ',', '.') . 'đ',
                'bus_type' => $t->bus->bus_type ?? 'Limousine VIP',
                'license_plate' => $t->bus->license_plate ?? '43B-VIP',
                'available_count' => $totalAvail,
                'wants_seats' => true,
                'recommended_seats' => $chosenSeats,
                'vacant_seats' => array_slice(array_merge($availF1, $availF2), 0, 12),
                'ai_seat_advice' => $seatAdvice,
                'ai_score' => $score,
                'amenity_highlight' => $amenityHighlight,
                'book_url' => "/trips/{$t->id}?seats=" . implode(',', $chosenSeats) . "&reason={$reasonTag}",
            ];
        })->toArray();
    }

    /**
     * Tra cứu và phản hồi tình trạng vé/chuyến xe thời gian thực từ Database.
     */
    public function checkRouteAndTripAvailability(string $message, string $lower, $user): ?array
    {
        $isTripCheck = preg_match('/(còn vé|còn chuyến|có vé|có chuyến|còn ghế|còn chỗ|hôm nay còn|hôm nay có|hết vé|có xe không|chuyến nào còn|có chuyến|chuyến đi|xe đi|đặt vé đi|vé đi|muốn đặt vé|đặt vé)/ui', $lower);
        if (!$isTripCheck) {
            return null;
        }

        [$origin, $destination] = self::detectOriginAndDestination($message);
        if (!$destination) {
            return null;
        }

        $now = Carbon::now('Asia/Ho_Chi_Minh');
        $dtParsed = self::parseVietnameseDateAndTime($message);
        $targetDateStr = $dtParsed['date'];
        $targetDate = Carbon::parse($targetDateStr, 'Asia/Ho_Chi_Minh');
        $isToday = $targetDate->isToday();
        $isTomorrow = $targetDate->isTomorrow();
        $timePeriod = $dtParsed['time_period'];

        $routeFilter = function ($q) use ($origin, $destination) {
            $q->where('destination', 'like', "%{$destination}%");
            if ($origin) {
                $q->where('origin', 'like', "%{$origin}%");
            }
        };

        $tripsQuery = Trip::with(['route', 'bus', 'bookings.bookingSeats'])
            ->whereHas('route', $routeFilter)
            ->whereDate('departure_time', $targetDateStr);

        if ($isToday) {
            $tripsQuery->whereIn('status', ['OPEN_FOR_SALE', 'SCHEDULED', 'READY', 'BOARDING'])
                ->where('departure_time', '>', $now);
        } else {
            $tripsQuery->whereIn('status', ['OPEN_FOR_SALE', 'SCHEDULED', 'READY', 'BOARDING']);
        }

        if ($timePeriod === 'morning') {
            $tripsQuery->whereTime('departure_time', '>=', '05:00:00')->whereTime('departure_time', '<=', '11:59:59');
        } elseif ($timePeriod === 'afternoon') {
            $tripsQuery->whereTime('departure_time', '>=', '12:00:00')->whereTime('departure_time', '<=', '17:59:59');
        } elseif ($timePeriod === 'evening') {
            $tripsQuery->whereTime('departure_time', '>=', '18:00:00')->whereTime('departure_time', '<=', '23:59:59');
        }

        $availableTrips = $tripsQuery->orderBy('departure_time', 'asc')->get();

        $wantsSeat = self::wantsSeatRecommendation($message);

        if ($timePeriod !== 'all_day' && $availableTrips->isEmpty()) {
            $otherSameDayTrips = Trip::with(['route', 'bus', 'bookings.bookingSeats'])
                ->whereHas('route', $routeFilter)
                ->whereDate('departure_time', $targetDateStr)
                ->whereIn('status', ['OPEN_FOR_SALE', 'SCHEDULED', 'READY', 'BOARDING'])
                ->when($isToday, fn($q) => $q->where('departure_time', '>', $now))
                ->orderBy('departure_time', 'asc')
                ->get();

            if ($otherSameDayTrips->isNotEmpty()) {
                $timePeriodVn = match ($timePeriod) {
                    'morning' => 'buổi sáng',
                    'afternoon' => 'buổi chiều',
                    'evening' => 'buổi tối',
                    default => 'khung giờ này'
                };
                $dateLabel = $isTomorrow ? "ngày mai ({$targetDate->format('d/m/Y')})" : ($isToday ? "hôm nay ({$targetDate->format('d/m/Y')})" : "ngày {$targetDate->format('d/m/Y')}");
                $hoursList = $otherSameDayTrips->map(fn($t) => Carbon::parse($t->departure_time)->format('H:i'))->implode(', ');

                $reply = "Dạ tuyến **{$origin} ➔ {$destination}** vào {$timePeriodVn} {$dateLabel} hiện chưa có chuyến (hoặc đã hết vé) ạ. 🚌\n\n";
                $reply .= "Tuy nhiên, trong ngày hôm đó tuyến này vẫn còn các chuyến lúc: **{$hoursList}**.\n";
                $reply .= $wantsSeat
                    ? "Bạn bấm trực tiếp vào mã ghế màu đỏ hoặc nút '⚡ Tự Động Chọn Ghế Này Ngay' bên dưới để giữ chỗ nhé! 😊"
                    : "Anh/chị xem chi tiết các chuyến bên dưới, cần em tư vấn chọn ghế hay đặt vé chuyến nào cứ nhắn em nhé! 😊";

                return [
                    'reply' => $reply,
                    'suggestions' => ["Xem chuyến khác", "Chính sách cọc 30%"],
                    'trips' => $this->formatTripsForClient($otherSameDayTrips, [], '', 1, $wantsSeat),
                    'source' => 'gemini-realtime-availability-other-hours'
                ];
            }
        }

        if ($isToday && $availableTrips->isEmpty()) {
            $tomorrow = $now->copy()->addDay();
            $tomorrowTrips = Trip::with(['route', 'bus', 'bookings.bookingSeats'])
                ->whereHas('route', $routeFilter)
                ->whereDate('departure_time', $tomorrow->format('Y-m-d'))
                ->whereIn('status', ['OPEN_FOR_SALE', 'SCHEDULED', 'READY', 'BOARDING'])
                ->orderBy('departure_time', 'asc')
                ->get();

            $todayDateVn = $now->format('d/m');
            $tomorrowDateVn = $tomorrow->format('d/m/Y');
            $tomorrowDayOfWeek = match ($tomorrow->dayOfWeek) {
                0 => 'Chủ Nhật', 1 => 'Thứ Hai', 2 => 'Thứ Ba', 3 => 'Thứ Tư', 4 => 'Thứ Năm', 5 => 'Thứ Sáu', 6 => 'Thứ Bảy', default => 'Ngày mai'
            };

            $reply = "Dạ hôm nay (ngày {$todayDateVn}) vé tuyến **{$origin} ➔ {$destination}** bên em đều đã khởi hành hoặc hết vé rồi ạ. 🚌\n\n";

            if ($tomorrowTrips->isNotEmpty()) {
                $reply .= "Hiện tại bên em còn chuyến vào **ngày mai ({$tomorrowDayOfWeek}, ngày {$tomorrowDateVn})**:\n";
                $suggestions = [];
                foreach ($tomorrowTrips as $t) {
                    $tTime = Carbon::parse($t->departure_time)->format('H:i');
                    $priceFmt = number_format($t->floor1_price ?? $t->base_price ?? $t->price ?? 150000, 0, ',', '.') . 'đ';
                    $busName = $t->bus?->bus_type ?? 'Limousine VIP';
                    $reply .= "• ⏰ **{$tTime}** — {$busName} — Giá từ **{$priceFmt}**\n";
                    $suggestions[] = "Xem ghế chuyến {$tTime} ngày mai";
                }
                $reply .= $wantsSeat
                    ? "\nAnh/chị bấm trực tiếp vào mã ghế màu đỏ hoặc nút '⚡ Tự Động Chọn Ghế Này Ngay' bên dưới để giữ chỗ nhé! 😊"
                    : "\nAnh/chị muốn xem sơ đồ ghế hoặc đặt chuyến giờ nào để em hỗ trợ thêm ạ? 😊";
                $suggestions[] = "Chính sách cọc 30%";

                return [
                    'reply' => $reply,
                    'suggestions' => array_slice($suggestions, 0, 4),
                    'trips' => $this->formatTripsForClient($tomorrowTrips, [], '', 1, $wantsSeat),
                    'source' => 'gemini-realtime-availability'
                ];
            } else {
                $reply .= "Các chuyến tiếp theo hiện đang được cập nhật lịch chạy. Anh/chị vui lòng liên hệ tổng đài **1900 6067** để nhân viên hỗ trợ giữ vé nhé!";
                return [
                    'reply' => $reply,
                    'suggestions' => ["Đà Nẵng đi Huế", "Đà Nẵng đi Quy Nhơn", "Hotline 1900 6067"],
                    'trips' => [],
                    'source' => 'gemini-realtime-availability'
                ];
            }
        }

        if ($availableTrips->isNotEmpty()) {
            $dateLabel = $isTomorrow ? "ngày mai ({$targetDate->format('d/m/Y')})" : ($isToday ? "hôm nay ({$targetDate->format('d/m/Y')})" : "ngày {$targetDate->format('d/m/Y')}");
            $reply = "Dạ {$dateLabel} tuyến **{$origin} ➔ {$destination}** bên em đang có các chuyến mở bán như sau ạ: 🚌\n\n";

            $suggestions = [];
            foreach ($availableTrips as $t) {
                $tTime = Carbon::parse($t->departure_time)->format('H:i');
                $priceFmt = number_format($t->floor1_price ?? $t->base_price ?? $t->price ?? 150000, 0, ',', '.') . 'đ';
                $busName = $t->bus?->bus_type ?? 'Limousine VIP';
                $reply .= "• ⏰ **{$tTime}** — {$busName} — Giá từ **{$priceFmt}**\n";
                $suggestions[] = "Tư vấn chọn ghế chuyến {$tTime}";
            }
            $reply .= $wantsSeat
                ? "\nAnh/chị bấm trực tiếp vào mã ghế màu đỏ hoặc nút '⚡ Tự Động Chọn Ghế Này Ngay' bên dưới để giữ chỗ nhé! 😊"
                : "\nAnh/chị muốn em tư vấn chọn ghế hoặc kiểm tra chỗ trống của chuyến giờ nào không ạ? 😊";
            $suggestions[] = "Chính sách cọc 30%";

            return [
                'reply' => $reply,
                'suggestions' => array_slice($suggestions, 0, 4),
                'trips' => $this->formatTripsForClient($availableTrips, [], '', 1, $wantsSeat),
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
    public function formatTripsForClient($trips, array $overrideSeats = [], string $overrideAdvice = '', int $passengerCount = 1, bool $includeSeats = true): array
    {
        $f1Seats = ['A01', 'A02', 'A03', 'A04', 'A05', 'A06', 'A07', 'A08', 'A09', 'A10', 'A11', 'A12', 'A13', 'A14', 'A15', 'A16', 'A17', 'A18'];
        $f2Seats = ['B01', 'B02', 'B03', 'B04', 'B05', 'B06', 'B07', 'B08', 'B09', 'B10', 'B11', 'B12'];

        return $trips->map(function ($t) use ($f1Seats, $f2Seats, $overrideSeats, $overrideAdvice, $passengerCount, $includeSeats) {
            $depTime = Carbon::parse($t->departure_time);
            $occupied = $t->bookings
                ? $t->bookings->whereNotIn('payment_status', ['CANCELLED', 'REFUNDED'])->flatMap->bookingSeats->pluck('seat_number')->all()
                : [];

            $availF1 = array_values(array_diff($f1Seats, $occupied));
            $availF2 = array_values(array_diff($f2Seats, $occupied));
            $totalAvail = count($availF1) + count($availF2);

            $baseF1 = (float) ($t->floor1_price ?? $t->base_price ?? $t->price ?? 160000);
            $baseF2 = (float) ($t->floor2_price ?: max(50000, $baseF1 - 10000));

            if (!$includeSeats) {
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
                    'price' => (int) $baseF1,
                    'price_formatted' => number_format($baseF1, 0, ',', '.') . 'đ',
                    'floor2_price_formatted' => number_format($baseF2, 0, ',', '.') . 'đ',
                    'deposit_price_formatted' => number_format(round($baseF1 * 0.3), 0, ',', '.') . 'đ',
                    'available_count' => $totalAvail,
                    'bus_type' => $t->bus->bus_type ?? 'Limousine VIP',
                    'license_plate' => $t->bus->license_plate ?? '43B-VIP',
                    'recommended_seats' => [],
                    'vacant_seats' => [],
                    'ai_seat_advice' => '',
                    'ai_score' => null,
                    'wants_seats' => false,
                    'book_url' => "/trips/{$t->id}",
                ];
            }

            if (!empty($overrideSeats) && count($overrideSeats) >= $passengerCount) {
                $chosenSeats = $overrideSeats;
            } else {
                $chosenSeats = $this->pickOptimalSeats($availF1, $availF2, $passengerCount);
            }

            $isF2 = !empty($chosenSeats) && str_starts_with($chosenSeats[0], 'B');
            $displayPrice = $isF2 ? $baseF2 : $baseF1;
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
                'price' => (int) $displayPrice,
                'price_formatted' => number_format($displayPrice, 0, ',', '.') . 'đ',
                'deposit_price_formatted' => number_format(round($displayPrice * 0.3), 0, ',', '.') . 'đ',
                'available_count' => $totalAvail,
                'wants_seats' => true,
                'bus_type' => $t->bus->bus_type ?? 'Limousine VIP',
                'license_plate' => $t->bus->license_plate ?? '43B-VIP',
                'recommended_seats' => $chosenSeats,
                'vacant_seats' => array_slice(array_merge($availF1, $availF2), 0, 12),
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

        // 1. Điểm đi & Điểm đến + Ngày giờ bằng bộ phân tích thống nhất
        [$origin, $destination] = self::detectOriginAndDestination($message);
        $origin = $origin ?: 'Đà Nẵng';

        if (!$destination && preg_match('/(?:di|ve|den|toi|chuyen)\s+([a-zA-Z\s]+?)(?:\s+(?:khong|khong em|khong a|ngay|vao|luc|\?|$))/i', $unaccented, $mLoc)) {
            $loc = trim($mLoc[1]);
            if (strlen($loc) >= 2 && !in_array(strtolower($loc), ['dau', 'cho', 've', 'ghe', 'xe', 'nguoi', 'chuyen', 'noi'])) {
                $destination = ucwords($loc);
            }
        }

        // 2 & 3. Ngày đi & Khung giờ chuẩn xác (phân biệt Thứ 7 vs Chủ Nhật, không hardcode ngày test)
        $dtParsed = self::parseVietnameseDateAndTime($message);
        $date = $dtParsed['date'];
        $timePeriod = $dtParsed['time_period'];
        $specificTime = $dtParsed['specific_time'];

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
                . "  \"destination\": \"Tên chuẩn tỉnh/thành phố khớp với DB ('Quảng Trị', 'Thừa Thiên - Huế', 'Quảng Bình', 'Quy Nhơn', 'Buôn Ma Thuột', 'Đà Nẵng') hoặc null nếu khách chưa nói\",\n"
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
                'gemini-3.1-flash-lite-preview',
                'gemini-2.5-flash',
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
                            if (!empty($parsed['origin']))
                                $ruleIntent['origin'] = $parsed['origin'];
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
                'suggestions' => ['Gửi xe máy Đà Nẵng đi Huế', 'Gửi xe máy đi Quảng Trị', 'Gửi xe máy đi Quy Nhơn', 'Hotline gửi hàng 1900 6067'],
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
                    'suggestions' => ["Chốt ghế {$seatStr} chuyến {$depBestTime}", "Đặt chuyến ngày " . $nextDate->format('d/m'), "Hotline 1900 6067"],
                    'trips' => $this->formatTripsForClient($nextTrips->take(2), $chosenSeats, $advice, $numPassengers),
                    'source' => 'seat-physics-honest-next-day'
                ];
            }

            // Tuyến không có chuyến nào trong DB
            return [
                'reply' => "{$contradictionPrefix}Dạ hiện tại nhà xe Kiến Trúc chưa có chuyến xe chạy đến **{$destination}** ạ. Nhà xe hiện đang phục vụ các tuyến cố định 2 chiều từ Đà Nẵng đi: **Huế, Quảng Trị (Đông Hà), Quảng Bình (Đồng Hới), Quy Nhơn, Buôn Ma Thuột**. Bạn có muốn tìm chuyến đến các điểm này không ạ? 😊",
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
    /**
     * Tách biệt rõ ràng: Tra cứu thông tin mã vé KT-... vs Hủy vé (chỉ hủy khi có từ khóa hủy rõ ràng).
     */
    public function handleCancellationInquiry(string $message, string $lower, $user): ?array
    {
        $hasTicketCode = (bool) preg_match('/KT-[A-Z0-9]{4,10}/i', $message, $mTicketLookup);
        $isCancelKeyword = (bool) preg_match('/(hủy vé|trả vé|hủy chuyến đã đặt|hoàn cọc|hủy cọc|hủy mã vé|hủy giúp anh vé|hủy giúp chị vé|hủy vé tối nay|muốn hủy vé|xin hủy vé)/ui', $lower);

        // Nếu khách CHỈ nhắn mã vé KT-... để tra cứu giờ xe chạy (KHÔNG có từ khóa hủy vé) -> Tra cứu lịch trình vé!
        if ($hasTicketCode && !$isCancelKeyword) {
            $code = strtoupper($mTicketLookup[0]);
            $booking = Booking::with(['trip.route', 'trip.bus', 'bookingSeats'])
                ->where('booking_code', $code)
                ->first();

            if (!$booking) {
                return [
                    'reply' => "Dạ em đã tra cứu trên hệ thống nhưng chưa tìm thấy vé mã **#{$code}** ạ. Anh/chị kiểm tra lại giúp em đúng 6 ký tự mã vé hoặc gọi tổng đài **1900 6067** để được kiểm tra ngay nhé!",
                    'suggestions' => ['Hotline 1900 6067', 'Đến mục Vé Của Tôi'],
                    'trips' => [],
                    'source' => 'ticket-lookup-not-found',
                ];
            }

            $depTime = $booking->trip?->departure_time
                ? Carbon::parse($booking->trip->departure_time)->format('H:i \n\g\à\y d/m/Y')
                : 'Đang cập nhật';
            $routeName = $booking->trip?->route?->name ?? 'Tuyến xe Nhà xe Kiến Trúc';
            $seats = $booking->bookingSeats->pluck('seat_number')->implode(', ') ?: ($booking->total_seats . ' chỗ');
            $plate = $booking->trip?->bus?->license_plate ?? 'Đang xếp xe';
            $statusVn = match ($booking->payment_status) {
                'PAID' => '✅ Đã thanh toán 100%',
                'DEPOSIT_PAID', 'PARTIALLY_PAID' => '✅ Đã cọc 30% (Đã giữ chỗ)',
                'CANCELLED', 'REFUNDED' => '❌ Đã hủy / Hoàn tiền',
                default => '⏳ Chờ thanh toán (Giữ chỗ tạm 5 phút)',
            };

            return [
                'reply' => "🎫 **THÔNG TIN VÉ #{$code}:**\n"
                    . "• **Tuyến:** {$routeName}\n"
                    . "• **Khởi hành:** **{$depTime}** (Xe BKS: `{$plate}`)\n"
                    . "• **Vị trí giường:** **{$seats}**\n"
                    . "• **Trạng thái:** {$statusVn}\n\n"
                    . "Anh/chị vui lòng có mặt trước giờ chạy 15 phút hoặc bấm bên dưới để xem chi tiết vé nhé!",
                'suggestions' => ["Đến mục Vé Của Tôi", "Hotline 1900 6067", "Chính sách hủy vé"],
                'trips' => [],
                'action' => [
                    'type' => 'view_payment_detail',
                    'title' => "🎫 Xem Chi Tiết Vé #{$code} ➔",
                    'url' => "/booking/{$code}/payment",
                ],
                'source' => 'ticket-lookup-success',
            ];
        }

        if (!$isCancelKeyword) {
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

        if (!$booking && preg_match('/KT-[A-Z0-9]{4,10}/i', $message, $mCode)) {
            $booking = Booking::with(['trip.route', 'bookingSeats'])
                ->where('booking_code', strtoupper($mCode[0]))
                ->first();
        }

        if (!$booking && preg_match('/(0[35789]\d{8})/', $message, $mPhone)) {
            $booking = Booking::with(['trip.route', 'bookingSeats'])
                ->where('customer_phone', $mPhone[1])
                ->whereIn('payment_status', ['PAID', 'DEPOSIT_PAID', 'PARTIALLY_PAID'])
                ->whereNotIn('checkin_status', ['CANCELLED', 'REFUNDED'])
                ->latest('id')
                ->first();
        }

        if (!$booking) {
            return [
                'reply' => "Dạ em đã kiểm tra trên hệ thống, hiện tại bạn chưa có vé xe nào đang ở trạng thái thanh toán hoặc đặt cọc cần hủy ạ. Nếu bạn vừa thay đổi kế hoạch tìm chuyến, em đã hủy tìm kiếm cũ cho mình rồi nhé!",
                'suggestions' => ["Tôi muốn đi Quảng Trị", "Đà Nẵng đi Quy Nhơn", "Xem lịch trình"],
                'trips' => [],
                'source' => 'cancellation-customer-care'
            ];
        }

        $depTime = Carbon::parse($booking->trip?->departure_time);
        $depTimeHour = $depTime->format('H\h') . ($depTime->format('i') !== '00' ? $depTime->format('i') : '');
        $routeName = $booking->trip?->route?->name ?? 'Đà Nẵng – Quy Nhơn';
        $routeName = str_replace(['⇄', '->', '➔'], '–', $routeName);
        $code = $booking->booking_code;

        $reply = "Dạ em đã chuẩn bị sẵn thủ tục hủy cho vé **#{$code}** ({$routeName}, lúc {$depTimeHour}) rồi ạ. Anh/chị bấm vào nút bên dưới để xác nhận hủy vé và nhận tiền hoàn cọc theo quy định nhé!";

        return [
            'reply' => $reply,
            'suggestions' => ["Xác nhận hủy vé #{$code}", "Đến mục Vé Của Tôi", "Hotline 1900 6067"],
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
     * Nạp dữ liệu sống thực tế từ Database (không truy vấn cột is_active không tồn tại trên routes).
     */
    private function buildBusHubContext(): array
    {
        try {
            $routes = Route::whereHas('trips', function ($q) {
                $q->whereDate('departure_time', '>=', Carbon::today('Asia/Ho_Chi_Minh'))
                    ->whereIn('status', ['SCHEDULED', 'OPEN_FOR_SALE', 'READY', 'BOARDING', 'IN_TRANSIT']);
            })
                ->with(['stops' => fn($sq) => $sq->orderBy('stop_order', 'asc')])
                ->get();

            $trips = Trip::with(['route', 'bus'])
                ->whereDate('departure_time', '>=', Carbon::today('Asia/Ho_Chi_Minh'))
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
        } catch (\Throwable $e) {
            Log::warning("[BUSHUB_CONTEXT_ERR] " . $e->getMessage());
            return [];
        }
    }
}
