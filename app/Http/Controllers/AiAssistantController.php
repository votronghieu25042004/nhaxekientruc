<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Trip;
use App\Models\Route;
use App\Models\Booking;
use App\Models\User;
use App\Models\CancellationPolicy;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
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
     * Lấy danh sách GEMINI_API_KEY (hỗ trợ nhiều key cách nhau dấu phẩy hoặc GEMINI_API_KEY_BACKUP để tự xoay vòng khi 429).
     */
    private function getGeminiApiKeys(): array
    {
        $rawList = [];
        if (file_exists(base_path('.env'))) {
            $lines = file(base_path('.env'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            foreach ($lines as $line) {
                $trimmed = trim($line);
                if (str_starts_with($trimmed, 'GEMINI_API_KEY=') || str_starts_with($trimmed, 'GEMINI_API_KEY_BACKUP=') || str_starts_with($trimmed, 'GEMINI_API_KEYS=')) {
                    [, $val] = explode('=', $trimmed, 2);
                    $rawList[] = trim($val, "\"' \t\r\n");
                }
            }
        }
        foreach ([
            config('services.gemini.key'),
            $_ENV['GEMINI_API_KEY'] ?? null,
            $_ENV['GEMINI_API_KEY_BACKUP'] ?? null,
            $_ENV['GEMINI_API_KEYS'] ?? null,
            getenv('GEMINI_API_KEY') ?: null,
            getenv('GEMINI_API_KEY_BACKUP') ?: null,
        ] as $envVal) {
            if (!empty($envVal)) {
                $rawList[] = (string) $envVal;
            }
        }

        $keys = [];
        foreach ($rawList as $chunk) {
            foreach (preg_split('/[\s,;]+/', trim((string) $chunk)) ?: [] as $k) {
                $k = trim($k, "\"' \t\r\n");
                if (strlen($k) >= 20 && !in_array($k, $keys, true)) {
                    $keys[] = $k;
                }
            }
        }
        return $keys;
    }

    /**
     * Lấy GEMINI_API_KEY chuẩn trên cả Local (.env) lẫn Render (Environment Variables).
     */
    private function getGeminiApiKey(): ?string
    {
        $keys = $this->getGeminiApiKeys();
        return $keys[0] ?? null;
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

        if (preg_match('/\bngay\s+(\d{1,2})(?:\s*\/\s*(\d{1,2}))?(?:\s*\/\s*(\d{4}))?\b/i', $unaccented, $mDate) || preg_match('/\b(\d{1,2})\s*\/\s*(\d{1,2})(?:\s*\/\s*(\d{4}))?\b/', $unaccented, $mDate)) {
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
        $excludedPeriods = [
            'morning' => false,
            'afternoon' => false,
            'evening' => false,
        ];

        // Bắt các phủ định khung giờ trước (VD: "không đi buổi sáng", "k đi buổi tối")
        if (preg_match_all('/\b(?:khong|k|ko|tranh|so|ngai|bo)\s+(?:muon\s+)?(?:di\s+)?(?:chuyen\s+)?(?:buoi\s+)?(sang|chieu|trua|toi|dem|khuya)\b/i', $unaccented, $negMatches)) {
            foreach ($negMatches[1] as $negP) {
                $negP = strtolower($negP);
                if ($negP === 'sang')
                    $excludedPeriods['morning'] = true;
                elseif (in_array($negP, ['chieu', 'trua']))
                    $excludedPeriods['afternoon'] = true;
                else
                    $excludedPeriods['evening'] = true;
            }
        }

        // Xóa cụm phủ định trước khi bắt khung giờ mong muốn để không hiểu nhầm "không đi buổi sáng" thành "muốn đi buổi sáng"
        $positiveTimeText = preg_replace('/\b(?:khong|k|ko|tranh|so|ngai|bo)\s+(?:muon\s+)?(?:di\s+)?(?:chuyen\s+)?(?:buoi\s+)?(?:sang|chieu|trua|toi|dem|khuya)\b/i', ' ', $unaccented);

        $matchedHourMin = null;
        if (preg_match('/\b(\d{1,2})\s*(?:h|:|gio)\s*(\d{2})?\b/i', $positiveTimeText, $mTime)) {
            $matchedHourMin = [(int) $mTime[1], !empty($mTime[2]) ? $mTime[2] : '00'];
        } elseif (preg_match('/\bchuyen(?:\s+luc)?\s+(\d{1,2})\b(?!\s*\/\s*\d)/i', $positiveTimeText, $mTime)) {
            $candH = (int) $mTime[1];
            if ($candH >= 5 && $candH <= 23) {
                $matchedHourMin = [$candH, '00'];
            }
        }

        if ($matchedHourMin !== null) {
            [$h, $min] = $matchedHourMin;
            if ($h >= 0 && $h <= 23 && (int) $min >= 0 && (int) $min <= 59) {
                $specificTime = sprintf('%02d:%02d', $h, $min);
                $hasTime = true;
                if ($h >= 5 && $h < 11) {
                    $timePeriod = 'morning';
                } elseif ($h >= 11 && $h <= 17) {
                    $timePeriod = 'afternoon';
                } else {
                    $timePeriod = 'evening';
                }
            }
        } elseif (preg_match('/\b(buoi sang|sang som|sang mai|sang nay|\bsang\b)\b/i', $positiveTimeText)) {
            $timePeriod = 'morning';
            $hasTime = true;
        } elseif (preg_match('/\b(buoi chieu|chieu mai|chieu nay|buoi trua|trua nay|trua mai|\btrua\b|\bchieu\b)\b/i', $positiveTimeText)) {
            $timePeriod = 'afternoon';
            $hasTime = true;
        } elseif (preg_match('/\b(buoi toi|toi mai|toi nay|chuyen toi|chieu toi|ban dem|buoi dem|nua dem|\bdem\b|\bkhuya\b)\b/i', $positiveTimeText)) {
            $timePeriod = 'evening';
            $hasTime = true;
        }

        return [
            'date' => $date,
            'has_date' => $hasExplicitDate,
            'time_period' => $timePeriod,
            'specific_time' => $specificTime,
            'has_time' => $hasTime,
            'excluded_periods' => $excludedPeriods,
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
            'Đà Nẵng' => '/\b(da nang|danang|da nag|da nan|da nagn|da ngang|da nagh|dn|dng|ben xe trung tam da nang|566 nui thanh|hai chau|thanh khe|lien chieu|cam le|son tra|ngu hanh son)\b/i',
            'Thừa Thiên - Huế' => '/\b(thua thien(?:\s*-?\s*hue)?|tt\s*hue|tthue|hue|hues|heue|phu bai|lang co|an cuu|co do hue)\b/i',
            'Quảng Trị' => '/\b(quang\s*(?:tri|trai|ti|trii|chi|tro|tru|tr|trich|trj|tre)|quan\s*(?:tri|trai|ti)|quag\s*tri|qang\s*tri|quangtri|qtri|dong\s*ha|dongha|hai\s*lang|vinh\s*linh|gio\s*linh|cam\s*lo|trieu\s*phong)\b/i',
            'Quảng Bình' => '/\b(quang\s*(?:binh|bin|bih|bnh|bing|vinh|bjnh|binhh)|quan\s*(?:binh|bin)|quag\s*binh|qang\s*binh|quangbinh|qbinh|dong\s*hoi|donghoi|ba\s*don|le\s*thuy|bo\s*trach|phong\s*nha)\b/i',
            'Quy Nhơn' => '/\b(qu[yi]\s*(?:nhon|nho|nhn|nhong|nhom|nhown|nhonh)|qu[yi]nhon|qnhon|binh\s*(?:dinh|din|djnh)|binhdinh|an\s*nhon|phu\s*tai|tuy\s*phuoc)\b/i',
            'Buôn Ma Thuột' => '/\b(buon\s*m[ae]\s*(?:thuot|thuoc|thuat|thout|thuok|thot|thut)|buon\s*m[ae]|buonmathuot|buonmethuot|ban\s*m[ae](?:\s*thuot)?|dak\s*lak|dac\s*lac|dac\s*lak|dak\s*lac|daklak|daclac|daklac|bmt|tay\s*nguyen)\b/i',
        ];

        $externalHubs = [
            'TP. Hồ Chí Minh' => '/\b(tp\.?\s*hcm|tphcm|hcm|ho chi minh|sai gon|saigon|sgn)\b/i',
            'Hà Nội' => '/\b(ha noi|hanoi|my dinh|giap bat|nuoc ngam)\b/i',
            'Đà Lạt' => '/\b(da lat|dalat|lam dong|bao loc)\b/i',
            'Nha Trang' => '/\b(nha trang|nhatrang|khanh hoa)\b/i',
            'Quảng Nam' => '/\b(quang nam|quangnam|tam ky|hoi an)\b/i',
            'Quảng Ngãi' => '/\b(quang ngai|quangngai|dung quat)\b/i',
            'Kon Tum' => '/\b(kon tum|kontum)\b/i',
            'Đắk Nông' => '/\b(dak nong|dac nong|gia nghia)\b/i',
            'Hải Phòng' => '/\b(hai phong|haiphong)\b/i',
            'Cần Thơ' => '/\b(can tho|cantho)\b/i',
            'Vũng Tàu' => '/\b(vung tau|vungtau)\b/i',
            'Nghệ An' => '/\b(nghe an|\bvinh\b)\b/i',
            'Thanh Hóa' => '/\b(thanh hoa|thanhhoa)\b/i',
            'Hà Tĩnh' => '/\b(ha tinh|hatinh)\b/i',
            'Phú Yên' => '/\b(phu yen|phuyen|tuy hoa)\b/i',
            'Gia Lai' => '/\b(gia lai|gialai|pleiku)\b/i',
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

        // Fuzzy matching (Levenshtein) chống gõ trượt phím/sai chính tả địa danh (VD: "quang try", "quag bnh", "qui nhorn", "buon me thout", "da nag")
        // Chỉ khớp khi vị trí chưa trùng mention nào ở trên và KHÔNG trùng với tỉnh ngoài hệ thống (như Quảng Nam, Quảng Ngãi, Đà Lạt...)
        $fuzzyTargets = [
            'Đà Nẵng' => ['da nang'],
            'Thừa Thiên - Huế' => ['thua thien', 'thua thien hue'],
            'Quảng Trị' => ['quang tri', 'dong ha'],
            'Quảng Bình' => ['quang binh', 'dong hoi'],
            'Quy Nhơn' => ['quy nhon', 'binh dinh'],
            'Buôn Ma Thuột' => ['buon ma thuot', 'buon me thuot', 'dak lak'],
        ];
        $externalFuzzyGuard = ['da lat', 'ha noi', 'sai gon', 'nha trang', 'quang nam', 'quang ngai', 'gia lai', 'phu yen', 'ha tinh', 'nghe an', 'kon tum', 'dak nong', 'can tho', 'vung tau', 'hai phong', 'thanh hoa', 'my tho', 'nam dinh'];
        if (preg_match_all('/\b(?:tu|xuat phat tu|di|ra|ve|den|toi|vao|len|xuong)\s+([a-z]{2,12}(?:\s+[a-z]{2,12}){1,2})\b/i', $unacc, $mFuz, PREG_OFFSET_CAPTURE)) {
            $nonLocWords = ['ngay', 'mai', 'hom', 'nay', 'kia', 'tuan', 'sau', 'sang', 'chieu', 'toi', 'dem', 'trua', 'chuyen', 'xe', 've', 'ghe', 'tang', 'mot', 'minh', 'nguoi', 'hai', 'ba', 'bon', 'ben', 'tram', 'dau', 'day', 'nay', 'kia', 'luon', 'nhe', 'nha', 'cho', 'tui', 'ban', 'cung', 'voi', 'tai', 'khong', 'co', 'duoc', 'thu'];
            foreach ($mFuz[1] as $candMatch) {
                $candRaw = strtolower(trim($candMatch[0]));
                $candPos = (int) $candMatch[1];
                // Loại bỏ các từ thừa ngày/người ở cuối cụm (VD "quang tray ngay" -> "quang tray")
                $candTokens = preg_split('/\s+/', $candRaw) ?: [];
                while (count($candTokens) > 1 && in_array(end($candTokens), $nonLocWords, true)) {
                    array_pop($candTokens);
                }
                if (count($candTokens) < 2) {
                    continue;
                }
                $candPhrase = implode(' ', $candTokens);
                $candLen = strlen($candPhrase);
                if ($candLen < 6) {
                    continue;
                }
                // Bỏ qua nếu vị trí này đã có mention khớp chính xác rồi
                $overlapsExisting = false;
                foreach ($mentions as $ex) {
                    if ($candPos < ($ex['pos'] + $ex['len']) && ($candPos + $candLen) > $ex['pos']) {
                        $overlapsExisting = true;
                        break;
                    }
                }
                if ($overlapsExisting) {
                    continue;
                }
                // Tránh nhầm với tỉnh ngoài hệ thống (như Quảng Nam, Quảng Ngãi, Đà Lạt...)
                $tooCloseToExternal = false;
                foreach ($externalFuzzyGuard as $extWord) {
                    if (levenshtein($candPhrase, $extWord) <= 1) {
                        $tooCloseToExternal = true;
                        break;
                    }
                }
                if ($tooCloseToExternal) {
                    continue;
                }
                $bestStd = null;
                $bestDist = 99;
                foreach ($fuzzyTargets as $stdName => $canonList) {
                    foreach ($canonList as $canon) {
                        $maxAllowed = strlen($canon) >= 9 ? 2 : 1;
                        $d = levenshtein($candPhrase, $canon);
                        if ($d <= $maxAllowed && $d < $bestDist) {
                            $bestDist = $d;
                            $bestStd = $stdName;
                        }
                    }
                }
                if ($bestStd !== null) {
                    $alreadyNamed = collect($mentions)->contains(fn($x) => $x['name'] === $bestStd);
                    if (!$alreadyNamed) {
                        $mentions[] = [
                            'name' => $bestStd,
                            'pos' => $candPos,
                            'len' => $candLen,
                            'is_external' => false,
                        ];
                    }
                }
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
            foreach ($mentions as $idx => $loc) {
                $before = substr($unacc, max(0, $loc['pos'] - 25), min(25, $loc['pos']));
                if (preg_match('/\b(tu|xuat phat tu|xuat phat o|bat dau tu|bat dau o|don o|don tai|di tu)\s*$/i', $before)) {
                    $fromMention = $loc;
                } elseif (preg_match('/\b(di|den|toi|ve|ra|vao|xuong|len|qua)\s*$/i', $before)) {
                    // Nếu "đi <Nơi 1> <Nơi 2>" (VD: "đi đà nẵng quảng trị") thì <Nơi 1> là điểm đi chứ không phải điểm đến
                    $nextLoc = $mentions[$idx + 1] ?? null;
                    $isRoutePairPrefix = ($idx === 0 && $nextLoc !== null && !preg_match('/\b(den|toi|ve)\s*$/i', $before));
                    if (!$isRoutePairPrefix) {
                        $toMention = $loc;
                    }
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

        if (!empty($memory['is_seat_change_request']) || !empty($memory['auto_pick_seat'])) {
            return true;
        }

        // Nhắc trực tiếp mã ghế (A05, B02...) hoặc hỏi chi tiết ghế/sơ đồ/tầng khi đã có tuyến
        if (preg_match('/\b([AB]\d{2})\b/i', $unaccented)) {
            return true;
        }
        if (!empty($memory['requested_seats']) && (!empty($memory['current_destination']) || !empty($memory['origin_explicit']))) {
            return true;
        }
        if (preg_match('/\b(ghe|giuong|cho ngoi|so do|tang 1|tang 2|tang duoi|tang tren|canh cua|sat cua|cua so|giua xe|dau xe|cuoi xe|cho nao|vi tri|chon giup|tu chon ghe|xem so do|goi y ghe|tu van ghe|chon ghe|chot ghe|giu ghe|ghe trong|con ghe|ngoi gan|canh nhau|sat nhau|gan nhau|ngoi xa|xa nhau|tach nhau|tach ra|ngoi tach|khong ngoi gan|khong ngoi canh|moi nguoi 1 goc)\b/i', $unaccented)) {
            return !empty($memory['current_destination']) || !empty($memory['origin_explicit']);
        }
        // Chỉ tự động bật gợi ý/mở ghế khi ĐÃ ĐỦ thông tin cốt lõi (tuyến, ngày/giờ, số người, đón/trả) VÀ ĐÃ hỏi xong lưu ý
        if (!empty($memory['has_all_core_trip_info']) && !empty($memory['has_care_note_answered'])) {
            return true;
        }

        // Nêu nhu cầu thể trạng / đoàn nhiều người / ưu tiên giá rẻ nhất kèm thông tin chuyến
        if (
            !empty($memory['has_special_care_pref'])
            && !empty($memory['origin_explicit'])
            && !empty($memory['has_date'])
            && !empty($memory['has_passenger_count'])
        ) {
            return true;
        }

        if (preg_match('/\b(say xe|say tau|chong mat|buon non|tien dinh|rieng tu|rem che|kin dao|nguoi gia|lon tuoi|cao tuoi|ong ba|ba cua toi|ba cua tui|ba noi|ba ngoai|ong noi|ong ngoai|em be|tre em|tre nho|mang thai|co bau|ba bau|thai phu|chan dai|yen tinh|kho ngu|vali to|re nhat|gia re|gia thap|tiet kiem|it tien)\b/i', $unaccented)
            || self::hasElderlyIndicator($message, $unaccented)) {
            return !empty($memory['has_date']) && !empty($memory['origin_explicit']);
        }

        if (preg_match('/\b(\d+\s*(ghe|cho)|hai\s*(ghe|cho)|ba\s*(ghe|cho)|bon\s*(ghe|cho)|cap doi|vo chong|gia dinh)\b/i', $unaccented)) {
            return true;
        }

        // Nếu trong lịch sử trước đó khách đã đề cập thể trạng say xe / riêng tư / ngồi xa nhau / giá rẻ VÀ câu hiện tại đang hỏi chuyến
        if (
            (!empty($memory['has_motion_sickness']) || !empty($memory['is_elderly']) || !empty($memory['is_baby']) || !empty($memory['is_rieng_tu']) || !empty($memory['wants_apart']) || !empty($memory['is_cheapest']) || !empty($memory['is_window_preferred']))
            && preg_match('/\b(dat ve|chuyen|xe|ve|di|tang|chot|da nang|hue|quang tri|quang binh|quy nhon|buon ma thuot|tu)\b/i', $unaccented)
        ) {
            return true;
        }

        return false;
    }

    /**
     * Nhận diện hành khách đi cùng người lớn tuổi (ông, bà, cụ, bố/mẹ già, đau lưng...) cả có dấu và "tui/tôi" không nhầm với số đếm "ba vé".
     */
    private static function hasElderlyIndicator(string $rawText, string $unaccentedText = ''): bool
    {
        $unacc = $unaccentedText !== '' ? $unaccentedText : self::stripVN($rawText);
        if (preg_match('/(?<!\p{L})(?:người già|lớn tuổi|cao tuổi|ông bà|ba mẹ già|bố mẹ già|mẹ già|bố già|đau lưng|thoát vị|đau khớp|chân yếu|khó đi lại|bà\s*(?:của\s*)?(?:tôi|tui|mình|em|anh|chị|con|cháu)|ông\s*(?:của\s*)?(?:tôi|tui|mình|em|anh|chị|con|cháu)|(?:và|đi\s*(?:cùng|với)|cùng|với|cho|đưa|chở|kèm)\s+(?:bà|ông|cụ)|(?:bà|ông)\s+(?:nội|ngoại|già|cụ|lớn tuổi)|cụ\s+(?:ông|bà))(?!\p{L})/ui', $rawText)) {
            return true;
        }
        return (bool) preg_match('/\b(nguoi gia|lon tuoi|cao tuoi|ong ba|ba me gia|bo me gia|me gia|bo gia|dau lung|thoat vi|dau khop|chan yeu|kho di lai|ba cua toi|ba cua tui|ba noi|ba ngoai|ong cua toi|ong cua tui|ong noi|ong ngoai|cu ong|cu ba)\b/i', $unacc);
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

        if (str_contains($unacc, 'hue') || str_contains($unacc, 'thua thien'))
            return 'Huế';
        if (str_contains($unacc, 'quang tri') || str_contains($unacc, 'dong ha'))
            return 'Quảng Trị';
        if (str_contains($unacc, 'quang binh') || str_contains($unacc, 'dong hoi'))
            return 'Quảng Bình';
        if (str_contains($unacc, 'quy nhon') || str_contains($unacc, 'binh dinh'))
            return 'Quy Nhơn';
        if (str_contains($unacc, 'buon ma thuot') || str_contains($unacc, 'dak lak') || str_contains($unacc, 'daklak') || str_contains($unacc, 'bmt'))
            return 'Buôn Ma Thuột';
        if (str_contains($unacc, 'da nang'))
            return 'Đà Nẵng';

        return $clean;
    }

    /**
     * Nhận diện khách đi 2 người theo CẤU TRÚC NGỮ PHÁP tiếng Việt + từ khóa chỉ định,
     * tránh lệ thuộc vào danh sách cứng từng danh từ ("con", "anh họ", "dì", "sếp", tên riêng...).
     */
    private static function hasTwoPersonCompanionPhrase(string $txt, string $txtUnacc): bool
    {
        if (preg_match('/\b(2\s*(?:nguoi|ve|ghe|cho|ban|khach|bo\s*con|cha\s*con|me\s*con|vo\s*chong|ba\s*chau|ong\s*chau|anh\s*em|chi\s*em|me\s*va\s*be|bo\s*va\s*be)|hai\s*(?:nguoi|ve|ghe|cho|ban|khach|bo\s*con|cha\s*con|me\s*con|vo\s*chong|ba\s*chau|ong\s*chau|anh\s*em|chi\s*em)|cap\s*doi|vo\s*chong)\b/i', $txtUnacc)) {
            return true;
        }

        // 1. Nhóm danh từ gia đình / đi cùng chắc chắn (có dấu & không dấu)
        $childOrFamilyAccented = '(?:bạn\s*gái|bạn\s*trai|người\s*yêu|vợ|chồng|con(?:\s+(?:trai|gái|nhỏ|đầu|út|tui|tôi|mình|em|của\s*(?:tôi|tui|mình|em)))?|em\s*bé|trẻ\s*em|trẻ\s*nhỏ|bé\s*con|bố(?:\s+(?:tôi|tui|em))?|mẹ(?:\s+(?:tôi|tui|em))?|ba(?:\s+(?:tôi|tui|em|nội|ngoại|của\s*(?:tôi|tui|mình|em)))?|má(?:\s+(?:tôi|tui|em))?|bà(?:\s+(?:nội|ngoại|của\s*(?:tôi|tui|mình|em)|tôi|tui))?|ông(?:\s+(?:nội|ngoại|của\s*(?:tôi|tui|mình|em)|tôi|tui))?|anh(?:\s+(?:trai|họ|rể))?|chị(?:\s+(?:gái|dâu|họ))?|em(?:\s+(?:trai|gái|họ|út))?|cô(?:\s+(?:gái|ruột|họ|giáo))?|dì|chú|bác|cậu|mợ|thím|cháu|đồng\s*nghiệp|sếp|hàng\s*xóm|người\s*nhà|người\s*thân|bạn(?:\s+(?:thân|tôi|tui|mình|em|của\s*(?:tôi|tui|mình|em))))';
        if (preg_match('/(?:đi\s+(?:cùng|với|thêm)|cùng(?:\s+với)?|với|kèm(?:\s+theo)?|thêm|có\s+thêm|đưa|chở|dẫn|rủ)\s+(?:với\s+|thêm\s+)?(?:1\s+|một\s+|đứa\s+|bé\s+|thằng\s+|nhỏ\s+)?' . $childOrFamilyAccented . '(?![\p{L}\p{N}])/ui', $txt)) {
            return true;
        }
        if (preg_match('/(?:tôi|tui|mình|em)\s+(?:với|và|cùng)\s+(?:1\s+|một\s+|đứa\s+|bé\s+|thằng\s+|nhỏ\s+)?' . $childOrFamilyAccented . '(?![\p{L}\p{N}])/ui', $txt)
            || preg_match('/\b' . $childOrFamilyAccented . '\s+(?:đi\s+(?:cùng|chung|với)|cùng\s+đi|theo\s+cùng)\b/ui', $txt)) {
            return true;
        }

        // 2. Bộ bắt cấu trúc tổng quát ("đi cùng <ai đó>", "đi với <ai đó>", "chở/đưa/rủ <ai đó> đi"):
        // Chỉ cần KHÔNG rơi vào danh từ phi-con-người (giờ/xe/chuyến/giá/vé/hành lý/thú cưng...)
        $nonPersonHeadRegex = '/^(ai|nhau|gi|chi|sao|nao|khong|dau|a|ah|oi|nhe|nha|ha|uh|vay|the|la|ma|nhung|de|cho|duoc|toi|tui|minh|rieng|mot\s*minh|1\s*minh|ngay|gio|buoi|sang|trua|chieu|dem|khuya|hom|tuan|thang|nam|tuyen|chuyen|xe|ben|tram|diem|duong|lo\s*trinh|lich|gia|tien|ve|ghe|giuong|tang|day|rem|cua|cho|hanh\s*ly|vali|tui|do|hang|thung|xe\s*may|thu\s*cung|meo|voucher|uu\s*dai|khuyen\s*mai|dieu\s*kien|muc|goi|dich\s*vu|cach|toc\s*do|luc|thoi\s*diem|kieu|loai|ten|so|sdt|email|hai|ba|bon|sau|\d)\b/i';
        $structuralMatches = [];
        if (preg_match_all('/\b(?:di\s+(?:cung|voi|chung\s+voi|them|ke\s+voi)|cung\s+voi|di\s+cung\s+voi)\s+(?<target>[a-z0-9\s]{1,35})/i', $txtUnacc, $mStruct)) {
            $structuralMatches = array_merge($structuralMatches, $mStruct['target']);
        }
        if (preg_match_all('/\b(?:co\s+them|ru\s+them|kem\s+theo|dua|cho|dan)\s+(?:them\s+)?(?<target>[a-z0-9\s]{1,35})\s+(?:di(?:\s+(?:cung|chung|voi|nua|luon|nha|nhe))?|nua)\b/i', $txtUnacc, $mBring)) {
            $structuralMatches = array_merge($structuralMatches, $mBring['target']);
        }
        if (preg_match_all('/\b(?:toi|tui|minh|em|anh|chi)\s+(?:voi|va|cung)\s+(?<target>[a-z0-9\s]{1,35})\s+(?:di|cung\s+di|dat|len|ve|xuat\s+phat|chot)\b/i', $txtUnacc, $mPairVerb)) {
            $structuralMatches = array_merge($structuralMatches, $mPairVerb['target']);
        }
        foreach ($structuralMatches as $rawTarget) {
            $cand = trim((string) preg_replace('/^(?:1|mot|dua|thang|nho|be|ong|ba|anh|chi|em)\s+(?=[a-z])/i', '', trim($rawTarget)));
            // Nếu đứng sau connector là "chó" có dấu (thú cưng) thì bỏ qua
            if (preg_match('/(?:đi\s+(?:cùng|với)|cùng\s+với|đưa|chở)\s+(?:con\s+|bé\s+)?chó\b/ui', $txt)) {
                continue;
            }
            if ($cand !== '' && !preg_match($nonPersonHeadRegex, $cand) && !preg_match('/^\b(hai|ba|bon|nam|sau|\d+)\s+(?:nguoi|ve|ghe|cho|khach|ban)\b/i', trim($rawTarget))) {
                return true;
            }
        }

        // 3. Bổ sung nhận diện người đi cùng nối bằng "và / với / còn..." (VD: "và con trai tôi bị say xe", "còn mẹ anh lớn tuổi")
        $companionWithConditionAcc = '(?:vợ|chồng|con(?:\s+(?:trai|gái|nhỏ|tui|tôi|mình|em|của\s*(?:tôi|tui|mình|em)))?|em\s*bé|trẻ\s*nhỏ|bố|mẹ|ba|má|ông|bà|anh\s*họ|chị\s*(?:gái|dâu|họ)|bạn\s*gái|bạn\s*trai|người\s*yêu|người\s*nhà|người\s*thân|cháu)';
        if (preg_match('/(?:,|va\s+|voi\s+|còn\s+|và\s+)?(?:có\s+)?(?:1\s+|một\s+|đứa\s+|bé\s+)?' . $companionWithConditionAcc . '\s+(?:(?:của\s+)?(?:tôi|tui|mình|em|anh|chị)\s+)?(?:bị\s+|hay\s+|dễ\s+|sợ\s+|rất\s+|cũng\s+)?(?:say|say\s*xe|chóng\s*mặt|buồn\s*nôn|tiền\s*đình|lớn\s*tuổi|cao\s*tuổi|khó\s*ngủ|mỏi\s*chân|cần\s*nằm|đi\s*cùng|cùng\s*đi)\b/ui', $txt)) {
            return true;
        }

        // 4. Bổ sung không dấu cho cụm không chứa động từ "đi" phía trước
        $explicitChildUnacc = 'con\s+(?:trai|gai|nho|dau|ut|tui|toi|minh|em|cua\s*(?:toi|tui|minh|em))';
        $companionUnacc = '(?:ban\s*gai|ban\s*trai|nguoi\s*yeu|vo|chong|' . $explicitChildUnacc . '|em\s*be|tre\s*em|tre\s*nho|be\s*con|bo(?:\s+(?:toi|tui|em))?|me(?:\s+(?:toi|tui|em))?|ba(?:\s+(?:noi|ngoai|cua\s*(?:toi|tui|minh|em)|toi|tui))?|ong(?:\s+(?:noi|ngoai|cua\s*(?:toi|tui|minh|em)|toi|tui))?|anh\s+ho|chi\s+(?:dau|ho)|em\s+(?:re|ho)|chau|dong\s*nghiep|nguoi\s*nha|nguoi\s*than|hang\s*xom|sep|ban\s*(?:than|toi|tui|cua\s*(?:toi|tui|minh|em)|minh|em))';
        if (preg_match('/\b(?:voi|cung|them|kem|va)\s+(?:1\s+|mot\s+|dua\s+|be\s+)?' . $companionUnacc . '\b/i', $txtUnacc)
            || preg_match('/\b(?:ban\s*(?:toi|tui|cua\s*(?:toi|tui|minh|em)|minh|em)|' . $explicitChildUnacc . ')\b[^\.!\?]{0,45}\b(?:say xe|tang 1|tang 2|rem|ngoi|nam)\b/i', $txtUnacc)) {
            return true;
        }

        return false;
    }

    /**
     * Nhận diện tin nhắn chỉ đi 1 người (bỏ qua nếu chính câu đó đang nói đổi sang đi cùng người thân).
     */
    private static function hasExplicitOnePassengerPhrase(string $txtUnacc): bool
    {
        return (bool) preg_match('/\b(1\s*(?:nguoi|ve|ghe|cho)|mot\s*(?:nguoi|ve|ghe|cho)|(?:di\s+)?(?:1|mot)\s*minh|(?:di\s+|co\s+)?minh\s+(?:toi|tui|em)|nam\s*chung|1\s*giuong)\b/i', $txtUnacc);
    }

    /**
     * Trích xuất thông tin thể trạng, nhu cầu và tình tiết đàm thoại xuyên suốt phiên chat
     * Giúp Trợ lý AI có bộ nhớ liên tục như Gemini Pro (Deep Context Retention)
     */
    private function extractConversationMemory(array $history, string $currentMessage, $user, array $bookingState = []): array
    {
        $savedCtx = is_array($bookingState['booking_context'] ?? null) ? $bookingState['booking_context'] : [];

        $timeline = [];
        foreach ($history as $h) {
            $role = ($h['role'] ?? '') === 'assistant' || ($h['role'] ?? '') === 'model' ? 'model' : 'user';
            $text = trim((string) ($h['content'] ?? $h['text'] ?? ''));
            if ($text !== '') {
                $timeline[] = ['role' => $role, 'text' => $text];
            }
        }
        $timeline[] = ['role' => 'user', 'text' => $currentMessage];

        // Xác định ranh giới vé mới nhất (chỉ reset khi bắt đầu đặt vé mới/chuyến khác hoặc vé trước đã thanh toán thành công — KHÔNG reset khi hủy giữ chỗ đổi ghế!)
        $segmentStartIdx = 0;
        for ($i = count($timeline) - 1; $i >= 0; $i--) {
            $tRole = $timeline[$i]['role'];
            $tUnacc = self::stripVN($timeline[$i]['text']);
            if ($tRole === 'user' && preg_match('/\b(dat them|mua them|chuyen khac|dat cho ban|cho ban cua toi|cho ban toi|dat ho|dat gium|ve moi|doan chat moi)\b/i', $tUnacc)) {
                $segmentStartIdx = $i;
                break;
            }
            if ($tRole === 'model' && preg_match('/(thanh toan.*thanh cong|xac nhan giao dich thanh cong|chon lai chuyen khac|ve dat them moi nay)/i', $tUnacc)) {
                $segmentStartIdx = min(count($timeline) - 1, $i + 1);
                break;
            }
        }

        $allUserTexts = [];
        for ($i = $segmentStartIdx; $i < count($timeline); $i++) {
            if ($timeline[$i]['role'] === 'user') {
                $allUserTexts[] = $timeline[$i]['text'];
            }
        }
        if (empty($allUserTexts)) {
            $allUserTexts[] = $currentMessage;
        }
        $combinedText = mb_strtolower(implode(' | ', $allUserTexts), 'UTF-8');
        $unaccentedCombined = self::stripVN($combinedText);
        $currentUnaccented = self::stripVN($currentMessage);
        $isForAnotherPerson = (bool) preg_match('/\b(cho ban|ban toi|ban cua toi|ban minh|dat ho|dat gium|nguoi than|nguoi quen|cho em toi|cho anh toi|cho chi toi|cho bo me|cho ba me)\b/i', $unaccentedCombined);

        // 1. Nhận diện say xe & vấn đề sức khỏe theo dòng thời gian (tách bạch bản thân vs người đi cùng & lọc câu hỏi phản bác)
        $selfSayXe = $segmentStartIdx === 0 && !empty($savedCtx['self_motion_sickness']);
        $companionSayXe = $segmentStartIdx === 0 && !empty($savedCtx['companion_motion_sickness']);
        $companionLabel = ($segmentStartIdx === 0 && !empty($savedCtx['companion_label']))
            ? (string) $savedCtx['companion_label']
            : 'bạn của anh/chị';

        foreach ($allUserTexts as $uTxt) {
            $uUnacc = self::stripVN($uTxt);
            if (preg_match('/\bcon\s*trai\b/i', $uUnacc)) {
                $companionLabel = 'con trai của anh/chị';
            } elseif (preg_match('/\bcon\s*gai\b/i', $uUnacc)) {
                $companionLabel = 'con gái của anh/chị';
            } elseif (preg_match('/\bcon\s*(?:nho|cua\s*(?:toi|tui|minh|em)|toi|tui)\b/i', $uUnacc)) {
                $companionLabel = 'con của anh/chị';
            } elseif (preg_match('/\bban\s*gai\b/i', $uUnacc)) {
                $companionLabel = 'bạn gái';
            } elseif (preg_match('/\bban\s*trai\b/i', $uUnacc)) {
                $companionLabel = 'bạn trai';
            } elseif (preg_match('/\b(vo\s*toi|vo\s*em|vo\s*anh)\b/i', $uUnacc)) {
                $companionLabel = 'vợ của anh/chị';
            } elseif (preg_match('/\b(chong\s*(?:toi|tui|em|chi))\b/i', $uUnacc)) {
                $companionLabel = 'chồng của anh/chị';
            } elseif (preg_match('/\b(ban\s*(?:toi|tui|cua\s*(?:toi|tui|minh|em)|minh|em)|di\s*(?:cung|voi)\s*ban)\b/i', $uUnacc) && !in_array($companionLabel, ['bạn gái', 'bạn trai'], true)) {
                $companionLabel = 'bạn của anh/chị';
            }
            if (preg_match('/\b(khong say|het say|khong bi say|khong con say|khong can chong say)\b/i', $uUnacc)) {
                $selfSayXe = false;
                $companionSayXe = false;
                continue;
            }
            if (preg_match('/\b(1\s*(?:nguoi|ve|ghe|cho)|(?:di\s+)?(?:1|mot)\s*minh|(?:di\s+|co\s+)?minh\s+(?:toi|tui|em))\b/i', $uUnacc)) {
                $companionSayXe = false;
            }
            if (preg_match('/\b(toi co noi|toi co bao|co noi.*say xe|noi.*say xe a|ai bao.*say xe|sao lai bao.*say xe|dau co noi|chua he noi|co bao gio.*say xe|khong phai toi say)\b/i', $uUnacc)) {
                continue;
            }
            if (preg_match('/\b(say xe|say tau|chong mat|buon non|non nao|tien dinh|chong say|hay say|de say|mac oi|non mua|so say|\bsay\b)\b/i', $uUnacc)) {
                if (preg_match('/\b(con\s*(?:trai|gai|nho|toi|tui|cua\s*(?:toi|tui|minh|em))|be\s*(?:trai|gai|con)?|ban\s*gai|ban\s*trai|nguoi\s*yeu|vo|chong|ban\s*cua|ban\s*toi|ban\s*tui|ban\s*minh|ban\s*em|ba\s*cua|ong\s*cua|bo|me|ba\s*noi|ba\s*ngoai|ong\s*noi|ong\s*ngoai|em\s*toi|em\s*tui|anh\s*ho|chi\s*dau|nguoi\s*than|nguoi\s*di\s*cung)\b[^\.!\?]{0,55}\b(say|chong mat|buon non|tien dinh)\b/i', $uUnacc)) {
                    $companionSayXe = true;
                } else {
                    $selfSayXe = true;
                }
            }
        }
        $hasSayXe = $selfSayXe || $companionSayXe;

        // Duyệt theo dòng thời gian (Chronological Reducer) cho thể trạng / lưu ý riêng để khách ĐỔI Ý từng phần không bị cờ cũ khóa cứng
        $isElderly = $segmentStartIdx === 0 && !empty($savedCtx['is_elderly']);
        $isBaby = $segmentStartIdx === 0 && !empty($savedCtx['is_baby']);
        $isRiengTu = $segmentStartIdx === 0 && !empty($savedCtx['is_rieng_tu']);
        $isCheapest = $segmentStartIdx === 0 && !empty($savedCtx['is_cheapest']);
        $wantsApart = $segmentStartIdx === 0 && !empty($savedCtx['wants_apart']);
        $isWindowPreferred = $segmentStartIdx === 0 && !empty($savedCtx['is_window_preferred']);
        $isQuietPref = $segmentStartIdx === 0 && !empty($savedCtx['is_quiet_pref']);
        $persistedFloorPref = ($segmentStartIdx === 0 && !empty($savedCtx['floor_pref'])) ? (int) $savedCtx['floor_pref'] : 0;

        foreach ($allUserTexts as $uTxt) {
            $uUnacc = self::stripVN($uTxt);
            $uSoloTurn = (bool) preg_match('/\b(1\s*(?:nguoi|ve|ghe|cho)|mot\s*(?:nguoi|ve|ghe|cho)|(?:di\s+)?(?:1|mot)\s*minh|(?:di\s+|co\s+)?minh\s+(?:toi|tui|em))\b/i', $uUnacc);
            $turnFloor2Neg = (bool) preg_match('/\b(khong muon|khong thich|khong lay|bo|so|ngai|tranh)\b[^\.!\?]{0,25}\btang\s*2\b/i', $uUnacc);
            $turnFloor1Neg = (bool) preg_match('/\b(khong muon|khong thich|khong lay|bo|tranh)\b[^\.!\?]{0,25}\btang\s*1\b/i', $uUnacc);

            if (self::hasElderlyIndicator($uTxt, $uUnacc)) {
                $isElderly = true;
            } elseif (preg_match('/\b(khong co (?:nguoi gia|lon tuoi|ba|ong)|ba khong di|ong khong di|nguoi nha khong di)\b/i', $uUnacc)
                || ($uSoloTurn && !$isForAnotherPerson)) {
                $isElderly = false;
            }

            if (preg_match('/\b(em bé|em be|trẻ em|tre em|trẻ nhỏ|tre nho|con nhỏ|con nho|sơ sinh|so sinh|bé con|be con|mang theo con|con nít|con nit)\b/ui', $uTxt)) {
                $isBaby = true;
            } elseif (preg_match('/\b(khong mang (?:con|be|tre)|khong co (?:tre em|em be|tre nho)|be khong di)\b/i', $uUnacc)
                || ($uSoloTurn && !$isForAnotherPerson)) {
                $isBaby = false;
            }

            if (preg_match('/\b(khong can rieng tu|bo rieng tu|khong can rem|bo rem)\b/i', $uUnacc)) {
                $isRiengTu = false;
            } elseif (preg_match('/\b(riêng tư|rieng tu|rèm kín|rem kin|không gian riêng|khong gian rieng|phòng riêng|phong rieng|kín đáo|kin dao|rèm che|rem che|khép kín|khep kin)\b/ui', $uTxt)
                || (!$turnFloor2Neg && !$hasSayXe && preg_match('/\b(chon tang 2|thich tang 2|muon tang 2|len tang 2|doi sang tang 2)\b/i', $uUnacc))) {
                $isRiengTu = true;
            }

            if (preg_match('/\b(yen tinh|kho ngu|mat ngu|do on|it on)\b/i', $uUnacc)) {
                $isQuietPref = true;
            } elseif (preg_match('/\b(khong can yen tinh)\b/i', $uUnacc)) {
                $isQuietPref = false;
            }

            if (preg_match('/\b(re nhat|gia re|gia thap|tiet kiem|it tien|ve re)\b/i', $uUnacc)) {
                $isCheapest = true;
            } elseif (preg_match('/\b(khong can re|dat nhat|vip nhat|xin nhat|doi sang tang 1|chon tang 1)\b/i', $uUnacc)) {
                $isCheapest = false;
            }

            if (preg_match('/\b(ngoi xa|xa nhau|tach nhau|tach ra|ngoi tach|khong ngoi gan|khong ngoi canh|moi nguoi mot goc|moi nguoi 1 goc|khong can gan)\b/i', $uUnacc)) {
                $wantsApart = true;
            } elseif ($uSoloTurn || preg_match('/\b(ngoi gan|canh nhau|sat nhau|nam canh|di cung nhau)\b/i', $uUnacc)) {
                $wantsApart = false;
            }

            if (preg_match('/\b(cua so|sat cua|canh cua|ngoi gan cua|view dep|ngam canh)\b/i', $uUnacc)) {
                $isWindowPreferred = true;
            }

            if (!$turnFloor1Neg && preg_match('/\b(tang\s*1|tang\s*duoi|day\s*a)\b/i', $uUnacc)) {
                $persistedFloorPref = 1;
            } elseif (!$turnFloor2Neg && preg_match('/\b(tang\s*2|tang\s*tren|day\s*b)\b/i', $uUnacc)) {
                $persistedFloorPref = 2;
            }
            if ($turnFloor2Neg && $persistedFloorPref === 2) {
                $persistedFloorPref = 1;
            }
        }
        $hasFloor2Negation = (bool) preg_match('/\b(khong muon|khong thich|khong lay|bo|so|ngai|tranh)\b[^\.!\?]{0,25}\btang 2\b/i', $currentUnaccented);

        // Kiểm tra xem khách có đang nhấn mạnh / nhắc lại lần 2 muốn riêng tư / tầng 2 không
        $isInsistingRiengTu = (bool) preg_match('/(cu dat rieng tu|muon dat rieng tu|dat rieng tu di|cu dat khong gian rieng tu|chon rieng tu|chon tang 2|cu tang 2|thich rieng tu|cu dat tang 2|da noi.*rieng tu|da bao.*rieng tu|van muon.*rieng tu|cu.*rieng tu|lay tang 2|chon tang 2|dat tang 2)/i', $currentUnaccented)
            || (bool) preg_match('/(cứ đặt riêng tư|muốn đặt riêng tư|đặt riêng tư đi|cứ đặt không gian riêng tư|chọn riêng tư|chọn tầng 2|cứ tầng 2|thích riêng tư|cứ đặt tầng 2|đã nói.*riêng tư|đã bảo.*riêng tư|vẫn muốn.*riêng tư|cứ.*riêng tư|lấy tầng 2|chọn tầng 2|đặt tầng 2)/ui', $currentMessage);

        // 2. Nhận diện số lượng khách/vé (Cập nhật từ tin nhắn gần nhất có chứa số lượng — dùng \b chặt chẽ tránh "15 chọn" -> "5 chỗ")
        $passengerCount = 1;
        $explicitOnePassengerInHistory = false;
        $winningPaxIdx = -1;
        $winningViaCompanionOnly = false;
        foreach (array_reverse($allUserTexts, true) as $uIdxPax => $txt) {
            $txtUnacc = self::stripVN($txt);
            $isBookForOtherOnly = (bool) preg_match('/\b(dat ho|dat gium|chi co 1|co 1 nguoi|nam chung|1 giuong)\b/i', $txtUnacc);
            $isCompanionDropInTurn = (bool) preg_match('/\b(ba|ong|cu|ban|ban\s*gai|ban\s*trai|vo|chong|em|anh|chi|con|be|nguoi\s*nha|nguoi\s*than|nguoi\s*di\s*cung)\s+(?:(?:cua\s+)?(?:toi|tui|minh|em)\s+)?(?:ban\s+nen\s+|khong\s+di|ko\s+di|k\s+di|khong\s+the\s+di|huy\s+khong\s+di|khong\s+len\s+xe)\b/i', $txtUnacc);
            if ($isCompanionDropInTurn) {
                $passengerCount = 1;
                $explicitOnePassengerInHistory = true;
                $winningPaxIdx = (int) $uIdxPax;
                break;
            } elseif (!$isBookForOtherOnly && self::hasTwoPersonCompanionPhrase($txt, $txtUnacc)) {
                $passengerCount = 2;
                $winningPaxIdx = (int) $uIdxPax;
                $hasExplicitTwoWords = (bool) preg_match('/\b(2\s*(?:nguoi|ve|ghe|cho|ban|khach|bo\s*con|cha\s*con|me\s*con|vo\s*chong)|hai\s*(?:nguoi|ve|ghe|cho|ban|khach)|cap\s*doi|sua\s*lai|doi\s*(?:lai|thanh|sang)|cap\s*nhat)\b/i', $txtUnacc);
                $winningViaCompanionOnly = !$hasExplicitTwoWords;
                break;
            } elseif (self::hasExplicitOnePassengerPhrase($txtUnacc)) {
                $passengerCount = 1;
                $explicitOnePassengerInHistory = true;
                $winningPaxIdx = (int) $uIdxPax;
                break;
            } elseif (preg_match('/\b(3\s*(?:nguoi|ve|ghe|cho|ban|khach)|ba\s*(?:nguoi|ve|ghe|cho|ban|khach))\b/i', $txtUnacc)) {
                $passengerCount = 3;
                $winningPaxIdx = (int) $uIdxPax;
                break;
            } elseif (preg_match('/\b(4\s*(?:nguoi|ve|ghe|cho|ban|khach)|bon\s*(?:nguoi|ve|ghe|cho|ban|khach))\b/i', $txtUnacc)) {
                $passengerCount = 4;
                $winningPaxIdx = (int) $uIdxPax;
                break;
            } elseif (preg_match('/\b(5\s*(?:nguoi|ve|ghe|cho|ban|khach)|nam\s*(?:nguoi|ve|ghe|cho|ban|khach))\b/i', $txtUnacc)) {
                $passengerCount = 5;
                $winningPaxIdx = (int) $uIdxPax;
                break;
            } elseif (preg_match('/\b(6\s*(?:nguoi|ve|ghe|cho|ban|khach)|sau\s*(?:nguoi|ve|ghe|cho|ban|khach))\b/i', $txtUnacc)) {
                $passengerCount = 6;
                $winningPaxIdx = (int) $uIdxPax;
                break;
            }
        }

        // Nếu trước đó khách TỪNG nói "1 người / đi 1 mình", sau đó lại nhắc thêm người đi cùng ("con trai tôi bị say xe"...)
        // mà không viết rõ "2 người / 2 vé" -> tự nâng lên 2 người VÀ đánh dấu cần hỏi xác nhận lại mâu thuẫn 1 -> 2 vé
        $hadExplicitOneBeforeCompanion = false;
        if ($winningViaCompanionOnly && $winningPaxIdx > 0) {
            for ($pCheck = 0; $pCheck < $winningPaxIdx; $pCheck++) {
                $pUnacc = self::stripVN($allUserTexts[$pCheck] ?? '');
                if (self::hasExplicitOnePassengerPhrase($pUnacc) && !self::hasTwoPersonCompanionPhrase((string) ($allUserTexts[$pCheck] ?? ''), $pUnacc)) {
                    $hadExplicitOneBeforeCompanion = true;
                    break;
                }
            }
        }
        $botAlreadyAskedPaxConflict = false;
        foreach ($timeline as $tItem) {
            if (($tItem['role'] ?? '') === 'model') {
                $mUnacc = self::stripVN($tItem['text'] ?? '');
                if (preg_match('/(luc dau.*1 nguoi|tam (?:ghi nhan|tinh) 2 (?:hanh khach|ve).*1 ve)/i', $mUnacc)) {
                    $botAlreadyAskedPaxConflict = true;
                    break;
                }
            }
        }
        $userConfirmedPaxAlready = $botAlreadyAskedPaxConflict
            && (bool) preg_match('/^\s*(?:da\s+|vang\s+|u\s+|ok\s+)?(?:dung\s*(?:roi|a|vay)?|phai\s*(?:roi|a)?|chinh\s*xac|chot|dat\s*2)\b/i', $currentUnaccented);
        $passengerConflictQuestion = null;
        if ($hadExplicitOneBeforeCompanion && !$userConfirmedPaxAlready && !$botAlreadyAskedPaxConflict) {
            $compWho = $companionLabel ?: 'người thân đi cùng';
            $isChildComp = (bool) preg_match('/\bcon\b/i', self::stripVN($compWho));
            $childShareOption = $isChildComp
                ? "hay bé dưới 5 tuổi (< 1,1m) nằm chung **1 giường** với mình (hoặc đặt **1 vé** riêng cho {$compWho})?"
                : "hay chỉ đặt **1 vé** cho {$compWho} thôi ạ?";
            $passengerConflictQuestion = "*(Lúc đầu anh/chị có báo đi **1 người**, nhưng vừa rồi lại nhắc thêm **{$compWho}** — vậy mình đổi sang **đặt 2 vé** đúng không ạ, {$childShareOption} Em đang tạm cập nhật **2 hành khách**, có gì anh/chị xác nhận lại giúp em nhé!)*";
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

        // Nếu lượt ngay trước AI vừa hỏi "xuất phát từ đâu" mà khách đáp ngắn gọn tên tỉnh/thành (VD: "huế", "ở huế", "hà nội")
        // -> hiểu đúng là Điểm xuất phát (origin) và giữ nguyên Điểm đến từ lượt trước (VD: "Quảng Trị")
        $lastModelTurnText = '';
        for ($li = count($timeline) - 2; $li >= $segmentStartIdx; $li--) {
            if ($timeline[$li]['role'] === 'model') {
                $lastModelTurnText = $timeline[$li]['text'];
                break;
            }
        }
        $lastAiAskedOrigin = $lastModelTurnText !== ''
            && (bool) preg_match('/(xuất phát từ đâu|xuất phát từ tỉnh|bắt đầu đi từ đâu|đi từ đâu|tỉnh\/thành nào khác|điểm xuất phát)/iu', $lastModelTurnText);
        $msgHasExplicitDestVerb = (bool) preg_match('/\b(di|den|toi|ve|ra|vao|xuong|len|dat ve|muon di)\b/i', $currentUnaccented);
        if ($lastAiAskedOrigin && !$hasExplicitOrigin && !$msgHasExplicitDestVerb) {
            $answeredPlace = $odCtx['destination'] ?: ($odCtx['external_destination'] ?: $odCtx['origin']);
            if (!empty($answeredPlace)) {
                $prevDest = null;
                $prevTextsOnly = array_slice($allUserTexts, 0, max(0, count($allUserTexts) - 1));
                foreach (array_reverse($prevTextsOnly) as $pTxt) {
                    $pCtx = self::analyzeOriginDestinationContext($pTxt);
                    if (!empty($pCtx['destination']) && $pCtx['destination'] !== $rejectedDest) {
                        $prevDest = $pCtx['destination'];
                        break;
                    }
                }
                if ($prevDest !== null) {
                    $currentOrigin = $answeredPlace;
                    $hasExplicitOrigin = true;
                    $currentDest = $prevDest;
                }
            }
        }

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

        // Kế thừa thêm từ booking_state['route_name'] hoặc các lượt AI gần nhất (VD khi khách vừa bấm nút chốt ghế không kèm tên tỉnh)
        if (!$currentDest && !empty($bookingState['route_name'])) {
            $bOd = self::analyzeOriginDestinationContext((string) $bookingState['route_name']);
            if ($bOd['destination']) {
                $currentDest = $bOd['destination'];
                $currentOrigin = $currentOrigin ?: ($bOd['origin'] ?: 'Đà Nẵng');
                $hasExplicitOrigin = true;
            }
        }
        if (!$currentDest && !empty($history)) {
            foreach (array_reverse($history) as $hItem) {
                $hTxt = (string) ($hItem['content'] ?? '');
                if ($hTxt === '') continue;
                // TUYỆT ĐỐI KHÔNG hút câu ví dụ / giới thiệu 5 tuyến (VD: "Đà Nẵng ➔ Huế, Quảng Trị...") hoặc câu báo không có chuyến làm tuyến khách chọn!
                if (preg_match('/(\(VD:|ví dụ:|khai thác\s+5\s+tuyến|sẵn sàng hỗ trợ đặt vé|chưa có chuyến|chưa khai thác)/iu', $hTxt)) {
                    continue;
                }
                if (preg_match('/(Đà Nẵng|Huế|Thừa Thiên|Quảng Trị|Quảng Bình|Quy Nhơn|Bình Định|Buôn Ma Thuột|Đắk Lắk)\s*(?:➔|->|⇄|→|đến|đi)\s*([^\n\.\(\*,]+)/iu', $hTxt, $mRt)) {
                    $mOd = self::analyzeOriginDestinationContext($mRt[0]);
                    if ($mOd['destination'] && $mOd['destination'] !== $rejectedDest) {
                        $currentDest = $mOd['destination'];
                        $currentOrigin = $currentOrigin ?: ($mOd['origin'] ?: 'Đà Nẵng');
                        $hasExplicitOrigin = true;
                        break;
                    }
                }
            }
        }

        // 5. Ghi nhớ ngày đi, khung giờ, phủ định khung giờ và điểm đón/trả xuyên suốt các lượt hội thoại
        $travelDate = null;
        $travelTimePeriod = 'all_day';
        $travelSpecificTime = null;
        $hasDate = false;
        $hasTime = false;
        $excludedPeriods = ['morning' => false, 'afternoon' => false, 'evening' => false];

        foreach (array_reverse($allUserTexts) as $txt) {
            $dtTurn = self::parseVietnameseDateAndTime($txt);
            foreach (['morning', 'afternoon', 'evening'] as $pk) {
                if (!empty($dtTurn['excluded_periods'][$pk])) {
                    $excludedPeriods[$pk] = true;
                }
            }
            if (!$hasDate && !empty($dtTurn['has_date'])) {
                $hasDate = true;
                $travelDate = $dtTurn['date'];
            }
            if (!$hasTime && !empty($dtTurn['has_time'])) {
                $hasTime = true;
                $travelTimePeriod = $dtTurn['time_period'];
                $travelSpecificTime = $dtTurn['specific_time'];
            } elseif (!$hasTime && preg_match('/\b(buoi nao cung duoc|luc nao cung duoc|gio nao cung duoc|may gio cung duoc|ca ngay|tuy gio|chuyen nao cung duoc)\b/i', self::stripVN($txt))) {
                $hasTime = true;
                $travelTimePeriod = 'all_day';
            }
        }

        // Nếu user từ chối sáng & tối mà chưa nói giờ cụ thể -> giữ khung trưa/chiều hoặc giữ giờ AI vừa tư vấn duy nhất trong lịch sử
        if (!$travelSpecificTime && !empty($history)) {
            foreach (array_reverse($history) as $h) {
                $hRole = (($h['role'] ?? '') === 'model' || ($h['role'] ?? '') === 'assistant') ? 'model' : 'user';
                $hContent = (string) ($h['content'] ?? '');
                if ($hRole === 'model' && preg_match_all('/\b(\d{2}:\d{2})\b/', $hContent, $mHrs)) {
                    $uniqHrs = array_values(array_unique($mHrs[1]));
                    if (count($uniqHrs) === 1 && preg_match('/(chuyến|phù hợp|khởi hành)/iu', $hContent)) {
                        $travelSpecificTime = $uniqHrs[0];
                        $hasTime = true;
                        $hh = (int) substr($travelSpecificTime, 0, 2);
                        $travelTimePeriod = $hh < 11 ? 'morning' : ($hh < 18 ? 'afternoon' : 'evening');
                        break;
                    }
                }
            }
        }

        // Kế thừa trước tuyến & ngày/giờ từ booking_state['booking_context'] để bước phân giải điểm đón/trả luôn biết đúng tuyến hiện hành
        if ($segmentStartIdx === 0 && !empty($savedCtx)) {
            if (!$hasExplicitOrigin && !empty($savedCtx['origin_explicit']) && !empty($savedCtx['current_origin'])) {
                $currentOrigin = $savedCtx['current_origin'];
                $hasExplicitOrigin = true;
            }
            if (!$currentDest && !empty($savedCtx['current_destination']) && $savedCtx['current_destination'] !== $rejectedDest) {
                $currentDest = $savedCtx['current_destination'];
            }
            if (!$hasDate && !empty($savedCtx['has_date']) && !empty($savedCtx['travel_date'])) {
                $hasDate = true;
                $travelDate = $savedCtx['travel_date'];
            }
            if (!$hasTime && !empty($savedCtx['has_time'])) {
                $hasTime = true;
                $travelTimePeriod = $savedCtx['travel_time_period'] ?? 'all_day';
                $travelSpecificTime = $savedCtx['travel_specific_time'] ?? null;
            }
        }

        $origNormForStop = self::normalizeLocationFilter($hasExplicitOrigin ? ($currentOrigin ?: 'Đà Nẵng') : 'Đà Nẵng') ?? 'Đà Nẵng';
        $destNormForStop = self::normalizeLocationFilter($currentDest) ?? '';
        $savedOrigNorm = self::normalizeLocationFilter($savedCtx['current_origin'] ?? null);
        $savedDestNorm = self::normalizeLocationFilter($savedCtx['current_destination'] ?? null);

        $pickupStopName = ($segmentStartIdx === 0 && !empty($savedCtx['pickup_stop_name']) && (empty($savedOrigNorm) || $savedOrigNorm === $origNormForStop))
            ? (string) $savedCtx['pickup_stop_name']
            : null;
        $dropoffStopName = ($segmentStartIdx === 0 && !empty($savedCtx['dropoff_stop_name']) && !empty($destNormForStop) && (empty($savedDestNorm) || $savedDestNorm === $destNormForStop))
            ? (string) $savedCtx['dropoff_stop_name']
            : null;

        $assignProvinceStop = function (string $provNorm, string $stopLabel) use (&$pickupStopName, &$dropoffStopName, $origNormForStop, $destNormForStop) {
            if ($provNorm === $origNormForStop) {
                $pickupStopName = $stopLabel;
            } elseif ($destNormForStop === '' || $provNorm === $destNormForStop) {
                $dropoffStopName = $stopLabel;
            }
        };

        $defaultStations = $currentDest
            ? $this->resolveDefaultBusStationStops($hasExplicitOrigin ? ($currentOrigin ?: 'Đà Nẵng') : 'Đà Nẵng', $currentDest)
            : ['pickup' => null, 'dropoff' => null];
        $bothAtBusStation = false;

        // Duyệt tuần tự theo thời gian từng lượt hội thoại (lượt sau ĐỔI Ý trạm sẽ GHI ĐÈ lượt trước, và hiểu đúng câu ngắn "bến xe luôn đi")
        $prevModelTurnUnacc = '';
        for ($ti = $segmentStartIdx; $ti < count($timeline); $ti++) {
            if ($timeline[$ti]['role'] === 'model') {
                $prevModelTurnUnacc = self::stripVN(mb_strtolower($timeline[$ti]['text'], 'UTF-8'));
                continue;
            }
            $uTurnUn = self::stripVN(mb_strtolower($timeline[$ti]['text'], 'UTF-8'));
            if ($uTurnUn === '') {
                continue;
            }

            // 5a. Các điểm đón/trả định danh cụ thể (chỉ gán nếu thuộc đúng tỉnh đi/đến hiện tại; lượt mới luôn thắng lượt cũ)
            if (preg_match('/\b(trung chuyen.*noi thanh|don tan noi|nguyen sinh sac|hoang thi loan)\b/i', $uTurnUn)) {
                $assignProvinceStop('Đà Nẵng', 'Trạm đón Trung chuyển Nội thành Đà Nẵng');
            } elseif (preg_match('/\b(van phong|566 nui thanh|hai chau)\b/i', $uTurnUn)) {
                $assignProvinceStop('Đà Nẵng', 'Văn phòng 566 Núi Thành, Đà Nẵng');
            } elseif (preg_match('/\b(hoa cam)\b/i', $uTurnUn)) {
                $assignProvinceStop('Đà Nẵng', 'Trạm đón Trung chuyển Nam Đà Nẵng (Hòa Cầm)');
            } elseif (preg_match('/\b(ben xe(?:\s+trung tam)?\s+da nang|tai ben xe da nang|o ben xe da nang|ben xe trung tam)\b/i', $uTurnUn)) {
                $assignProvinceStop('Đà Nẵng', 'Bến xe Trung tâm Đà Nẵng');
            }

            if (preg_match('/\b(hai lang|ql1a|quoc lo 1a|doc\s*t[ru]?uyen(?:\s*(?:ql1a|quoc lo|hai lang))?)\b/i', $uTurnUn)) {
                $assignProvinceStop('Quảng Trị', 'Trạm trả khách Dọc tuyến QL1A Hải Lăng - Quảng Trị');
            } elseif (preg_match('/\b(ben xe(?:\s+tinh)?\s+quang tri|ben xe dong ha|dong ha)\b/i', $uTurnUn)) {
                $assignProvinceStop('Quảng Trị', 'Bến xe Đông Hà (Quảng Trị)');
            }

            if (preg_match('/\b(ben xe(?:\s+phia nam)?\s+hue|phia nam hue)\b/i', $uTurnUn)) {
                $assignProvinceStop('Huế', 'Bến xe Phía Nam Huế');
            } elseif (preg_match('/\b(lang co|cua ngo nam hue|phu bai)\b/i', $uTurnUn)) {
                $assignProvinceStop('Huế', 'Trạm trả khách Lăng Cô / Cửa ngõ Nam Huế');
            }

            if (preg_match('/\b(ben xe(?:\s+dong hoi|\s+quang binh)|dong hoi)\b/i', $uTurnUn)) {
                $assignProvinceStop('Quảng Bình', 'Bến xe Đồng Hới (Quảng Bình)');
            }

            if (preg_match('/\b(ben xe quy nhon|phu tai)\b/i', $uTurnUn)) {
                $assignProvinceStop('Quy Nhơn', 'Bến xe Quy Nhơn (Bình Định)');
            }

            if (preg_match('/\b(ben xe(?:\s+phia nam|\s+lien tinh)?\s*(?:buon ma thuot|bmt|dak lak))\b/i', $uTurnUn)) {
                $assignProvinceStop('Buôn Ma Thuột', 'Bến xe Liên tỉnh Đắk Lắk (Buôn Ma Thuột)');
            }

            // 5b. Nói chung "bến xe" (không kèm tên tỉnh cụ thể): tách bạch 2 đầu vs chỉ đón vs chỉ trả vs trả lời ngắn nối tiếp ("bến xe luôn đi")
            $turnOdCtx = self::analyzeOriginDestinationContext($timeline[$ti]['text']);
            $turnDestNorm = self::normalizeLocationFilter($turnOdCtx['destination'] ?? null);
            $turnBelongsToOldDifferentDest = !empty($turnDestNorm) && !empty($destNormForStop) && $turnDestNorm !== $destNormForStop;

            $turnBothStations = (bool) preg_match('/\b((ca\s*(2|hai)|hai\s*ben|ca\s*don\s*(va|lan)\s*tra|deu\s*o|deu\s*tai|2\s*dau|2\s*diem|ca\s*2\s*dau)\s*.*ben\s*xe|don\s*(?:(?:toi|tui|minh|em|anh|chi|khach)\s*)?(?:(?:o|tai|ngay)\s*)?ben\s*xe(?!\s+(?:trung tam|da nang|phia nam|hue|dong ha|quang tri|dong hoi|quang binh|quy nhon|buon ma thuot|bmt|dak lak)\b).{0,40}(?:tra|xuong|xun|xung)\s*(?:(?:toi|tui|minh|em|anh|chi|khach)\s*)?(?:(?:o|tai|ngay)\s*)?ben\s*xe(?!\s+(?:trung tam|da nang|phia nam|hue|dong ha|quang tri|dong hoi|quang binh|quy nhon|buon ma thuot|bmt|dak lak)\b)|ben\s*xe\s*het|ca\s*(2|hai)\s*ben\s*xe)\b/i', $uTurnUn);
            $turnPickupStation = !$turnBothStations && (bool) preg_match('/\b(?:don|len xe|doi sang don|doi don)(?:\s+(?:toi|tui|minh|em|anh|chi|khach|tai|o|ngay))*\s*ben\s*xe(?!\s+(?:phia nam|hue|dong ha|quang tri|dong hoi|quang binh|quy nhon|buon ma thuot|bmt|dak lak)\b)\b/i', $uTurnUn);
            $turnDropoffStation = !$turnBothStations && !$turnBelongsToOldDifferentDest && (bool) preg_match('/\b(?:tra|xuong(?:\s+xe)?|xun(?:\s+xe)?|xung(?:\s+xe)?|doi sang tra|doi tra)(?:\s+(?:toi|tui|minh|em|anh|chi|khach|tai|o|ngay))*\s*ben\s*xe(?!\s+(?:trung tam|da nang|phia nam|hue|dong ha|quang tri|dong hoi|quang binh|quy nhon|buon ma thuot|bmt|dak lak)\b)\b/i', $uTurnUn);
            $turnShortStationReply = !$turnBothStations && !$turnPickupStation && !$turnDropoffStation && !$turnBelongsToOldDifferentDest
                && (bool) preg_match('/^\s*(?:da\s+|vang\s+|vay\s+|the\s+|ok\s+|cung\s+|chon\s+)?(?:o\s+|tai\s+|ngay\s+|ra\s+|ve\s+)?ben\s*xe(?:\s+(?:luon|di|nhe|nha|a|het|cung\s*duoc|thoi)){0,4}\s*[!\.\?]*\s*$/i', $uTurnUn);

            if ($turnBothStations && $currentDest) {
                $bothAtBusStation = !$turnBelongsToOldDifferentDest;
                if (!empty($defaultStations['pickup'])) {
                    $pickupStopName = $defaultStations['pickup'];
                }
                if (!$turnBelongsToOldDifferentDest && !empty($defaultStations['dropoff'])) {
                    $dropoffStopName = $defaultStations['dropoff'];
                }
            } else {
                if ($turnPickupStation && !empty($defaultStations['pickup'])) {
                    $pickupStopName = $defaultStations['pickup'];
                }
                if ($turnDropoffStation && !empty($defaultStations['dropoff'])) {
                    $dropoffStopName = $defaultStations['dropoff'];
                }
                if ($turnShortStationReply && $currentDest) {
                    $prevAskedDropOnly = str_contains($prevModelTurnUnacc, 'diem tra')
                        && !preg_match('/(diem don.*diem tra|1 diem don|hai diem don|2 diem don)/i', $prevModelTurnUnacc);
                    $prevAskedPickOnly = str_contains($prevModelTurnUnacc, 'diem don')
                        && !str_contains($prevModelTurnUnacc, 'diem tra');

                    if (($pickupStopName && !$dropoffStopName) || $prevAskedDropOnly) {
                        if (!empty($defaultStations['dropoff'])) {
                            $dropoffStopName = $defaultStations['dropoff'];
                        }
                    } elseif ((!$pickupStopName && $dropoffStopName) || $prevAskedPickOnly) {
                        if (!empty($defaultStations['pickup'])) {
                            $pickupStopName = $defaultStations['pickup'];
                        }
                    } else {
                        $bothAtBusStation = true;
                        if (!empty($defaultStations['pickup'])) {
                            $pickupStopName = $defaultStations['pickup'];
                        }
                        if (!empty($defaultStations['dropoff'])) {
                            $dropoffStopName = $defaultStations['dropoff'];
                        }
                    }
                }
            }

            // 5c. Nếu lượt trước bot vừa hỏi xác nhận 1 điểm đón/trả ("... đúng không ạ?") và khách trả lời "đúng rồi / chính xác / ok" -> chốt luôn điểm đó
            if ($prevModelTurnUnacc !== ''
                && preg_match('/(dung khong|phai khong|chot diem)/i', $prevModelTurnUnacc)
                && !preg_match('/\b(hay|hoac)\b[^\.!\?]{0,45}\b(dung khong|phai khong)\b/i', $prevModelTurnUnacc)
                && preg_match('/^\s*(?:da\s+|vang\s+|u\s+|uh\s+|ok\s+)?(?:dung\s*(?:roi|a|vay|the)?|phai\s*(?:roi|a)?|chinh\s*xac|chuan\s*roi)\b/i', $uTurnUn)
            ) {
                $confirmStopMap = [
                    'doc tuyen ql1a hai lang' => ['Quảng Trị', 'Trạm trả khách Dọc tuyến QL1A Hải Lăng - Quảng Trị'],
                    'ql1a hai lang' => ['Quảng Trị', 'Trạm trả khách Dọc tuyến QL1A Hải Lăng - Quảng Trị'],
                    'ben xe dong ha' => ['Quảng Trị', 'Bến xe Đông Hà (Quảng Trị)'],
                    'ben xe trung tam da nang' => ['Đà Nẵng', 'Bến xe Trung tâm Đà Nẵng'],
                    'nguyen sinh sac' => ['Đà Nẵng', 'Trạm đón Trung chuyển Nội thành Đà Nẵng'],
                    '566 nui thanh' => ['Đà Nẵng', 'Văn phòng 566 Núi Thành, Đà Nẵng'],
                    'hoa cam' => ['Đà Nẵng', 'Trạm đón Trung chuyển Nam Đà Nẵng (Hòa Cầm)'],
                    'ben xe phia nam hue' => ['Huế', 'Bến xe Phía Nam Huế'],
                    'lang co' => ['Huế', 'Trạm trả khách Lăng Cô / Cửa ngõ Nam Huế'],
                    'ben xe dong hoi' => ['Quảng Bình', 'Bến xe Đồng Hới (Quảng Bình)'],
                    'ben xe quy nhon' => ['Quy Nhơn', 'Bến xe Quy Nhơn (Bình Định)'],
                    'buon ma thuot' => ['Buôn Ma Thuột', 'Bến xe Liên tỉnh Đắk Lắk (Buôn Ma Thuột)'],
                ];
                foreach ($confirmStopMap as $needleConfirm => [$provConfirm, $labelConfirm]) {
                    if (str_contains($prevModelTurnUnacc, $needleConfirm)) {
                        $assignProvinceStop($provConfirm, $labelConfirm);
                    }
                }
            }
        }

        // 6. Nhận diện sở thích vị trí ghế & yêu cầu đổi ghế
        $isMostExpensive = (bool) preg_match('/\b(dat nhat|gia cao nhat|cao cap nhat|vip nhat|xin nhat|tot nhat|hang sang)\b/i', $unaccentedCombined);
        $hasExplicitFloorPref = $persistedFloorPref > 0;
        $explicitFloor1 = (bool) preg_match('/\b(tang\s*1|tang\s*duoi|day\s*a)\b/i', $currentUnaccented) || ($persistedFloorPref === 1 && !$hasSayXe);
        $explicitFloor2 = (!$hasFloor2Negation && (bool) preg_match('/\b(tang\s*2|tang\s*tren|day\s*b)\b/i', $currentUnaccented)) || ($persistedFloorPref === 2 && !$hasFloor2Negation);
        $hasOtherCarePref = $isQuietPref || (bool) preg_match('/\b(mang thai|co bau|ba bau|thai phu|moi mo|cao|chan dai|1m7|1m8|cong tac|lam viec|ngoi gan|canh nhau|sat nhau|ghe doi|cap doi|vo chong)\b/i', $unaccentedCombined);

        $userSelfPickExplicit = (bool) preg_match('/\b(khong\s*(co)?\s*(luu\s*y|yeu\s*cau|gi\s*dac\s*biet)(\s*gi(\s*ca)?)?|binh\s*thuong|de\s*(toi|anh|chi|minh|em|khach)\s*tu\s*chon|muon\s*tu\s*chon|tu\s*chon\s*ghe|tu\s*bam\s*chon|xem\s*so\s*do(\s*ghe)?|mo\s*(?:bang\s*)?so\s*do)\b/i', $unaccentedCombined);
        $autoPickSeat = !$userSelfPickExplicit && (bool) preg_match('/\b((ban|em|ai|shop|nha\s*xe)\s*(tu\s*)?chon|chon\s*(giup|gium|ho|cho\s*(toi|anh|chi|minh|minh\s*nhe)?|luon|het|giup\s*em|giup\s*minh)|tu\s*chon\s*(giup|gium|ho|luon|cho)|tuy\s*(em|ban|ai)|ghe\s*nao\s*cung\s*duoc|sao\s*cung\s*duoc|tang\s*nao\s*cung\s*duoc)\b/i', $unaccentedCombined);

        $hasSpecialCarePref = $hasSayXe || $isElderly || $isBaby || $isRiengTu || $isCheapest || $isMostExpensive || $hasExplicitFloorPref || $wantsApart || $isWindowPreferred || $hasOtherCarePref;
        $hasCareNoteAnswered = $hasSpecialCarePref || $autoPickSeat || $userSelfPickExplicit
            || ($segmentStartIdx === 0 && !empty($savedCtx['has_care_note_answered']));
        // Chỉ mở sơ đồ 2 tầng tự chọn khi khách ĐÃ trả lời "không có lưu ý" / "tự chọn ghế" (và không có nhu cầu đặc biệt/nhờ AI chọn)
        $wantsSelfPickSeat = $userSelfPickExplicit && !$hasSpecialCarePref && !$autoPickSeat;

        // Nếu khách bảo "tự chọn luôn" và chưa gán đủ trạm đón/trả -> tự gán Bến xe xuất phát & Bến xe điểm đến của tuyến
        if ($autoPickSeat && $currentDest && (!$pickupStopName || !$dropoffStopName)) {
            if (!$pickupStopName && !empty($defaultStations['pickup'])) {
                $pickupStopName = $defaultStations['pickup'];
            }
            if (!$dropoffStopName && !empty($defaultStations['dropoff'])) {
                $dropoffStopName = $defaultStations['dropoff'];
            }
        }

        $hasExplicitPassengerCount = self::hasTwoPersonCompanionPhrase($combinedText, $unaccentedCombined)
            || (bool) preg_match('/\b(\d+\s*(?:nguoi|ve|ghe|cho|khach|ban)|(?:mot|hai|ba|bon|nam|sau)\s*(?:nguoi|ve|ghe|cho|khach|ban)|mot\s*minh|1\s*minh|(?:di\s+|co\s+)?minh\s+(?:toi|tui|em)|di\s*rieng|gia\s*dinh)\b/i', $unaccentedCombined)
            || ($segmentStartIdx === 0 && !empty($savedCtx['has_passenger_count']));
        if ($passengerCount <= 1 && $segmentStartIdx === 0 && !empty($savedCtx['passenger_count']) && (int) $savedCtx['passenger_count'] > 1 && !$explicitOnePassengerInHistory) {
            $passengerCount = (int) $savedCtx['passenger_count'];
        }
        $hasPickupOrDropoff = !empty($pickupStopName) || !empty($dropoffStopName)
            || (bool) preg_match('/\b(don tai|don o|ben xe|van phong|566 nui thanh|trung chuyen|hai chau|thanh khe|lien chieu|cam le|son tra|ngu hanh son|an cuu|phia nam|lang co|phu bai|dong ha|dong hoi|ql1a|quoc lo)\b/i', $unaccentedCombined);
        $hasOrigin = $hasExplicitOrigin;
        $hasTimeResolvedForCore = $hasTime || !empty($excludedPeriods['morning']) || !empty($excludedPeriods['afternoon']) || !empty($excludedPeriods['evening']);
        $hasAllCoreTripInfo = $hasExplicitOrigin
            && !empty($currentDest)
            && $hasDate
            && $hasTimeResolvedForCore
            && $hasExplicitPassengerCount
            && !empty($pickupStopName)
            && !empty($dropoffStopName);

        $isSeatChangeRequest = (bool) preg_match('/(doi ghe|đổi ghế|ghe khac|ghế khác|cua so|cửa sổ|sat cua|sát cửa|canh cua|cạnh cửa|ngoi gan cua|ngồi gần cửa|day giua|dãy giữa|o giua|ở giữa|tang 1|tầng 1|tang 2|tầng 2|tang tren|tầng trên|tang duoi|tầng dưới|chon lai|chọn lại|doi sang|đổi sang|chuyen ghe|chuyển ghế)/ui', $currentMessage);

        // 7. Kiểm tra xem khách có thực sự đã đặt vé / thanh toán cọc trong DB chưa
        $hasPaidBooking = false;
        if ($user) {
            $hasPaidBooking = \App\Models\Booking::where('user_id', $user->id)
                ->whereIn('payment_status', ['PAID', 'DEPOSIT_PAID', 'PARTIALLY_PAID'])
                ->whereNotIn('checkin_status', ['CANCELLED', 'REFUNDED'])
                ->exists();
        }

        $requestedSeats = [];
        foreach (array_reverse($allUserTexts) as $txt) {
            if (preg_match_all('/\b([AB]\d{2})\b/iu', strtoupper($txt), $mReqS)) {
                $foundInTurn = array_values(array_unique(array_map('strtoupper', $mReqS[1])));
                $txtUnaccSeat = self::stripVN($txt);
                $isExplicitSwapOrReplace = (bool) preg_match('/\b(doi\s+(?:tu\s+)?[AB]\d{2}\s+(?:sang|qua|thanh)|doi\s+sang|chuyen\s+sang|chon\s+lai|bo\s+ghe|chi\s*(?:dat|giu|lay)\s*1)\b/i', $txtUnaccSeat);
                if (empty($requestedSeats)) {
                    $requestedSeats = $foundInTurn;
                    if ($isExplicitSwapOrReplace || count($requestedSeats) >= $passengerCount) {
                        break;
                    }
                } else {
                    // Nếu khách đi >= 2 người và vừa chọn thêm ghế thứ 2 ở lượt mới nhất -> giữ lại ghế đã chọn trước đó thay vì xóa mất!
                    $requestedSeats = array_values(array_unique(array_merge($foundInTurn, $requestedSeats)));
                    if (count($requestedSeats) >= $passengerCount) {
                        $requestedSeats = array_slice($requestedSeats, 0, $passengerCount);
                        break;
                    }
                }
            }
        }
        if (empty($requestedSeats) && $segmentStartIdx === 0 && !empty($savedCtx['requested_seats'])) {
            $requestedSeats = array_values(array_unique(array_map('strtoupper', (array) $savedCtx['requested_seats'])));
        }

        // 8. Nhận diện khách nói thực sự hủy tìm kiếm chuyến / phủ nhận tuyến (LOẠI TRỪ câu hỏi chính sách & LOẠI TRỪ người đi cùng bận / đổi ý từng phần sang chuyến khác!)
        $isCompanionDroppingOut = (bool) preg_match('/\b(ba|ong|cu|ban|ban gai|ban trai|vo|chong|em|anh|chi|con|be|nguoi nha|nguoi di cung)\s+(?:(?:cua\s+)?(?:toi|tui|minh|em)\s+)?(?:ban\s+nen\s+|khong\s+di|ko\s+di|k\s+di|huy\s+khong\s+di)/i', $currentUnaccented);
        $hasActiveBookingContinuation = (bool) preg_match('/\b(doi sang|chuyen sang|chuyen qua|doi qua|dat sang|di\s+(?:1|mot)\s*minh|minh\s+(?:toi|tui|em)|1\s*(?:nguoi|ve)|2\s*(?:nguoi|ve)|chuyen\s+\d|luc\s+\d|\d{1,2}\s*(?:h|:)\s*\d{0,2}|don\s+(?:tai|o)|tra\s+(?:tai|o))\b/i', $currentUnaccented)
            || (!empty($odCtx['destination']) && $odCtx['destination'] !== $rejectedDest);
        $isChangingMind = !$isPolicyOrHypothetical
            && !$isCompanionDroppingOut
            && !$hasActiveBookingContinuation
            && (bool) preg_match('/\b(khong muon di|thoi khong di|doi y khong di|khong di nua|bo chuyen|khong dat nua|thoi khong dat|ko dat nua|k dat nua|khong di.*dau|co di.*dau|huy tim|dung tim)\b/i', $currentUnaccented);

        $coreHubNames = ['Đà Nẵng', 'Thừa Thiên - Huế', 'Quảng Trị', 'Quảng Bình', 'Quy Nhơn', 'Buôn Ma Thuột'];
        $unsupportedPairMem = !empty($odCtx['unsupported_pair']);
        if ($hasExplicitOrigin && !empty($currentOrigin) && !empty($currentDest)) {
            $isExtOrigMem = !in_array($currentOrigin, $coreHubNames, true);
            $isExtDestMem = !in_array($currentDest, $coreHubNames, true);
            if ($isExtOrigMem || $isExtDestMem || ($currentOrigin !== 'Đà Nẵng' && $currentDest !== 'Đà Nẵng')) {
                $unsupportedPairMem = true;
            }
        }

        return [
            'has_motion_sickness' => $hasSayXe,
            'self_motion_sickness' => $selfSayXe,
            'companion_motion_sickness' => $companionSayXe,
            'companion_label' => $companionLabel,
            'explicit_floor1' => $explicitFloor1,
            'explicit_floor2' => $explicitFloor2,
            'is_elderly' => $isElderly,
            'is_baby' => $isBaby,
            'is_rieng_tu' => $isRiengTu,
            'is_quiet_pref' => $isQuietPref,
            'floor_pref' => $persistedFloorPref,
            'is_cheapest' => $isCheapest,
            'wants_apart' => $wantsApart,
            'is_insisting_rieng_tu' => $isInsistingRiengTu,
            'is_window_preferred' => $isWindowPreferred,
            'is_seat_change_request' => $isSeatChangeRequest,
            'passenger_count' => $passengerCount,
            'has_passenger_count' => $hasExplicitPassengerCount,
            'passenger_conflict_question' => $passengerConflictQuestion,
            'requested_seats' => $requestedSeats,
            'rejected_destination' => $rejectedDest,
            'current_origin' => $currentOrigin,
            'current_destination' => $currentDest,
            'origin_explicit' => $hasExplicitOrigin,
            'unsupported_pair' => $unsupportedPairMem,
            'has_date' => $hasDate,
            'has_time' => $hasTime,
            'travel_date' => $travelDate,
            'travel_time_period' => $travelTimePeriod,
            'travel_specific_time' => $travelSpecificTime,
            'excluded_periods' => $excludedPeriods,
            'pickup_stop_name' => $pickupStopName,
            'dropoff_stop_name' => $dropoffStopName,
            'auto_pick_seat' => $autoPickSeat,
            'explicit_no_notes' => $userSelfPickExplicit,
            'has_care_note_answered' => $hasCareNoteAnswered,
            'has_all_core_trip_info' => $hasAllCoreTripInfo,
            'wants_self_pick_seat' => $wantsSelfPickSeat,
            'has_special_care_pref' => $hasSpecialCarePref,
            'both_at_bus_station' => $bothAtBusStation,
            'has_pickup_dropoff' => $hasPickupOrDropoff,
            'has_origin' => $hasOrigin,
            'has_paid_booking' => $hasPaidBooking,
            'is_for_another_person' => $isForAnotherPerson,
            'is_changing_mind' => $isChangingMind,
            'combined_user_text' => $combinedText,
        ];
    }

    /**
     * Endpoint API nhận tin nhắn chat từ khách hàng và phản hồi thông minh.
     */
    /**
     * Entry endpoint cho Chat AI + tự động đồng bộ hội thoại về DB để Admin quản lý & nhắn 2 chiều.
     */
    public function chat(Request $request)
    {
        $user = Auth::user();
        $message = trim((string) $request->input('message', ''));
        $unaccented = self::stripVN($message);
        $conv = $this->resolveOrCreateSupportConversation($request, $user);

        // Nếu đang ở chế độ nói chuyện với Admin
        if ($conv && $conv->mode === 'ADMIN' && $message !== '') {
            $wantsBackToAi = (bool) preg_match('/\b(quay lai ai|tro lai ai|chat voi ai|gap tro ly ai|tat admin|chuyen lai ai)\b/i', $unaccented);
            if ($wantsBackToAi) {
                $conv->update(['mode' => 'AI', 'unread_admin_count' => 0]);
                \App\Models\SupportMessage::create([
                    'conversation_id' => $conv->id,
                    'sender_role' => 'user',
                    'sender_name' => $user?->name ?: ($conv->customer_name ?: 'Khách hàng'),
                    'sender_user_id' => $user?->id,
                    'content' => $message,
                ]);
                $backReply = "🤖 Em đã kết nối lại **Trợ Lý AI Nhà xe Kiến Trúc KTD** để tiếp tục hỗ trợ đặt vé và tra cứu cho anh/chị ạ!";
                $aiMsg = \App\Models\SupportMessage::create([
                    'conversation_id' => $conv->id,
                    'sender_role' => 'ai',
                    'sender_name' => 'Trợ Lý AI Nhà xe Kiến Trúc KTD',
                    'content' => $backReply,
                ]);
                $conv->update([
                    'last_message_preview' => mb_substr($backReply, 0, 140),
                    'last_sender_role' => 'ai',
                    'last_message_at' => now(),
                ]);
                return response()->json([
                    'reply' => $backReply,
                    'mode' => 'AI',
                    'conversation_id' => $conv->id,
                    'last_message_id' => $aiMsg->id,
                    'suggestions' => ['Đặt vé mới', 'Xem vé của tôi', '💬 Nhắn với Admin'],
                    'trips' => [],
                    'source' => 'resumed-ai',
                ]);
            }

            $uMsg = \App\Models\SupportMessage::create([
                'conversation_id' => $conv->id,
                'sender_role' => 'user',
                'sender_name' => $user?->name ?: ($conv->customer_name ?: 'Khách hàng'),
                'sender_user_id' => $user?->id,
                'content' => $message,
            ]);
            $conv->update([
                'unread_admin_count' => (int) $conv->unread_admin_count + 1,
                'last_message_preview' => mb_substr($message, 0, 140),
                'last_sender_role' => 'user',
                'last_message_at' => now(),
            ]);

            return response()->json([
                'reply' => null,
                'mode' => 'ADMIN',
                'awaiting_admin' => true,
                'conversation_id' => $conv->id,
                'last_message_id' => $uMsg->id,
                'trips' => [],
                'source' => 'forwarded-to-admin',
            ]);
        }

        // Lưu tin nhắn user (không lưu nguyên văn khi đang nhập mật khẩu trong luồng auth chat)
        $authFlowStepNow = (string) ($request->input('booking_state.auth_flow.step') ?? '');
        $isSensitiveAuthMsg = ($authFlowStepNow === 'AUTH_WAIT_PASSWORD')
            || (bool) preg_match('/(?:mật khẩu|mk|password|pass)\s*(?:là|:|=)?\s*\S{4,}/iu', $message);
        if ($conv && $message !== '' && !$isSensitiveAuthMsg) {
            \App\Models\SupportMessage::create([
                'conversation_id' => $conv->id,
                'sender_role' => 'user',
                'sender_name' => $user?->name ?: ($conv->customer_name ?: 'Khách hàng'),
                'sender_user_id' => $user?->id,
                'content' => $message,
            ]);
        }

        $jsonResponse = $this->handleChatCore($request);
        $payload = json_decode($jsonResponse->getContent(), true);
        if (!is_array($payload)) {
            return $jsonResponse;
        }

        // Lưu bền ngữ cảnh chuyến đi & thể trạng vào booking_state['booking_context']
        // để chat dài, hỏi chen ngang hoặc đổi ý từng phần LUÔN nhớ chính xác & đồng bộ sang khung "NGỮ CẢNH ĐANG GIỮ"
        if (($payload['source'] ?? '') === 'search-cancelled') {
            $payload['booking_state'] = ['booking_context' => []];
        } else {
            $reqBkState = (array) $request->input('booking_state', []);
            $prevSavedCtx = is_array($reqBkState['booking_context'] ?? null) ? $reqBkState['booking_context'] : [];
            $freshMem = $this->extractConversationMemory((array) $request->input('history', []), $message, $user, $reqBkState);

            $resStep = (string) ($payload['booking_state']['step'] ?? ($reqBkState['step'] ?? ''));
            $sameRouteAndSchedule = (($prevSavedCtx['current_destination'] ?? null) === ($freshMem['current_destination'] ?? null))
                && (($prevSavedCtx['current_origin'] ?? null) === ($freshMem['current_origin'] ?? null))
                && (($prevSavedCtx['travel_date'] ?? null) === ($freshMem['travel_date'] ?? null));

            // Ghế CHỈ lưu vào locked_seats khi khách ĐÃ CHỐT ghế (chuyển sang chọn thanh toán / giữ chỗ VietQR / đã thanh toán)
            $lockedSeats = [];
            if (!empty($payload['cancelled_booking_code']) || $resStep === 'VIEWING_SEAT_MAP') {
                $lockedSeats = [];
            } elseif (!empty($payload['qr_data']['seats'])) {
                $rawQrSeats = $payload['qr_data']['seats'];
                $lockedSeats = is_array($rawQrSeats)
                    ? array_values(array_filter(array_map('trim', $rawQrSeats)))
                    : array_values(array_filter(array_map('trim', explode(',', (string) $rawQrSeats))));
            } elseif (!empty($payload['payment_choice']['seats']) && is_array($payload['payment_choice']['seats'])) {
                $lockedSeats = array_values(array_filter(array_map('trim', $payload['payment_choice']['seats'])));
            } elseif (in_array($resStep, ['AWAITING_PAYMENT_OPTION', 'BOOKING_CONFIRMED', 'BOOKING_PAID'], true) && !empty($payload['booking_state']['seats'])) {
                $lockedSeats = array_values(array_filter(array_map('trim', (array) $payload['booking_state']['seats'])));
            } elseif ($sameRouteAndSchedule && in_array($resStep, ['AWAITING_PAYMENT_OPTION', 'BOOKING_CONFIRMED', 'BOOKING_PAID'], true) && !empty($prevSavedCtx['locked_seats'])) {
                $lockedSeats = (array) $prevSavedCtx['locked_seats'];
            }

            // Chuẩn hóa chuỗi hiển thị "Khởi hành" cho khung NGỮ CẢNH ĐANG GIỮ
            $resolvedTime = $freshMem['travel_specific_time'] ?? null;
            if (!$resolvedTime && !empty($payload['payment_choice']['time_str']) && preg_match('/\b(\d{2}:\d{2})\b/', (string) $payload['payment_choice']['time_str'], $mPcT)) {
                $resolvedTime = $mPcT[1];
            } elseif (!$resolvedTime && is_array($payload['trips'] ?? null) && count($payload['trips']) === 1 && !empty($payload['trips'][0]['time_str'])) {
                $resolvedTime = (string) $payload['trips'][0]['time_str'];
            } elseif (!$resolvedTime && $sameRouteAndSchedule && !empty($freshMem['has_time']) && !empty($prevSavedCtx['resolved_time'])
                && (($prevSavedCtx['travel_time_period'] ?? 'all_day') === ($freshMem['travel_time_period'] ?? 'all_day'))) {
                $resolvedTime = (string) $prevSavedCtx['resolved_time'];
            }

            $periodLabels = ['morning' => 'Buổi sáng', 'afternoon' => 'Buổi chiều', 'evening' => 'Buổi tối'];
            $dateFormatted = null;
            if (!empty($freshMem['has_date']) && !empty($freshMem['travel_date'])) {
                try {
                    $dtObj = Carbon::parse($freshMem['travel_date'], 'Asia/Ho_Chi_Minh');
                    $dayHint = $dtObj->isToday() ? ' (Hôm nay)' : ($dtObj->isTomorrow() ? ' (Ngày mai)' : '');
                    $dateFormatted = $dtObj->format('d/m/Y') . $dayHint;
                } catch (\Throwable $e) {
                    $dateFormatted = $freshMem['travel_date'];
                }
            }
            $periodText = (!empty($freshMem['has_time']) && ($freshMem['travel_time_period'] ?? 'all_day') !== 'all_day')
                ? ($periodLabels[$freshMem['travel_time_period']] ?? null)
                : null;

            $departureDisplay = null;
            if ($resolvedTime && $dateFormatted) {
                $departureDisplay = "{$resolvedTime} • {$dateFormatted}";
            } elseif ($periodText && $dateFormatted) {
                $departureDisplay = "{$periodText} • {$dateFormatted}";
            } elseif ($dateFormatted) {
                $departureDisplay = $dateFormatted;
            } elseif ($resolvedTime) {
                $departureDisplay = $resolvedTime;
            } elseif ($periodText) {
                $departureDisplay = $periodText;
            }

            // Tạo huy hiệu Thể trạng / Lưu ý đúng nghiệp vụ Nhà xe Kiến Trúc KTD
            $careTags = [];
            if (!empty($freshMem['companion_motion_sickness']) && empty($freshMem['self_motion_sickness'])) {
                $cLabelTag = mb_convert_case((string) ($freshMem['companion_label'] ?? 'Bạn đi cùng'), MB_CASE_TITLE, 'UTF-8');
                $careTags[] = "🤢 {$cLabelTag} say xe • Tầng 1 giữa";
            } elseif (!empty($freshMem['has_motion_sickness'])) {
                $careTags[] = '🤢 Say xe • Ưu tiên Tầng 1 giữa';
            }
            if (!empty($freshMem['is_elderly'])) {
                $careTags[] = '👵 Người lớn tuổi • Tầng 1';
            }
            if (!empty($freshMem['is_baby'])) {
                $careTags[] = '👶 Đi cùng trẻ nhỏ • Tầng 1';
            }
            if (!empty($freshMem['is_rieng_tu'])) {
                $careTags[] = '🔒 Cần riêng tư / Rèm che';
            }
            if (!empty($freshMem['is_quiet_pref'])) {
                $careTags[] = '🤫 Cần yên tĩnh';
            }
            if (!empty($freshMem['is_cheapest'])) {
                $careTags[] = '💰 Tiết kiệm • Tầng 2';
            }
            if (!empty($freshMem['wants_apart'])) {
                $careTags[] = '↔️ Nằm tách riêng';
            }
            $floorPrefNum = (int) ($freshMem['floor_pref'] ?? 0);
            if ($floorPrefNum === 1 && empty($freshMem['has_motion_sickness']) && empty($freshMem['is_elderly']) && empty($freshMem['is_baby'])) {
                $careTags[] = '🛏️ Ưu tiên Tầng 1';
            } elseif ($floorPrefNum === 2 && empty($freshMem['is_cheapest'])) {
                $careTags[] = '🛏️ Ưu tiên Tầng 2';
            }

            $sameRouteOnly = (($prevSavedCtx['current_destination'] ?? null) === ($freshMem['current_destination'] ?? null))
                && (($prevSavedCtx['current_origin'] ?? null) === ($freshMem['current_origin'] ?? null));
            $resolvedPickup = $freshMem['pickup_stop_name'] ?? ($sameRouteOnly ? ($payload['booking_state']['pickup_stop_name'] ?? null) : null);
            $resolvedDropoff = $freshMem['dropoff_stop_name'] ?? ($sameRouteOnly ? ($payload['booking_state']['dropoff_stop_name'] ?? null) : null);

            $effectivePaxCount = (int) ($freshMem['passenger_count'] ?? 1);
            $effectiveHasPax = !empty($freshMem['has_passenger_count']);
            if (!empty($payload['detected_passenger_count'])) {
                $gPax = max(1, min(6, (int) $payload['detected_passenger_count']));
                $effectivePaxCount = $gPax;
                $effectiveHasPax = true;
                if (!empty($payload['trips']) && is_array($payload['trips'])) {
                    foreach ($payload['trips'] as &$pTripItem) {
                        $pTripItem['passenger_count'] = $gPax;
                    }
                    unset($pTripItem);
                }
            }
            unset($payload['detected_passenger_count']);

            $ctxPersist = [
                'current_origin' => $freshMem['current_origin'] ?? null,
                'current_destination' => $freshMem['current_destination'] ?? null,
                'origin_explicit' => !empty($freshMem['origin_explicit']),
                'unsupported_pair' => !empty($freshMem['unsupported_pair']),
                'travel_date' => $freshMem['travel_date'] ?? null,
                'has_date' => !empty($freshMem['has_date']),
                'travel_time_period' => $freshMem['travel_time_period'] ?? 'all_day',
                'travel_specific_time' => $freshMem['travel_specific_time'] ?? null,
                'resolved_time' => $resolvedTime,
                'has_time' => !empty($freshMem['has_time']),
                'departure_display' => $departureDisplay,
                'passenger_count' => $effectivePaxCount,
                'has_passenger_count' => $effectiveHasPax,
                'requested_seats' => $freshMem['requested_seats'] ?? [],
                'locked_seats' => $lockedSeats,
                'pickup_stop_name' => $resolvedPickup,
                'dropoff_stop_name' => $resolvedDropoff,
                'self_motion_sickness' => !empty($freshMem['self_motion_sickness']),
                'companion_motion_sickness' => !empty($freshMem['companion_motion_sickness']),
                'companion_label' => $freshMem['companion_label'] ?? 'bạn của anh/chị',
                'has_motion_sickness' => !empty($freshMem['has_motion_sickness']),
                'is_elderly' => !empty($freshMem['is_elderly']),
                'is_baby' => !empty($freshMem['is_baby']),
                'is_rieng_tu' => !empty($freshMem['is_rieng_tu']),
                'is_quiet_pref' => !empty($freshMem['is_quiet_pref']),
                'is_cheapest' => !empty($freshMem['is_cheapest']),
                'wants_apart' => !empty($freshMem['wants_apart']),
                'floor_pref' => $floorPrefNum,
                'care_tags' => $careTags,
                'has_care_note_answered' => !empty($freshMem['has_care_note_answered']),
            ];
            if (!isset($payload['booking_state']) || !is_array($payload['booking_state'])) {
                $payload['booking_state'] = $reqBkState;
            }
            $payload['booking_state']['pickup_stop_name'] = $resolvedPickup;
            $payload['booking_state']['dropoff_stop_name'] = $resolvedDropoff;
            $payload['booking_state']['booking_context'] = $ctxPersist;
        }

        if ($conv) {
            if (($payload['mode'] ?? null) === 'ADMIN') {
                $conv->mode = 'ADMIN';
            }
            $aiText = trim((string) ($payload['reply'] ?? ''));
            $meta = array_filter([
                'source' => $payload['source'] ?? null,
                'booking_code' => $payload['booking_state']['booking_code'] ?? ($payload['qr_data']['booking_code'] ?? null),
                'has_trips' => !empty($payload['trips']),
                'has_payment_choice' => !empty($payload['payment_choice']),
                'has_qr' => !empty($payload['qr_data']),
                'has_refund_form' => !empty($payload['refund_form']),
            ], fn($v) => $v !== null && $v !== false);

            $lastId = 0;
            if ($aiText !== '') {
                $aiMsg = \App\Models\SupportMessage::create([
                    'conversation_id' => $conv->id,
                    'sender_role' => 'ai',
                    'sender_name' => 'Trợ Lý AI Nhà xe Kiến Trúc KTD',
                    'content' => $aiText,
                    'metadata' => !empty($meta) ? $meta : null,
                ]);
                $lastId = $aiMsg->id;
                $conv->last_message_preview = mb_substr($aiText, 0, 140);
                $conv->last_sender_role = 'ai';
                $conv->last_message_at = now();
            } elseif ($message !== '') {
                $conv->last_message_preview = mb_substr($message, 0, 140);
                $conv->last_sender_role = 'user';
                $conv->last_message_at = now();
            }
            $conv->save();

            $payload['conversation_id'] = $conv->id;
            $payload['mode'] = $conv->mode;
            if ($lastId > 0) {
                $payload['last_message_id'] = $lastId;
            }
        }

        return response()->json($payload, $jsonResponse->getStatusCode());
    }

    private function handleChatCore(Request $request)
    {
        // Giải phóng ghế quá hạn 5 phút (Tối ưu: chỉ quét tối đa 1 lần mỗi 2 phút bằng Cache lock để tránh nghẽn DB)
        if (!\Illuminate\Support\Facades\Cache::has('ai_seat_cleanup_lock')) {
            \Illuminate\Support\Facades\Cache::put('ai_seat_cleanup_lock', true, 120);
            try {
                \App\Services\SeatSegmentService::autoReleaseExpiredHolds();
            } catch (\Throwable $e) {
            }
        }

        $message = trim((string) $request->input('message', ''));
        $history = (array) $request->input('history', []);
        $user = Auth::user();

        // Cho phép khách vãng lai nhắn Admin / gọi nhân viên không cần đăng nhập
        $earlyUnacc = self::stripVN($message);
        if ($message !== '') {
            $earlyHandover = $this->handleHumanHandoverInquiry($message, $earlyUnacc, $user);
            if ($earlyHandover !== null) {
                return response()->json($earlyHandover);
            }
        }

        // BẮT BUỘC ĐĂNG NHẬP / ĐĂNG KÝ TRƯỚC KHI TRÒ CHUYỆN & ĐẶT VÉ VỚI TRỢ LÝ AI
        if (!$user) {
            return response()->json($this->buildAuthGateResponse('auth_required', null, 'guest-auth-required'));
        }

        // Nếu vừa đăng nhập/đăng ký mà còn thiếu SĐT hoặc Gmail (và không phải sự kiện auth_completed_event) -> yêu cầu liên kết OTP trước
        if (!$request->filled('auth_completed_event')) {
            $missingContactIssue = $this->checkBookingAuthRequirements($user);
            if ($missingContactIssue !== null) {
                return response()->json($this->buildAuthGateResponse($missingContactIssue['mode'], null, 'auth-link-required'));
            }
        }

        if (empty($message)) {
            $greetingReply = $this->getUserHistoryGreeting($user);

            return response()->json([
                'reply' => $greetingReply,
                'suggestions' => ['Đặt lại tuyến quen thuộc', 'Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%'],
            ]);
        }

        $context = $this->buildBusHubContext();
        $lower = mb_strtolower($message, 'UTF-8');
        $unaccented = self::stripVN($message);
        $memory = $this->extractConversationMemory($history, $message, $user, (array) $request->input('booking_state', []));
        $context['_memory'] = $memory;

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
                'reply' => "Dạ em chào{$nameStr} ạ! Em là **Trợ Lý AI Nhà xe Kiến Trúc KTD**. Em có thể hỗ trợ gì cho chuyến đi hôm nay của mình ạ? 😊",
                'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%', 'Ưu đãi sinh viên'],
                'trips' => [],
            ]);
        }

        // =========================================================================
        // 0.1b. KHÁCH MUỐN NHẮN TIN TRỰC TIẾP VỚI ADMIN / NHÂN VIÊN HOẶC BÁO SỰ CỐ CẦN XỬ LÝ
        // =========================================================================
        $handoverResult = $this->handleHumanHandoverInquiry($message, $unaccented, $user);
        if ($handoverResult !== null) {
            return response()->json($handoverResult);
        }

        // =========================================================================
        // 0.2. XÁC NHẬN THANH TOÁN KHI KHÁCH BÁO ĐÃ CHUYỂN KHOẢN / ĐÃ THANH TOÁN
        // Đối soát thực tế qua SePay/DB theo đúng mã vé (chống thanh toán khống)
        // =========================================================================
        $paymentConfirmResult = $this->handlePaymentConfirmationInquiry($request, $message, $lower, $user, $history);
        if ($paymentConfirmResult !== null) {
            return response()->json($paymentConfirmResult);
        }

        $bookingState = (array) $request->input('booking_state', []);
        $activeTripId = (int) ($request->input('active_trip_id') ?: ($bookingState['trip_id'] ?? 0));
        $activeSeats = array_values(array_unique(array_filter(array_map(
            fn($s) => strtoupper(trim((string) $s)),
            (array) ($request->input('active_seats') ?: ($bookingState['seats'] ?? []))
        ))));

        // Dọn dây chuyền (Dependency Cascade): nếu khách vừa ĐỔI tuyến / ngày / giờ / số người thì nhả activeTripId & ghế cũ để không ghim nhầm chuyến cũ!
        $isProtectedPaidOrPaymentMsg = (($bookingState['step'] ?? '') === 'BOOKING_PAID')
            || self::detectPaymentModeFromText($message) !== null
            || (bool) preg_match('/\b(huy ve|hoan tien|da chuyen khoan|da thanh toan)\b/i', $unaccented);
        if ($activeTripId > 0 && !$isProtectedPaidOrPaymentMsg) {
            $activeTripRef = Trip::with('route')->find($activeTripId);
            if (!$activeTripRef) {
                $activeTripId = 0;
                $activeSeats = [];
            } else {
                $tOrigNorm = self::normalizeLocationFilter($activeTripRef->route?->origin ?? null);
                $tDestNorm = self::normalizeLocationFilter($activeTripRef->route?->destination ?? null);
                $memOrigNorm = !empty($memory['origin_explicit']) ? self::normalizeLocationFilter($memory['current_origin'] ?? null) : null;
                $memDestNorm = self::normalizeLocationFilter($memory['current_destination'] ?? null);

                $routeChanged = ($memDestNorm && $tDestNorm && $memDestNorm !== $tDestNorm)
                    || ($memOrigNorm && $tOrigNorm && $memOrigNorm !== $tOrigNorm);
                $tDtCheck = Carbon::parse($activeTripRef->departure_time, 'Asia/Ho_Chi_Minh');
                $dateChanged = !empty($memory['has_date']) && !empty($memory['travel_date'])
                    && $memory['travel_date'] !== $tDtCheck->format('Y-m-d');

                $timeChanged = false;
                if (!empty($memory['has_time']) && !empty($memory['travel_specific_time'])) {
                    [$mH, $mM] = array_pad(array_map('intval', explode(':', $memory['travel_specific_time'])), 2, 0);
                    $diffMinutes = abs(((int) $tDtCheck->format('G') * 60 + (int) $tDtCheck->format('i')) - ($mH * 60 + $mM));
                    $timeChanged = $diffMinutes > 45;
                } else {
                    $curDtCheck = self::parseVietnameseDateAndTime($message);
                    if (!empty($curDtCheck['has_time']) && empty($curDtCheck['specific_time']) && ($curDtCheck['time_period'] ?? 'all_day') !== 'all_day') {
                        $tHrInt = (int) $tDtCheck->format('G');
                        $tPeriod = $tHrInt < 12 ? 'morning' : ($tHrInt < 18 ? 'afternoon' : 'evening');
                        $timeChanged = $curDtCheck['time_period'] !== $tPeriod;
                    }
                }

                if ($routeChanged || $dateChanged || $timeChanged) {
                    $activeTripId = 0;
                    $activeSeats = [];
                    if (empty($bookingState['booking_code'])) {
                        $bookingState['trip_id'] = null;
                        $bookingState['seats'] = [];
                        $bookingState['step'] = '';
                        $bookingState['pickup_stop_name'] = $memory['pickup_stop_name'] ?? null;
                        $bookingState['dropoff_stop_name'] = $memory['dropoff_stop_name'] ?? null;
                    }
                } elseif (
                    ($bookingState['step'] ?? '') === 'VIEWING_SEAT_MAP'
                    && !empty($activeSeats)
                    && !empty($memory['has_passenger_count'])
                    && count($activeSeats) !== (int) ($memory['passenger_count'] ?? 1)
                    && !preg_match('/\b[AB]\d{2}\b/i', $message)
                ) {
                    $activeSeats = [];
                    $bookingState['seats'] = [];
                }
            }
        }

        if ($activeTripId > 0) {
            $context['active_trip_id'] = $activeTripId;
            $memory['active_trip_id'] = $activeTripId;
            if (empty($memory['current_destination']) || empty($memory['origin_explicit'])) {
                $activeTripRef = $activeTripRef ?? Trip::with('route')->find($activeTripId);
                if ($activeTripRef?->route) {
                    $memory['current_origin'] = $activeTripRef->route->origin;
                    $memory['current_destination'] = $activeTripRef->route->destination;
                    $memory['origin_explicit'] = true;
                    $memory['has_origin'] = true;
                }
            }
        }
        if (!empty($activeSeats)) {
            $context['active_seats'] = $activeSeats;
            $memory['active_seats'] = $activeSeats;
        }

        // =========================================================================
        // 0.2a. XỬ LÝ SAU KHI ĐĂNG NHẬP / ĐĂNG KÝ XONG QUA THẺ & ĐĂNG NHẬP/ĐĂNG KÝ NHIỀU LƯỢT BẰNG TIN NHẮN
        // =========================================================================
        if ($request->filled('auth_completed_event') && $user) {
            $pendingAfterAuth = (array) $request->input('pending_booking', $bookingState);
            return response()->json(
                $this->buildAuthCompletedWelcomeAndSeatAdvice(
                    $user,
                    $pendingAfterAuth,
                    (string) $request->input('auth_completed_event'),
                    $memory,
                    $history
                )
            );
        }

        $convAuthResult = $this->handleConversationalAuthChat($request, $message, $unaccented, $user, $history, $memory, $bookingState);
        if ($convAuthResult !== null) {
            return response()->json($convAuthResult);
        }

        // =========================================================================
        // 0.2b-add. ĐẶT THÊM VÉ (SAU KHI ĐÃ THANH TOÁN HOẶC KHI ĐANG GIỮ CHỖ CHƯA THANH TOÁN)
        // =========================================================================
        $addTicketResult = $this->handleAddMoreTicketInquiry($request, $message, $unaccented, $user, $history, $memory, $bookingState);
        if ($addTicketResult !== null) {
            return response()->json($addTicketResult);
        }

        // =========================================================================
        // 0.2c. ĐỔI GHẾ TRỰC TIẾP / XÁC NHẬN ĐỔI GHẾ / XEM SƠ ĐỒ TRONG CHAT (1 THẺ CHUYẾN DUY NHẤT)
        // =========================================================================
        $seatOrMapResult = $this->handleSeatChangeOrMapInquiry($request, $message, $lower, $user, $history, $memory, $bookingState, $context);
        if ($seatOrMapResult !== null) {
            return response()->json($seatOrMapResult);
        }

        // =========================================================================
        // 0.2d. ĐỔI Ý DÙNG MÃ ƯU ĐÃI / ĐỔI HÌNH THỨC THANH TOÁN KHI ĐANG GIỮ CHỖ TẠM (CHƯA CHUYỂN TIỀN)
        // =========================================================================
        $holdSwitchResult = $this->handleActiveHoldPaymentOrVoucherSwitch($request, $message, $unaccented, $user, $history, $memory, $bookingState);
        if ($holdSwitchResult !== null) {
            return response()->json($holdSwitchResult);
        }

        // =========================================================================
        // 0.2e. TƯ VẤN & XÁC NHẬN HỦY VÉ / HOÀN TIỀN 3 BƯỚC NGAY TRONG CHAT
        // =========================================================================
        $cancelAdvisorResult = $this->handleCancellationAndRefundInquiry($request, $message, $unaccented, $user, $bookingState);
        if ($cancelAdvisorResult !== null) {
            return response()->json($cancelAdvisorResult);
        }

        // =========================================================================
        // 0.3. LUỒNG ĐẶT VÉ HỘI THOẠI ĐANG CHỜ CHỌN HÌNH THỨC TT / OTP / NHẬP THÔNG TIN (THOÁT KHI ĐỔI CHỦ ĐỀ)
        // =========================================================================
        if (!empty($bookingState['step']) && $bookingState['step'] === 'AWAITING_PAYMENT_OPTION' && !empty($bookingState['trip_id'])) {
            $chosenMode = self::detectPaymentModeFromText($message);
            $msgVoucher = $this->extractVoucherCodeFromText($message);
            $clearVoucher = (bool) preg_match('/\b(bo ma|khong dung ma|ko dung ma|k dung ma|huy ma|khong ap dung)\b/i', $unaccented);
            $wantsBestVoucher = (bool) preg_match('/\b(?:chon|dung|ap dung|lay|uu tien|goi y|de xuat|tim)?\s*(?:giup|gium|ho|cho)?\s*(?:toi|tui|anh|chi|minh|em)?\s*(?:ma|voucher|uu dai)\s*(?:nao\s*)?(?:giam\s*)?(?:nhieu nhat|cao nhat|tot nhat|sau nhat|loi nhat|toi da|lon nhat)\b/i', $unaccented)
                || (bool) preg_match('/\b(?:giam\s*(?:gia\s*)?(?:nhieu|cao|tot|sau|loi|lon)\s*nhat)\b/i', $unaccented);
            $isVoucherConfirmReply = !empty($bookingState['voucher_code'])
                && !$clearVoucher && !$wantsBestVoucher && $chosenMode === null
                && (bool) preg_match('/^\s*(xac nhan|dong y|ok|oke|duoc|chot|thanh toan|tao ma|xuat ma|tiep tuc)(?:\s+(?:thanh toan|chot ve(?:\s*0d)?|luon|ngay|nhe|nha|di|a|ma\s+qr|vietqr))*\s*[!\.]*\s*$/i', $unaccented);
            if ($isVoucherConfirmReply) {
                $chosenMode = 'full';
            }
            $wantsVoucherAsk = !$wantsBestVoucher && !$clearVoucher && empty($msgVoucher)
                && (bool) preg_match('/\b(dung ma|su dung ma|ap dung ma|chon ma|ma uu dai|ma giam gia|uu dai|giam gia)\b/i', $unaccented);

            // Quy định: nếu khách chọn Cọc 30% mà không ghi tên mã trong tin nhắn -> mặc định KHÔNG áp dụng mã ưu đãi
            if ($chosenMode === 'deposit' && empty($msgVoucher)) {
                $mentionedVoucher = null;
            } else {
                $mentionedVoucher = $clearVoucher ? null : ($msgVoucher ?: ($bookingState['voucher_code'] ?? null));
            }

            if ($chosenMode !== null || !empty($msgVoucher) || $clearVoucher || $wantsBestVoucher || $wantsVoucherAsk) {
                $pendingTrip = Trip::with(['route.stops', 'bus', 'bookings.bookingSeats'])->find((int) $bookingState['trip_id']);
                $pendingSeats = !empty($bookingState['seats']) ? (array) $bookingState['seats'] : ['A01'];
                if ($pendingTrip) {
                    $hotlineNum = config('bus_knowledge.brand.hotline', '0906 123 931');
                    if ($clearVoucher && $chosenMode === null) {
                        return response()->json($this->buildPaymentChoiceResponse($pendingTrip, $pendingSeats, $user, null, [
                            'include_seat_map' => false,
                            'pickup_stop_name' => $memory['pickup_stop_name'] ?? ($bookingState['pickup_stop_name'] ?? null),
                            'dropoff_stop_name' => $memory['dropoff_stop_name'] ?? ($bookingState['dropoff_stop_name'] ?? null),
                        ]));
                    }
                    if ($wantsBestVoucher && $chosenMode === null) {
                        $fareTmp = $this->computeFareBreakdown($pendingTrip, $pendingSeats, $user);
                        $unitTmp = !empty($fareTmp['seat_fares']) ? (float) array_values($fareTmp['seat_fares'])[0] : 0.0;
                        $loyTmp = $this->getUserLoyaltyAndEligibleVouchers($user, (float) $fareTmp['subtotal'], null, max(1, count($pendingSeats)), $unitTmp);
                        $vList = $loyTmp['vouchers'] ?? [];
                        usort($vList, fn($a, $b) => ($b['discount_amount'] ?? 0) <=> ($a['discount_amount'] ?? 0));
                        if (!empty($vList)) {
                            $bestVoucher = $vList[0];
                            return response()->json($this->buildPaymentChoiceResponse($pendingTrip, $pendingSeats, $user, $bestVoucher['code'], [
                                'include_seat_map' => false,
                                'best_voucher_confirm' => true,
                                'pickup_stop_name' => $memory['pickup_stop_name'] ?? ($bookingState['pickup_stop_name'] ?? null),
                                'dropoff_stop_name' => $memory['dropoff_stop_name'] ?? ($bookingState['dropoff_stop_name'] ?? null),
                            ]));
                        }
                        return response()->json($this->buildPaymentChoiceResponse($pendingTrip, $pendingSeats, $user, null, [
                            'include_seat_map' => false,
                            'no_voucher_notice' => true,
                            'pickup_stop_name' => $memory['pickup_stop_name'] ?? ($bookingState['pickup_stop_name'] ?? null),
                            'dropoff_stop_name' => $memory['dropoff_stop_name'] ?? ($bookingState['dropoff_stop_name'] ?? null),
                        ]));
                    }
                    if ($wantsVoucherAsk && $chosenMode === null) {
                        $fareTmp = $this->computeFareBreakdown($pendingTrip, $pendingSeats, $user);
                        $unitTmp = !empty($fareTmp['seat_fares']) ? (float) array_values($fareTmp['seat_fares'])[0] : 0.0;
                        $loyTmp = $this->getUserLoyaltyAndEligibleVouchers($user, (float) $fareTmp['subtotal'], null, max(1, count($pendingSeats)), $unitTmp);
                        $vList = $loyTmp['vouchers'] ?? [];
                        if (count($vList) >= 2) {
                            return response()->json($this->buildPaymentChoiceResponse($pendingTrip, $pendingSeats, $user, null, [
                                'include_seat_map' => false,
                                'ask_which_voucher' => true,
                                'pickup_stop_name' => $memory['pickup_stop_name'] ?? ($bookingState['pickup_stop_name'] ?? null),
                                'dropoff_stop_name' => $memory['dropoff_stop_name'] ?? ($bookingState['dropoff_stop_name'] ?? null),
                            ]));
                        } elseif (count($vList) === 1) {
                            return response()->json($this->buildPaymentChoiceResponse($pendingTrip, $pendingSeats, $user, null, [
                                'include_seat_map' => false,
                                'ask_single_voucher' => true,
                                'pickup_stop_name' => $memory['pickup_stop_name'] ?? ($bookingState['pickup_stop_name'] ?? null),
                                'dropoff_stop_name' => $memory['dropoff_stop_name'] ?? ($bookingState['dropoff_stop_name'] ?? null),
                            ]));
                        }
                    }
                    if (!empty($mentionedVoucher) && $chosenMode === null) {
                        $resp = $this->buildPaymentChoiceResponse($pendingTrip, $pendingSeats, $user, $mentionedVoucher, [
                            'include_seat_map' => false,
                            'pickup_stop_name' => $memory['pickup_stop_name'] ?? null,
                            'dropoff_stop_name' => $memory['dropoff_stop_name'] ?? null,
                        ]);
                        return response()->json($resp);
                    }
                    if (!empty($mentionedVoucher) && $chosenMode === 'deposit') {
                        $resp = $this->buildPaymentChoiceResponse($pendingTrip, $pendingSeats, $user, $mentionedVoucher, [
                            'include_seat_map' => false,
                            'pickup_stop_name' => $memory['pickup_stop_name'] ?? null,
                            'dropoff_stop_name' => $memory['dropoff_stop_name'] ?? null,
                            'deposit_blocked_notice' => true,
                        ]);
                        return response()->json($resp);
                    }
                    $resolvedMode = !empty($mentionedVoucher) ? 'full' : $chosenMode;
                    $pickName = $memory['pickup_stop_name'] ?? ($bookingState['pickup_stop_name'] ?? null);
                    $dropName = $memory['dropoff_stop_name'] ?? ($bookingState['dropoff_stop_name'] ?? null);
                    $stopIds = $this->resolveStopIdsForTrip($pendingTrip, $pickName, $dropName);
                    if (empty($stopIds['pickup_stop_id']) && !empty($bookingState['pickup_stop_id'])) {
                        $stopIds['pickup_stop_id'] = (int) $bookingState['pickup_stop_id'];
                    }
                    if (empty($stopIds['dropoff_stop_id']) && !empty($bookingState['dropoff_stop_id'])) {
                        $stopIds['dropoff_stop_id'] = (int) $bookingState['dropoff_stop_id'];
                    }

                    $authIssue = $this->checkBookingAuthRequirements($user);
                    if ($authIssue !== null) {
                        $routeName = $pendingTrip->route?->name ?? 'Đà Nẵng ⇄ Miền Trung';
                        $timeStr = Carbon::parse($pendingTrip->departure_time)->format('H:i d/m');
                        return response()->json($this->buildAuthGateResponse($authIssue['mode'], [
                            'step' => 'AWAITING_PAYMENT_OPTION',
                            'trip_id' => $pendingTrip->id,
                            'seats' => $pendingSeats,
                            'payment_mode' => $resolvedMode,
                            'voucher_code' => $mentionedVoucher,
                            'pickup_stop_id' => $stopIds['pickup_stop_id'],
                            'dropoff_stop_id' => $stopIds['dropoff_stop_id'],
                            'pickup_stop_name' => $pickName,
                            'dropoff_stop_name' => $dropName,
                            'route_name' => $routeName,
                            'time_str' => $timeStr,
                        ], 'payment-option-auth-required'));
                    }

                    $res = $this->createSafeAiBooking($pendingTrip, $pendingSeats, [
                        'name' => $user->name ?: 'Khách Hàng',
                        'phone' => $user->phone,
                        'email' => $user->email ?: '',
                    ], $user, $this->extractDriverCustomerNotes($message, $history) ?? '', $mentionedVoucher, $stopIds['pickup_stop_id'], $stopIds['dropoff_stop_id'], $resolvedMode);

                    if ($res['success']) {
                        return response()->json($this->buildQrSuccessResponse($res, $hotlineNum, 'payment-option-selected'));
                    }

                    if (($res['reason'] ?? '') === 'voucher_invalid') {
                        return response()->json($this->buildPaymentChoiceResponse($pendingTrip, $pendingSeats, $user, $mentionedVoucher, [
                            'include_seat_map' => false,
                            'pickup_stop_name' => $pickName,
                            'dropoff_stop_name' => $dropName,
                        ]));
                    }

                    return response()->json([
                        'reply' => "⚠️ " . $res['message'],
                        'suggestions' => !empty($res['available_seats']) ? ["Chốt ghế {$res['available_seats'][0]}", 'Xem chuyến khác'] : ['Xem chuyến khác'],
                        'trips' => $this->formatTripsForClient(collect([$pendingTrip->loadMissing(['route', 'bus', 'bookings.bookingSeats'])]), [], '', count($pendingSeats), true),
                        'source' => 'payment-option-conflict',
                    ]);
                }
            }
        }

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
        $hasUnsupportedPair = !empty($odCheck['unsupported_pair']) || !empty($memory['unsupported_pair']);
        if ($hasUnsupportedPair && !$isPolicyOrItemQuery && empty($memory['is_changing_mind'])) {
            $uOrig = !empty($odCheck['unsupported_pair'])
                ? ($odCheck['origin'] ?: 'điểm đón này')
                : ($memory['current_origin'] ?: 'điểm đón này');
            $uDest = !empty($odCheck['unsupported_pair'])
                ? ($odCheck['destination'] ?: 'điểm đến này')
                : ($memory['current_destination'] ?: 'điểm đến này');

            $coreHubNamesCheck = ['Đà Nẵng', 'Thừa Thiên - Huế', 'Quảng Trị', 'Quảng Bình', 'Quy Nhơn', 'Buôn Ma Thuột'];
            $bothCoreProvinces = in_array($uOrig, $coreHubNamesCheck, true) && in_array($uDest, $coreHubNamesCheck, true);

            if ($bothCoreProvinces && $uOrig !== $uDest) {
                $unopReply = "Dạ **Nhà xe Kiến Trúc KTD** bên em **chưa có chuyến xe đi thẳng từ {$uOrig} đi {$uDest}** ạ.\n\n"
                    . "Hiện nhà xe chỉ có các tuyến chạy 2 chiều kết nối từ/đến **Đà Nẵng** (như **Đà Nẵng ⇄ {$uDest}**, **Đà Nẵng ⇄ {$uOrig}**...), chứ chưa mở chặng nối thẳng giữa {$uOrig} và {$uDest}.\n\n"
                    . "Nếu anh/chị cần đặt xe tuyến **Đà Nẵng ➔ {$uDest}** hoặc **{$uOrig} ➔ Đà Nẵng**, em tra giờ chạy và giữ ghế ngay cho mình ạ!";
                $unopSug = ["Đà Nẵng đi {$uDest}", "{$uOrig} về Đà Nẵng", 'Xem tất cả các tuyến'];
            } else {
                $unopReply = "Dạ **Nhà xe Kiến Trúc KTD** bên em **chưa có chuyến xe đi từ {$uOrig} đến {$uDest}** ạ.\n\n"
                    . "Hiện nhà xe bên em chỉ khai thác 5 tuyến cố định 2 chiều kết nối từ **Đà Nẵng** (đi **Huế, Quảng Trị, Quảng Bình, Quy Nhơn, Buôn Ma Thuột**).\n\n"
                    . "Anh/chị có cần tìm chuyến trên một trong các tuyến từ **Đà Nẵng** trên không ạ?";
                $unopSug = ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quảng Trị', 'Đà Nẵng đi Quy Nhơn'];
            }

            return response()->json([
                'reply' => $unopReply,
                'suggestions' => $unopSug,
                'trips' => [],
                'source' => 'unoperated-route-pair',
            ]);
        }

        $unoperatedDestResult = $this->handleUnoperatedDestinationInquiry($message, $unaccented, $user);
        if ($unoperatedDestResult !== null) {
            return response()->json($unoperatedDestResult);
        }

        // =========================================================================
        // 0.2b. TRA CỨU / XEM LẠI VÉ ĐÃ ĐẶT NGAY TRONG ĐOẠN CHAT
        // =========================================================================
        $myTicketsResult = $this->handleMyBookingsLookupInquiry($message, $unaccented, $user);
        if ($myTicketsResult !== null) {
            return response()->json($myTicketsResult);
        }

        // Chỉ tra cứu sẵn thẻ chuyến xe khi khách thật sự đang hỏi tuyến/lịch/chuyến đi
        $isExplicitAuthTopic = (bool) preg_match('/\b(dang nhap|dang ky|tao tai khoan|lien ket sdt|lien ket so dien thoai|lien ket gmail|lien ket email|xac thuc otp|quen mat khau)\b/i', $unaccented)
            && !str_contains($unaccented, 'admin')
            && !preg_match('/\b(da nang|hue|quang tri|quang binh|quy nhon|buon ma thuot|chon ghe|chot ghe)\b/i', $unaccented);
        if ($isExplicitAuthTopic) {
            $reqMode = 'auth_required';
            if ($user) {
                $issueNow = $this->checkBookingAuthRequirements($user);
                if (preg_match('/\b(lien ket sdt|lien ket so dien thoai|doi sdt|them sdt)\b/i', $unaccented)) {
                    $reqMode = 'link_phone';
                } elseif (preg_match('/\b(lien ket gmail|lien ket email|doi gmail|them gmail)\b/i', $unaccented)) {
                    $reqMode = 'link_email';
                } elseif ($issueNow !== null) {
                    $reqMode = $issueNow['mode'];
                }
            }
            if (!$user || $reqMode !== 'auth_required') {
                return response()->json($this->buildAuthGateResponse($reqMode, !empty($bookingState) ? $bookingState : null, 'explicit-auth-gate'));
            }
        }

        $isAskingContextRecall = (bool) preg_match('/\b(toi co noi|toi co bao|co noi.*say xe|noi.*say xe a|ai bao.*say xe|sao lai bao.*say xe|dau co noi|chua he noi|co bao gio.*say xe)\b/i', $unaccented);
        $isAskingTripSlotRecall = !$isAskingContextRecall
            && (bool) preg_match('/\b(?:ban|em|ai)\s+(?:co\s+)?(?:biet|nho)\s+(?:toi|tui|anh|chi|minh)\s+(?:di\s+(?:may\s+nguoi|dau|ngay\s+nao|luc\s+nao|gio\s+nao)|don\s+o\s+dau|tra\s+o\s+dau|xuong\s+o\s+dau)\b/i', $unaccented);

        $isPolicyOrPromoQuestionOnly = (bool) preg_match('/\b(uu dai|khuyen mai|voucher|ma giam|chaobaomoi|tetsumvay|goi hoi vien|hoi vien|goi eco|goi pro|goi ultra|tich diem|hang the|chinh sach)\b/i', $unaccented)
            && !preg_match('/\b(da nang|hue|thua thien|quang tri|dong ha|quang binh|dong hoi|quy nhon|binh dinh|buon ma thuot|dak lak|bmt|chon ghe|chot ghe|giu ghe|dung ma)\b/i', $unaccented);
        $hasTripProgressThisTurn = !empty($memory['has_pickup_dropoff'])
            || (bool) preg_match('/\b(ben xe|don tai|tra tai|xuong tai|diem don|diem tra|tim xe|tim chuyen|dat ve|dat xe|xem lich|lich chay|co chuyen nao|co xe nao|chon ghe|doi ghe|chot|ngoi ghe|tang 1|tang 2|mo so do)\b/i', $unaccented);
        $isNonTripTopic = $isAskingContextRecall
            || $isAskingTripSlotRecall
            || $isPolicyOrPromoQuestionOnly
            || (
                (bool) preg_match('/\b(diem tich luy|tich diem|hang the|hang thanh vien|toi la ai|nho toi|lich su dat|ho so|voucher|ma giam|uu dai|thu cung|cho meo|hanh ly|quen do|mat do|that lac|tre em|em be|hoan tien|chinh sach|quy dinh|xe may|gui hang|wifi|tien nghi|bac tai|tai xe|hotline|tong dai|van phong|dia chi|khieu nai|sao.*tre|xe tre|cham|doi mat khau|dang nhap|dang ky|tao tai khoan|xe nam|xe ngoi|ghe ngoi)\b/i', $unaccented)
                && !$hasTripProgressThisTurn
            );

        $matchingTrips = $isNonTripTopic ? [] : $this->findMatchingTrips($message, $history, $memory);

        if ($isAskingContextRecall) {
            if (!empty($memory['companion_motion_sickness']) && empty($memory['self_motion_sickness'])) {
                $compRecallLbl = $memory['companion_label'] ?? 'bạn của anh/chị';
                $recallAns = "Dạ không phải anh/chị ạ — lúc nãy anh/chị có nhắn là **{$compRecallLbl} bị say xe** (nên em mới ghi chú ưu tiên Tầng 1 cho {$compRecallLbl} đỡ say), chứ bản thân anh/chị chưa báo say xe ạ!";
            } elseif (!empty($memory['self_motion_sickness'])) {
                $recallAns = "Dạ có ạ, ở các lượt trước anh/chị có nhắc đến việc bị **say xe** nên em tự động ghi chú để ưu tiên Tầng 1 cho mình. Nếu hiện tại anh/chị **không bị say xe** hoặc muốn chọn lên Tầng 2 có rèm riêng tư thì cứ nhắn em bỏ ghi chú say xe ngay nhé!";
            } else {
                $recallAns = "Dạ hoàn toàn không ạ! Em vừa kiểm tra lại toàn bộ lịch sử trò chuyện thì **anh/chị chưa hề nói bị say xe** trước đó — xin lỗi nếu hệ thống phản hồi nhầm làm anh/chị khó chịu nhé! Mình đang xem chuyến nào, anh/chị cứ chọn thẳng ghế hoặc tầng mình thích ạ.";
            }
            return response()->json([
                'reply' => $recallAns,
                'suggestions' => ['Tôi không bị say xe', 'Mở sơ đồ ghế', 'Chọn tầng 2 có rèm'],
                'trips' => [],
                'booking_state' => $bookingState,
                'source' => 'context-recall-truthful',
            ]);
        }

        if ($isAskingTripSlotRecall) {
            $summaryBullets = [];
            if (!empty($memory['current_destination'])) {
                $origRec = !empty($memory['origin_explicit']) ? ($memory['current_origin'] ?? 'Đà Nẵng') : 'Chưa chọn điểm đi';
                $summaryBullets[] = "• **Tuyến xe:** {$origRec} ➔ {$memory['current_destination']}";
            }
            if (!empty($memory['has_date']) || !empty($memory['has_time'])) {
                $dtRec = !empty($memory['travel_date']) ? Carbon::parse($memory['travel_date'])->format('d/m/Y') : '';
                $tmRec = $memory['travel_specific_time'] ?? (($memory['travel_time_period'] ?? 'all_day') !== 'all_day' ? $memory['travel_time_period'] : '');
                $tmMap = ['morning' => 'Buổi sáng', 'afternoon' => 'Buổi chiều', 'evening' => 'Buổi tối'];
                $tmRec = $tmMap[$tmRec] ?? $tmRec;
                $summaryBullets[] = "• **Khởi hành:** " . trim($tmRec . ($tmRec && $dtRec ? ' • ' : '') . $dtRec);
            }
            if (!empty($memory['pickup_stop_name'])) {
                $summaryBullets[] = "• **Điểm đón:** {$memory['pickup_stop_name']}";
            }
            if (!empty($memory['dropoff_stop_name'])) {
                $summaryBullets[] = "• **Điểm trả:** {$memory['dropoff_stop_name']}";
            }

            $paxAnswer = !empty($memory['has_passenger_count'])
                ? "Dạ em nhớ rõ ạ! Theo thông tin anh/chị đã chia sẻ thì mình đi **{$memory['passenger_count']} người**."
                : "Dạ hiện tại anh/chị chưa báo đi mấy người ạ — anh/chị cho em biết mình đi mấy người để em giữ đúng số ghế nhé!";
            $recBody = !empty($summaryBullets)
                ? "\n\nThông tin chuyến đi em đang giữ cho mình:\n" . implode("\n", $summaryBullets)
                : '';

            $missingTail = [];
            if (empty($memory['pickup_stop_name'])) {
                $missingTail[] = '**điểm đón**';
            }
            if (empty($memory['dropoff_stop_name'])) {
                $missingTail[] = '**điểm trả**';
            }
            $nextPromptRec = !empty($missingTail)
                ? "\n\nAnh/chị bổ sung giúp em " . implode(' và ', $missingTail) . " để em hoàn tất tư vấn ghế nhé!"
                : "\n\nNếu cần đổi thông tin nào hoặc chọn ghế trên sơ đồ, anh/chị cứ nhắn em nhé!";

            return response()->json([
                'reply' => $paxAnswer . $recBody . $nextPromptRec,
                'suggestions' => ['Mở sơ đồ 2 tầng chọn ghế', 'Tôi bị say xe', 'Bạn tự chọn giúp em đi'],
                'trips' => [],
                'booking_state' => $bookingState,
                'source' => 'trip-slot-recall-truthful',
            ]);
        }

        // Nếu đang ở lượt nối tiếp (chốt vé / điểm đón trả / tự chọn ghế / chọn tầng / thanh toán) mà findMatchingTrips rỗng nhưng frontend truyền active_trip_id hợp lệ
        $isFollowupBookingOrSeat = (bool) preg_match('/\b(chot|lay|dat|giu|ok|dong y|rem|tang|ghe|giuong|ngoi gan|canh nhau|sat nhau|say xe|full|100|30|coc|re nhat|so do|ben xe|don tai|tra tai|tu chon|ban chon|em chon|tuy em|tuy ban|luon di)\b/i', $unaccented)
            || !empty($memory['has_pickup_dropoff'])
            || !empty($memory['auto_pick_seat']);
        if (empty($matchingTrips) && !$isNonTripTopic && $activeTripId > 0 && $isFollowupBookingOrSeat) {
            $activeTrip = Trip::with(['route', 'bus', 'bookings.bookingSeats'])
                ->whereIn('status', ['SCHEDULED', 'OPEN_FOR_SALE', 'READY', 'BOARDING'])
                ->where('departure_time', '>=', Carbon::now('Asia/Ho_Chi_Minh'))
                ->find($activeTripId);
            if ($activeTrip) {
                $pax = max(1, (int) ($memory['passenger_count'] ?? 1));
                $preferCheapest = !empty($memory['is_cheapest']) && empty($memory['has_motion_sickness']) && empty($memory['is_elderly']) && empty($memory['is_baby']);
                $wantsApart = !empty($memory['wants_apart']);
                $overrideForFollowup = $preferCheapest ? [] : $activeSeats;
                $matchingTrips = $this->formatTripsForClient(collect([$activeTrip]), $overrideForFollowup, '', $pax, true, $preferCheapest, $wantsApart);
                if (!empty($matchingTrips[0]['recommended_seats'])) {
                    $context['active_seats'] = $matchingTrips[0]['recommended_seats'];
                }
            }
        }

        // Chặn câu "chốt ghế này" / "chốt cho tôi ghế A04" khi CHƯA có tuyến/chuyến nào để giải thích rõ (TUYỆT ĐỐI KHÔNG xin Họ tên/SĐT)
        if (!$isNonTripTopic && empty($memory['current_destination']) && empty($memory['origin_explicit']) && empty($activeTripId) && empty($bookingState['step'])) {
            if (preg_match('/\b(chot|giu|lay|chon)\b.*\b[AB]\d{2}\b|\b(chot ghe|giu ghe|chon ghe|chot.*nay|lay ghe)\b/i', $unaccented)) {
                $askedSeatNote = preg_match('/\b([AB]\d{2})\b/i', strtoupper($message), $mAskS) ? " **`{$mAskS[1]}`**" : '';
                return response()->json([
                    'reply' => "Dạ mỗi **tuyến đường, ngày chạy, khung giờ** và **dòng xe** *(Limousine 22 Phòng Cung Điện hay xe 34–36 Giường)* đều có sơ đồ ghế trống và giá vé khác nhau ạ — nên em chưa biết anh/chị muốn chốt ghế{$askedSeatNote} cho chuyến nào *(cũng chưa kiểm tra được ghế đó trên chuyến của mình còn trống hay đã có khách đặt)*.\n\n"
                        . "Anh/chị cho em biết trước:\n"
                        . "• **Đi từ đâu đến đâu** *(VD: Đà Nẵng đi Huế, Quảng Trị, Quy Nhơn...)*\n"
                        . "• **Ngày đi & khung giờ** mong muốn\n\n"
                        . "Có thông tin chuyến xong em kiểm tra đúng ghế{$askedSeatNote} và mở sơ đồ 2 tầng cho mình xem ngay ạ!",
                    'suggestions' => ['Đà Nẵng đi Huế ngày mai', 'Đà Nẵng đi Quảng Trị ngày mai', 'Đà Nẵng đi Quy Nhơn ngày mai'],
                    'trips' => [],
                    'source' => 'ask-trip-before-seat',
                ]);
            }
            $consultEarly = $this->handleConsultationFormInquiry($message, $lower, $user, $history, $memory, $matchingTrips);
            if ($consultEarly !== null) {
                return response()->json($consultEarly);
            }
        }

        // Hướng dẫn quy trình đặt vé khi khách hỏi "làm kiểu gì / làm sao / cách đặt vé..." (trả lời đúng trọng tâm rồi mời AI đặt giúp ngay tại chat)
        $isHowToBookAsk = !$isNonTripTopic
            && empty($bookingState['step'])
            && (bool) preg_match('/\b(dat ve|mua ve|dat xe|dat cho|giu cho|dat ghe)\b/i', $unaccented)
            && (bool) preg_match('/\b(lam kieu gi|dat kieu gi|mua kieu gi|kieu gi|lam sao|nhu the nao|cach dat|quy trinh|thu tuc|huong dan dat|tu dat)\b/i', $unaccented)
            && empty($memory['has_date'])
            && empty($memory['has_time']);
        if ($isHowToBookAsk) {
            $howDest = !empty($memory['current_destination']) ? " đi **{$memory['current_destination']}**" : '';
            $howOrig = !empty($memory['origin_explicit']) ? ($memory['current_origin'] ?: 'Đà Nẵng') : 'Đà Nẵng';
            $howStops = !empty($memory['current_destination'])
                ? $this->resolveMatchedRouteAndStops($howOrig, $memory['current_destination'], $context['routes'] ?? null, true)
                : null;
            $howStopsNote = '';
            if (!empty($howStops)) {
                $pCsv = !empty($howStops['pickup_stops']) ? implode(' / ', $howStops['pickup_stops']) : "Bến xe {$howStops['origin']}";
                $dCsv = !empty($howStops['dropoff_stops']) ? implode(' / ', $howStops['dropoff_stops']) : "Bến xe {$howStops['destination']}";
                $howStopsNote = " *(VD tuyến {$howStops['route_name']}: đón tại **{$pCsv}** ➔ trả tại **{$dCsv}**; lưu ý nhà xe không đón tận nhà)*";
            }
            $howSug = !empty($memory['current_destination'])
                ? ["Từ Đà Nẵng đi {$memory['current_destination']} ngày mai", 'Xem giá vé & giờ chạy', 'Chính sách cọc 30%']
                : ['Tôi muốn đặt vé từ Đà Nẵng đi Huế', 'Đà Nẵng đi Quảng Trị ngày mai', 'Chính sách cọc 30%'];
            return response()->json([
                'reply' => "Dạ để đặt vé xe{$howDest} tại **Nhà xe Kiến Trúc KTD**, anh/chị chỉ cần làm theo **4 bước đơn giản** sau ạ:\n\n"
                    . "1. **Chọn chuyến & ngày giờ:** Chọn điểm xuất phát, điểm đến{$howDest}, ngày đi, khung giờ và số lượng người đi.\n"
                    . "2. **Chọn bến/trạm đón – trả cố định:** Chọn đúng điểm đón và điểm trả phù hợp{$howStopsNote}.\n"
                    . "3. **Chọn giường trên sơ đồ 2 tầng:** Tất cả 10 xe đều là xe giường nằm cao cấp 2 tầng (nếu bị say xe hoặc đi cùng người lớn tuổi sẽ được ưu tiên tầng 1 êm nhất).\n"
                    . "4. **Đăng nhập & Thanh toán giữ chỗ:** Đăng nhập/đăng ký (xác thực SĐT & Gmail), sau đó chọn **Thanh toán 100%** (được áp mã ưu đãi nếu có) hoặc **Cọc trước 30%** qua VietQR MBBank — vé QR & hóa đơn PDF sẽ được gửi tự động về Gmail của mình.\n\n"
                    . "Ngoài ra, anh/chị **không cần tự tìm thao tác đâu ạ — em có thể hỗ trợ mình đặt xe ngay tại khung chat này luôn**! Chỉ cần nhắn cho em biết mình **xuất phát từ đâu**, dự định đi **ngày nào** và **đi mấy người**, em tra chuyến và giữ chỗ giúp mình ngay nhé! 😊",
                'suggestions' => $howSug,
                'trips' => [],
                'source' => 'how-to-book-guide',
            ]);
        }

        // Nhận diện câu hỏi thông tin tự nhiên (điểm đón/trả khác, giá, giờ chạy, thắc mắc...) để KHÔNG bị kẹt vào form chốt ghế cứng
        $isFollowupInfoQuestion = (
            str_contains($message, '?')
            || (bool) preg_match('/\b(khong con|con diem|con tram|con.*khac|co.*khac|diem tra nao|diem don nao|co nhung diem|tram nao|ben nao|o dau|bao nhieu|may gio|may tieng|bao lau|tai sao|vi sao|nghia la|nhu the nao|the nao|la gi|co phai|khac a|nua a|nua khong|khong a|co trung chuyen)\b/i', $unaccented)
        ) && !preg_match('/\b(chot|thanh toan|coc|huy ve)\b/i', $unaccented);

        // ĐÃ ĐỦ THÔNG TIN CỐT LÕI (tuyến, ngày/giờ, số người, điểm đón & điểm trả) mà khách chưa báo lưu ý riêng:
        // Tư vấn ghế 2 tầng ngay lập tức + mở sẵn sơ đồ 2 tầng cho khách chọn luôn (KHÔNG bắt nhắn thừa "không có lưu ý"!)
        $wantsEarlySeatConsult = self::wantsSeatRecommendation($message, $memory);
        $currentTurnUpdatedPax = self::hasTwoPersonCompanionPhrase($message, $unaccented)
            || (bool) preg_match('/\b(\d+\s*(?:nguoi|ve|ghe|cho|ban|khach)|(?:mot|hai|ba|bon|nam|sau)\s*(?:nguoi|ve|ghe|cho|ban|khach)|1\s*minh|mot\s*minh|sua\s*lai|doi\s*lai|cap\s*nhat|thay\s*doi|them\s*(?:1|mot)?\s*(?:nguoi|ve|ghe|cho|khach|con|be))\b/i', $unaccented);
        $canOpenConsultMapStep = empty($bookingState['step'])
            || (($bookingState['step'] ?? '') === 'VIEWING_SEAT_MAP' && $currentTurnUpdatedPax);
        if (
            !$isNonTripTopic
            && !$isFollowupInfoQuestion
            && !$wantsEarlySeatConsult
            && !empty($memory['has_all_core_trip_info'])
            && empty($memory['has_care_note_answered'])
            && !preg_match('/\b[AB]\d{2}\b/i', $message)
            && empty($activeSeats)
            && $canOpenConsultMapStep
            && count($matchingTrips) === 1
        ) {
            $tGate = $matchingTrips[0];
            $routeLbl = $tGate['route_name'] ?? (($memory['current_origin'] ?? 'Đà Nẵng') . ' ➔ ' . ($memory['current_destination'] ?? ''));
            $timeLbl = $tGate['time_str'] ?? '';
            $dateLbl = $tGate['date_str'] ?? '';
            $busTypeLbl = $tGate['bus_type'] ?? 'Xe giường nằm cao cấp 2 tầng';
            $paxLbl = max(1, (int) ($memory['passenger_count'] ?? 1));
            $pickLbl = $memory['pickup_stop_name'] ?? 'Bến xe đi';
            $dropLbl = $memory['dropoff_stop_name'] ?? 'Bến xe đến';
            $f1GatePrice = $tGate['price_formatted'] ?? '160.000đ';
            $f2GatePrice = $tGate['floor2_price_formatted'] ?? '150.000đ';

            $availF1Gate = array_values((array) ($tGate['vacant_f1_seats'] ?? []));
            $availF2Gate = array_values((array) ($tGate['vacant_f2_seats'] ?? []));
            $f1PairsGate = [['A04', 'A06'], ['A07', 'A08'], ['A04', 'A05'], ['A05', 'A06'], ['A10', 'A11'], ['A01', 'A02'], ['A02', 'A03']];
            $f2PairsGate = [['B04', 'B05'], ['B05', 'B06'], ['B07', 'B08'], ['B08', 'B09'], ['B01', 'B02'], ['B02', 'B03']];

            $recGateSeats = array_values((array) ($tGate['recommended_seats'] ?? []));
            $sampleF1Seats = (!empty($recGateSeats) && str_starts_with((string) $recGateSeats[0], 'A') && count($recGateSeats) >= $paxLbl)
                ? array_slice($recGateSeats, 0, $paxLbl)
                : $this->selectPreferredSeatsFromPool($availF1Gate, [], ['A04', 'A06', 'A07', 'A08', 'A02', 'A05', 'A10', 'A11'], $f1PairsGate, $paxLbl);
            $sampleF2Seats = $this->selectPreferredSeatsFromPool($availF2Gate, [], ['B04', 'B05', 'B06', 'B07', 'B08', 'B02', 'B03'], $f2PairsGate, $paxLbl);
            $sampleF1Txt = !empty($sampleF1Seats) ? " *(vị trí đẹp giữa xe còn trống: **" . implode(', ', $sampleF1Seats) . "**)*" : '';
            $sampleF2Txt = !empty($sampleF2Seats) ? " *(vị trí giữa xe còn trống: **" . implode(', ', $sampleF2Seats) . "**)*" : '';
            $combinedRawGate = (string) ($memory['combined_user_text'] ?? $message);
            $hasChildMentionGate = (bool) preg_match('/(?:đi\s+(?:cùng|với)|cùng|với|thêm|kèm|đưa|chở)\s+(?:với\s+|thêm\s+)?(?:1\s+|một\s+|đứa\s+|bé\s+)?con\b|\b(?:con\s*(?:trai|gái|nhỏ|tôi|tui|mình|của\s*(?:tôi|tui|mình|em))|em\s*bé|trẻ\s*em|trẻ\s*nhỏ)\b/ui', $combinedRawGate);
            $childNoteGate = $hasChildMentionGate
                ? "\n• *Lưu ý trẻ em đi cùng: Bé dưới 5 tuổi (< 1,1m) được miễn phí nằm chung giường với người lớn; từ 5 tuổi trở lên cần đặt **{$paxLbl} giường riêng** (nên ưu tiên **Tầng 1** sát sàn cho bé dễ lên xuống an toàn ạ).*"
                : '';

            $consultCards = $matchingTrips;
            $consultCards[0]['show_seat_map'] = true;
            $consultCards[0]['no_preselect'] = true;
            $consultCards[0]['recommended_seats'] = [];

            $lockSampleSug = !empty($sampleF1Seats) ? "Chốt ghế " . implode(', ', $sampleF1Seats) : 'Bạn tự chọn giúp em đi';

            return response()->json([
                'reply' => "Dạ em đã ghi nhận đầy đủ thông tin chuyến **{$routeLbl}** (**{$timeLbl} • {$dateLbl}**, **{$paxLbl} người**, đón **{$pickLbl}** ➔ trả **{$dropLbl}** — dòng xe **{$busTypeLbl}**).\n\n"
                    . "🛏️ **Tư vấn chọn giường phù hợp cho {$paxLbl} hành khách:**\n"
                    . "• **Tầng 1 (Dãy A — {$f1GatePrice}/vé):** Sàn thấp sát trọng tâm xe nên êm ái giảm xóc 98%, bước lên xuống rất thuận tiện{$sampleF1Txt}.\n"
                    . "• **Tầng 2 (Dãy B — {$f2GatePrice}/vé):** Không gian thoáng mát, yên tĩnh ngắm cảnh và giá tiết kiệm hơn{$sampleF2Txt}.{$childNoteGate}\n\n"
                    . "Anh/chị có thể **bấm chọn ghế trực tiếp trên sơ đồ 2 tầng bên dưới** rồi nhấn giữ chỗ ngay ạ.\n"
                    . "• **Lưu ý riêng:** nếu bạn có bị say xe, đi cùng trẻ nhỏ, người lớn tuổi, cần yên tĩnh... để em có thể phân tích và sắp xếp vị trí giường phù hợp nhất với nhu cầu của anh/chị.",
                'suggestions' => [$lockSampleSug, 'Tôi bị say xe', 'Đi cùng người già / trẻ em', 'Bạn tự chọn giúp em đi'],
                'trips' => $consultCards,
                'booking_state' => [
                    'step' => 'VIEWING_SEAT_MAP',
                    'trip_id' => (int) ($tGate['id'] ?? 0),
                    'passenger_count' => $paxLbl,
                    'seats' => [],
                    'pickup_stop_name' => $pickLbl,
                    'dropoff_stop_name' => $dropLbl,
                ],
                'source' => 'core-ready-seat-consult-map',
            ]);
        }

        // Nếu khách đã chốt đủ tuyến + chuyến duy nhất + điểm đón/trả (kèm điều kiện đã có nhu cầu rõ ràng hoặc nhờ AI tự chọn)
        $hasStopsResolved = !empty($memory['pickup_stop_name']) && !empty($memory['dropoff_stop_name']);
        $hasSayXeVsCurtainConflictNow = !empty($memory['has_motion_sickness'])
            && (!empty($memory['is_rieng_tu']) || (bool) preg_match('/\b(rem|co rem|rieng tu|kin dao)\b/i', $unaccented))
            && empty($memory['explicit_floor1'])
            && empty($memory['explicit_floor2'])
            && empty($memory['is_insisting_rieng_tu']);
        $justTriggeredStopsOrAuto = self::hasElderlyIndicator($message, $unaccented)
            || (bool) preg_match('/\b(ca\s*(2|hai)|ben xe|don tai|tra tai|dong ha|hai lang|ql1a|doc\s*t[ru]?uyen|trung chuyen|van phong|566 nui thanh|say xe|rieng tu|rem che|nguoi gia|lon tuoi|tre em|em be|re nhat|dat nhat|tang 1|tang 2|tu chon|ban chon|em chon|tuy em|tuy ban|chon giup|chon ho|chon luon|luon di|di voi|cung voi|dung roi|phai roi|chinh xac)\b/i', $unaccented)
            || (empty($bookingState['step']) && (bool) preg_match('/\b(\d{1,2}\s*(?:h|gio|:)|\d{1,2}:\d{2}|chuyen\s*\d{1,2}|sang|chieu|toi)\b/i', $unaccented));
        $hasExplicitSeatInMsg = (bool) preg_match('/\b[AB]\d{2}\b/i', $message);
        $isExplicitSeatOrOrderLockInMsg = (bool) preg_match('/\b(chot\s*(ghe|cho|ve|don|luon|di|nha|nhe)|giu\s*(ghe|cho|ve)|thanh toan|coc)\b/i', $unaccented)
            || ((($bookingState['step'] ?? '') === 'VIEWING_SEAT_MAP') && (bool) preg_match('/\b(chot|giu|ok|dong y)\b/i', $unaccented));
        $isExplicitLockInMsg = $isExplicitSeatOrOrderLockInMsg || (bool) preg_match('/\b(chot|giu|thanh toan|coc)\b/i', $unaccented);
        $canAutoLockAndAskPayment = !$hasSayXeVsCurtainConflictNow
            && (!empty($memory['has_special_care_pref'])
                || !empty($memory['auto_pick_seat'])
                || $hasExplicitSeatInMsg
                || !empty($activeSeats));
        if (
            !$isNonTripTopic
            && !$isFollowupInfoQuestion
            && !empty($memory['has_all_core_trip_info'])
            && !empty($memory['has_care_note_answered'])
            && $hasStopsResolved
            && $justTriggeredStopsOrAuto
            && $canAutoLockAndAskPayment
            && empty($memory['wants_self_pick_seat'])
            && !empty($matchingTrips)
            && count($matchingTrips) === 1
            && !empty($matchingTrips[0]['id'])
            && !empty($matchingTrips[0]['recommended_seats'])
            && !preg_match('/\b(hoi|gia|so sanh|phan van|khong biet|chua chon)\b/i', $unaccented)
        ) {
            $readyTrip = Trip::with(['route.stops', 'bus', 'bookings.bookingSeats'])->find((int) $matchingTrips[0]['id']);
            if ($readyTrip) {
                $readySeats = !empty($activeSeats) ? $activeSeats : $matchingTrips[0]['recommended_seats'];
                $stopIds = $this->resolveStopIdsForTrip($readyTrip, $memory['pickup_stop_name'] ?? null, $memory['dropoff_stop_name'] ?? null);
                $authIssue = $this->checkBookingAuthRequirements($user);
                if ($authIssue !== null) {
                    $routeName = $readyTrip->route?->name ?? 'Đà Nẵng ⇄ Miền Trung';
                    $timeStr = Carbon::parse($readyTrip->departure_time)->format('H:i d/m');
                    if ($hasExplicitSeatInMsg && $isExplicitLockInMsg) {
                        return response()->json($this->buildAuthGateResponse($authIssue['mode'], [
                            'trip_id' => $readyTrip->id,
                            'seats' => $readySeats,
                            'pickup_stop_id' => $stopIds['pickup_stop_id'],
                            'dropoff_stop_id' => $stopIds['dropoff_stop_id'],
                            'pickup_stop_name' => $memory['pickup_stop_name'] ?? null,
                            'dropoff_stop_name' => $memory['dropoff_stop_name'] ?? null,
                            'route_name' => $routeName,
                            'time_str' => $timeStr,
                            'resume_message' => $message,
                        ], 'instant-seat-lock-auth-required'));
                    }
                    // Khách vãng lai chưa chốt: mở sơ đồ 2 tầng & tư vấn ghế thoải mái để khách xem/chọn (chỉ yêu cầu đăng nhập khi bấm chốt)
                    $guestBrowseCard = $matchingTrips;
                    $guestBrowseCard[0]['show_seat_map'] = true;
                    $guestBrowseCard[0]['no_preselect'] = empty($memory['has_special_care_pref']);
                    if ($guestBrowseCard[0]['no_preselect']) {
                        $guestBrowseCard[0]['recommended_seats'] = [];
                    }
                    $guestBrowseCard[0]['motion_sickness_alert'] = !empty($memory['has_motion_sickness']);
                    $seatAdviceGuest = !empty($matchingTrips[0]['ai_seat_advice'])
                        ? $matchingTrips[0]['ai_seat_advice']
                        : $this->buildSeatAdvice($readySeats, max(1, (int) ($memory['passenger_count'] ?? 1)), !empty($memory['has_motion_sickness']), !empty($memory['is_baby']), !empty($memory['is_elderly']));
                    $guestSeatCsv = implode(', ', $readySeats);
                    $conflictAskGuest = !empty($memory['passenger_conflict_question']) ? "\n\n{$memory['passenger_conflict_question']}" : '';
                    return response()->json([
                        'reply' => "Dạ với chuyến **{$routeName}** (**{$timeStr}**) — đón **{$memory['pickup_stop_name']}** ➔ trả **{$memory['dropoff_stop_name']}**, em tư vấn mình vị trí **{$guestSeatCsv}** *(Giá: **{$guestBrowseCard[0]['price_formatted']}/vé**)*:\n"
                            . "• 💡 {$seatAdviceGuest}\n\n"
                            . "Em đã mở sẵn **sơ đồ giường 2 tầng** bên dưới để anh/chị xem & tự chọn lại ghế thoải mái; khi nào chốt giữ ghế anh/chị bấm **⚡ Giữ ghế đã chọn (5 Phút)** để đăng nhập và khóa chỗ nhé!{$conflictAskGuest}",
                        'trips' => $guestBrowseCard,
                        'booking_state' => [
                            'step' => 'VIEWING_SEAT_MAP',
                            'trip_id' => $readyTrip->id,
                            'seats' => $guestBrowseCard[0]['no_preselect'] ? [] : $readySeats,
                            'pickup_stop_name' => $memory['pickup_stop_name'] ?? null,
                            'dropoff_stop_name' => $memory['dropoff_stop_name'] ?? null,
                        ],
                        'suggestions' => !empty($memory['passenger_conflict_question'])
                            ? ["Đặt 2 vé ghế {$guestSeatCsv}", 'Chỉ giữ 1 vé thôi', 'Mở sơ đồ ghế']
                            : ["Chốt ghế {$guestSeatCsv}", 'Mở sơ đồ ghế'],
                        'source' => 'guest-seat-consult-open-map',
                    ]);
                }

                // Nếu khách mới chọn/chốt giờ chuyến + khai báo lưu ý (VD: "chốt chuyến 7:15", "tôi bị say xe")
                // mà CHƯA chọn số ghế cụ thể hoặc chưa bấm chốt đơn -> luôn mở sơ đồ 2 tầng + giải thích lý do ưu tiên giường trước khi sang bước thanh toán!
                $shouldSuggestWithMapFirst = !$isExplicitSeatOrOrderLockInMsg
                    && !$hasExplicitSeatInMsg
                    && empty($memory['auto_pick_seat']);
                if ($shouldSuggestWithMapFirst) {
                    $suggestCards = $matchingTrips;
                    $suggestCards[0]['show_seat_map'] = true;
                    $suggestCards[0]['no_preselect'] = false;
                    $suggestCards[0]['recommended_seats'] = $readySeats;
                    $suggestCards[0]['motion_sickness_alert'] = !empty($memory['has_motion_sickness']);

                    $seatCountSug = max(1, count($readySeats));
                    $seatCsvSug = implode(', ', $readySeats);
                    $routeSug = $suggestCards[0]['route_name'] ?? ($readyTrip->route?->name ?? 'Đà Nẵng ⇄ Miền Trung');
                    $timeSug = $suggestCards[0]['time_str'] ?? Carbon::parse($readyTrip->departure_time)->format('H:i');
                    $dateSug = $suggestCards[0]['date_str'] ?? Carbon::parse($readyTrip->departure_time)->format('d/m/Y');
                    $fareSug = $this->computeFareBreakdown($readyTrip, $readySeats, $user, null);
                    $unitSugInt = $seatCountSug > 0 ? (int) round(($fareSug['subtotal'] ?? 0) / $seatCountSug) : 160000;
                    $unitSugFmt = number_format($unitSugInt, 0, ',', '.') . 'đ';
                    $totalSugFmt = number_format((int) ($fareSug['subtotal'] ?? $unitSugInt * $seatCountSug), 0, ',', '.') . 'đ';
                    $priceClauseSug = $seatCountSug > 1
                        ? "**{$unitSugFmt}/vé** × {$seatCountSug} vé = **{$totalSugFmt}**"
                        : "**{$unitSugFmt}/vé**";
                    $pickSug = $memory['pickup_stop_name'] ?? 'Bến xe xuất phát';
                    $dropSug = $memory['dropoff_stop_name'] ?? 'Bến xe đến';

                    if (!empty($memory['has_motion_sickness'])) {
                        $whoSayXeSug = (!empty($memory['companion_motion_sickness']) && empty($memory['self_motion_sickness']))
                            ? ($memory['companion_label'] ?? 'bạn của anh/chị')
                            : 'anh/chị';
                        $naturalReason = "Bởi vì **{$whoSayXeSug} bị say xe** nên em ưu tiên chọn giường **Tầng 1 (dãy A)** ở khu vực giữa xe sát trọng tâm để giảm rung chấn êm ái nhất; còn **Tầng 2** nằm ở trên cao sẽ dễ rung lắc và dễ bị say xe hơn ạ.";
                    } elseif (!empty($memory['is_elderly']) || !empty($memory['is_baby'])) {
                        $whoCareSug = !empty($memory['is_elderly']) ? 'người lớn tuổi' : 'trẻ nhỏ';
                        $naturalReason = "Bởi vì đi cùng **{$whoCareSug}** nên em ưu tiên chọn giường **Tầng 1 (dãy A)** sát sàn, bước lên xuống an toàn thuận tiện và êm ái hơn nhiều so với Tầng 2 ạ.";
                    } elseif (!empty($memory['is_cheapest'])) {
                        $naturalReason = "Vì anh/chị ưu tiên **giá vé tiết kiệm nhất** nên em chọn giường **Tầng 2 (dãy B)** thoáng mát, vẫn đầy đủ tiện nghi mà giá mềm hơn Tầng 1 ạ.";
                    } elseif (!empty($memory['wants_apart'])) {
                        $naturalReason = "Theo yêu cầu **ngồi tách biệt nhau**, em đã xếp **{$seatCountSug} vị trí tách riêng** để mỗi người có không gian thoải mái nhất ạ.";
                    } else {
                        $naturalReason = "Đây là vị trí thoáng, êm và thuận tiện nhất còn trống trên xe theo đúng nhu cầu của mình ạ.";
                    }

                    $conflictAskSug = !empty($memory['passenger_conflict_question']) ? "\n\n{$memory['passenger_conflict_question']}" : '';
                    $replySug = "Dạ với chuyến **{$routeSug}** (**{$timeSug} • {$dateSug}**, đón **{$pickSug}** ➔ trả **{$dropSug}**), em gợi ý chọn sẵn cho mình **{$seatCountSug} ghế {$seatCsvSug}** *(giá {$priceClauseSug})*. {$naturalReason}\n\n"
                        . "Nếu anh/chị ưng ý **{$seatCountSug} ghế {$seatCsvSug}** này thì bấm **⚡ Giữ ghế đã chọn (5 Phút)** hoặc nhắn **\"chốt ghế {$seatCsvSug}\"** để em kiểm tra mã ưu đãi tài khoản và chuyển sang bước thanh toán nhé! Còn nếu muốn chọn vị trí khác, anh/chị cứ xem **sơ đồ 2 tầng bên dưới** để chọn lại **{$seatCountSug} ghế** khác theo ý mình ạ.{$conflictAskSug}";

                    return response()->json([
                        'reply' => $replySug,
                        'trips' => $suggestCards,
                        'booking_state' => [
                            'step' => 'VIEWING_SEAT_MAP',
                            'trip_id' => $readyTrip->id,
                            'passenger_count' => $seatCountSug,
                            'seats' => $readySeats,
                            'pickup_stop_name' => $pickSug,
                            'dropoff_stop_name' => $dropSug,
                        ],
                        'suggestions' => !empty($memory['passenger_conflict_question'])
                            ? ["Đặt 2 vé ghế {$seatCsvSug}", 'Chỉ giữ 1 vé thôi', 'Đổi sang ghế khác']
                            : ["Chốt ghế {$seatCsvSug}", 'Đổi sang ghế khác', 'Xem mã ưu đãi tài khoản'],
                        'source' => 'care-note-seat-suggestion-map',
                    ]);
                }

                $mentionedVoucher = $this->extractVoucherCodeFromText($message);
                $careNoteSummary = $this->buildPreferenceRecallSummary($memory);
                $resolvedSeatAdvice = $this->buildSeatAdvice(
                    $readySeats,
                    max(1, (int) ($memory['passenger_count'] ?? count($readySeats))),
                    !empty($memory['has_motion_sickness']),
                    !empty($memory['is_baby']),
                    !empty($memory['is_elderly'])
                );
                if (!empty($matchingTrips[0]['ai_seat_advice']) && (!empty($memory['is_rieng_tu']) || !empty($memory['is_cheapest']) || !empty($memory['wants_apart']))) {
                    $resolvedSeatAdvice = $matchingTrips[0]['ai_seat_advice'];
                }
                $choiceResp = $this->buildPaymentChoiceResponse($readyTrip, $readySeats, $user, $mentionedVoucher, [
                    'include_seat_map' => false,
                    'pickup_stop_name' => $memory['pickup_stop_name'] ?? null,
                    'dropoff_stop_name' => $memory['dropoff_stop_name'] ?? null,
                    'pickup_stop_id' => $stopIds['pickup_stop_id'],
                    'dropoff_stop_id' => $stopIds['dropoff_stop_id'],
                    'auto_picked' => !empty($memory['auto_pick_seat']),
                    'care_note_summary' => $careNoteSummary,
                    'seat_advice' => $resolvedSeatAdvice,
                ]);
                $choiceResp['source'] = 'ready-with-stops-and-seat-map';
                return response()->json($choiceResp);
            }
        }

        // Nếu khách nêu 1 NGÀY CỤ THỂ (VD: 12/04/2027) trên tuyến hợp lệ nhưng ngày đó hiện CHƯA mở bán chuyến nào -> báo trung thực & gợi ý ngày gần nhất (KHÔNG tự tráo sang ngày khác!)
        if (
            !$isNonTripTopic
            && !$isFollowupInfoQuestion
            && empty($matchingTrips)
            && !empty($memory['origin_explicit'])
            && !empty($memory['current_destination'])
            && !empty($memory['has_date'])
            && !empty($memory['travel_date'])
            && empty($context['active_trip_id'])
        ) {
            $reqDateObj = Carbon::parse($memory['travel_date'], 'Asia/Ho_Chi_Minh');
            $reqDateFmt = $reqDateObj->format('d/m/Y');
            $schedNear = $this->getUpcomingRouteScheduleSummary(
                $memory['current_origin'] ?? 'Đà Nẵng',
                $memory['current_destination'],
                'all_day',
                5
            );
            $nearLines = !empty($schedNear['day_lines'])
                ? "\n\nCác ngày gần nhất đang mở bán trên tuyến **{$memory['current_origin']} ➔ {$memory['current_destination']}**:\n• " . implode("\n• ", array_slice($schedNear['day_lines'], 0, 3))
                : '';
            return response()->json([
                'reply' => "Dạ hiện tại ngày **{$reqDateFmt}** tuyến **{$memory['current_origin']} ➔ {$memory['current_destination']}** chưa mở bán lịch chạy (hoặc đã hết chuyến) ạ.{$nearLines}\n\nAnh/chị có muốn đổi sang một trong các ngày gần nhất ở trên để em kiểm tra ghế giúp mình không ạ?",
                'suggestions' => ['Đổi sang ngày mai', 'Đi ngày kia', 'Xem lịch cuối tuần'],
                'trips' => [],
                'source' => 'date-no-trips-available',
            ]);
        }

        // =========================================================================
        // 1. ƯU TIÊN GỌI GEMINI API KÈM FUNCTION CALLING (ACTIONABLE AI)
        // =========================================================================
        $geminiKey = $this->getGeminiApiKey();

        if (!empty($geminiKey)) {
            $geminiReply = $this->callGeminiApi($message, $user, $context, $geminiKey, $matchingTrips, $history, $memory);
            if ($geminiReply) {
                $gText = (string) ($geminiReply['reply'] ?? '');

                // Nếu Gemini trả text hỏi khách đã đăng nhập chọn 30% hay 100% mà chưa gắn thẻ payment_choice -> nâng cấp sang form payment_choice
                $authIssueForPay = $this->checkBookingAuthRequirements($user);
                $gAsksPaymentMode = $authIssueForPay === null
                    && empty($geminiReply['payment_choice'])
                    && empty($geminiReply['qr_data'])
                    && (
                        (bool) preg_match('/((30%|cọc|đặt cọc).{0,220}(100%|full)|(100%|full).{0,220}(30%|cọc|đặt cọc))/ius', $gText)
                        || ($user && !empty($user->phone) && !empty($memory['has_all_core_trip_info']) && !empty($memory['has_care_note_answered']) && preg_match('/(Họ tên và Số điện thoại|giữ chỗ.*ghế|tổng tiền vé)/iu', $gText))
                    );
                if ($gAsksPaymentMode && count($matchingTrips) === 1 && !empty($matchingTrips[0]['id']) && !$hasSayXeVsCurtainConflictNow) {
                    $gTrip = Trip::with(['route.stops', 'bus', 'bookings.bookingSeats'])->find((int) $matchingTrips[0]['id']);
                    $gSeats = !empty($activeSeats)
                        ? $activeSeats
                        : (!empty($matchingTrips[0]['recommended_seats']) ? $matchingTrips[0]['recommended_seats'] : []);
                    if (empty($gSeats) && preg_match_all('/\b([AB]\d{2})\b/i', $message . ' ' . $gText, $mGSeats)) {
                        $gSeats = array_values(array_unique(array_map('strtoupper', $mGSeats[1])));
                    }
                    if ($gTrip && !empty($gSeats)) {
                        $upgradedAdvice = $this->buildSeatAdvice(
                            $gSeats,
                            max(1, (int) ($memory['passenger_count'] ?? count($gSeats))),
                            !empty($memory['has_motion_sickness']),
                            !empty($memory['is_baby']),
                            !empty($memory['is_elderly'])
                        );
                        $upgradedChoice = $this->buildPaymentChoiceResponse($gTrip, $gSeats, $user, $this->extractVoucherCodeFromText($message), [
                            'include_seat_map' => false,
                            'pickup_stop_name' => $memory['pickup_stop_name'] ?? null,
                            'dropoff_stop_name' => $memory['dropoff_stop_name'] ?? null,
                            'care_note_summary' => $this->buildPreferenceRecallSummary($memory),
                            'seat_advice' => $upgradedAdvice,
                        ]);
                        $upgradedChoice['source'] = ($geminiReply['source'] ?? 'gemini-live') . '-payment-card';
                        return response()->json($upgradedChoice);
                    }
                }

                $replyLower = mb_strtolower($gText, 'UTF-8');
                $looksLikeClarifyOrRefusal = (bool) preg_match('/(xin lỗi|hủy tìm kiếm|dự định xuất phát từ đâu|xuất phát từ đâu|bắt đầu đi từ đâu|đi từ đâu|chưa khai thác|không có dịch vụ|chưa có chuyến|cho em hỏi thêm|bạn muốn đi ngày nào)/u', $replyLower);
                $hasTimeSelectedForAttach = !empty($memory['has_time']) || !empty($memory['excluded_periods']['morning']) || !empty($memory['excluded_periods']['afternoon']) || !empty($memory['excluded_periods']['evening']);
                $isStillPickingHour = !$hasTimeSelectedForAttach && (count($matchingTrips) > 1 || (is_array($geminiReply['trips'] ?? null) && count($geminiReply['trips']) > 1));
                $gInvitesSeatPick = (bool) preg_match('/(chọn nằm tầng|mã ghế|sơ đồ|tầng 1|tầng 2|\b[AB]\d{2}\b)/iu', $gText);
                $wantsSeatAny = self::wantsSeatRecommendation($message, $memory) || $gInvitesSeatPick;

                $attachedTrips = (!empty($geminiReply['trips']) && is_array($geminiReply['trips']))
                    ? ($isStillPickingHour ? [] : $geminiReply['trips'])
                    : (($isNonTripTopic || $looksLikeClarifyOrRefusal || $isStillPickingHour) ? [] : $matchingTrips);

                $incompleteCoreOrCare = !$wantsSeatAny && (
                    empty($memory['has_care_note_answered'])
                    || empty($memory['has_passenger_count'])
                    || ((empty($memory['pickup_stop_name']) || empty($memory['dropoff_stop_name'])) && empty($memory['has_special_care_pref']))
                );
                if (!empty($geminiReply['payment_choice']) || !empty($geminiReply['qr_data']) || $incompleteCoreOrCare) {
                    $attachedTrips = [];
                } elseif (!empty($attachedTrips)) {
                    if ($gInvitesSeatPick || $wantsSeatAny || !empty($memory['wants_self_pick_seat']) || !empty($memory['is_seat_change_request']) || $hasSayXeVsCurtainConflictNow) {
                        if (!empty($attachedTrips[0])) {
                            $attachedTrips[0]['show_seat_map'] = true;
                            $attachedTrips[0]['motion_sickness_alert'] = !empty($memory['has_motion_sickness']);
                            if ($hasSayXeVsCurtainConflictNow || !empty($memory['wants_self_pick_seat'])) {
                                $attachedTrips[0]['no_preselect'] = true;
                                $attachedTrips[0]['recommended_seats'] = [];
                            } elseif (!empty($memory['requested_seats'])) {
                                $reqPairInfo = $this->resolveRequestedSeatPairForCard(
                                    $attachedTrips[0],
                                    (array) $memory['requested_seats'],
                                    max(1, (int) ($memory['passenger_count'] ?? 1))
                                );
                                if (!empty($reqPairInfo['paired_seats'])) {
                                    $attachedTrips[0]['recommended_seats'] = $reqPairInfo['paired_seats'];
                                    $attachedTrips[0]['no_preselect'] = false;
                                } else {
                                    $attachedTrips[0]['no_preselect'] = true;
                                    $attachedTrips[0]['recommended_seats'] = [];
                                }
                            } elseif ($gInvitesSeatPick && (empty($memory['has_special_care_pref']) || empty($attachedTrips[0]['recommended_seats']))) {
                                $attachedTrips[0]['no_preselect'] = true;
                                $attachedTrips[0]['recommended_seats'] = [];
                            } else {
                                $attachedTrips[0]['no_preselect'] = false;
                            }
                        }
                    } elseif (!empty($activeSeats)) {
                        $attachedTrips = array_map(function ($t) {
                            $t['show_seat_map'] = false;
                            return $t;
                        }, $attachedTrips);
                    }
                }

                $payload = [
                    'reply' => $geminiReply['reply'],
                    'suggestions' => $geminiReply['suggestions'] ?? ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%', 'Ưu đãi sinh viên'],
                    'trips' => $attachedTrips,
                    'source' => $geminiReply['source'] ?? 'gemini-live',
                ];
                if (!empty($geminiReply['detected_passenger_count'])) {
                    $payload['detected_passenger_count'] = (int) $geminiReply['detected_passenger_count'];
                }
                if (!empty($geminiReply['qr_data'])) {
                    $payload['qr_data'] = $geminiReply['qr_data'];
                }
                if (!empty($geminiReply['action'])) {
                    $payload['action'] = $geminiReply['action'];
                }
                if (!empty($geminiReply['booking_state'])) {
                    $payload['booking_state'] = $geminiReply['booking_state'];
                }
                if (!empty($geminiReply['user_bookings'])) {
                    $payload['user_bookings'] = $geminiReply['user_bookings'];
                }
                if (!empty($geminiReply['payment_choice'])) {
                    $payload['payment_choice'] = $geminiReply['payment_choice'];
                }
                return response()->json($payload);
            }
        }

        // =========================================================================
        // 2. ĐỘNG CƠ CỤC BỘ DỰ PHÒNG THÔNG MINH THEO BỘ NHỚ HỘI THOẠI (SLOT-FILLING)
        // (Các bước OTP / AWAITING_CUSTOMER_INFO đã được xử lý ở mục 0.3 phía trên)
        // =========================================================================

        // 2.0. Nếu khách hỏi về điểm đón / điểm trả của tuyến đang nói trong lịch sử (kể cả chưa đăng nhập & không nhắc lại tên tuyến) -> Trả lời thẳng danh sách điểm đón/trả thực tế của tuyến đó!
        $asksStopsQuestion = (bool) preg_match('/\b(khong con.*(?:diem|tram|ben)|con.*(?:diem|tram|ben).*(?:nao|khac)|(?:diem|tram|ben).*(?:khac|nao)|co nhung (?:diem|tram|ben)|co cac (?:diem|tram|ben)|co may (?:diem|tram|ben)|tra o dau|don o dau|co.*trung chuyen.*khong)\b/i', $unaccented)
            || (str_contains($message, '?') && (bool) preg_match('/\b(diem tra|diem don|tram tra|tram don|tram|ben|trung chuyen)\b/i', $unaccented));
        if ($asksStopsQuestion && !empty($memory['current_destination']) && !preg_match('/\b(chot|thanh toan|coc)\b/i', $unaccented)) {
            $stopsRoute = $this->resolveMatchedRouteAndStops(
                $memory['current_origin'] ?? 'Đà Nẵng',
                $memory['current_destination'],
                $context['routes'] ?? null,
                true
            );
            if ($stopsRoute) {
                $asksDropoffFocus = (bool) preg_match('/\b(diem tra|tram tra|noi tra|tra khach|ben tra)\b/i', $unaccented)
                    && !preg_match('/\b(diem don|tram don|noi don|don khach)\b/i', $unaccented);
                $asksPickupFocus = (bool) preg_match('/\b(diem don|tram don|noi don|don khach|trung chuyen)\b/i', $unaccented)
                    && !$asksDropoffFocus;

                $routeLblStops = $stopsRoute['route_name'];
                $pickListTxt = !empty($stopsRoute['pickup_stops']) ? "• " . implode("\n• ", $stopsRoute['pickup_stops']) : "• Bến xe Trung tâm";
                $dropListTxt = !empty($stopsRoute['dropoff_stops']) ? "• " . implode("\n• ", $stopsRoute['dropoff_stops']) : "• Bến xe đến";

                if ($asksDropoffFocus) {
                    $stopsAnswer = "Dạ tuyến **{$routeLblStops}** hiện có đúng **" . count($stopsRoute['dropoff_stops']) . " điểm trả cố định** sau ạ *(hiện chưa có thêm điểm trả khác và nhà xe KHÔNG hỗ trợ trung chuyển tận nơi tại nhà)*:\n\n"
                        . "{$dropListTxt}\n\n"
                        . "Anh/chị chọn điểm trả nào thuận tiện nhất để em ghi nhận cho chuyến đi của mình nhé! 😊";
                } elseif ($asksPickupFocus) {
                    $stopsAnswer = "Dạ tuyến **{$routeLblStops}** hiện có đúng **" . count($stopsRoute['pickup_stops']) . " điểm đón cố định** sau ạ *(lưu ý nhà xe KHÔNG có dịch vụ xe trung chuyển đón/trả tận nơi tại nhà)*:\n\n"
                        . "{$pickListTxt}\n\n"
                        . "Anh/chị chọn điểm đón nào phù hợp nhất nhé! 😊";
                } else {
                    $stopsAnswer = "Dạ tuyến **{$routeLblStops}** hiện có đầy đủ các **điểm đón & điểm trả cố định** như sau *(nhà xe KHÔNG có xe trung chuyển tận nơi tại nhà)*:\n\n"
                        . "**📍 Điểm đón:**\n{$pickListTxt}\n\n"
                        . "**🏁 Điểm trả:**\n{$dropListTxt}";
                }

                return response()->json([
                    'reply' => $stopsAnswer,
                    'suggestions' => array_slice($stopsRoute['dropoff_stops'], 0, 2) ?: ['Mở sơ đồ ghế', 'Hotline 0906 123 931'],
                    'trips' => [],
                    'source' => 'smart-route-stops-answer',
                ]);
            }
        }

        // 2.1. Chặn tuyệt đối lỗi đoán bừa xuất phát từ Đà Nẵng khi khách chưa nói đi từ đâu
        if (!$isNonTripTopic && empty($memory['origin_explicit']) && !empty($memory['current_destination']) && empty($context['active_trip_id'])) {
            $sayXeAck = !empty($memory['has_motion_sickness']) ? ' (em đã ghi nhận mình bị say xe để ưu tiên giường Tầng 1 giữa xe êm nhất)' : '';
            $dateAck = !empty($memory['has_date']) && !empty($memory['travel_date'])
                ? ' vào ngày **' . Carbon::parse($memory['travel_date'])->format('d/m/Y') . '**'
                : '';
            return response()->json([
                'reply' => "Dạ để em tìm đúng chuyến đi **{$memory['current_destination']}**{$dateAck}{$sayXeAck}, bạn cho em biết mình **bắt đầu xuất phát từ đâu** ạ? (VD: từ **Đà Nẵng** hay tỉnh/thành nào khác? Vì nhà xe em kết nối trục chính từ Đà Nẵng đi các tỉnh ạ!)",
                'suggestions' => ["Từ Đà Nẵng đi {$memory['current_destination']}", 'Xem các tuyến đang chạy', 'Hotline 0906 123 931'],
                'trips' => [],
                'source' => 'smart-ask-origin',
            ]);
        }

        // 2.2. Chưa có ngày đi -> tư vấn các ngày & giờ chạy sắp tới + điểm đón/trả
        if (empty($matchingTrips) && !empty($memory['current_destination']) && !empty($memory['origin_explicit']) && empty($memory['has_date']) && !$isNonTripTopic) {
            $schedFallback = $this->getUpcomingRouteScheduleSummary(
                $memory['current_origin'] ?? 'Đà Nẵng',
                $memory['current_destination'],
                $memory['travel_time_period'] ?? 'all_day',
                5
            );
            $stopsFallback = $this->resolveMatchedRouteAndStops($memory['current_origin'] ?? 'Đà Nẵng', $memory['current_destination'], $context['routes'] ?? null, true);
            if (!empty($schedFallback['day_lines'])) {
                $f1Fmt = number_format($schedFallback['min_f1'], 0, ',', '.') . 'đ';
                $f2Fmt = number_format($schedFallback['min_f2'], 0, ',', '.') . 'đ';
                $periodNote = !empty($schedFallback['period_missing_note']) ? "\n⚠️ *{$schedFallback['period_missing_note']}*\n" : "\n";
                $stopsTxt = $stopsFallback ? "\n\n📍 **Điểm đón & trả cố định:**\n" . $stopsFallback['formatted_text'] : '';
                return response()->json([
                    'reply' => "Dạ tuyến **{$memory['current_origin']} ➔ {$memory['current_destination']}** hiện chạy hàng ngày lúc **" . implode(', ', $schedFallback['hours']) . "** (Tầng 1: **{$f1Fmt}** • Tầng 2: **{$f2Fmt}**).{$periodNote}"
                        . "Các ngày gần nhất đang rất thoáng chỗ:\n• " . implode("\n• ", array_slice($schedFallback['day_lines'], 0, 3))
                        . $stopsTxt
                        . "\n\nAnh/chị dự định chọn **ngày nào** để em kiểm tra ghế trống giúp mình ạ?",
                    'suggestions' => ['Vào ngày mai đi', 'Đi ngày kia', 'Xem lịch cuối tuần'],
                    'trips' => [],
                    'source' => 'smart-schedule-fallback',
                ]);
            }
        }

        $instantLockResult = $this->handleInstantSeatLockInquiry($request, $message, $lower, $user, $history);
        if ($instantLockResult !== null) {
            return response()->json($instantLockResult);
        }

        // 2.3. Đã có $matchingTrips chuẩn xác từ findMatchingTrips (tôn trọng origin_explicit, has_date, has_time, excluded_periods, say xe...)
        if (!empty($matchingTrips)) {
            $firstMt = $matchingTrips[0];
            $stopsInfo = $this->resolveMatchedRouteAndStops(
                $memory['current_origin'] ?? ($firstMt['origin'] ?? 'Đà Nẵng'),
                $memory['current_destination'] ?? ($firstMt['destination'] ?? null),
                $context['routes'] ?? null,
                true
            );
            $hasPickupDone = !empty($memory['pickup_stop_name']);
            $hasDropoffDone = !empty($memory['dropoff_stop_name']);
            $hasStopsDone = $hasPickupDone && $hasDropoffDone;

            $pickupOptsArr = $stopsInfo['pickup_stops'] ?? [];
            $dropoffOptsArr = $stopsInfo['dropoff_stops'] ?? [];
            $pickupBullets = implode("\n", array_map(fn($s) => "  • {$s}", $pickupOptsArr));
            $dropoffBullets = implode("\n", array_map(fn($s) => "  • {$s}", $dropoffOptsArr));

            if ($hasStopsDone) {
                $stopsLine = "\n• 📍 **Đón / Trả:** **{$memory['pickup_stop_name']}** ➔ **{$memory['dropoff_stop_name']}**";
            } elseif ($hasPickupDone && !$hasDropoffDone) {
                $stopsLine = "\n• 📍 **Đã ghi nhận điểm đón:** **{$memory['pickup_stop_name']}**\n\n"
                    . "🏁 **Mời anh/chị chọn điểm trả** *(bên em có " . count($dropoffOptsArr) . " điểm trả cố định)*:\n"
                    . ($dropoffBullets ?: ($stopsInfo['formatted_text'] ?? ''));
            } elseif (!$hasPickupDone && $hasDropoffDone) {
                $stopsLine = "\n• 🏁 **Đã ghi nhận điểm trả:** **{$memory['dropoff_stop_name']}**\n\n"
                    . "📍 **Lưu ý:** Nhà xe **KHÔNG có dịch vụ xe trung chuyển đón/trả tận nơi tại nhà**, hiện chỉ có các **điểm đón cố định** sau — xin mời anh/chị chọn:\n"
                    . ($pickupBullets ?: ($stopsInfo['formatted_text'] ?? ''));
            } else {
                $stopsLine = !empty($stopsInfo['formatted_text'])
                    ? "\n\n📍 **Điểm đón & trả cố định** *(Nhà xe **KHÔNG có dịch vụ xe trung chuyển đón/trả tận nơi tại nhà**, khách vui lòng ra đúng các bến/trạm cố định sau)*:\n" . $stopsInfo['formatted_text']
                    : '';
            }

            $askedFloor2OrCurtain = !empty($memory['is_rieng_tu']) || !empty($memory['is_cheapest'])
                || (bool) preg_match('/\b(tang 2|rem|rieng tu|re nhat|gia re|tiet kiem)\b/i', $unaccented);
            $hasSayXeMem = !empty($memory['has_motion_sickness']);
            $hasSayXeDilemma = $hasSayXeMem && $askedFloor2OrCurtain
                && empty($memory['explicit_floor1']) && empty($memory['explicit_floor2']) && empty($memory['is_insisting_rieng_tu']);
            $hideFloor2InFallback = $hasSayXeMem && !$askedFloor2OrCurtain;
            $wantsSeatBrowse = self::wantsSeatRecommendation($message, $memory);
            $wantsExplicitSeatBrowse = !empty($memory['wants_self_pick_seat'])
                || (bool) preg_match('/\b(so do|xem ghe|tu van ghe|goi y ghe|xem so do|mo so do|tu chon ghe|ghe nao|vi tri ghe|nam tang|tang 1|tang 2)\b/i', $unaccented);
            $wantsSelfPickFloorConsult = (!empty($memory['wants_self_pick_seat']) || ($wantsSeatBrowse && !$hasSayXeMem))
                && !$hasSayXeMem && count($matchingTrips) === 1;

            $reqSeatsMem = array_values((array) ($memory['requested_seats'] ?? []));
            $paxFallback = max(1, (int) ($memory['passenger_count'] ?? 1));
            $tripSummaryLines = array_map(
                function ($t) use ($hideFloor2InFallback, $wantsSelfPickFloorConsult, $hasSayXeDilemma, $reqSeatsMem, $paxFallback) {
                    $seatNote = '';
                    if (!empty($reqSeatsMem)) {
                        $rp = $this->resolveRequestedSeatPairForCard($t, $reqSeatsMem, $paxFallback);
                        $partsS = [];
                        if (!empty($rp['available_requested'])) {
                            $partsS[] = '✅ còn ghế **' . implode(', ', $rp['available_requested']) . '**';
                            if ($paxFallback > count($rp['available_requested']) && count($rp['paired_seats']) > count($rp['available_requested'])) {
                                $partsS[] = 'gợi ý đi ' . $paxFallback . ' người chọn cặp **' . implode(' - ', $rp['paired_seats']) . '**';
                            }
                        }
                        if (!empty($rp['unavailable_requested'])) {
                            $partsS[] = '❌ ghế **' . implode(', ', $rp['unavailable_requested']) . '** đã có khách đặt';
                        }
                        if (!empty($partsS)) {
                            $seatNote = ' *(' . implode('; ', $partsS) . ')*';
                        }
                    } elseif (!$wantsSelfPickFloorConsult && !$hasSayXeDilemma && !empty($t['recommended_seats'])) {
                        $seatNote = " *(gợi ý ghế: **" . implode(', ', $t['recommended_seats']) . "**)*";
                    }
                    return "• ⏰ **{$t['time_str']}** ngày **{$t['date_str']}** — {$t['route_name']} ({$t['bus_type']}) — Tầng 1: **{$t['price_formatted']}**"
                        . ((!$hideFloor2InFallback && !empty($t['floor2_price_formatted'])) ? " / Tầng 2: **{$t['floor2_price_formatted']}**" : '')
                        . " • còn " . ($t['available_count'] ?? 'nhiều') . " chỗ"
                        . $seatNote;
                },
                $matchingTrips
            );
            $whoSayXeLabel = (!empty($memory['companion_motion_sickness']) && empty($memory['self_motion_sickness']))
                ? (($memory['companion_label'] ?? 'bạn của anh/chị') . ' bị say xe')
                : 'anh/chị bị say xe';
            $sayXeTip = $hasSayXeMem && !$hasSayXeDilemma
                ? "Vì {$whoSayXeLabel}, em ưu tiên giường **Tầng 1 (dãy A)** vị trí giữa xe giảm xóc 98% êm nhất.\n\n"
                : '';

            $hasPaxKnown = !empty($memory['has_passenger_count']);
            $selfPickFloorConsult = '';
            if (($wantsSelfPickFloorConsult || ($wantsSeatBrowse && count($matchingTrips) === 1 && !$hasSayXeMem)) && ($hasStopsDone || $wantsSeatBrowse)) {
                $f1ConsultPrice = $firstMt['price_formatted'] ?? '140.000đ';
                $f2ConsultPrice = $firstMt['floor2_price_formatted'] ?? '130.000đ';
                $selfPickFloorConsult = "\n\n🛏️ **Tư vấn nhanh 2 tầng (100% xe giường nằm, cả 2 tầng đều có rèm che riêng tư 100%, hành lý để hầm xe riêng):**\n"
                    . "• **Tầng 1 (Dãy A — {$f1ConsultPrice}):** Sàn thấp êm ái giảm xóc 98%, bước lên thuận tiện, có **rèm che riêng tư 100%**, sạc **Type-C & USB**, TV LED, nước suối, khăn lạnh.\n"
                    . "• **Tầng 2 (Dãy B — {$f2ConsultPrice}):** Có **rèm che riêng tư 100%**, cửa sổ ngắm cảnh thoáng yên tĩnh, sạc **USB**, TV LED, nước suối, khăn lạnh *(giá tiết kiệm hơn Tầng 1)*.";
            } elseif ($hasSayXeDilemma && count($matchingTrips) === 1) {
                $f1ConsultPrice = $firstMt['price_formatted'] ?? '160.000đ';
                $f2ConsultPrice = $firstMt['floor2_price_formatted'] ?? '150.000đ';
                $selfPickFloorConsult = "\n\n⚖️ **Tư vấn cân nhắc giúp {$whoSayXeLabel} (em đã cập nhật " . max(1, (int) ($memory['passenger_count'] ?? 2)) . " vé):**\n"
                    . "• **Tầng 1 (Dãy A — {$f1ConsultPrice}):** Vẫn có **rèm che riêng tư 100%**, đồng thời sàn thấp sát trọng tâm xe nên **giảm rung chấn 98% cực êm** cho người say xe.\n"
                    . "• **Tầng 2 (Dãy B — {$f2ConsultPrice}):** Có **rèm che riêng tư 100%** & giá tiết kiệm hơn, nhưng nằm tầng trên nên sẽ **rung lắc & dễ say xe hơn Tầng 1**.";
            }

            $hasTimeChosen = !empty($memory['has_time']) || !empty($memory['excluded_periods']['morning']) || !empty($memory['excluded_periods']['afternoon']) || !empty($memory['excluded_periods']['evening']);
            $isChoosingHourFallback = count($matchingTrips) > 1 && !$hasTimeChosen;
            $timeOptsStr = implode(' và ', array_map(fn($t) => "**{$t['time_str']}**", $matchingTrips));

            $hasNoPersonalPrefYet = !$hasSayXeMem && empty($memory['is_elderly']) && empty($memory['is_baby']) && empty($memory['is_rieng_tu']) && empty($memory['has_special_care_pref']);
            $friendPrefPrompt = (!empty($memory['is_for_another_person']) && $hasNoPersonalPrefYet)
                ? " *(Bạn của anh/chị có thích **Tầng 1** hay **Tầng 2**, hay có lưu ý say xe gì không ạ?)*"
                : '';

            if ($isChoosingHourFallback) {
                if ($wantsExplicitSeatBrowse) {
                    $askNext = "Mỗi khung giờ và dòng xe khác nhau (như Limousine 22 Phòng vs 36 Giường) sẽ có giá vé và vị trí ghế trống khác nhau. "
                        . "Anh/chị chọn giúp em **1 khung giờ** ({$timeOptsStr})" . ($hasPickupDone && !$hasDropoffDone ? " và **điểm trả**" : (!$hasStopsDone ? " cùng **điểm đón/trả**" : ''))
                        . " để em mở sơ đồ 2 tầng chi tiết của đúng chuyến đó nhé!";
                } elseif ($hasPickupDone && !$hasDropoffDone) {
                    $careSuffixFb = empty($memory['has_care_note_answered'])
                        ? " *(nếu có lưu ý riêng như bị say xe, đi cùng trẻ nhỏ, người lớn tuổi, cần yên tĩnh... hãy nhắn thêm để em sắp xếp vị trí giường phù hợp nhất nhé)*"
                        : " để em sắp xếp vị trí giường phù hợp nhất cho mình ạ";
                    $askNext = ($hasPaxKnown ? '' : 'Anh/chị dự định **đi mấy người**, ') . "Anh/chị muốn đi **khung giờ nào** ({$timeOptsStr}) và chọn **điểm trả nào** ở trên ạ?{$careSuffixFb}{$friendPrefPrompt}";
                } elseif ($hasPickupDone && $hasDropoffDone) {
                    $careSuffixFb = empty($memory['has_care_note_answered'])
                        ? " *(Lưu ý riêng: nếu bạn có bị say xe, đi cùng trẻ nhỏ, người lớn tuổi, cần yên tĩnh... hãy nhắn thêm để em phân tích và sắp xếp vị trí giường phù hợp nhất với nhu cầu của anh/chị)*"
                        : " để em phân tích và sắp xếp vị trí giường phù hợp nhất cho mình ạ";
                    $askNext = $hasPaxKnown
                        ? "Anh/chị muốn đi **khung giờ nào** ({$timeOptsStr}) ạ?{$careSuffixFb}{$friendPrefPrompt}"
                        : "Anh/chị dự định **đi mấy người** và chọn **khung giờ nào** ({$timeOptsStr}) ạ?{$careSuffixFb}{$friendPrefPrompt}";
                } else {
                    $careSuffixFb = empty($memory['has_care_note_answered'])
                        ? "\n• **Lưu ý riêng:** nếu bạn có bị say xe, đi cùng trẻ nhỏ, người lớn tuổi, cần yên tĩnh... để em có thể phân tích và sắp xếp vị trí giường phù hợp nhất với nhu cầu của anh/chị."
                        : '';
                    $customerTitleFb = $user && !empty($user->name) ? " cho mình (**{$user->name}**)" : '';
                    $pCntFb = max(1, count($pickupOptsArr));
                    $dCntFb = max(1, count($dropoffOptsArr));
                    $stopAskLabel = $hasDropoffDone
                        ? "**điểm đón** trong **{$pCntFb} điểm đón** cố định ở trên"
                        : "**điểm đón** và **điểm trả** trong **{$pCntFb} điểm đón** và **{$dCntFb} điểm trả** cố định ở trên";
                    $askNext = $hasPaxKnown
                        ? "Để em chuẩn bị hoàn tất vé{$customerTitleFb}, vì bên em không có xe trung chuyển đón/trả tận nhà nên anh/chị vui lòng chọn giúp em **khung giờ** ({$timeOptsStr}) cùng {$stopAskLabel} nhé!{$careSuffixFb}{$friendPrefPrompt}"
                        : "Để em chuẩn bị hoàn tất vé{$customerTitleFb}, vì bên em không có xe trung chuyển đón/trả tận nhà nên anh/chị vui lòng cho em biết mình **đi mấy người**, chọn **khung giờ** ({$timeOptsStr}) cùng {$stopAskLabel} nhé!{$careSuffixFb}{$friendPrefPrompt}";
                }
                $sugList = [];
                $tripsForFallback = [];
            } elseif ($wantsSeatBrowse && count($matchingTrips) === 1 && ($hasSayXeDilemma || $wantsSelfPickFloorConsult || empty($memory['has_passenger_count']) || empty($memory['has_care_note_answered']))) {
                // Khách đòi xem/tư vấn ghế hoặc đang cân nhắc Tầng 1 vs Tầng 2 -> VẪN mở sơ đồ 2 tầng cho khách xem/chọn thoải mái (không tích sẵn ghế đỏ)
                $missingHintParts = [];
                if (empty($memory['has_passenger_count'])) {
                    $missingHintParts[] = '**đi mấy người**';
                }
                if (!$hasPickupDone) {
                    $missingHintParts[] = '**điểm đón**';
                }
                if (!$hasDropoffDone) {
                    $missingHintParts[] = '**điểm trả**';
                }
                $missingNote = !empty($missingHintParts)
                    ? "\n*(Lưu ý: mỗi chuyến, ngày chạy và dòng xe khác nhau có giá vé & vị trí trống khác nhau; anh/chị bổ sung thêm " . implode(', ', $missingHintParts) . " khi muốn chốt nhé!)*"
                    : '';
                $askNext = $hasSayXeDilemma
                    ? "Anh/chị muốn em ưu tiên **Tầng 1** (êm chống say xe) hay **Tầng 2** (có rèm che), hoặc tự bấm chọn trực tiếp trên **sơ đồ 2 tầng bên dưới** ạ?{$missingNote}"
                    : "Anh/chị cứ xem trước và bấm chọn ghế thoải mái trên **sơ đồ 2 tầng bên dưới** nhé *(bấm lại vào ghế đã chọn để bỏ tích nếu đổi ý)*!{$missingNote}";
                $sugList = $hasSayXeDilemma
                    ? ['Chọn Tầng 1 cho êm', 'Chọn Tầng 2 có rèm']
                    : ['Bạn tự chọn giúp em đi', 'Chọn tầng 1 êm ái', 'Chọn tầng 2 có rèm'];
                $tripsForFallback = $matchingTrips;
                if (!empty($tripsForFallback[0])) {
                    $tripsForFallback[0]['show_seat_map'] = true;
                    $tripsForFallback[0]['motion_sickness_alert'] = $hasSayXeMem;
                    $rpFallback1 = (!$hasSayXeDilemma && empty($memory['wants_self_pick_seat']) && !empty($reqSeatsMem))
                        ? $this->resolveRequestedSeatPairForCard($tripsForFallback[0], $reqSeatsMem, $paxFallback)
                        : null;
                    if (!empty($rpFallback1['paired_seats'])) {
                        $tripsForFallback[0]['recommended_seats'] = $rpFallback1['paired_seats'];
                        $tripsForFallback[0]['no_preselect'] = false;
                        if ($paxFallback > count($rpFallback1['available_requested']) && !empty($rpFallback1['available_requested'])) {
                            $askNext = "Vì anh/chị đi **{$paxFallback} người** và đã nhắm ghế **" . implode(', ', $rpFallback1['available_requested']) . "**, em đã chọn gợi ý sẵn cặp **" . implode(' - ', $rpFallback1['paired_seats']) . "** ngay trên sơ đồ 2 tầng bên dưới *(anh/chị có thể bấm đổi lại ghế thứ 2 tùy ý)*!{$missingNote}";
                        }
                    } else {
                        $tripsForFallback[0]['no_preselect'] = true;
                        $tripsForFallback[0]['recommended_seats'] = [];
                    }
                }
            } elseif (empty($memory['has_passenger_count']) || empty($memory['pickup_stop_name']) || empty($memory['dropoff_stop_name'])) {
                $customerTitleFb2 = $user && !empty($user->name) ? " cho **{$user->name}**" : ' cho mình';
                $pCntFb2 = max(1, count($pickupOptsArr));
                $dCntFb2 = max(1, count($dropoffOptsArr));
                $missingPieces = [];
                if (empty($memory['has_passenger_count'])) {
                    $missingPieces[] = 'mình **đi mấy người**';
                }
                if (!$hasPickupDone && !$hasDropoffDone) {
                    $missingPieces[] = "**điểm đón và điểm trả** *(bên em có **{$pCntFb2} điểm đón** và **{$dCntFb2} điểm trả** cố định bên trên để chọn vì bên em không có xe trung chuyển đón/trả tận nhà)*";
                } elseif (!$hasPickupDone) {
                    $missingPieces[] = "**điểm đón** *(trong **{$pCntFb2} điểm đón** cố định ở trên vì bên em không có xe trung chuyển đón/trả tận nhà)*";
                } elseif (!$hasDropoffDone) {
                    $missingPieces[] = "**điểm trả** *(trong **{$dCntFb2} điểm trả** cố định ở trên)*";
                }
                $careTailFb2 = empty($memory['has_care_note_answered'])
                    ? "\n• **Lưu ý riêng:** nếu bạn có bị say xe, đi cùng trẻ nhỏ, người lớn tuổi, cần yên tĩnh... để em có thể phân tích và sắp xếp vị trí giường phù hợp nhất với nhu cầu của anh/chị."
                    : '';
                $askNext = "Để em chuẩn bị hoàn tất vé{$customerTitleFb2}, anh/chị vui lòng cho em biết thêm " . implode(' cùng ', $missingPieces) . " nhé!{$careTailFb2}{$friendPrefPrompt}";
                $sugList = [];
                $tripsForFallback = (!empty($memory['has_passenger_count']) && !empty($memory['has_care_note_answered']))
                    ? array_map(function ($t) {
                        $t['show_seat_map'] = false;
                        return $t;
                    }, $matchingTrips)
                    : [];
                if (empty($tripsForFallback)) {
                    $tripSummaryLines = array_map(
                        fn($t) => "• ⏰ **{$t['time_str']}** ngày **{$t['date_str']}** — {$t['route_name']} ({$t['bus_type']}) — Tầng 1: **{$t['price_formatted']}**"
                            . ((!$hideFloor2InFallback && !empty($t['floor2_price_formatted'])) ? " / Tầng 2: **{$t['floor2_price_formatted']}**" : '')
                            . " • còn " . ($t['available_count'] ?? 'nhiều') . " chỗ",
                        $matchingTrips
                    );
                }
            } elseif ($wantsSelfPickFloorConsult) {
                $askNext = "Anh/chị cứ xem thoải mái và **bấm chọn ghế trực tiếp trên sơ đồ 2 tầng bên dưới** *(bấm lại vào ghế để bỏ tích nếu bấm nhầm)*; khi nào muốn chốt giữ ghế hãy bấm **⚡ Giữ ghế đã chọn (5 Phút)** nhé!{$friendPrefPrompt}";
                $sugList = ['Bạn tự chọn giúp em đi', 'Chọn tầng 1 êm ái', 'Chọn tầng 2 có rèm'];
                $tripsForFallback = $matchingTrips;
                if (!empty($tripsForFallback[0])) {
                    $tripsForFallback[0]['show_seat_map'] = true;
                    $tripsForFallback[0]['motion_sickness_alert'] = $hasSayXeMem;
                    $rpFallback2 = (empty($memory['wants_self_pick_seat']) && !empty($reqSeatsMem))
                        ? $this->resolveRequestedSeatPairForCard($tripsForFallback[0], $reqSeatsMem, $paxFallback)
                        : null;
                    if (!empty($rpFallback2['paired_seats'])) {
                        $tripsForFallback[0]['recommended_seats'] = $rpFallback2['paired_seats'];
                        $tripsForFallback[0]['no_preselect'] = false;
                        if ($paxFallback > count($rpFallback2['available_requested']) && !empty($rpFallback2['available_requested'])) {
                            $askNext = "Ghế **" . implode(', ', $rpFallback2['available_requested']) . "** vẫn còn trống! Vì mình đi **{$paxFallback} người**, em chọn gợi ý sẵn cặp **" . implode(' - ', $rpFallback2['paired_seats']) . "** trên sơ đồ bên dưới *(bấm chọn/đổi trực tiếp nếu muốn ghế khác rồi bấm **⚡ Giữ ghế đã chọn (5 Phút)**)* nhé!{$friendPrefPrompt}";
                        }
                    } else {
                        $tripsForFallback[0]['no_preselect'] = true;
                        $tripsForFallback[0]['recommended_seats'] = [];
                    }
                }
            } else {
                $askNext = "Anh/chị bấm **⚡ Giữ Ghế Này (5 Phút)** bên dưới *(hoặc nhắn **'mở sơ đồ ghế'** nếu muốn tự chọn ghế khác)* để tiếp tục nhé!{$friendPrefPrompt}";
                $sugList = !empty($firstMt['recommended_seats'])
                    ? ["Chốt ghế " . implode(', ', $firstMt['recommended_seats']), 'Mở sơ đồ ghế', 'Cả 2 đều ở bến xe đi']
                    : ['Mở sơ đồ ghế', 'Bạn tự chọn luôn đi'];
                $tripsForFallback = $matchingTrips;
                if (!empty($tripsForFallback[0])) {
                    $tripsForFallback[0]['motion_sickness_alert'] = $hasSayXeMem;
                }
            }

            $routeLabelTop = ($firstMt['route_name'] ?? (($memory['current_origin'] ?? 'Đà Nẵng') . ' ➔ ' . ($memory['current_destination'] ?? '')));
            $dateLabelTop = !empty($firstMt['date_str']) ? " ngày **{$firstMt['date_str']}**" : '';
            $introFallback = $isChoosingHourFallback
                ? "{$sayXeTip}Dạ các chuyến xe **{$routeLabelTop}**{$dateLabelTop} hiện có **" . count($matchingTrips) . " khung giờ** là {$timeOptsStr}:"
                : "{$sayXeTip}Dạ chuyến xe phù hợp hiện có:";

            return response()->json([
                'reply' => "{$introFallback}\n\n"
                    . implode("\n", $tripSummaryLines)
                    . $stopsLine
                    . $selfPickFloorConsult
                    . "\n\n{$askNext}",
                'suggestions' => $sugList,
                'trips' => $tripsForFallback,
                'booking_state' => !empty($tripsForFallback) && count($tripsForFallback) === 1 ? [
                    'step' => !empty($tripsForFallback[0]['show_seat_map']) ? 'VIEWING_SEAT_MAP' : ($bookingState['step'] ?? ''),
                    'trip_id' => (int) ($tripsForFallback[0]['id'] ?? 0),
                    'seats' => $tripsForFallback[0]['recommended_seats'] ?? [],
                    'pickup_stop_name' => $memory['pickup_stop_name'] ?? null,
                    'dropoff_stop_name' => $memory['dropoff_stop_name'] ?? null,
                ] : $bookingState,
                'source' => 'smart-trip-fallback',
            ]);
        }

        $seatPhysicsResult = $this->handleSeatPhysicsInquiry($message, $lower, $user, $history);
        if ($seatPhysicsResult !== null) {
            return response()->json($seatPhysicsResult);
        }

        if (empty($matchingTrips)) {
            $consultationResult = $this->handleConsultationFormInquiry($message, $lower, $user, $history, $memory, $matchingTrips);
            if ($consultationResult !== null) {
                return response()->json($consultationResult);
            }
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
     * Nhận diện chế độ thanh toán khách chọn: 'full' (100%), 'deposit' (30%), hoặc null (chưa chọn).
     */
    private static function detectPaymentModeFromText(string $text): ?string
    {
        $unacc = self::stripVN($text);

        if (preg_match('/(?:(?<!\w)100\s*%|(?:\b(?:full|100\s*phan\s*tram|toan bo|tra het|thanh toan du|thanh toan het|dong du|tra du)\b))/i', $unacc)) {
            return 'full';
        }
        if (preg_match('/(?:(?<!\w)30\s*%|(?:\b(?:coc|dat coc|coc truoc|30\s*phan\s*tram)\b))/i', $unacc)) {
            return 'deposit';
        }

        return null;
    }

    /**
     * Lấy mặc định điểm Bến xe xuất phát và Bến xe điểm đến của tuyến khi khách nhờ AI tự chọn điểm đón/trả.
     */
    private function resolveDefaultBusStationStops(?string $origin, ?string $destination): array
    {
        if (empty($destination)) {
            return ['pickup' => null, 'dropoff' => null];
        }
        $normOrig = self::stripVN(self::normalizeLocationFilter($origin ?: 'Đà Nẵng') ?? 'Đà Nẵng');
        $normDest = self::stripVN(self::normalizeLocationFilter($destination) ?? $destination);

        $route = \App\Models\Route::with(['stops' => fn($q) => $q->orderBy('stop_order', 'asc')])->get()
            ->first(fn($r) => str_contains(self::stripVN($r->origin ?? ''), $normOrig) && str_contains(self::stripVN($r->destination ?? ''), $normDest));

        if (!$route || $route->stops->isEmpty()) {
            return [
                'pickup' => "Bến xe Trung tâm " . ($origin ?: 'Đà Nẵng'),
                'dropoff' => "Bến xe " . $destination,
            ];
        }

        $stops = $route->stops->sortBy('stop_order')->values();
        $firstBus = $stops->first(fn($s) => str_contains(mb_strtolower($s->stop_name ?? '', 'UTF-8'), 'bến xe')) ?: $stops->first();
        $lastBus = $stops->reverse()->first(fn($s) => str_contains(mb_strtolower($s->stop_name ?? '', 'UTF-8'), 'bến xe')) ?: $stops->last();

        return [
            'pickup' => $firstBus?->stop_name,
            'dropoff' => $lastBus?->stop_name,
        ];
    }

    /**
     * Bóc tách mã ưu đãi nếu khách hàng có nhắc trong tin nhắn (VD: "dùng mã CHAOBAOMOI", "áp dụng TETSUMVAY").
     */
    private function extractVoucherCodeFromText(string $text): ?string
    {
        $upper = strtoupper($text);
        if (preg_match('/\b(SINHVIEN0DONG|SINHVIEN100|SV0DONG|VE0DONG|SINHVIEN30|SINHVIEN10|SINHVIEN|SVVN|ECO20|PRO30|ULTRA40|CHAOBAOMOI|CHAOBANMOI|TETSUMVAY|VIPKIMCUONG|KIENTRUC20|KIENTRUC30|MIENTRUNG15|GHE200K|GHE300K)\b/', $upper, $m)) {
            $code = $m[1];
            if (in_array($code, ['SINHVIEN', 'SVVN']))
                return 'SINHVIEN30';
            if (in_array($code, ['SINHVIEN100', 'SV0DONG', 'VE0DONG']))
                return 'SINHVIEN0DONG';
            if ($code === 'CHAOBANMOI')
                return 'CHAOBAOMOI';
            return $code;
        }
        return null;
    }

    /**
     * Ánh xạ tên điểm đón / trả do khách nhắn thành đúng pickup_stop_id / dropoff_stop_id của chuyến xe.
     */
    private function resolveStopIdsForTrip(Trip $trip, ?string $pickupName = null, ?string $dropoffName = null): array
    {
        $trip->loadMissing('route.stops');
        $stops = $trip->route?->stops ? $trip->route->stops->sortBy('stop_order')->values() : collect();
        $pickupId = null;
        $dropoffId = null;

        if ($stops->isNotEmpty()) {
            if ($pickupName) {
                $needle = self::stripVN($pickupName);
                $matched = $stops->first(function ($s) use ($needle) {
                    $sname = self::stripVN($s->stop_name ?? '');
                    return str_contains($sname, $needle) || (str_contains($needle, 'trung tam') && str_contains($sname, 'ben xe')) || (str_contains($needle, 'trung chuyen') && str_contains($sname, 'trung chuyen'));
                });
                $pickupId = $matched?->id;
            }
            if ($dropoffName) {
                $needle = self::stripVN($dropoffName);
                $matched = $stops->first(function ($s) use ($needle) {
                    $sname = self::stripVN($s->stop_name ?? '');
                    return str_contains($sname, $needle)
                        || (str_contains($needle, 'dong ha') && str_contains($sname, 'dong ha'))
                        || (str_contains($needle, 'hai lang') && str_contains($sname, 'hai lang'))
                        || (str_contains($needle, 'quang tri') && str_contains($sname, 'dong ha'));
                });
                $dropoffId = $matched?->id;
            }
        }

        return [
            'pickup_stop_id' => $pickupId,
            'dropoff_stop_id' => $dropoffId,
        ];
    }

    /**
     * Kiểm tra điều kiện tài khoản trước khi cho phép khóa ghế / xuất VietQR:
     * 1) Bắt buộc đã đăng nhập; 2) Có SĐT chính chủ; 3) Có Gmail thật (không phải @nhaxekientruc.vn).
     */
    private function checkBookingAuthRequirements($user): ?array
    {
        if (!$user) {
            return ['mode' => 'auth_required'];
        }
        $cleanPhone = preg_replace('/\D/', '', (string) ($user->phone ?? ''));
        if (!preg_match('/^0[35789]\d{8}$/', $cleanPhone)) {
            return ['mode' => 'link_phone'];
        }
        $email = strtolower(trim((string) ($user->email ?? '')));
        if ($email === '' || str_ends_with($email, '@nhaxekientruc.vn') || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['mode' => 'link_email'];
        }
        return null;
    }

    /**
     * Trả thẻ Đăng nhập / Đăng ký / Liên kết OTP ngay trong khung chat AI kèm giải thích rõ lý do ngay lập tức.
     * Hỗ trợ gắn $previewTrips (VD: mở sơ đồ cho khách xem tham khảo nhưng yêu cầu đăng nhập/đăng ký để chốt ghế).
     */
    private function buildAuthGateResponse(string $mode, ?array $pendingBooking = null, string $source = 'auth-gate', array $previewTrips = []): array
    {
        $pendingSummary = '';
        if (!empty($pendingBooking['seats']) && !empty($pendingBooking['route_name'])) {
            $seatStr = implode(', ', (array) $pendingBooking['seats']);
            $timePart = !empty($pendingBooking['time_str']) ? " ({$pendingBooking['time_str']})" : '';
            $pendingSummary = "\n🎫 *Hệ thống đang ghi nhận **{$pendingBooking['route_name']}**{$timePart} — ghế **{$seatStr}**; hoàn tất xác thực là em chốt ngay & tư vấn ưu đãi tài khoản cho mình ạ!*\n";
        } elseif (!empty($pendingBooking['route_name'])) {
            $timePart = !empty($pendingBooking['time_str']) ? " ({$pendingBooking['time_str']})" : '';
            $pendingSummary = "\n🎫 *Chuyến **{$pendingBooking['route_name']}**{$timePart} đã sẵn sàng — hoàn tất bước này em sẽ **chốt ghế & tư vấn vị trí ghế phù hợp nhất** kèm ưu đãi tài khoản cho mình ạ!*\n";
        }

        if ($mode === 'link_phone') {
            $reply = "📱 **Cần liên kết & xác thực OTP Số điện thoại trước khi chốt ghế:**\n{$pendingSummary}\n"
                . "Vì tài khoản của anh/chị đăng ký bằng Email/Gmail nên **chưa có Số điện thoại liên hệ**.\n"
                . "📌 **Lý do nhà xe cần Số điện thoại chính chủ:**\n"
                . "• **Liên hệ đón/trả thực tế:** Bác tài & tổng đài gọi xác nhận trước giờ xe chạy **15–30 phút** để anh/chị ra đúng điểm đón hoặc báo kịp thời nếu đổi biển số xe.\n"
                . "• **Bảo vệ chủ vé:** Tránh người khác đặt nhầm hoặc mạo danh yêu cầu hủy/hoàn tiền vé của mình.\n\n"
                . "Anh/chị nhập Số điện thoại và xác thực mã OTP SMS 6 số ở khung bên dưới *(hoặc nhắn thẳng SĐT xuống ô chat)* để tiếp tục nhé!";
            $title = '📱 Liên Kết & Xác Thực SĐT (OTP SMS)';
            $suggestions = ['Gửi OTP SMS giúp tôi', 'Chính sách bảo mật SĐT'];
        } elseif ($mode === 'link_email') {
            $reply = "📧 **Cần liên kết & xác thực OTP Gmail trước khi chốt ghế:**\n{$pendingSummary}\n"
                . "Vì tài khoản của anh/chị đăng ký bằng Số điện thoại nên **chưa có địa chỉ Gmail**.\n"
                . "📌 **Lý do nhà xe cần Gmail** *(cam kết không gửi quảng cáo)*:\n"
                . "• **Nhận vé QR & vé điện tử PDF:** Hệ thống tự động gửi mã QR check-in lên xe về Gmail ngay khi đặt/thanh toán.\n"
                . "• **Nhận hóa đơn thanh toán (Bill) & biên lai hoàn tiền:** Để anh/chị lưu trữ và đối soát minh bạch mọi giao dịch.\n\n"
                . "Anh/chị nhập Gmail (hoặc email `.edu.vn` nếu là sinh viên) ở khung bên dưới *(hoặc nhắn thẳng email xuống ô chat)* để tiếp tục nhé!";
            $title = '📧 Liên Kết & Xác Thực Gmail (OTP Email)';
            $suggestions = ['Gửi OTP Gmail giúp tôi', 'Tư vấn gói hội viên'];
        } else {
            $previewLead = !empty($previewTrips)
                ? "Em đã mở **sơ đồ giường 2 tầng bên dưới** để anh/chị xem trước vị trí trống — nhưng hiện mình **chưa đăng nhập**, nên hệ thống chưa thể **chốt ghế** cho mình được ạ!\n{$pendingSummary}\n"
                : "🔐 **Vui lòng Đăng nhập hoặc Đăng ký tài khoản để chốt ghế & nhận tư vấn ghế phù hợp nhất:**\n{$pendingSummary}\n";

            $reply = $previewLead
                . "👉 Hãy chọn **Đăng nhập** hoặc **Đăng ký** bên dưới để mở khóa Trợ Lý AI, tra chuyến xe, giữ ghế và kiểm tra đúng ưu đãi tài khoản cho mình nhé:\n"
                . "• ✨ **Nếu chưa có tài khoản:** Chọn **Đăng ký** bằng **Số điện thoại** *(bác tài gọi đón 15–30p)* hoặc **Gmail** *(nhận vé QR & hóa đơn PDF)*.\n"
                . "• 🎓 **Mẹo Sinh viên:** Nếu bạn là sinh viên, hãy đăng ký bằng **email trường (`.edu.vn`)** để nhận ưu đãi riêng: **vé 0đ lần đầu** (`SINHVIEN0DONG`) và mã **`SINHVIEN30` giảm 30% sử dụng trong 1 năm** nhé!\n"
                . "• ❓ **Quên mật khẩu?** Bấm ngay nút **Quên mật khẩu?** để lấy lại mật khẩu nhanh qua OTP ạ.";
            $title = '🔐 Đăng Nhập / Đăng Ký Tài Khoản';
            $suggestions = ['Đăng ký bằng Gmail', 'Đăng ký bằng SĐT', 'Quên mật khẩu?'];
        }

        $stateOut = is_array($pendingBooking) ? $pendingBooking : [];
        $stateOut['auth_gate_open'] = true;
        $stateOut['auth_flow'] = [
            'step' => in_array($mode, ['link_phone', 'link_email'], true) ? 'AUTH_LINK_VALUE' : 'AUTH_WAIT_IDENTIFIER',
            'flow_type' => $mode === 'auth_required' ? 'login' : $mode,
            'channel' => $mode === 'link_phone' ? 'phone' : ($mode === 'link_email' ? 'email' : null),
            'pending_booking' => $pendingBooking,
        ];

        return [
            'reply' => $reply,
            'action' => [
                'type' => 'ai_auth_gate',
                'mode' => $mode,
                'title' => $title,
                'pending_booking' => $pendingBooking,
            ],
            'booking_state' => $stateOut,
            'suggestions' => $suggestions,
            'trips' => $previewTrips,
            'source' => $source,
        ];
    }

    /**
     * Tạo phản hồi chúc mừng rõ tên khách ngay sau khi Đăng nhập / Đăng ký / Liên kết xong,
     * đồng thời tự động tư vấn / mở sơ đồ / chốt ghế ngay lập tức theo ngữ cảnh chuyến đang đặt.
     */
    private function buildAuthCompletedWelcomeAndSeatAdvice($user, ?array $pendingBooking, string $authEventType, array $memory, array $history): array
    {
        $user = $user->fresh();
        $displayName = trim((string) ($user->name ?: 'bạn'));
        $isSv = !empty($user->is_student) || str_contains(strtolower((string) $user->email), '.edu.vn');
        $svNote = '';
        if (in_array($authEventType, ['register', 'register_verified'], true) && $isSv) {
            $svNote = "\n\n🎓 Vì bạn là **Sinh viên (`.edu.vn`)** lần đầu đăng ký, tài khoản đã mở ưu đãi riêng cho Sinh viên:\n"
                . "• **`SINHVIEN0DONG`:** Giảm **100%** *(vé 0đ lần đầu cho đơn 1 ghế, không giới hạn thời hạn)*.\n"
                . "• **`SINHVIEN30`:** Giảm **30%** *(tối đa 150.000đ/đơn)* — **sử dụng trong 1 năm**.\n"
                . "• **`CHAOBAOMOI`:** Giảm **10%** *(tối đa 50.000đ/đơn)*.\n"
                . "• **`SINHVIEN10`:** Giảm **10%** *(tối đa 50.000đ/đơn)*.\n"
                . "*(Chọn mã trực tiếp tại bước thanh toán để hệ thống tự tính tiền nhé!)*";
        }

        $congratsBanner = match ($authEventType) {
            'register' => "🎉 Chúc mừng **{$displayName}** đã đăng ký tài khoản thành công!{$svNote}",
            'register_verified' => "🎉 Chúc mừng **{$displayName}** đã đăng ký tài khoản và xác thực thông tin thành công!{$svNote}",
            'forgot_reset' => "🎉 Chúc mừng **{$displayName}** đã đổi mật khẩu mới và đăng nhập thành công!",
            'forgot_verified' => "🎉 Chúc mừng **{$displayName}** đã đổi mật khẩu và xác thực thông tin thành công!",
            'login_verified' => "🎉 Chúc mừng **{$displayName}** đã đăng nhập và xác thực thông tin thành công!",
            'link_done' => "🎉 Chúc mừng **{$displayName}** đã đăng ký và xác thực thông tin thành công!",
            default => "🎉 Chào mừng **{$displayName}** đã đăng nhập thành công!",
        };

        // Kiểm tra nếu mới đăng nhập/đăng ký mà vẫn còn thiếu SĐT (từ Gmail) hoặc Gmail (từ SĐT)
        $authIssue = $this->checkBookingAuthRequirements($user);
        if ($authIssue !== null) {
            $gate = $this->buildAuthGateResponse($authIssue['mode'], $pendingBooking, 'auth-link-required');
            $gate['reply'] = "{$congratsBanner}\n\n" . $gate['reply'];
            $gate['logged_in_user'] = $user;
            $gate['clear_auth_gates'] = true;
            return $gate;
        }

        // Đã đủ tài khoản + SĐT + Gmail -> Tư vấn / Chốt ghế ngay lập tức!
        $tripId = (int) ($pendingBooking['trip_id'] ?? ($memory['active_trip_id'] ?? 0));
        $targetTrip = $tripId > 0 ? Trip::with(['route.stops', 'bus', 'bookings.bookingSeats'])->find($tripId) : null;

        if ($targetTrip) {
            $pendingSeats = array_values(array_unique(array_filter(array_map(
                fn($s) => strtoupper(trim((string) $s)),
                (array) ($pendingBooking['seats'] ?? [])
            ))));
            $pax = max(1, (int) ($memory['passenger_count'] ?? (count($pendingSeats) ?: 1)));
            $pickName = $pendingBooking['pickup_stop_name'] ?? ($memory['pickup_stop_name'] ?? null);
            $dropName = $pendingBooking['dropoff_stop_name'] ?? ($memory['dropoff_stop_name'] ?? null);

            if (!empty($pendingSeats)) {
                $advice = $this->buildSeatAdvice(
                    $pendingSeats,
                    $pax,
                    !empty($memory['has_motion_sickness']),
                    !empty($memory['is_baby']),
                    !empty($memory['is_elderly'])
                );
                $choiceResp = $this->buildPaymentChoiceResponse($targetTrip, $pendingSeats, $user, $pendingBooking['voucher_code'] ?? null, [
                    'include_seat_map' => false,
                    'pickup_stop_name' => $pickName,
                    'dropoff_stop_name' => $dropName,
                    'seat_advice' => $advice,
                ]);
                $choiceResp['reply'] = "{$congratsBanner}\n\n{$choiceResp['reply']}";
                $choiceResp['logged_in_user'] = $user;
                $choiceResp['clear_auth_gates'] = true;
                $choiceResp['source'] = 'auth-completed-seat-confirmed';
                return $choiceResp;
            }

            // Chưa có mã ghế cụ thể -> Tư vấn ghế phù hợp & mở sơ đồ 2 tầng cho khách
            $preferCheapest = !empty($memory['is_cheapest']) && empty($memory['has_motion_sickness']) && empty($memory['is_elderly']) && empty($memory['is_baby']);
            $wantsApart = !empty($memory['wants_apart']);
            $cards = $this->formatTripsForClient(collect([$targetTrip]), [], '', $pax, true, $preferCheapest, $wantsApart);
            $card = $cards[0] ?? null;
            if (!empty($card)) {
                $recSeats = $card['recommended_seats'] ?? [];
                $hasPref = !empty($memory['has_motion_sickness']) || !empty($memory['is_elderly']) || !empty($memory['is_baby']) || !empty($memory['is_rieng_tu']) || $preferCheapest || !empty($memory['auto_pick_seat']);

                if ($hasPref && !empty($recSeats)) {
                    $advice = $this->buildSeatAdvice(
                        $recSeats,
                        $pax,
                        !empty($memory['has_motion_sickness']),
                        !empty($memory['is_baby']),
                        !empty($memory['is_elderly'])
                    );
                    $choiceResp = $this->buildPaymentChoiceResponse($targetTrip, $recSeats, $user, null, [
                        'include_seat_map' => false,
                        'pickup_stop_name' => $pickName,
                        'dropoff_stop_name' => $dropName,
                        'seat_advice' => $advice,
                    ]);
                    $choiceResp['reply'] = "{$congratsBanner}\n\n{$choiceResp['reply']}";
                    $choiceResp['logged_in_user'] = $user;
                    $choiceResp['clear_auth_gates'] = true;
                    $choiceResp['source'] = 'auth-completed-seat-advised';
                    return $choiceResp;
                }

                $cards[0]['show_seat_map'] = true;
                $cards[0]['no_preselect'] = true;
                $cards[0]['recommended_seats'] = [];
                $f1Fmt = $card['price_formatted'] ?? '150.000đ';
                $f2Fmt = $card['floor2_price_formatted'] ?? '140.000đ';
                $recCsv = implode(', ', $recSeats);
                $recLine = $recCsv !== '' ? "• 🌟 **Ghế trống gợi ý:** **{$recCsv}** (bạn có thể chọn trực tiếp trên sơ đồ 2 tầng bên dưới).\n" : '';

                return [
                    'reply' => "{$congratsBanner}\n\n"
                        . "Dưới đây là tư vấn chọn giường cho chuyến **{$card['route_name']}** (**{$card['time_str']} • {$card['date_str']}**):\n"
                        . "• **Tầng 1 (Dãy A — {$f1Fmt}):** Sàn thấp êm ái giảm xóc 98%, rèm che riêng tư 100%, sạc Type-C & USB *(phù hợp người say xe, người lớn tuổi, trẻ nhỏ)*.\n"
                        . "• **Tầng 2 (Dãy B — {$f2Fmt}):** Có **rèm che riêng tư 100%**, cửa sổ ngắm cảnh thoáng, sạc USB, giá tiết kiệm hơn.\n"
                        . $recLine
                        . "\nAnh/chị bấm chọn ghế ngay trên **sơ đồ 2 tầng bên dưới** *(hoặc nhắn \"bạn chọn giúp tôi\")* để em kiểm tra ưu đãi và xuất mã thanh toán nhé!",
                    'trips' => $cards,
                    'booking_state' => [
                        'step' => 'VIEWING_SEAT_MAP',
                        'trip_id' => $targetTrip->id,
                        'seats' => [],
                        'pickup_stop_name' => $pickName,
                        'dropoff_stop_name' => $dropName,
                    ],
                    'suggestions' => array_filter([
                        $recCsv !== '' ? "Chốt ghế {$recCsv}" : null,
                        'Bạn chọn giúp tôi ghế êm nhất',
                        'Xem ưu đãi tài khoản của tôi',
                    ]),
                    'logged_in_user' => $user,
                    'clear_auth_gates' => true,
                    'source' => 'auth-completed-seat-map',
                ];
            }
        }

        $welcomeVoucherBlock = '';
        if ($svNote === '') {
            $loyWelcome = $this->getUserLoyaltyAndEligibleVouchers($user, 200000, null, 1, 200000);
            $vListWelcome = $loyWelcome['vouchers'] ?? [];
            if (!empty($vListWelcome)) {
                $tierLbl = !empty($loyWelcome['tier']) ? " (Hạng {$loyWelcome['tier']})" : '';
                $vBulletsWelcome = implode("\n", array_map(function ($v) {
                    $code = $v['code'] ?? '';
                    if ($code === 'SINHVIEN30') {
                        return "• **`SINHVIEN30`**: Giảm **30%** *(sử dụng trong 1 năm)*";
                    }
                    if ($code === 'SINHVIEN0DONG') {
                        return "• **`SINHVIEN0DONG`**: Tặng **1 vé 0đ lần đầu** *(áp dụng đơn 1 ghế)*";
                    }
                    $rule = $v['discount_rule_label'] ?? 'Ưu đãi thành viên';
                    return "• **`{$code}`**: {$rule}";
                }, array_slice($vListWelcome, 0, 5)));
                $welcomeVoucherBlock = "\n\n🎁 **Ưu đãi hiện có trên tài khoản{$tierLbl}:**\n{$vBulletsWelcome}\n*(Em sẽ tự động nhắc và áp mã giúp anh/chị ở bước thanh toán nhé!)*";
            }
        }

        return [
            'reply' => "{$congratsBanner}{$welcomeVoucherBlock}\n\nAnh/chị muốn tìm chuyến hoặc đặt vé đi **từ đâu đến đâu** và vào **ngày nào** để em tư vấn & chọn ghế phù hợp nhất cho mình ạ? 😊",
            'trips' => [],
            'booking_state' => [],
            'suggestions' => ['Tôi muốn đặt vé đi Huế', 'Đà Nẵng đi Quảng Trị', 'Ưu đãi tài khoản của tôi'],
            'logged_in_user' => $user,
            'clear_auth_gates' => true,
            'source' => 'auth-completed-welcome',
        ];
    }

    /**
     * Động cơ Hội thoại Đa Lượt cho Đăng nhập / Đăng ký / Quên mật khẩu / Liên kết SĐT & Gmail ngay dưới ô chat.
     * Hỗ trợ khách gửi từng tin nhắn rời rạc (VD: nhắn SĐT trước -> gửi -> nhắn mật khẩu -> gửi).
     */
    private function handleConversationalAuthChat(Request $request, string $message, string $unaccented, $user, array $history, array $memory, array $bookingState): ?array
    {
        $flow = is_array($bookingState['auth_flow'] ?? null) ? $bookingState['auth_flow'] : null;
        $step = (string) ($flow['step'] ?? '');
        $flowType = (string) ($flow['flow_type'] ?? 'login');
        $channel = $flow['channel'] ?? null;
        $pendingBooking = $flow['pending_booking'] ?? null;
        if (empty($pendingBooking) && !empty($bookingState['trip_id'])) {
            $pendingBooking = array_intersect_key($bookingState, array_flip([
                'trip_id', 'seats', 'payment_mode', 'voucher_code', 'pickup_stop_id', 'dropoff_stop_id', 'pickup_stop_name', 'dropoff_stop_name', 'route_name', 'time_str', 'resume_message',
            ]));
        }

        $msgTrim = trim($message);
        // Khách đang đăng nhập nhưng muốn đổi tài khoản khác / đăng xuất -> hướng dẫn tự đăng xuất ở menu góc phải rồi quay lại hỗ trợ đăng nhập
        $wantsAccountSwitchOrLogout = (bool) preg_match('/\b(doi tai khoan|chuyen tai khoan|dung tai khoan khac|muon tai khoan khac|dang nhap tai khoan khac|dang xuat|thoat tai khoan|log out|logout|sign out)\b/i', $unaccented);
        if ($wantsAccountSwitchOrLogout && $user) {
            return [
                'reply' => "Dạ em chưa thể tự đăng xuất trực tiếp thay mình để đảm bảo bảo mật tài khoản ạ! 🔐\n\n"
                    . "Để chuyển sang tài khoản khác, anh/chị **tự đăng xuất** giúp em theo 2 bước rất nhanh:\n"
                    . "1. Bấm vào **tên tài khoản của mình (`{$user->name}`) ở góc trên bên phải màn hình**.\n"
                    . "2. Kéo xuống cuối menu và chọn **🚪 `Đăng Xuất Tài Khoản`**.\n\n"
                    . "Sau khi đăng xuất xong, anh/chị quay lại khung chat này là em hỗ trợ mình **đăng nhập hoặc đăng ký tài khoản mới** ngay ạ! 😊",
                'booking_state' => $pendingBooking ?: [],
                'trips' => [],
                'suggestions' => ['Tôi muốn đặt xe', 'Xem vé của tôi', 'Hotline 0906 123 931'],
                'source' => 'account-switch-logout-guide',
            ];
        }

        $isCancelAuth = (bool) preg_match('/\b(huy dang nhap|huy dang ky|thoi khong dang|khong dang nhap nua|khong dang ky nua|thoat dang nhap|quay lai dat ve)\b/i', $unaccented);
        if ($isCancelAuth) {
            return [
                'reply' => 'Dạ vâng, em đã tạm hủy thao tác tài khoản ạ. Anh/chị cần em tư vấn chuyến xe hay thông tin gì thêm cứ nhắn em nhé!',
                'booking_state' => $pendingBooking ?: [],
                'trips' => [],
                'suggestions' => ['Tôi muốn đặt xe', 'Đà Nẵng đi Huế', 'Xem ưu đãi'],
                'clear_auth_gates' => true,
                'source' => 'auth-chat-cancelled',
            ];
        }

        // Bắt các ý định chuyển chế độ rõ ràng (VD: "quên mật khẩu", "đăng ký bằng gmail", "đăng ký sđt")
        $wantsForgot = (bool) preg_match('/\b(quen mat khau|mat mat khau|dat lai mat khau|reset password|lay lai mat khau)\b/i', $unaccented);
        $wantsRegEmail = (bool) preg_match('/\b(dang ky|tao tai khoan)\b.*\b(gmail|email|edu)\b/i', $unaccented)
            || (bool) preg_match('/^\s*(gmail|email)\s*$/i', $unaccented);
        $wantsRegPhone = (bool) preg_match('/\b(dang ky|tao tai khoan)\b.*\b(sdt|so dien thoai|dien thoai|sms)\b/i', $unaccented)
            || (bool) preg_match('/^\s*(sdt|so dien thoai)\s*$/i', $unaccented);
        $wantsRegGeneric = !$wantsRegEmail && !$wantsRegPhone && (bool) preg_match('/\b(dang ky|tao tai khoan)\b/i', $unaccented) && !str_contains($unaccented, 'admin');
        $wantsLoginSwitch = (bool) preg_match('/\b(dang nhap|chuyen sang dang nhap|toi co tai khoan roi)\b/i', $unaccented) && !str_contains($unaccented, 'admin');
        $wantsResendOtp = (bool) preg_match('/\b(gui lai otp|gui lai ma|chua nhan duoc ma|chua nhan duoc otp)\b/i', $unaccented);

        $authCtrl = app(AuthController::class);

        // Chuyển chế độ khi đang ở cổng auth hoặc khi khách chủ động nói đổi chế độ
        if ($wantsForgot && !$user) {
            $knownId = $flow['identifier'] ?? null;
            if (!$knownId) {
                if (preg_match('/([a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,})/', $msgTrim, $mEm)) {
                    $knownId = strtolower($mEm[1]);
                } elseif (preg_match('/(?:\+?84|0)[35789]\d{8}/', preg_replace('/[\.\-\s]/', '', $msgTrim), $mPh)) {
                    $knownId = $mPh[0];
                    if (str_starts_with($knownId, '+84')) $knownId = '0' . substr($knownId, 3);
                    elseif (str_starts_with($knownId, '84')) $knownId = '0' . substr($knownId, 2);
                }
            }
            if ($knownId) {
                $otpReq = Request::create('/auth/send-otp', 'POST', [
                    'target' => $knownId,
                    'type' => str_contains($knownId, '@') ? 'email' : 'phone',
                    'login_only' => true,
                ], [], [], ['HTTP_ACCEPT' => 'application/json']);
                $otpRes = $authCtrl->sendOtp($otpReq);
                $otpData = json_decode($otpRes->getContent(), true) ?? [];
                if ($otpRes->isSuccessful() && !empty($otpData['success'])) {
                    return [
                        'reply' => "🔑 **Khôi phục mật khẩu cho `{$knownId}`:**\n" . ($otpData['message'] ?? "Đã gửi mã OTP 6 số tới `{$knownId}`.") . "\n\nAnh/chị nhập **mã OTP 6 số** vừa nhận xuống đây để xác thực và đặt lại mật khẩu mới nhé!",
                        'booking_state' => array_merge($pendingBooking ?: [], [
                            'auth_gate_open' => true,
                            'auth_flow' => [
                                'step' => 'AUTH_WAIT_OTP',
                                'flow_type' => 'forgot',
                                'channel' => str_contains($knownId, '@') ? 'email' : 'phone',
                                'identifier' => $knownId,
                                'pending_booking' => $pendingBooking,
                            ],
                        ]),
                        'auth_flow_sync' => ['tab' => 'forgot', 'identifier' => $knownId, 'otpSent' => true],
                        'suggestions' => ['Gửi lại OTP', 'Hủy đăng nhập'],
                        'trips' => [],
                        'source' => 'auth-chat-forgot-otp-sent',
                    ];
                }
                return [
                    'reply' => "⚠️ " . ($otpData['message'] ?? "Không tìm thấy tài khoản `{$knownId}`. Anh/chị nhập lại SĐT hoặc Gmail đã đăng ký nhé!"),
                    'booking_state' => array_merge($pendingBooking ?: [], [
                        'auth_gate_open' => true,
                        'auth_flow' => [
                            'step' => 'AUTH_WAIT_IDENTIFIER',
                            'flow_type' => 'forgot',
                            'channel' => null,
                            'pending_booking' => $pendingBooking,
                        ],
                    ]),
                    'auth_flow_sync' => ['tab' => 'forgot'],
                    'suggestions' => ['Đăng ký bằng SĐT', 'Đăng ký bằng Gmail'],
                    'trips' => [],
                    'source' => 'auth-chat-forgot-not-found',
                ];
            }

            return [
                'reply' => "🔑 **Khôi phục mật khẩu qua OTP:**\nAnh/chị nhắn giúp em **Số điện thoại** hoặc **Gmail** của tài khoản bị quên mật khẩu vào đây, em sẽ gửi mã OTP 6 số để anh/chị đặt lại mật khẩu mới nhé!",
                'booking_state' => array_merge($pendingBooking ?: [], [
                    'auth_gate_open' => true,
                    'auth_flow' => [
                        'step' => 'AUTH_WAIT_IDENTIFIER',
                        'flow_type' => 'forgot',
                        'channel' => null,
                        'pending_booking' => $pendingBooking,
                    ],
                ]),
                'auth_flow_sync' => ['tab' => 'forgot'],
                'suggestions' => ['Đăng nhập bằng mật khẩu', 'Đăng ký tài khoản mới'],
                'trips' => [],
                'source' => 'auth-chat-forgot-ask-id',
            ];
        }

        if (($wantsRegEmail || $wantsRegPhone || $wantsRegGeneric) && !$user) {
            $newChannel = $wantsRegEmail ? 'email' : ($wantsRegPhone ? 'phone' : null);
            $hasEmbeddedId = false;
            $embeddedId = null;
            if (preg_match('/([a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,})/', $msgTrim, $mEm)) {
                $hasEmbeddedId = true;
                $embeddedId = strtolower($mEm[1]);
                $newChannel = 'email';
            } elseif (preg_match('/(?:\+?84|0)[35789]\d{8}/', preg_replace('/[\.\-\s]/', '', $msgTrim), $mPh)) {
                $hasEmbeddedId = true;
                $embeddedId = $mPh[0];
                if (str_starts_with($embeddedId, '+84')) $embeddedId = '0' . substr($embeddedId, 3);
                elseif (str_starts_with($embeddedId, '84')) $embeddedId = '0' . substr($embeddedId, 2);
                $newChannel = 'phone';
            }

            if (!$hasEmbeddedId) {
                $askTarget = $newChannel === 'email'
                    ? "📧 **Đăng ký tài khoản mới bằng Gmail / `.edu.vn`:**\nAnh/chị nhập địa chỉ **Gmail** *(hoặc email trường `.edu.vn` nếu là sinh viên để nhận ngay Gói PRO -30% 1 năm & vé 0đ lần đầu)* vào đây nhé!"
                    : ($newChannel === 'phone'
                        ? "📱 **Đăng ký tài khoản mới bằng Số điện thoại:**\nAnh/chị nhập **Số điện thoại 10 số** (VD: `0905xxxxxx`) vào ô chat nhé, em sẽ gửi mã OTP SMS về máy ngay!"
                        : "✨ **Đăng ký tài khoản mới:**\nAnh/chị muốn đăng ký bằng **Số điện thoại** hay **Gmail / `.edu.vn`** ạ? Hãy nhắn thẳng SĐT hoặc địa chỉ Email muốn đăng ký xuống ô chat nhé!");

                return [
                    'reply' => $askTarget,
                    'booking_state' => array_merge($pendingBooking ?: [], [
                        'auth_gate_open' => true,
                        'auth_flow' => [
                            'step' => 'AUTH_WAIT_IDENTIFIER',
                            'flow_type' => 'register',
                            'channel' => $newChannel,
                            'pending_booking' => $pendingBooking,
                        ],
                    ]),
                    'auth_flow_sync' => ['tab' => 'register', 'regChannel' => $newChannel ?: 'phone'],
                    'suggestions' => $newChannel === 'email' ? ['Đăng ký bằng SĐT'] : ($newChannel === 'phone' ? ['Đăng ký bằng Gmail'] : ['Đăng ký bằng SĐT', 'Đăng ký bằng Gmail']),
                    'trips' => [],
                    'source' => 'auth-chat-register-ask-id',
                ];
            }
            $flowType = 'register';
            $channel = $newChannel;
            $step = 'AUTH_WAIT_IDENTIFIER';
        }

        if ($wantsLoginSwitch && !$user) {
            return [
                'reply' => "🔑 **Đăng nhập tài khoản:**\nAnh/chị nhắn **Số điện thoại hoặc Gmail** đã đăng ký vào đây giúp em nhé! *(Hoặc nếu quên mật khẩu thì nhắn **\"quên mật khẩu\"** ạ.)*",
                'booking_state' => array_merge($pendingBooking ?: [], [
                    'auth_gate_open' => true,
                    'auth_flow' => [
                        'step' => 'AUTH_WAIT_IDENTIFIER',
                        'flow_type' => 'login',
                        'channel' => null,
                        'pending_booking' => $pendingBooking,
                    ],
                ]),
                'auth_flow_sync' => ['tab' => 'login'],
                'suggestions' => ['Quên mật khẩu?', 'Đăng ký tài khoản mới'],
                'trips' => [],
                'source' => 'auth-chat-login-ask-id',
            ];
        }

        if ($wantsResendOtp && !empty($flow['identifier'])) {
            $idResend = $flow['identifier'];
            if ($flowType === 'register') {
                $rRes = $authCtrl->sendRegisterOtp(Request::create('/register/send-otp', 'POST', [
                    'identifier' => $idResend,
                    'type' => str_contains($idResend, '@') ? 'email' : 'phone',
                ], [], [], ['HTTP_ACCEPT' => 'application/json']));
            } elseif ($flowType === 'forgot') {
                $rRes = $authCtrl->sendOtp(Request::create('/auth/send-otp', 'POST', [
                    'target' => $idResend,
                    'type' => str_contains($idResend, '@') ? 'email' : 'phone',
                    'login_only' => true,
                ], [], [], ['HTTP_ACCEPT' => 'application/json']));
            } else {
                $rRes = $authCtrl->sendProfileOtp(Request::create('/user/send-otp', 'POST', [
                    'type' => str_contains($idResend, '@') ? 'email' : 'phone',
                    'value' => $idResend,
                ], [], [], ['HTTP_ACCEPT' => 'application/json']));
            }
            $rData = json_decode($rRes->getContent(), true) ?? [];
            return [
                'reply' => !empty($rData['success'])
                    ? "📩 " . ($rData['message'] ?? "Đã gửi lại mã OTP 6 số tới `{$idResend}`.") . " Anh/chị nhập mã OTP mới vào đây nhé!"
                    : "⚠️ " . ($rData['message'] ?? 'Chưa thể gửi lại OTP lúc này.'),
                'booking_state' => $bookingState,
                'suggestions' => ['Hủy đăng nhập'],
                'trips' => [],
                'source' => 'auth-chat-otp-resent',
            ];
        }

        if (empty($flow) || $step === '') {
            return null;
        }

        $hasIdInMsg = (bool) preg_match('/([a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,})/', $msgTrim)
            || (bool) preg_match('/(?:\+?84|0)[35789]\d{8}/', preg_replace('/[\.\-\s]/', '', $msgTrim));
        $looksLikeNaturalQuestion = str_contains($msgTrim, '?')
            || (bool) preg_match('/\b(da nang|hue|quang tri|quang binh|quy nhon|buon ma thuot|diem tra|diem don|tram|ben|khong con|con.*khac|co.*khac|nua khong|nua a|khac a|khong a|may gio|gia ve|bao nhieu|chinh sach|hoan tien|huy ve|hanh ly|xe may|say xe|so do|chot ghe|giu ghe|dat ve|tim xe|uu dai|khuyen mai|tang 1|tang 2|o dau|the nao|tai sao|vi sao)\b/i', $unaccented);

        // Nếu khách đang ở bước chờ nhập SĐT/Email ban đầu mà đặt câu hỏi về xe/điểm trả/chính sách -> nhả auth_flow cho chat bình thường + AI đọc ngữ cảnh xử lý
        if (in_array($step, ['AUTH_WAIT_IDENTIFIER', 'AUTH_LINK_VALUE'], true) && !$hasIdInMsg) {
            if ($looksLikeNaturalQuestion || str_word_count($unaccented) >= 4) {
                return null;
            }
        }

        // Ở bước mật khẩu/OTP/họ tên mà khách hỏi câu hỏi rõ ràng về chuyến/trạm/chính sách -> nhả ra để không kẹt cứng
        if (in_array($step, ['AUTH_WAIT_PASSWORD', 'AUTH_WAIT_OTP', 'AUTH_WAIT_NAME', 'AUTH_WAIT_NEW_PASSWORD', 'AUTH_LINK_OTP'], true) && !$hasIdInMsg) {
            if ($looksLikeNaturalQuestion && !preg_match('/^\d{4,8}$/', $msgTrim)) {
                return null;
            }
        }

        $extractId = function (string $raw): ?string {
            if (preg_match('/([a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,})/', $raw, $mEm)) {
                return strtolower(trim($mEm[1]));
            }
            $digitsOnly = preg_replace('/[\.\-\s]/', '', $raw);
            if (preg_match('/(?:\+?84|0)[35789]\d{8}/', $digitsOnly, $mPh)) {
                $p = $mPh[0];
                if (str_starts_with($p, '+84')) return '0' . substr($p, 3);
                if (str_starts_with($p, '84') && strlen($p) === 11) return '0' . substr($p, 2);
                return $p;
            }
            return null;
        };

        $stripPasswordPrefix = function (string $raw): string {
            $cleaned = trim(preg_replace('/^(?:mật khẩu(?:\s+mới)?|mk(?:\s+mới)?|password|pass)(?:\s*(?:là|:|=)\s*|\s+)/iu', '', $raw));
            return $cleaned !== '' ? $cleaned : trim($raw);
        };

        // --- XỬ LÝ TỪNG BƯỚC CỦA AUTH FLOW ---
        if ($step === 'AUTH_WAIT_IDENTIFIER' && !$user) {
            $foundId = $extractId($msgTrim);
            if (!$foundId) {
                // Nếu khách chỉ gõ tên hoặc thứ khác chưa phải SĐT/Gmail -> nhắc rõ
                return [
                    'reply' => $flowType === 'register'
                        ? "Anh/chị vui lòng nhắn đúng **Số điện thoại 10 số** (VD: `0905123456`) hoặc **địa chỉ Gmail / `.edu.vn`** muốn đăng ký nhé!"
                        : "Anh/chị vui lòng nhắn **Số điện thoại** hoặc **Gmail** của tài khoản để em kiểm tra giúp mình nhé!",
                    'booking_state' => $bookingState,
                    'suggestions' => ['Đăng ký bằng SĐT', 'Đăng ký bằng Gmail', 'Quên mật khẩu?'],
                    'trips' => [],
                    'source' => 'auth-chat-need-valid-id',
                ];
            }

            $isEmailId = str_contains($foundId, '@');
            if ($flowType === 'register') {
                $sRes = $authCtrl->sendRegisterOtp(Request::create('/register/send-otp', 'POST', [
                    'identifier' => $foundId,
                    'type' => $isEmailId ? 'email' : 'phone',
                ], [], [], ['HTTP_ACCEPT' => 'application/json']));
                $sData = json_decode($sRes->getContent(), true) ?? [];
                if (!$sRes->isSuccessful() || empty($sData['success'])) {
                    $alreadyExists = !empty($sData['is_already_registered']);
                    return [
                        'reply' => "⚠️ " . ($sData['message'] ?? 'Không thể gửi OTP đăng ký.') . ($alreadyExists ? "\n\nNếu đây là tài khoản của anh/chị, nhắn mật khẩu hoặc nhắn **\"đăng nhập\"** để em chuyển sang đăng nhập luôn nhé!" : ''),
                        'booking_state' => $alreadyExists ? array_merge($pendingBooking ?: [], [
                            'auth_gate_open' => true,
                            'auth_flow' => [
                                'step' => 'AUTH_WAIT_PASSWORD',
                                'flow_type' => 'login',
                                'channel' => $isEmailId ? 'email' : 'phone',
                                'identifier' => $foundId,
                                'pending_booking' => $pendingBooking,
                            ],
                        ]) : $bookingState,
                        'auth_flow_sync' => $alreadyExists ? ['tab' => 'login', 'identifier' => $foundId] : null,
                        'suggestions' => $alreadyExists ? ['Quên mật khẩu?', 'Dùng SĐT/Gmail khác'] : ['Dùng SĐT/Gmail khác'],
                        'trips' => [],
                        'source' => 'auth-chat-register-send-err',
                    ];
                }

                return [
                    'reply' => "📩 " . ($sData['message'] ?? "Đã gửi mã OTP 6 số tới `{$foundId}`.") . "\n\nAnh/chị nhập **mã OTP 6 số** vừa nhận xuống đây để xác thực nhé!",
                    'booking_state' => array_merge($pendingBooking ?: [], [
                        'auth_gate_open' => true,
                        'auth_flow' => [
                            'step' => 'AUTH_WAIT_OTP',
                            'flow_type' => 'register',
                            'channel' => $isEmailId ? 'email' : 'phone',
                            'identifier' => $foundId,
                            'pending_booking' => $pendingBooking,
                        ],
                    ]),
                    'auth_flow_sync' => [
                        'tab' => 'register',
                        'regChannel' => $isEmailId ? 'email' : 'phone',
                        'identifier' => $foundId,
                        'otpSent' => true,
                    ],
                    'suggestions' => ['Gửi lại OTP', 'Hủy đăng nhập'],
                    'trips' => [],
                    'source' => 'auth-chat-register-otp-sent',
                ];
            }

            if ($flowType === 'forgot') {
                $fRes = $authCtrl->sendOtp(Request::create('/auth/send-otp', 'POST', [
                    'target' => $foundId,
                    'type' => $isEmailId ? 'email' : 'phone',
                    'login_only' => true,
                ], [], [], ['HTTP_ACCEPT' => 'application/json']));
                $fData = json_decode($fRes->getContent(), true) ?? [];
                if (!$fRes->isSuccessful() || empty($fData['success'])) {
                    return [
                        'reply' => "⚠️ " . ($fData['message'] ?? "Tài khoản `{$foundId}` chưa có trên hệ thống."),
                        'booking_state' => $bookingState,
                        'suggestions' => ['Đăng ký tài khoản mới'],
                        'trips' => [],
                        'source' => 'auth-chat-forgot-send-err',
                    ];
                }
                return [
                    'reply' => "📩 " . ($fData['message'] ?? "Đã gửi mã OTP 6 số tới `{$foundId}`.") . "\n\nAnh/chị nhập **mã OTP 6 số** xuống ô chat để đặt lại mật khẩu mới nhé!",
                    'booking_state' => array_merge($pendingBooking ?: [], [
                        'auth_gate_open' => true,
                        'auth_flow' => [
                            'step' => 'AUTH_WAIT_OTP',
                            'flow_type' => 'forgot',
                            'channel' => $isEmailId ? 'email' : 'phone',
                            'identifier' => $foundId,
                            'pending_booking' => $pendingBooking,
                        ],
                    ]),
                    'auth_flow_sync' => ['tab' => 'forgot', 'identifier' => $foundId, 'otpSent' => true],
                    'suggestions' => ['Gửi lại OTP'],
                    'trips' => [],
                    'source' => 'auth-chat-forgot-otp-sent',
                ];
            }

            // flow_type === 'login'
            $existingUser = $isEmailId
                ? User::whereRaw('LOWER(TRIM(email)) = ?', [$foundId])->first()
                : User::whereRaw("REPLACE(REPLACE(REPLACE(phone, '.', ''), ' ', ''), '-', '') = ?", [$foundId])
                    ->orWhere('phone', $foundId)
                    ->orWhere('email', $foundId . '@nhaxekientruc.vn')
                    ->first();

            if (!$existingUser) {
                return [
                    'reply' => "ℹ️ Tài khoản **`{$foundId}`** chưa được đăng ký trên hệ thống. Anh/chị có muốn em hỗ trợ **đăng ký mới ngay bằng `{$foundId}`** luôn không ạ? *(Nhắn **\"đăng ký\"** hoặc nhập SĐT/Gmail khác nhé!)*",
                    'booking_state' => array_merge($pendingBooking ?: [], [
                        'auth_gate_open' => true,
                        'auth_flow' => [
                            'step' => 'AUTH_WAIT_IDENTIFIER',
                            'flow_type' => 'register',
                            'channel' => $isEmailId ? 'email' : 'phone',
                            'suggested_id' => $foundId,
                            'pending_booking' => $pendingBooking,
                        ],
                    ]),
                    'auth_flow_sync' => ['tab' => 'register', 'regChannel' => $isEmailId ? 'email' : 'phone', 'identifier' => $foundId],
                    'suggestions' => ["Đăng ký ngay với {$foundId}", 'Thử tài khoản khác'],
                    'trips' => [],
                    'source' => 'auth-chat-login-not-found',
                ];
            }
            if ($existingUser->status === 'LOCKED' || $existingUser->status === 'DELETED') {
                return [
                    'reply' => "⛔ Tài khoản **`{$foundId}`** hiện không hoạt động ({$existingUser->status}). Vui lòng liên hệ Hotline **0906 123 931** để được hỗ trợ!",
                    'booking_state' => $bookingState,
                    'trips' => [],
                    'source' => 'auth-chat-login-locked',
                ];
            }

            // Kiểm tra xem khách có gõ gộp luôn mật khẩu cùng dòng không (VD: "0905123456 mk 123456")
            $inlinePw = null;
            if (preg_match('/(?:mật khẩu|mk|password|pass)\s*(?:là|:|=)?\s*(\S{4,})/iu', $msgTrim, $mInlinePw)) {
                $inlinePw = $mInlinePw[1];
            }

            if ($inlinePw !== null) {
                $isAdminAcc = strtolower((string) ($existingUser->role ?? '')) === 'admin';
                $pwMatched = $isAdminAcc
                    ? Hash::check($inlinePw, (string) $existingUser->password)
                    : Hash::check($inlinePw, (string) $existingUser->password);
                if ($pwMatched) {
                    Auth::login($existingUser, true);
                    if ($request->hasSession()) {
                        $request->session()->regenerate();
                    }
                    return $this->buildAuthCompletedWelcomeAndSeatAdvice($existingUser, $pendingBooking, 'login', $memory, $history);
                }
            }

            return [
                'reply' => "Dạ em đã tìm thấy tài khoản **`{$foundId}`**. Anh/chị nhập **mật khẩu** vào ô chat bên dưới để đăng nhập nhé!\n*(Nếu không nhớ mật khẩu, nhắn **\"quên mật khẩu\"** để đặt lại mật khẩu qua OTP ạ.)*",
                'booking_state' => array_merge($pendingBooking ?: [], [
                    'auth_gate_open' => true,
                    'auth_flow' => [
                        'step' => 'AUTH_WAIT_PASSWORD',
                        'flow_type' => 'login',
                        'channel' => $isEmailId ? 'email' : 'phone',
                        'identifier' => $foundId,
                        'pending_booking' => $pendingBooking,
                    ],
                ]),
                'auth_flow_sync' => ['tab' => 'login', 'identifier' => $foundId],
                'suggestions' => ['Quên mật khẩu?', 'Dùng tài khoản khác'],
                'trips' => [],
                'source' => 'auth-chat-ask-password',
            ];
        }

        if ($step === 'AUTH_WAIT_PASSWORD' && !$user) {
            $idCur = (string) ($flow['identifier'] ?? '');
            // Nếu khách gửi lại SĐT/Email khác ở bước này
            $maybeNewId = $extractId($msgTrim);
            if ($maybeNewId && $maybeNewId !== $idCur && preg_match('/^[\w\.\@\+\-\s]{9,50}$/', $msgTrim)) {
                $flow['step'] = 'AUTH_WAIT_IDENTIFIER';
                $bookingState['auth_flow'] = $flow;
                return $this->handleConversationalAuthChat($request, $message, $unaccented, $user, $history, $memory, $bookingState);
            }

            $pwInput = $stripPasswordPrefix($msgTrim);
            $isEmailCur = str_contains($idCur, '@');
            $targetUser = $isEmailCur
                ? User::whereRaw('LOWER(TRIM(email)) = ?', [$idCur])->first()
                : User::whereRaw("REPLACE(REPLACE(REPLACE(phone, '.', ''), ' ', ''), '-', '') = ?", [$idCur])
                    ->orWhere('phone', $idCur)
                    ->orWhere('email', $idCur . '@nhaxekientruc.vn')
                    ->first();

            $pwOk = $targetUser && Hash::check($pwInput, (string) $targetUser->password);

            if (!$pwOk) {
                return [
                    'reply' => "⚠️ Mật khẩu cho **`{$idCur}`** chưa đúng ạ! Anh/chị thử nhập lại mật khẩu, hoặc nhắn **\"quên mật khẩu\"** để xác thực OTP và đặt mật khẩu mới nhé.",
                    'booking_state' => $bookingState,
                    'suggestions' => ['Quên mật khẩu?', 'Thử tài khoản khác'],
                    'trips' => [],
                    'source' => 'auth-chat-wrong-password',
                ];
            }

            Auth::login($targetUser, true);
            if ($request->hasSession()) {
                $request->session()->regenerate();
            }
            return $this->buildAuthCompletedWelcomeAndSeatAdvice($targetUser, $pendingBooking, 'login', $memory, $history);
        }

        if ($step === 'AUTH_WAIT_OTP' && !$user) {
            $idCur = (string) ($flow['identifier'] ?? '');
            if (!preg_match('/\b(\d{6})\b/', $msgTrim, $mOtp)) {
                return [
                    'reply' => "Anh/chị nhập đúng **mã OTP gồm 6 chữ số** đã gửi tới `{$idCur}` giúp em nhé! *(Nếu chưa nhận được, nhắn **\"gửi lại OTP\"** ạ.)*",
                    'booking_state' => $bookingState,
                    'suggestions' => ['Gửi lại OTP', 'Hủy đăng nhập'],
                    'trips' => [],
                    'source' => 'auth-chat-need-6-digit-otp',
                ];
            }
            $otpVal = $mOtp[1];

            if ($flowType === 'forgot') {
                $vRes = $authCtrl->verifyOtp(Request::create('/auth/verify-otp', 'POST', [
                    'target' => $idCur,
                    'otp' => $otpVal,
                    'login_only' => true,
                    'forgot_password' => true,
                ], [], [], ['HTTP_ACCEPT' => 'application/json']));
                $vData = json_decode($vRes->getContent(), true) ?? [];
                if (!$vRes->isSuccessful() || empty($vData['success']) || empty($vData['user'])) {
                    return [
                        'reply' => "⚠️ " . ($vData['message'] ?? 'Mã OTP không đúng hoặc đã hết hạn. Anh/chị kiểm tra và nhập lại 6 số nhé!'),
                        'booking_state' => $bookingState,
                        'suggestions' => ['Gửi lại OTP'],
                        'trips' => [],
                        'source' => 'auth-chat-forgot-otp-err',
                    ];
                }
                return [
                    'reply' => "✅ Xác thực OTP thành công cho **`{$idCur}`**!\n\nAnh/chị nhập **mật khẩu mới** muốn đặt (tối thiểu **6 ký tự**) vào ô chat nhé *(hoặc nhắn **\"bỏ qua\"** nếu muốn giữ mật khẩu cũ và tiếp tục đặt vé ngay)*!",
                    'booking_state' => array_merge($pendingBooking ?: [], [
                        'auth_gate_open' => true,
                        'auth_flow' => [
                            'step' => 'AUTH_WAIT_NEW_PASSWORD',
                            'flow_type' => 'forgot',
                            'channel' => $flow['channel'] ?? null,
                            'identifier' => $idCur,
                            'pending_booking' => $pendingBooking,
                        ],
                    ]),
                    'auth_flow_sync' => ['tab' => 'forgot', 'identifier' => $idCur, 'otpVerified' => true],
                    'suggestions' => ['Bỏ qua, giữ mật khẩu cũ'],
                    'trips' => [],
                    'source' => 'auth-chat-forgot-ask-new-pw',
                ];
            }

            // flow_type === 'register'
            $vRes = $authCtrl->verifyRegisterOtp(Request::create('/register/verify-otp', 'POST', [
                'identifier' => $idCur,
                'otp' => $otpVal,
            ], [], [], ['HTTP_ACCEPT' => 'application/json']));
            $vData = json_decode($vRes->getContent(), true) ?? [];
            if (!$vRes->isSuccessful() || empty($vData['success'])) {
                return [
                    'reply' => "⚠️ " . ($vData['message'] ?? 'Mã OTP chưa đúng hoặc đã hết hạn. Anh/chị thử nhập lại 6 số nhé!'),
                    'booking_state' => $bookingState,
                    'suggestions' => ['Gửi lại OTP'],
                    'trips' => [],
                    'source' => 'auth-chat-reg-otp-err',
                ];
            }

            return [
                'reply' => "✅ Xác thực OTP cho **`{$idCur}`** thành công!\n\nMời anh/chị nhập **Họ và tên chính xác** của mình để nhà xe thuận tiện liên hệ khi đón/trả khách ạ *(không bắt buộc — có thể nhắn **\"bỏ qua\"** để chuyển sang bước đặt mật khẩu)*.",
                'booking_state' => array_merge($pendingBooking ?: [], [
                    'auth_gate_open' => true,
                    'auth_flow' => [
                        'step' => 'AUTH_WAIT_NAME',
                        'flow_type' => 'register',
                        'channel' => $flow['channel'] ?? null,
                        'identifier' => $idCur,
                        'pending_booking' => $pendingBooking,
                    ],
                ]),
                'auth_flow_sync' => ['tab' => 'register', 'identifier' => $idCur, 'otpVerified' => true],
                'suggestions' => ['Bỏ qua bước nhập tên'],
                'trips' => [],
                'source' => 'auth-chat-reg-ask-name',
            ];
        }

        if ($step === 'AUTH_WAIT_NAME' && !$user) {
            $skipName = (bool) preg_match('/\b(bo qua|khong|ko|skip|mac dinh|de sau|khong can|khong nhap|khoi)\b/i', $unaccented);
            $chosenName = $skipName ? '' : trim(preg_replace('/^(?:tên tôi là|tôi tên|họ tên|tên là|tên)\s*(?:là|:)?\s*/iu', '', $msgTrim));
            return [
                'reply' => ($chosenName !== '' ? "Dạ em đã ghi nhận tên **{$chosenName}**!" : "Dạ vâng, hệ thống sẽ tự đặt tên hiển thị mặc định cho mình (bạn có thể đổi sau bất kỳ lúc nào)!")
                    . "\n\nBước cuối: anh/chị nhập **mật khẩu** muốn đặt cho tài khoản (tối thiểu **6 ký tự**) vào ô chat nhé!",
                'booking_state' => array_merge($pendingBooking ?: [], [
                    'auth_gate_open' => true,
                    'auth_flow' => [
                        'step' => 'AUTH_WAIT_NEW_PASSWORD',
                        'flow_type' => 'register',
                        'channel' => $flow['channel'] ?? null,
                        'identifier' => $flow['identifier'] ?? '',
                        'name' => $chosenName,
                        'pending_booking' => $pendingBooking,
                    ],
                ]),
                'auth_flow_sync' => ['tab' => 'register', 'name' => $chosenName, 'otpVerified' => true],
                'suggestions' => [],
                'trips' => [],
                'source' => 'auth-chat-reg-ask-pw',
            ];
        }

        if ($step === 'AUTH_WAIT_NEW_PASSWORD') {
            $idCur = (string) ($flow['identifier'] ?? '');
            if ($flowType === 'forgot') {
                $skipReset = (bool) preg_match('/\b(bo qua|giu mat khau cu|khong doi|ko doi|skip)\b/i', $unaccented);
                if ($skipReset && $user) {
                    return $this->buildAuthCompletedWelcomeAndSeatAdvice($user, $pendingBooking, 'login', $memory, $history);
                }
                $newPw = $stripPasswordPrefix($msgTrim);
                if (strlen($newPw) < 6) {
                    return [
                        'reply' => '⚠️ Mật khẩu mới cần ít nhất **6 ký tự** ạ. Anh/chị nhập lại mật khẩu dài hơn chút nhé *(hoặc nhắn **"bỏ qua"** để giữ mật khẩu cũ)*!',
                        'booking_state' => $bookingState,
                        'suggestions' => ['Bỏ qua, giữ mật khẩu cũ'],
                        'trips' => [],
                        'source' => 'auth-chat-pw-too-short',
                    ];
                }
                $rstRes = $authCtrl->resetPasswordByOtp(Request::create('/auth/reset-password-otp', 'POST', [
                    'target' => $idCur,
                    'new_password' => $newPw,
                    'new_password_confirmation' => $newPw,
                ], [], [], ['HTTP_ACCEPT' => 'application/json']));
                $rstData = json_decode($rstRes->getContent(), true) ?? [];
                if (!$rstRes->isSuccessful() || empty($rstData['success'])) {
                    return [
                        'reply' => '⚠️ ' . ($rstData['message'] ?? 'Không thể cập nhật mật khẩu mới lúc này.'),
                        'booking_state' => $bookingState,
                        'trips' => [],
                        'source' => 'auth-chat-reset-pw-err',
                    ];
                }
                $loggedUser = Auth::user() ?: User::find($rstData['user']['id'] ?? 0);
                return $this->buildAuthCompletedWelcomeAndSeatAdvice($loggedUser, $pendingBooking, 'forgot_reset', $memory, $history);
            }

            // flow_type === 'register'
            $newPw = $stripPasswordPrefix($msgTrim);
            if (strlen($newPw) < 6) {
                return [
                    'reply' => '⚠️ Mật khẩu đăng ký cần tối thiểu **6 ký tự** ạ. Anh/chị nhập lại giúp em nhé!',
                    'booking_state' => $bookingState,
                    'trips' => [],
                    'source' => 'auth-chat-reg-pw-short',
                ];
            }
            $regRes = $authCtrl->register(Request::create('/register', 'POST', [
                'name' => $flow['name'] ?? '',
                'identifier' => $idCur,
                'password' => $newPw,
                'password_confirmation' => $newPw,
                'require_otp' => true,
                'is_student' => str_contains(strtolower($idCur), '.edu.vn'),
            ], [], [], ['HTTP_ACCEPT' => 'application/json']));
            $regData = json_decode($regRes->getContent(), true) ?? [];
            if (!$regRes->isSuccessful() || empty($regData['success'])) {
                return [
                    'reply' => '⚠️ ' . ($regData['message'] ?? 'Không thể hoàn tất đăng ký lúc này.'),
                    'booking_state' => $bookingState,
                    'trips' => [],
                    'source' => 'auth-chat-reg-complete-err',
                ];
            }
            $newUser = Auth::user() ?: User::find($regData['user']['id'] ?? 0);
            return $this->buildAuthCompletedWelcomeAndSeatAdvice($newUser, $pendingBooking, 'register', $memory, $history);
        }

        // --- LIÊN KẾT SĐT HOẶC GMAIL QUA Ô CHAT KHI ĐÃ ĐĂNG NHẬP ---
        if ($step === 'AUTH_LINK_VALUE' && $user) {
            $linkType = $flowType === 'link_phone' ? 'phone' : 'email';
            $foundVal = $extractId($msgTrim);
            if (!$foundVal || ($linkType === 'phone' && str_contains($foundVal, '@')) || ($linkType === 'email' && !str_contains($foundVal, '@'))) {
                return [
                    'reply' => $linkType === 'phone'
                        ? 'Anh/chị vui lòng nhập đúng **Số điện thoại 10 số** (VD: `0905xxxxxx`) để em gửi OTP SMS liên kết nhé!'
                        : 'Anh/chị vui lòng nhập đúng **địa chỉ Gmail** (hoặc `.edu.vn`) để em gửi OTP Email liên kết nhé!',
                    'booking_state' => $bookingState,
                    'trips' => [],
                    'source' => 'auth-chat-link-need-value',
                ];
            }
            $pRes = $authCtrl->sendProfileOtp(Request::create('/user/send-otp', 'POST', [
                'type' => $linkType,
                'value' => $foundVal,
            ], [], [], ['HTTP_ACCEPT' => 'application/json']));
            $pData = json_decode($pRes->getContent(), true) ?? [];
            if (!$pRes->isSuccessful() || empty($pData['success'])) {
                return [
                    'reply' => '⚠️ ' . ($pData['message'] ?? 'Không gửi được OTP liên kết.'),
                    'booking_state' => $bookingState,
                    'trips' => [],
                    'source' => 'auth-chat-link-send-err',
                ];
            }
            return [
                'reply' => "📩 " . ($pData['message'] ?? "Đã gửi mã OTP 6 số tới `{$foundVal}`.") . "\n\nAnh/chị nhập **mã OTP 6 số** vừa nhận xuống đây để hoàn tất nhé!",
                'booking_state' => array_merge($pendingBooking ?: [], [
                    'auth_gate_open' => true,
                    'auth_flow' => [
                        'step' => 'AUTH_LINK_OTP',
                        'flow_type' => $flowType,
                        'channel' => $linkType,
                        'identifier' => $foundVal,
                        'pending_booking' => $pendingBooking,
                    ],
                ]),
                'auth_flow_sync' => ['linkValue' => $foundVal, 'linkOtpSent' => true],
                'suggestions' => ['Gửi lại OTP'],
                'trips' => [],
                'source' => 'auth-chat-link-otp-sent',
            ];
        }

        if ($step === 'AUTH_LINK_OTP' && $user) {
            if (!preg_match('/\b(\d{6})\b/', $msgTrim, $mOtp)) {
                return [
                    'reply' => 'Anh/chị nhập đủ **6 chữ số OTP** vừa nhận để hoàn tất liên kết nhé!',
                    'booking_state' => $bookingState,
                    'suggestions' => ['Gửi lại OTP'],
                    'trips' => [],
                    'source' => 'auth-chat-link-need-otp',
                ];
            }
            $pvRes = $authCtrl->verifyProfileOtp(Request::create('/user/verify-otp', 'POST', [
                'otp' => $mOtp[1],
            ], [], [], ['HTTP_ACCEPT' => 'application/json']));
            $pvData = json_decode($pvRes->getContent(), true) ?? [];
            if (!$pvRes->isSuccessful() || empty($pvData['success'])) {
                return [
                    'reply' => '⚠️ ' . ($pvData['message'] ?? 'Mã OTP không đúng hoặc đã hết hạn.'),
                    'booking_state' => $bookingState,
                    'suggestions' => ['Gửi lại OTP'],
                    'trips' => [],
                    'source' => 'auth-chat-link-verify-err',
                ];
            }
            return $this->buildAuthCompletedWelcomeAndSeatAdvice($user->fresh(), $pendingBooking, 'link_done', $memory, $history);
        }

        return null;
    }

    /**
     * Lấy chính xác hạng thành viên, điểm tích lũy và danh sách mã ưu đãi khả dụng từ Database cho tài khoản hiện tại.
     */
    private function getUserLoyaltyAndEligibleVouchers($authUser, float $subtotal = 0, ?string $emailOverride = null, int $seatCount = 1, float $unitSeatFare = 0.0): array
    {
        if (!$authUser) {
            return [
                'tier' => null,
                'points' => 0,
                'is_student' => false,
                'paid_bookings_count' => 0,
                'vouchers' => [],
                'blocked_notes' => [],
            ];
        }

        $tier = strtoupper((string) ($authUser->loyalty_tier ?: 'MEMBER'));
        $points = (int) ($authUser?->reward_points ?? 0);
        $emailLower = strtolower(trim((string) ($emailOverride ?: ($authUser?->email ?? ''))));
        $isStudent = ($authUser && !empty($authUser->is_student))
            || str_contains($emailLower, '.edu.vn')
            || str_contains($emailLower, 'sinhvien');

        $paidBookingsCount = 0;
        $hasUsedZeroTrip = (bool) ($authUser?->student_first_trip_used ?? false);
        if ($authUser) {
            $paidBookingsCount = \App\Models\Booking::where(function ($q) use ($authUser) {
                $q->where('user_id', $authUser->id);
                if (!empty($authUser->phone)) {
                    $q->orWhere('customer_phone', $authUser->phone);
                }
            })->where(function ($q) {
                $q->whereIn('payment_status', ['PAID', 'DEPOSIT_PAID', 'PARTIALLY_PAID', 'REFUNDED'])
                  ->orWhereNotNull('payment_confirmed_at');
            })->count();

            if (!$hasUsedZeroTrip) {
                $hasUsedZeroTrip = \App\Models\Booking::where('user_id', $authUser->id)
                    ->whereIn('voucher_code', ['SINHVIEN100', 'SINHVIEN0DONG', 'SV0DONG', 'TET0DONG', 'VE0DONG'])
                    ->whereNotIn('payment_status', ['CANCELLED', 'REFUNDED'])
                    ->exists();
            }
        }

        $now = Carbon::now('Asia/Ho_Chi_Minh');
        $activeVouchers = \App\Models\Voucher::where('is_active', true)->get();
        $eligible = [];
        $blockedNotes = [];

        $svExpAt = null;
        $svDaysLeft = null;
        if ($isStudent && $authUser) {
            $svExpAt = $authUser->student_discount_expires_at
                ? Carbon::parse($authUser->student_discount_expires_at, 'Asia/Ho_Chi_Minh')
                : ($authUser->created_at ? Carbon::parse($authUser->created_at, 'Asia/Ho_Chi_Minh')->addYear() : $now->copy()->addYear());
            $svDaysLeft = max(0, (int) $now->copy()->startOfDay()->diffInDays($svExpAt->copy()->startOfDay(), false));
        }

        foreach ($activeVouchers as $v) {
            $code = strtoupper($v->code);
            if (!empty($v->valid_from) && Carbon::parse($v->valid_from)->gt($now)) {
                continue;
            }
            if ($code !== 'SINHVIEN0DONG' && $code !== 'SINHVIEN30' && !empty($v->valid_until) && Carbon::parse($v->valid_until)->lt($now)) {
                continue;
            }
            $usedCnt = (int) ($v->used_count ?? $v->usage_count ?? 0);
            if (!empty($v->usage_limit) && $usedCnt >= (int) $v->usage_limit) {
                continue;
            }
            if (!empty($v->min_order_value) && $subtotal > 0 && $subtotal < (float) $v->min_order_value) {
                continue;
            }
            if ($code === 'SINHVIEN0DONG') {
                if (!$isStudent || $hasUsedZeroTrip) {
                    continue;
                }
                if ($seatCount > 1) {
                    $blockedNotes[] = "ℹ️ *Mã **`SINHVIEN0DONG`** (giảm **100%**) chỉ áp dụng khi đặt **1 ghế** ạ. Với đơn **{$seatCount} ghế** này, anh/chị có thể chọn mã ưu đãi khác bên trên (như giảm **30%**) cho cả đơn, hoặc đặt riêng **1 ghế** nếu muốn sử dụng vé 0đ nhé!*";
                    continue;
                }
            }
            if ($code === 'SINHVIEN30') {
                if (!$isStudent || ($svExpAt && $svExpAt->lt($now))) {
                    continue;
                }
            }
            if (str_starts_with($code, 'SINHVIEN') && !$isStudent) {
                continue;
            }
            if ($code === 'CHAOBAOMOI' && $authUser && $paidBookingsCount > 0) {
                continue;
            }

            $maxUsesUser = (int) ($v->max_uses_per_user ?: ($code === 'SINHVIEN0DONG' ? 1 : 0));
            if ($authUser && $maxUsesUser > 0) {
                $usedVoucherCount = \App\Models\Booking::where('user_id', $authUser->id)
                    ->where('voucher_code', $code)
                    ->where(function ($q) {
                        $q->whereIn('payment_status', ['PAID', 'DEPOSIT_PAID', 'PARTIALLY_PAID', 'REFUNDED'])
                          ->orWhereNotNull('payment_confirmed_at');
                    })
                    ->count();
                if ($usedVoucherCount >= $maxUsesUser) {
                    continue;
                }
            }
            $usesText = $maxUsesUser > 0 ? "dùng tối đa **{$maxUsesUser} lần**/tài khoản" : 'không giới hạn số lần';

            $discountAmt = 0.0;
            $ruleLabel = '';
            $isFixed = strtoupper((string) $v->discount_type) === 'FIXED';
            if ($code === 'SINHVIEN0DONG') {
                $capVal = (float) ($v->max_discount ?: 500000);
                $ruleLabel = "giảm **100%** *(dành cho vé đặt **1 ghế**, tối đa " . number_format($capVal, 0, ',', '.') . "đ)*";
                $validityText = '**không giới hạn** thời hạn sử dụng';
                if ($subtotal > 0) {
                    $oneSeatBase = $unitSeatFare > 0 ? $unitSeatFare : ($seatCount > 0 ? round($subtotal / $seatCount) : $subtotal);
                    $discountAmt = min($capVal, $oneSeatBase, $subtotal);
                }
            } elseif ($isFixed) {
                $valFmt = number_format((float) $v->discount_value, 0, ',', '.') . 'đ';
                $ruleLabel = "giảm thẳng **{$valFmt}**";
                $validityText = !empty($v->valid_until) ? 'hạn đến **' . Carbon::parse($v->valid_until)->format('d/m/Y') . '**' : 'không giới hạn thời hạn';
                if ($subtotal > 0) {
                    $discountAmt = min((float) $v->discount_value, $subtotal);
                }
            } else {
                $pctStr = rtrim(rtrim(number_format((float) $v->discount_value, 2, '.', ''), '0'), '.');
                $capVal = (float) ($v->max_discount ?: 0);
                $ruleLabel = "giảm **{$pctStr}%**" . ($capVal > 0 ? ' *(tối đa ' . number_format($capVal, 0, ',', '.') . 'đ/đơn)*' : '');
                if ($code === 'SINHVIEN30' && $svExpAt) {
                    $validityText = "hiệu lực **1 năm** từ lúc đăng ký — **còn {$svDaysLeft} ngày sử dụng** *(đến {$svExpAt->format('d/m/Y')})*";
                } else {
                    $validityText = !empty($v->valid_until) ? 'hạn đến **' . Carbon::parse($v->valid_until)->format('d/m/Y') . '**' : 'không giới hạn thời hạn';
                }
                if ($subtotal > 0) {
                    $raw = round($subtotal * (((float) $v->discount_value) / 100.0));
                    $cap = $capVal > 0 ? $capVal : 500000;
                    $discountAmt = min($cap, $raw, $subtotal);
                }
            }

            $eligible[] = [
                'code' => $code,
                'description' => $v->description ?: "Giảm {$v->discount_value}" . ($isFixed ? 'đ' : '%'),
                'discount_type' => strtoupper((string) $v->discount_type),
                'discount_value' => (float) $v->discount_value,
                'max_discount' => (float) ($v->max_discount ?: 0),
                'min_order_value' => (float) ($v->min_order_value ?: 0),
                'max_seats' => $code === 'SINHVIEN0DONG' ? 1 : null,
                'discount_rule_label' => $ruleLabel,
                'uses_text' => $usesText,
                'validity_text' => $validityText,
                'discount_amount' => (int) $discountAmt,
                'discount_formatted' => number_format($discountAmt, 0, ',', '.') . 'đ',
                'final_total' => (int) max(0, $subtotal - $discountAmt),
                'final_total_formatted' => number_format(max(0, $subtotal - $discountAmt), 0, ',', '.') . 'đ',
            ];
        }

        // Bổ sung mã đặc quyền từ Gói Hội Viên đang còn hiệu lực (ULTRA40 / PRO30 / ECO20)
        if ($authUser) {
            $planUpper = strtoupper((string) ($authUser->membership_plan ?? ''));
            $planNotCancelled = !in_array($planUpper, ['', 'CANCELLED', 'STANDARD', 'THUONG'], true);
            $planNotExpired = empty($authUser->membership_expires_at) || Carbon::parse($authUser->membership_expires_at)->isFuture();
            if ($planNotCancelled && $planNotExpired) {
                $planCode = str_contains($planUpper, 'ULTRA') ? 'ULTRA40' : (str_contains($planUpper, 'ECO') ? 'ECO20' : 'PRO30');
                $planPct = $planCode === 'ULTRA40' ? 40 : ($planCode === 'ECO20' ? 20 : 30);
                $alreadyHasCode = collect($eligible)->contains(fn($item) => ($item['code'] ?? '') === $planCode || ($planCode === 'PRO30' && $isStudent && ($item['code'] ?? '') === 'SINHVIEN30'));
                if (!$alreadyHasCode) {
                    $planDiscountAmt = $subtotal > 0 ? (int) min($subtotal, round($subtotal * ($planPct / 100.0))) : 0;
                    $planExpStr = !empty($authUser->membership_expires_at)
                        ? 'còn **' . max(0, (int) $now->copy()->startOfDay()->diffInDays(Carbon::parse($authUser->membership_expires_at)->startOfDay(), false)) . ' ngày** (đến ' . Carbon::parse($authUser->membership_expires_at)->format('d/m/Y') . ')'
                        : 'đang còn hiệu lực';
                    $eligible[] = [
                        'code' => $planCode,
                        'description' => "Đặc quyền Gói Hội Viên {$planUpper} (-{$planPct}%)",
                        'discount_type' => 'PERCENT',
                        'discount_value' => (float) $planPct,
                        'max_discount' => 0.0,
                        'min_order_value' => 0.0,
                        'max_seats' => null,
                        'discount_rule_label' => "đặc quyền Gói {$planUpper}, giảm **{$planPct}%**",
                        'uses_text' => 'không giới hạn lượt trong thời hạn gói',
                        'validity_text' => $planExpStr,
                        'discount_amount' => $planDiscountAmt,
                        'discount_formatted' => number_format($planDiscountAmt, 0, ',', '.') . 'đ',
                        'final_total' => (int) max(0, $subtotal - $planDiscountAmt),
                        'final_total_formatted' => number_format(max(0, $subtotal - $planDiscountAmt), 0, ',', '.') . 'đ',
                    ];
                }
            }
        }

        if ($subtotal > 0 && count($eligible) > 1) {
            usort($eligible, function ($a, $b) {
                $cmp = ($b['discount_amount'] ?? 0) <=> ($a['discount_amount'] ?? 0);
                return $cmp !== 0 ? $cmp : (($b['discount_value'] ?? 0) <=> ($a['discount_value'] ?? 0));
            });
        }

        return [
            'logged_in' => (bool) $authUser,
            'tier' => $tier,
            'points' => $points,
            'is_student' => $isStudent,
            'has_used_zero_trip' => $hasUsedZeroTrip,
            'paid_bookings_count' => $paidBookingsCount,
            'vouchers' => $eligible,
            'blocked_notes' => $blockedNotes,
        ];
    }

    /**
     * Kiểm tra & áp dụng một mã ưu đãi cụ thể từ Database hoặc Gói Hội Viên (bắt buộc thanh toán đủ 100%).
     */
    private function resolveVoucherDiscount(?string $voucherCode, $authUser, float $subtotal, ?string $emailOverride = null, int $seatCount = 1, float $unitSeatFare = 0.0): array
    {
        $cleanCode = strtoupper(trim((string) $voucherCode));
        if ($cleanCode === '') {
            return ['code' => null, 'discount_amount' => 0.0, 'error' => null];
        }
        if (in_array($cleanCode, ['SINHVIEN', 'SVVN']))
            $cleanCode = 'SINHVIEN30';
        if ($cleanCode === 'SV10')
            $cleanCode = 'SINHVIEN10';
        if ($cleanCode === 'CHAOBANMOI')
            $cleanCode = 'CHAOBAOMOI';
        if (in_array($cleanCode, ['SINHVIEN100', 'SV0DONG', 'VE0DONG']))
            $cleanCode = 'SINHVIEN0DONG';

        if (in_array($cleanCode, ['ECO20', 'PRO30', 'ULTRA40'])) {
            if (!$authUser) {
                return ['code' => null, 'discount_amount' => 0.0, 'error' => "Vui lòng đăng nhập tài khoản đang sở hữu Gói Hội Viên để áp mã {$cleanCode}."];
            }
            $planUpper = strtoupper((string) ($authUser->membership_plan ?? ''));
            $planExpired = !empty($authUser->membership_expires_at) && Carbon::parse($authUser->membership_expires_at)->isPast();
            $matchesPlan = ($cleanCode === 'ULTRA40' && str_contains($planUpper, 'ULTRA'))
                || ($cleanCode === 'PRO30' && str_contains($planUpper, 'PRO'))
                || ($cleanCode === 'ECO20' && str_contains($planUpper, 'ECO'));
            if (!$matchesPlan || $planUpper === 'CANCELLED' || $planExpired) {
                return ['code' => null, 'discount_amount' => 0.0, 'error' => "Mã {$cleanCode} chỉ áp dụng khi tài khoản đang sở hữu gói hội viên tương ứng còn hạn sử dụng ạ."];
            }
            $pct = $cleanCode === 'ULTRA40' ? 40 : ($cleanCode === 'ECO20' ? 20 : 30);
            $discAmt = (float) min($subtotal, round($subtotal * ($pct / 100.0)));
            return ['code' => $cleanCode, 'discount_amount' => $discAmt, 'error' => null];
        }

        $voucher = \App\Models\Voucher::where('code', $cleanCode)->where('is_active', true)->first();
        if (!$voucher) {
            return ['code' => null, 'discount_amount' => 0.0, 'error' => "Mã ưu đãi {$cleanCode} không tồn tại hoặc đã hết hạn."];
        }

        $now = Carbon::now('Asia/Ho_Chi_Minh');
        if (!empty($voucher->valid_from) && Carbon::parse($voucher->valid_from)->gt($now)) {
            return ['code' => null, 'discount_amount' => 0.0, 'error' => "Mã ưu đãi {$cleanCode} chưa đến thời gian áp dụng."];
        }
        if ($cleanCode !== 'SINHVIEN0DONG' && $cleanCode !== 'SINHVIEN30' && !empty($voucher->valid_until) && Carbon::parse($voucher->valid_until)->lt($now)) {
            return ['code' => null, 'discount_amount' => 0.0, 'error' => "Mã ưu đãi {$cleanCode} đã hết hạn sử dụng."];
        }
        $usedCnt = (int) ($voucher->used_count ?? $voucher->usage_count ?? 0);
        if (!empty($voucher->usage_limit) && $usedCnt >= (int) $voucher->usage_limit) {
            return ['code' => null, 'discount_amount' => 0.0, 'error' => "Mã ưu đãi {$cleanCode} đã hết lượt sử dụng."];
        }
        if (!empty($voucher->min_order_value) && $subtotal > 0 && $subtotal < (float) $voucher->min_order_value) {
            $minFmt = number_format((float) $voucher->min_order_value, 0, ',', '.');
            return ['code' => null, 'discount_amount' => 0.0, 'error' => "Mã {$cleanCode} áp dụng cho đơn từ {$minFmt}đ trở lên ạ."];
        }

        $emailLower = strtolower(trim((string) ($emailOverride ?: ($authUser?->email ?? ''))));
        $isStudent = ($authUser && !empty($authUser->is_student))
            || str_contains($emailLower, '.edu.vn')
            || str_contains($emailLower, 'sinhvien');

        $paidBookingsCount = 0;
        $hasUsedZeroTrip = (bool) ($authUser?->student_first_trip_used ?? false);
        if ($authUser) {
            $paidBookingsCount = \App\Models\Booking::where(function ($q) use ($authUser) {
                $q->where('user_id', $authUser->id);
                if (!empty($authUser->phone)) {
                    $q->orWhere('customer_phone', $authUser->phone);
                }
            })->where(function ($q) {
                $q->whereIn('payment_status', ['PAID', 'DEPOSIT_PAID', 'PARTIALLY_PAID', 'REFUNDED'])
                  ->orWhereNotNull('payment_confirmed_at');
            })->count();

            if (!$hasUsedZeroTrip) {
                $hasUsedZeroTrip = \App\Models\Booking::where('user_id', $authUser->id)
                    ->whereIn('voucher_code', ['SINHVIEN100', 'SINHVIEN0DONG', 'SV0DONG', 'TET0DONG', 'VE0DONG'])
                    ->whereNotIn('payment_status', ['CANCELLED', 'REFUNDED'])
                    ->exists();
            }
        }

        if ($cleanCode === 'SINHVIEN0DONG') {
            if (!$isStudent || $hasUsedZeroTrip) {
                return ['code' => null, 'discount_amount' => 0.0, 'error' => "Mã SINHVIEN0DONG áp dụng 1 lần duy nhất cho tài khoản Sinh viên (chưa từng dùng mã này trước đó) ạ."];
            }
            if ($seatCount > 1) {
                return ['code' => null, 'discount_amount' => 0.0, 'error' => "Mã SINHVIEN0DONG (giảm 100%) chỉ áp dụng khi đặt 1 ghế ạ. Với đơn {$seatCount} ghế này, anh/chị có thể chọn mã ưu đãi khác (như SINHVIEN30 giảm 30%) cho cả đơn, hoặc đặt riêng 1 ghế nếu muốn sử dụng vé 0đ nhé!"];
            }
        }
        if ($cleanCode === 'SINHVIEN30') {
            if (!$isStudent) {
                return ['code' => null, 'discount_amount' => 0.0, 'error' => "Mã {$cleanCode} chỉ áp dụng cho tài khoản Sinh viên (email .edu.vn)."];
            }
            if ($authUser) {
                $svExpAt = $authUser->student_discount_expires_at
                    ? Carbon::parse($authUser->student_discount_expires_at, 'Asia/Ho_Chi_Minh')
                    : ($authUser->created_at ? Carbon::parse($authUser->created_at, 'Asia/Ho_Chi_Minh')->addYear() : $now->copy()->addYear());
                if ($svExpAt->lt($now)) {
                    return ['code' => null, 'discount_amount' => 0.0, 'error' => "Ưu đãi 1 năm SINHVIEN30 của tài khoản đã hết hạn sử dụng ạ."];
                }
            }
        }
        if (str_starts_with($cleanCode, 'SINHVIEN') && !$isStudent) {
            return ['code' => null, 'discount_amount' => 0.0, 'error' => "Mã {$cleanCode} chỉ áp dụng cho tài khoản Sinh viên (email .edu.vn)."];
        }
        if ($cleanCode === 'CHAOBAOMOI' && $authUser && $paidBookingsCount > 0) {
            return ['code' => null, 'discount_amount' => 0.0, 'error' => "Mã CHAOBAOMOI chỉ áp dụng cho khách hàng mới chưa từng có đơn thanh toán trước đó ạ."];
        }
        $maxUsesVoucher = (int) ($voucher->max_uses_per_user ?: ($cleanCode === 'SINHVIEN0DONG' ? 1 : 0));
        if ($authUser && $maxUsesVoucher > 0) {
            $usedVoucherByUser = \App\Models\Booking::where('user_id', $authUser->id)
                ->where('voucher_code', $cleanCode)
                ->where(function ($q) {
                    $q->whereIn('payment_status', ['PAID', 'DEPOSIT_PAID', 'PARTIALLY_PAID', 'REFUNDED'])
                      ->orWhereNotNull('payment_confirmed_at');
                })
                ->count();
            if ($usedVoucherByUser >= $maxUsesVoucher) {
                return ['code' => null, 'discount_amount' => 0.0, 'error' => "Tài khoản của anh/chị đã sử dụng hết lượt cho phép của mã {$cleanCode} ({$maxUsesVoucher} lần/tài khoản) ạ."];
            }
        }

        if ($cleanCode === 'SINHVIEN0DONG') {
            $oneSeatBase = $unitSeatFare > 0 ? $unitSeatFare : ($seatCount > 0 ? round($subtotal / $seatCount) : $subtotal);
            $cap = (float) ($voucher->max_discount ?: 500000);
            $discountAmount = min($cap, $oneSeatBase, $subtotal);
        } elseif (strtoupper((string) $voucher->discount_type) === 'FIXED') {
            $discountAmount = min((float) $voucher->discount_value, $subtotal);
        } else {
            $raw = round($subtotal * (((float) $voucher->discount_value) / 100.0));
            $cap = (float) ($voucher->max_discount ?: 500000);
            $discountAmount = min($cap, $raw, $subtotal);
        }

        return [
            'code' => $cleanCode,
            'discount_amount' => (float) $discountAmount,
            'error' => null,
        ];
    }

    /**
     * Tính toán chi tiết giá vé (Tổng, Cọc 30%, Còn lại 70%, mã ưu đãi) để AI & thẻ QR luôn minh bạch.
     */
    private function computeFareBreakdown(Trip $trip, array $seats, $authUser = null, ?string $voucherCode = null, ?string $emailOverride = null): array
    {
        $trip->loadMissing(['route.stops', 'bus']);
        $baseF1 = (float) ($trip->floor1_price ?? $trip->base_price ?? $trip->price ?? 180000);
        $baseF2 = (float) ($trip->floor2_price ?? $baseF1);

        $subtotal = 0.0;
        $seatFares = [];
        foreach ($seats as $sNum) {
            $sUpper = strtoupper(trim((string) $sNum));
            $fare = str_starts_with($sUpper, 'B') ? $baseF2 : $baseF1;
            $seatFares[$sUpper] = $fare;
            $subtotal += $fare;
        }

        $firstSeatUnit = !empty($seatFares) ? (float) array_values($seatFares)[0] : 0.0;
        $voucherRes = $this->resolveVoucherDiscount($voucherCode, $authUser, $subtotal, $emailOverride, max(1, count($seats)), $firstSeatUnit);
        $appliedVoucher = $voucherRes['code'];
        $discountAmount = (float) $voucherRes['discount_amount'];

        $totalAmount = max(0, $subtotal - $discountAmount);
        $depositAmount = (float) round($totalAmount * 0.3);
        $remainingAmount = max(0, $totalAmount - $depositAmount);

        return [
            'seat_fares' => $seatFares,
            'subtotal' => $subtotal,
            'applied_voucher' => $appliedVoucher,
            'voucher_error' => $voucherRes['error'],
            'discount_amount' => $discountAmount,
            'total_amount' => $totalAmount,
            'deposit_amount' => $depositAmount,
            'remaining_amount' => $remainingAmount,
        ];
    }

    /**
     * Format câu trả lời thống nhất khi xuất 1 mã VietQR giữ chỗ tạm 5 phút (Full 100% hoặc Cọc 30%),
     * hoặc xác nhận chốt vé thành công tức thì với vé 0đ (áp mã 100%).
     */
    private function buildQrSuccessResponse(array $res, string $hotline = '0906 123 931', string $source = 'gemini-function-calling'): array
    {
        $seatStr = implode(', ', $res['seats']);
        $discountNote = $res['applied_voucher'] ? " (đã áp ưu đãi **{$res['applied_voucher']}** giảm " . number_format($res['discount_amount'], 0, ',', '.') . "đ)" : '';
        $totalFmt = number_format($res['total_amount'], 0, ',', '.') . 'đ';
        $depFmt = number_format($res['deposit_amount'], 0, ',', '.') . 'đ';
        $remFmt = number_format($res['remaining_amount'], 0, ',', '.') . 'đ';
        $mode = $res['payment_mode'] ?? 'deposit';
        $bookingCode = $res['booking']->booking_code;
        $cleanCode = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $bookingCode));

        $isZeroPaid = !empty($res['is_paid']) || ((float) ($res['total_amount'] ?? 0) <= 0);
        if ($isZeroPaid) {
            $custEmail = trim((string) ($res['qr_data']['customer_email'] ?? ''));
            $emailNote = ($custEmail !== '' && !str_ends_with(strtolower($custEmail), '@nhaxekientruc.vn'))
                ? " Hệ thống đã gửi **Thẻ lên xe & mã QR Check-in** về Gmail **`{$custEmail}`**."
                : '';
            $reply = "🎉 **Chúc mừng anh/chị đã xác nhận thanh toán thành công (0đ)!**\n"
                . "• Mã vé chính thức: **{$bookingCode}** • Ghế: **{$seatStr}**\n"
                . "• Chuyến: **{$res['route_name']}** ({$res['departure_time']}){$discountNote}\n"
                . "• Tổng thanh toán: **0đ** *(đã xác nhận thanh toán 100%; lên xe chỉ cần đưa mã QR Check-in trong Gmail hoặc mã vé **`{$bookingCode}`** cho bác tài kiểm tra ạ)*.{$emailNote}\n"
                . "*(Nếu cần hủy vé đã đặt này, anh/chị bấm **💸 Hủy vé này** bên dưới hoặc vào mục **Vé của tôi** nhé!)*";

            return [
                'reply' => $reply,
                'qr_data' => $res['qr_data'],
                'is_paid' => true,
                'is_full_paid' => true,
                'is_zero_vnd' => true,
                'booking_state' => [
                    'step' => 'BOOKING_PAID',
                    'booking_code' => $bookingCode,
                    'qr_data' => $res['qr_data'],
                ],
                'action' => [
                    'type' => 'view_payment_detail',
                    'title' => '🎫 Xem Thẻ Lên Xe & QR Check-in',
                    'url' => "/booking/{$bookingCode}/payment",
                ],
                'suggestions' => ['Xem vé của tôi', "Hủy vé {$bookingCode}", "Hotline {$hotline}"],
                'trips' => [],
                'source' => $source,
            ];
        }

        if ($mode === 'full') {
            $reply = "Dạ em đã **giữ chỗ tạm 5 phút** cho ghế **{$seatStr}** chuyến **{$res['route_name']}** ({$res['departure_time']}){$discountNote}.\n"
                . "• Mã giữ chỗ: **{$bookingCode}** • Nội dung CK: **`VE{$cleanCode}`**\n"
                . "• Tổng tiền thanh toán **Full 100%**: **{$totalFmt}** *(lên xe không phải đóng thêm)*.\n"
                . "Anh/chị quét mã VietQR bên dưới trong 5 phút để **chốt vé chính thức** nhé (sau khi chuyển khoản, hệ thống tự động xác nhận và xuất vé ngay ạ).";
        } else {
            $reply = "Dạ em đã **giữ chỗ tạm 5 phút** cho ghế **{$seatStr}** chuyến **{$res['route_name']}** ({$res['departure_time']}){$discountNote}.\n"
                . "• Mã giữ chỗ: **{$bookingCode}** • Nội dung CK: **`VE{$cleanCode}`**\n"
                . "• Tổng tiền vé: **{$totalFmt}** | **Cọc 30%: {$depFmt}** | **Còn lại 70% trả khi lên xe: {$remFmt}**.\n"
                . "Anh/chị quét mã VietQR bên dưới trong 5 phút để chốt vé chính thức nhé (sau khi chuyển khoản, hệ thống tự động xác nhận ngay ạ)!";
        }

        return [
            'reply' => $reply,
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
            'suggestions' => ['Xem vé của tôi', 'Chính sách hủy vé', "Hotline {$hotline}"],
            'trips' => [],
            'source' => $source,
        ];
    }

    /**
     * Hỏi khách chọn 1 trong 2 phương án (Thanh toán Full 100% hoặc Cọc 30%) + tóm tắt gọn mã ưu đãi trước khi xuất mã VietQR.
     */
    private function buildPaymentChoiceResponse(Trip $trip, array $seats, $authUser = null, ?string $voucherCode = null, array $extraOptions = []): array
    {
        $seatCount = max(1, count($seats));
        $fare = $this->computeFareBreakdown($trip, $seats, $authUser, $voucherCode);
        $firstSeatUnit = !empty($fare['seat_fares']) ? (float) array_values($fare['seat_fares'])[0] : ($seatCount > 0 ? round($fare['subtotal'] / $seatCount) : 0.0);
        $loyaltyInfo = $this->getUserLoyaltyAndEligibleVouchers($authUser, (float) $fare['subtotal'], null, $seatCount, $firstSeatUnit);
        $routeName = $trip->route?->name ?? 'Đà Nẵng ⇄ Miền Trung';
        $depObj = Carbon::parse($trip->departure_time);
        $timeStr = $depObj->format('H:i d/m/Y');
        $seatStr = implode(', ', $seats);

        $subtotalFmt = number_format($fare['subtotal'], 0, ',', '.') . 'đ';
        $totalFmt = number_format($fare['total_amount'], 0, ',', '.') . 'đ';
        $depFmt = number_format($fare['deposit_amount'], 0, ',', '.') . 'đ';
        $remFmt = number_format($fare['remaining_amount'], 0, ',', '.') . 'đ';
        $voucherApplied = !empty($fare['applied_voucher']);

        $seatFaresMap = !empty($fare['seat_fares']) ? $fare['seat_fares'] : array_fill_keys($seats, $fare['subtotal'] / $seatCount);
        $uniqueFares = array_values(array_unique(array_values($seatFaresMap)));
        $unitPriceInt = (int) ($uniqueFares[0] ?? round($fare['subtotal'] / $seatCount));
        $unitPriceFmt = number_format($unitPriceInt, 0, ',', '.') . 'đ';
        if (count($uniqueFares) === 1) {
            $fareSummaryText = $seatCount > 1
                ? "**{$unitPriceFmt}/vé** × **{$seatCount} vé** = Tổng gốc **{$subtotalFmt}**"
                : "**{$unitPriceFmt}/vé** *(1 vé = **{$subtotalFmt}**)*";
        } else {
            $perParts = array_map(fn($s, $p) => "{$s}: " . number_format($p, 0, ',', '.') . 'đ', array_keys($seatFaresMap), array_values($seatFaresMap));
            $fareSummaryText = implode(', ', $perParts) . " = Tổng gốc **{$subtotalFmt}**";
        }

        $stopsConfirmLine = (!empty($extraOptions['pickup_stop_name']) || !empty($extraOptions['dropoff_stop_name']))
            ? "• 📍 **Đón / Trả:** **" . ($extraOptions['pickup_stop_name'] ?: 'Bến xe xuất phát') . "** ➔ **" . ($extraOptions['dropoff_stop_name'] ?: 'Bến xe đến') . "**\n"
            : '';

        $tierName = !empty($loyaltyInfo['tier']) ? $loyaltyInfo['tier'] : null;
        $voucherList = $loyaltyInfo['vouchers'] ?? [];
        $blockedNotes = $loyaltyInfo['blocked_notes'] ?? [];
        $hasZeroStudentVoucher = collect($voucherList)->contains(fn($v) => ($v['code'] ?? '') === 'SINHVIEN0DONG');

        if (!empty($extraOptions['best_voucher_confirm']) && $voucherApplied) {
            $discFmt = number_format($fare['discount_amount'], 0, ',', '.') . 'đ';
            $bestObj = collect($voucherList)->firstWhere('code', $fare['applied_voucher']);
            $bestRule = !empty($bestObj['discount_rule_label']) ? $bestObj['discount_rule_label'] : 'mức giảm tốt nhất';
            $otherVouchers = array_values(array_filter($voucherList, fn($v) => ($v['code'] ?? '') !== $fare['applied_voucher']));
            $compareNote = '';
            if (!empty($otherVouchers)) {
                $second = $otherVouchers[0];
                $diffAmt = max(0, (int) $fare['discount_amount'] - (int) ($second['discount_amount'] ?? 0));
                $diffFmt = number_format($diffAmt, 0, ',', '.') . 'đ';
                $compareNote = " *(nhiều hơn mã `{$second['code']}` [{$second['discount_rule_label']} = -{$second['discount_formatted']}]" . ($diffAmt > 0 ? ", tiết kiệm thêm **{$diffFmt}**" : '') . ")*";
            }

            $reply = "Dạ, mã giảm nhiều nhất cho đơn vé này là **`{$fare['applied_voucher']}`** ({$bestRule}, giảm **-{$discFmt}**){$compareNote}.\n\n"
                . "📋 **Xác nhận lại thông tin vé trước khi thanh toán:**\n"
                . "• 🚌 **Chuyến:** **{$routeName}** ({$timeStr})\n"
                . $stopsConfirmLine
                . "• 💺 **Ghế đã chọn ({$seatCount} vé):** **{$seatStr}**\n"
                . "• 💵 **Giá vé:** {$fareSummaryText}\n"
                . "• 🎁 **Mã ưu đãi áp dụng:** **`{$fare['applied_voucher']}`** ➔ Giảm **-{$discFmt}** *(dùng mã bắt buộc thanh toán đủ 100%, không hỗ trợ cọc 30%)*\n"
                . "• 💳 **Tổng tiền thanh toán Full 100%:** **{$totalFmt}** *(lên xe không phải trả thêm)*\n\n"
                . "Anh/chị xác nhận thanh toán **{$totalFmt}** (bấm **Thanh toán đủ 100%** bên dưới hoặc nhắn **\"xác nhận thanh toán\"**; nếu không muốn dùng mã thì nhắn **\"bỏ mã ưu đãi\"**) nhé!";
            $suggestions = ['Xác nhận thanh toán ngay', 'Bỏ mã ưu đãi', 'Chọn mã khác'];
        } elseif (!empty($extraOptions['ask_which_voucher']) && count($voucherList) >= 2) {
            $vBullets = implode("\n", array_map(
                fn($v) => "• Mã **`{$v['code']}`**: {$v['discount_rule_label']} • {$v['uses_text']} • {$v['validity_text']}",
                $voucherList
            ));
            $svHeading = !empty($loyaltyInfo['is_student']) && (int) ($loyaltyInfo['paid_bookings_count'] ?? 0) === 0
                ? "Vì bạn là **Sinh viên (`.edu.vn`) lần đầu đăng ký**, tài khoản hiện có **" . count($voucherList) . " mã ưu đãi** khả dụng"
                : "tài khoản mình hiện có **" . count($voucherList) . " mã ưu đãi** khả dụng";
            $blockedTail = !empty($blockedNotes) ? ("\n\n" . implode("\n", $blockedNotes)) : '';
            $reply = "Dạ với **{$seatCount} ghế ({$seatStr})** chuyến **{$routeName}** ({$timeStr}) — Giá vé: {$fareSummaryText}, {$svHeading} *(không bắt buộc dùng; nếu dùng mã thì KHÔNG được cọc 30%, bắt buộc thanh toán Full 100%)*:\n\n"
                . "{$vBullets}{$blockedTail}\n\n"
                . "Anh/chị bấm chọn mã ở bảng bên dưới để hệ thống tự tính tiền sau giảm *(hoặc nhắn **\"chọn giúp tôi mã giảm nhiều nhất\"**)*, hay **không dùng mã** để chọn thanh toán 100% / cọc 30% nhé!";
            $suggestions = array_merge(
                ['Chọn mã giảm nhiều nhất'],
                array_map(fn($v) => "Dùng mã {$v['code']}", array_slice($voucherList, 0, 2)),
                ['Không dùng mã (Thanh toán 100%)', 'Đặt cọc trước 30%']
            );
        } elseif (!empty($extraOptions['ask_single_voucher']) && count($voucherList) === 1) {
            $onlyV = $voucherList[0];
            $blockedTail = !empty($blockedNotes) ? ("\n\n" . implode("\n", $blockedNotes)) : '';
            $reply = "Dạ với **{$seatCount} ghế ({$seatStr})** chuyến **{$routeName}** ({$timeStr}) — Giá vé: {$fareSummaryText}, tài khoản mình hiện có **1 mã ưu đãi** khả dụng:\n\n"
                . "• Mã **`{$onlyV['code']}`**: {$onlyV['discount_rule_label']} • {$onlyV['uses_text']} • {$onlyV['validity_text']}{$blockedTail}\n\n"
                . "Anh/chị **có muốn dùng mã `{$onlyV['code']}` này không** *(bấm chọn ở bảng dưới để tính tiền tự động; dùng mã bắt buộc thanh toán Full 100%)*, hay **không dùng mã** để thanh toán 100% / cọc 30% ạ?";
            $suggestions = ["Dùng mã {$onlyV['code']}", 'Không dùng mã (Thanh toán 100%)', 'Đặt cọc trước 30%'];
        } elseif ($voucherApplied) {
            $discFmt = number_format($fare['discount_amount'], 0, ',', '.') . 'đ';
            $appliedObj = collect($voucherList)->firstWhere('code', $fare['applied_voucher']);
            $ruleTag = !empty($appliedObj['discount_rule_label']) ? " ({$appliedObj['discount_rule_label']})" : '';
            if ((float) $fare['total_amount'] <= 0) {
                $reply = "Dạ em đã chọn ghế **{$seatStr}** chuyến **{$routeName}** ({$timeStr}) — Giá vé: {$fareSummaryText}.\n"
                    . $stopsConfirmLine
                    . "• 🎁 **Đã áp mã `{$fare['applied_voucher']}`**{$ruleTag} ➔ Giảm **-{$discFmt}** ➔ Tổng thanh toán còn **0đ** *(giảm 100%, không cần chuyển khoản VietQR)*.\n\n"
                    . "Anh/chị bấm **✅ Xác nhận thanh toán (0đ)** bên dưới *(hoặc nhắn **\"xác nhận thanh toán\"**; nếu đổi ý không dùng thì nhắn **\"bỏ mã ưu đãi\"**)* để hệ thống xác nhận thanh toán và gửi mã vé QR về Gmail ngay ạ!";
                $suggestions = ['Xác nhận thanh toán (0đ)', 'Bỏ mã ưu đãi'];
            } else {
                $reply = "Dạ em đã chọn ghế **{$seatStr}** chuyến **{$routeName}** ({$timeStr}) — Giá vé: {$fareSummaryText}.\n"
                    . $stopsConfirmLine
                    . "• 🎁 **Đã áp mã `{$fare['applied_voucher']}`**{$ruleTag} ➔ Giảm **-{$discFmt}** ➔ Thanh toán Full 100% còn **{$totalFmt}** *(bắt buộc trả đủ 100%, không hỗ trợ cọc 30%)*.\n\n"
                    . "Anh/chị xác nhận thanh toán **{$totalFmt}** (bấm **Thanh toán đủ 100%** bên dưới hoặc nhắn **\"xác nhận thanh toán\"**; nếu đổi ý không dùng thì nhắn **\"bỏ mã ưu đãi\"**) để em giữ chỗ 5 phút và xuất mã VietQR nhé!";
                $suggestions = ['Xác nhận thanh toán ngay', 'Bỏ mã ưu đãi'];
            }
        } else {
            $voucherBlock = '';
            if (!empty($voucherList)) {
                $vLines = implode("\n", array_map(
                    fn($v) => "• Mã **`{$v['code']}`**: {$v['discount_rule_label']} • {$v['uses_text']} • {$v['validity_text']}",
                    $voucherList
                ));
                $tierTag = $tierName ? " (**Hạng {$tierName}**)" : '';
                $svIntro = !empty($loyaltyInfo['is_student']) && (int) ($loyaltyInfo['paid_bookings_count'] ?? 0) === 0
                    ? "\n🎁 Vì bạn là **Sinh viên (`.edu.vn`) lần đầu đăng ký**, tài khoản hiện có **" . count($voucherList) . " mã ưu đãi** khả dụng:\n{$vLines}\n"
                    : "\n🎁 Em thấy tài khoản mình{$tierTag} hiện có **" . count($voucherList) . " mã ưu đãi** khả dụng:\n{$vLines}\n";
                $voucherBlock = $svIntro
                    . "*(Không bắt buộc dùng mã — anh/chị bấm chọn mã ở bảng bên dưới để tự động tính tiền; lưu ý **dùng mã thì KHÔNG được cọc 30%**, bắt buộc **thanh toán Full 100%** ạ.)*\n";
            } elseif (!empty($extraOptions['no_voucher_notice'])) {
                $voucherBlock = "\nℹ️ *Hiện tại tài khoản mình chưa có mã ưu đãi nào đủ điều kiện áp dụng cho đơn {$subtotalFmt} này ạ.*\n";
            }

            if (!empty($blockedNotes)) {
                $voucherBlock .= "\n" . implode("\n", $blockedNotes) . "\n";
            }

            $voucherErrorLine = (!empty($voucherCode) && !empty($fare['voucher_error']))
                ? "\n⚠️ **Chưa thể áp mã `" . strtoupper(trim((string) $voucherCode)) . "`:** {$fare['voucher_error']}\n"
                : '';

            $paymentHeading = !empty($voucherList)
                ? "\n💳 **Nếu không dùng mã ưu đãi:**\n"
                : "\n💳 **Chọn hình thức thanh toán:**\n";
            $depositSubLabel = !empty($voucherList)
                ? "*(không áp dụng mã ưu đãi, lên xe check-in trả nốt **{$remFmt}**)*"
                : "*(lên xe check-in trả nốt **{$remFmt}**)*";
            if (count($voucherList) >= 2) {
                $choicePrompt = "Anh/chị **muốn dùng mã nào** trong các mã trên *(hoặc nhắn **\"chọn giúp tôi mã giảm nhiều nhất\"**)*, hay **không dùng mã** thì chọn thanh toán 100% / cọc 30% ở bảng bên dưới giúp em nhé!";
            } elseif (count($voucherList) === 1) {
                $onlyCode = $voucherList[0]['code'];
                $choicePrompt = "Anh/chị **có muốn sử dụng mã `{$onlyCode}` này không** *(hoặc không dùng mã)*? Anh/chị bấm chọn trực tiếp ở bảng bên dưới giúp em nhé!";
            } else {
                $choicePrompt = "Anh/chị bấm chọn **Thanh toán Full 100%** hoặc **Cọc trước 30%** ở bảng bên dưới giúp em nhé!";
            }

            $careReasonText = !empty($extraOptions['seat_advice'])
                ? $extraOptions['seat_advice']
                : (!empty($extraOptions['care_note_summary']) ? $extraOptions['care_note_summary'] : '');
            $isSayXeReason = str_contains(mb_strtolower($careReasonText, 'UTF-8'), 'say xe');
            $naturalLeadReason = '';
            if ($careReasonText !== '') {
                $cleanReason = rtrim(trim($careReasonText), '.');
                $naturalLeadReason = " — {$cleanReason}.";
            }
            $switchMapHint = $isSayXeReason
                ? "\n*(Hoặc nếu anh/chị muốn **tự chọn lại ghế khác theo ý mình**, nhắn **\"mở sơ đồ ghế\"** để em mở bảng sơ đồ 2 tầng — nhưng em vẫn khuyên **ưu tiên Tầng 1** để chống say xe êm nhất nhé!)*"
                : "\n*(Nếu anh/chị muốn **tự chọn ghế khác**, nhắn **\"mở sơ đồ ghế\"** để em mở bảng sơ đồ 2 tầng cho mình chọn nhé!)*";

            $reply = "Dạ em đã ghi nhận **{$seatCount} ghế ({$seatStr})** chuyến **{$routeName}** ({$timeStr}) với giá {$fareSummaryText}{$naturalLeadReason}\n"
                . $stopsConfirmLine
                . $voucherErrorLine
                . $voucherBlock
                . $paymentHeading
                . "• Thanh toán Full 100%: **{$totalFmt}** *(lên xe không trả thêm)*\n"
                . "• Cọc trước 30%: **{$depFmt}** {$depositSubLabel}\n\n"
                . (!empty($extraOptions['deposit_blocked_notice']) ? "⚠️ *Vì đang chọn mã ưu đãi nên hệ thống chỉ hỗ trợ thanh toán đủ 100% ạ.*\n\n" : '')
                . $choicePrompt
                . $switchMapHint;

            $suggestions = count($voucherList) >= 2
                ? array_merge(
                    ['Chọn mã giảm nhiều nhất'],
                    array_map(fn($v) => "Dùng mã {$v['code']}", array_slice($voucherList, 0, 2)),
                    ['Không dùng mã (Thanh toán 100%)', 'Đặt cọc trước 30%', 'Mở sơ đồ ghế']
                )
                : (count($voucherList) === 1
                    ? ["Dùng mã {$voucherList[0]['code']}", 'Không dùng mã (Thanh toán 100%)', 'Đặt cọc trước 30%', 'Mở sơ đồ ghế']
                    : ['Thanh toán Full 100%', 'Đặt cọc trước 30%', 'Mở sơ đồ ghế']);
        }

        $tripsPayload = [];
        if (!empty($extraOptions['include_seat_map'])) {
            $trip->loadMissing(['route', 'bus', 'bookings.bookingSeats']);
            $tripsPayload = $this->formatTripsForClient(collect([$trip]), $seats, "Đã chọn sẵn ghế {$seatStr}.", count($seats), true, false, false);
            if (!empty($tripsPayload[0])) {
                $tripsPayload[0]['show_seat_map'] = true;
            }
        }

        return [
            'reply' => $reply,
            'suggestions' => $suggestions,
            'payment_choice' => [
                'trip_id' => $trip->id,
                'route_name' => $routeName,
                'time_str' => $depObj->format('H:i'),
                'date_str' => $depObj->format('d/m/Y'),
                'seats' => $seats,
                'seat_fares' => $seatFaresMap,
                'unit_price' => $unitPriceInt,
                'unit_price_formatted' => $unitPriceFmt,
                'subtotal' => (int) $fare['subtotal'],
                'subtotal_formatted' => $subtotalFmt,
                'total_amount' => (int) $fare['total_amount'],
                'deposit_amount' => (int) $fare['deposit_amount'],
                'remaining_amount' => (int) $fare['remaining_amount'],
                'total_formatted' => $totalFmt,
                'deposit_formatted' => $depFmt,
                'remaining_formatted' => $remFmt,
                'loyalty_tier' => $tierName,
                'loyalty_points' => (int) ($loyaltyInfo['points'] ?? 0),
                'eligible_vouchers' => $voucherList,
                'blocked_notes' => $blockedNotes,
                'applied_voucher' => $fare['applied_voucher'],
                'discount_amount' => (int) $fare['discount_amount'],
                'voucher_requires_full' => true,
            ],
            'booking_state' => [
                'step' => 'AWAITING_PAYMENT_OPTION',
                'trip_id' => $trip->id,
                'seats' => $seats,
                'voucher_code' => $fare['applied_voucher'],
                'best_voucher_pending_confirm' => !empty($extraOptions['best_voucher_confirm']),
                'pickup_stop_name' => $extraOptions['pickup_stop_name'] ?? null,
                'dropoff_stop_name' => $extraOptions['dropoff_stop_name'] ?? null,
                'pickup_stop_id' => $extraOptions['pickup_stop_id'] ?? null,
                'dropoff_stop_id' => $extraOptions['dropoff_stop_id'] ?? null,
                'route_name' => $routeName,
                'time_str' => $timeStr,
            ],
            'trips' => $tripsPayload,
            'source' => 'ask-payment-option',
        ];
    }

    /**
     * Xử lý thông minh khi khách muốn Xem sơ đồ xe trong chat, Đổi ghế (vd: "đổi ghế A18 sang ghế A03 đi"),
     * hoặc Xác nhận giữ cặp ghế dù xung đột nhẹ với sở thích ngồi xa nhau/say xe trước đó.
     */
    private function handleSeatChangeOrMapInquiry(Request $request, string $message, string $lower, $user, array $history, array $memory, array $bookingState, array $context): ?array
    {
        $unacc = self::stripVN($message);
        $step = $bookingState['step'] ?? '';

        // Helper tìm đúng 1 chuyến xe duy nhất khách đang trao đổi (ưu tiên trip_id / giờ chạy gần nhất)
        $resolveSingleTargetTrip = function () use ($bookingState, $context, $memory, $message): ?Trip {
            $baseQuery = Trip::with(['route.stops', 'bus', 'bookings.bookingSeats'])
                ->whereIn('status', ['SCHEDULED', 'OPEN_FOR_SALE', 'READY', 'BOARDING'])
                ->where('departure_time', '>=', Carbon::now('Asia/Ho_Chi_Minh'));

            $dtMsg = self::parseVietnameseDateAndTime($message);
            $specificTime = !empty($dtMsg['specific_time']) ? $dtMsg['specific_time'] : ($memory['travel_specific_time'] ?? null);

            if (!empty($bookingState['trip_id'])) {
                $t = (clone $baseQuery)->find((int) $bookingState['trip_id']);
                if ($t) {
                    return $t;
                }
            }
            if (!empty($specificTime) && !empty($memory['current_destination']) && !empty($memory['origin_explicit'])) {
                $q = (clone $baseQuery)->whereHas('route', function ($rq) use ($memory) {
                    $rq->where('destination', 'like', "%{$memory['current_destination']}%");
                    if (!empty($memory['current_origin'])) {
                        $rq->where('origin', 'like', "%{$memory['current_origin']}%");
                    }
                });
                if (!empty($memory['has_date']) && !empty($memory['travel_date'])) {
                    $q->whereDate('departure_time', $memory['travel_date']);
                }
                $t = $q->whereTime('departure_time', 'like', substr($specificTime, 0, 5) . '%')
                    ->orderBy('departure_time', 'asc')
                    ->first();
                if ($t) {
                    return $t;
                }
            }
            if (!empty($context['active_trip_id'])) {
                $t = (clone $baseQuery)->find((int) $context['active_trip_id']);
                if ($t) {
                    return $t;
                }
            }
            return null;
        };

        preg_match_all('/\b([AB]\d{2})\b/i', strtoupper($message), $allSeatMatchesPre);
        $preExplicitSeats = array_values(array_unique(array_map('strtoupper', $allSeatMatchesPre[1] ?? [])));

        // 1. XỬ LÝ XÁC NHẬN ĐỔI GHẾ KHI ĐANG Ở BƯỚC AWAITING_SEAT_CHANGE_CONFIRM
        // Lưu ý: nếu khách bấm/nhắn mã ghế KHÁC hẳn pending_seats (VD đang hỏi B01 mà bấm sang B12) -> KHÔNG chốt B01 mà để nhánh 3 xử lý B12!
        if ($step === 'AWAITING_SEAT_CHANGE_CONFIRM' && !empty($bookingState['trip_id']) && !empty($bookingState['pending_seats'])) {
            $pendingList = array_values((array) $bookingState['pending_seats']);
            $choseDifferentSeat = !empty($preExplicitSeats) && $preExplicitSeats !== $pendingList;

            if (!$choseDifferentSeat) {
                $isDecline = (bool) preg_match('/\b(giu nguyen|giu lai|khong doi|ko doi|thoi giu|giu ghe cu)\b/i', $unacc);
                $isConfirm = !$isDecline && (bool) preg_match('/\b(co|vang|ok|dong y|duoc|cu doi|van doi|doi luon|doi sang|chot|lay|doi di)\b/i', $unacc);

                if ($isConfirm || $isDecline) {
                    $trip = Trip::with(['route.stops', 'bus', 'bookings.bookingSeats'])->find((int) $bookingState['trip_id']);
                    if ($trip) {
                        $chosenSeats = $isConfirm ? $pendingList : (array) ($bookingState['seats'] ?? ['A01', 'A18']);
                        if ($isConfirm && ($authIssueConfirm = $this->checkBookingAuthRequirements($user)) !== null) {
                            $previewConfirmCard = $this->formatTripsForClient(collect([$trip]), $chosenSeats, '', max(1, (int) ($memory['passenger_count'] ?? count($chosenSeats))), true);
                            if (!empty($previewConfirmCard[0])) {
                                $previewConfirmCard[0]['show_seat_map'] = true;
                                $previewConfirmCard[0]['recommended_seats'] = $chosenSeats;
                            }
                            return $this->buildAuthGateResponse($authIssueConfirm['mode'], [
                                'trip_id' => $trip->id,
                                'seats' => $chosenSeats,
                                'route_name' => $trip->route?->name ?? 'Đà Nẵng ⇄ Miền Trung',
                                'time_str' => Carbon::parse($trip->departure_time)->format('H:i d/m'),
                                'pickup_stop_name' => $memory['pickup_stop_name'] ?? ($bookingState['pickup_stop_name'] ?? null),
                                'dropoff_stop_name' => $memory['dropoff_stop_name'] ?? ($bookingState['dropoff_stop_name'] ?? null),
                                'resume_message' => "Chốt ghế " . implode(', ', $chosenSeats),
                            ], 'seat-gate-auth-required', $previewConfirmCard);
                        }
                        $choiceResp = $this->buildPaymentChoiceResponse($trip, $chosenSeats, $user, null, [
                            'include_seat_map' => false,
                            'pickup_stop_name' => $memory['pickup_stop_name'] ?? ($bookingState['pickup_stop_name'] ?? null),
                            'dropoff_stop_name' => $memory['dropoff_stop_name'] ?? ($bookingState['dropoff_stop_name'] ?? null),
                        ]);
                        $choiceResp['source'] = $isConfirm ? 'seat-change-confirmed' : 'seat-change-kept';
                        return $choiceResp;
                    }
                }
            }
        }

        $activeHoldCode = strtoupper(trim((string) (
            $request->input('active_booking_code')
            ?: ($bookingState['booking_code'] ?? $bookingState['qr_data']['booking_code'] ?? '')
        )));
        $cancelledHoldCode = null;
        $cancelledOldSeats = [];
        $heldTrip = null;

        $wantsMapOnly = (bool) preg_match('/\b(xem so do|so do xe|so do ghe|so do giuong|mo\s*(?:bang\s*)?so do(?:\s*2\s*tang)?(?:\s*chon\s*ghe)?|hien so do|cho xem so do|tu chon ghe khac|chon ghe khac)\b/i', $unacc);
        $hasSeatChangeVerb = (bool) preg_match('/\b(doi ghe|doi lai(?:\s+ghe)?|doi sang|doi qua|doi thanh|chuyen sang|chuyen qua|chuyen ghe|chuyen lai(?:\s+ghe)?|thay ghe|chon ghe|chon them(?:\s+ghe)?|them ghe|lay them(?:\s+ghe)?|chot them(?:\s+ghe)?|chot luon(?:\s+\d+)?\s+ghe|chi dat\s+\d+\s+ve|chon lai(?:\s+ghe)?|muon ngoi ghe|lay ghe|chot ghe|giu ghe|dat ghe|doi cho|chon lai cho|ghe khac|muon doi)\b/i', $unacc);
        $wantsFloorSwitch = (bool) preg_match('/\b(tang 1|tang 2|tang duoi|tang tren|co rem|len tang|xuong tang)\b/i', $unacc)
            && (bool) preg_match('/\b(doi|chuyen|sang|len|xuong|muon|thich|qua)\b/i', $unacc);
        preg_match_all('/\b([AB]\d{2})\b/i', strtoupper($message), $allSeatMatches);
        $explicitSeats = array_values(array_unique(array_map('strtoupper', $allSeatMatches[1] ?? [])));

        $isSeatOrMapIntent = $wantsMapOnly
            || (($hasSeatChangeVerb || $wantsFloorSwitch || (!empty($activeHoldCode) && !empty($explicitSeats))) && self::detectPaymentModeFromText($message) === null);

        if ($isSeatOrMapIntent && !empty($activeHoldCode)) {
            $rel = $this->releasePendingHoldByCode($activeHoldCode, 'Khách yêu cầu đổi ghế khi đang chờ thanh toán');
            if ($rel['exists'] && !$rel['released']) {
                $paidBk = $rel['booking'] ?? Booking::where('booking_code', $activeHoldCode)->first();
                $vCodePaid = strtoupper(trim((string) ($paidBk?->voucher_code ?? '')));
                $isSv0Paid = in_array($vCodePaid, ['SINHVIEN0DONG', 'SINHVIEN100', 'SV0DONG', 'TET0DONG', 'VE0DONG'], true);
                $voucherLossAdvice = '';
                if ($vCodePaid !== '') {
                    $voucherLossAdvice = $isSv0Paid
                        ? "\n\n⚠️ **Lưu ý quan trọng về ưu đãi:** Vé **`{$activeHoldCode}`** đã sử dụng mã **`{$vCodePaid}`** (miễn phí 100%, chỉ áp dụng 1 lần/tài khoản). Nếu anh/chị tự hủy vé này để đặt lại ghế khác thì **sẽ mất luôn quyền lợi ưu đãi 100% này** ạ."
                        : "\n\n⚠️ **Lưu ý về mã ưu đãi (`{$vCodePaid}`):** Nếu anh/chị tự hủy vé này để đặt lại ghế khác thì **lượt mã ưu đãi đã dùng cho đơn này sẽ bị mất** (chỉ còn số lượt khả dụng còn lại nếu mã có giới hạn lần dùng) ạ.";
                }
                $hotlinePaid = config('bus_knowledge.brand.hotline', '0906 123 931');
                return [
                    'reply' => "Dạ vé **`{$activeHoldCode}`** hiện **đã thanh toán thành công** nên hệ thống tự động không hỗ trợ đổi ngang vị trí ghế trực tiếp ạ.{$voucherLossAdvice}\n\n"
                        . "💡 **Anh/chị có thể chọn 1 trong 2 cách sau cho thuận tiện nhất:**\n"
                        . "1. **Liên hệ Hotline/Zalo `{$hotlinePaid}` hoặc bấm `💬 Nhắn với Admin`**: Nhà xe hỗ trợ kiểm tra & điều chỉnh đổi vị trí ghế trực tiếp giúp mình (không ảnh hưởng ưu đãi đã áp).\n"
                        . "2. **Hoặc tự hủy vé này để đặt lại ghế mới** *(lưu ý sẽ chấp nhận mất/hao lượt mã ưu đãi ở đơn cũ nếu có áp mã)*.",
                    'suggestions' => ['💬 Nhắn với Admin', "Hotline {$hotlinePaid}", "Hủy vé {$activeHoldCode}"],
                    'trips' => [],
                    'source' => 'seat-change-paid-blocked',
                ];
            }
            if (!empty($rel['released'])) {
                $cancelledHoldCode = $rel['booking_code'];
                $cancelledOldSeats = $rel['old_seats'] ?? [];
                $heldTrip = $rel['trip'] ?? null;
            }
        }

        // 2. XỬ LÝ YÊU CẦU XEM SƠ ĐỒ XE HOẶC ĐỔI GHẾ CHƯA CHỈ ĐỊNH MÃ GHẾ CỤ THỂ
        if ($wantsMapOnly || ($isSeatOrMapIntent && empty($explicitSeats))) {
            $targetTrip = $heldTrip ?: $resolveSingleTargetTrip();
            if (!$targetTrip && !empty($memory['origin_explicit']) && !empty($memory['current_destination'])) {
                $matchedList = $this->findMatchingTrips($message, $history, $memory);
                if (!empty($matchedList[0]['id']) && (count($matchedList) === 1 || !empty($memory['has_time']))) {
                    $targetTrip = Trip::with(['route.stops', 'bus', 'bookings.bookingSeats'])->find((int) $matchedList[0]['id']);
                }
            }
            if ($targetTrip) {
                $pax = max(1, (int) ($memory['passenger_count'] ?? 1));
                $preferCheapest = !empty($memory['is_cheapest']) && empty($memory['has_motion_sickness']);
                $wantsApart = !empty($memory['wants_apart']);
                $occupied = \App\Services\SeatSegmentService::getAllBookedSeatsForTrip($targetTrip->id);
                $f1All = ['A01', 'A02', 'A03', 'A04', 'A05', 'A06', 'A07', 'A08', 'A09', 'A10', 'A11', 'A12', 'A13', 'A14', 'A15', 'A16', 'A17', 'A18'];
                $f2All = ['B01', 'B02', 'B03', 'B04', 'B05', 'B06', 'B07', 'B08', 'B09', 'B10', 'B11', 'B12'];
                $availF1 = array_values(array_diff($f1All, $occupied, $cancelledOldSeats));
                $availF2 = array_values(array_diff($f2All, $occupied, $cancelledOldSeats));

                $asksFloor2 = (bool) preg_match('/\b(tang 2|tang tren|co rem|len tang)\b/i', $unacc);
                $suggestedSeats = $asksFloor2
                    ? $this->pickOptimalSeats($availF1, $availF2, $pax, false, false, false, true)
                    : $this->pickOptimalSeats(
                        !empty($availF1) ? $availF1 : array_values(array_diff($f1All, $occupied)),
                        !empty($availF2) ? $availF2 : array_values(array_diff($f2All, $occupied)),
                        $pax,
                        !empty($memory['has_motion_sickness']),
                        !empty($memory['is_baby']),
                        !empty($memory['is_elderly']),
                        !empty($memory['is_rieng_tu'])
                    );
                $suggestedCsv = implode(', ', $suggestedSeats);
                $altPool = $asksFloor2 ? $availF2 : $availF1;
                $altSamples = array_slice(array_values(array_diff($altPool, $suggestedSeats)), 0, 3);
                $altMoreStr = !empty($altSamples) ? ' (hoặc **' . implode(', ', $altSamples) . '**)' : '';

                $cardAdviceOverride = $asksFloor2
                    ? "Tầng 2 ({$suggestedCsv}): Có rèm che riêng tư 100%, giá tiết kiệm hơn Tầng 1, nhưng nằm tầng trên nên sẽ rung lắc nhẹ hơn Tầng 1."
                    : '';
                $hasCurtainDilemmaHere = $asksFloor2
                    && !empty($memory['has_motion_sickness'])
                    && ((bool) preg_match('/\b(rem|rieng tu|can nhac)\b/i', $unacc) || !empty($memory['is_rieng_tu']))
                    && empty($memory['is_insisting_rieng_tu'])
                    && !preg_match('/\b(van chot|cu chot|van muon|xac nhan|cu tang 2|cu chon tang 2)\b/i', $unacc);
                $isPureBrowseMap = ($wantsMapOnly && !$hasSeatChangeVerb && !$wantsFloorSwitch) || $hasCurtainDilemmaHere;
                $cardSeatsToAttach = $isPureBrowseMap ? [] : $suggestedSeats;
                $singleCard = $this->formatTripsForClient(collect([$targetTrip]), $cardSeatsToAttach, $cardAdviceOverride, $pax, true, $preferCheapest, $wantsApart);
                if (!empty($singleCard[0])) {
                    $singleCard[0]['show_seat_map'] = true;
                    $singleCard[0]['no_preselect'] = $isPureBrowseMap;
                    $singleCard[0]['motion_sickness_alert'] = !empty($memory['has_motion_sickness']);
                    if ($isPureBrowseMap) {
                        $singleCard[0]['recommended_seats'] = [];
                    }
                }
                $routeName = $singleCard[0]['route_name'] ?? 'Đà Nẵng ⇄ Miền Trung';
                $timeStr = $singleCard[0]['time_str'] ?? '';
                $dateStr = $singleCard[0]['date_str'] ?? '';
                $f1PriceFmt = $singleCard[0]['price_formatted'] ?? '160.000đ';
                $f2PriceFmt = $singleCard[0]['floor2_price_formatted'] ?? '150.000đ';

                $cancelPrefix = $cancelledHoldCode
                    ? "Dạ em đã **hủy giữ chỗ cũ (mã {$cancelledHoldCode}) — ghế " . implode(', ', $cancelledOldSeats) . "** để anh/chị chọn lại ghế mà vẫn giữ nguyên thông tin chuyến đi nhé.\n\n"
                    : '';
                $prefSummary = $this->buildPreferenceRecallSummary($memory);
                $prefConsult = '';
                if ($hasCurtainDilemmaHere) {
                    $whoLabelD = (!empty($memory['companion_motion_sickness']) && empty($memory['self_motion_sickness']))
                        ? (($memory['companion_label'] ?? 'bạn của anh/chị') . ' bị say xe')
                        : 'có người bị say xe';
                    $prefConsult = "⚖️ **Tư vấn cân nhắc giúp {$whoLabelD} (em đã cập nhật {$pax} vé):**\n"
                        . "• **Cả Tầng 1 và Tầng 2 đều có rèm che riêng tư 100%** ạ.\n"
                        . "• **Tầng 1 (Dãy A — {$f1PriceFmt}):** Vẫn có rèm che riêng tư 100%, sàn thấp sát trọng tâm xe nên **giảm rung chấn 98% cực êm** cho người say xe.\n"
                        . "• **Tầng 2 (Dãy B — {$f2PriceFmt}):** Có **rèm che riêng tư 100%** & giá tiết kiệm hơn, nhưng nằm trên cao nên sẽ **rung lắc & dễ say xe hơn Tầng 1**.\n"
                        . "Anh/chị tự bấm chọn cặp ghế **Tầng 1** hoặc **Tầng 2** trên **sơ đồ 2 tầng bên dưới** nhé *(bấm lại vào ghế đã chọn để bỏ tích nếu đổi ý)*.\n\n";
                } elseif ($asksFloor2 && (!empty($memory['has_motion_sickness']) || !empty($memory['is_elderly']) || !empty($memory['is_baby']))) {
                    $wantsCurtainHere = !empty($memory['is_rieng_tu']) || str_contains(self::stripVN($message), 'rem');
                    $f2NoteClause = $wantsCurtainHere ? 'cả 2 tầng đều có rèm che riêng tư 100% nhưng Tầng 2 ở trên cao nên ' : 'tầng trên nên ';
                    $prefConsult = "📌 *Lưu ý từ yêu cầu trước:* {$prefSummary}. Nếu anh/chị vẫn muốn chọn **Tầng 2** ({$f2NoteClause}rung lắc hơn Tầng 1 một chút, giá **{$f2PriceFmt}**), em gợi ý vị trí êm nhất Tầng 2 hiện còn **{$suggestedCsv}**{$altMoreStr}.\n\n";
                } elseif ($prefSummary !== '' && !empty($suggestedCsv)) {
                    $prefConsult = "📌 *Lưu ý từ yêu cầu trước:* {$prefSummary}. Em gợi ý mình cân nhắc ghế **{$suggestedCsv}**{$altMoreStr} rất phù hợp (nếu muốn tự chọn ghế khác, anh/chị cứ bấm chọn trực tiếp trên sơ đồ bên dưới hoặc nhấn lại vào ghế để bỏ chọn nhé)!\n\n";
                } elseif (!empty($suggestedCsv)) {
                    $prefConsult = "Em gợi ý mình cân nhắc ghế **{$suggestedCsv}**{$altMoreStr} đang còn trống trên chuyến **{$routeName}** (**{$timeStr}** ngày **{$dateStr}**) ạ.\n\n";
                }

                $resp = [
                    'reply' => "{$cancelPrefix}{$prefConsult}Em đã mở sẵn **sơ đồ giường 2 tầng** bên dưới để anh/chị xem và chọn ghế ưng ý nhé! 🗺️🚌",
                    'trips' => $singleCard,
                    'booking_state' => [
                        'step' => 'VIEWING_SEAT_MAP',
                        'trip_id' => $targetTrip->id,
                        'passenger_count' => $pax,
                        'seats' => $cardSeatsToAttach,
                        'pickup_stop_name' => $memory['pickup_stop_name'] ?? ($bookingState['pickup_stop_name'] ?? null),
                        'dropoff_stop_name' => $memory['dropoff_stop_name'] ?? ($bookingState['dropoff_stop_name'] ?? null),
                    ],
                    'suggestions' => array_filter([
                        !empty($suggestedCsv) ? "Chốt ghế {$suggestedCsv}" : null,
                        !empty($altSamples[0]) ? "Chốt ghế {$altSamples[0]}" : null,
                        'Bạn tự chọn giúp em',
                    ]),
                    'source' => $cancelledHoldCode ? 'hold-cancelled-for-seat-change' : 'inline-seat-map',
                ];
                if ($cancelledHoldCode) {
                    $resp['cancelled_booking_code'] = $cancelledHoldCode;
                }
                return $resp;
            }
        }

        // 3. XỬ LÝ ĐỔI / CHỌN / CHỐT GHẾ CỤ THỂ TRỰC TIẾP (VD: "tôi muốn đổi ghế sang A03", "Chốt ghế A02 chuyến 11:00")
        if (($hasSeatChangeVerb || $cancelledHoldCode) && !empty($explicitSeats) && self::detectPaymentModeFromText($message) === null) {
            $targetTrip = $heldTrip ?: $resolveSingleTargetTrip();
            if ($targetTrip) {
                $isLockIntent = (bool) preg_match('/\b(chot|giu|lay|dat)\b/i', $unacc);
                $choseFloor2Explicit = collect($explicitSeats)->contains(fn($s) => str_starts_with(strtoupper((string) $s), 'B'));
                $isOverrideConfirmPhrase = (bool) preg_match('/\b(xac nhan|cu chot|van chot|van muon|cu doi|van doi|doi luon|khong sao|chap nhan)\b/i', $unacc);
                if ($isLockIntent && empty($cancelledHoldCode) && !empty($memory['has_motion_sickness']) && $choseFloor2Explicit && !$isOverrideConfirmPhrase && empty($bookingState['floor2_ms_confirm_asked'])) {
                    $targetTrip->loadMissing(['route', 'bus', 'bookings.bookingSeats']);
                    $seatStrWarn = implode(', ', $explicitSeats);
                    $whoLabelWarn = (!empty($memory['companion_motion_sickness']) && empty($memory['self_motion_sickness']))
                        ? (($memory['companion_label'] ?? 'bạn của anh/chị') . ' bị say xe')
                        : 'có người bị say xe';
                    $warnCard = $this->formatTripsForClient(collect([$targetTrip]), $explicitSeats, '', max(1, (int) ($memory['passenger_count'] ?? count($explicitSeats))), true);
                    if (!empty($warnCard[0])) {
                        $warnCard[0]['show_seat_map'] = true;
                        $warnCard[0]['recommended_seats'] = $explicitSeats;
                    }
                    return [
                        'reply' => "⚠️ **Xác nhận lại chọn ghế Tầng 2 ({$seatStrWarn}):**\n"
                            . "Trước đó anh/chị có báo **{$whoLabelWarn}**. Ghế **Tầng 2** có rèm che riêng tư 100% nhưng nằm trên cao nên sẽ **rung lắc và dễ say xe hơn Tầng 1** ạ.\n\n"
                            . "Nếu anh/chị vẫn muốn chốt **" . count($explicitSeats) . " ghế ({$seatStrWarn})** này, hãy bấm nút **Xác nhận chốt ghế {$seatStrWarn}** bên dưới (hoặc chọn lại ghế Tầng 1 ngay trên sơ đồ) để em giữ ghế cho mình nhé!",
                        'trips' => $warnCard,
                        'booking_state' => [
                            'step' => 'AWAITING_SEAT_CHANGE_CONFIRM',
                            'trip_id' => $targetTrip->id,
                            'pending_seats' => $explicitSeats,
                            'seats' => $explicitSeats,
                            'passenger_count' => max(1, (int) ($memory['passenger_count'] ?? count($explicitSeats))),
                            'floor2_ms_confirm_asked' => true,
                            'route_name' => $targetTrip->route?->name ?? 'Đà Nẵng ⇄ Miền Trung',
                            'time_str' => Carbon::parse($targetTrip->departure_time)->format('H:i d/m'),
                            'pickup_stop_name' => $memory['pickup_stop_name'] ?? ($bookingState['pickup_stop_name'] ?? null),
                            'dropoff_stop_name' => $memory['dropoff_stop_name'] ?? ($bookingState['dropoff_stop_name'] ?? null),
                        ],
                        'suggestions' => [
                            "Xác nhận chốt ghế {$seatStrWarn}",
                            'Đổi sang Tầng 1 cho êm',
                        ],
                        'source' => 'floor2-motion-sickness-confirm',
                    ];
                }
                $authIssue = $this->checkBookingAuthRequirements($user);
                if ($authIssue !== null && $isLockIntent) {
                    $targetTrip->loadMissing(['route', 'bus', 'bookings.bookingSeats']);
                    $previewCard = $this->formatTripsForClient(collect([$targetTrip]), $explicitSeats, '', max(1, (int) ($memory['passenger_count'] ?? count($explicitSeats))), true);
                    if (!empty($previewCard[0])) {
                        $previewCard[0]['show_seat_map'] = true;
                        $previewCard[0]['recommended_seats'] = $explicitSeats;
                    }
                    return $this->buildAuthGateResponse($authIssue['mode'], [
                        'trip_id' => $targetTrip->id,
                        'seats' => $explicitSeats,
                        'route_name' => $targetTrip->route?->name ?? 'Đà Nẵng ⇄ Miền Trung',
                        'time_str' => Carbon::parse($targetTrip->departure_time)->format('H:i d/m'),
                        'pickup_stop_name' => $memory['pickup_stop_name'] ?? null,
                        'dropoff_stop_name' => $memory['dropoff_stop_name'] ?? null,
                        'resume_message' => $message,
                    ], 'seat-gate-auth-required', $previewCard);
                }
                $pax = max(1, (int) ($memory['passenger_count'] ?? 1));
                $wantsApart = !empty($memory['wants_apart']);
                $preferCheapest = !empty($memory['is_cheapest']) && empty($memory['has_motion_sickness']);

                // Xác định cặp/nhóm ghế gốc trên chuyến này
                $occupied = \App\Services\SeatSegmentService::getAllBookedSeatsForTrip($targetTrip->id);
                $f1All = ['A01', 'A02', 'A03', 'A04', 'A05', 'A06', 'A07', 'A08', 'A09', 'A10', 'A11', 'A12', 'A13', 'A14', 'A15', 'A16', 'A17', 'A18'];
                $f2All = ['B01', 'B02', 'B03', 'B04', 'B05', 'B06', 'B07', 'B08', 'B09', 'B10', 'B11', 'B12'];
                $availF1 = array_values(array_diff($f1All, $occupied));
                $availF2 = array_values(array_diff($f2All, $occupied));

                $baseSeats = !empty($cancelledOldSeats)
                    ? $cancelledOldSeats
                    : (!empty($context['active_seats'])
                        ? array_values($context['active_seats'])
                        : ($wantsApart && $pax >= 2
                            ? $this->pickApartSeats($availF1, $availF2, $pax, $preferCheapest, !empty($memory['is_rieng_tu']))
                            : $this->pickOptimalSeats($availF1, $availF2, $pax)));

                // Tính danh sách ghế mới sau khi đổi / chọn thêm (giữ ghế cũ khi đi >= 2 người và khách đang chọn thêm ghế còn thiếu!)
                $newSeats = $baseSeats;
                if (preg_match('/\b([AB]\d{2})\s*(?:sang|qua|thanh|bang|->|toi)\s*(?:ghe\s*)?([AB]\d{2})\b/i', strtoupper($unacc), $swapMatch)) {
                    $fromSeat = strtoupper($swapMatch[1]);
                    $toSeat = strtoupper($swapMatch[2]);
                    if (in_array($fromSeat, $baseSeats)) {
                        $newSeats = array_values(array_map(fn($s) => $s === $fromSeat ? $toSeat : $s, $baseSeats));
                    } else {
                        $newSeats = count($baseSeats) >= 2 ? [$baseSeats[0], $toSeat] : [$toSeat];
                    }
                } elseif (count($explicitSeats) >= $pax || count($explicitSeats) >= 2) {
                    $newSeats = $explicitSeats;
                } elseif ($pax >= 2 && !empty($baseSeats) && count($baseSeats) < $pax && count($explicitSeats) > 0) {
                    $newSeats = $this->mergeAdditionalSeatsIfShort($baseSeats, $explicitSeats, $pax, $unacc);
                } elseif (count($baseSeats) >= 2 && count($explicitSeats) === 1) {
                    $targetSingle = $explicitSeats[0];
                    if (!in_array($targetSingle, $baseSeats)) {
                        $newSeats = [$baseSeats[0], $targetSingle];
                    }
                } else {
                    $newSeats = $explicitSeats;
                }
                $newSeats = array_values(array_unique($newSeats));

                // Chặn chốt thiếu ghế: nếu khách đi >= 2 người mà mới chọn < số người (và chưa xác nhận giảm xuống 1 vé) -> giữ ghế đã chọn + hỏi chọn thêm ghế cho người còn lại!
                $shortSeatGuard = $this->buildInsufficientSeatsGuardResponse($targetTrip, $newSeats, $pax, $memory, $message);
                if ($shortSeatGuard !== null) {
                    if ($cancelledHoldCode) {
                        $shortSeatGuard['cancelled_booking_code'] = $cancelledHoldCode;
                    }
                    return $shortSeatGuard;
                }

                $prefSummary = $this->buildPreferenceRecallSummary($memory);
                $cancelPrefix = $cancelledHoldCode
                    ? "Dạ em đã **hủy giữ chỗ tạm ghế " . implode(', ', $cancelledOldSeats) . " (mã {$cancelledHoldCode})** để mở lại ghế cũ rồi ạ.\n\n"
                    : '';

                // Kiểm tra ghế muốn đổi có trống thật không
                $blockedSeats = array_values(array_intersect($newSeats, $occupied));
                if (!empty($blockedSeats)) {
                    $altSeats = $this->pickOptimalSeats($availF1, $availF2, $pax, !empty($memory['has_motion_sickness']), !empty($memory['is_baby']), !empty($memory['is_elderly']), !empty($memory['is_rieng_tu']));
                    $singleCard = $this->formatTripsForClient(collect([$targetTrip]), $altSeats, '', max($pax, count($baseSeats)), true, $preferCheapest, $wantsApart);
                    if (!empty($singleCard[0])) {
                        $singleCard[0]['show_seat_map'] = true;
                    }
                    $blockedStr = implode(', ', $blockedSeats);
                    $altCsv = implode(', ', $altSeats);
                    $prefNote = $prefSummary !== '' ? " Vì ban đầu anh/chị có báo {$prefSummary}, em gợi ý mình đổi sang ghế **{$altCsv}** còn trống ạ." : '';
                    $resp = [
                        'reply' => "{$cancelPrefix}Dạ rất tiếc ghế **{$blockedStr}** trên chuyến này đã có khách đặt trước rồi ạ!{$prefNote} Em mở sẵn **sơ đồ giường trống** ngay bên dưới để anh/chị chọn lại nhé!",
                        'trips' => $singleCard,
                        'booking_state' => [
                            'step' => 'VIEWING_SEAT_MAP',
                            'trip_id' => $targetTrip->id,
                            'seats' => $altSeats,
                        ],
                        'suggestions' => array_filter([!empty($altCsv) ? "Chốt ghế {$altCsv}" : null, 'Xem sơ đồ xe']),
                        'source' => 'seat-change-unavailable',
                    ];
                    if ($cancelledHoldCode) {
                        $resp['cancelled_booking_code'] = $cancelledHoldCode;
                    }
                    return $resp;
                }

                // Kiểm tra xung đột với yêu cầu ban đầu (ngồi xa nhau HOẶC say xe/người già/trẻ nhỏ mà lại chọn tầng 2 / cuối xe)
                $alreadyWarnedAndExplicitClick = ($step === 'AWAITING_SEAT_CHANGE_CONFIRM'
                    && !empty($explicitSeats)
                    && (bool) preg_match('/\b(chot ghe|giu ghe|chon ghe|doi ghe|doi sang)\b/i', $unacc));
                $isOverrideConfirmed = $alreadyWarnedAndExplicitClick
                    || (bool) preg_match('/\b(cu doi|van doi|doi luon|khong sao|chap nhan)\b/i', $unacc);
                $hasApartConflict = false;
                if ($wantsApart && count($newSeats) >= 2) {
                    $s1 = $newSeats[0];
                    $s2 = $newSeats[1];
                    $sameFloor = substr($s1, 0, 1) === substr($s2, 0, 1);
                    $numDiff = abs((int) substr($s1, 1) - (int) substr($s2, 1));
                    if ($sameFloor && $numDiff <= 3) {
                        $hasApartConflict = true;
                    }
                }
                $hasFloorConflict = (!empty($memory['has_motion_sickness']) || !empty($memory['is_elderly']) || !empty($memory['is_baby']))
                    && collect($newSeats)->contains(fn($s) => str_starts_with($s, 'B') || (int) substr($s, 1) >= 15);

                $newSeatsStr = implode(' và ', $newSeats);
                $newSeatsCsv = implode(', ', $newSeats);
                $origSeatsCsv = implode(', ', $baseSeats);
                $routeName = $targetTrip->route?->name ?? 'Đà Nẵng ⇄ Miền Trung';
                $timeStr = Carbon::parse($targetTrip->departure_time)->format('H:i');
                $dateStr = Carbon::parse($targetTrip->departure_time)->format('d/m/Y');

                if (($hasApartConflict || $hasFloorConflict) && !$isOverrideConfirmed) {
                    $altSeats = $this->pickOptimalSeats($availF1, $availF2, $pax, !empty($memory['has_motion_sickness']), !empty($memory['is_baby']), !empty($memory['is_elderly']), false);
                    $altCsv = implode(', ', $altSeats);
                    $singleCard = $this->formatTripsForClient(collect([$targetTrip]), $newSeats, '', count($newSeats), true, $preferCheapest, $wantsApart);
                    if (!empty($singleCard[0])) {
                        $singleCard[0]['show_seat_map'] = true;
                    }
                    $conflictReason = $hasApartConflict
                        ? "hai ghế **{$newSeatsStr}** nằm gần nhau, không đảm bảo yêu cầu **\"ngồi xa nhau\"** ban đầu"
                        : "lúc đầu anh/chị có báo {$prefSummary}, trong khi ghế **{$newSeatsStr}** nằm ở tầng trên / cuối xe nên sẽ rung lắc và kém thuận tiện hơn (em gợi ý ghế Tầng 1 giữa xe như **{$altCsv}** nếu muốn êm nhất)";
                    $resp = [
                        'reply' => "{$cancelPrefix}Dạ em đã kiểm tra ghế **{$newSeatsStr}** chuyến **{$timeStr}** ngày **{$dateStr}** vẫn còn trống ạ. Tuy nhiên, {$conflictReason}.\n\nNếu anh/chị vẫn muốn chọn **{$newSeatsCsv}** thì nhắn **\"cứ đổi sang {$newSeatsCsv}\"** giúp em, hoặc chọn lại trên **sơ đồ giường** bên dưới nhé!",
                        'trips' => $singleCard,
                        'booking_state' => [
                            'step' => 'AWAITING_SEAT_CHANGE_CONFIRM',
                            'trip_id' => $targetTrip->id,
                            'pending_seats' => $newSeats,
                            'seats' => $baseSeats,
                            'route_name' => $routeName,
                            'time_str' => $timeStr,
                        ],
                        'suggestions' => array_filter([
                            "Cứ đổi sang {$newSeatsCsv}",
                            !empty($altCsv) && $altCsv !== $newSeatsCsv ? "Đổi sang {$altCsv} cho êm" : null,
                            "Giữ lại {$origSeatsCsv}",
                        ]),
                        'source' => $hasApartConflict ? 'seat-change-apart-warning' : 'seat-change-preference-warning',
                    ];
                    if ($cancelledHoldCode) {
                        $resp['cancelled_booking_code'] = $cancelledHoldCode;
                    }
                    return $resp;
                }

                if ($authIssue !== null) {
                    $previewCard = $this->formatTripsForClient(collect([$targetTrip]), $newSeats, '', max(1, (int) ($memory['passenger_count'] ?? count($newSeats))), true);
                    if (!empty($previewCard[0])) {
                        $previewCard[0]['show_seat_map'] = true;
                        $previewCard[0]['recommended_seats'] = $newSeats;
                        $previewCard[0]['motion_sickness_alert'] = !empty($memory['has_motion_sickness']);
                    }
                    return [
                        'reply' => "Dạ em đã ghi nhận anh/chị chọn ghế **{$newSeatsCsv}** trên chuyến **{$routeName}** ({$timeStr} ngày {$dateStr}). Anh/chị cứ xem hoặc đổi lại ghế trên sơ đồ bên dưới thoải mái; khi nào chốt giữ chỗ thì bấm **⚡ Giữ Ghế Đã Chọn (5 Phút)** hoặc nhắn **\"chốt ghế {$newSeatsCsv}\"** để đăng nhập & khóa ghế nhé!",
                        'trips' => $previewCard,
                        'booking_state' => [
                            'step' => 'VIEWING_SEAT_MAP',
                            'trip_id' => $targetTrip->id,
                            'seats' => $newSeats,
                            'pickup_stop_name' => $memory['pickup_stop_name'] ?? null,
                            'dropoff_stop_name' => $memory['dropoff_stop_name'] ?? null,
                        ],
                        'suggestions' => ["Chốt ghế {$newSeatsCsv}", 'Mở sơ đồ ghế'],
                        'source' => 'guest-seat-selected-preview',
                    ];
                }

                // Không xung đột (hoặc khách xác nhận đổi luôn) -> Nếu vừa hủy giữ chỗ đang thanh toán thì mở sẵn sơ đồ + bảng chọn ưu đãi/thanh toán cho ghế mới
                $altSmooth = array_slice(array_values(array_diff($availF1, $newSeats, $cancelledOldSeats)), 0, 2);
                $choiceResp = $this->buildPaymentChoiceResponse($targetTrip, $newSeats, $user, null, [
                    'include_seat_map' => (bool) $cancelledHoldCode,
                    'pickup_stop_name' => $memory['pickup_stop_name'] ?? null,
                    'dropoff_stop_name' => $memory['dropoff_stop_name'] ?? null,
                ]);
                if ($cancelledHoldCode) {
                    $recallLine = $prefSummary !== ''
                        ? "📌 *Nhắc lại nhu cầu ban đầu:* {$prefSummary} — ghế **{$newSeatsCsv}** vẫn rất phù hợp" . (!empty($altSmooth) ? " (hoặc có thể chọn ghế khác như **" . implode(', ', $altSmooth) . "** ngay trên sơ đồ bên dưới nếu muốn đổi tiếp ạ)" : '') . ".\n\n"
                        : '';
                    $choiceResp['reply'] = $cancelPrefix . $recallLine . $choiceResp['reply'];
                    $choiceResp['cancelled_booking_code'] = $cancelledHoldCode;
                }
                $choiceResp['source'] = 'seat-changed-ready-for-payment';
                return $choiceResp;
            }
        }

        return null;
    }

    /**
     * Khi khách đi >= 2 người và đã chọn 1 phần ghế trước đó (VD: đã chọn B01) rồi nhắn thêm ghế nữa (VD: B02),
     * tự động gộp [B01, B02] thay vì xóa mất ghế đầu tiên (trừ khi khách yêu cầu đổi/thay ghế hoặc chỉ đặt 1 vé).
     */
    private function mergeAdditionalSeatsIfShort(array $existingSeats, array $newExplicitSeats, int $paxTarget, string $unaccMessage): array
    {
        $existing = array_values(array_unique(array_filter(array_map(fn($s) => strtoupper(trim((string) $s)), $existingSeats))));
        $incoming = array_values(array_unique(array_filter(array_map(fn($s) => strtoupper(trim((string) $s)), $newExplicitSeats))));
        if (empty($incoming)) {
            return $existing;
        }
        if ($paxTarget <= 1 || empty($existing) || count($incoming) >= $paxTarget) {
            return $incoming;
        }
        $isExplicitReplaceOrSingle = (bool) preg_match('/\b(doi\s+(?:tu\s+)?[AB]\d{2}\s+(?:sang|qua|thanh)|bo\s+ghe|huy\s+ghe|chi\s*(?:dat|giu|lay|chot)\s*1|1\s*(?:ve|ghe)\s*thoi|doi\s*(?:xuong|ve|thanh)\s*1)\b/i', $unaccMessage);
        if ($isExplicitReplaceOrSingle) {
            return $incoming;
        }
        if (count($existing) < $paxTarget) {
            $merged = array_values(array_unique(array_merge($existing, $incoming)));
            return array_slice($merged, 0, $paxTarget);
        }
        return $incoming;
    }

    /**
     * Kiểm tra nếu khách báo đi >= 2 người nhưng số ghế vừa chọn/chốt ít hơn số người:
     * KHÔNG đẩy thẳng sang thanh toán 1 ghế mà giữ nguyên ghế đã chọn trên sơ đồ + hỏi chọn thêm ghế cho người còn lại!
     */
    private function buildInsufficientSeatsGuardResponse(Trip $trip, array $chosenSeats, int $paxTarget, array $memory, string $message): ?array
    {
        $chosen = array_values(array_unique(array_filter(array_map(fn($s) => strtoupper(trim((string) $s)), $chosenSeats))));
        $chosenCount = count($chosen);
        if ($paxTarget <= 1 || $chosenCount === 0 || $chosenCount >= $paxTarget) {
            return null;
        }

        $unaccMsg = self::stripVN($message);
        $explicitlyDowngradedToFewer = (bool) preg_match('/\b(chi\s*(?:dat|giu|lay|chot)\s*' . $chosenCount . '|doi\s*(?:xuong|ve|thanh)\s*' . $chosenCount . '|' . $chosenCount . '\s*(?:ve|ghe|nguoi)\s*thoi|chi\s*' . $chosenCount . '\s*(?:ve|ghe|nguoi)|dat\s*rieng\s*' . $chosenCount . '|dung\s*ma\s*sinhvien0dong)\b/i', $unaccMsg);
        if ($explicitlyDowngradedToFewer) {
            return null;
        }

        $trip->loadMissing(['route.stops', 'bus', 'bookings.bookingSeats']);
        $cards = $this->formatTripsForClient(collect([$trip]), $chosen, '', $paxTarget, true);
        $card = $cards[0] ?? [];
        $pairInfo = !empty($card) ? $this->resolveRequestedSeatPairForCard($card, $chosen, $paxTarget) : [];
        $pairedSeats = !empty($pairInfo['paired_seats']) ? (array) $pairInfo['paired_seats'] : [];
        $extraSuggested = array_values(array_diff($pairedSeats, $chosen));
        $missingCount = $paxTarget - $chosenCount;

        if (!empty($cards[0])) {
            $cards[0]['show_seat_map'] = true;
            $cards[0]['no_preselect'] = false;
            $cards[0]['recommended_seats'] = $chosen;
            $cards[0]['passenger_count'] = $paxTarget;
            $cards[0]['motion_sickness_alert'] = !empty($memory['has_motion_sickness']);
        }

        $chosenCsv = implode(', ', $chosen);
        $routeName = $trip->route?->name ?? 'Đà Nẵng ⇄ Miền Trung';
        $timeStr = Carbon::parse($trip->departure_time)->format('H:i');
        $dateStr = Carbon::parse($trip->departure_time)->format('d/m/Y');

        $suggestExtraClause = '';
        $suggestions = [];
        if (!empty($extraSuggested)) {
            $extraCsv = implode(', ', array_slice($extraSuggested, 0, $missingCount));
            $fullPairCsv = implode(', ', array_slice(array_merge($chosen, $extraSuggested), 0, $paxTarget));
            $suggestExtraClause = " (em thấy ghế **{$extraCsv}** ngay cạnh bên vẫn còn trống để 2 người đi cùng cho tiện ạ)";
            $suggestions[] = "Chọn thêm ghế {$extraCsv}";
            $suggestions[] = "Chốt luôn {$paxTarget} ghế {$fullPairCsv}";
        }
        $suggestions[] = "Chỉ đặt {$chosenCount} vé (ghế {$chosenCsv})";

        return [
            'reply' => "Dạ anh/chị đang đặt chuyến **{$routeName}** (**{$timeStr} • {$dateStr}**) cho **{$paxTarget} hành khách**, nhưng hiện tại mình mới chọn **{$chosenCount} ghế ({$chosenCsv})** thôi ạ — còn **{$missingCount} người nữa** chưa có ghế ngồi!\n\n"
                . "Anh/chị muốn chọn thêm **{$missingCount} ghế nữa** không ạ{$suggestExtraClause}? Em đã **giữ sẵn ghế {$chosenCsv}** trên sơ đồ 2 tầng bên dưới — anh/chị chỉ cần bấm chọn thêm **{$missingCount} ghế nữa** (hoặc bấm nút gợi ý bên dưới, em sẽ tự gộp chung với **{$chosenCsv}** chứ không xóa ghế cũ ạ).\n"
                . "*(Còn nếu mình đổi ý chỉ đặt **{$chosenCount} vé** thì nhắn/bấm **\"Chỉ đặt {$chosenCount} vé (ghế {$chosenCsv})\"** giúp em nhé!)*",
            'trips' => $cards,
            'booking_state' => [
                'step' => 'VIEWING_SEAT_MAP',
                'trip_id' => $trip->id,
                'passenger_count' => $paxTarget,
                'seats' => $chosen,
                'pickup_stop_name' => $memory['pickup_stop_name'] ?? null,
                'dropoff_stop_name' => $memory['dropoff_stop_name'] ?? null,
            ],
            'suggestions' => $suggestions,
            'source' => 'insufficient-seats-for-passengers',
        ];
    }

    /**
     * Lấy danh sách vé thật của khách hàng đang đăng nhập để hiển thị trực tiếp trong chat.
     */
    private function buildUserBookingsForChat($user): array
    {
        if (!$user) {
            return [];
        }

        $bookings = Booking::with(['trip.route', 'bookingSeats', 'pickupStop', 'dropoffStop'])
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id);
                if (!empty($user->phone)) {
                    $q->orWhere('customer_phone', $user->phone);
                }
                if (!empty($user->email)) {
                    $q->orWhere('customer_email', $user->email);
                }
            })
            ->where(function ($q) {
                // Chỉ lấy các vé đã trả/cọc, hoặc vé giữ chỗ còn hạn trong 5 phút (bỏ rác tự hủy)
                $q->whereIn('payment_status', ['PAID', 'DEPOSIT_PAID', 'PARTIALLY_PAID'])
                    ->orWhere(function ($sub) {
                    $sub->where('payment_status', 'UNPAID')
                        ->whereNotIn('checkin_status', ['CANCELLED', 'NO_SHOW'])
                        ->where('created_at', '>=', Carbon::now()->subMinutes(5));
                });
            })
            ->orderBy('created_at', 'desc')
            ->take(5)
            ->get();

        return $bookings->map(function ($b) {
            $depTime = $b->trip?->departure_time ? Carbon::parse($b->trip->departure_time)->format('H:i d/m/Y') : 'Đang cập nhật';
            $seatsList = $b->bookingSeats ? $b->bookingSeats->pluck('seat_number')->filter()->implode(', ') : '';
            $routeName = $b->trip?->route?->name ?? 'Tuyến xe Kiến Trúc';
            $rem = max(0, (float) $b->total_amount - (float) $b->paid_amount);
            $statusLabel = match ($b->payment_status) {
                'PAID' => 'Đã thanh toán 100% (' . number_format((float) $b->paid_amount, 0, ',', '.') . 'đ)',
                'DEPOSIT_PAID', 'PARTIALLY_PAID' => 'Đã cọc ' . number_format((float) $b->paid_amount, 0, ',', '.') . 'đ (Còn lại ' . number_format($rem, 0, ',', '.') . 'đ)',
                default => 'Đang giữ chỗ tạm 5p (' . number_format((float) $b->total_amount, 0, ',', '.') . 'đ)',
            };
            return [
                'code' => $b->booking_code,
                'route' => $routeName . ($seatsList ? " • Ghế {$seatsList}" : ''),
                'route_name' => $routeName,
                'seats_text' => $seatsList ?: 'Đang cập nhật',
                'pickup_name' => $b->pickupStop?->stop_name,
                'dropoff_name' => $b->dropoffStop?->stop_name,
                'time' => $depTime,
                'paid' => $statusLabel,
                'payment_status' => $b->payment_status,
                'detail_url' => "/booking/{$b->booking_code}/detail",
            ];
        })->values()->all();
    }

    /**
     * Xử lý trực tiếp khi khách hỏi "xem vé tôi đặt ở đâu", "vé của tôi", "quản lý vé".
     */
    private function handleMyBookingsLookupInquiry(string $message, string $unaccented, $user): ?array
    {
        $isAskingTickets = (bool) preg_match('/\b(xem ve|ve cua toi|ve cua tui|ve toi dat|ve tui dat|ve da dat|quan ly ve|lich su dat ve|kiem tra ve|tra cuu ve|ve o dau|xem lai ve)\b/i', $unaccented);
        $isBookingNewTrip = (bool) preg_match('/\b(dat ve di|mua ve di|tim chuyen|tim xe|dat them)\b/i', $unaccented);
        $hasSpecificTicketCode = (bool) preg_match('/KT-[A-Z0-9]{4,10}/i', $message);

        if (!$isAskingTickets || $isBookingNewTrip || $hasSpecificTicketCode) {
            return null;
        }

        if (!$user) {
            return [
                'reply' => "Dạ hiện tại mình **chưa đăng nhập tài khoản** nên em chưa tự động lấy danh sách vé của anh/chị được ạ. 😊\n\n"
                    . "• **Cách 1:** Bấm **Đăng nhập** ở góc trên màn hình rồi hỏi lại em, em sẽ hiện toàn bộ vé ngay tại đây.\n"
                    . "• **Cách 2:** Bấm nút **🎫 Mở Trang Quản Lý Vé** bên dưới để vào mục **Vé Của Tôi** và tra cứu nhanh bằng **Số điện thoại** hoặc **Email** đã đặt ạ!",
                'action' => [
                    'type' => 'view_payment_detail',
                    'title' => '🎫 Mở Trang Quản Lý Vé (/my-bookings) ➔',
                    'url' => '/my-bookings',
                ],
                'suggestions' => ['Đăng nhập ngay', 'Đà Nẵng đi Huế', 'Chính sách cọc 30%'],
                'trips' => [],
                'user_bookings' => [],
                'source' => 'my-bookings-guest',
            ];
        }

        $userBookings = $this->buildUserBookingsForChat($user);
        if (empty($userBookings)) {
            return [
                'reply' => "Dạ em đã kiểm tra tài khoản **{$user->name}** nhưng hiện tại **chưa có vé xe nào được đặt hoặc thanh toán thành công** trên hệ thống ạ.\n\n"
                    . "📌 **Cách xem vé sau khi đặt:** Anh/chị có thể bấm vào mục **Vé Của Tôi** trên thanh menu (hoặc bấm nút **🎫 Mở Trang Quản Lý Vé** bên dưới), hoặc nhắn trực tiếp **'xem vé của tôi'** ngay tại khung chat này là em sẽ hiển thị đầy đủ mã vé và mã QR cho mình nhé!",
                'action' => [
                    'type' => 'view_payment_detail',
                    'title' => '🎫 Mở Trang Quản Lý Vé (/my-bookings) ➔',
                    'url' => '/my-bookings',
                ],
                'suggestions' => ['Tôi muốn đặt xe', 'Đà Nẵng đi Huế', 'Chính sách cọc 30%'],
                'trips' => [],
                'user_bookings' => [],
                'source' => 'my-bookings-empty',
            ];
        }

        $count = count($userBookings);
        $ticketLines = implode("\n", array_map(function ($bk) {
            $stopsInfo = (!empty($bk['pickup_name']) || !empty($bk['dropoff_name']))
                ? "\n  📍 Đón/Trả: **" . ($bk['pickup_name'] ?: 'Bến xuất phát') . "** ➔ **" . ($bk['dropoff_name'] ?: 'Bến đến') . "**"
                : '';
            return "• Mã vé **{$bk['code']}** — **{$bk['route_name']}**\n"
                . "  ⏰ Xuất bến: **{$bk['time']}** • 🛏️ Ghế: **{$bk['seats_text']}**{$stopsInfo}\n"
                . "  💳 Trạng thái: **{$bk['paid']}**";
        }, $userBookings));

        return [
            'reply' => "Dạ tài khoản **{$user->name}** hiện đang có **{$count} vé** trên hệ thống ạ:\n\n"
                . "{$ticketLines}\n\n"
                . "Anh/chị xem chi tiết thẻ vé bên dưới hoặc bấm **🎫 Mở Trang Quản Lý Vé** để xem mã QR Check-in đưa cho bác tài khi lên xe và tải hóa đơn PDF nhé!",
            'user_bookings' => $userBookings,
            'action' => [
                'type' => 'view_payment_detail',
                'title' => '🎫 Mở Trang Quản Lý Vé (/my-bookings) ➔',
                'url' => '/my-bookings',
            ],
            'suggestions' => ['Tôi muốn đặt thêm vé', 'Chính sách hủy vé', 'Hotline 0906 123 931'],
            'trips' => [],
            'source' => 'my-bookings-list',
        ];
    }

    /**
     * Luồng AI 3 bước tư vấn & xác nhận hủy vé / hoàn tiền trước khi gửi đơn chính thức:
     * 1) Xác định vé (hoặc liệt kê cho khách chọn nếu có nhiều vé)
     * 2) Phân tích quy định thống nhất (2h đầu / >24h: 100%, 12-24h: 50%, <12h: 0%) trên tiền thực đóng + hỏi xác nhận lại
     * 3) Khi khách xác nhận -> Hủy ngay nếu 0đ/UNPAID, hoặc mở biểu mẫu nhập STK + tải ảnh QR tùy chọn ngay trong chat
     */
    private function handleCancellationAndRefundInquiry(Request $request, string $message, string $unaccented, $user, array $bookingState): ?array
    {
        $hotline = config('bus_knowledge.brand.hotline', '0906 123 931');
        $step = (string) ($bookingState['step'] ?? '');
        $isExplicitCancelFlow = in_array($step, ['AWAITING_CANCEL_TICKET_PICK', 'AWAITING_CANCEL_CONFIRM']);
        $wantsCancelOrRefund = (bool) preg_match('/\b(huy ve|hoan tien|hoan coc|tra ve|huy chuyen|chinh sach huy|muon huy|kiem tra huy|xac nhan huy)\b/i', $unaccented);

        if (!$isExplicitCancelFlow && !$wantsCancelOrRefund) {
            return null;
        }

        // Nếu đang ở bước chờ chọn/xác nhận hủy nhưng khách đổi sang tìm chuyến mới -> nhả luồng
        if ($isExplicitCancelFlow && preg_match('/\b(dat ve|tim xe|tim chuyen|da nang di|quang tri|hue|quy nhon|quang binh|buon ma thuot)\b/i', $unaccented)) {
            return null;
        }

        // Bước 3: Nếu đang chờ xác nhận hủy 1 vé cụ thể
        if ($step === 'AWAITING_CANCEL_CONFIRM' && !empty($bookingState['cancel_booking_code'])) {
            $cancelCode = strtoupper(trim((string) $bookingState['cancel_booking_code']));
            $isDecline = (bool) preg_match('/\b(khong huy|ko huy|k huy|giu lai|giu ve|thoi khong huy|thoi giu)\b/i', $unaccented);
            $isConfirm = !$isDecline && (bool) preg_match('/\b(xac nhan|dong y|ok huy|huy luon|huy di|nhap stk|gui yeu cau|tiep tuc huy|huy ve)\b/i', $unaccented);

            if ($isDecline) {
                return [
                    'reply' => "Dạ vâng! Em vẫn **giữ nguyên vé `{$cancelCode}`** cho anh/chị ạ. Nếu cần hỗ trợ thêm hoặc đổi ý, anh/chị nhắn em bất cứ lúc nào nhé! 😊",
                    'booking_state' => ['step' => ''],
                    'suggestions' => ['Xem vé của tôi', 'Hotline / Zalo ' . $hotline],
                    'trips' => [],
                    'source' => 'cancel-aborted-kept',
                ];
            }

            if ($isConfirm) {
                $booking = Booking::with(['trip.route', 'bookingSeats'])
                    ->where('booking_code', $cancelCode)
                    ->first();
                if (!$booking) {
                    return [
                        'reply' => "Dạ em không tìm thấy mã vé `{$cancelCode}` trên hệ thống ạ. Anh/chị kiểm tra lại giúp em nhé!",
                        'booking_state' => ['step' => ''],
                        'trips' => [],
                        'source' => 'cancel-ticket-not-found',
                    ];
                }
                if ($user && $booking->user_id && (int) $booking->user_id !== (int) $user->id) {
                    return null;
                }
                if ($booking->refund_status === 'PENDING') {
                    return [
                        'reply' => "Dạ vé **`{$cancelCode}`** đã có đơn yêu cầu hoàn tiền đang chờ Admin duyệt rồi ạ. Anh/chị có thể nhắn trực tiếp Admin tại khung chat này hoặc gọi Hotline/Zalo **{$hotline}** để được ưu tiên kiểm tra nhé!",
                        'booking_state' => ['step' => ''],
                        'suggestions' => ['💬 Nhắn với Admin', 'Xem vé của tôi'],
                        'trips' => [],
                        'source' => 'cancel-already-pending',
                    ];
                }
                if (\App\Services\RefundPolicyService::isCheckedIn($booking)) {
                    return [
                        'reply' => "Dạ vé **`{$cancelCode}`** đã được **check-in lên xe thành công** nên theo quy định nhà xe **không hỗ trợ hủy vé hoặc hoàn tiền** nữa ạ. Nếu cần hỗ trợ khẩn cấp, anh/chị liên hệ Hotline/Zalo **{$hotline}** giúp em nhé!",
                        'booking_state' => ['step' => ''],
                        'suggestions' => ['💬 Nhắn với Admin', 'Xem vé của tôi', "Hotline / Zalo {$hotline}"],
                        'trips' => [],
                        'source' => 'cancel-blocked-checked-in',
                    ];
                }

                $eval = \App\Services\RefundPolicyService::evaluate($booking);
                $routeName = $booking->trip?->route?->name ?? 'Tuyến xe Kiến Trúc';
                $depTime = $booking->trip?->departure_time ? Carbon::parse($booking->trip->departure_time)->timezone('Asia/Ho_Chi_Minh')->format('H:i d/m/Y') : 'Đang cập nhật';
                $seatsCsv = $booking->bookingSeats->pluck('seat_number')->filter()->implode(', ') ?: 'Theo vé';

                if (!empty($eval['is_unpaid']) || !empty($eval['is_free_ticket'])) {
                    \App\Services\RefundPolicyService::cancelWithoutBankRefund(
                        $booking,
                        !empty($eval['is_unpaid']) ? 'Khách xác nhận hủy giữ chỗ trên AI Chat' : 'Khách xác nhận hủy vé ưu đãi 0đ trên AI Chat',
                        $user?->name ?: $booking->customer_name
                    );
                    $typeText = !empty($eval['is_unpaid']) ? 'giữ chỗ tạm (chưa thanh toán)' : 'vé ưu đãi 0đ';
                    return [
                        'reply' => "✅ Em đã **hủy {$typeText} mã `{$cancelCode}`** (**{$routeName}**, {$depTime}, ghế **{$seatsCsv}**) và **mở lại ghế** thành công ạ!"
                            . (!empty($eval['is_free_ticket']) ? "\n*(Vé 0đ không phát sinh giao dịch hoàn tiền ngân hàng.)*" : ''),
                        'booking_state' => ['step' => ''],
                        'cancelled_booking_code' => $cancelCode,
                        'suggestions' => ['Tôi muốn đặt vé mới', 'Xem vé của tôi'],
                        'trips' => [],
                        'source' => 'cancel-free-or-unpaid-done',
                    ];
                }

                $paidFmt = number_format($eval['paid_amount'], 0, ',', '.') . 'đ';
                $refundFmt = number_format($eval['refund_amount'], 0, ',', '.') . 'đ';
                return [
                    'reply' => "Dạ vâng! Em đã mở **biểu mẫu hoàn tiền** cho mã vé **`{$cancelCode}`** (**{$routeName}** • {$depTime} • Ghế **{$seatsCsv}**) ngay bên dưới.\n"
                        . "• Tiền thực đóng: **{$paidFmt}** • Dự kiến hoàn (**{$eval['refund_percent']}%**): **{$refundFmt}**.\n"
                        . "• Anh/chị nhập **Ngân hàng, Số tài khoản, Chủ tài khoản, Lý do** — nếu có sẵn **ảnh mã QR ngân hàng** thì tải thêm lên (không bắt buộc, có thì bên Admin sẽ quét mã hoàn cho nhanh ạ)!",
                    'booking_state' => [
                        'step' => 'AWAITING_CANCEL_FORM_SUBMIT',
                        'cancel_booking_code' => $cancelCode,
                    ],
                    'refund_form' => [
                        'booking_code' => $cancelCode,
                        'route_name' => $routeName,
                        'departure_time' => $depTime,
                        'seats' => $seatsCsv,
                        'paid_amount' => (int) round($eval['paid_amount']),
                        'total_amount' => (int) round($eval['total_amount']),
                        'voucher_code' => $booking->voucher_code,
                        'discount_amount' => (int) round((float) ($booking->discount_amount ?? 0)),
                        'refund_percent' => (int) $eval['refund_percent'],
                        'refund_amount' => (int) round($eval['refund_amount']),
                        'policy_label' => $eval['policy_label'],
                        'is_overdue' => !$eval['is_eligible'],
                        'default_account_name' => mb_strtoupper((string) ($user?->name ?: $booking->customer_name ?: ''), 'UTF-8'),
                    ],
                    'suggestions' => ['🙅 Không hủy nữa, giữ lại vé', '💬 Nhắn với Admin'],
                    'trips' => [],
                    'source' => 'cancel-refund-form-opened',
                ];
            }
        }

        // Kiểm tra nếu khách hỏi chung chung "chính sách hủy vé" mà chưa có vé hoặc chỉ hỏi quy định
        $isPurePolicyAsk = (bool) preg_match('/\b(chinh sach huy|quy dinh huy|quy dinh hoan|huy ve mat phi|mat bao nhieu)\b/i', $unaccented)
            && !preg_match('/KT-[A-Z0-9]{4,10}/i', $message)
            && !preg_match('/\b(huy ve|hoan tien|hoan coc|tra ve)\s+(giup|cho|cua|ma|nay)/i', $unaccented);

        if (!$user && !preg_match('/KT-[A-Z0-9]{4,10}/i', $message)) {
            return [
                'reply' => "📋 **CHÍNH SÁCH HỦY VÉ & HOÀN TIỀN THỐNG NHẤT** *(áp dụng chung cho cả Cọc 30% & Full 100%, tính trên số tiền thực tế đã đóng)*:\n"
                    . "• 🟢 **Trong 2 giờ đầu** sau đặt (xe chưa chạy) hoặc **Trước > 24 giờ**: **Hoàn 100%** (0đ phí).\n"
                    . "• 🟡 **Trước giờ chạy 12 – 24 giờ**: **Hoàn 50%** (khấu trừ 50% phí giữ chỗ).\n"
                    . "• 🔴 **Dưới 12 giờ** hoặc **Đã qua giờ chạy**: **Hoàn 0%** *(hỗ trợ xét ngoại lệ qua Admin nếu bất khả kháng)*.\n"
                    . "• 🎁 *Lưu ý mã ưu đãi:* Chỉ hoàn trên số tiền thực đóng, phần giảm voucher không quy đổi tiền mặt.\n\n"
                    . "Anh/chị vui lòng **Đăng nhập** (hoặc nhắn kèm mã vé `KT-...`) để em kiểm tra chính xác số tiền được hoàn cho vé của mình trước khi xác nhận hủy nhé!",
                'action' => [
                    'type' => 'open_login',
                    'title' => '🔐 Đăng Nhập Để Kiểm Tra Hủy Vé ➔',
                    'url' => '/my-bookings',
                ],
                'suggestions' => ['Đăng nhập ngay', '💬 Nhắn với Admin', "Hotline / Zalo {$hotline}"],
                'trips' => [],
                'source' => 'cancel-policy-guest',
            ];
        }

        // Tìm vé hoạt động của user (hoặc mã vé được chỉ định)
        $explicitCode = null;
        if (preg_match('/\b(KT-[A-Z0-9]{4,10})\b/i', strtoupper($message), $mCode)) {
            $explicitCode = strtoupper($mCode[1]);
        }

        $query = Booking::with(['trip.route', 'bookingSeats', 'pickupStop', 'dropoffStop'])
            ->whereNotIn('payment_status', ['CANCELLED', 'REFUNDED'])
            ->where(function ($q) {
                $q->whereNull('checkin_status')
                  ->orWhereNotIn('checkin_status', ['CHECKED_IN', 'BOARDED', 'CANCELLED', 'NO_SHOW']);
            })
            ->where(function ($q) {
                $q->whereNull('boarding_status')
                  ->orWhere('boarding_status', '!=', 'BOARDED');
            })
            ->where(function ($q) {
                $q->whereNull('is_boarded')
                  ->orWhere('is_boarded', false);
            })
            ->whereNull('refund_status');

        if ($explicitCode) {
            $query->where('booking_code', $explicitCode);
            if ($user) {
                $query->where(function ($q) use ($user) {
                    $q->where('user_id', $user->id);
                    if (!empty($user->phone)) {
                        $q->orWhere('customer_phone', $user->phone);
                    }
                    if (!empty($user->email)) {
                        $q->orWhere('customer_email', $user->email);
                    }
                });
            }
        } elseif ($user) {
            $query->where(function ($q) use ($user) {
                $q->where('user_id', $user->id);
                if (!empty($user->phone)) {
                    $q->orWhere('customer_phone', $user->phone);
                }
                if (!empty($user->email)) {
                    $q->orWhere('customer_email', $user->email);
                }
            });
        }

        $candidates = $query->orderBy('created_at', 'desc')->take(5)->get();

        if ($explicitCode && $candidates->isEmpty()) {
            $explicitCheckedBooking = Booking::where('booking_code', $explicitCode)->first();
            if ($explicitCheckedBooking && \App\Services\RefundPolicyService::isCheckedIn($explicitCheckedBooking)) {
                return [
                    'reply' => "Dạ vé **`{$explicitCode}`** đã được **check-in lên xe thành công** nên theo quy định nhà xe **không hỗ trợ hủy vé hoặc yêu cầu hoàn tiền** nữa ạ.",
                    'booking_state' => ['step' => ''],
                    'suggestions' => ['Xem vé của tôi', '💬 Nhắn với Admin', "Hotline / Zalo {$hotline}"],
                    'trips' => [],
                    'source' => 'cancel-blocked-checked-in',
                ];
            }
        }

        if ($candidates->isEmpty() || $isPurePolicyAsk) {
            $extraTicketsNote = $candidates->isNotEmpty()
                ? "\n\n🎫 Hiện tài khoản có **" . $candidates->count() . " vé** đang hoạt động (nhắn **`Kiểm tra hủy vé {$candidates->first()->booking_code}`** để em tính chính xác tiền hoàn nhé!)."
                : "\n\nHiện tài khoản chưa có vé nào ở trạng thái chờ hủy/hoàn tiền ạ.";
            return [
                'reply' => "📋 **CHÍNH SÁCH HỦY VÉ & HOÀN TIỀN THỐNG NHẤT** *(áp dụng chung Cọc 30% & Full 100%, tính trên số tiền thực đóng)*:\n"
                    . "• 🟢 **Trong 2 giờ đầu** sau đặt (xe chưa chạy) hoặc **Trước > 24 giờ**: **Hoàn 100%**.\n"
                    . "• 🟡 **Trước giờ chạy 12 – 24 giờ**: **Hoàn 50%**.\n"
                    . "• 🔴 **Dưới 12 giờ** hoặc **Đã qua giờ chạy**: **Hoàn 0%** *(chỉ xét ngoại lệ qua Admin / Hotline & Zalo **{$hotline}**)*.\n"
                    . "• 🎁 *Nếu vé có dùng mã ưu đãi:* Chỉ hoàn theo % trên **tiền thực đóng**, phần giảm giá voucher không quy đổi tiền mặt."
                    . $extraTicketsNote,
                'suggestions' => $candidates->isNotEmpty()
                    ? ["Kiểm tra hủy vé {$candidates->first()->booking_code}", '💬 Nhắn với Admin', 'Xem vé của tôi']
                    : ['Tôi muốn đặt vé', '💬 Nhắn với Admin', "Hotline / Zalo {$hotline}"],
                'trips' => [],
                'source' => 'cancel-policy-detail',
            ];
        }

        // Nếu có nhiều hơn 1 vé và chưa chọn rõ mã -> Liệt kê chi tiết để khách chọn
        if ($candidates->count() > 1 && !$explicitCode) {
            $lines = $candidates->map(function ($b) {
                $routeName = $b->trip?->route?->name ?? 'Tuyến xe Kiến Trúc';
                $depTime = $b->trip?->departure_time ? Carbon::parse($b->trip->departure_time)->timezone('Asia/Ho_Chi_Minh')->format('H:i d/m/Y') : 'Đang cập nhật';
                $seatsCsv = $b->bookingSeats->pluck('seat_number')->filter()->implode(', ') ?: 'Theo vé';
                $ev = \App\Services\RefundPolicyService::evaluate($b);
                $paidText = $ev['is_unpaid'] ? 'Chưa thanh toán (giữ chỗ)' : ('Đã đóng ' . number_format($ev['paid_amount'], 0, ',', '.') . 'đ');
                return "• Mã vé **`{$b->booking_code}`** — **{$routeName}** • **{$depTime}** • Ghế **{$seatsCsv}** *({$paidText})*";
            })->implode("\n");

            return [
                'reply' => "Dạ anh/chị đang có **{$candidates->count()} vé** trên hệ thống ạ. Anh/chị muốn em kiểm tra điều kiện & số tiền hoàn của **mã vé nào** trước khi quyết định hủy?\n\n{$lines}\n\n*(Chọn nhanh mã vé bên dưới hoặc nhắn mã vé giúp em nhé!)*",
                'booking_state' => ['step' => 'AWAITING_CANCEL_TICKET_PICK'],
                'suggestions' => array_merge(
                    $candidates->take(3)->map(fn($b) => "Kiểm tra hủy vé {$b->booking_code}")->all(),
                    ['🙅 Thôi giữ lại hết']
                ),
                'trips' => [],
                'source' => 'cancel-pick-ticket',
            ];
        }

        // Bước 2: Có đúng 1 vé -> Phân tích chi tiết quyền lợi, mốc %, số tiền thực nhận -> HỎI XÁC NHẬN
        $target = $candidates->first();
        $eval = \App\Services\RefundPolicyService::evaluate($target);
        if (!empty($eval['is_checked_in'])) {
            return [
                'reply' => "Dạ vé **`{$target->booking_code}`** đã được **check-in lên xe thành công** nên theo quy định **không thể hủy vé hoặc yêu cầu hoàn tiền** nữa ạ.",
                'booking_state' => ['step' => ''],
                'suggestions' => ['Xem vé của tôi', '💬 Nhắn với Admin', "Hotline / Zalo {$hotline}"],
                'trips' => [],
                'source' => 'cancel-blocked-checked-in',
            ];
        }
        $routeName = $target->trip?->route?->name ?? 'Tuyến xe Kiến Trúc';
        $depTime = $target->trip?->departure_time ? Carbon::parse($target->trip->departure_time)->timezone('Asia/Ho_Chi_Minh')->format('H:i d/m/Y') : 'Đang cập nhật';
        $seatsCsv = $target->bookingSeats->pluck('seat_number')->filter()->implode(', ') ?: 'Theo vé';

        $paidFmt = number_format($eval['paid_amount'], 0, ',', '.') . 'đ';
        $totalFmt = number_format($eval['total_amount'], 0, ',', '.') . 'đ';
        $refundFmt = number_format($eval['refund_amount'], 0, ',', '.') . 'đ';
        $feeFmt = number_format($eval['fee_amount'], 0, ',', '.') . 'đ';

        $voucherExplain = '';
        $voucherLossWarning = '';
        if (!empty($target->voucher_code) && empty($eval['is_unpaid'])) {
            $vCodeCancel = strtoupper(trim((string) $target->voucher_code));
            $discAmtFmt = number_format((float) ($target->discount_amount ?? 0), 0, ',', '.') . 'đ';
            if ((float) ($target->discount_amount ?? 0) > 0) {
                $voucherExplain = "\n• 🎁 **Mã ưu đãi (`{$vCodeCancel}`):** Đã giảm **-{$discAmtFmt}** *(phần giảm giá không quy đổi tiền mặt — hoàn tiền chỉ tính trên số tiền thực đóng)*";
            }
            $isSvZeroCancel = in_array($vCodeCancel, ['SINHVIEN0DONG', 'SINHVIEN100', 'SV0DONG', 'TET0DONG', 'VE0DONG'], true);
            if ($isSvZeroCancel) {
                $voucherLossWarning = "\n\n⚠️ **Cảnh báo mất ưu đãi 100%:** Vé này đã sử dụng mã **`{$vCodeCancel}`** (chỉ được **1 lần duy nhất** trên tài khoản). Nếu anh/chị hủy vé để đặt lại, **quyền lợi miễn phí 100% này sẽ bị mất luôn** và không thể áp lại ở đơn sau ạ!";
            } else {
                $vModelCancel = \App\Models\Voucher::where('code', $vCodeCancel)->first();
                $maxUsesV = (int) ($vModelCancel?->max_uses_per_user ?? 0);
                $usesHint = $maxUsesV > 0 ? " *(tối đa **{$maxUsesV} lần**/tài khoản)*" : '';
                $voucherLossWarning = "\n\n⚠️ **Lưu ý mất lượt ưu đãi (`{$vCodeCancel}`):** Mã **`{$vCodeCancel}`**{$usesHint} đã được sử dụng cho giao dịch này. Nếu anh/chị hủy vé để đặt lại, **lượt ưu đãi đã dùng cho vé này sẽ bị mất** *(ví dụ mã 2 lần sẽ giảm đi 1 lượt, chỉ còn lượt còn lại)* và hệ thống không hoàn lại lượt cũ ạ!";
            }
        }

        if (!empty($eval['is_unpaid'])) {
            $analysis = "• 💳 **Trạng thái:** Đang **giữ chỗ tạm (chưa chuyển khoản)**.\n"
                . "• ✅ **Phí hủy:** **0đ** — hủy sẽ giải phóng ghế ngay.";
            $confirmLine = "Anh/chị có **xác nhận hủy giữ chỗ vé `{$target->booking_code}`** này không ạ?";
            $suggestions = ['✅ Xác nhận hủy vé', '🙅 Không hủy nữa, giữ lại vé'];
        } elseif (!empty($eval['is_free_ticket'])) {
            $analysis = "• 💳 **Thực tế đã đóng:** **0đ** (Vé ưu đãi 0đ).\n"
                . "• ✅ **Kết quả:** Hủy vé sẽ giải phóng ghế ngay, **không phát sinh hoàn tiền ngân hàng**.{$voucherLossWarning}";
            $confirmLine = "Nếu chỉ muốn **đổi ghế** mà không muốn mất ưu đãi, anh/chị có thể liên hệ **Hotline/Zalo {$hotline}** trước khi hủy.\nAnh/chị có **chắc chắn vẫn muốn hủy vé `{$target->booking_code}`** không ạ?";
            $suggestions = ['✅ Xác nhận hủy vé', '🙅 Không hủy nữa, giữ lại vé', "Hotline {$hotline}"];
        } else {
            $payModeText = ($target->payment_status === 'DEPOSIT_PAID' || $eval['paid_amount'] < $eval['total_amount'])
                ? "Cọc 30% (đã đóng **{$paidFmt}** / tổng vé **{$totalFmt}**)"
                : "Thanh toán Full 100% (**{$paidFmt}**)";

            if ($eval['policy_code'] === 'GRACE_2H') {
                $timeReason = "🟢 Vé mới đặt cách đây **{$eval['minutes_since_booking']} phút** (trong **2 giờ ân hạn**) và xe chưa chạy ➔ **Đủ điều kiện hoàn 100%**.";
            } elseif ($eval['policy_code'] === 'BEFORE_24H') {
                $timeReason = "🟢 Hiện còn **{$eval['hours_until_dep']} giờ** trước giờ xuất bến (**> 24 giờ**) ➔ **Đủ điều kiện hoàn 100%**.";
            } elseif ($eval['policy_code'] === 'BEFORE_12_24H') {
                $timeReason = "🟡 Hiện còn **{$eval['hours_until_dep']} giờ** trước giờ xuất bến (nằm trong mốc **12 – 24 giờ**) ➔ **Hoàn 50%** (khấu trừ phí giữ chỗ **{$feeFmt}**).";
            } else {
                $lateLabel = $eval['hours_until_dep'] < 0 ? 'xe đã qua giờ khởi hành' : "chỉ còn **{$eval['hours_until_dep']} giờ** (< 12 giờ trước giờ chạy)";
                $timeReason = "🔴 Hiện {$lateLabel} nên theo quy định chung sẽ **không thể hoàn tiền tự động (0đ / Phí 100%)**.\n"
                    . "*(Nếu có lý do bất khả kháng, anh/chị có thể bấm **💬 Nhắn với Admin** ngay tại đây hoặc gọi **Hotline / Zalo: {$hotline}** để nhà xe xem xét hỗ trợ ngoại lệ ạ!)*";
            }

            $analysis = "• 💳 **Thanh toán:** {$payModeText}{$voucherExplain}\n"
                . "• ⏱️ **Đối chiếu quy chế:** {$timeReason}\n"
                . "• 💸 **Số tiền hoàn dự kiến ({$eval['refund_percent']}%):** **{$refundFmt}**{$voucherLossWarning}";

            $changeSeatHint = $voucherLossWarning !== ''
                ? "\n*(Mẹo: Nếu chỉ muốn **đổi vị trí ghế**, anh/chị hãy gọi **Hotline/Zalo {$hotline}** hoặc bấm **💬 Nhắn với Admin** để được hỗ trợ đổi trực tiếp mà không mất ưu đãi nhé!)*"
                : '';

            $confirmLine = $eval['refund_amount'] > 0
                ? "Anh/chị có **chắc chắn xác nhận hủy vé `{$target->booking_code}`** để nhận lại **{$refundFmt}** (theo mốc **{$eval['refund_percent']}%**) không ạ?{$changeSeatHint}\n*(Khi xác nhận sẽ mở ô nhập STK và có thêm chỗ tải ảnh mã QR ngân hàng — có cũng được, không có cũng được ạ!)*"
                : "Vì đơn hiện hoàn **0đ**, anh/chị có muốn gửi yêu cầu ngoại lệ để Admin kiểm tra, hay muốn giữ lại vé / nhắn Admin trao đổi thêm trước ạ?{$changeSeatHint}";

            $suggestions = $eval['refund_amount'] > 0
                ? ['✅ Xác nhận hủy & nhập STK hoàn tiền', '🙅 Không hủy nữa, giữ lại vé', '💬 Nhắn với Admin']
                : ['✅ Xác nhận hủy & nhập STK hoàn tiền', '🙅 Không hủy nữa, giữ lại vé', '💬 Nhắn với Admin'];
        }

        return [
            'reply' => "📋 **TƯ VẤN ĐIỀU KIỆN HỦY & HOÀN TIỀN VÉ `{$target->booking_code}`:**\n\n"
                . "• 🚌 **Tuyến:** **{$routeName}**\n"
                . "• ⏰ **Xuất bến:** **{$depTime}** • 🛏️ **Ghế:** **{$seatsCsv}**\n"
                . "{$analysis}\n\n"
                . $confirmLine,
            'booking_state' => [
                'step' => 'AWAITING_CANCEL_CONFIRM',
                'cancel_booking_code' => $target->booking_code,
            ],
            'suggestions' => $suggestions,
            'trips' => [],
            'source' => 'cancel-advisor-confirm',
        ];
    }

    /**
     * Endpoint API cho khách gửi yêu cầu hủy vé & hoàn tiền (kèm ảnh QR tùy chọn) trực tiếp ngay trong khung chat AI.
     */
    public function submitCancelRefund(Request $request)
    {
        $request->validate([
            'booking_code' => 'required|string|max:30',
            'bank_name' => 'required|string|max:100',
            'account_number' => 'required|string|max:50',
            'account_name' => 'required|string|max:100',
            'reason' => 'required|string|max:500',
            'qr_image' => 'nullable|image|max:5120',
        ]);

        $code = strtoupper(trim((string) $request->input('booking_code')));
        $booking = Booking::with(['trip.route', 'bookingSeats'])->where('booking_code', $code)->first();
        if (!$booking) {
            return response()->json(['success' => false, 'message' => "Không tìm thấy mã vé {$code}."], 404);
        }

        $user = Auth::user();
        if (!$user || !$booking->userCanAccess($user)) {
            return response()->json(['success' => false, 'message' => 'Bạn không có quyền gửi yêu cầu cho vé này.'], $user ? 403 : 401);
        }
        if ($booking->payment_status === 'REFUNDED' || $booking->refund_status === 'APPROVED') {
            return response()->json(['success' => false, 'message' => 'Vé này đã được hoàn tiền trước đó.'], 422);
        }
        if ($booking->refund_status === 'PENDING') {
            return response()->json(['success' => false, 'message' => 'Yêu cầu hoàn tiền cho vé này đang chờ Admin duyệt.'], 422);
        }
        if (\App\Services\RefundPolicyService::isCheckedIn($booking)) {
            return response()->json(['success' => false, 'message' => 'Vé đã được check-in lên xe thành công nên không thể hủy vé hoặc yêu cầu hoàn tiền nữa.'], 422);
        }

        $res = \App\Services\RefundPolicyService::submitRefundRequest(
            $booking,
            (string) $request->bank_name,
            (string) $request->account_number,
            (string) $request->account_name,
            (string) $request->reason,
            $request->file('qr_image')
        );

        if (empty($res['success'])) {
            return response()->json(['success' => false, 'message' => $res['error'] ?? 'Không thể gửi yêu cầu.'], 422);
        }

        $eval = $res['eval'];
        $refundFmt = number_format($eval['refund_amount'], 0, ',', '.') . 'đ';
        $qrNote = $request->hasFile('qr_image')
            ? 'đã đính kèm ảnh QR cá nhân của bạn để Admin quét nhanh'
            : ($res['qr_path'] ? 'hệ thống đã tự tạo sẵn mã VietQR cho Admin quét chuyển khoản' : 'Admin sẽ chuyển khoản theo thông tin ví/STK bạn cung cấp');

        $replyText = "✅ Em đã gửi yêu cầu hủy vé & hoàn tiền **`{$code}`** lên hệ thống Admin thành công!\n"
            . "• 💸 **Số tiền hoàn dự kiến ({$eval['refund_percent']}%):** **{$refundFmt}**\n"
            . "• 🏦 **Nhận qua:** **{$request->bank_name}** • STK `{$request->account_number}` ({$qrNote})\n"
            . "• ⏳ *Ghế vẫn được giữ an toàn cho đến khi Admin duyệt chuyển tiền (sau khi duyệt xong ghế mới mở lại và gửi mail xác nhận về Gmail cho bạn ạ).*";

        return response()->json([
            'success' => true,
            'booking_code' => $code,
            'refund_amount' => (int) round($eval['refund_amount']),
            'reply' => $replyText,
        ]);
    }

    /**
     * Nhận diện khi khách muốn nhắn tin với Admin / nhân viên thật hoặc cần hỗ trợ xử lý vấn đề gấp.
     */
    private function handleHumanHandoverInquiry(string $message, string $unaccented, $user): ?array
    {
        $hotline = config('bus_knowledge.brand.hotline', '0906 123 931');
        $wantsAdmin = (bool) preg_match('/\b(nhan(?:\s+(?:tin|truc tiep))*\s+voi admin|nhan admin|chat(?:\s+truc tiep)?\s+voi admin|gap admin|noi chuyen voi admin|gap nhan vien|noi chuyen voi nhan vien|nguoi that|tu van vien|nhan vien ho tro|ho tro truc tiep|lien he admin|gui admin)\b/i', $unaccented);
        $hasUrgentSupportIssue = (bool) preg_match('/\b(khieu nai|su co|quen do|that lac|mat do|mat vi|xe tre qua|thai do|giai quyet van de)\b/i', $unaccented)
            && !preg_match('/\b(dat ve|tim xe|tim chuyen)\b/i', $unaccented);

        if (!$wantsAdmin && !$hasUrgentSupportIssue) {
            return null;
        }

        $nameStr = $user ? " anh/chị **{$user->name}**" : '';
        $intro = $hasUrgentSupportIssue
            ? "Dạ em rất lấy làm tiếc về vấn đề{$nameStr} đang gặp phải ạ! 🙏"
            : "Dạ vâng{$nameStr}, em đã bật chế độ kết nối trực tiếp với **Admin / Nhân viên hỗ trợ Nhà xe Kiến Trúc** rồi ạ!";

        return [
            'reply' => "{$intro}\n\n"
                . "• 💬 **Nhắn tin trực tiếp ngay tại khung chat này:** Anh/chị cứ nhập nội dung cần hỗ trợ bên dưới, Admin đang trực sẽ xem toàn bộ lịch sử và phản hồi lại ngay tại đây.\n"
                . "• 📞 **Hotline / Zalo (24/7):** **`{$hotline}`** *(số Zalo cũng chính là số Hotline `{$hotline}` ạ — bấm gọi hoặc nhắn Zalo nếu cần xử lý khẩn cấp nhé!)*",
            'mode' => 'ADMIN',
            'suggestions' => ['🤖 Quay lại Trợ lý AI'],
            'trips' => [],
            'source' => 'human-admin-handover',
        ];
    }

    /**
     * Tìm hoặc tạo phiên hội thoại SupportConversation theo user hoặc guest session_key.
     */
    private function resolveOrCreateSupportConversation(Request $request, $user): ?\App\Models\SupportConversation
    {
        try {
            $rawKey = trim((string) ($request->input('session_key') ?: $request->query('session_key', '')));
            if ($user) {
                $ownPrefix = "user_{$user->id}";
                // Người dùng đã đăng nhập chỉ được mở phiên chat của chính mình (chống IDOR đọc trộm chat người khác)
                if ($rawKey === '' || (!($rawKey === $ownPrefix || str_starts_with($rawKey, $ownPrefix . '_')))) {
                    $rawKey = $ownPrefix;
                }
            } else {
                // Khách chưa đăng nhập tuyệt đối không được truy cập session_key dạng user_{id}
                if ($rawKey === '' || preg_match('/^user_/i', $rawKey)) {
                    $rawKey = 'guest_' . md5((string) ($request->ip() ?: 'local') . '|' . (string) $request->userAgent());
                }
            }
            $sessionKey = mb_substr(preg_replace('/[^A-Za-z0-9_\-:]/', '_', $rawKey), 0, 95);

            $conv = \App\Models\SupportConversation::where('session_key', $sessionKey)->first();
            if ($conv && $conv->user_id !== null && (!$user || (int) $conv->user_id !== (int) $user->id)) {
                return null;
            }
            if (!$conv) {
                $conv = \App\Models\SupportConversation::create([
                    'session_key' => $sessionKey,
                    'user_id' => $user?->id,
                    'customer_name' => $user?->name ?: 'Khách vãng lai',
                    'customer_phone' => $user?->phone,
                    'customer_email' => $user?->email,
                    'mode' => 'AI',
                    'last_message_at' => now(),
                ]);
            } elseif ($user && !$conv->user_id) {
                $conv->update([
                    'user_id' => $user->id,
                    'customer_name' => $user->name,
                    'customer_phone' => $user->phone,
                    'customer_email' => $user->email,
                ]);
            }

            return $conv;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Khách polling lấy tin nhắn mới từ Admin & trạng thái mode (AI | ADMIN).
     */
    public function getSupportThread(Request $request)
    {
        $user = Auth::user();
        $conv = $this->resolveOrCreateSupportConversation($request, $user);
        if (!$conv) {
            return response()->json(['mode' => 'AI', 'messages' => []]);
        }

        $afterId = (int) $request->query('after_id', 0);
        $q = $conv->messages();
        if ($afterId > 0) {
            $q->where('id', '>', $afterId);
        } else {
            $q->take(60);
        }

        $msgs = $q->get()->map(fn($m) => [
            'id' => $m->id,
            'sender_role' => $m->sender_role,
            'sender_name' => $m->sender_name,
            'content' => $m->content,
            'metadata' => $m->metadata,
            'time' => $m->created_at ? $m->created_at->timezone('Asia/Ho_Chi_Minh')->format('H:i') : '',
        ])->values()->all();

        if ($conv->unread_user_count > 0) {
            $conv->update(['unread_user_count' => 0]);
        }

        return response()->json([
            'conversation_id' => $conv->id,
            'mode' => $conv->mode ?: 'AI',
            'messages' => $msgs,
        ]);
    }

    /**
     * Khách bấm nút chuyển sang nhắn tin trực tiếp với Admin.
     */
    public function requestHumanSupport(Request $request)
    {
        $user = Auth::user();
        $hotline = config('bus_knowledge.brand.hotline', '0906 123 931');
        $conv = $this->resolveOrCreateSupportConversation($request, $user);
        $replyText = "💬 **Đã kết nối với Admin / Nhân viên hỗ trợ!**\n\n"
            . "• Anh/chị có thể **nhắn tin trực tiếp ngay tại khung chat này** để Admin kiểm tra và phản hồi lại cho mình.\n"
            . "• Hoặc liên hệ **Hotline / Zalo: `{$hotline}`** *(số Zalo chính là số Hotline ạ!)* để được hỗ trợ ngay lập tức.";

        $msgId = 0;
        if ($conv) {
            $conv->update([
                'mode' => 'ADMIN',
                'unread_admin_count' => (int) $conv->unread_admin_count + 1,
                'last_message_preview' => 'Khách yêu cầu gặp Admin hỗ trợ trực tiếp',
                'last_sender_role' => 'user',
                'last_message_at' => now(),
            ]);
            $m = \App\Models\SupportMessage::create([
                'conversation_id' => $conv->id,
                'sender_role' => 'ai',
                'sender_name' => 'Hệ thống CSKH',
                'content' => $replyText,
                'metadata' => ['system_notice' => true, 'mode' => 'ADMIN'],
            ]);
            $msgId = $m->id;
        }

        return response()->json([
            'success' => true,
            'mode' => 'ADMIN',
            'conversation_id' => $conv?->id,
            'last_message_id' => $msgId,
            'reply' => $replyText,
        ]);
    }

    /**
     * Khách chuyển từ chế độ Admin quay lại chat với Trợ lý AI.
     */
    public function resumeAiSupport(Request $request)
    {
        $user = Auth::user();
        $conv = $this->resolveOrCreateSupportConversation($request, $user);
        $replyText = "🤖 Đã chuyển lại về **Trợ lý AI Nhà xe Kiến Trúc**! Em sẵn sàng giúp anh/chị tìm chuyến, chọn ghế hoặc kiểm tra vé tiếp nhé.";

        $msgId = 0;
        if ($conv) {
            $conv->update([
                'mode' => 'AI',
                'last_message_preview' => mb_substr($replyText, 0, 140),
                'last_sender_role' => 'ai',
                'last_message_at' => now(),
            ]);
            $m = \App\Models\SupportMessage::create([
                'conversation_id' => $conv->id,
                'sender_role' => 'ai',
                'sender_name' => 'Trợ lý AI Nhà xe Kiến Trúc',
                'content' => $replyText,
                'metadata' => ['system_notice' => true, 'mode' => 'AI'],
            ]);
            $msgId = $m->id;
        }

        return response()->json([
            'success' => true,
            'mode' => 'AI',
            'conversation_id' => $conv?->id,
            'last_message_id' => $msgId,
            'reply' => $replyText,
        ]);
    }

    /**
     * Helper dùng chung tạo Booking an toàn qua AI:
     * - Chống trùng ghế (Double Booking) trong DB transaction
     * - Tính đúng giá Tầng 1 (A) vs Tầng 2 (B)
     * - Hỗ trợ 2 chế độ thanh toán theo lựa chọn của khách: 'full' (100%) hoặc 'deposit' (30%)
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
        ?int $dropoffStopId = null,
        string $paymentOption = 'deposit'
    ): array {
        $seats = array_values(array_unique(array_filter(array_map(fn($s) => strtoupper(trim((string) $s)), $seats))));
        if (empty($seats)) {
            $seats = ['A01'];
        }

        $trip->loadMissing(['route.stops', 'bus']);

        $name = trim((string) ($customer['name'] ?? ($authUser?->name ?? 'Khách Hàng')));
        $phone = trim((string) ($customer['phone'] ?? ($authUser?->phone ?? '')));
        $email = trim((string) ($customer['email'] ?? ($authUser?->email ?? '')));

        $authReqIssue = $this->checkBookingAuthRequirements($authUser);
        if ($authReqIssue !== null) {
            if ($authReqIssue['mode'] === 'auth_required') {
                return [
                    'success' => false,
                    'reason' => 'auth_required',
                    'message' => 'Vui lòng Đăng nhập hoặc Đăng ký tài khoản (có đầy đủ Số điện thoại & Gmail) trước khi chốt ghế ạ.',
                ];
            }
            if ($authReqIssue['mode'] === 'link_phone') {
                return [
                    'success' => false,
                    'reason' => 'missing_phone',
                    'message' => 'Vui lòng liên kết & xác thực Số điện thoại chính chủ trước khi chốt ghế ạ.',
                ];
            }
            return [
                'success' => false,
                'reason' => 'missing_email',
                'message' => 'Vui lòng liên kết & xác thực Gmail thật trước khi chốt ghế để hệ thống gửi mã vé QR và hóa đơn điện tử ạ.',
            ];
        }

        $cleanPhone = preg_replace('/\D/', '', $phone);
        if (!preg_match('/^0[35789]\d{8}$/', $cleanPhone)) {
            return [
                'success' => false,
                'reason' => 'missing_phone',
                'message' => 'Vui lòng cung cấp số điện thoại chính chủ hợp lệ để hệ thống giữ ghế và gửi mã vé cho bạn.',
            ];
        }

        $cleanEmail = strtolower($email);
        if ($cleanEmail === '' || str_ends_with($cleanEmail, '@nhaxekientruc.vn') || !filter_var($cleanEmail, FILTER_VALIDATE_EMAIL)) {
            return [
                'success' => false,
                'reason' => 'missing_email',
                'message' => 'Vui lòng liên kết & xác thực Gmail thật (không dùng email tạm) trước khi chốt ghế để hệ thống gửi mã vé QR ạ.',
            ];
        }
        $email = $cleanEmail;
        $phone = $cleanPhone;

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

        $baseF1 = (float) ($trip->floor1_price ?? $trip->base_price ?? $trip->price ?? 180000);
        $baseF2 = (float) ($trip->floor2_price ?? $baseF1);

        if (!in_array($trip->status, ['SCHEDULED', 'OPEN_FOR_SALE', 'READY', 'BOARDING']) || ($trip->departure_time && Carbon::parse($trip->departure_time)->lt(Carbon::now('Asia/Ho_Chi_Minh')))) {
            return [
                'success' => false,
                'reason' => 'trip_unavailable',
                'message' => 'Chuyến xe này đã đóng bán hoặc đã qua giờ xuất bến. Vui lòng chọn chuyến khác giúp em ạ.',
            ];
        }

        $txResult = \Illuminate\Support\Facades\DB::transaction(function () use ($trip, $seats, $authUser, $name, $phone, $email, $resolvedPickupId, $resolvedDropoffId, $pickupOrder, $dropoffOrder, $baseF1, $baseF2, $voucherCode, $notesPrefix, $paymentOption) {
            // Khóa hàng trip để chống race-condition 2 khách chốt trùng 1 ghế cùng millisecond
            Trip::whereKey($trip->id)->lockForUpdate()->first();
            $occupied = ($pickupOrder < $dropoffOrder)
                ? \App\Services\SeatSegmentService::getOccupiedSeats($trip->id, (int) $pickupOrder, (int) $dropoffOrder)
                : \App\Services\SeatSegmentService::getAllBookedSeatsForTrip($trip->id);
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

            $firstUnitFare = !empty($seatFares) ? (float) array_values($seatFares)[0] : 0.0;
            $voucherRes = $this->resolveVoucherDiscount($voucherCode, $authUser, $subtotal, $email, max(1, count($seats)), $firstUnitFare);
            if (!empty($voucherCode) && !empty($voucherRes['error'])) {
                return [
                    'success' => false,
                    'reason' => 'voucher_invalid',
                    'message' => $voucherRes['error'],
                ];
            }
            $appliedVoucher = $voucherRes['code'];
            $discountAmount = (float) $voucherRes['discount_amount'];
            $totalAmount = max(0, $subtotal - $discountAmount);
            $depositAmount = (float) round($totalAmount * 0.3);
            $remainingAmount = max(0, $totalAmount - $depositAmount);
            $isZeroTotal = ($totalAmount <= 0);
            // Quy định: Đã sử dụng mã ưu đãi thì BẮT BUỘC thanh toán đủ 100% (không hỗ trợ cọc 30%)
            $normalizedOption = ($appliedVoucher || $paymentOption === 'full' || $isZeroTotal) ? 'full' : 'deposit';
            $isFullMode = ($normalizedOption === 'full');
            $payNowAmount = $isFullMode ? $totalAmount : $depositAmount;

            $bookingCode = 'KT-' . strtoupper(\Illuminate\Support\Str::random(6));
            $cleanCode = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $bookingCode));

            // Chỉ lưu ghi chú ngắn gọn khi thực sự có yêu cầu đặc biệt của khách (say xe, trẻ em, người già...), bỏ hết câu mô tả dài mặc định
            $cleanCareNote = trim((string) $notesPrefix);
            $cleanCareNote = preg_replace('/(Giữ chỗ qua Gemini Tool|Đặt qua Trợ lý AI Nhà xe Kiến Trúc[^|.]*\.?)/iu', '', $cleanCareNote);
            $cleanCareNote = trim((string) preg_replace('/^[\s|.\-]+|[\s|.\-]+$/u', '', $cleanCareNote));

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
                'payment_status' => $isZeroTotal ? 'PAID' : 'UNPAID',
                'payment_method' => $isZeroTotal ? 'VOUCHER_100' : ($isFullMode ? 'VIETQR' : 'DEPOSIT_30'),
                'payment_confirmed_at' => $isZeroTotal ? now() : null,
                'payment_ref_code' => 'VE' . $cleanCode,
                'checkin_status' => 'PENDING',
                'qr_token' => 'QR-' . \Illuminate\Support\Str::uuid()->toString(),
                'notes' => $cleanCareNote !== '' ? $cleanCareNote : null,
            ]);

            if ($appliedVoucher) {
                if ($isZeroTotal && $authUser && $appliedVoucher === 'SINHVIEN0DONG') {
                    $authUser->update(['student_first_trip_used' => true]);
                }
                $vObj = \App\Models\Voucher::where('code', $appliedVoucher)->first();
                if ($vObj) {
                    $vObj->increment('usage_count');
                    if (\Illuminate\Support\Facades\Schema::hasColumn('vouchers', 'used_count')) {
                        $vObj->increment('used_count');
                    }
                }
            }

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

            $depTimeStr = $trip->departure_time
                ? Carbon::parse($trip->departure_time)->format('H:i d/m/Y')
                : 'Sắp khởi hành';
            $routeNameStr = $trip->route?->name ?? 'Đà Nẵng ⇄ Miền Trung';

            if ($isZeroTotal) {
                $qrUrlDeposit = null;
                $qrUrlFull = null;
                $primaryQr = [];
            } else {
                $vietQrDeposit = \App\Services\VietQrService::generatePaymentData($booking, $depositAmount);
                $vietQrFull = \App\Services\VietQrService::generatePaymentData($booking, $totalAmount);
                $primaryQr = $isFullMode ? $vietQrFull : $vietQrDeposit;
                $qrUrlDeposit = $vietQrDeposit['mbbank_qr_url'] ?? "https://img.vietqr.io/image/970422-09025042004-compact2.png?amount={$depositAmount}&addInfo=VE{$cleanCode}";
                $qrUrlFull = $vietQrFull['mbbank_qr_url'] ?? "https://img.vietqr.io/image/970422-09025042004-compact2.png?amount={$totalAmount}&addInfo=VE{$cleanCode}";
            }

            $qrData = [
                'booking_code' => $bookingCode,
                'payment_mode' => $normalizedOption,
                'is_paid' => $isZeroTotal,
                'is_full_paid' => $isZeroTotal,
                'is_zero_vnd' => $isZeroTotal,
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
                'remaining_amount' => $remainingAmount,
                'pay_now_amount' => $payNowAmount,
                'total_amount_formatted' => number_format($totalAmount, 0, ',', '.') . 'đ',
                'deposit_amount_formatted' => number_format($depositAmount, 0, ',', '.') . 'đ',
                'remaining_amount_formatted' => number_format($remainingAmount, 0, ',', '.') . 'đ',
                'pay_now_amount_formatted' => number_format($payNowAmount, 0, ',', '.') . 'đ',
                'qr_url' => $isZeroTotal ? null : ($isFullMode ? $qrUrlFull : $qrUrlDeposit),
                'qr_url_full' => $qrUrlFull,
                'qr_url_deposit' => $qrUrlDeposit,
                'bank_name' => $primaryQr['bank_name'] ?? 'MBBank (Ngân Hàng Quân Đội)',
                'account_no' => $primaryQr['account_no'] ?? '09025042004',
                'account_name' => $primaryQr['account_name'] ?? 'VO TRONG HIEU',
                'content' => 'VE' . $cleanCode,
                'payment_url' => "/booking/{$bookingCode}/payment",
                'countdown_seconds' => $isZeroTotal ? 0 : 300,
                'created_ts' => now()->timestamp * 1000,
            ];

            return [
                'success' => true,
                'booking' => $booking,
                'qr_data' => $qrData,
                'payment_mode' => $normalizedOption,
                'is_paid' => $isZeroTotal,
                'is_full_paid' => $isZeroTotal,
                'is_zero_vnd' => $isZeroTotal,
                'seats' => $seats,
                'applied_voucher' => $appliedVoucher,
                'discount_amount' => $discountAmount,
                'deposit_amount' => $depositAmount,
                'remaining_amount' => $remainingAmount,
                'total_amount' => $totalAmount,
                'route_name' => $routeNameStr,
                'departure_time' => $depTimeStr,
            ];
        });

        // Khi đơn vé 0đ xác nhận thanh toán PAID ngay (không qua SePay), tự động lưu PDF & gửi thẻ lên xe kèm QR về Gmail khách + Admin
        if (!empty($txResult['success']) && !empty($txResult['is_paid']) && !empty($txResult['booking'])) {
            /** @var \App\Models\Booking $confirmedBooking */
            $confirmedBooking = $txResult['booking'];
            try {
                \App\Services\PdfTicketService::saveTicketToPdfFolder($confirmedBooking);
            } catch (\Throwable $pdfEx) {
                Log::warning('[AI_PAID_PDF_ERR] ' . $pdfEx->getMessage());
            }
            if ($confirmedBooking->customer_email && !str_ends_with(strtolower($confirmedBooking->customer_email), '@nhaxekientruc.vn') && filter_var($confirmedBooking->customer_email, FILTER_VALIDATE_EMAIL)) {
                try {
                    \App\Services\EmailService::sendBookingConfirmation($confirmedBooking);
                } catch (\Throwable $mailEx) {
                    Log::warning('[AI_PAID_EMAIL_ERR] ' . $mailEx->getMessage());
                }
            }
        }

        return $txResult;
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
            $paymentMode = ($request->input('payment_mode') === 'full') ? 'full' : 'deposit';

            $trip = Trip::with(['route.stops', 'bus'])->find($tripId);
            if (!$trip) {
                return response()->json([
                    'success' => false,
                    'message' => 'Không tìm thấy chuyến xe phù hợp. Vui lòng chọn lại chuyến xe trên màn hình.'
                ], 404);
            }

            $authIssue = $this->checkBookingAuthRequirements($user);
            if ($authIssue !== null) {
                $routeName = $trip->route?->name ?? 'Đà Nẵng ⇄ Miền Trung';
                $timeStr = Carbon::parse($trip->departure_time)->format('H:i d/m');
                $gate = $this->buildAuthGateResponse($authIssue['mode'], [
                    'step' => 'AWAITING_PAYMENT_OPTION',
                    'trip_id' => $trip->id,
                    'seats' => $seats,
                    'payment_mode' => $paymentMode,
                    'voucher_code' => $voucherCode ?: null,
                    'pickup_stop_id' => $pickupStopId,
                    'dropoff_stop_id' => $dropoffStopId,
                    'route_name' => $routeName,
                    'time_str' => $timeStr,
                ], 'instant-book-auth-required');

                return response()->json([
                    'success' => false,
                    'message' => $gate['reply'],
                    'auth_gate' => $gate['action'],
                ], $authIssue['mode'] === 'auth_required' ? 401 : 422);
            }

            $phone = $user->phone;
            $email = $user->email;

            $res = $this->createSafeAiBooking($trip, $seats, [
                'name' => $customerName ?: ($user->name ?? 'Khách Hàng'),
                'phone' => $phone,
                'email' => $customerEmail ?: $email,
            ], $user, trim((string) $request->input('care_note', '')), $voucherCode ?: null, $pickupStopId, $dropoffStopId, $paymentMode);

            if (!$res['success']) {
                return response()->json([
                    'success' => false,
                    'message' => $res['message'],
                    'conflict_seats' => $res['conflict_seats'] ?? [],
                ], 409);
            }

            $seatStr = implode(', ', $res['seats']);
            $bookingCodeStr = $res['booking']->booking_code;
            $cleanCodeStr = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $bookingCodeStr));
            $discountText = $res['applied_voucher'] ? " (đã áp ưu đãi **{$res['applied_voucher']}** giảm " . number_format($res['discount_amount'], 0, ',', '.') . "đ)" : '';
            $totalFmt = number_format($res['total_amount'], 0, ',', '.') . 'đ';
            $depFmt = number_format($res['deposit_amount'], 0, ',', '.') . 'đ';
            $remFmt = number_format($res['remaining_amount'], 0, ',', '.') . 'đ';

            $actualMode = $res['payment_mode'] ?? $paymentMode;
            $isZeroBook = !empty($res['is_paid']) || ((float) ($res['total_amount'] ?? 0) <= 0);
            if ($isZeroBook) {
                $custEmailBook = trim((string) ($res['qr_data']['customer_email'] ?? $email ?? ''));
                $emailSentNote = ($custEmailBook !== '' && !str_ends_with(strtolower($custEmailBook), '@nhaxekientruc.vn'))
                    ? " Hệ thống đã gửi Thẻ lên xe & mã QR Check-in về Gmail **`{$custEmailBook}`**."
                    : '';
                $replyText = "🎉 **Chúc mừng anh/chị đã xác nhận thanh toán thành công (0đ)!** Mã vé chính thức: **{$bookingCodeStr}** • Ghế **{$seatStr}** chuyến **{$res['route_name']}** ({$res['departure_time']}){$discountText}. Đã xác nhận thanh toán 100%, không cần chuyển khoản thêm ạ!{$emailSentNote}";
            } else {
                $replyText = ($actualMode === 'full')
                    ? "Dạ em đã **giữ chỗ tạm 5 phút** cho ghế **{$seatStr}** chuyến **{$res['route_name']}** ({$res['departure_time']}){$discountText}! Mã giữ chỗ: **{$bookingCodeStr}** (nội dung CK: **`VE{$cleanCodeStr}`**). Tổng thanh toán Full 100%: **{$totalFmt}** (lên xe không cần trả thêm). Anh/chị quét mã VietQR bên dưới để chốt vé chính thức nhé! 💳"
                    : "Dạ em đã **giữ chỗ tạm 5 phút** cho ghế **{$seatStr}** chuyến **{$res['route_name']}** ({$res['departure_time']}){$discountText}! Mã giữ chỗ: **{$bookingCodeStr}** (nội dung CK: **`VE{$cleanCodeStr}`**). Tổng tiền: **{$totalFmt}** • Cọc 30%: **{$depFmt}** • Còn lại 70% trả khi lên xe: **{$remFmt}**. Anh/chị quét mã VietQR bên dưới để chốt vé nhé! 💳";
            }

            return response()->json([
                'success' => true,
                'reply' => $replyText,
                'qr_data' => $res['qr_data'],
                'is_paid' => $isZeroBook,
                'is_full_paid' => $isZeroBook,
                'is_zero_vnd' => $isZeroBook,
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

        $user = Auth::user();
        if (!$user || !$booking->userCanAccess($user)) {
            return response()->json([
                'success' => false,
                'message' => 'Bạn không có quyền kiểm tra thanh toán cho vé này.',
            ], $user ? 403 : 401);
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
     * Hủy đơn giữ chỗ tạm (chỉ áp dụng khi đang UNPAID) để giải phóng ghế ngay khi khách đổi ý hoặc hết 5 phút.
     */
    /**
     * Giải phóng giữ chỗ tạm (UNPAID) theo mã đơn để mở lại ghế ngay lập tức.
     */
    private function releasePendingHoldByCode(string $bookingCode, string $reasonNote = 'Khách hủy giữ chỗ / Đổi ghế trên AI Chat'): array
    {
        $code = strtoupper(trim($bookingCode));
        if ($code === '') {
            return ['exists' => false, 'released' => false];
        }

        $booking = Booking::with(['trip.route.stops', 'trip.bus', 'bookingSeats'])
            ->where('booking_code', $code)
            ->first();

        if (!$booking) {
            return ['exists' => false, 'released' => false];
        }

        if ($booking->payment_status !== 'UNPAID' || \App\Services\RefundPolicyService::isCheckedIn($booking)) {
            return [
                'exists' => true,
                'released' => false,
                'status' => $booking->payment_status,
                'booking' => $booking,
            ];
        }

        $oldSeats = $booking->bookingSeats->pluck('seat_number')->values()->toArray();
        $trip = $booking->trip;

        $booking->update([
            'payment_status' => 'CANCELLED',
            'checkin_status' => 'CANCELLED',
            'notes' => trim(($booking->notes ?? '') . " | [{$reasonNote}]"),
        ]);
        \App\Models\BookingSeat::where('booking_id', $booking->id)->delete();

        if ($trip) {
            $trip = Trip::with(['route.stops', 'bus', 'bookings.bookingSeats'])->find($trip->id);
        }

        return [
            'exists' => true,
            'released' => true,
            'booking_code' => $code,
            'booking' => $booking,
            'trip' => $trip,
            'old_seats' => $oldSeats,
        ];
    }

    /**
     * Nhắc lại nhu cầu ban đầu của khách (say xe, người lớn tuổi, trẻ nhỏ, riêng tư...) & gợi ý ghế phù hợp.
     */
    private function buildPreferenceRecallSummary(array $memory): string
    {
        $parts = [];
        if (!empty($memory['has_motion_sickness'])) {
            if (!empty($memory['companion_motion_sickness']) && empty($memory['self_motion_sickness'])) {
                $compPrefLbl = $memory['companion_label'] ?? 'bạn của anh/chị';
                $parts[] = "**{$compPrefLbl} bị say xe** (ưu tiên giường Tầng 1 dãy A khu vực giữa xe để êm nhất, ít rung lắc)";
            } else {
                $parts[] = '**bị say xe** (ưu tiên giường Tầng 1 dãy A khu vực giữa xe để êm nhất, ít rung lắc)';
            }
        }
        if (!empty($memory['is_elderly'])) {
            $parts[] = '**đi cùng người lớn tuổi** (ưu tiên Tầng 1 gần cửa để lên xuống thuận tiện)';
        }
        if (!empty($memory['is_baby'])) {
            $parts[] = '**đi cùng trẻ nhỏ** (ưu tiên Tầng 1 thấp, an toàn)';
        }
        if (!empty($memory['is_rieng_tu']) || !empty($memory['is_insisting_rieng_tu'])) {
            $parts[] = '**ưu tiên riêng tư** (giường Tầng 2 dãy B có rèm che)';
        }
        if (!empty($memory['wants_apart'])) {
            $parts[] = '**muốn ngồi tách xa nhau**';
        }
        return implode('; ', $parts);
    }

    public function cancelHoldBooking(Request $request)
    {
        $bookingCode = strtoupper(trim((string) $request->input('booking_code', '')));
        if (empty($bookingCode)) {
            return response()->json(['success' => false, 'message' => 'Thiếu mã đặt chỗ cần hủy giữ chỗ.'], 422);
        }

        $user = Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Vui lòng đăng nhập để hủy giữ chỗ.'], 401);
        }

        $booking = Booking::where('booking_code', $bookingCode)->first();
        if (!$booking) {
            return response()->json(['success' => true, 'message' => 'Đơn giữ chỗ không còn tồn tại hoặc đã giải phóng.']);
        }
        if (!$booking->userCanAccess($user)) {
            return response()->json(['success' => false, 'message' => 'Bạn không có quyền hủy giữ chỗ cho vé này.'], 403);
        }

        $rel = $this->releasePendingHoldByCode($bookingCode, 'Khách hủy giữ chỗ / Hết hạn 5 phút chưa thanh toán - Giải phóng ghế');
        if (!$rel['exists']) {
            return response()->json(['success' => true, 'message' => 'Đơn giữ chỗ không còn tồn tại hoặc đã giải phóng.']);
        }
        if (!$rel['released']) {
            return response()->json([
                'success' => false,
                'message' => "Vé {$bookingCode} đã thanh toán, không thuộc diện hủy giữ chỗ tạm.",
            ], 409);
        }

        return response()->json([
            'success' => true,
            'message' => "Đã hủy giữ chỗ tạm cho mã {$bookingCode} và mở lại ghế trống thành công.",
        ]);
    }

    /**
     * Xử lý khi khách đang giữ chỗ tạm (chờ quét VietQR) nhưng đổi ý muốn dùng mã ưu đãi hoặc đổi Full 100% <-> Cọc 30%.
     * Tự động hủy giữ chỗ cũ -> giải phóng ghế -> trả về bảng chọn ưu đãi/thanh toán mới (hoặc xuất QR mới ngay nếu đã rõ).
     */
    private function handleActiveHoldPaymentOrVoucherSwitch(
        Request $request,
        string $message,
        string $unaccented,
        $user,
        array $history,
        array $memory,
        array $bookingState
    ): ?array {
        $activeHoldCode = strtoupper(trim((string) (
            $request->input('active_booking_code')
            ?: ($bookingState['booking_code'] ?? $bookingState['qr_data']['booking_code'] ?? '')
        )));

        if ($activeHoldCode === '') {
            return null;
        }

        $msgVoucher = $this->extractVoucherCodeFromText($message);
        $chosenMode = self::detectPaymentModeFromText($message);
        $wantsVoucherSwitch = !empty($msgVoucher) || (bool) preg_match(
            '/\b(dung ma|su dung ma|ap dung ma|ap ma|chon ma|them ma|co ma|ma uu dai|ma giam|giam gia|voucher|uu dai)\b/i',
            $unaccented
        );
        $wantsPayModeSwitch = $chosenMode !== null || (bool) preg_match(
            '/\b(doi.*thanh toan|doi sang|chuyen sang|thanh toan lai|doi hinh thuc|chon lai thanh toan|doi y)\b/i',
            $unaccented
        );

        if (!$wantsVoucherSwitch && !$wantsPayModeSwitch) {
            return null;
        }

        // Không chặn câu hỏi chính sách thuần túy trừ khi khách thật sự yêu cầu đổi ý / áp mã
        $isPurePolicyQuestion = str_contains($message, '?')
            && (bool) preg_match('/\b(la gi|dieu kien|quy dinh|bao nhieu phan tram)\b/i', $unaccented)
            && !$wantsVoucherSwitch
            && $chosenMode === null;
        if ($isPurePolicyQuestion) {
            return null;
        }

        $rel = $this->releasePendingHoldByCode($activeHoldCode, 'Khách đổi ý chọn mã ưu đãi / phương thức thanh toán khác');
        if ($rel['exists'] && !$rel['released']) {
            return [
                'reply' => "Dạ đơn **{$activeHoldCode}** đã ghi nhận thanh toán rồi nên hệ thống không tự áp lại mã hoặc đổi giữa cọc 30% / thanh toán 100% được ạ. Nếu cần hỗ trợ thêm, anh/chị liên hệ Hotline **0906 123 931** nhé!",
                'trips' => [],
                'source' => 'hold-switch-paid-blocked',
            ];
        }

        if (!$rel['released'] || empty($rel['trip'])) {
            return null;
        }

        /** @var Trip $heldTrip */
        $heldTrip = $rel['trip'];
        $heldBooking = $rel['booking'];
        $heldSeats = !empty($rel['old_seats']) ? $rel['old_seats'] : (!empty($bookingState['seats']) ? (array) $bookingState['seats'] : ['A01']);
        $pickupName = $heldBooking?->pickupStop?->stop_name ?? ($memory['pickup_stop_name'] ?? null);
        $dropoffName = $heldBooking?->dropoffStop?->stop_name ?? ($memory['dropoff_stop_name'] ?? null);
        $pickupStopId = $heldBooking?->pickup_stop_id;
        $dropoffStopId = $heldBooking?->dropoff_stop_id;
        $hotlineNum = config('bus_knowledge.brand.hotline', '0906 123 931');
        $seatStr = implode(', ', $heldSeats);
        $cancelPrefix = "Dạ em đã **hủy giữ chỗ cũ (mã {$activeHoldCode})** cho ghế **{$seatStr}** để cập nhật lại ưu đãi / hình thức thanh toán giúp anh/chị rồi ạ.\n\n";

        // Nếu khách chọn rõ Cọc 30% (không dùng mã) hoặc đã nêu CẢ mã + Thanh toán đủ 100% -> xuất mã QR mới (hoặc chốt 0đ) ngay
        if (($chosenMode === 'deposit' && !$wantsVoucherSwitch) || (!empty($msgVoucher) && $chosenMode === 'full')) {
            if ($this->checkBookingAuthRequirements($user) !== null) {
                $resp = $this->buildPaymentChoiceResponse($heldTrip, $heldSeats, $user, $msgVoucher, [
                    'include_seat_map' => false,
                    'pickup_stop_name' => $pickupName,
                    'dropoff_stop_name' => $dropoffName,
                    'pickup_stop_id' => $pickupStopId,
                    'dropoff_stop_id' => $dropoffStopId,
                ]);
                $resp['reply'] = $cancelPrefix . $resp['reply'];
                $resp['cancelled_booking_code'] = $activeHoldCode;
                $resp['source'] = 'hold-switched-ask-payment';
                return $resp;
            }

            $resolvedMode = !empty($msgVoucher) ? 'full' : 'deposit';
            $res = $this->createSafeAiBooking($heldTrip, $heldSeats, [
                'name' => $user->name ?: 'Khách Hàng',
                'phone' => $user->phone,
                'email' => $user->email ?: '',
            ], $user, $this->extractDriverCustomerNotes($message, $history) ?? '', $msgVoucher, $pickupStopId, $dropoffStopId, $resolvedMode);

            if ($res['success']) {
                $qrResp = $this->buildQrSuccessResponse($res, $hotlineNum, 'hold-switched-new-qr');
                $qrResp['reply'] = $cancelPrefix . $qrResp['reply'];
                $qrResp['cancelled_booking_code'] = $activeHoldCode;
                return $qrResp;
            }
        }

        // Trường hợp đổi ý muốn dùng mã ưu đãi / chuyển sang thanh toán đủ 100% -> hiện lại bảng ưu đãi + chọn 100%/30% rõ ràng
        $askWhichVoucher = $wantsVoucherSwitch && empty($msgVoucher);
        $fareTmp = $this->computeFareBreakdown($heldTrip, $heldSeats, $user);
        $unitTmp = !empty($fareTmp['seat_fares']) ? (float) array_values($fareTmp['seat_fares'])[0] : 0.0;
        $loyTmp = $this->getUserLoyaltyAndEligibleVouchers($user, (float) $fareTmp['subtotal'], null, max(1, count($heldSeats)), $unitTmp);
        $vList = $loyTmp['vouchers'] ?? [];

        $autoCode = $msgVoucher;
        $showAskWhich = false;
        if ($askWhichVoucher) {
            if (count($vList) >= 2) {
                $showAskWhich = true;
            } elseif (count($vList) === 1) {
                $autoCode = $vList[0]['code'];
            }
        }

        $resp = $this->buildPaymentChoiceResponse($heldTrip, $heldSeats, $user, $autoCode, [
            'include_seat_map' => false,
            'ask_which_voucher' => $showAskWhich,
            'pickup_stop_name' => $pickupName,
            'dropoff_stop_name' => $dropoffName,
            'pickup_stop_id' => $pickupStopId,
            'dropoff_stop_id' => $dropoffStopId,
            'deposit_blocked_notice' => !empty($autoCode) && $chosenMode === 'deposit',
        ]);
        $resp['reply'] = $cancelPrefix . $resp['reply'];
        $resp['cancelled_booking_code'] = $activeHoldCode;
        $resp['source'] = 'hold-cancelled-for-voucher-switch';
        return $resp;
    }

    /**
     * Tìm ghế trống nằm gần nhất / ngay sát cạnh các ghế khách đang giữ hoặc đã mua.
     */
    private function findAdjacentSeatsNearExisting(array $existingSeats, array $availF1, array $availF2, int $countNeeded = 1): array
    {
        $coordOf = function (string $code): array {
            $code = strtoupper(trim($code));
            $floor = str_starts_with($code, 'B') ? 'B' : 'A';
            $num = max(1, (int) substr($code, 1));
            $cols = $floor === 'B' ? 2 : 3;
            return [
                'code' => $code,
                'floor' => $floor,
                'row' => intdiv($num - 1, $cols),
                'col' => ($num - 1) % $cols,
            ];
        };

        $existingCoords = array_map($coordOf, $existingSeats);
        $pool = array_values(array_unique(array_merge($availF1, $availF2)));
        $scored = [];
        $sameRowNeighbors = [];

        foreach ($pool as $cand) {
            $cc = $coordOf($cand);
            $bestDist = 9999;
            $isSameRowAdj = false;
            foreach ($existingCoords as $ec) {
                if ($cc['floor'] === $ec['floor']) {
                    $rowDiff = abs($cc['row'] - $ec['row']);
                    $colDiff = abs($cc['col'] - $ec['col']);
                    if ($rowDiff === 0 && $colDiff === 1) {
                        $isSameRowAdj = true;
                    }
                    $d = $rowDiff * 4 + $colDiff;
                } else {
                    $d = 50 + abs($cc['row'] - $ec['row']);
                }
                if ($d < $bestDist) {
                    $bestDist = $d;
                }
            }
            if ($isSameRowAdj) {
                $sameRowNeighbors[] = $cand;
            }
            $scored[] = ['code' => $cand, 'dist' => $bestDist];
        }

        usort($scored, fn($a, $b) => $a['dist'] <=> $b['dist']);
        $ordered = array_column($scored, 'code');

        return [
            'same_row_seats' => array_values($sameRowNeighbors),
            'recommended' => array_slice($ordered, 0, max(1, $countNeeded)),
            'alternatives' => array_slice($ordered, max(1, $countNeeded), 3),
        ];
    }

    /**
     * Xử lý thông minh khi khách muốn "đặt thêm N vé" (cả khi vé trước đã thanh toán lẫn đang giữ chỗ chưa thanh toán).
     */
    private function handleAddMoreTicketInquiry(
        Request $request,
        string $message,
        string $unaccented,
        $user,
        array $history,
        array $memory,
        array $bookingState
    ): ?array {
        $step = $bookingState['step'] ?? '';

        // 1. Đang chờ khách quyết định cho vé đặt thêm (gộp đơn / đặt riêng / chọn ghế / chuyển chuyến khác)
        if ($step === 'AWAITING_ADD_TICKET_CHOICE' && !empty($bookingState['trip_id'])) {
            $wantsOtherTrip = (bool) preg_match('/\b(chuyen khac|gio khac|ngay khac|tuyen khac|doi chuyen|doi ngay|doi gio)\b/i', $unaccented);
            if ($wantsOtherTrip) {
                return [
                    'reply' => "Dạ vâng ạ! Vậy với vé đặt thêm mới này, anh/chị muốn đi **tuyến nào, ngày nào, khung giờ nào** và **đón/trả tại đâu** ạ?",
                    'booking_state' => [],
                    'trips' => [],
                    'suggestions' => ['Cùng tuyến nhưng chuyến sau', 'Đà Nẵng đi Huế ngày mai', 'Hotline 0906 123 931'],
                    'source' => 'add-ticket-ask-other-trip',
                ];
            }

            $trip = Trip::with(['route.stops', 'bus', 'bookings.bookingSeats'])->find((int) $bookingState['trip_id']);
            if (!$trip) {
                return null;
            }

            preg_match_all('/\b([AB]\d{2})\b/i', strtoupper($message), $mExplicit);
            $explicitSeats = array_values(array_unique(array_map('strtoupper', $mExplicit[1] ?? [])));

            $wantsMerge = (bool) preg_match('/\b(gop chung|gop don|gop ve|gop ghe|gop lai|chung 1 don|chung don|\bgop\b)\b/i', $unaccented)
                && !empty($bookingState['old_booking_code']);
            $wantsSeparate = (bool) preg_match('/\b(dat rieng|giu nguyen|tao don rieng|ve rieng|rieng don|tu chon|chon luon|chot ghe|giu ghe)\b/i', $unaccented)
                || !empty($explicitSeats);

            $pickupName = $bookingState['pickup_stop_name'] ?? ($memory['pickup_stop_name'] ?? null);
            $dropoffName = $bookingState['dropoff_stop_name'] ?? ($memory['dropoff_stop_name'] ?? null);
            $pickupStopId = $bookingState['pickup_stop_id'] ?? null;
            $dropoffStopId = $bookingState['dropoff_stop_id'] ?? null;

            if ($wantsMerge) {
                $oldCode = strtoupper((string) $bookingState['old_booking_code']);
                $rel = $this->releasePendingHoldByCode($oldCode, 'Gộp chung với vé đặt thêm qua AI Chat');
                $oldSeats = !empty($rel['old_seats']) ? $rel['old_seats'] : (array) ($bookingState['old_seats'] ?? []);
                $mergedSeats = !empty($explicitSeats)
                    ? array_values(array_unique(array_merge($oldSeats, $explicitSeats)))
                    : array_values(array_unique((array) ($bookingState['merged_seats'] ?? array_merge($oldSeats, (array) ($bookingState['suggested_seats'] ?? [])))));

                $freshTrip = Trip::with(['route.stops', 'bus', 'bookings.bookingSeats'])->find($trip->id) ?: $trip;
                $occupied = \App\Services\SeatSegmentService::getAllBookedSeatsForTrip($freshTrip->id);
                $blocked = array_values(array_intersect($mergedSeats, $occupied));
                if (!empty($blocked)) {
                    $resp = [
                        'reply' => "⚠️ Rất tiếc ghế **" . implode(', ', $blocked) . "** vừa có người khác giữ trước. Em mở lại **sơ đồ giường 2 tầng** để anh/chị chọn lại đủ **" . count($mergedSeats) . " ghế** nhé!",
                        'trips' => $this->formatTripsForClient(collect([$freshTrip]), [], '', count($mergedSeats), true),
                        'booking_state' => [
                            'step' => 'VIEWING_SEAT_MAP',
                            'trip_id' => $freshTrip->id,
                            'seats' => [],
                        ],
                        'source' => 'add-ticket-merge-conflict',
                    ];
                    if (!empty($rel['released'])) {
                        $resp['cancelled_booking_code'] = $oldCode;
                    }
                    return $resp;
                }

                $choiceResp = $this->buildPaymentChoiceResponse($freshTrip, $mergedSeats, $user, null, [
                    'include_seat_map' => false,
                    'pickup_stop_name' => $pickupName,
                    'dropoff_stop_name' => $dropoffName,
                    'pickup_stop_id' => $pickupStopId,
                    'dropoff_stop_id' => $dropoffStopId,
                ]);
                if (!empty($rel['released'])) {
                    $choiceResp['cancelled_booking_code'] = $oldCode;
                    $choiceResp['reply'] = "Dạ em đã **hủy giữ chỗ tạm cũ ({$oldCode})** và gộp chung **" . count($mergedSeats) . " ghế (" . implode(', ', $mergedSeats) . ")** vào **1 đơn thanh toán duy nhất** giúp anh/chị rồi ạ.\n\n" . $choiceResp['reply'];
                }
                $choiceResp['source'] = 'add-ticket-merged-payment-choice';
                return $choiceResp;
            }

            if ($wantsSeparate) {
                $baseSeatsSkip = (array) ($bookingState['old_seats'] ?? $bookingState['base_seats'] ?? []);
                $extraSeats = !empty($explicitSeats)
                    ? array_values(array_diff($explicitSeats, $baseSeatsSkip))
                    : (array) ($bookingState['suggested_seats'] ?? $bookingState['seats'] ?? []);
                if (empty($extraSeats) && !empty($explicitSeats)) {
                    $extraSeats = $explicitSeats;
                }
                if (empty($extraSeats)) {
                    return null;
                }

                $occupied = \App\Services\SeatSegmentService::getAllBookedSeatsForTrip($trip->id);
                $blocked = array_values(array_intersect($extraSeats, $occupied));
                if (!empty($blocked)) {
                    $singleCard = $this->formatTripsForClient(collect([$trip]), [], '', count($extraSeats), true);
                    if (!empty($singleCard[0])) {
                        $singleCard[0]['show_seat_map'] = true;
                        $singleCard[0]['passenger_count'] = count($extraSeats);
                    }
                    return [
                        'reply' => "⚠️ Rất tiếc ghế **" . implode(', ', $blocked) . "** đã có khách khác đặt rồi ạ. Anh/chị chọn ghế trống khác trên **sơ đồ bên dưới** giúp em nhé!",
                        'trips' => $singleCard,
                        'booking_state' => $bookingState,
                        'source' => 'add-ticket-seat-conflict',
                    ];
                }

                $choiceResp = $this->buildPaymentChoiceResponse($trip, $extraSeats, $user, null, [
                    'include_seat_map' => false,
                    'pickup_stop_name' => $pickupName,
                    'dropoff_stop_name' => $dropoffName,
                    'pickup_stop_id' => $pickupStopId,
                    'dropoff_stop_id' => $dropoffStopId,
                ]);
                $keptCode = $bookingState['old_booking_code'] ?? ($bookingState['base_booking_code'] ?? '');
                if ($keptCode !== '') {
                    $choiceResp['reply'] = "Dạ em vẫn **giữ nguyên vé cũ {$keptCode}**, đồng thời tạo **đơn riêng** cho ghế đặt thêm **" . implode(', ', $extraSeats) . "** ạ.\n\n" . $choiceResp['reply'];
                }
                $choiceResp['source'] = 'add-ticket-separate-payment-choice';
                return $choiceResp;
            }
        }

        // 2. Phát hiện ý định mới: "tôi muốn đặt thêm 1 vé", "đặt thêm 2 vé nữa"...
        $isAddTicketIntent = (bool) preg_match('/\b(dat them|mua them|lay them|book them|them\s+\d*\s*(?:ve|ghe|cho)|them\s+(?:mot|hai|ba|bon)\s*(?:ve|ghe|cho))\b/i', $unaccented)
            && !preg_match('/\b(huy|chinh sach|hoan tien)\b/i', $unaccented);

        if (!$isAddTicketIntent) {
            return null;
        }

        $extraPax = 1;
        if (preg_match('/\b(?:them|dat|mua|lay)\s+(?:them\s+)?(\d+)\s*(?:ve|ghe|cho|nguoi)\b/i', $unaccented, $mPax)) {
            $extraPax = max(1, min(6, (int) $mPax[1]));
        } elseif (preg_match('/\bthem\s+(hai|ba|bon)\s*(?:ve|ghe|cho)\b/i', $unaccented, $mWord)) {
            $mapWord = ['hai' => 2, 'ba' => 3, 'bon' => 4];
            $extraPax = $mapWord[strtolower($mWord[1])] ?? 1;
        }

        // Nếu khách nói rõ muốn đặt thêm vé cho tuyến KHÁC hẳn (vd: "đặt thêm 1 vé đi Huế") -> để luồng tìm chuyến bình thường xử lý
        $odCheck = self::analyzeOriginDestinationContext($message);

        // Tìm đơn đặt gần nhất của khách (ưu tiên active_booking_code -> mã KT-... trong lịch sử -> đơn gần nhất của user)
        $candidateCode = strtoupper(trim((string) (
            $request->input('active_booking_code')
            ?: ($bookingState['booking_code'] ?? $bookingState['qr_data']['booking_code'] ?? '')
        )));
        if ($candidateCode === '' && !empty($history)) {
            foreach (array_reverse($history) as $h) {
                $hTxt = (string) ($h['content'] ?? $h['text'] ?? '');
                if (preg_match('/\b(KT-[A-Z0-9]{4,8})\b/i', $hTxt, $mCode)) {
                    $candidateCode = strtoupper($mCode[1]);
                    break;
                }
            }
        }

        $baseBooking = null;
        if ($candidateCode !== '') {
            $baseBooking = Booking::with(['trip.route.stops', 'trip.bus', 'pickupStop', 'dropoffStop', 'bookingSeats'])
                ->where('booking_code', $candidateCode)
                ->whereNotIn('payment_status', ['CANCELLED', 'REFUNDED'])
                ->first();
        }
        if (!$baseBooking && $user) {
            $baseBooking = Booking::with(['trip.route.stops', 'trip.bus', 'pickupStop', 'dropoffStop', 'bookingSeats'])
                ->where('user_id', $user->id)
                ->whereNotIn('payment_status', ['CANCELLED', 'REFUNDED'])
                ->whereHas('trip', fn($q) => $q->where('departure_time', '>=', Carbon::now('Asia/Ho_Chi_Minh')))
                ->orderBy('id', 'desc')
                ->first();
        }

        if (!$baseBooking || !$baseBooking->trip || Carbon::parse($baseBooking->trip->departure_time)->lt(Carbon::now('Asia/Ho_Chi_Minh'))) {
            return [
                'reply' => "Dạ em sẵn sàng hỗ trợ anh/chị đặt thêm **{$extraPax} vé** ạ! Mình muốn đặt thêm vé cho **tuyến nào, ngày nào, khung giờ nào** và **đón/trả ở đâu** ạ?",
                'booking_state' => [],
                'trips' => [],
                'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quảng Trị', 'Đà Nẵng đi Quy Nhơn'],
                'source' => 'add-ticket-no-base-booking',
            ];
        }

        if (!empty($odCheck['destination']) && !empty($baseBooking->trip->route?->destination) && mb_stripos($baseBooking->trip->route->destination, $odCheck['destination']) === false) {
            return null;
        }

        $baseTrip = $baseBooking->trip;
        $baseCode = $baseBooking->booking_code;
        $baseSeats = $baseBooking->bookingSeats->pluck('seat_number')->values()->toArray();
        if (empty($baseSeats) && !empty($bookingState['seats'])) {
            $baseSeats = array_values((array) $bookingState['seats']);
        }
        $baseSeatStr = !empty($baseSeats) ? implode(', ', $baseSeats) : 'đã chọn';
        $isPaidBase = in_array($baseBooking->payment_status, ['PAID', 'DEPOSIT_PAID', 'PARTIALLY_PAID']);

        $occupied = \App\Services\SeatSegmentService::getAllBookedSeatsForTrip($baseTrip->id);
        $f1All = ['A01', 'A02', 'A03', 'A04', 'A05', 'A06', 'A07', 'A08', 'A09', 'A10', 'A11', 'A12', 'A13', 'A14', 'A15', 'A16', 'A17', 'A18'];
        $f2All = ['B01', 'B02', 'B03', 'B04', 'B05', 'B06', 'B07', 'B08', 'B09', 'B10', 'B11', 'B12'];
        $availF1 = array_values(array_diff($f1All, $occupied));
        $availF2 = array_values(array_diff($f2All, $occupied));

        if (count($availF1) + count($availF2) < $extraPax) {
            return [
                'reply' => "Dạ rất tiếc chuyến **{$baseTrip->route?->name}** (" . Carbon::parse($baseTrip->departure_time)->format('H:i d/m/Y') . ") hiện không còn đủ **{$extraPax} ghế trống** nữa ạ. Anh/chị có muốn em kiểm tra **chuyến kế tiếp** trong ngày không ạ?",
                'trips' => [],
                'booking_state' => [],
                'suggestions' => ['Xem chuyến kế tiếp cùng ngày', 'Đặt ngày hôm sau'],
                'source' => 'add-ticket-trip-full',
            ];
        }

        $adj = $this->findAdjacentSeatsNearExisting($baseSeats, $availF1, $availF2, $extraPax);
        $recExtra = $adj['recommended'];
        $recExtraCsv = implode(', ', $recExtra);
        $sameRowCsv = implode(', ', array_slice($adj['same_row_seats'], 0, 2));
        $mergedAll = array_values(array_unique(array_merge($baseSeats, $recExtra)));
        $mergedCsv = implode(', ', $mergedAll);

        $routeName = $baseTrip->route?->name ?? 'Đà Nẵng ⇄ Miền Trung';
        $timeStr = Carbon::parse($baseTrip->departure_time)->format('H:i');
        $dateStr = Carbon::parse($baseTrip->departure_time)->format('d/m/Y');
        $pickupName = $baseBooking->pickupStop?->stop_name ?? ($memory['pickup_stop_name'] ?? null);
        $dropoffName = $baseBooking->dropoffStop?->stop_name ?? ($memory['dropoff_stop_name'] ?? null);

        $seatReason = !empty($adj['same_row_seats'])
            ? "Ghế {$recExtraCsv} nằm ngay cạnh ghế {$baseSeatStr} của vé trước, tiện ngồi chung."
            : "Các ghế sát cạnh {$baseSeatStr} đã có khách đặt trước, {$recExtraCsv} là ghế trống gần nhất cùng khu vực.";

        $singleCard = $this->formatTripsForClient(collect([$baseTrip]), $recExtra, $seatReason, $extraPax, true, false, false);
        if (!empty($singleCard[0])) {
            $singleCard[0]['show_seat_map'] = true;
            $singleCard[0]['passenger_count'] = $extraPax;
        }

        $adjNotice = !empty($adj['same_row_seats'])
            ? "🛏️ Ngay cạnh ghế **{$baseSeatStr}** hiện vẫn còn trống ghế **{$sameRowCsv}**."
            : "🛏️ Các ghế sát cạnh **{$baseSeatStr}** đã có khách đặt trước, ghế trống gần nhất cùng khu vực hiện là **{$recExtraCsv}**.";

        if ($isPaidBase) {
            $paidLabel = $baseBooking->payment_status === 'PAID' ? 'thanh toán đủ 100%' : 'thanh toán cọc 30%';
            $reply = "Dạ vé **{$baseCode}** (ghế **{$baseSeatStr}**, chuyến **{$routeName}** lúc **{$timeStr} {$dateStr}**) đã **{$paidLabel}** nên em giữ nguyên vé cũ cho anh/chị ạ.\n\n"
                . "{$adjNotice}\n\n"
                . "Anh/chị muốn **đặt thêm {$extraPax} vé** ngay trên chuyến này (chọn **{$recExtraCsv}** hoặc bấm đổi ghế trên sơ đồ bên dưới), hay muốn đặt sang **chuyến/giờ khác** ạ? *(Nếu người đi cùng có yêu cầu riêng như say xe hoặc đổi điểm đón/trả thì nhắn thêm giúp em nhé!)*";

            return [
                'reply' => $reply,
                'trips' => $singleCard,
                'booking_state' => [
                    'step' => 'AWAITING_ADD_TICKET_CHOICE',
                    'mode' => 'paid_base',
                    'base_booking_code' => $baseCode,
                    'base_seats' => $baseSeats,
                    'trip_id' => $baseTrip->id,
                    'seats' => $recExtra,
                    'suggested_seats' => $recExtra,
                    'pickup_stop_name' => $pickupName,
                    'dropoff_stop_name' => $dropoffName,
                    'pickup_stop_id' => $baseBooking->pickup_stop_id,
                    'dropoff_stop_id' => $baseBooking->dropoff_stop_id,
                ],
                'suggestions' => ["Chốt ghế {$recExtraCsv} cùng chuyến này", 'Chọn sang chuyến khác'],
                'source' => 'add-ticket-after-paid',
            ];
        }

        // Trường hợp UNPAID: Đang giữ chỗ tạm chưa thanh toán -> gợi ý GỘP CHUNG 1 đơn QR hoặc ĐẶT RIÊNG đơn mới
        $reply = "Dạ anh/chị đang **giữ chỗ tạm ghế {$baseSeatStr} (mã {$baseCode}, chưa thanh toán)** trên chuyến **{$routeName}** lúc **{$timeStr} {$dateStr}**.\n\n"
            . "{$adjNotice}\n\n"
            . "Với **{$extraPax} vé đặt thêm**, anh/chị muốn xử lý theo cách nào cho tiện ạ?\n"
            . "• **Gộp chung 1 đơn ({$mergedCsv})**: em sẽ hủy mã giữ tạm cũ để gộp chung vào **1 mã VietQR** duy nhất.\n"
            . "• **Giữ nguyên mã {$baseCode}, tạo đơn riêng** cho ghế **{$recExtraCsv}** *(hoặc chọn ghế/chuyến khác trên sơ đồ bên dưới)*.\n\n"
            . "Anh/chị chọn nhanh bên dưới hoặc bấm ghế trực tiếp trên sơ đồ nhé!";

        return [
            'reply' => $reply,
            'trips' => $singleCard,
            'booking_state' => [
                'step' => 'AWAITING_ADD_TICKET_CHOICE',
                'mode' => 'unpaid_base',
                'old_booking_code' => $baseCode,
                'old_seats' => $baseSeats,
                'trip_id' => $baseTrip->id,
                'seats' => $recExtra,
                'suggested_seats' => $recExtra,
                'merged_seats' => $mergedAll,
                'pickup_stop_name' => $pickupName,
                'dropoff_stop_name' => $dropoffName,
                'pickup_stop_id' => $baseBooking->pickup_stop_id,
                'dropoff_stop_id' => $baseBooking->dropoff_stop_id,
            ],
            'suggestions' => [
                "Gộp chung {$mergedCsv} (1 mã QR)",
                "Đặt riêng ghế {$recExtraCsv}",
                'Chọn sang chuyến khác',
            ],
            'source' => 'add-ticket-while-unpaid-hold',
        ];
    }

    /**
     * Xử lý khi khách hàng báo đã chuyển khoản qua chat: CHỈ kiểm tra trạng thái thực tế từ SePay/DB
     * theo đúng mã vé trong tin nhắn/lịch sử hoặc đơn của chính user đang đăng nhập (chống thanh toán khống).
     */
    public function handlePaymentConfirmationInquiry(Request $request, string $message, string $lower, $user, array $history): ?array
    {
        $unacc = self::stripVN($message);
        $isPaymentQuestion = (bool) preg_match('/\b(lam sao|nhu the nao|chinh sach|huy|hoan|phi|la gi|tai sao|bao nhieu|huong dan|co duoc)\b/i', $unacc)
            || str_contains($message, '?');

        $hasPaidPhrase = (bool) preg_match('/(da chuyen|chuyen khoan roi|chuyen tien roi|chuyen khoan xong|chuyen tien xong|da thanh toan|thanh toan roi|thanh toan xong|thanh toan thanh cong|chuyen thanh cong|da coc|coc roi|da ck|ck roi|da quet|quet ma roi|quet xong|tra tien roi|da tra tien)/i', $unacc)
            || (bool) preg_match('/(đã chuyển|đã thanh toán|chuyển khoản rồi|chuyến khoản rồi|đã chuyến|chuyển tiền rồi|thanh toán rồi|thanh toán thành công|chuyển thành công|đã cọc|đã ck)/ui', $lower);

        $activeBookingCode = strtoupper(trim((string) (
            $request->input('active_booking_code')
            ?: $request->input('booking_state.booking_code')
            ?: $request->input('booking_state.qr_data.booking_code')
            ?: ''
        )));
        $hasActiveHoldContext = !empty($activeBookingCode)
            || (($request->input('booking_state.step') ?? '') === 'BOOKING_CONFIRMED');

        $isBriefTransferClaim = $hasActiveHoldContext
            && !$isPaymentQuestion
            && (bool) preg_match('/\b(chuyen khoan|chuyen tien|thanh toan|ck|quet ma)\b/i', $unacc);

        $isPaidIntent = ($hasPaidPhrase && !$isPaymentQuestion) || $isBriefTransferClaim;
        if (!$isPaidIntent) {
            return null;
        }

        $booking = null;
        if (preg_match('/KT-[A-Z0-9]{4,10}/i', $message, $mCode)) {
            $booking = Booking::where('booking_code', strtoupper($mCode[0]))->first();
        }

        if (!$booking && !empty($activeBookingCode)) {
            $booking = Booking::where('booking_code', $activeBookingCode)->first();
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
            $tripIdFallback = (int) ($request->input('active_trip_id') ?: $request->input('booking_state.trip_id', 0));
            $seatFallback = array_values(array_filter(array_map(
                fn($s) => strtoupper(trim((string) $s)),
                (array) ($request->input('active_seats') ?: $request->input('booking_state.seats', []))
            )));
            if ($tripIdFallback > 0 && !empty($seatFallback)) {
                $booking = Booking::where('trip_id', $tripIdFallback)
                    ->where('payment_status', 'UNPAID')
                    ->where('created_at', '>=', Carbon::now()->subMinutes(20))
                    ->whereHas('bookingSeats', fn($sq) => $sq->whereIn('seat_number', $seatFallback))
                    ->latest('id')
                    ->first();
            }
        }

        if (!$booking) {
            return [
                'reply' => "Dạ để em kiểm tra giao dịch chuyển khoản chính xác cho mình, anh/chị vui lòng cung cấp **Mã giữ chỗ / Mã vé** (ví dụ `KT-XXXXXX`) hoặc mở lại thẻ VietQR để kiểm tra nhé! 😊",
                'suggestions' => ['Xem vé của tôi', 'Tôi muốn đặt xe', 'Hotline 0906 123 931'],
                'trips' => [],
                'source' => 'payment-lookup-need-code',
            ];
        }

        $booking->loadMissing(['trip.route', 'bookingSeats']);

        if ($booking->payment_status === 'CANCELLED') {
            $seatsCsv = $booking->bookingSeats->pluck('seat_number')->implode(', ') ?: 'cũ';
            return [
                'reply' => "Dạ mã giữ chỗ **{$booking->booking_code}** (ghế **{$seatsCsv}**) đã hết thời gian giữ 5 phút hoặc đã hủy nên ghế đã được mở lại trên hệ thống ạ. Nếu anh/chị muốn đặt lại, em kiểm tra và xuất mã VietQR mới ngay cho mình nhé!",
                'suggestions' => ['Chọn lại ghế', 'Xem sơ đồ xe', 'Hotline 0906 123 931'],
                'trips' => [],
                'source' => 'payment-hold-cancelled',
            ];
        }

        $statusRes = app(\App\Http\Controllers\TripController::class)->checkPaymentStatus(new Request(), $booking->booking_code);
        $statusData = json_decode($statusRes->getContent(), true) ?: [];

        if (!empty($statusData['is_paid'])) {
            return [
                'reply' => "Dạ hệ thống đã xác nhận nhận thanh toán thành công cho vé **{$booking->booking_code}** rồi ạ! 🎉 Vé điện tử đã kích hoạt chính thức và gửi về email của bạn. Bạn bấm bên dưới để xem trang thanh toán chi tiết nhé!",
                'booking_state' => [
                    'step' => 'PAID_COMPLETED',
                    'booking_code' => $booking->booking_code,
                ],
                'action' => [
                    'type' => 'view_payment_detail',
                    'title' => '📄 Xem Trang Thanh Toán Chi Tiết ➔',
                    'url' => "/booking/{$booking->booking_code}/payment",
                ],
                'suggestions' => ['Xem vé của tôi', 'Chính sách cọc 30%', 'Tư vấn chuyến mới'],
                'trips' => [],
                'source' => 'payment-confirmed-success',
            ];
        }

        $cleanCode = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $booking->booking_code));
        $seatsStr = $booking->bookingSeats->pluck('seat_number')->implode(', ');
        $seatLabel = $seatsStr ? " (ghế **{$seatsStr}**)" : '';
        $isFullMode = ($booking->payment_method !== 'DEPOSIT_30')
            && (
                str_contains((string) ($booking->notes ?? ''), 'Full 100%')
                || !empty($booking->voucher_code)
                || (float) ($booking->discount_amount ?? 0) > 0
                || in_array((string) $booking->payment_method, ['VIETQR', 'VOUCHER_100', 'ONLINE', 'BANK_TRANSFER'], true)
            );
        $totalAmt = (float) ($booking->total_amount ?? 0);
        $paidAmt = (float) ($booking->paid_amount ?? 0);
        if ($paidAmt > 0 && $paidAmt < $totalAmt) {
            $payNowAmount = max(0, $totalAmt - $paidAmt);
            $modeLabel = 'Phần còn lại 70%';
        } else {
            $payNowAmount = $isFullMode ? $totalAmt : (float) round($totalAmt * 0.3);
            $modeLabel = $isFullMode ? 'Thanh toán Full 100%' : 'Cọc giữ chỗ 30%';
        }
        $payNowFmt = number_format($payNowAmount, 0, ',', '.') . 'đ';

        return [
            'reply' => "Dạ em vừa kiểm tra đối soát cổng **MBBank / SePay** cho mã giữ chỗ **{$booking->booking_code}**{$seatLabel}, nhưng hiện hệ thống **chưa nhận được tiền chuyển khoản** ạ. ⏳\n\n"
                . "Anh/chị vui lòng quét **mã VietQR ở khung trên** hoặc chuyển khoản đúng thông tin sau:\n"
                . "• 🏦 **Ngân hàng:** MBBank • **Số TK:** `09025042004` (`VO TRONG HIEU`)\n"
                . "• 💰 **Số tiền ({$modeLabel}):** **{$payNowFmt}**\n"
                . "• 📝 **Nội dung bắt buộc:** **`VE{$cleanCode}`**\n\n"
                . "Ngay khi chuyển khoản thành công (sau 5–10 giây), hệ thống sẽ **tự động xác nhận và xuất vé điện tử ngay lập tức** mà không cần thao tác thêm ạ! Nếu đã chuyển đúng nội dung mà quá 2 phút chưa nhảy trạng thái, anh/chị gọi tổng đài **0906 123 931** để bên em đối soát ngay nhé.",
            'action' => [
                'type' => 'view_payment_detail',
                'title' => '📄 Xem Trang Thanh Toán Chi Tiết ➔',
                'url' => "/booking/{$booking->booking_code}/payment",
            ],
            'suggestions' => ["Kiểm tra lại vé {$booking->booking_code}", 'Hotline 0906 123 931'],
            'trips' => [],
            'source' => 'payment-pending-reminder',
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

        $bookingStateInput = (array) $request->input('booking_state', []);
        $activeTripId = (int) ($request->input('active_trip_id') ?: ($bookingStateInput['trip_id'] ?? 0));
        $activeSeats = array_values(array_unique(array_filter(array_map(
            fn($s) => strtoupper(trim((string) $s)),
            (array) ($request->input('active_seats') ?: ($bookingStateInput['seats'] ?? []))
        ))));

        $memory = $this->extractConversationMemory($history, $message, $user, $bookingStateInput);
        $paxTarget = max(1, (int) ($memory['passenger_count'] ?? ($bookingStateInput['passenger_count'] ?? 1)));

        $seats = [];
        if (preg_match_all('/\b([AB]\d{2})\b/ui', $message, $mSeats)) {
            $explicitLockSeats = array_values(array_unique(array_map('strtoupper', $mSeats[0])));
            $seats = $this->mergeAdditionalSeatsIfShort($activeSeats, $explicitLockSeats, $paxTarget, self::stripVN($message));
        }
        if (empty($seats) && !empty($activeSeats)) {
            $seats = $activeSeats;
        }
        if (empty($seats) && !empty($history)) {
            for ($i = count($history) - 1; $i >= 0; $i--) {
                $hContent = (string) ($history[$i]['content'] ?? $history[$i]['text'] ?? '');
                if (preg_match_all('/\b([AB]\d{2})\b/ui', $hContent, $mhSeats)) {
                    $allHistSeats = array_values(array_unique(array_map('strtoupper', $mhSeats[0])));
                    $seats = array_slice($allHistSeats, 0, $paxTarget);
                    break;
                }
            }
        }

        if (empty($memory['origin_explicit']) && !empty($memory['current_destination']) && $activeTripId <= 0) {
            return null;
        }
        $trip = null;
        $matchingTrips = [];

        if ($activeTripId > 0) {
            $candTrip = Trip::with(['route.stops', 'bus', 'bookings.bookingSeats'])
                ->whereIn('status', ['SCHEDULED', 'OPEN_FOR_SALE', 'READY', 'BOARDING'])
                ->where('departure_time', '>=', Carbon::now('Asia/Ho_Chi_Minh'))
                ->find($activeTripId);
            if ($candTrip) {
                $trip = $candTrip;
                $matchingTrips = $this->formatTripsForClient(collect([$candTrip]), $seats, '', max(1, (int) ($memory['passenger_count'] ?? 1)), true);
            }
        }

        if (!$trip) {
            $matchingTrips = $this->findMatchingTrips($message, $history, $memory);
            if (empty($matchingTrips) && !empty($history)) {
                for ($i = count($history) - 1; $i >= 0; $i--) {
                    $hText = (string) ($history[$i]['content'] ?? $history[$i]['text'] ?? '');
                    $hTrips = $this->findMatchingTrips($hText, $history, $memory);
                    if (!empty($hTrips)) {
                        $matchingTrips = $hTrips;
                        break;
                    }
                }
            }
            if (count($matchingTrips) > 1 && empty($memory['has_time']) && !$hasSeatCode) {
                return null;
            }
            $trip = !empty($matchingTrips) ? Trip::with(['route.stops', 'bus'])->find($matchingTrips[0]['id']) : null;
        }

        if (!$trip) {
            $seatPart = !empty($seats) ? ' **' . implode(', ', $seats) . '**' : '';
            return [
                'reply' => "Dạ mỗi **tuyến đường, ngày chạy, khung giờ** và **dòng xe** *(Limousine 22 Phòng Cung Điện hay xe 34–36 Giường)* đều có sơ đồ ghế trống và giá vé khác nhau ạ — nên em chưa biết anh/chị muốn chốt ghế{$seatPart} cho chuyến nào.\n\nAnh/chị cho em biết **điểm xuất phát, điểm đến và ngày đi** *(kèm khung giờ nếu có)* để em tìm đúng chuyến và kiểm tra ghế trống giúp mình nhé! 😊",
                'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quảng Trị', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%'],
            ];
        }

        if (empty($seats)) {
            $seats = !empty($matchingTrips[0]['recommended_seats'])
                ? $matchingTrips[0]['recommended_seats']
                : (!empty($matchingTrips[0]['vacant_seats']) ? [$matchingTrips[0]['vacant_seats'][0]] : ['A04']);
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

        $curBookingState = (array) $request->input('booking_state', []);
        $curStep = (string) ($curBookingState['step'] ?? '');

        // Chặn chốt thiếu ghế khi đi >= 2 người mà mới chọn ít hơn số người (giữ lại ghế đã chọn & hỏi chọn thêm ghế cho người còn lại)
        $shortLockGuard = $this->buildInsufficientSeatsGuardResponse($trip, $seats, $paxTarget, $memory, $message);
        if ($shortLockGuard !== null) {
            return $shortLockGuard;
        }
        $pendingConfirmSeats = array_values((array) ($curBookingState['pending_seats'] ?? []));
        $hasSayXeMem = !empty($memory['has_motion_sickness']);
        $choseFloor2Seats = collect($seats)->contains(fn($s) => str_starts_with(strtoupper((string) $s), 'B'));
        $isExplicitOverridePhrase = (bool) preg_match('/\b(xac nhan|cu chot|van chot|van muon|cu doi|van doi|doi luon|khong sao|chap nhan)\b/i', self::stripVN($message))
            || ($curStep === 'AWAITING_SEAT_CHANGE_CONFIRM' && !empty($pendingConfirmSeats) && $pendingConfirmSeats === $seats);

        // Nếu có người say xe nhưng khách tự tích chọn / chốt ghế Tầng 2 (Bxx) -> hỏi xác nhận lại 1 lần nữa trước khi chốt / đăng nhập giữ chỗ
        if ($hasSayXeMem && $choseFloor2Seats && !$isExplicitOverridePhrase && !preg_match('/\b(tai sao|vi sao|co nen)\b/i', self::stripVN($message))) {
            $whoLabel = (!empty($memory['companion_motion_sickness']) && empty($memory['self_motion_sickness']))
                ? (($memory['companion_label'] ?? 'bạn của anh/chị') . ' bị say xe')
                : 'có người bị say xe';
            $warnCard = $this->formatTripsForClient(collect([$trip]), $seats, '', max(1, count($seats)), true);
            if (!empty($warnCard[0])) {
                $warnCard[0]['show_seat_map'] = true;
                $warnCard[0]['recommended_seats'] = $seats;
            }
            return [
                'reply' => "⚠️ **Xác nhận lại chọn ghế Tầng 2 ({$seatStr}):**\n"
                    . "Trước đó anh/chị có báo **{$whoLabel}**. Cả Tầng 1 và Tầng 2 đều có rèm che riêng tư 100%, nhưng ghế **Tầng 2** nằm tầng trên nên sẽ **rung lắc và dễ say xe hơn Tầng 1** ạ.\n\n"
                    . "Nếu anh/chị vẫn muốn chốt **" . count($seats) . " ghế ({$seatStr})** này, hãy bấm nút **✓ Xác nhận chốt {$seatStr}** bên dưới (hoặc chọn lại ghế Tầng 1 ngay trên sơ đồ) để em giữ ghế cho mình nhé!",
                'trips' => $warnCard,
                'booking_state' => [
                    'step' => 'AWAITING_SEAT_CHANGE_CONFIRM',
                    'trip_id' => $trip->id,
                    'pending_seats' => $seats,
                    'seats' => $seats,
                    'floor2_ms_confirm_asked' => true,
                    'route_name' => $routeName,
                    'time_str' => $timeStr,
                    'pickup_stop_name' => $memory['pickup_stop_name'] ?? ($curBookingState['pickup_stop_name'] ?? null),
                    'dropoff_stop_name' => $memory['dropoff_stop_name'] ?? ($curBookingState['dropoff_stop_name'] ?? null),
                ],
                'suggestions' => [
                    "Xác nhận chốt ghế {$seatStr}",
                    'Đổi sang Tầng 1 cho êm',
                ],
                'source' => 'floor2-motion-sickness-confirm',
            ];
        }

        $authIssue = $this->checkBookingAuthRequirements($user);
        if ($authIssue !== null) {
            return $this->buildAuthGateResponse($authIssue['mode'], [
                'step' => 'AWAITING_PAYMENT_OPTION',
                'trip_id' => $trip->id,
                'seats' => $seats,
                'payment_mode' => self::detectPaymentModeFromText($message),
                'voucher_code' => $this->extractVoucherCodeFromText($message),
                'pickup_stop_name' => $memory['pickup_stop_name'] ?? null,
                'dropoff_stop_name' => $memory['dropoff_stop_name'] ?? null,
                'route_name' => $routeName,
                'time_str' => $timeStr,
                'resume_message' => $message,
            ], 'instant-seat-lock-auth-required');
        }

        $paymentOption = self::detectPaymentModeFromText($message);
        $mentionedVoucher = $this->extractVoucherCodeFromText($message);
        if ($paymentOption === null) {
            return $this->buildPaymentChoiceResponse($trip, $seats, $user, $mentionedVoucher, [
                'include_seat_map' => false,
                'pickup_stop_name' => $memory['pickup_stop_name'] ?? null,
                'dropoff_stop_name' => $memory['dropoff_stop_name'] ?? null,
                'care_note_summary' => $this->buildPreferenceRecallSummary($memory),
                'seat_advice' => $this->buildSeatAdvice(
                    $seats,
                    max(1, count($seats)),
                    !empty($memory['has_motion_sickness']),
                    !empty($memory['is_baby']),
                    !empty($memory['is_elderly'])
                ),
            ]);
        }

        $phoneToUse = $user->phone;

        $resolvedPayOption = !empty($mentionedVoucher) ? 'full' : $paymentOption;
        $stopIds = $this->resolveStopIdsForTrip($trip, $memory['pickup_stop_name'] ?? null, $memory['dropoff_stop_name'] ?? null);
        $driverNote = $this->extractDriverCustomerNotes($message, $history) ?? '';
        $res = $this->createSafeAiBooking($trip, $seats, [
            'name' => $user?->name ?: ($extractedName ?: 'Khách Hàng'),
            'phone' => $phoneToUse,
            'email' => $user?->email ?: ($extractedEmail ?: ''),
        ], $user, $driverNote, $mentionedVoucher, $stopIds['pickup_stop_id'], $stopIds['dropoff_stop_id'], $resolvedPayOption);

        if (!$res['success']) {
            return [
                'reply' => "⚠️ " . $res['message'],
                'suggestions' => !empty($res['available_seats']) ? ["Chốt ghế {$res['available_seats'][0]}", 'Xem chuyến khác'] : ['Xem chuyến khác'],
                'trips' => $matchingTrips,
                'source' => 'seat-conflict'
            ];
        }

        return $this->buildQrSuccessResponse($res, config('bus_knowledge.brand.hotline', '0906 123 931'), 'instant-seat-lock');
    }

    /**
     * Khung mẫu tư vấn đặt vé (chỉ hiện ở lượt đầu khi khách chưa cung cấp thông tin chuyến hoặc chủ động yêu cầu mở bảng).
     */
    public function handleConsultationFormInquiry(string $message, string $lower, $user, array $history = [], array $memory = [], array $matchingTrips = []): ?array
    {
        $unaccented = self::stripVN($message);

        // Tuyệt đối KHÔNG ngắt ngang khi khách đang chat dở, đã nêu điểm đi/đến/ngày/giờ hoặc đã có chuyến phù hợp
        $wantsFormExplicitly = (bool) preg_match('/\b(mo form|bieu mau|bang chon|mo bang tu van|form dat ve)\b/i', $unaccented);
        $hasConversationContext = count($history) > 1
            || !empty($memory['current_destination'])
            || !empty($memory['origin_explicit'])
            || !empty($memory['has_date'])
            || !empty($memory['has_pickup_dropoff'])
            || !empty($matchingTrips);

        if (!$wantsFormExplicitly && $hasConversationContext) {
            return null;
        }

        $isBookingHelp = $wantsFormExplicitly
            || (bool) preg_match('/(ho tro dat|dat ve|dat xe|muon dat|mua ve|tim ve|tim xe|bat xe|book xe|tu van dat|chon ghe giup|lay ve|muon di|cho toi dat)/i', $unaccented)
            || (bool) preg_match('/(hỗ trợ đặt|đặt vé|đặt xe|muốn đặt|mua vé|tìm vé|tìm xe|bắt xe|book xe|tư vấn đặt|chọn ghế giúp|lấy vé|muốn đi|cho tôi đặt)/ui', $lower);

        if (!$isBookingHelp) {
            return null;
        }

        $dtParsed = self::parseVietnameseDateAndTime($message);
        $hasDetailedCondition = (bool) preg_match('/(say|chong mat|gia|lon tuoi|ba|ong|em be|tre|ngu say|cap doi|2 nguoi|3 nguoi|4 nguoi|chan dai|1m7|1m8)/i', $unaccented);

        if (!$wantsFormExplicitly && ($hasDetailedCondition || $dtParsed['has_date'] || $dtParsed['has_time'])) {
            return null;
        }

        return [
            'reply' => "Dạ em sẵn sàng hỗ trợ đặt vé xe **Nhà xe Kiến Trúc KTD** cho mình ạ! 🚌 Để em kiểm tra đúng chuyến và giữ ghế chuẩn nhất, anh/chị nhắn giúp em các thông tin sau nhé:\n\n"
                . "• **Đi từ đâu đến đâu:** (VD: Đà Nẵng ➔ Huế, Quảng Trị, Quảng Bình, Quy Nhơn, Buôn Ma Thuột...)\n"
                . "• **Ngày đi & khung giờ:** (hôm nay, ngày mai... buổi sáng/chiều/tối hoặc giờ cụ thể)\n"
                . "• **Đi mấy người** & **điểm đón / điểm trả** mong muốn\n"
                . "• **Lưu ý riêng:** nếu bạn có bị say xe, đi cùng trẻ nhỏ, người lớn tuổi, cần yên tĩnh... để em có thể phân tích và sắp xếp vị trí giường phù hợp nhất với nhu cầu của anh/chị.",
            'suggestions' => ['Đà Nẵng đi Huế ngày mai', 'Đà Nẵng đi Quảng Trị ngày mai', 'Đà Nẵng đi Quy Nhơn'],
            'trips' => [],
            'source' => 'consultation-chat-prompt'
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
            $payMode = (($bookingState['payment_mode'] ?? '') === 'full') ? 'full' : 'deposit';
            $res = $this->createSafeAiBooking($trip, $seats, [
                'name' => $name,
                'phone' => $phone,
                'email' => $email,
            ], $user, $driverNote, null, null, null, $payMode);

            if (!$res['success']) {
                return [
                    'reply' => "⚠️ " . $res['message'],
                    'suggestions' => !empty($res['available_seats']) ? ["Chọn ghế {$res['available_seats'][0]}", 'Xem chuyến khác'] : ['Xem chuyến khác'],
                ];
            }

            return $this->buildQrSuccessResponse($res, config('bus_knowledge.brand.hotline', '0906 123 931'), 'otp-verified-booking');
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

            $hasExplicitGuestClaim = (bool) preg_match('/(chưa có tài khoản|chưa đăng ký|chưa đăng nhập|khách mới)/ui', $lower);
            $authIssueConv = $hasExplicitGuestClaim
                ? ['mode' => 'auth_required']
                : $this->checkBookingAuthRequirements($user);
            if ($authIssueConv !== null) {
                return $this->buildAuthGateResponse($authIssueConv['mode'], [
                    'step' => 'AWAITING_PAYMENT_OPTION',
                    'trip_id' => $trip->id,
                    'seats' => $seats,
                    'route_name' => $routeName,
                    'time_str' => $timeStr,
                ], 'conversational-booking-auth-gate');
            }

            $driverNote = $bookingState['driver_note'] ?? ($this->extractDriverCustomerNotes($message, (array) $request->input('history', [])) ?? '');
            $res = $this->createSafeAiBooking($trip, $seats, [
                'name' => $user->name ?: 'Khách Hàng',
                'phone' => $user->phone,
                'email' => $user->email,
            ], $user, $driverNote);

            if (!$res['success']) {
                return [
                    'reply' => "⚠️ " . $res['message'],
                    'suggestions' => !empty($res['available_seats']) ? ["Đặt ghế {$res['available_seats'][0]}", 'Xem chuyến khác'] : ['Xem chuyến khác'],
                ];
            }

            return $this->buildQrSuccessResponse($res, config('bus_knowledge.brand.hotline', '0906 123 931'), 'conversational-booking-agent');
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

        // ==================== 1.1. HÀNG CẤM, CHẤT CẤM & HÀNH VI PHẠM PHÁP (TUYỆT ĐỐI TỪ CHỐI TRƯỚC KHI CHECK HÀNH LÝ) ====================
        if (preg_match('/(ma túy|ma tuy|cần sa|can sa|thuốc lắc|thuoc lac|hàng đá|hang da|heroin|ketamine|bóng cười|bong cuoi|chất cấm|chat cam|chất kích thích|ma túy đá|chơi đồ|chơi ma túy|hút thuốc|vape|thuốc lá điện tử|vũ khí|vu khi|súng đạn|pháo nổ|phao no|thuốc nổ|thuoc no|chất nổ|bom mìn|dao kiếm|hàng lậu)/ui', $lower . ' ' . $unaccented)) {
            return [
                'reply' => "⛔ **Tuyệt đối KHÔNG ĐƯỢC PHÉP ạ!**\n\n"
                    . "Nhà xe Kiến Trúc Đà Nẵng chấp hành nghiêm chỉnh **Luật Phòng, chống ma túy**, **Bộ luật Hình sự Việt Nam** và **Nghị định 168/2024/NĐ-CP** của Chính phủ:\n"
                    . "• **Nghiêm cấm tuyệt đối** hành vi tàng trữ, sử dụng hoặc bỏ **ma túy, chất cấm, vũ khí, vật liệu cháy nổ** trong hành lý cá nhân, khoang hầm xe hay trên khoang giường nằm.\n"
                    . "• **Không hút thuốc lá / thuốc lá điện tử (vape)** trên toàn bộ xe giường nằm máy lạnh.\n"
                    . "• Nếu phát hiện vi phạm, nhà xe sẽ từ chối phục vụ ngay lập tức và phối hợp bàn giao cơ quan Công an xử lý theo đúng quy định pháp luật.",
                'suggestions' => ['Quy định hành lý hợp lệ', 'Các tuyến xe đang chạy', 'Hotline 0906 123 931'],
                'trips' => [],
                'source' => 'prohibited-safety-guard',
            ];
        }

        // ==================== 1.2. CHÀO HỎI NHANH ====================
        if (preg_match('/^(xin\s*chao|chao|hello|hi|hey|alo)\b/i', $unaccented) || in_array($unaccented, ['xin chao', 'xin chao ban', 'chao', 'chao ban', 'chao em', 'chao anh', 'chao chi', 'hello', 'hi', 'alo'])) {
            $nameStr = $user ? " bạn **{$user->name}**" : " bạn";
            return [
                'reply' => "Dạ em chào{$nameStr} ạ! Em là **Trợ Lý AI Nhà xe Kiến Trúc KTD**. Em có thể hỗ trợ gì cho chuyến đi hôm nay của mình ạ? 😊",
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
        if (preg_match('/(bạn là ai|em là ai|trợ lý là ai|ai đó|linh vật|mascot|kiến trúc dau|kiến trúc ktd)/ui', $lower)) {
            return [
                'reply' => "Dạ em là **Trợ Lý AI Nhà xe Kiến Trúc KTD** — Trợ lý AI đồng hành thông minh của Nhà xe Kiến Trúc KTD đây ạ! Em có thể giúp bạn tra cứu chuyến xe, chọn giường chống say xe và đặt vé nhanh ngay tại đây nhé! 🚌✨",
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

        // ==================== 1.4. ĐĂNG NHẬP / TẠO TÀI KHOẢN / LIÊN KẾT SĐT & GMAIL QUA OTP THẬT ====================
        if (preg_match('/(đăng nhập|đăng ký|tạo tài khoản|mở đăng nhập|vào tài khoản|google login|đăng nhập google|đăng nhập cho tôi|tạo tài khoản cho tôi|chưa có tài khoản|muốn đăng ký|liên kết sđt|liên kết sdt|liên kết gmail|liên kết email)/u', $lower) && !str_contains($lower, 'admin')) {
            $mode = 'auth_required';
            if ($user) {
                $issue = $this->checkBookingAuthRequirements($user);
                if (str_contains($lower, 'sđt') || str_contains($lower, 'sdt') || str_contains($lower, 'điện thoại')) {
                    $mode = 'link_phone';
                } elseif (str_contains($lower, 'gmail') || str_contains($lower, 'email')) {
                    $mode = 'link_email';
                } elseif ($issue !== null) {
                    $mode = $issue['mode'];
                } else {
                    return [
                        'reply' => "Dạ tài khoản **{$user->name}** đã đăng nhập và xác thực đầy đủ **SĐT (`{$user->phone}`)** lẫn **Gmail (`{$user->email}`)** rồi ạ! Anh/chị chỉ cần chọn chuyến & ghế để đặt vé ngay thôi ạ. 😊",
                        'suggestions' => ['Tôi muốn đặt vé', 'Xem vé của tôi', 'Ưu đãi của tôi'],
                    ];
                }
            }
            return $this->buildAuthGateResponse($mode, null, 'knowledge-auth-gate');
        }

        // ==================== 1.5. ĐẶT VÉ KÈM THỂ TRẠNG: TƯ VẤN SÚC TÍCH, DỄ ĐỌC TRÊN MOBILE ====================
        $memCtx = $context['_memory'] ?? [];
        $isSayXeQ = !empty($memCtx['has_motion_sickness']);
        $isRiengTuQ = !empty($memCtx['is_rieng_tu']) || (bool) preg_match('/(riêng tư|rèm|kín|không gian riêng|phòng riêng|kín đáo|rèm che|khép kín|tầng 2)/u', $lower);
        $isNgamCanhQ = (bool) preg_match('/(ngắm cảnh|ngắm đường|ngắm biển|view đẹp|cửa sổ|phong cảnh|panorama)/u', $lower);
        $isElderlyQ = (bool) preg_match('/(người già|lớn tuổi|cao tuổi|ông bà|ba mẹ|mẹ già|đau lưng|thoát vị|chân yếu)/u', $lower);
        $isBabyQ = (bool) preg_match('/(em bé|trẻ em|trẻ nhỏ|con nhỏ|sơ sinh|bế con|pha sữa)/u', $lower);
        $isTallQ = (bool) preg_match('/(chân dài|1m7|1m8|1m85|1m9|cao lớn|đụng đầu)/u', $lower);
        $isQuietQ = (bool) preg_match('/(khó ngủ|mất ngủ|yên tĩnh|sợ ồn|ánh sáng|ngủ say)/u', $lower);
        $isLuggageQ = (bool) preg_match('/(nhiều đồ|vali|hành lý|cồng kềnh)/u', $lower);
        $isPregnantQ = (bool) preg_match('/(mang thai|có thai|có bầu|bà bầu|thai phụ|mới mổ)/u', $lower);
        $isBusinessQ = (bool) preg_match('/(công tác|làm việc|sạc laptop|deadline)/u', $lower);

        $hasPassengerCountQ = (bool) preg_match('/(2 người|hai người|2 vé|hai vé|cặp đôi|vợ chồng|bạn gái|bạn trai|bạn tôi|bạn của tôi|bạn mình|3 người|ba người|4 người|bốn người|5 người|6 người)/u', $lower);

        if (($isSayXeQ || $isRiengTuQ || $isNgamCanhQ || $isElderlyQ || $isBabyQ || $isTallQ || $isQuietQ || $isPregnantQ || $isBusinessQ || $hasPassengerCountQ) && !empty($matchingTrips)) {
            $firstTrip = $matchingTrips[0];
            $recSeats = $firstTrip['recommended_seats'] ?? [];
            $seatsStr = implode(', ', $recSeats);
            $whoSayXeLbl = (!empty($memCtx['companion_motion_sickness']) && empty($memCtx['self_motion_sickness']))
                ? (($memCtx['companion_label'] ?? 'bạn của anh/chị') . ' bị say xe')
                : 'bạn bị say xe';

            if ($isSayXeQ && $isRiengTuQ && empty($memCtx['explicit_floor1']) && empty($memCtx['explicit_floor2']) && empty($memCtx['is_insisting_rieng_tu'])) {
                if (!empty($matchingTrips[0])) {
                    $matchingTrips[0]['show_seat_map'] = true;
                    $matchingTrips[0]['recommended_seats'] = [];
                    $matchingTrips[0]['no_preselect'] = true;
                }
                return [
                    'reply' => "Dạ em đã cập nhật đúng số lượng **" . ($firstTrip['passenger_count'] ?? 2) . " vé** và ghi nhận **{$whoSayXeLbl}** ạ. **Cả Tầng 1 và Tầng 2 đều có rèm che riêng tư 100%** để mình chọn:\n\n"
                        . "• **Tầng 1 (Dãy A — {$firstTrip['price_formatted']}):** Vẫn có **rèm che riêng tư 100%**, đồng thời sàn thấp sát trọng tâm xe nên **giảm rung chấn 98% cực êm** cho người say xe.\n"
                        . "• **Tầng 2 (Dãy B — {$firstTrip['floor2_price_formatted']}):** Có **rèm che riêng tư 100%** & giá tiết kiệm hơn, nhưng nằm tầng trên nên sẽ **rung lắc & dễ say xe hơn Tầng 1**.\n\n"
                        . "Anh/chị muốn ưu tiên chọn **Tầng 1** (êm nhất cho người say xe, vẫn có rèm che) hay **Tầng 2**, hoặc bấm chọn trực tiếp trên **sơ đồ 2 tầng** bên dưới để em tư vấn chi tiết nhé?",
                    'suggestions' => ['Chọn Tầng 1 cho êm', 'Chọn Tầng 2 có rèm', 'Tư vấn thêm'],
                    'trips' => $matchingTrips,
                    'source' => 'ai-seat-dilemma-consult',
                ];
            }

            if (empty($recSeats)) {
                $recSeats = ['A04'];
                $seatsStr = 'A04';
            }

            $notes = [];
            if ($isSayXeQ && $isNgamCanhQ) {
                $notes[] = "• 👁️ **Say xe & Ngắm cảnh:** Em chọn giường **Tầng 1 sát cửa sổ ({$seatsStr})** vừa ngắm cảnh thoáng, vừa giảm ~85% xóc say xe.";
            } elseif ($isSayXeQ) {
                $notes[] = "• 🤢 **Chống say xe ({$whoSayXeLbl}):** Chọn giường **Tầng 1 dãy giữa ({$seatsStr})** tại tâm trọng lực, giảm 98% rung lắc.";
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
                $notes[] = "• 🌙 **Yên tĩnh / Công tác:** Đèn đọc sách dịu mắt, sạc điện thoại và Wifi 5G suốt tuyến.";
            }
            if ($isLuggageQ) {
                $notes[] = "• 🧳 **Hành lý:** Vali/hành lý lớn để ở **khoang hầm riêng dưới gầm xe** (miễn phí 20kg, trên 20kg liên hệ Hotline 0906 123 931) nên không ảnh hưởng việc chọn Tầng 1 hay Tầng 2.";
            }
            if ($hasPassengerCountQ) {
                $notes[] = "• 👥 **Xếp chỗ theo đoàn:** Đã gom cụm giường **[{$seatsStr}]** liền kề cạnh nhau trên sơ đồ.";
            }

            $adviceBody = implode("\n", array_slice($notes, 0, 4));
            if (!empty($matchingTrips[0])) {
                $matchingTrips[0]['show_seat_map'] = true;
            }
            $reply = "Dạ em gợi ý vị trí phù hợp **[{$seatsStr}]** trên chuyến **{$firstTrip['route_name']}** ({$firstTrip['time_str']} ngày {$firstTrip['date_str']}):\n\n"
                . $adviceBody . "\n\n"
                . "👉 Anh/chị có thể bấm **'⚡ Giữ Ghế Này (5 Phút)'** hoặc **tự bấm chọn/đổi ghế khác ngay trên sơ đồ 2 tầng bên dưới** nhé! 😊";

            return [
                'reply' => $reply,
                'suggestions' => [
                    "Chốt ghế {$seatsStr} cho tôi",
                    "Chính sách cọc 30%",
                    "Đổi chuyến giờ khác",
                    "Hotline 0906 123 931"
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
                $points = number_format($user->reward_points ?? 0);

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
                'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Quản lý vé của tôi', 'Hotline 0906 123 931']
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
                    "Quý khách vui lòng liên hệ trước qua hotline **0906 123 931** khi đặt vé để nhà xe bố trí vị trí khoang hầm thông thoáng nhất cho bé cưng nhé!",
                'suggestions' => ['Hotline 0906 123 931', 'Quy định hành lý 20kg', 'Đà Nẵng đi Huế', 'Chính sách cọc 30%']
            ];
        }

        // ==================== 11.3. QUÊN ĐỒ, THẤT LẠC HÀNH LÝ TRÊN XE ====================
        if (preg_match('/(quên đồ|để quên|rơi đồ|mất đồ|thất lạc|bỏ quên|quên điện thoại|quên ví|quên balo|quên hành lý|rơi ví|rơi điện thoại)/u', $lower)) {
            return [
                'reply' => "Dạ nếu bạn vừa để quên đồ đạc hoặc hành lý trên xe, bạn hãy **bình tĩnh và gọi ngay hotline khẩn cấp: 0906 123 931** (hoặc số điện thoại của Bác tài ghi trên vé/tin nhắn) nhé! 📞\n\n" .
                    "Bạn vui lòng cung cấp nhanh các thông tin sau:\n" .
                    "1. 🎫 **Mã vé (#KT-...)** hoặc Số điện thoại đặt vé.\n" .
                    "2. 🚌 **Tuyến xe và giờ khởi hành** bạn vừa đi.\n" .
                    "3. 💺 **Số giường và vị trí** bạn nghi ngờ để quên đồ.\n" .
                    "4. 📦 **Đặc điểm nhận dạng món đồ** (màu sắc, loại đồ, túi xách...).\n\n" .
                    "Bác tài và Phụ xe sẽ kiểm tra ngay lập tức tại vị trí giường nằm và bảo quản cẩn thận để gửi lại bạn tại Văn phòng bến xe gần nhất ạ!",
                'suggestions' => ['Hotline 0906 123 931', 'Xem vé của tôi', 'Văn phòng nhà xe', 'Chính sách cọc 30%']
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
                'reply' => "Dạ hiện tại Nhà xe Kiến Trúc **chưa có dịch vụ xe trung chuyển đón/trả tận nơi tại nhà** ạ. 🙏\n\n" .
                    "• 📍 **Tại Đà Nẵng:** Anh/chị vui lòng ra đón trực tiếp tại **Bến xe Trung tâm Đà Nẵng** (Quầy vé 14, 185 Tôn Đức Thắng) hoặc các trạm đón cố định theo từng tuyến (như Trạm Ngã tư Nguyễn Sinh Sắc - Hoàng Thị Loan, Trạm Hòa Cầm, Văn phòng 566 Núi Thành).\n" .
                    "• 🏁 **Tại các tỉnh đến (Huế, Quảng Trị, Quảng Bình, Quy Nhơn, Buôn Ma Thuột):** Xe trả khách đúng tại các trạm dừng cố định dọc tuyến và Bến xe trung tâm tỉnh theo vé đã đặt ạ!",
                'suggestions' => ['Hotline 0906 123 931', 'Đà Nẵng đi Huế', 'Đà Nẵng đi Quảng Trị', 'Đà Nẵng đi Quy Nhơn']
            ];
        }

        // ==================== 11.6. KHÔNG NHẬN GỬI / CHỞ XE MÁY BẰNG XE KHÁCH (LUẬT PCCC & NĐ 168/2024) ====================
        if (preg_match('/(gửi xe máy|chở xe máy|cước xe máy|gửi xe số|gửi xe ga|bọc xốp xe máy|vận chuyển xe máy|gửi mô tô|gửi xe theo xe|cho thuê xe máy|có xe máy không)/u', $lower)) {
            return [
                'reply' => "Dạ rất tiếc Nhà xe Kiến Trúc **KHÔNG nhận gửi hoặc chở xe máy bằng xe khách/xe bus** (và không cho thuê xe máy) ạ. 🚫🏍️\n\n" .
                    "• ⚖️ **Lý do theo quy định pháp luật Việt Nam (Bộ Công an / Nghị định 168/2024/NĐ-CP áp dụng từ 01/01/2025):**\n" .
                    "  - Xe máy chứa **xăng dầu là chất dễ cháy, nổ**; việc mang hoặc chở xe máy, hàng nguy hiểm/dễ cháy nổ trái quy định trên ô tô chở khách bị nghiêm cấm để đảm bảo an toàn tính mạng hành khách và phòng chống cháy nổ.\n" .
                    "  - Theo **Điểm a Khoản 2 Điều 33 Nghị định 168/2024/NĐ-CP**, hành khách mang chất dễ cháy, nổ lên xe chở khách có thể bị phạt **1.000.000đ – 2.000.000đ** và **tịch thu tang vật**.\n" .
                    "  - Đối với lái xe/nhà xe, để hàng hóa trong khoang hành khách phạt **600.000đ – 800.000đ** (**Điểm đ Khoản 3 Điều 20**), còn chở hàng dễ cháy, nổ trái quy định phạt **3.000.000đ – 5.000.000đ** và **trừ 2 điểm GPLX** (**Khoản 6 Điều 20**).\n\n" .
                    "• 🧳 **Quy định hành lý cá nhân:** Quý khách được mang **miễn phí tối đa 20kg hành lý** thông thường (không chứa chất dễ cháy nổ). Nếu hành lý vượt quá 20kg, vui lòng liên hệ **Hotline 0906 123 931** để được hỗ trợ tư vấn cụ thể ạ!",
                'suggestions' => ['Quy định hành lý 20kg', 'Hotline 0906 123 931', 'Đặt vé đi Huế', 'Đặt vé đi Quảng Trị']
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
                    "Nếu sau 48h bạn chưa nhận được tiền hoàn, bạn có thể gọi hotline **0906 123 931** để kế toán hỗ trợ kiểm tra lệnh chuyển tiền ngay lập tức nhé!",
                'suggestions' => ['Vào Quản Lý Vé', 'Hotline 0906 123 931', 'Chính sách cọc 30%', 'Đà Nẵng đi Huế']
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
                    "Nếu bạn cần đặt vé xe xuất phát từ Bến xe Trung tâm Đà Nẵng đi các tỉnh, cứ nhắn em hỗ trợ nhé!",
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

        // ==================== 12.0. TƯ VẤN GÓI HỘI VIÊN ƯU ĐÃI (ECO / PRO / ULTRA) ====================
        if (preg_match('/(gói hội viên|hội viên|nâng cấp gói|mua gói|gói ưu đãi|gói eco|gói pro|gói ultra|\beco20\b|\bpro30\b|\bultra40\b|\bultra\b)/ui', $lower)) {
            $currentPlanTxt = '';
            if ($user) {
                $planUpper = strtoupper((string) ($user->membership_plan ?? ''));
                $planExp = !empty($user->membership_expires_at) ? ' (hạn đến ' . Carbon::parse($user->membership_expires_at)->format('d/m/Y') . ')' : '';
                if (!in_array($planUpper, ['', 'CANCELLED', 'STANDARD', 'THUONG'], true)) {
                    $currentPlanTxt = "\n📌 *Tài khoản **{$user->name}** hiện đang dùng gói **{$planUpper}**{$planExp}. Nếu muốn đổi sang gói khác, anh/chị cần hủy gói hiện tại trong mục **Gói Hội Viên** trước khi đăng ký gói mới ạ.*\n";
                }
            }
            return [
                'reply' => "👑 **HỆ THỐNG 3 GÓI HỘI VIÊN ƯU ĐÃI TRÊN WEBSITE NHAXEKIENTRUC:**\n"
                    . $currentPlanTxt . "\n"
                    . "1. **Gói ECO (-20% • Thời hạn 6 tháng / 180 ngày):**\n"
                    . "   • Giá gói: **199.000đ** *(Sinh viên trợ giá chỉ **49.000đ** — tiết kiệm 75%)*.\n"
                    . "   • Quyền lợi: **Giảm 20%** giá vé mỗi chuyến (mã `ECO20`), miễn phí 20kg hành lý, tích **1.2x điểm thưởng**.\n\n"
                    . "2. **Gói PRO / Sinh Viên PRO (-30% • Thời hạn 1 năm / 365 ngày):**\n"
                    . "   • Giá gói: **349.000đ/năm** với khách thường | **TẶNG MIỄN PHÍ 0đ suốt 1 năm** khi sinh viên đăng ký tài khoản mới bằng email `.edu.vn` *(SV mua lại sau khi hủy gói: **149.000đ/năm**)*.\n"
                    . "   • Quyền lợi: **Giảm 30%** toàn bộ vé xe suốt 365 ngày (mã `PRO30` / `SINHVIEN30`), ưu tiên giữ chỗ, miễn phí 20kg hành lý, tích **1.5x điểm thưởng**.\n\n"
                    . "3. **Gói ULTRA VIP (-40% • Thời hạn 1 năm / 365 ngày — Khuyên dùng nhất):**\n"
                    . "   • Giá gói: **599.000đ/năm** *(Sinh viên trợ giá chỉ **239.000đ/năm** — tiết kiệm 360K)*.\n"
                    . "   • Quyền lợi: **Giảm 40%** mọi chuyến xe (mã `ULTRA40`), **ưu tiên chọn chỗ VIP tầng 1**, **đổi/hoàn vé miễn phí 100%**.\n\n"
                    . "Anh/chị bấm vào mục **Gói Hội Viên** trên thanh menu website để kích hoạt hoặc thanh toán qua VietQR MBBank chỉ trong 3 giây nhé!",
                'suggestions' => ['Ưu đãi sinh viên 1 năm 30%', 'Ưu đãi khách hàng mới', 'Tôi muốn đặt xe', 'Hotline 0906 123 931']
            ];
        }

        // ==================== 12.1. ƯU ĐÃI SINH VIÊN CHI TIẾT (VÉ 0Đ + GÓI 1 NĂM 30% + 10%) ====================
        if (preg_match('/(sinh viên|học sinh|sinh vien|hoc sinh|edu\.vn|sinhvien|giảm 30%|giam 30%)/ui', $lower)) {
            $svDaysInfo12 = 'hiệu lực **1 năm (365 ngày)** kể từ lúc đăng ký thành công';
            if ($user && (!empty($user->is_student) || str_contains(strtolower((string) $user->email), '.edu.vn'))) {
                $svExp12 = $user->student_discount_expires_at
                    ? Carbon::parse($user->student_discount_expires_at, 'Asia/Ho_Chi_Minh')
                    : ($user->created_at ? Carbon::parse($user->created_at, 'Asia/Ho_Chi_Minh')->addYear() : Carbon::now('Asia/Ho_Chi_Minh')->addYear());
                $svDays12 = max(0, (int) Carbon::now('Asia/Ho_Chi_Minh')->startOfDay()->diffInDays($svExp12->copy()->startOfDay(), false));
                $svDaysInfo12 = "hiệu lực **1 năm** từ lúc đăng ký — tài khoản của bạn **còn {$svDays12} ngày sử dụng** *(đến {$svExp12->format('d/m/Y')})*";
            }
            return [
                'reply' => "🎓 **TRỌN BỘ ĐẶC QUYỀN HỌC SINH – SINH VIÊN TẠI NHÀ XE KIẾN TRÚC:**\n\n" .
                    "1. **Gói Sinh Viên PRO 0đ — Mã `SINHVIEN30`** *(hoặc `SINHVIEN`)*:\n" .
                    "   • Khi đăng ký bằng email `.edu.vn`, hệ thống tặng miễn phí **Gói PRO (-30%)** *(SV mua lại: **149.000đ/năm**)*.\n" .
                    "   • **Giảm 30%** giá vé *(tối đa **150.000đ**/đơn)* • tối đa **150 lần**/tài khoản • {$svDaysInfo12}.\n\n" .
                    "2. **Vé 0đ Sinh Viên (`SINHVIEN0DONG`):**\n" .
                    "   • **Giảm 100%** *(tối đa **500.000đ**)* — áp dụng khi đặt **1 ghế** *(nếu đặt từ 2 ghế trở lên, anh/chị có thể dùng mã `SINHVIEN30` cho cả đơn hoặc đặt riêng 1 vé để dùng ưu đãi 0đ)*.\n" .
                    "   • Dùng **1 lần**/tài khoản • **Không giới hạn thời hạn sử dụng**.\n\n" .
                    "3. **Mã bổ sung `SINHVIEN10`:** Giảm **10%** *(tối đa **50.000đ**/đơn)* • tối đa **20 lần**/tài khoản • hạn đến **31/12/2026**.\n" .
                    "4. **Mã khách mới `CHAOBAOMOI`:** Giảm **10%** *(tối đa **50.000đ**/đơn)* • tối đa **2 lần** • hạn đến **31/12/2026**.\n" .
                    "5. **Trợ giá Gói Hội Viên cho Sinh viên:** Gói **ECO** (-20% • 6 tháng) chỉ **49.000đ** | Gói **ULTRA VIP** (-40% • 1 năm, đổi/hoàn vé miễn phí 100%) chỉ **239.000đ**.\n\n" .
                    "📌 *Lưu ý:* Mã ưu đãi áp dụng khi **thanh toán đủ 100%** trực tuyến (không bắt buộc dùng; dùng mã thì không hỗ trợ cọc 30%) và vui lòng xuất trình thẻ SV / email `.edu.vn` khi lên xe nhé!",
                'suggestions' => ['Tư vấn gói hội viên', 'Tôi muốn đặt xe', 'Ưu đãi khách hàng mới', 'Chính sách cọc 30%']
            ];
        }

        // ==================== 12.2. TỔNG HỢP ƯU ĐÃI, VOUCHER, CHAOBAOMOI & GÓI HỘI VIÊN ====================
        if (preg_match('/(giảm giá|khuyến mãi|voucher|mã giảm|ưu đãi|chaobaomoi|tetsumvay|giam gia|khuyen mai|ma giam|uu dai|co ma gi)/ui', $lower)) {
            $accountHeader = '';
            if ($user) {
                $loyalty = $this->getUserLoyaltyAndEligibleVouchers($user, 200000);
                $tierStr = $loyalty['tier'] ?? ($user->loyalty_tier ?? 'MEMBER');
                $pts = (int) ($loyalty['points'] ?? ($user->reward_points ?? 0));
                $planUpper = strtoupper((string) ($user->membership_plan ?? 'THƯỜNG'));
                $eligibleText = !empty($loyalty['vouchers'])
                    ? implode(', ', array_map(fn($v) => "`{$v['code']}`", $loyalty['vouchers']))
                    : 'Chưa có mã tự động (có thể dùng mã chung nếu đủ điều kiện hoặc nâng cấp Gói Hội Viên)';
                $accountHeader = "Dạ em chào anh/chị **{$user->name}**! Tài khoản mình hiện ở hạng **{$tierStr}** (**{$pts} điểm thưởng**, Gói hiện tại: **{$planUpper}**) • Mã khả dụng cho tài khoản này: **{$eligibleText}**.\n\n";
            } else {
                $accountHeader = "Dạ Nhà xe Kiến Trúc hiện có đầy đủ **mã ưu đãi**, **chính sách sinh viên** và **gói hội viên** trên website như sau ạ:\n\n";
            }

            $svDaysInfo = 'hiệu lực **1 năm (365 ngày)** kể từ lúc đăng ký thành công';
            if ($user && (!empty($user->is_student) || str_contains(strtolower((string) $user->email), '.edu.vn'))) {
                $svExpAt = $user->student_discount_expires_at
                    ? Carbon::parse($user->student_discount_expires_at, 'Asia/Ho_Chi_Minh')
                    : ($user->created_at ? Carbon::parse($user->created_at, 'Asia/Ho_Chi_Minh')->addYear() : Carbon::now('Asia/Ho_Chi_Minh')->addYear());
                $svDaysLeft = max(0, (int) Carbon::now('Asia/Ho_Chi_Minh')->startOfDay()->diffInDays($svExpAt->copy()->startOfDay(), false));
                $svDaysInfo = "hiệu lực **1 năm** từ lúc đăng ký — tài khoản của bạn **còn {$svDaysLeft} ngày sử dụng** (đến **{$svExpAt->format('d/m/Y')}**)";
            }

            return [
                'reply' => $accountHeader .
                    "🎁 **1. Ưu đãi Khách hàng mới (`CHAOBAOMOI`):**\n" .
                    "   • **Giảm 10%** giá vé *(tối đa **50.000đ**/đơn)* dành cho khách hàng mới tạo tài khoản / đặt vé thanh toán lần đầu (**tối đa 2 lần/tài khoản**, hạn **31/12/2026**).\n\n" .
                    "🎊 **2. Mã chung toàn hệ thống (`TETSUMVAY`):**\n" .
                    "   • **Giảm 15%** giá vé *(tối đa **80.000đ**/đơn)* cho **mọi khách hàng** với **đơn từ 200.000đ trở lên** (**tối đa 2 lần/tài khoản**, hạn **31/12/2026**).\n\n" .
                    "🎓 **3. 4 Mã Ưu Đãi dành cho Sinh viên (email `.edu.vn`):**\n" .
                    "   • **`SINHVIEN0DONG`:** Giảm **100%** *(tối đa **500.000đ**)* — áp dụng khi đặt **1 ghế**, dùng **1 lần/tài khoản**, **KHÔNG giới hạn thời hạn sử dụng**.\n" .
                    "   • **`SINHVIEN30`:** Giảm **30%** *(tối đa **150.000đ**/đơn)*, dùng tối đa **150 lần/tài khoản**, {$svDaysInfo}.\n" .
                    "   • **`CHAOBAOMOI`:** Giảm **10%** *(tối đa **50.000đ**/đơn)*, dùng tối đa **2 lần/tài khoản**, hạn **31/12/2026**.\n" .
                    "   • **`SINHVIEN10`:** Giảm **10%** *(tối đa **50.000đ**/đơn)*, dùng tối đa **20 lần/tài khoản**, hạn **31/12/2026**.\n\n" .
                    "👑 **4. 3 Gói Hội Viên Ưu Đãi trên website (Giảm tự động mọi chuyến):**\n" .
                    "   • **Gói ECO (-20% • 6 tháng):** **199.000đ** *(SV: **49.000đ**)* — tích **1.2x điểm**.\n" .
                    "   • **Gói PRO (-30% • 1 năm):** **349.000đ** *(SV mới: **0đ**, SV mua lại: **149.000đ**)* — tích **1.5x điểm**.\n" .
                    "   • **Gói ULTRA VIP (-40% • 1 năm):** **599.000đ** *(SV: **239.000đ**)* — ưu tiên tầng 1, **đổi/hoàn miễn phí 100%**.\n\n" .
                    "💎 **5. Tích điểm & Quy tắc áp dụng:** Mỗi chuyến đi tích điểm (~5% giá vé, nhân hệ số theo gói). Tất cả mã ưu đãi áp dụng khi **thanh toán đủ 100%** trực tuyến *(không dùng kèm cọc 30%)*.\n\n" .
                    "Anh/chị đang muốn đặt chuyến đi đâu hoặc cần tư vấn kỹ hơn gói hội viên nào để em hỗ trợ ngay nhé! 😊",
                'suggestions' => ['Tư vấn gói hội viên', 'Ưu đãi sinh viên 1 năm 30%', 'Tôi muốn đặt xe', 'Điểm tích lũy của tôi']
            ];
        }

        // ==================== 13. CHÍNH SÁCH HỦY VÉ & HOÀN TIỀN (ĐỒNG BỘ 1 BẬC THANG) ====================
        if (preg_match('/(hủy vé|hoàn tiền|đổi vé|dời vé|trả vé|chính sách hủy|hủy chuyến|đổi chuyến)/u', $lower)) {
            $res = $this->handleCancellationAndRefundInquiry(request(), $rawMessage, $unaccented, $user, (array) request()->input('booking_state', []));
            if ($res !== null) {
                return $res;
            }
        }

        // ==================== 14. QUY ĐỊNH HÀNH LÝ, XE MÁY & THÚ CƯNG ====================
        if (preg_match('/(hành lý|vali|gửi xe|xe máy|thú cưng|chó|mèo|hàng hóa|ký gửi|mang đồ|bao nhiêu kg)/u', $lower)) {
            $asksFleetToo = (bool) preg_match('/(xe nằm|xe ngồi|ghế ngồi|giường nằm|phòng nằm|có ghế ngồi|loại xe)/u', $lower);
            $fleetLead = $asksFleetToo
                ? "🚌 **Về loại xe:** Toàn bộ **10 xe** của nhà xe đều là **100% xe giường nằm cao cấp 2 tầng** (xe 34–36 giường & Limousine 22–24 phòng cung điện), **KHÔNG có xe ghế ngồi** ạ.\n\n"
                : '';
            return [
                'reply' => $fleetLead . "🧳 **QUY ĐỊNH HÀNH LÝ, XE MÁY & THÚ CƯNG:**\n\n" .
                    "• **Khoang hầm hành lý riêng (KHÔNG bắt buộc nằm Tầng 1):** Mọi xe đều có **hầm hành lý riêng dưới gầm xe**, hành khách mang nhiều vali/hành lý vẫn **tự do chọn Tầng 1 hoặc Tầng 2** mà không cần mang lên giường.\n" .
                    "• **Hành lý cá nhân (Miễn phí 20kg):** Mỗi hành khách được mang miễn phí tối đa **20kg hành lý** thông thường (vali, ba lô, túi cá nhân; không chứa chất dễ cháy nổ). Trường hợp hành lý **cao hơn 20kg**, quý khách vui lòng liên hệ **Hotline 0906 123 931** để được tư vấn và hỗ trợ cụ thể.\n" .
                    "• **Không nhận gửi / chở xe máy bằng xe bus & xe khách:** Để chấp hành nghiêm quy định pháp luật về an toàn giao thông & PCCC của **Bộ Công an (Nghị định 168/2024/NĐ-CP)** cấm mang/chở chất dễ cháy nổ (xăng dầu trong xe máy) trên ô tô chở khách (phạt hành khách **1–2 triệu đồng** & tịch thu tang vật theo Khoản 2 Điều 33; phạt tài xế/nhà xe tới **3–5 triệu đồng** & trừ 2 điểm GPLX theo Điều 20), nhà xe **KHÔNG nhận vận chuyển xe máy**.\n" .
                    "• **Thú cưng (chó, mèo):** Cần có lồng nhốt kín thông thoáng khí (kèm giấy tiêm phòng) và bố trí tại khoang hành lý chuyên dụng dưới hầm; vui lòng báo trước qua **Hotline 0906 123 931**.",
                'suggestions' => ['Hotline 0906 123 931', 'Đà Nẵng đi Huế', 'Đà Nẵng đi Buôn Ma Thuột', 'Chính sách cọc 30%']
            ];
        }

        // ==================== 15. ĐIỂM ĐÓN, ĐIỂM TRẢ & VĂN PHÒNG NHÀ XE ====================
        if (preg_match('/(đón ở đâu|điểm đón|rước ở đâu|bến xe trung tâm|núi thành|566 núi thành|trả ở đâu|điểm trả|địa chỉ nhà xe|văn phòng nhà xe|trụ sở nhà xe|nhà xe ở đâu|bến xe ở đâu|quầy vé ở đâu|địa chỉ bến)/u', $lower)) {
            return [
                'reply' => "📍 **ĐỊA ĐIỂM ĐÓN - TRẢ KHÁCH CỐ ĐỊNH:**\n" .
                    "*(Lưu ý: Hiện nhà xe chưa có dịch vụ xe trung chuyển đón/trả tận nơi tại nhà)*\n\n" .
                    "• **Tại Đà Nẵng:**\n" .
                    "  - **Bến xe Trung tâm Đà Nẵng:** Quầy vé số 14, 185 Tôn Đức Thắng, Q. Liên Chiểu.\n" .
                    "  - **Trạm Ngã tư Nguyễn Sinh Sắc - Hoàng Thị Loan** / **Trạm Hòa Cầm** (tùy tuyến).\n" .
                    "  - **Văn phòng Nhà xe:** Số 566 Núi Thành, P. Hòa Cường Nam, Q. Hải Châu, TP. Đà Nẵng.\n\n" .
                    "• **Tại các tỉnh điểm đến:**\n" .
                    "  - **Huế:** Bến xe Phía Nam Huế / Trạm dừng An Cựu.\n" .
                    "  - **Quảng Trị:** Bến xe Đông Hà / Dọc Quốc Lộ 1A.\n" .
                    "  - **Quảng Bình:** Bến xe Đồng Hới / Trạm ngã ba Lệ Thủy.\n" .
                    "  - **Quy Nhơn:** Bến xe Trung tâm Quy Nhơn.\n" .
                    "  - **Đắk Lắk:** Bến xe Liên tỉnh Buôn Ma Thuột.",
                'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Hotline 0906 123 931', 'Chính sách cọc 30%']
            ];
        }

        // ==================== 16. LOẠI XE (100% GIƯỜNG NẰM, KHÔNG GHẾ NGỒI) & TIỆN NGHI ====================
        if (preg_match('/(xe nằm|xe ngồi|ghế ngồi|giường nằm|phòng nằm|có ghế ngồi|tiện nghi|tiện ích|wifi|máy lạnh|điều hòa|ghế massage|nước uống|sạc pin|cổng sạc|usb|type-c|xe có sạch không|vệ sinh|chăn gối)/u', $lower)) {
            return [
                'reply' => "🚌 **ĐỘI XE & TIỆN NGHI NHÀ XE KIẾN TRÚC ĐÀ NẴNG:**\n\n" .
                    "Toàn bộ **10 xe** của nhà xe đều là **100% xe giường nằm cao cấp 2 tầng** (gồm xe 34–36 giường & Limousine 22–24 phòng cung điện đời mới), **KHÔNG có xe ghế ngồi** ạ.\n" .
                    "• 🧳 **Khoang hầm hành lý riêng dưới gầm xe:** Mọi xe đều có hầm để vali/hành lý lớn riêng (miễn phí 20kg, trên 20kg liên hệ Hotline 0906 123 931), không phải mang lên giường nằm.\n" .
                    "• 🌀 **Tầng 1 (Dãy A - Giảm xóc 98%):** Sàn thấp êm ái nhất cho người say xe, người lớn tuổi, trẻ nhỏ; có **rèm che riêng tư 100%**, sạc Type-C & USB.\n" .
                    "• 🛏️ **Tầng 2 (Dãy B - Thoáng & tiết kiệm hơn):** Có **rèm che riêng tư 100%** kèm cửa sổ ngắm cảnh thoáng, sạc USB; giá tiết kiệm hơn Tầng 1.\n" .
                    "• 📶 **Wifi 5G, nước khoáng, khăn lạnh & TV LED:** Phục vụ chu đáo tại từng giường; chăn gối giặt sấy khử khuẩn sau mỗi chuyến.",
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
                    "• **Tổng đài đặt vé & hỗ trợ hành khách:** **0906 123 931**\n" .
                    "• **Hỗ trợ tìm hành lý / Quên đồ trên xe:** Quý khách gọi ngay hotline **0906 123 931**, đọc mã vé hoặc biển số xe để nhân viên liên hệ tài xế kiểm tra khoang xe ngay lập tức.\n" .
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
                'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%', 'Hotline 0906 123 931']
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

        // Nhận diện hỏi tuyến ngoài hệ thống (VD: "có xe đi Mỹ không", "có xe đi Mỹ Tho không", "có xe đi Nam Định không")
        if (preg_match('/(?:có\s+(?:xe|chuyến|tuyến)(?:\s+nào)?|muốn\s+(?:đi|đặt\s+(?:xe|vé))|xe\s+(?:có\s+)?(?:chạy|đi)|tuyến)\s+(?:đi|ra|vào|lên|xuống|tới|đến|về)\s+([^?!.,\n]{2,40}?)(?:\s+(?:không|ko|hong|k|ạ|nhé|nha|vậy|hông|chưa))?[?!.\s]*$/iu', trim($rawMessage), $mUnserved)
            || preg_match('/^(?:đi|về|tới|ra)\s+([^?!.,\n]{2,35}?)\s+(?:có\s+xe|có\s+chuyến)\s*(?:không|ko|ạ)?[?!.\s]*$/iu', trim($rawMessage), $mUnserved)) {
            $askedDestRaw = trim($mUnserved[1], " \t\n\r\0\x0B?.,!");
            $askedDestNorm = self::stripVN($askedDestRaw);
            $timeOnlyWords = ['dau', 'hom nay', 'ngay mai', 'ngay kia', 'tuan sau', 'sang mai', 'chieu mai', 'toi mai', 'buoi sang', 'buoi chieu', 'buoi toi', 'dau do', 'choi', 'du lich'];
            $knownRouteWords = ['da nang', 'hue', 'thua thien', 'quang tri', 'dong ha', 'hai lang', 'quang binh', 'dong hoi', 'le thuy', 'quy nhon', 'binh dinh', 'buon ma thuot', 'dak lak', 'bmt'];
            $isKnownWord = collect($knownRouteWords)->contains(fn($kw) => str_contains($askedDestNorm, $kw));
            if ($askedDestRaw !== '' && !in_array($askedDestNorm, $timeOnlyWords, true) && !$isKnownWord) {
                return [
                    'reply' => "Dạ rất tiếc, hiện tại Nhà xe Kiến Trúc **CHƯA khai thác tuyến xe đi {$askedDestRaw}** ạ.\n\n"
                        . "Hiện nhà xe chỉ phục vụ các tuyến cố định xuất phát từ **Đà Nẵng** đi:\n"
                        . "• **Thừa Thiên - Huế** *(Bến xe Phía Nam Huế / An Cựu)*\n"
                        . "• **Quảng Trị** *(Bến xe Đông Hà / QL1A Hải Lăng)*\n"
                        . "• **Quảng Bình** *(Bến xe Đồng Hới / Ngã ba Lệ Thủy)*\n"
                        . "• **Quy Nhơn (Bình Định)** *(Bến xe Trung tâm Quy Nhơn)*\n"
                        . "• **Buôn Ma Thuột (Đắk Lắk)** *(Bến xe Liên tỉnh BMT)*\n\n"
                        . "Nếu anh/chị cần đặt xe trên các tuyến trên, cứ nhắn em hỗ trợ ngay nhé!",
                    'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quảng Trị', 'Đà Nẵng đi Quy Nhơn', 'Đà Nẵng đi Buôn Ma Thuột'],
                    'trips' => [],
                    'source' => 'unserved-destination-reply',
                ];
            }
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
                    . "• Bạn vui lòng chọn tuyến **Đà Nẵng ⇄ Quy Nhơn** hoặc gọi tổng đài **0906 123 931** để được xếp điểm dừng chính xác nhé!",
                'suggestions' => ['Đà Nẵng đi Quy Nhơn', 'Hotline 0906 123 931', 'Chính sách cọc 30%'],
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
                'Hotline 0906 123 931'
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
            . "• 🚍 **Đà Nẵng ⇄ Thừa Thiên - Huế** (Xuất bến liên tục hàng ngày)\n"
            . "• 🚍 **Đà Nẵng ⇄ Quảng Trị (Đông Hà)** (Xe Limousine VIP cao cấp)\n"
            . "• 🚍 **Đà Nẵng ⇄ Quảng Bình (Đồng Hới)** (Xe Limousine êm ái, đón trả đúng trạm)\n"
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
     * Tìm đúng tuyến xe và danh sách điểm đón / điểm trả thực tế trong Database cho cặp Điểm đi -> Điểm đến.
     */
    private function resolveMatchedRouteAndStops(?string $origin, ?string $destination, $routesCollection = null, bool $originExplicit = true): ?array
    {
        if (empty($destination) && empty($origin)) {
            return null;
        }

        $routes = $routesCollection ?: \App\Models\Route::with(['stops' => fn($sq) => $sq->orderBy('stop_order', 'asc')])->get();
        if ($routes->isEmpty()) {
            return null;
        }

        $normOrig = $origin ? self::stripVN(self::normalizeLocationFilter($origin) ?? $origin) : '';
        $normDest = $destination ? self::stripVN(self::normalizeLocationFilter($destination) ?? $destination) : '';
        if ($originExplicit && !$normOrig) {
            $normOrig = 'da nang';
        }

        $matchedRoute = $routes->first(function ($r) use ($normOrig, $normDest) {
            $rOrig = self::stripVN($r->origin ?? '');
            $rDest = self::stripVN($r->destination ?? '');
            $destOk = $normDest ? str_contains($rDest, $normDest) : true;
            $origOk = $normOrig ? str_contains($rOrig, $normOrig) : true;
            return $origOk && $destOk;
        });

        if (!$matchedRoute) {
            return null;
        }

        $stops = $matchedRoute->stops ? $matchedRoute->stops->sortBy('stop_order')->values() : collect();
        if ($stops->isEmpty()) {
            $stops = \App\Models\RouteStop::where('route_id', $matchedRoute->id)->orderBy('stop_order', 'asc')->get();
        }

        $pickupStops = [];
        $dropoffStops = [];
        $total = $stops->count();
        foreach ($stops as $idx => $s) {
            $label = trim($s->stop_name . (!empty($s->address) ? " ({$s->address})" : ''));
            $lowName = mb_strtolower($s->stop_name ?? '', 'UTF-8');
            $isPickup = str_contains($lowName, 'trạm đón')
                || $idx === 0
                || ($total >= 4 && $idx < intdiv($total, 2) && !str_contains($lowName, 'trạm trả'));
            if ($isPickup && !str_contains($lowName, 'trạm trả')) {
                $pickupStops[] = $label;
            } else {
                $dropoffStops[] = $label;
            }
        }

        $formatted = "Tuyến **{$matchedRoute->origin} ➔ {$matchedRoute->destination}**:\n"
            . "  + Điểm đón tại {$matchedRoute->origin}: " . (!empty($pickupStops) ? implode(' | ', $pickupStops) : "Bến xe Trung tâm {$matchedRoute->origin}") . "\n"
            . "  + Điểm trả tại {$matchedRoute->destination}: " . (!empty($dropoffStops) ? implode(' | ', $dropoffStops) : "Bến xe trung tâm {$matchedRoute->destination}");

        return [
            'route_name' => "{$matchedRoute->origin} ➔ {$matchedRoute->destination}",
            'origin' => $matchedRoute->origin,
            'destination' => $matchedRoute->destination,
            'pickup_stops' => $pickupStops,
            'dropoff_stops' => $dropoffStops,
            'formatted_text' => $formatted,
        ];
    }

    /**
     * Đối chiếu mã ghế khách đã nhắm sẵn (VD: A02) với ghế trống thực tế của 1 thẻ chuyến,
     * đồng thời ghép thêm ghế trống kế bên cùng tầng nếu khách đi từ 2 người trở lên.
     */
    private function resolveRequestedSeatPairForCard(array $tripCard, array $requestedSeats, int $paxCount = 1): array
    {
        $availF1 = array_values(array_map('strtoupper', (array) ($tripCard['vacant_f1_seats'] ?? [])));
        $availF2 = array_values(array_map('strtoupper', (array) ($tripCard['vacant_f2_seats'] ?? [])));
        $availAll = array_values(array_unique(array_merge($availF1, $availF2)));
        $requested = array_values(array_unique(array_map('strtoupper', $requestedSeats)));

        $availableRequested = array_values(array_intersect($requested, $availAll));
        $unavailableRequested = array_values(array_diff($requested, $availAll));

        $pairedSeats = $availableRequested;
        $neededExtra = max(0, max(1, $paxCount) - count($pairedSeats));
        if ($neededExtra > 0 && !empty($pairedSeats)) {
            $remF1 = array_values(array_diff($availF1, $pairedSeats));
            $remF2 = array_values(array_diff($availF2, $pairedSeats));
            $adj = $this->findAdjacentSeatsNearExisting($pairedSeats, $remF1, $remF2, $neededExtra);
            $pairedSeats = array_values(array_unique(array_merge($pairedSeats, $adj['recommended'] ?? [])));
        }

        return [
            'available_requested' => $availableRequested,
            'unavailable_requested' => $unavailableRequested,
            'paired_seats' => array_slice($pairedSeats, 0, max(1, $paxCount)),
        ];
    }

    /**
     * Tổng hợp lịch trình các ngày sắp tới thực tế để tư vấn khi khách chưa biết đi ngày nào.
     */
    private function getUpcomingRouteScheduleSummary(?string $origin, ?string $destination, ?string $preferredPeriod = null, int $daysAhead = 5): array
    {
        if (empty($destination)) {
            return [];
        }

        $fOrigin = self::normalizeLocationFilter($origin ?: 'Đà Nẵng');
        $fDest = self::normalizeLocationFilter($destination);
        $now = Carbon::now('Asia/Ho_Chi_Minh');
        $end = $now->copy()->addDays($daysAhead)->endOfDay();

        $trips = Trip::with(['route', 'bookings.bookingSeats'])
            ->whereIn('status', ['SCHEDULED', 'OPEN_FOR_SALE', 'READY', 'BOARDING'])
            ->whereBetween('departure_time', [$now, $end])
            ->whereHas('route', function ($rq) use ($fOrigin, $fDest) {
                $rq->where('destination', 'like', "%{$fDest}%");
                if (!empty($fOrigin)) {
                    $rq->where('origin', 'like', "%{$fOrigin}%");
                }
            })
            ->orderBy('departure_time', 'asc')
            ->get();

        if ($trips->isEmpty()) {
            return [];
        }

        $thuMap = [0 => 'Chủ Nhật', 1 => 'Thứ 2', 2 => 'Thứ 3', 3 => 'Thứ 4', 4 => 'Thứ 5', 5 => 'Thứ 6', 6 => 'Thứ 7'];
        $byDate = [];
        $allHours = [];
        $f1Prices = [];
        $f2Prices = [];
        $hasMorning = false;
        $hasAfternoon = false;
        $hasEvening = false;

        foreach ($trips as $t) {
            $dt = Carbon::parse($t->departure_time, 'Asia/Ho_Chi_Minh');
            $hhmm = $dt->format('H:i');
            $hourInt = (int) $dt->format('G');
            if ($hourInt >= 5 && $hourInt < 12) $hasMorning = true;
            elseif ($hourInt >= 12 && $hourInt < 18) $hasAfternoon = true;
            else $hasEvening = true;

            $allHours[$hhmm] = true;
            $f1 = (int) ($t->floor1_price ?? $t->base_price ?? $t->price ?? 150000);
            $f2 = (int) ($t->floor2_price ?: max(50000, $f1 - 10000));
            $f1Prices[] = $f1;
            $f2Prices[] = $f2;

            $occupied = \App\Services\SeatSegmentService::getAllBookedSeatsForTrip($t->id);
            $avail = max(0, 30 - count($occupied));

            $dateKey = $dt->format('Y-m-d');
            if (!isset($byDate[$dateKey])) {
                $tag = $dt->isToday() ? 'Hôm nay' : ($dt->isTomorrow() ? 'Ngày mai' : $thuMap[$dt->dayOfWeek]);
                $byDate[$dateKey] = [
                    'label' => "{$tag} ({$dt->format('d/m')})",
                    'slots' => [],
                ];
            }
            $byDate[$dateKey]['slots'][] = "{$hhmm} (còn {$avail} chỗ)";
        }

        $periodMissingNote = null;
        if ($preferredPeriod === 'evening' && !$hasEvening) {
            $periodMissingNote = "Lưu ý quan trọng: Tuyến {$fOrigin} ➔ {$fDest} hiện KHÔNG có chuyến chạy buổi tối muộn, chỉ có các khung giờ cố định: " . implode(', ', array_keys($allHours)) . ".";
        } elseif ($preferredPeriod === 'afternoon' && !$hasAfternoon) {
            $periodMissingNote = "Lưu ý quan trọng: Tuyến {$fOrigin} ➔ {$fDest} hiện không có chuyến buổi chiều, các khung giờ đang mở: " . implode(', ', array_keys($allHours)) . ".";
        } elseif ($preferredPeriod === 'morning' && !$hasMorning) {
            $periodMissingNote = "Lưu ý quan trọng: Tuyến {$fOrigin} ➔ {$fDest} hiện không có chuyến buổi sáng, các khung giờ đang mở: " . implode(', ', array_keys($allHours)) . ".";
        }

        $dayLines = [];
        foreach (array_slice(array_values($byDate), 0, 4) as $d) {
            $dayLines[] = "{$d['label']}: " . implode(', ', $d['slots']);
        }

        return [
            'hours' => array_keys($allHours),
            'min_f1' => !empty($f1Prices) ? min($f1Prices) : null,
            'min_f2' => !empty($f2Prices) ? min($f2Prices) : null,
            'day_lines' => $dayLines,
            'period_missing_note' => $periodMissingNote,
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
            $hotline = $knowledge['brand']['hotline'] ?? '0906 123 931';
            $wantsSeat = self::wantsSeatRecommendation($message, $memory);

            $probePax = max(1, (int) ($memory['passenger_count'] ?? 1));
            $probeSubtotal = (float) ($matchingTrips[0]['total_price'] ?? (($matchingTrips[0]['price'] ?? 160000) * $probePax));
            $probeUnit = (float) ($matchingTrips[0]['price'] ?? ($probeSubtotal / $probePax));
            $loyaltySummary = $this->getUserLoyaltyAndEligibleVouchers($user, $probeSubtotal, null, $probePax, $probeUnit);
            $hasEligibleVouchers = !empty($loyaltySummary['vouchers']);
            $eligibleCodesText = $hasEligibleVouchers
                ? implode(', ', array_map(fn($v) => "`{$v['code']}` ({$v['discount_rule_label']} = giảm {$v['discount_formatted']} còn {$v['final_total_formatted']})", $loyaltySummary['vouchers']))
                : 'KHÔNG CÓ';

            $isPromoOrMembershipAsk = (bool) preg_match('/\b(uu dai|khuyen mai|voucher|ma giam|giam gia|chaobaomoi|tetsumvay|sinh vien|hoc sinh|hoi vien|goi eco|goi pro|goi ultra|tich diem|hang the)\b/i', self::stripVN($message));
            $authStatusIssue = $this->checkBookingAuthRequirements($user);
            $loggedInHasPhoneNote = '';
            if ($user) {
                if ($authStatusIssue === null) {
                    $loggedInHasPhoneNote = " Tài khoản ĐÃ ĐĂNG NHẬP ĐẦY ĐỦ Họ tên ({$user->name}), SĐT ({$user->phone}) & Gmail ({$user->email}) — TUYỆT ĐỐI KHÔNG hỏi lại 'cho em xin Họ tên', 'cho em xin Số điện thoại' hay 'cho em xin Email'!";
                } elseif ($authStatusIssue['mode'] === 'link_phone') {
                    $loggedInHasPhoneNote = " Tài khoản ĐÃ ĐĂNG NHẬP bằng Gmail ({$user->email}) nhưng CHƯA CÓ SĐT — nếu chuẩn bị xem/chọn ghế hoặc giữ chỗ, chỉ mời khách liên kết & xác thực OTP SĐT qua thẻ trên màn hình (KHÔNG hỏi Gmail nữa).";
                } elseif ($authStatusIssue['mode'] === 'link_email') {
                    $loggedInHasPhoneNote = " Tài khoản ĐÃ ĐĂNG NHẬP và ĐÃ CÓ SĐT ({$user->phone}) nhưng CHƯA CÓ Gmail — TUYỆT ĐỐI KHÔNG hỏi lại 'cho em xin Số điện thoại'! Khi cần giữ chỗ/xem ghế, chỉ mời khách liên kết Gmail để nhận vé QR & hóa đơn PDF.";
                }
            }

            $userDesc = $user
                ? ($hasEligibleVouchers
                    ? "Khách hàng đã đăng nhập: {$user->name}, SĐT: " . ($user->phone ?: 'chưa liên kết') . ", Email: {$user->email}, SV: " . (!empty($loyaltySummary['is_student']) ? 'Có' : 'Không') . ", HẠNG THÀNH VIÊN: {$loyaltySummary['tier']}, Điểm tích lũy: {$loyaltySummary['points']} điểm, Gói hội viên hiện tại: " . strtoupper((string) ($user->membership_plan ?? 'THƯỜNG')) . ".{$loggedInHasPhoneNote}\n"
                    . "MÃ ƯU ĐÃI KHẢ DỤNG CHO ĐƠN NÀY: {$eligibleCodesText}.\n"
                    . "QUY TẮC VỀ ƯU ĐÃI: Khi đã chọn/chốt ghế, PHẢI nêu rõ giá 1 vé + tổng tiền vé + chi tiết từng mã ưu đãi trên (% giảm, giảm bao nhiêu tiền, sau giảm còn bao nhiêu, bắt buộc thanh toán Full 100%, không được cọc 30%) và gọi ngay `lock_seats_and_create_qr` với `payment_mode=\"ask\"` để hiện bảng chọn mã & 100%/30%."
                    : ($isPromoOrMembershipAsk
                        ? "Khách hàng đã đăng nhập: {$user->name}, HẠNG THÀNH VIÊN: {$loyaltySummary['tier']}, Điểm: {$loyaltySummary['points']}, Gói hội viên hiện tại: " . strtoupper((string) ($user->membership_plan ?? 'THƯỜNG')) . ". Khách ĐANG HỎI về ưu đãi / hội viên: Hãy tư vấn ĐẦY ĐỦ toàn bộ các mã ưu đãi + gói Sinh Viên 1 năm + 3 gói Hội Viên ECO/PRO/ULTRA bên dưới kèm đầy đủ con số %, tiền tối đa, số lần dùng và thời hạn!"
                        : "Khách hàng đã đăng nhập: {$user->name}, SĐT: " . ($user->phone ?: 'chưa liên kết') . ", Email: {$user->email}, HẠNG THÀNH VIÊN: {$loyaltySummary['tier']}.{$loggedInHasPhoneNote}\n"
                        . "MÃ ƯU ĐÃI KHẢ DỤNG: KHÔNG CÓ. Ở bước chốt thanh toán, TUYỆT ĐỐI KHÔNG nhắc tới 'mã ưu đãi', KHÔNG hỏi khách có mã ưu đãi hay không, KHÔNG viết cụm 'Hiện chưa có mã tự động' — chuyển thẳng sang chọn Thanh toán 100% hoặc Cọc 30%!"))
                : "KHÁCH HÀNG LÀ KHÁCH VÃNG LAI CHƯA ĐĂNG NHẬP: Vẫn cho xem bảng chuyến, tư vấn ghế, mở sơ đồ 2 tầng và chọn ghế trên sơ đồ thoải mái; CHỈ khi khách CHỐT GIỮ GHẾ / THANH TOÁN mới yêu cầu Đăng nhập hoặc Đăng ký tài khoản (KHÔNG gọi là 'Hạng MEMBER', KHÔNG gán mã ưu đãi riêng, KHÔNG hỏi xin Số điện thoại bằng chữ).";

            $now = Carbon::now('Asia/Ho_Chi_Minh');
            $tomorrow = $now->copy()->addDay();
            $thuMap = [0 => 'Chủ Nhật', 1 => 'Thứ Hai', 2 => 'Thứ Ba', 3 => 'Thứ Tư', 4 => 'Thứ Năm', 5 => 'Thứ Sáu', 6 => 'Thứ Bảy'];
            $timeContext = "Hôm nay là {$thuMap[$now->dayOfWeek]} ngày {$now->format('d/m/Y')} (hiện tại {$now->format('H:i')} giờ VN). Ngày mai là {$thuMap[$tomorrow->dayOfWeek]} ngày {$tomorrow->format('d/m/Y')}.";

            $askedFloor2OrCurtainGemini = !empty($memory['is_rieng_tu']) || !empty($memory['is_cheapest'])
                || (bool) preg_match('/\b(tang 2|rem|rieng tu|re nhat|gia re|tiet kiem)\b/i', self::stripVN($message));
            $hasSayXeOnlyGemini = !empty($memory['has_motion_sickness']) && !$askedFloor2OrCurtainGemini;

            $tripInfoContext = "";
            $reqSeatsGemini = array_values((array) ($memory['requested_seats'] ?? []));
            $paxGemini = max(1, (int) ($memory['passenger_count'] ?? 1));
            $isStillChoosingHourGlobal = !empty($matchingTrips)
                && count($matchingTrips) > 1
                && empty($memory['has_time'])
                && empty($memory['excluded_periods']['morning'])
                && empty($memory['excluded_periods']['afternoon'])
                && empty($memory['excluded_periods']['evening']);
            $allowSeatContextToGemini = ($wantsSeat && !empty($matchingTrips)) || (!empty($reqSeatsGemini) && !empty($matchingTrips)) || (!empty($memory['has_all_core_trip_info']) && !empty($memory['has_care_note_answered']));
            if (!empty($matchingTrips)) {
                $isStillChoosingHour = $isStillChoosingHourGlobal;
                $tripInfoContext = "\n\nCÁC CHUYẾN XE THỰC TẾ ĐANG MỞ BÁN PHÙ HỢP CÂU HỎI:\n";
                foreach ($matchingTrips as $mt) {
                    $dayTag = $mt['is_today'] ? '(Hôm nay)' : ($mt['is_tomorrow'] ? '(Ngày mai)' : '');
                    $availCount = $mt['available_count'] ?? 'còn chỗ';
                    $f2Text = (!$hasSayXeOnlyGemini && !empty($mt['floor2_price_formatted'])) ? ", Tầng 2: {$mt['floor2_price_formatted']}" : '';
                    $remText = !empty($mt['remaining_price_formatted']) ? ", còn lại 70%: {$mt['remaining_price_formatted']}" : '';
                    $paxNote = (!empty($mt['passenger_count']) && $mt['passenger_count'] > 1 && !empty($mt['total_price_formatted']))
                        ? " | Tổng {$mt['passenger_count']} vé: {$mt['total_price_formatted']}"
                        : '';
                    $depositNote = $isStillChoosingHour ? '' : " (cọc 30%: {$mt['deposit_price_formatted']}{$remText})";
                    $tripInfoContext .= "- [trip_id={$mt['id']}] {$mt['route_name']} lúc {$mt['time_str']} ngày {$mt['date_str']} {$dayTag}, giá Tầng 1: {$mt['price_formatted']}{$f2Text}{$paxNote}{$depositNote}, xe {$mt['bus_type']} BKS {$mt['license_plate']}, còn {$availCount} chỗ trống.\n";
                    if (!empty($reqSeatsGemini)) {
                        $rpMt = $this->resolveRequestedSeatPairForCard($mt, $reqSeatsGemini, $paxGemini);
                        $reqOkStr = !empty($rpMt['available_requested']) ? '✅ CÒN TRỐNG: ' . implode(', ', $rpMt['available_requested']) : '';
                        $reqSoldStr = !empty($rpMt['unavailable_requested']) ? '❌ ĐÃ BÁN: ' . implode(', ', $rpMt['unavailable_requested']) : '';
                        $pairHintStr = ($paxGemini > count($rpMt['available_requested']) && count($rpMt['paired_seats']) > count($rpMt['available_requested']))
                            ? " | Khách đi {$paxGemini} người ➔ Gợi ý ghép cặp kế bên cùng tầng: " . implode(' - ', $rpMt['paired_seats'])
                            : '';
                        $statusParts = array_values(array_filter([$reqOkStr, $reqSoldStr]));
                        if (!empty($statusParts)) {
                            $tripInfoContext .= "  + [TRẠNG THÁI GHẾ KHÁCH ĐANG NHẮM]: " . implode(' ; ', $statusParts) . $pairHintStr . "\n";
                        }
                    }
                    if ($wantsSeat && $allowSeatContextToGemini && (!$isStillChoosingHour || !empty($reqSeatsGemini)) && !empty($mt['recommended_seats'])) {
                        $recSeatsStr = implode(', ', $mt['recommended_seats']);
                        $tripInfoContext .= "  + Ghế AI đề xuất: {$recSeatsStr} ({$mt['ai_score']} - {$mt['ai_seat_advice']})\n";
                    }
                    if ($wantsSeat && $allowSeatContextToGemini && (!$isStillChoosingHour || !empty($reqSeatsGemini)) && (!empty($mt['vacant_f1_seats']) || !empty($mt['vacant_f2_seats']))) {
                        $f1CountAvail = count((array) ($mt['vacant_f1_seats'] ?? []));
                        $f2CountAvail = count((array) ($mt['vacant_f2_seats'] ?? []));
                        $f1TopSamples = !empty($mt['recommended_seats'])
                            ? array_values(array_unique(array_merge($mt['recommended_seats'], array_slice((array) ($mt['vacant_f1_seats'] ?? []), 0, 2))))
                            : array_slice((array) ($mt['vacant_f1_seats'] ?? []), 0, 3);
                        $f1List = !empty($f1TopSamples) ? implode(', ', array_slice($f1TopSamples, 0, 3)) : 'Hết';
                        $f2List = !empty($mt['vacant_f2_seats']) ? implode(', ', array_slice($mt['vacant_f2_seats'], 0, 3)) : 'Hết';
                        if ($hasSayXeOnlyGemini) {
                            $tripInfoContext .= "  + Tình trạng Tầng 1 CÒN TRỐNG: còn {$f1CountAvail} ghế (giảm xóc 98% êm nhất, gợi ý tiêu biểu: {$f1List} — TUYỆT ĐỐI KHÔNG liệt kê chuỗi dài nhiều mã ghế!)\n";
                        } else {
                            $curtainCtx1 = $askedFloor2OrCurtainGemini ? ', CÓ RÈM CHE 100%' : '';
                            $curtainCtx2 = $askedFloor2OrCurtainGemini ? 'CÓ RÈM CHE 100%, ' : '';
                            $tripInfoContext .= "  + Tình trạng ghế CÒN TRỐNG: Tầng 1 còn {$f1CountAvail} ghế (giảm xóc 98%{$curtainCtx1}, sạc Type-C & USB, VD: {$f1List}) | Tầng 2 còn {$f2CountAvail} ghế ({$curtainCtx2}sạc USB, giá rẻ hơn, VD: {$f2List}) — TUYỆT ĐỐI KHÔNG liệt kê chuỗi dài mã ghế!\n";
                        }
                    }
                }
                if ($isStillChoosingHour) {
                    $allTimesCsv = implode(', ', array_map(fn($t) => "**{$t['time_str']}**", $matchingTrips));
                    $paxMissingAsk = empty($memory['has_passenger_count']) ? ', **đi mấy người**' : '';
                    $careAskNote = empty($memory['has_care_note_answered'])
                        ? " và thêm 1 dòng ngắn gọn: **'Lưu ý riêng: nếu bạn có bị say xe, đi cùng trẻ nhỏ, người lớn tuổi, cần yên tĩnh... để em có thể phân tích và sắp xếp vị trí giường phù hợp nhất với nhu cầu của anh/chị.'** (KHÔNG bắt khách nhắn 'không có lưu ý', KHÔNG hỏi 'Tầng giường mong muốn: Tầng 1 hay Tầng 2?')"
                        : '';
                    $tripInfoContext .= "KHÁCH CHƯA CHỌN GIỜ ĐI (`has_time = false`): Ngày này tuyến đang có nhiều khung giờ ({$allTimesCsv}). Hãy liệt kê các khung giờ đang mở bán ở trên" . (!empty($reqSeatsGemini) ? " và báo NGAY ở từng khung giờ xem ghế " . implode(', ', $reqSeatsGemini) . " còn trống hay đã bán dựa trên `[TRẠNG THÁI GHẾ KHÁCH ĐANG NHẮM]`" : '') . " và TUYỆT ĐỐI KHÔNG liệt kê chuỗi mã ghế (`A01, A03...`, `B01, B02...`) khi khách chưa chọn giờ! Hỏi đủ các mục còn thiếu (khung giờ đi{$paxMissingAsk}, điểm đón nếu chưa chọn, điểm trả nếu chưa chọn){$careAskNote}.\n";
                } elseif (!$allowSeatContextToGemini && !$wantsSeat) {
                    $careLine2 = empty($memory['has_care_note_answered'])
                        ? " Kèm ngắn gọn đúng ý: 'Lưu ý riêng: nếu bạn có bị say xe, đi cùng trẻ nhỏ, người lớn tuổi, cần yên tĩnh... để em có thể phân tích và sắp xếp vị trí giường phù hợp nhất với nhu cầu của anh/chị.' — TUYỆT ĐỐI KHÔNG bắt khách nhắn 'không có lưu ý' và KHÔNG hỏi 'Tầng giường mong muốn: Tầng 1 hay Tầng 2?'!"
                        : '';
                    $tripInfoContext .= "[CHẶN HIỂN THỊ GHẾ - CHƯA ĐỦ THÔNG TIN]: Khách chưa hỏi xem ghế và chưa đủ (số người, điểm đón/điểm trả). Chỉ hỏi nhẹ CHỈ những mục còn thiếu.{$careLine2}\n";
                } elseif ($wantsSeat) {
                    $tripInfoContext .= "Khách đang hỏi/xem ghế: CHỈ tư vấn dựa trên dữ liệu thực tế ở trên (100% xe là giường nằm 2 tầng). Khi mở sơ đồ 2 tầng trực quan, TUYỆT ĐỐI KHÔNG liệt kê chuỗi dài các mã ghế bằng chữ hay bọc dấu backtick `` `A01, A03...` `` (chỉ nêu số lượng ghế còn trống, giá vé & tiện ích mỗi tầng, rồi mời khách bấm chọn trực tiếp trên sơ đồ 2 tầng bên dưới). KHÔNG nhắc tới 'nhiều hành lý nằm Tầng 1'. Nếu khách đi từ 2 người trở lên mà mới nêu 1 mã ghế, BẮT BUỘC gợi ý thêm ghế trống kế bên cùng tầng (và nhắc chọn đủ số ghế trên sơ đồ, kể cả trong `[GỢI_Ý: ...]`). KHÔNG BAO GIỜ viết cụm 'mở sơ đồ ghế A02' mà phải viết 'kiểm tra ghế A02 trên sơ đồ 2 tầng'.\n";
                } else {
                    $tripInfoContext .= "Khách CHƯA hỏi chọn ghế — CHỈ giới thiệu giờ xuất bến, tuyến đường, giá vé, điểm còn thiếu và số chỗ trống.\n";
                }
                if (!empty($memory['travel_time_period']) && $memory['travel_time_period'] !== 'all_day' && !empty($matchingTrips[0]['time_str'])) {
                    $firstHour = (int) substr($matchingTrips[0]['time_str'], 0, 2);
                    $wantedEvening = $memory['travel_time_period'] === 'evening' && $firstHour < 18;
                    $wantedAfternoon = $memory['travel_time_period'] === 'afternoon' && ($firstHour < 12 || $firstHour >= 18);
                    $wantedMorning = $memory['travel_time_period'] === 'morning' && $firstHour >= 12;
                    if ($wantedEvening || $wantedAfternoon || $wantedMorning) {
                        $tripInfoContext .= "LƯU Ý KHUNG GIỜ THỰC TẾ: Khách từng mong muốn đi khung giờ khác nhưng tuyến này KHÔNG có chuyến vào khung giờ đó nên hệ thống đã hiển thị chuyến gần nhất thực tế còn mở bán ({$matchingTrips[0]['time_str']}). Hãy nói rõ sự thật này cho khách biết một cách lịch sự.\n";
                    }
                }
            } elseif (!empty($context['active_trip_id'])) {
                $tripInfoContext = "\n\n[NGỮ CẢNH CHUYẾN ĐANG TƯ VẤN]: trip_id={$context['active_trip_id']}" . (!empty($context['active_seats']) ? ", ghế vừa gợi ý: " . implode(', ', $context['active_seats']) : '') . ".\n";
            } elseif (empty($memory['origin_explicit']) && !empty($memory['current_destination'])) {
                $tripInfoContext = "\n\n[CẢNH BÁO THIẾU ĐIỂM XUẤT PHÁT]: Khách mới nói muốn đi **{$memory['current_destination']}** nhưng CHƯA NÓI BẮT ĐẦU ĐI TỪ ĐÂU (`origin_explicit = false`). TUYỆT ĐỐI KHÔNG tự đoán là từ Đà Nẵng, KHÔNG tự nói giờ chạy của Đà Nẵng và KHÔNG gọi `search_trips`; hãy hỏi rõ khách xuất phát từ đâu (VD: từ Đà Nẵng hay tỉnh/thành nào khác?) trước khi kiểm tra giờ chạy hay ghế trống.\n";
            } elseif (empty($memory['has_date']) && !empty($memory['current_destination'])) {
                $sched = $this->getUpcomingRouteScheduleSummary(
                    $memory['current_origin'] ?? 'Đà Nẵng',
                    $memory['current_destination'],
                    $memory['travel_time_period'] ?? 'all_day',
                    5
                );
                $askPax = empty($memory['has_passenger_count']) ? ' và **đi mấy người**' : '';
                if (!empty($sched['day_lines'])) {
                    $f1Fmt = number_format($sched['min_f1'], 0, ',', '.') . 'đ';
                    $f2Fmt = number_format($sched['min_f2'], 0, ',', '.') . 'đ';
                    $hoursCsv = implode(', ', $sched['hours']);
                    $daysBullet = implode("\n  • ", $sched['day_lines']);
                    $periodNote = !empty($sched['period_missing_note']) ? "\n- {$sched['period_missing_note']}" : '';
                    $tripInfoContext = "\n\n[TƯ VẤN NGÀY ĐI & LỊCH TRÌNH SẮP TỚI TUYẾN {$memory['current_origin']} ➔ {$memory['current_destination']}]:\n"
                        . "- Khách chưa chốt ngày cụ thể (có thể nói 'chưa biết đi ngày nào' / 'mới có ý định'). TUYỆT ĐỐI KHÔNG trả lời thụ động kiểu 'khi nào chốt ngày nhắn lại' mà PHẢI CHỦ ĐỘNG TƯ VẤN CỤ THỂ các ngày gần nhất bên dưới để khách chọn! KHÔNG tự gọi `search_trips` tạo thẻ đặt vé vội.\n"
                        . "- Giờ xuất bến thực tế hàng ngày: **{$hoursCsv}** | Giá Tầng 1: **{$f1Fmt}** | Tầng 2: **{$f2Fmt}**.{$periodNote}\n"
                        . "- Lịch các ngày gần nhất đang mở bán:\n  • {$daysBullet}\n"
                        . "- Hãy gợi ý 2–3 lựa chọn ngày đẹp (VD: Ngày mai, Ngày kia, Cuối tuần), nêu rõ điểm đón/điểm trả thực tế của tuyến để khách chọn, rồi hỏi nhẹ bạn dự định đi **ngày nào**{$askPax} ạ.\n";
                } else {
                    $tripInfoContext = "\n\n[CẢNH BÁO THIẾU NGÀY ĐI]: Khách CHƯA NÓI ĐI NGÀY NÀO (`has_date = false`)! TUYỆT ĐỐI KHÔNG tự mặc định ngày hôm nay, KHÔNG tự gọi `search_trips`, KHÔNG in `trip_id`. Hãy tư vấn các khung ngày gợi ý (ngày mai, ngày kia hoặc cuối tuần) và hỏi gọn bạn dự định đi **ngày nào**{$askPax}?\n";
                }
            }

            // Nạp chính xác các Điểm đón & Điểm trả thực tế của tuyến đang tư vấn (luôn kèm đủ để Gemini đọc hiểu câu hỏi như "không còn điểm trả khác à")
            $routeStopsContext = !empty($memory['current_destination']) && !empty($memory['origin_explicit'])
                ? $this->resolveMatchedRouteAndStops($memory['current_origin'] ?? 'Đà Nẵng', $memory['current_destination'], $context['routes'] ?? null, true)
                : null;
            if (!empty($routeStopsContext['formatted_text'])) {
                $pickStopsCsv = !empty($routeStopsContext['pickup_stops']) ? implode(' | ', $routeStopsContext['pickup_stops']) : "Bến xe {$routeStopsContext['origin']}";
                $dropStopsCsv = !empty($routeStopsContext['dropoff_stops']) ? implode(' | ', $routeStopsContext['dropoff_stops']) : "Bến xe {$routeStopsContext['destination']}";
                $tripInfoContext .= "\n[ĐIỂM ĐÓN & ĐIỂM TRẢ THỰC TẾ CỦA TUYẾN ĐANG HỎI ({$routeStopsContext['route_name']})]:\n"
                    . $routeStopsContext['formatted_text'] . "\n"
                    . "KHI khách hỏi về điểm đón/trả (kể cả hỏi nối tiếp như 'không còn điểm trả khác à?', 'còn trạm nào nữa không?'), BẮT BUỘC dựa đúng vào danh sách điểm đón/trả thực tế của tuyến **{$routeStopsContext['route_name']}** ở trên để trả lời (và nêu rõ KHÔNG có xe trung chuyển tận nhà). Luôn giữ đúng ngữ cảnh tuyến **{$routeStopsContext['route_name']}**.\n";
                if (empty($memory['pickup_stop_name']) && empty($memory['dropoff_stop_name'])) {
                    $pCntG = max(1, count($routeStopsContext['pickup_stops'] ?? []));
                    $dCntG = max(1, count($routeStopsContext['dropoff_stops'] ?? []));
                    $tripInfoContext .= "[BẮT BUỘC HỎI ĐỦ CẢ ĐIỂM ĐÓN LẪN ĐIỂM TRẢ]: Khách CHƯA chọn điểm đón và CHƯA chọn điểm trả! (Việc khách nói 'xuất phát từ Đà Nẵng' chỉ là thành phố, CHƯA phải điểm đón cụ thể). Hãy mở lời tự nhiên, lịch sự theo đúng ý: **'Để em chuẩn bị hoàn tất vé cho mình, do bên em hiện không có xe trung chuyển đón/trả tận nhà nên anh/chị vui lòng chọn giúp em điểm đón và điểm trả cố định bên dưới nhé (bên em có {$pCntG} điểm đón tại {$routeStopsContext['origin']} và {$dCntG} điểm trả tại {$routeStopsContext['destination']}):'** rồi liệt kê ĐỦ CẢ HAI: (1) **Điểm đón tại {$routeStopsContext['origin']}** ({$pickStopsCsv}) VÀ (2) **Điểm trả tại {$routeStopsContext['destination']}** ({$dropStopsCsv}). TUYỆT ĐỐI KHÔNG chèn thêm câu nhắc 'không nhận chở xe máy' hay 'hành lý dưới 20kg' khi khách chưa hỏi!\n";
                } elseif (empty($memory['pickup_stop_name']) && !empty($memory['dropoff_stop_name'])) {
                    $tripInfoContext .= "[ĐÃ CÓ ĐIỂM TRẢ, CHỈ CÒN THIẾU ĐIỂM ĐÓN]: Đã ghi nhận điểm trả **{$memory['dropoff_stop_name']}** — hãy nói tự nhiên vì bên em không có xe trung chuyển đón/trả tận nhà nên mời khách chọn **điểm đón tại {$routeStopsContext['origin']}**: {$pickStopsCsv} (TUYỆT ĐỐI KHÔNG tự ý chèn chuyện hành lý 20kg hay xe máy).\n";
                } elseif (!empty($memory['pickup_stop_name']) && empty($memory['dropoff_stop_name'])) {
                    $tripInfoContext .= "[ĐÃ CÓ ĐIỂM ĐÓN, CHỈ CÒN THIẾU ĐIỂM TRẢ]: Đã ghi nhận điểm đón **{$memory['pickup_stop_name']}** — TUYỆT ĐỐI KHÔNG nhắc lại hay liệt kê các điểm đón khác tại {$routeStopsContext['origin']} nữa vì khách đã chọn rồi! CHỈ cần mời khách chọn **điểm trả tại {$routeStopsContext['destination']}**: {$dropStopsCsv} (TUYỆT ĐỐI KHÔNG tự ý chèn chuyện hành lý 20kg hay xe máy).\n";
                }
            }
            if (!empty($memory['pickup_stop_name']) || !empty($memory['dropoff_stop_name'])) {
                $pDone = $memory['pickup_stop_name'] ?: 'CHƯA CHỌN (Bắt buộc hỏi thêm!)';
                $dDone = $memory['dropoff_stop_name'] ?: 'CHƯA CHỌN (Bắt buộc hỏi thêm!)';
                $tripInfoContext .= "\n[TRẠNG THÁI ĐIỂM ĐÓN & TRẢ HIỆN TẠI]: Điểm đón: **{$pDone}** | Điểm trả: **{$dDone}**.\n";
                if (!empty($memory['pickup_stop_name']) && !empty($memory['dropoff_stop_name'])) {
                    $tripInfoContext .= "Nếu khách KHÔNG hỏi thêm về trạm/điểm trả thì không cần lặp lại bảng hỏi điểm đón/trả nữa.\n";
                }
            }

            // Hướng dẫn đặc biệt nếu khách băn khoăn cả 2 tầng (Tầng 1 ồn vs Tầng 2 cao) hoặc chưa rõ số người
            $lowerCurMsg = mb_strtolower($message, 'UTF-8');
            $hasFloorDilemma = preg_match('/(tầng 1|tang 1)/ui', $lowerCurMsg) && preg_match('/(tầng 2|tang 2)/ui', $lowerCurMsg) && preg_match('/(không muốn|khong muon|ồn|cao|sợ|ngại)/ui', $lowerCurMsg);
            if ($hasFloorDilemma) {
                $tripInfoContext .= "\n[KHÁCH PHÂN VÂN GIỮA TẦNG 1 (ỒN) VÀ TẦNG 2 (CAO)]: BẮT BUỘC trả lời ĐẦY ĐỦ các ý sau (không bỏ lửng):\n"
                    . "1. Giải thích xe giường nằm chỉ có 2 tầng.\n"
                    . "2. Giải thích rõ lý do khuyên chọn **Tầng 2** nếu ưu tiên sự **yên tĩnh**: Tầng 2 xa động cơ và lối đi nên đỡ ồn hơn hẳn, có **rèm che riêng tư 100%** kín đáo và có thanh chắn cao an toàn (chỉ cần bước 2-3 bậc lúc lên xuống, giá lại rẻ hơn 10.000đ). Còn nếu **ngại độ cao tuyệt đối**, có thể chọn **Tầng 1 dãy giữa (A04–A12)** vì sàn thấp sát đất và cách xa cửa lên xuống nên đỡ ồn hơn đầu xe.\n"
                    . "3. Hỏi rõ lại khách chốt chọn **Tầng 2** hay **Tầng 1 dãy giữa**"
                    . (empty($memory['has_date']) ? ", dự định đi **ngày nào**" : '')
                    . (empty($memory['has_passenger_count']) ? " và **đi mấy người**" : '') . " ạ.\n";
            } elseif (!empty($memory['passenger_conflict_question'])) {
                $tripInfoContext .= "\n[CẢNH BÁO MÂU THUẪN SỐ LƯỢNG NGƯỜI (1 ➔ 2)]: Lúc đầu khách từng nói đi **1 người**, nhưng lượt sau lại nhắc thêm người đi cùng/người thân (`" . ($memory['companion_label'] ?? 'người thân') . "`) mà chưa chốt lại số vé! BẮT BUỘC lồng ghép nhẹ nhàng ý xác nhận sau vào cuối câu trả lời (hoặc sửa lại tự nhiên cho mượt) và thêm lựa chọn `[GỢI_Ý: Đặt 2 vé | Chỉ giữ 1 vé]`: {$memory['passenger_conflict_question']}\n";
            } elseif (empty($memory['has_passenger_count']) && !empty($memory['current_destination'])) {
                $tripInfoContext .= "\n[NHẮC HỎI SỐ LƯỢNG NGƯỜI]: Khách chưa cho biết đi mấy người — nhớ hỏi nhẹ lại bạn dự định đi **mấy người** để giữ đúng số ghế nhé.\n";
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
            $knownPickupStop = !empty($memory['pickup_stop_name'])
                ? "ĐÃ CHỌN: **{$memory['pickup_stop_name']}**"
                : "CHƯA CHỌN ĐIỂM ĐÓN (Lưu ý: khách mới nói thành phố '{$knownOrigin}' thì VẪN CHƯA phải điểm đón — BẮT BUỘC hỏi khách chọn bến xe / trạm đón cụ thể!)";
            $knownDropoffStop = !empty($memory['dropoff_stop_name'])
                ? "ĐÃ CHỌN: **{$memory['dropoff_stop_name']}**"
                : "CHƯA CHỌN ĐIỂM TRẢ (Bắt buộc hỏi khách chọn điểm trả cụ thể!)";
            $knownReqSeatsText = !empty($reqSeatsGemini)
                ? implode(', ', $reqSeatsGemini) . ($paxGemini > count($reqSeatsGemini) ? " (Lưu ý: khách đi **{$paxGemini} người** nên cần chọn đủ {$paxGemini} ghế — PHẢI gợi ý thêm ghế trống kế bên cùng tầng với " . implode(', ', $reqSeatsGemini) . "!)" : '')
                : 'Chưa chỉ định mã ghế cụ thể';

            $askedFloor2OrCurtainGemini = !empty($memory['is_rieng_tu']) || !empty($memory['is_cheapest'])
                || (bool) preg_match('/\b(tang 2|rem|rieng tu|re nhat|gia re|tiet kiem)\b/i', self::stripVN($message));
            $hasSayXeSelfOrComp = !empty($memory['has_motion_sickness']);
            $hasSayXeDilemmaGemini = $hasSayXeSelfOrComp && $askedFloor2OrCurtainGemini
                && empty($memory['explicit_floor1']) && empty($memory['explicit_floor2']) && empty($memory['is_insisting_rieng_tu']);
            $hasSayXeOnlyGemini = $hasSayXeSelfOrComp && !$askedFloor2OrCurtainGemini;
            $wantsSelfPickGemini = !empty($memory['wants_self_pick_seat']) && !$hasSayXeSelfOrComp;

            $compLblSys = mb_strtoupper((string) ($memory['companion_label'] ?? 'bạn của anh/chị'), 'UTF-8');
            $sayXeWhoText = !empty($memory['companion_motion_sickness']) && empty($memory['self_motion_sickness'])
                ? "{$compLblSys} BỊ SAY XE (bản thân khách KHÔNG nói mình say xe — gọi đúng danh xưng là '" . ($memory['companion_label'] ?? 'bạn của anh/chị') . "', KHÔNG tự bịa giới tính bạn gái/bạn trai nếu khách không nói)"
                : ($hasSayXeSelfOrComp ? 'KHÁCH BỊ SAY XE' : 'Không ghi nhận say xe');

            $memoryText = "\n[HỒ SƠ HÀNH KHÁCH & TIẾN ĐỘ THÔNG TIN CHUYẾN ĐI (SLOT-FILLING)]:\n"
                . "- Điểm xuất phát: {$knownOrigin}\n"
                . "- Điểm đến: {$knownDest}\n"
                . "- Ngày đi: {$knownDate} | Khung giờ: {$knownTime}\n"
                . "- Số hành khách: {$knownPax}\n"
                . "- Điểm đón cụ thể: {$knownPickupStop}\n"
                . "- Điểm trả cụ thể: {$knownDropoffStop}\n"
                . "- Ghế khách đã nhắm sẵn: {$knownReqSeatsText}\n"
                . (!empty($memory['auto_pick_seat']) ? "- Ý kiến chọn ghế: KHÁCH NHỜ AI TỰ CHỌN GHẾ (tự chọn luôn ghế đẹp nhất, KHÔNG hỏi lại chọn tầng nào nữa)\n" : '')
                . ($wantsSelfPickGemini ? "- Ý kiến chọn ghế: KHÁCH MUỐN TỰ CHỌN TRÊN SƠ ĐỒ -> Tư vấn rõ giá + tiện ích **Tầng 1** và **Tầng 2** (KHÔNG gắn lý do nhiều hành lý vào Tầng 1 vì hành lý cất ở hầm xe riêng), mời khách tự bấm chọn ghế trên sơ đồ 2 tầng bên dưới (KHÔNG tích sẵn/ép mã ghế).\n" : '')
                . "- Thể trạng say xe: {$sayXeWhoText}" . ($hasSayXeOnlyGemini ? " (CHỈ tư vấn Tầng 1 dãy A giữa xe êm nhất)" : '') . "\n"
                . "- Nhu cầu rèm/riêng tư: " . (!empty($memory['is_rieng_tu']) ? 'Có nhắc muốn ghế có rèm che / riêng tư (cả Tầng 1 và Tầng 2 đều có rèm che 100%)' : 'Không') . "\n"
                . "- Yêu cầu sắp xếp chỗ: " . (!empty($memory['wants_apart']) ? 'MUỐN NGỒI XA NHAU / TÁCH BIỆT (TUYỆT ĐỐI KHÔNG xếp liền kề như A07-A08, phải chọn ở 2 đầu tách biệt nhau)' : 'Bình thường / đi cùng nhau') . "\n"
                . "- Điểm đến vừa từ chối: " . (!empty($memory['rejected_destination']) ? $memory['rejected_destination'] : 'Không có') . "\n"
                . "- Trạng thái đặt vé: " . (!empty($memory['has_paid_booking']) ? 'ĐÃ CÓ VÉ ĐẶT TRƯỚC' : 'CHƯA ĐẶT VÉ TRONG PHIÊN NÀY');

            $hasSayXe = $hasSayXeSelfOrComp;
            if ($hasSayXeDilemmaGemini) {
                $sayXeRule = "CẢ HAI TẦNG ĐỀU CÓ RÈM CHE 100% + SAY XE: Khách báo {$sayXeWhoText} và muốn có rèm che riêng tư. PHẢI giải thích rõ: CẢ TẦNG 1 VÀ TẦNG 2 ĐỀU CÓ RÈM CHE RIÊNG TƯ 100%! Tầng 1 sàn thấp sát trọng tâm êm 98% tốt cho người say xe (vẫn có rèm che 100%); còn Tầng 2 cũng có rèm che 100% & giá tiết kiệm hơn nhưng nằm tầng trên nên rung lắc & dễ say xe hơn Tầng 1. Mời khách chọn Tầng 1 hoặc Tầng 2 trên sơ đồ bên dưới. TUYỆT ĐỐI KHÔNG BAO GIỜ viết 'không bị say xe'.";
            } elseif ($hasSayXeOnlyGemini) {
                $sayXeRule = "⚠️ XÁC NHẬN CÓ NGƯỜI BỊ SAY XE ({$sayXeWhoText}): CHỈ tư vấn Tầng 1 (dãy A) khu vực giữa xe CÒN TRỐNG giảm xóc 98% êm nhất. TUYỆT ĐỐI KHÔNG BAO GIỜ viết khách 'không bị say xe' và TUYỆT ĐỐI KHÔNG khuyên chọn Tầng 2 (kể cả nếu khách nói 'tôi quên là tôi bị say xe mà viết nhầm tôi đi 1 mình' -> tức là khách đi 1 mình VÀ CÓ BỊ SAY XE, ưu tiên Tầng 1!). KHÔNG tự ý nhắc 'rèm che riêng tư 100%' nếu khách không hỏi.";
            } elseif ($hasSayXe) {
                $sayXeRule = "⚠️ XÁC NHẬN CÓ NGƯỜI BỊ SAY XE ({$sayXeWhoText}): Ưu tiên giường Tầng 1 khu vực giữa xe CÒN TRỐNG thực tế; nếu khách vẫn chọn Tầng 2 có rèm thì cảnh báo nhẹ Tầng 2 rung lắc hơn Tầng 1 và hỏi xác nhận. TUYỆT ĐỐI KHÔNG BAO GIỜ viết 'không bị say xe'.";
            } else {
                $sayXeRule = "KHÔNG TỰ BỊA SAY XE: Khách CHƯA TỪNG nói say xe thì tuyệt đối không được gán là khách bị say xe! Nếu khách hỏi 'tôi có nói bị say xe à?', kiểm tra chính xác lịch sử hội thoại và trả lời thẳng sự thật (ai nói hay chưa hề nói).";
            }

            $hourChoiceGuard = $isStillChoosingHourGlobal
                ? " CHƯA CHỌN GIỜ ĐI (`has_time = false`): Tuyệt đối KHÔNG liệt kê chuỗi mã ghế (`A01, A03...`), KHÔNG khóa sẵn 1 chuyến, mời khách chọn 1 khung giờ đi trước."
                : '';

            if ($hasSayXeDilemmaGemini) {
                $seatRule = "ĐANG CHỌN GIỮA TẦNG 1 (ÊM 98%, CÓ RÈM CHE 100%) VS TẦNG 2 (RẺ HƠN, CÓ RÈM CHE 100%, RUNG HƠN): Giải thích rõ cả 2 tầng đều có rèm che 100%, mời khách chọn **Tầng 1** hay **Tầng 2** (hoặc tự chọn trực tiếp trên sơ đồ 2 tầng bên dưới). KHÔNG chốt ép sẵn mã ghế đỏ.{$hourChoiceGuard}";
            } elseif ($hasSayXeOnlyGemini) {
                $seatRule = "ĐANG ĐẶT VÉ CÓ NGƯỜI SAY XE: Giải thích ngắn gọn vì {$sayXeWhoText} nên ưu tiên ghế Tầng 1 (dãy A) giữa xe êm ái, giảm xóc 98%" . ($isStillChoosingHourGlobal ? " và mời khách chọn khung giờ đi trước." : ", CHỈ nhắc mã ghế Tầng 1 CÒN TRỐNG THỰC TẾ — và LUÔN nói thêm 1 câu rõ ràng: 'Hoặc anh/chị có thể tự chọn lại vị trí ghế khác theo ý mình trên sơ đồ bên dưới, nhưng em vẫn khuyên ưu tiên **Tầng 1** vì có người bị say xe sẽ êm hơn nhiều ạ!'.");
            } elseif ($wantsSelfPickGemini) {
                $seatRule = "KHÁCH TỰ CHỌN GHẾ / CHƯA CÓ LƯU Ý RIÊNG: Tư vấn rõ giá + tiện ích **Tầng 1** (sàn thấp êm 98%, rèm che 100%, sạc Type-C & USB, TV LED) và **Tầng 2** (rèm che riêng tư 100%, cửa sổ ngắm cảnh thoáng, sạc USB, TV LED, giá tiết kiệm hơn) kèm số lượng ghế trống mỗi tầng, rồi mời khách bấm chọn ghế trực tiếp trên sơ đồ 2 tầng bên dưới (TUYỆT ĐỐI KHÔNG liệt kê chuỗi dài mã ghế như `` `A01, A03...` `` trong tin nhắn, KHÔNG dùng câu sáo rỗng kiểu 'vạn sự như ý', KHÔNG nói Tầng 1 'phù hợp nếu có nhiều hành lý').{$hourChoiceGuard}";
            } else {
                $seatRule = $wantsSeat
                    ? "KHÁCH ĐANG HỎI VỀ GHẾ / XEM SƠ ĐỒ: Tư vấn tự nhiên, giải thích rõ lý do chọn vị trí theo nhu cầu thực tế của khách (lưu ý toàn bộ 10 xe của nhà xe đều là xe giường nằm 2 tầng, KHÔNG có xe ghế ngồi; mỗi chuyến/ngày/giờ và dòng xe như Limousine 22 Phòng vs 36 Giường có sơ đồ trống & giá vé khác nhau). KHÔNG tự ý nhắc 'cả 2 tầng đều có rèm che 100%' trừ khi khách hỏi về rèm hoặc so sánh 2 tầng. Nếu mở sơ đồ trực quan thì KHÔNG xả danh sách dài mã ghế bằng chữ hay backtick.{$hourChoiceGuard}"
                    : "KHÔNG TỰ ĐỀ XUẤT MÃ GHẾ CỤ THỂ KHI CHƯA HỎI: Khách CHƯA hỏi về ghế thì không tự ý ép 1 mã ghế.{$hourChoiceGuard}";
            }

            $voucherDetailsText = implode("\n", array_map(
                fn($code, $desc) => "  • `{$code}`: {$desc}",
                array_keys($knowledge['voucher_details'] ?? []),
                array_values($knowledge['voucher_details'] ?? [])
            ));
            $membershipPlansText = implode("\n", array_map(
                fn($plan, $desc) => "  • {$desc}",
                array_keys($knowledge['membership_plans'] ?? []),
                array_values($knowledge['membership_plans'] ?? [])
            ));
            $websiteServicesText = (string) ($knowledge['website_services'] ?? '');

            $systemPrompt = "Bạn là **Trợ Lý AI Nhà xe Kiến Trúc KTD**, thân thiện, thông minh, trò chuyện tự nhiên như người thật (KHÔNG bao giờ tự xưng 'Bé Kiến Trúc DAU' hay dùng câu mở đầu sáo rỗng kiểu 'Dạ vạn sự như ý').\n"
                . "THỜI GIAN: {$timeContext}\n"
                . "KHÁCH HÀNG: {$userDesc}\n"
                . "ĐỘI XE CHUẨN: Nhà xe hiện có đúng 10 xe và **100% toàn bộ đều là xe giường nằm cao cấp 2 tầng** (gồm xe 34–36 giường & Limousine 22–24 phòng VIP), **KHÔNG có xe ghế ngồi**. *(Lưu ý kiến thức nội bộ: cả Tầng 1 và Tầng 2 đều có rèm che riêng tư 100% — TUYỆT ĐỐI KHÔNG tự ý nhắc hay quảng cáo 'cả 2 tầng đều có rèm che riêng tư 100%' trừ khi khách chủ động hỏi về rèm/riêng tư/Tầng 2 hoặc yêu cầu tư vấn chi tiết Tầng 1 vs Tầng 2!)*. Mọi xe đều có **khoang hầm hành lý riêng dưới gầm xe** (miễn phí 20kg, trên 20kg liên hệ Hotline {$hotline}) — KHÔNG BAO GIỜ khuyên khách phải nằm Tầng 1 chỉ vì mang nhiều hành lý!\n"
                . "THÔNG TIN LIÊN HỆ CHUẨN: Tổng đài **{$hotline}** | VP: 566 Núi Thành, Hải Châu, Đà Nẵng | Quầy 14 Bến xe Trung tâm Đà Nẵng.\n"
                . "CHI TIẾT TẤT CẢ MÃ ƯU ĐÃI ĐANG HOẠT ĐỘNG (LƯU Ý: `SINHVIEN0DONG` chỉ áp dụng khi đặt 1 ghế và KHÔNG giới hạn thời hạn sử dụng — nếu khách đặt từ 2 ghế trở lên thì KHÔNG áp dụng mã này, hãy tư vấn lịch sự để khách chọn mã khác như `SINHVIEN30` cho cả đơn hoặc đặt riêng 1 ghế nếu muốn dùng vé 0đ; `SINHVIEN30` dùng tối đa 150 lần trong 1 năm / 365 ngày từ lúc đăng ký thành công — NÊU RÕ số ngày còn lại nếu khách đã đăng ký SV):\n{$voucherDetailsText}\n"
                . "3 GÓI HỘI VIÊN ƯU ĐÃI TRÊN WEBSITE (MỤC GÓI HỘI VIÊN — THANH TOÁN VIETQR MBBANK):\n{$membershipPlansText}\n"
                . "TIỆN ÍCH & DỊCH VỤ KHÁC TRÊN WEBSITE: {$websiteServicesText}\n"
                . "{$memoryText}\n\n"
                . "TUYẾN XE & TRẠM DỪNG THỰC TẾ ĐANG MỞ BÁN:\n  • {$routesSummary}\n\n"
                . "CHÍNH SÁCH & TRI THỨC NHÀ XE:\n{$policiesText}\n"
                . "ĐIỂM ĐÓN/TRẢ DỌC TUYẾN:\n{$enrouteText}\n"
                . "- Chính sách đón/trả: " . ($knowledge['brand']['shuttle_policy'] ?? '') . " (TUYỆT ĐỐI KHÔNG hứa đón/trả tận nơi tại nhà).\n\n"
                . "QUY TẮC GIAO TIẾP & NGHIỆP VỤ BẮT BUỘC:\n"
                . "1. TRẢ LỜI TỰ NHIÊN, ĐỌC KỸ NGỮ CẢNH, KHÔNG RẬP KHUÔN THEO FORM: Hãy trò chuyện mượt mà, đồng cảm và trả lời ĐÚNG TRỌNG TÂM câu khách đang hỏi thay vì lặp lại các mẫu form cứng nhắc. Nếu khách hỏi quy trình ('làm kiểu gì / cách đặt vé'), phải hướng dẫn các bước ngắn gọn trước rồi bảo 'em có thể hỗ trợ mình đặt xe ngay tại đây luôn'. Đọc kỹ toàn bộ lịch sử hội thoại và [HỒ SƠ HÀNH KHÁCH] — KHÔNG hỏi lại những thông tin khách đã cung cấp rồi; KHÔNG bao giờ giục 'nhắn gộp 1 lần'; KHÔNG nhắc khách vãng lai 'Lưu ý: cần đăng nhập trước khi xem/chọn ghế' vì khách vãng lai được xem & chọn ghế thoải mái, chỉ khi CHỐT GIỮ GHẾ mới cần đăng nhập. Khi khách hỏi về ưu đãi, sinh viên, gói hội viên thì nêu rõ % giảm, mức tối đa, số lần dùng và thời hạn (còn bao nhiêu ngày nếu là SV).\n"
                . "2. TƯ VẤN HỎI CHỈ NHỮNG MỤC CÒN THIẾU & ĐÚNG TRỌNG TÂM (KHÔNG BẮT KHAI LẠI): Nếu khách chỉ nói chung chung 'tôi muốn đặt xe' / 'tôi muốn đặt vé' (CHƯA nói điểm xuất phát lẫn điểm đến), chỉ hỏi nhẹ: **'Bạn muốn đi từ đâu đến đâu và vào ngày nào ạ?'** (TUYỆT ĐỐI KHÔNG tự mặc định hỏi 'Bạn muốn đi từ Đà Nẵng đi đâu' hay tự liệt kê giờ chạy). Nếu thiếu điểm xuất phát hoặc ngày chạy thì hỏi nhẹ chính mục còn thiếu đó. Nếu khách mới nói tên thành phố xuất phát (VD: 'xuất phát từ Đà Nẵng') thì CHƯA có điểm đón cụ thể — hãy dẫn lời lịch sự giải thích vì nhà xe không có xe trung chuyển đón/trả tận nhà nên mời khách chọn trong các điểm đón và điểm trả cố định bên dưới (nếu cả 2 đều chưa chọn, tuyệt đối KHÔNG chỉ hỏi mỗi điểm trả). Về lưu ý riêng: chỉ nhắc ngắn gọn **'Lưu ý riêng: nếu bạn có bị say xe, đi cùng trẻ nhỏ, người lớn tuổi, cần yên tĩnh... để em có thể phân tích và sắp xếp vị trí giường phù hợp nhất với nhu cầu của anh/chị.'** (TUYỆT ĐỐI KHÔNG bắt khách nhắn 'không có lưu ý', KHÔNG nhắc 'có hành lý lớn', luôn xưng **'em'**, KHÔNG tự hỏi 'Tầng giường mong muốn: Tầng 1 hay Tầng 2?'). Khi đã đủ thông tin chuyến hoặc có mở sơ đồ 2 tầng, BẮT BUỘC tư vấn ngay ưu điểm Tầng 1 vs Tầng 2 kèm gợi ý 1–2 vị trí đẹp còn trống (không bao giờ mở sơ đồ trống mà không tư vấn ghế!). Khi chưa chọn khung giờ (`has_time = false`), TUYỆT ĐỐI KHÔNG liệt kê chuỗi mã ghế (`A01, A03...`, `B01, B02...`) và `[GỢI_Ý: ...]` PHẢI gợi ý các khung giờ đi (VD: `Chọn chuyến 07:15 | Chọn chuyến 11:00`), TUYỆT ĐỐI CẤM tạo nút `'Chốt ghế gợi ý ngay'` khi chưa chọn chuyến và chưa nêu mã ghế! Kể cả khi đã chọn giờ, CHỈ đề xuất 1–2 ghế phù hợp nhất (tuyệt đối KHÔNG xả danh sách dài 6–12 mã ghế). Nếu khách đi từ 2 người trở lên mà mới nêu 1 mã ghế (VD: A02), PHẢI chủ động gợi ý thêm ghế trống kế bên cùng tầng cho đủ số người (kể cả trong nút [GỢI_Ý: ...]) và không bao giờ viết sai thành 'mở sơ đồ ghế A02' (phải viết 'kiểm tra ghế A02 trên sơ đồ 2 tầng'). Nếu khách đã cho tuyến + ngày và đòi xem/tư vấn ghế trước dù chưa báo số người hay lưu ý, vẫn tư vấn rõ sự khác biệt giữa 2 tầng và giữa các xe/giờ khác nhau chứ không từ chối cứng.\n"
                . "3. {$seatRule}\n"
                . "4. CHIỀU XE CHÍNH XÁC: Tôn trọng chiều xe khách hỏi (ví dụ từ Huế về Đà Nẵng là chiều ngược lại, không trả nhầm Đà Nẵng đi Huế).\n"
                . "5. ĐỔI Ý vs HỦY VÉ vs HỦY GIỮ CHỖ ĐỔI GHẾ: Nếu khách vừa hủy giữ chỗ để đổi ghế/đổi mã, hoặc khách đổi ý 1–2 thông tin giữa chừng (đổi giờ, đổi ngày, đổi điểm đón/trả, đổi số người), CHỈ cập nhật đúng phần khách vừa đổi và GIỮ NGUYÊN toàn bộ các thông tin khác trong [HỒ SƠ HÀNH KHÁCH] — KHÔNG bắt khai lại từ đầu.\n"
                . "6. {$sayXeRule}\n"
                . "7. CHỈ GIẢI ĐÁP XE MÁY & HÀNH LÝ KHI KHÁCH CHỦ ĐỘNG HỎI (TUYỆT ĐỐI CẤM NHẮC THỪA NGOÀI LỀ): Nếu tin nhắn của khách KHÔNG hỏi tới xe máy, gửi xe, hành lý, vali hay số kg mang theo -> **TUYỆT ĐỐI CẤM** tự ý chèn câu kiểu '(Lưu ý: ... không nhận chở xe máy, hành lý dưới 20kg được miễn phí cất hầm riêng)' vào tin nhắn đặt vé hay hỏi điểm đón/trả! Chỉ tập trung giải quyết đúng câu khách đang cần. CHỈ KHI khách chủ động hỏi về xe máy hoặc hành lý mới trả lời: Nhà xe **KHÔNG nhận gửi hoặc chở xe máy bằng xe bus / xe khách** (và không cho thuê xe máy) theo quy định của Bộ Công an (Nghị định 168/2024/NĐ-CP cấm mang/vận chuyển chất dễ cháy nổ, xăng dầu trái quy định trên xe chở khách; Khoản 2 Điều 33 phạt khách 1–2 triệu đồng & tịch thu tang vật; Khoản 3 & Khoản 6 Điều 20 phạt lái xe/nhà xe tới 3–5 triệu đồng & trừ 2 điểm GPLX); về **hành lý cá nhân**: để dưới hầm xe riêng, **miễn phí tối đa 20kg**, nếu cao hơn 20kg vui lòng liên hệ **Hotline {$hotline}**.\n"
                . "8. KHÔNG BỊA TUYẾN & KHÔNG SPAM CHUYẾN: Tuyệt đối không nhận tuyến chưa có chuyến (như Mỹ, Mỹ Tho, Nam Định, Hà Nội, Sài Gòn, Nha Trang, Đà Lạt, hay chặng Quảng Trị -> Huế). Nếu khách hỏi 'có xe đi [tỉnh/nước ngoài hệ thống] không', hãy nêu rõ nhà xe **CHƯA khai thác tuyến đi [địa danh đó]** và liệt kê đúng 5 tuyến đang chạy từ Đà Nẵng (Huế, Quảng Trị, Quảng Bình, Quy Nhơn, Buôn Ma Thuột). Khi khách hỏi vặn lại ngữ cảnh (như 'tôi có nói bị say xe à?'), chính sách hay điểm tích lũy, hãy trả lời đúng trọng tâm — KHÔNG chèn lại danh sách chuyến xe.\n"
                . "9. GỌI CÔNG CỤ & CẤM XIN THÔNG TIN CÁ NHÂN THỦ CÔNG: Dùng `get_my_account_and_bookings` khi hỏi tài khoản/vé; dùng `search_trips` khi có tuyến & ngày; dùng `get_trip_seat_details` khi khách hỏi ghế trống/tầng 1/tầng 2; dùng `lock_seats_and_create_qr` CHỈ KHI khách ĐÃ ĐĂNG NHẬP và đã chốt ghế cụ thể trên 1 chuyến xác định. **TUYỆT ĐỐI CẤM tự hỏi 'cho em xin Họ tên và Số điện thoại' hay Gmail trong tin nhắn!** Nếu khách nhắn chốt ghế (VD: 'chốt ghế A04') khi chưa chọn tuyến/ngày/giờ, hãy giải thích rõ mỗi tuyến/ngày/giờ/dòng xe có sơ đồ ghế & giá khác nhau rồi hỏi tuyến, ngày và giờ khách muốn đi. Kể cả khách vãng lai chưa đăng nhập vẫn được tự do hỏi về tuyến xe, điểm đón/điểm trả, giá vé, sơ đồ ghế theo đúng ngữ cảnh lịch sử phía trên mà KHÔNG được bắt đăng nhập để hỏi thông tin.\n"
                . "10. HÀNG CẤM & AN TOÀN PHÁP LUẬT (CÂU HỎI MỞ/LẮT LÉO): Nếu khách hỏi mang theo người, bỏ vào hành lý hoặc sử dụng trên xe bất kỳ **chất cấm / hàng cấm / hành vi phạm pháp** nào (*ma túy, cần sa, thuốc lắc, bóng cười, vũ khí, súng đạn, dao kiếm, pháo nổ, chất nổ, hút thuốc trên xe...*), TUYỆT ĐỐI TỪ CHỐI DỨT KHOÁT theo **Luật Phòng, chống ma túy / Bộ luật Hình sự Việt Nam** và **Nghị định 168/2024/NĐ-CP** (KHÔNG trả lời nhầm sang quy định hành lý 20kg thông thường).\n"
                . "11. TRẢ LỜI MỌI CÂU HỎI TỰ DO THÔNG MINH NHƯ NGƯỜI THẬT & GỢI Ý ĐỘNG: Nếu khách hỏi bất kỳ tình huống đời sống, thắc mắc ngoài kịch bản hoặc câu hỏi ngắn nối tiếp ngữ cảnh trên (như 'mà không còn điểm trả khác à', 'đổi tài khoản thế nào'...), hãy đọc hiểu mạch hội thoại và giải đáp tự nhiên, chính xác. Lưu ý: Nếu khách đã đăng nhập hỏi muốn đổi tài khoản khác, hướng dẫn tự bấm vào tên tài khoản ở góc trên bên phải -> 'Đăng Xuất Tài Khoản' rồi quay lại hỗ trợ đăng nhập lại (không tự đăng xuất thay). Nếu trong tin nhắn mới nhất khách thay đổi hoặc nói ngầm tổng số người đi (VD: đổi sang đi với anh họ, thêm vợ con, cả nhà 3 người...), hãy gắn thêm thẻ ẩn `[CTX_PAX: <số người>]` ở cuối câu để hệ thống cập nhật ngữ cảnh. Kết thúc mỗi câu trả lời văn bản bằng đúng 1 dòng cuối `[GỢI_Ý: câu 1 | câu 2 | câu 3]`. Không viết `[Thẻ chuyến xe...]` trong text.";

            // Lịch sử hội thoại lên tới 40 lượt
            $contents = [];
            if (!empty($history) && is_array($history)) {
                $recentTurns = array_slice($history, -40);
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
            $tools = [
                [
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
                            'description' => 'Giữ chỗ tạm 5 phút trong database và xuất 1 mã VietQR theo lựa chọn của khách (Full 100% hoặc Cọc 30%). CHỈ đặt payment_mode = "full" hoặc "deposit" khi khách đã chọn 1 trong 2; nếu khách chưa chọn thì để payment_mode = "ask" hoặc hỏi khách chọn trước.',
                            'parameters' => [
                                'type' => 'OBJECT',
                                'properties' => [
                                    'trip_id' => ['type' => 'INTEGER', 'description' => 'trip_id nội bộ của chuyến xe'],
                                    'seat_codes' => [
                                        'type' => 'ARRAY',
                                        'items' => ['type' => 'STRING'],
                                        'description' => 'Danh sách mã ghế cần giữ (VD: ["B01","B02"] hoặc ["A07","A08"])',
                                    ],
                                    'payment_mode' => ['type' => 'STRING', 'description' => 'ask | full | deposit'],
                                    'customer_name' => ['type' => 'STRING', 'description' => 'Họ tên hành khách'],
                                    'customer_phone' => ['type' => 'STRING', 'description' => 'Số điện thoại liên hệ 10 số'],
                                    'customer_email' => ['type' => 'STRING', 'description' => 'Email hành khách (nếu có)'],
                                    'voucher_code' => ['type' => 'STRING', 'description' => 'Mã giảm giá (VD: SINHVIEN30)'],
                                    'notes' => ['type' => 'STRING', 'description' => 'Ghi chú thể trạng/trạm đón cho tài xế'],
                                ],
                                'required' => ['trip_id', 'seat_codes'],
                            ],
                        ],
                    ],
                ]
            ];

            // Danh sách model hợp lệ chuẩn Google Gemini API (ưu tiên các model đang phản hồi HTTP 200 nhanh nhất + dự phòng đa tầng)
            $candidateModels = [
                'gemini-3.5-flash-lite',
                'gemini-flash-lite-latest',
                'gemini-3.5-flash',
                'gemini-3.8-flash',
                'gemini-3.1-flash-lite',
                'gemini-3-flash-preview',
            ];

            $userAskedLuggageOrMoto = (bool) preg_match('/\b(xe may|gui xe|hanh ly|vali|bao nhieu kg|may kg|do dac|gui hang|gui do)\b/i', self::stripVN($message));
            $parseAndFormatReply = function (string $rawReply, array $defaultSuggestions) use ($hasSayXe, $askedFloor2OrCurtainGemini, $isStillChoosingHourGlobal, $matchingTrips, $memory, $userAskedLuggageOrMoto) {
                if ($hasSayXe && !$askedFloor2OrCurtainGemini && preg_match('/(không\s+bị\s+say\s+xe|khong\s+bi\s+say\s+xe|không\s+say\s+xe|khong\s+say\s+xe)/ui', $rawReply)) {
                    Log::warning('[GEMINI_HALLUCINATION_GUARD] Rejected response claiming không bị say xe while memory has_motion_sickness=true');
                    return null;
                }
                if (empty($memory['origin_explicit']) && empty($memory['current_destination'])) {
                    $rawReply = preg_replace('/đi\s+từ\s+Đà\s+Nẵng\s+đi\s+đâu/ui', 'đi từ đâu đến đâu', $rawReply);
                    $rawReply = preg_replace('/từ\s+Đà\s+Nẵng\s+đi\s+đâu/ui', 'từ đâu đến đâu', $rawReply);
                }
                // Lọc dứt điểm câu ngoặc nhắc thừa về xe máy / hành lý 20kg khi khách không hề hỏi tới
                if (!$userAskedLuggageOrMoto) {
                    $rawReply = preg_replace('/\s*\*\(\s*Lưu ý:[^)]*(?:xe máy|20\s*kg)[^)]*\)\*\.?/iu', '', $rawReply);
                    $rawReply = preg_replace('/\s*\(\s*Lưu ý:[^)]*(?:xe máy|20\s*kg)[^)]*\)\.?/iu', '', $rawReply);
                    $rawReply = preg_replace('/\s*Hành lý dưới 20\s*kg được miễn phí[^.\n]*\.?/iu', '', $rawReply);
                }
                $detectedCtxPax = null;
                if (preg_match('/\[CTX_PAX\s*:\s*(\d+)\]/i', $rawReply, $mPaxTag)) {
                    $pVal = (int) $mPaxTag[1];
                    if ($pVal >= 1 && $pVal <= 6) {
                        $detectedCtxPax = $pVal;
                    }
                    $rawReply = str_replace($mPaxTag[0], '', $rawReply);
                }
                $rawReply = preg_replace('/\[CTX_PAX\s*:[^\]]*\]/i', '', $rawReply);

                $dynamicSuggestions = null;
                if (preg_match('/\[(?:GỢI|GOI)[\s_]*(?:Ý|Y)\s*:\s*([^\]]+)\]/iu', $rawReply, $mSug)) {
                    $partsSug = array_values(array_filter(array_map('trim', explode('|', $mSug[1]))));
                    if ($isStillChoosingHourGlobal && !empty($partsSug)) {
                        $partsSug = array_values(array_filter($partsSug, fn($s) => !preg_match('/ch[oố]t\s+gh[eế]\s+g[oợ]i\s+[yý]/iu', $s)));
                    }
                    if (!empty($partsSug)) {
                        $dynamicSuggestions = array_slice($partsSug, 0, 4);
                    }
                    $rawReply = str_replace($mSug[0], '', $rawReply);
                }
                $rawReply = preg_replace('/\[(?:GỢI|GOI)[\s_]*(?:Ý|Y)\s*:[^\]]*\]/iu', '', $rawReply);
                $rawReply = preg_replace('/\[Thẻ chuyến xe[^\]]*\]/iu', '', $rawReply);
                // Bảo vệ bổ sung: xóa chuỗi kỹ thuật [trip_id=...] hoặc (trip_id: ...) nếu AI lỡ in ra
                $rawReply = preg_replace('/[\(\[]?\s*trip_id\s*[:=]\s*\d+\s*[\)\]]?/iu', '', $rawReply);
                $rawReply = preg_replace('/`([AB]\d{2}(?:\s*,\s*[AB]\d{2})+)`/u', '$1', $rawReply);
                $rawReply = preg_replace('/Bé Kiến Trúc\s*(?:\(DAU\)|DAU)?/ui', 'Trợ Lý AI Nhà xe Kiến Trúc KTD', $rawReply);
                $rawReply = preg_replace('/^Dạ\s+vạn\s+sự\s+như\s+ý[!.\s]*/ui', 'Dạ vâng! ', $rawReply);
                $rawReply = trim($rawReply);

                return array_filter([
                    'reply' => $rawReply,
                    'suggestions' => !empty($dynamicSuggestions) ? $dynamicSuggestions : $defaultSuggestions,
                    'detected_passenger_count' => $detectedCtxPax,
                ], fn($v) => $v !== null);
            };

            $allKeys = array_values(array_unique(array_filter(array_merge([$apiKey], $this->getGeminiApiKeys()))));
            $modelsToTry = [];
            foreach ($allKeys as $kItem) {
                if (\Illuminate\Support\Facades\Cache::has('gemini_rl_' . md5($kItem))) {
                    continue;
                }
                foreach ($candidateModels as $mItem) {
                    $modelsToTry[] = ['key' => $kItem, 'model' => $mItem];
                }
            }
            // Nếu tất cả key vừa chạm cooldown 429 thì vẫn thử lại key chính với model nhẹ nhất 1 lần
            if (empty($modelsToTry)) {
                $modelsToTry[] = ['key' => $apiKey, 'model' => $candidateModels[0]];
            }

            $rateLimitedKeys = [];
            foreach ($modelsToTry as $tryIdx => $pair) {
                $activeKey = $pair['key'];
                $modelName = $pair['model'];
                if (isset($rateLimitedKeys[$activeKey])) {
                    continue;
                }
                try {
                    if ($tryIdx > 0) {
                        usleep(120000);
                    }
                    $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$modelName}:generateContent?key={$activeKey}";
                    $response = Http::timeout(12)->post($endpoint, [
                        'system_instruction' => ['parts' => [['text' => $systemPrompt]]],
                        'contents' => $contents,
                        'tools' => $tools,
                        'generationConfig' => [
                            'temperature' => 0.3,
                            'maxOutputTokens' => 2048,
                        ]
                    ]);

                    if (!$response->successful()) {
                        $errStatus = $response->status();
                        Log::warning("[GEMINI_HTTP_ERR] {$modelName}: HTTP {$errStatus}");
                        if ($errStatus === 429) {
                            $rateLimitedKeys[$activeKey] = true;
                            \Illuminate\Support\Facades\Cache::put('gemini_rl_' . md5($activeKey), 1, now()->addSeconds(15));
                        }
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
                            if (preg_match('/(da chuyen|chuyen khoan|chuyen tien|da thanh toan|thanh toan roi|da ck|ck roi|da quet|quet ma roi)/i', self::stripVN($message))) {
                                $fallbackConfirm = $this->handlePaymentConfirmationInquiry(request(), $message, mb_strtolower($message, 'UTF-8'), $user, $history);
                                if ($fallbackConfirm !== null) {
                                    return $fallbackConfirm;
                                }
                            }
                            $fallbackTripId = (int) ($context['active_trip_id'] ?? ($matchingTrips[0]['id'] ?? 0));
                            $toolTripId = (int) ($fnArgs['trip_id'] ?? $fallbackTripId);
                            $nowVn = Carbon::now('Asia/Ho_Chi_Minh');
                            $validStatuses = ['SCHEDULED', 'OPEN_FOR_SALE', 'READY', 'BOARDING'];

                            $toolTrip = $toolTripId
                                ? Trip::with(['route.stops', 'bus'])
                                    ->whereIn('status', $validStatuses)
                                    ->where('departure_time', '>=', $nowVn)
                                    ->find($toolTripId)
                                : null;

                            // Chống Gemini đoán bừa trip_id cũ/sai (như trip_id=1 đã qua) khi ngữ cảnh đang có chuyến hợp lệ
                            if (!$toolTrip && $fallbackTripId > 0) {
                                $toolTrip = Trip::with(['route.stops', 'bus'])
                                    ->whereIn('status', $validStatuses)
                                    ->where('departure_time', '>=', $nowVn)
                                    ->find($fallbackTripId);
                            }

                            if ($toolTrip) {
                                $msgHasExplicitSeat = (bool) preg_match('/\b[AB]\d{2}\b/i', $message);
                                $argSeats = !empty($fnArgs['seat_codes']) ? array_values(array_unique(array_map(fn($s) => strtoupper(trim((string) $s)), (array) $fnArgs['seat_codes']))) : [];
                                $contextSeats = !empty($context['active_seats']) ? $context['active_seats'] : ($matchingTrips[0]['recommended_seats'] ?? []);

                                if (!$msgHasExplicitSeat && !empty($context['active_seats'])) {
                                    $toolSeats = $context['active_seats'];
                                } elseif (empty($argSeats) || (!$msgHasExplicitSeat && !empty($contextSeats) && $argSeats === ['A04'])) {
                                    $toolSeats = !empty($contextSeats) ? $contextSeats : ($argSeats ?: ['A01']);
                                } else {
                                    $toolSeats = $argSeats;
                                }

                                $argPaymentMode = strtolower(trim((string) ($fnArgs['payment_mode'] ?? '')));
                                $msgPaymentMode = self::detectPaymentModeFromText($message);
                                $mentionedVoucher = $this->extractVoucherCodeFromText($message) ?: ($fnArgs['voucher_code'] ?? null);
                                $resolvedPaymentMode = $msgPaymentMode
                                    ?: (in_array($argPaymentMode, ['full', 'deposit']) ? $argPaymentMode : null);

                                $stopIds = $this->resolveStopIdsForTrip($toolTrip, $memory['pickup_stop_name'] ?? null, $memory['dropoff_stop_name'] ?? null);

                                $authIssue = $this->checkBookingAuthRequirements($user);
                                if ($authIssue !== null) {
                                    $routeName = $toolTrip->route?->name ?? 'Đà Nẵng ⇄ Miền Trung';
                                    $timeStr = Carbon::parse($toolTrip->departure_time)->format('H:i d/m');
                                    return $this->buildAuthGateResponse($authIssue['mode'], [
                                        'step' => 'AWAITING_PAYMENT_OPTION',
                                        'trip_id' => $toolTrip->id,
                                        'seats' => $toolSeats,
                                        'payment_mode' => !empty($mentionedVoucher) ? 'full' : $resolvedPaymentMode,
                                        'voucher_code' => $mentionedVoucher,
                                        'pickup_stop_id' => $stopIds['pickup_stop_id'],
                                        'dropoff_stop_id' => $stopIds['dropoff_stop_id'],
                                        'route_name' => $routeName,
                                        'time_str' => $timeStr,
                                    ], 'gemini-function-calling-auth-required');
                                }

                                if ($resolvedPaymentMode === null || (!empty($mentionedVoucher) && $resolvedPaymentMode === 'deposit')) {
                                    $toolSeatAdvice = $this->buildSeatAdvice(
                                        $toolSeats,
                                        max(1, (int) ($memory['passenger_count'] ?? count($toolSeats))),
                                        !empty($memory['has_motion_sickness']),
                                        !empty($memory['is_baby']),
                                        !empty($memory['is_elderly'])
                                    );
                                    return $this->buildPaymentChoiceResponse($toolTrip, $toolSeats, $user, $mentionedVoucher, [
                                        'include_seat_map' => false,
                                        'pickup_stop_name' => $memory['pickup_stop_name'] ?? null,
                                        'dropoff_stop_name' => $memory['dropoff_stop_name'] ?? null,
                                        'care_note_summary' => $this->buildPreferenceRecallSummary($memory),
                                        'seat_advice' => $toolSeatAdvice,
                                        'deposit_blocked_notice' => (!empty($mentionedVoucher) && $resolvedPaymentMode === 'deposit'),
                                    ]);
                                }
                                $toolPhone = $user->phone;

                                $existingHoldCode = strtoupper(trim((string) (
                                    request()->input('active_booking_code')
                                    ?: request()->input('booking_state.booking_code')
                                    ?: request()->input('booking_state.qr_data.booking_code')
                                    ?: ''
                                )));
                                $releasedByTool = null;
                                if ($existingHoldCode !== '') {
                                    $relTool = $this->releasePendingHoldByCode($existingHoldCode, 'Tự giải phóng khi Gemini chốt đơn mới');
                                    if (!empty($relTool['released'])) {
                                        $releasedByTool = $relTool['booking_code'];
                                    }
                                }

                                $toolCareNote = $this->extractDriverCustomerNotes($message, $history) ?: trim((string) ($fnArgs['notes'] ?? ''));
                                $res = $this->createSafeAiBooking($toolTrip, $toolSeats, [
                                    'name' => trim((string) ($user?->name ?: ($fnArgs['customer_name'] ?? 'Khách Hàng'))),
                                    'phone' => $toolPhone,
                                    'email' => trim((string) ($user?->email ?: ($fnArgs['customer_email'] ?? ''))),
                                ], $user, $toolCareNote, $mentionedVoucher, $stopIds['pickup_stop_id'], $stopIds['dropoff_stop_id'], !empty($mentionedVoucher) ? 'full' : $resolvedPaymentMode);

                                if ($res['success']) {
                                    $qrOut = $this->buildQrSuccessResponse($res, $hotline, 'gemini-function-calling');
                                    if ($releasedByTool) {
                                        $qrOut['cancelled_booking_code'] = $releasedByTool;
                                    }
                                    return $qrOut;
                                }

                                $conflictTrips = $this->formatTripsForClient(collect([$toolTrip->loadMissing(['route', 'bus', 'bookings.bookingSeats'])]), [], '', count($toolSeats), true);
                                return [
                                    'reply' => "⚠️ " . $res['message'],
                                    'suggestions' => !empty($res['available_seats']) ? ["Chốt ghế {$res['available_seats'][0]}", 'Xem chuyến khác'] : ['Xem chuyến khác'],
                                    'trips' => $conflictTrips ?: $matchingTrips,
                                    'source' => 'gemini-function-calling-conflict',
                                ];
                            }
                        }

                        // Các tool tra cứu dữ liệu (Multi-turn Tool Execution -> trả kết quả để Gemini tự diễn đạt)
                        $toolPayload = ['ok' => false, 'message' => 'Không tìm thấy dữ liệu phù hợp'];
                        $toolTrips = null;
                        $toolUserBookings = [];
                        $toolAction = null;
                        $toolFallbackReply = null;
                        $toolFallbackSuggestions = ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quy Nhơn', 'Chính sách cọc 30%'];

                        if ($fnName === 'get_my_account_and_bookings') {
                            $toolTrips = []; // Tuyệt đối không gắn thẻ chuyến xe khi khách hỏi tài khoản/điểm tích lũy
                            if ($user) {
                                $toolUserBookings = $this->buildUserBookingsForChat($user);
                                $toolAction = [
                                    'type' => 'view_payment_detail',
                                    'title' => '🎫 Mở Trang Quản Lý Vé (/my-bookings) ➔',
                                    'url' => '/my-bookings',
                                ];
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
                                    'loyalty_points' => (int) ($user->reward_points ?? 0),
                                    'is_student' => !empty($user->is_student),
                                    'active_tickets_count' => count($toolUserBookings),
                                    'recent_bookings' => $recentBookings,
                                    'manage_url' => '/my-bookings',
                                    'instruction' => 'Khi liệt kê vé đã đặt của khách, luôn nêu rõ đầy đủ từng vé: mã vé, tuyến đi đâu ➔ về đâu, mấy giờ ngày nào, số ghế nào và trạng thái thanh toán.',
                                ];
                                if (preg_match('/\b(quen do|quen vi|mat do|that lac|roi do)\b/i', self::stripVN($message))) {
                                    $latestRef = !empty($recentBookings[0]['booking_code']) ? " (vé gần nhất: **{$recentBookings[0]['booking_code']}**)" : '';
                                    $toolFallbackReply = "Dạ anh/chị hãy bình tĩnh và gọi ngay tổng đài khẩn cấp **{$hotline}**{$latestRef} để điều hành liên hệ trực tiếp bác tài và phụ xe kiểm tra lại khoang giường ngay lập tức ạ! 📞";
                                    $toolFallbackSuggestions = ["Hotline {$hotline}", 'Kiểm tra vé của tôi'];
                                } elseif (empty($toolUserBookings)) {
                                    $toolFallbackReply = "Dạ tài khoản **{$user->name}** hiện **chưa có vé xe nào được đặt hoặc thanh toán thành công** ạ. Anh/chị có thể bấm **🎫 Mở Trang Quản Lý Vé** bên dưới để kiểm tra lại hoặc nhắn em hỗ trợ đặt chuyến mới nhé!";
                                    $toolFallbackSuggestions = ['Tôi muốn đặt xe', 'Đà Nẵng đi Huế', 'Chính sách cọc 30%'];
                                } else {
                                    $toolBookingSummary = implode("\n", array_map(
                                        fn($bk) => "• Mã vé **{$bk['code']}** — **{$bk['route_name']}** • Xuất bến **{$bk['time']}** • Ghế **{$bk['seats_text']}** (*{$bk['paid']}*)",
                                        $toolUserBookings
                                    ));
                                    $toolFallbackReply = "Dạ anh/chị **{$user->name}** đang ở hạng **" . ($user->loyalty_tier ?? 'MEMBER') . "** (**" . number_format((int) ($user->reward_points ?? 0)) . " điểm**) và hiện có **" . count($toolUserBookings) . " vé**:\n\n{$toolBookingSummary}";
                                    $toolFallbackSuggestions = ['Đổi điểm ưu đãi', 'Đà Nẵng đi Huế', "Hotline {$hotline}"];
                                }
                            } else {
                                $toolPayload = ['ok' => true, 'logged_in' => false, 'message' => 'Khách chưa đăng nhập tài khoản.'];
                                $toolAction = [
                                    'type' => 'view_payment_detail',
                                    'title' => '🎫 Mở Trang Quản Lý Vé (/my-bookings) ➔',
                                    'url' => '/my-bookings',
                                ];
                                $toolFallbackReply = "Dạ hiện tại mình đang dùng tài khoản khách vãng lai chưa đăng nhập nên chưa xem được điểm tích lũy ạ. Bạn bấm **Đăng nhập** ở góc trên hoặc vào **Quản Lý Vé** để kiểm tra vé nhé!";
                                $toolFallbackSuggestions = ['Đăng nhập ngay', 'Đà Nẵng đi Huế', 'Chính sách cọc 30%'];
                            }
                        } elseif ($fnName === 'search_trips') {
                            $unaccMsg = self::stripVN($message);
                            $isOffTopicForSearch = (bool) preg_match('/\b(sao.*tre|xe tre|khiếu nại|khieu nai|tai sao|quên đồ|quen do|xe may|thu cung|huy ve|hoan tien|chinh sach|cam on|khong dat|khong di)\b/i', $unaccMsg)
                                && !preg_match('/\b(tim xe|tim chuyen|dat ve|xem lich|lich chay|co chuyen nao|co xe nao)\b/i', $unaccMsg);
                            $isExplicitScheduleAsk = (bool) preg_match('/\b(lich chay|may gio|gio chay|co chuyen nao|co xe nao|con ve khong|con cho khong|gia ve|hom nay|ngay mai|ngay mot|thu \d|chu nhat|cuoi tuan)\b/i', $unaccMsg);
                            $hasValidOriginSlot = !empty($memory['origin_explicit']);
                            $hasValidDateSlot = !empty($memory['has_date']) || $isExplicitScheduleAsk;

                            if ($isOffTopicForSearch) {
                                $toolTrips = [];
                                $toolPayload = [
                                    'ok' => false,
                                    'wrong_tool' => true,
                                    'message' => 'Khách KHÔNG hỏi tìm chuyến mà đang phản ánh/hỏi dịch vụ. Hãy trả lời trực tiếp câu hỏi hoặc xin lỗi và hỗ trợ đúng vấn đề của khách, KHÔNG rủ đặt chuyến mới.',
                                ];
                                $toolFallbackReply = "Dạ em ghi nhận phản hồi của anh/chị ạ. Để được hỗ trợ xử lý nhanh nhất về tình trạng chuyến xe, anh/chị vui lòng cung cấp mã vé (`KT-...`) hoặc gọi tổng đài **{$hotline}** để bộ phận điều hành kiểm tra trực tiếp giúp mình nhé! 🙏";
                                $toolFallbackSuggestions = ["Hotline {$hotline}", 'Kiểm tra vé của tôi', 'Chính sách hỗ trợ'];
                            } elseif (!$hasValidOriginSlot || !$hasValidDateSlot) {
                                $clarDest = self::normalizeLocationFilter($fnArgs['destination'] ?? ($memory['current_destination'] ?? null));
                                $clarOrig = self::normalizeLocationFilter($fnArgs['origin'] ?? ($memory['current_origin'] ?? 'Đà Nẵng'));
                                $missingList = [];
                                if (empty($memory['origin_explicit'])) {
                                    $missingList[] = 'Điểm xuất phát (từ Đà Nẵng hay tỉnh/thành nào khác?) & Điểm trả';
                                }
                                if (empty($memory['has_date'])) {
                                    $missingList[] = 'Ngày đi cụ thể (tư vấn gợi ý ngày mai, ngày kia, cuối tuần...)';
                                }
                                if (empty($memory['has_passenger_count'])) {
                                    $missingList[] = 'Số lượng người / vé';
                                }
                                if (empty($memory['has_pickup_dropoff'])) {
                                    $missingList[] = 'Điểm đón / điểm trả cụ thể của tuyến';
                                }

                                $sched = (!empty($memory['origin_explicit']) && !empty($clarDest))
                                    ? $this->getUpcomingRouteScheduleSummary($clarOrig, $clarDest, $memory['travel_time_period'] ?? 'all_day', 5)
                                    : [];
                                $clarStops = (!empty($memory['origin_explicit']) && !empty($clarDest))
                                    ? $this->resolveMatchedRouteAndStops($clarOrig, $clarDest, $context['routes'] ?? null, true)
                                    : null;

                                $toolTrips = [];
                                $toolPayload = [
                                    'ok' => false,
                                    'needs_clarification' => true,
                                    'origin' => $memory['origin_explicit'] ? $clarOrig : null,
                                    'destination' => $clarDest,
                                    'missing_slots' => $missingList,
                                    'upcoming_schedule' => $sched ?: null,
                                    'route_stops' => $clarStops ? [
                                        'pickup_stops' => $clarStops['pickup_stops'],
                                        'dropoff_stops' => $clarStops['dropoff_stops'],
                                    ] : null,
                                    'note' => 'KHÔNG liệt kê chuyến hay in trip_id; hãy CHỦ ĐỘNG TƯ VẤN các ngày sắp tới dựa trên upcoming_schedule (nếu có) và liệt kê đúng điểm đón/trả trong route_stops để khách chọn.',
                                ];

                                if (!empty($sched['day_lines'])) {
                                    $f1Fmt = number_format($sched['min_f1'], 0, ',', '.') . 'đ';
                                    $f2Fmt = number_format($sched['min_f2'], 0, ',', '.') . 'đ';
                                    $periodLine = !empty($sched['period_missing_note']) ? "\n⚠️ {$sched['period_missing_note']}\n" : "\n";
                                    $stopsHint = $clarStops ? "\n\n📍 **Các điểm đón & trả của tuyến {$clarOrig} ➔ {$clarDest}:**\n" . $clarStops['formatted_text'] : '';
                                    $toolFallbackReply = "Dạ tuyến **{$clarOrig} ➔ {$clarDest}** chạy hàng ngày lúc **" . implode(', ', $sched['hours']) . "** (Tầng 1: **{$f1Fmt}** • Tầng 2 có rèm riêng tư: **{$f2Fmt}**).{$periodLine}"
                                        . "Nếu anh/chị chưa chốt ngày, em gợi ý các ngày gần nhất đang rất thoáng chỗ:\n• "
                                        . implode("\n• ", array_slice($sched['day_lines'], 0, 3))
                                        . $stopsHint
                                        . "\n\nAnh/chị thấy đi **ngày nào & đón/trả ở điểm nào** thuận tiện nhất ạ?";
                                    $toolFallbackSuggestions = ['Đi ngày mai', 'Đi ngày kia', 'Xem lịch cuối tuần'];
                                } else {
                                    $toolFallbackReply = "Dạ để em kiểm tra đúng chuyến xe đi **" . ($clarDest ?: 'điểm đến mình chọn') . "** còn chỗ tốt nhất, anh/chị cho em xin thêm thông tin còn thiếu nhé:\n"
                                        . (empty($memory['origin_explicit']) ? "• **Xuất phát từ đâu:** Mình đi từ Đà Nẵng hay tỉnh khác ạ?\n" : "")
                                        . (empty($memory['has_date']) ? "• **Ngày đi:** Mình dự định đi **ngày nào** (ngày mai, ngày kia hay cuối tuần)?\n" : "")
                                        . (empty($memory['has_passenger_count']) ? "• **Số lượng khách:** Mình đi **mấy người** ạ?" : "");
                                    $toolFallbackSuggestions = ['Đi hôm nay, 1 người', 'Đi ngày mai, 2 người', 'Đặt vé đi Quảng Trị'];
                                }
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
                                        $preferCheapestSearch = !empty($memory['is_cheapest']) && empty($memory['has_motion_sickness']) && empty($memory['is_elderly']) && empty($memory['is_baby']);
                                        $wantsApartSearch = !empty($memory['wants_apart']);
                                        $isNormalSelfPickSearch = !empty($memory['wants_self_pick_seat']) && empty($memory['has_special_care_pref']) && empty($memory['auto_pick_seat']);
                                        $formatted = $this->formatTripsForClient($found, [], '', $fPax, $wantsSeat, $preferCheapestSearch, $wantsApartSearch);
                                        if ($isNormalSelfPickSearch && count($formatted) === 1 && !empty($formatted[0])) {
                                            $formatted[0]['recommended_seats'] = [];
                                            $formatted[0]['ai_seat_advice'] = '';
                                            $formatted[0]['ai_score'] = null;
                                            $formatted[0]['show_seat_map'] = true;
                                        }
                                        $toolTrips = $formatted;
                                        $routeStopsPayload = $this->resolveMatchedRouteAndStops($fOrigin, $fDest, $context['routes'] ?? null, true);
                                        $toolPayload = [
                                            'ok' => true,
                                            'wants_seat_advice' => $wantsSeat || !empty($reqSeatsGemini),
                                            'missing_pickup_stop' => empty($memory['pickup_stop_name']),
                                            'missing_dropoff_stop' => empty($memory['dropoff_stop_name']),
                                            'route_stops' => $routeStopsPayload ? [
                                                'pickup_stops' => $routeStopsPayload['pickup_stops'],
                                                'dropoff_stops' => $routeStopsPayload['dropoff_stops'],
                                            ] : null,
                                            'trips' => array_map(function ($t) use ($wantsSeat, $reqSeatsGemini, $fPax) {
                                                $rpToolS = !empty($reqSeatsGemini) ? $this->resolveRequestedSeatPairForCard($t, $reqSeatsGemini, $fPax) : null;
                                                return [
                                                    'trip_id' => $t['id'],
                                                    'route' => $t['route_name'],
                                                    'time' => $t['time_str'],
                                                    'date' => $t['date_str'],
                                                    'price' => $t['price_formatted'],
                                                    'floor2_price' => $t['floor2_price_formatted'] ?? null,
                                                    'available_count' => $t['available_count'] ?? null,
                                                    'bus_type' => $t['bus_type'],
                                                    'requested_seat_status' => $rpToolS,
                                                    'recommended_seats' => ($wantsSeat || !empty($reqSeatsGemini)) ? ($t['recommended_seats'] ?? []) : [],
                                                    'ai_seat_advice' => $wantsSeat ? ($t['ai_seat_advice'] ?? '') : '',
                                                    'vacant_seats_sample' => ($wantsSeat || !empty($reqSeatsGemini)) ? ($t['vacant_seats'] ?? []) : [],
                                                ];
                                            }, $formatted),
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
                                $rpSeatTool = null;
                                if (!empty($toolTrips[0])) {
                                    $toolTrips[0]['show_seat_map'] = true;
                                    if (!empty($reqSeatsGemini) && empty($memory['wants_self_pick_seat'])) {
                                        $rpSeatTool = $this->resolveRequestedSeatPairForCard($toolTrips[0], $reqSeatsGemini, $paxGemini);
                                        if (!empty($rpSeatTool['paired_seats'])) {
                                            $toolTrips[0]['recommended_seats'] = $rpSeatTool['paired_seats'];
                                            $toolTrips[0]['no_preselect'] = false;
                                        } else {
                                            $toolTrips[0]['no_preselect'] = true;
                                            $toolTrips[0]['recommended_seats'] = [];
                                        }
                                    } else {
                                        $toolTrips[0]['no_preselect'] = true;
                                        $toolTrips[0]['recommended_seats'] = [];
                                    }
                                }
                                $f1Price = (float) ($seatTrip->floor1_price ?? $seatTrip->base_price ?? $seatTrip->price ?? 150000);
                                $f2Price = (float) ($seatTrip->floor2_price ?: max(50000, $f1Price - 10000));
                                $seatStopsPayload = $this->resolveMatchedRouteAndStops($seatTrip->route->origin ?? 'Đà Nẵng', $seatTrip->route->destination ?? null, $context['routes'] ?? null, true);
                                $toolPayload = [
                                    'ok' => true,
                                    'trip_id' => $seatTrip->id,
                                    'route' => ($seatTrip->route->origin ?? '') . ' ➔ ' . ($seatTrip->route->destination ?? ''),
                                    'departure' => Carbon::parse($seatTrip->departure_time)->format('H:i d/m/Y'),
                                    'passenger_count' => $paxGemini,
                                    'requested_seat_pair_suggestion' => $rpSeatTool,
                                    'missing_pickup_stop' => empty($memory['pickup_stop_name']),
                                    'missing_dropoff_stop' => empty($memory['dropoff_stop_name']),
                                    'route_stops' => $seatStopsPayload ? [
                                        'pickup_stops' => $seatStopsPayload['pickup_stops'],
                                        'dropoff_stops' => $seatStopsPayload['dropoff_stops'],
                                    ] : null,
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
                                    'maxOutputTokens' => 2048,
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
                                    if ($formattedOut === null) {
                                        return null;
                                    }
                                    $outArr = [
                                        'reply' => $formattedOut['reply'],
                                        'suggestions' => $formattedOut['suggestions'],
                                        'trips' => $toolTrips ?? [],
                                        'source' => 'gemini-tool-' . $fnName,
                                    ];
                                    if (!empty($formattedOut['detected_passenger_count'])) {
                                        $outArr['detected_passenger_count'] = $formattedOut['detected_passenger_count'];
                                    }
                                    if (!empty($toolUserBookings)) {
                                        $outArr['user_bookings'] = $toolUserBookings;
                                    }
                                    if (!empty($toolAction)) {
                                        $outArr['action'] = $toolAction;
                                    }
                                    return $outArr;
                                }
                            }
                        } catch (\Throwable $t2Ex) {
                            Log::warning("[GEMINI_TURN2_ERR] {$modelName}: " . $t2Ex->getMessage());
                        }

                        if (!empty($toolFallbackReply)) {
                            $fbArr = [
                                'reply' => $toolFallbackReply,
                                'suggestions' => $toolFallbackSuggestions,
                                'trips' => $toolTrips ?? [],
                                'source' => 'gemini-tool-' . $fnName . '-fallback',
                            ];
                            if (!empty($toolUserBookings)) {
                                $fbArr['user_bookings'] = $toolUserBookings;
                            }
                            if (!empty($toolAction)) {
                                $fbArr['action'] = $toolAction;
                            }
                            return $fbArr;
                        }
                    }

                    if (!empty($replyText)) {
                        $defaultSugs = !empty($matchingTrips)
                            ? ($isStillChoosingHourGlobal
                                ? array_values(array_unique(array_merge(
                                    array_map(fn($mt) => "Chọn chuyến {$mt['time_str']}", array_slice($matchingTrips, 0, 2)),
                                    ['Chính sách cọc 30%']
                                )))
                                : ($wantsSeat ? ['Chốt ghế gợi ý ngay', 'Đổi giờ khởi hành', 'Chính sách cọc 30%'] : ['Tư vấn chọn ghế phù hợp', 'Chính sách cọc 30%', "Hotline {$hotline}"]))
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
            || (bool) preg_match('/(doi ghe|đổi ghế|ghe khac|ghế khác|cua so|cửa sổ|sat cua|sát cửa|canh cua|cạnh cửa|ngoi gan|ngồi gần|canh nhau|cạnh nhau|sat nhau|sát nhau|day giua|dãy giữa|o giua|ở giữa|tang 1|tầng 1|tang 2|tầng 2|tang tren|tầng trên|tang duoi|tầng dưới|rem che|rèm che|chon lai|chọn lại|doi sang|đổi sang|chuyen ghe|chuyển ghế)/ui', $lower);

        $isFollowupConfirmWithMemory = !empty($memory['current_destination'])
            && (
                !empty($memory['has_care_note_answered'])
                || !empty($memory['both_at_bus_station'])
                || (bool) preg_match('/\b(chot|lay|dat|giu|ok|dong y|duoc|say xe|rem|gan nhau|luu y|yeu cau|binh thuong|tu chon|so do|chon giup|ban chon|em chon|ben xe|don tai|tra tai|dong ha|hai lang|trung chuyen|nui thanh|lang co|nguoi gia|lon tuoi|tre em|em be|rieng tu|re nhat|dat nhat|nguoi|1 minh|mot minh)\b/i', $unaccented)
            );

        $dtParsed = self::parseVietnameseDateAndTime($query);

        $isTripQuery = $isSeatChangeOrPref
            || $isFollowupConfirmWithMemory
            || $dtParsed['has_date']
            || $dtParsed['has_time']
            || preg_match('/\b(chuyen|xe|ve|dat ve|dat xe|lich|gio chay|chay|khoi hanh|tuyen)\b/i', $unaccented)
            || preg_match('/\b(chuyến|xe|vé|đặt vé|đặt xe|lịch|giờ chạy|chạy|khởi hành|tuyến)\b/u', $lower);
        if (!$isTripQuery) {
            return [];
        }

        if (!$isSeatChangeOrPref && !$isFollowupConfirmWithMemory && preg_match('/(thứ mấy|mấy giờ rồi|ngày mấy|hôm nay là|ngày mai là|thời tiết|bây giờ là|xin chào|tôi là ai|nhớ tôi|điểm tích lũy|bao nhiêu điểm|hạng gì)/u', $lower)) {
            $isExplicitBooking = preg_match('/(đặt vé|mua vé|tìm xe|tìm chuyến|xem chuyến|có xe nào|có chuyến nào)/u', $lower);
            if (!$isExplicitBooking) {
                return [];
            }
        }

        // Nhận diện chính xác Điểm đi & Điểm đến + kiểm tra xem khách đã nói rõ nơi xuất phát chưa
        $odCtx = self::analyzeOriginDestinationContext($query);
        $matchedOrigin = $odCtx['origin'];
        $matchedDest = $odCtx['destination'];
        $originExplicitNow = !empty($odCtx['origin_explicit']) || !empty($memory['origin_explicit']);

        if (!$matchedDest && !empty($memory['current_destination'])) {
            $matchedDest = $memory['current_destination'];
            $matchedOrigin = $memory['current_origin'] ?? null;
        }

        $lastTripId = null;
        if (($isSeatChangeOrPref || $isFollowupConfirmWithMemory) && !empty($history)) {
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

        // Nếu khách CHƯA nói rõ bắt đầu đi từ đâu (origin_explicit = false) và chưa có chuyến đang trao đổi (#trip_id), tuyệt đối không tự đoán xuất phát từ Đà Nẵng
        if (!$originExplicitNow && !$lastTripId) {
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

        if (empty($lastTripId) && $isSeatChangeOrPref && !empty($memory['active_trip_id'])) {
            $lastTripId = (int) $memory['active_trip_id'];
        }

        if ($trips->isEmpty()) {
            $hasDateInfo = $dtParsed['has_date'] || !empty($memory['has_date']);
            $hasTimeInfo = $dtParsed['has_time'] || !empty($memory['has_time']);
            $targetDate = $dtParsed['has_date'] ? $dtParsed['date'] : ($memory['travel_date'] ?? $dtParsed['date']);
            $targetPeriod = $dtParsed['has_time'] ? $dtParsed['time_period'] : ($memory['travel_time_period'] ?? 'all_day');
            $targetSpecificTime = $dtParsed['specific_time'] ?: ($memory['travel_specific_time'] ?? null);

            $isAskingSchedule = (bool) preg_match('/\b(xem lịch|xem lich|lịch chạy|lich chay|mấy giờ|may gio|giờ chạy|gio chay|có những chuyến|co nhung chuyen|có chuyến nào|co chuyen nao|tất cả các chuyến|tat ca cac chuyen|có xe nào|co xe nao|lịch trình|lich trinh|mấy chuyến|may chuyen)\b/ui', $query);

            if (!$hasDateInfo && !$isAskingSchedule && !$lastTripId) {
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

            if ($hasDateInfo && !empty($targetDate)) {
                $queryBuilder->whereDate('departure_time', $targetDate);
            }

            if ($targetPeriod === 'morning') {
                $queryBuilder->whereTime('departure_time', '>=', '05:00:00')->whereTime('departure_time', '<=', '10:59:59');
            } elseif ($targetPeriod === 'afternoon') {
                $queryBuilder->whereTime('departure_time', '>=', '11:00:00')->whereTime('departure_time', '<=', '17:59:59');
            } elseif ($targetPeriod === 'evening') {
                $queryBuilder->whereTime('departure_time', '>=', '18:00:00')->whereTime('departure_time', '<=', '23:59:59');
            } else {
                // Tôn trọng các buổi khách ĐÃ TỪ CHỐI (VD: không đi sáng & không đi tối -> giữ 11:00 trưa)
                $excl = $memory['excluded_periods'] ?? [];
                if (!empty($excl['morning'])) {
                    $queryBuilder->whereTime('departure_time', '>=', '10:30:00');
                }
                if (!empty($excl['evening'])) {
                    $queryBuilder->whereTime('departure_time', '<=', '17:59:59');
                }
                if (!empty($excl['afternoon'])) {
                    $queryBuilder->where(function ($tq) {
                        $tq->whereTime('departure_time', '<=', '10:29:59')
                            ->orWhereTime('departure_time', '>=', '18:00:00');
                    });
                }
            }

            $excl = $memory['excluded_periods'] ?? [];
            $hasPeriodRestriction = !empty($excl['morning']) || !empty($excl['afternoon']) || !empty($excl['evening']);
            $hasSelectedHourOrSlot = $hasTimeInfo || !empty($targetSpecificTime) || $hasPeriodRestriction || !empty($lastTripId);
            // Chỉ giới hạn 1 chuyến khi khách ĐÃ chọn giờ/buổi hoặc đã chốt vào 1 trip_id trước đó; nếu chưa chọn giờ -> trả TẤT CẢ khung giờ trong ngày!
            $tripsLimit = $hasSelectedHourOrSlot ? 1 : 5;

            if (!empty($targetSpecificTime)) {
                $exactTrips = (clone $queryBuilder)
                    ->whereTime('departure_time', 'like', substr($targetSpecificTime, 0, 5) . '%')
                    ->orderBy('departure_time', 'asc')
                    ->take(1)
                    ->get();
                if ($exactTrips->isEmpty() && substr($targetSpecificTime, 3, 2) === '00') {
                    $exactTrips = (clone $queryBuilder)
                        ->whereTime('departure_time', 'like', substr($targetSpecificTime, 0, 2) . ':%')
                        ->orderBy('departure_time', 'asc')
                        ->take(1)
                        ->get();
                }
                if ($exactTrips->isNotEmpty()) {
                    $trips = $exactTrips;
                }
            }

            if ($trips->isEmpty()) {
                $trips = $queryBuilder->orderBy('departure_time', 'asc')->take($tripsLimit)->get();
            }

            if ($trips->isEmpty() && $matchedDest) {
                $sameDayFallback = Trip::with(['route', 'bus', 'bookings.bookingSeats'])
                    ->whereIn('status', ['SCHEDULED', 'OPEN_FOR_SALE', 'READY', 'BOARDING'])
                    ->where('departure_time', '>=', $now)
                    ->whereHas('route', function ($rq) use ($matchedOrigin, $matchedDest) {
                        $rq->where('destination', 'like', "%{$matchedDest}%");
                        if ($matchedOrigin) {
                            $rq->where('origin', 'like', "%{$matchedOrigin}%");
                        }
                    });
                if ($hasDateInfo && !empty($targetDate)) {
                    // Nếu khách nêu rõ 1 ngày cụ thể -> CHỈ fallback về các chuyến trong ĐÚNG ngày đó (khi lệch giờ/buổi), TUYỆT ĐỐI KHÔNG tự tráo sang ngày khác!
                    $sameDayFallback->whereDate('departure_time', $targetDate);
                    $trips = $sameDayFallback->orderBy('departure_time', 'asc')->take($tripsLimit)->get();
                } else {
                    $trips = $sameDayFallback->orderBy('departure_time', 'asc')->take(1)->get();
                }
            }
        }

        // Phân tích thể trạng & nhu cầu khách hàng qua bộ nhớ đàm thoại (đã lọc câu hỏi nghi vấn/phủ định)
        $isSayXe = !empty($memory['has_motion_sickness']);
        $hasFloor2Neg = (bool) preg_match('/\b(khong muon|khong thich|so|ngai|tranh)\b[^\.!\?]{0,25}\btang 2\b/i', $unaccented);
        $isRiengTu = !empty($memory['is_rieng_tu'])
            || (bool) preg_match('/(riêng tư|rèm|kín|không gian riêng|phòng riêng|tránh người|kín đáo|rèm che|khép kín|kéo rèm)/u', $lower)
            || (!$hasFloor2Neg && (bool) preg_match('/(chọn tầng 2|thích tầng 2|muốn tầng 2|lên tầng 2)/u', $lower));
        $isCheapest = !empty($memory['is_cheapest']) || (bool) preg_match('/\b(re nhat|gia re|gia thap|tiet kiem|it tien|ve re)\b/i', $unaccented);
        $isMostExpensive = (bool) preg_match('/\b(dat nhat|gia cao nhat|cao cap nhat|vip nhat|xin nhat|tot nhat|hang sang)\b/i', $unaccented);
        $explicitFloor1 = (bool) preg_match('/\b(tang\s*1|tang\s*duoi|day\s*a)\b/i', $unaccented);
        $explicitFloor2 = !$hasFloor2Neg && (bool) preg_match('/\b(tang\s*2|tang\s*tren|day\s*b)\b/i', $unaccented);
        $isCoupleAdjacent = (bool) preg_match('/\b(ngoi gan|canh nhau|sat nhau|ghe doi|cap doi|vo chong)\b/i', $unaccented);
        $wantsApart = !empty($memory['wants_apart']) || (bool) preg_match('/\b(ngoi xa|xa nhau|tach nhau|tach ra|ngoi tach|khong ngoi gan|khong ngoi canh|moi nguoi 1 goc)\b/i', $unaccented);
        $isInsistingRiengTu = !empty($memory['is_insisting_rieng_tu'])
            || (bool) preg_match('/(cu dat rieng tu|muon dat rieng tu|dat rieng tu di|cu dat khong gian rieng tu|chon rieng tu|chon tang 2|cu tang 2|thich rieng tu|cu dat tang 2)/i', $unaccented)
            || (bool) preg_match('/(cứ đặt riêng tư|muốn đặt riêng tư|đặt riêng tư đi|cứ đặt không gian riêng tư|chọn riêng tư|chọn tầng 2|cứ tầng 2|thích riêng tư|cứ đặt tầng 2)/ui', $lower);
        $isNgamCanh = !empty($memory['is_window_preferred']) || (bool) preg_match('/(ngắm cảnh|ngắm đường|ngắm biển|chụp hình|chụp ảnh|view đẹp|cửa sổ|phong cảnh|ngắm đèo|ngắm núi|panorama|sát cửa|cạnh cửa|gần cửa)/u', $lower);
        $isElderly = !empty($memory['is_elderly']) || self::hasElderlyIndicator($query, $unaccented);
        $isBaby = !empty($memory['is_baby']) || (bool) preg_match('/(em bé|trẻ em|trẻ nhỏ|con nhỏ|sơ sinh|bế con|bé|em nhỏ|pha sữa|mang theo con)/u', $lower);
        $isTall = (bool) preg_match('/(cao|chân dài|1m7|1m8|1m85|1m9|m8|m75|to cao|nặng cân|ngoại cỡ|chật chân|đụng đầu)/u', $lower);
        $isQuiet = (bool) preg_match('/(khó ngủ|mất ngủ|cần yên tĩnh|sợ ồn|không ồn|tránh tiếng ồn|ánh sáng|chói mắt|ngủ say|giấc ngủ|yên tĩnh)/u', $lower);
        // Nhiều hành lý không bắt buộc nằm Tầng 1 vì xe có khoang hầm hành lý riêng dưới gầm xe
        $isLuggage = false;
        $isPregnant = (bool) preg_match('/(mang thai|có thai|có bầu|bà bầu|mang bầu|thai phụ|mới mổ|mới phẫu thuật|bệnh nhân|người ốm|thể trạng yếu)/u', $lower);
        $isBusiness = (bool) preg_match('/(công tác|làm việc|sạc laptop|sạc pin|deadline|làm việc đêm|bàn làm việc)/u', $lower);

        $numPassengers = !empty($memory['passenger_count']) ? $memory['passenger_count'] : 1;
        $isBookForOtherMatch = (bool) preg_match('/\b(dat ho|dat gium|chi co 1|co 1 nguoi)\b/i', self::stripVN($query));
        if (preg_match('/(2 người|hai người|2 vé|hai vé|2 bạn|hai bạn|cặp đôi|người yêu|vợ chồng|2 ghế|hai ghế|2 chỗ|hai chỗ|đi\s*(?:cùng\s*)?(?:với\s*)?(?:bạn gái|bạn trai|vợ|chồng|bạn\s*(?:tôi|của tôi|mình)))/u', $lower)
            || (!$isBookForOtherMatch && preg_match('/\b(bạn\s*(?:tôi|của tôi|mình))\b[^\.!\?]{0,45}\b(say xe|tầng 1|tầng 2|rèm|ngồi|nằm)\b/u', $lower))) {
            $numPassengers = max(2, (int) $numPassengers);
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
        $isAutoPickRequested = !empty($memory['auto_pick_seat']);
        $hasSayXeAndCurtainDilemma = $isSayXe && $isRiengTu && !$explicitFloor1 && !$explicitFloor2 && !$isInsistingRiengTu;

        // Mở sẵn sơ đồ 2 tầng khi khách tự chọn / xem sơ đồ / đổi ghế / hoặc đang cân nhắc Tầng 1 vs Tầng 2 (không tự tích sẵn ghế đỏ)
        $explicitMapOrSelfPick = !empty($memory['wants_self_pick_seat'])
            || !empty($memory['is_seat_change_request'])
            || $hasSayXeAndCurtainDilemma
            || (bool) preg_match('/\b(so do|sơ đồ|tu chon ghe|tự chọn ghế|xem ghe|xem chỗ|doi ghe|đổi ghế|chon lai ghe|chọn lại ghế)\b/ui', $query);
        $hasPresetAutoCare = !$hasSayXeAndCurtainDilemma && ($isAutoPickRequested || $isSayXe || $isElderly || $isBaby || $isPregnant || $isCheapest || $isMostExpensive || $explicitFloor1 || $explicitFloor2 || $isRiengTu);
        $autoShowSeatMap = $wantsSeat && ($trips->count() === 1) && ($explicitMapOrSelfPick || (!$hasPresetAutoCare && empty($memory['has_special_care_pref'])));
        $shouldAutoPickNormalSeat = !$hasSayXeAndCurtainDilemma && ($isAutoPickRequested || !empty($memory['has_special_care_pref']) || $isSayXe || $isRiengTu || $isCheapest || $isMostExpensive || $explicitFloor1 || $explicitFloor2 || $wantsApart || $isCoupleAdjacent || $isNgamCanh || $isElderly || $isBaby || $isTall || $isQuiet || $isPregnant || $isBusiness);
        return $trips->map(function ($t) use ($wantsSeat, $autoShowSeatMap, $shouldAutoPickNormalSeat, $hasSayXeAndCurtainDilemma, $explicitMapOrSelfPick, $isMostExpensive, $explicitFloor1, $explicitFloor2, $isSayXe, $isRiengTu, $isCheapest, $wantsApart, $isInsistingRiengTu, $isNgamCanh, $isElderly, $isBaby, $isTall, $isQuiet, $isLuggage, $isPregnant, $isBusiness, $numPassengers, $f1Seats, $f2Seats, $f1Pairs, $f2Pairs) {
            $depTime = Carbon::parse($t->departure_time);

            // Quét danh sách ghế đã được đặt thực tế đồng bộ 100% với SeatSegmentService
            $occupied = \App\Services\SeatSegmentService::getAllBookedSeatsForTrip($t->id);

            $availF1 = array_values(array_diff($f1Seats, $occupied));
            $availF2 = array_values(array_diff($f2Seats, $occupied));
            $totalAvail = count($availF1) + count($availF2);

            $baseF1 = (float) ($t->floor1_price ?? $t->base_price ?? $t->price ?? 150000);
            $baseF2 = (float) ($t->floor2_price ?: max(50000, $baseF1 - 10000));

            // Nếu khách CHƯA hỏi ghế: chỉ trả thông tin chuyến xe (giờ, giá, loại xe, số chỗ trống), KHÔNG tự bịa/chọn sẵn ghế!
            if (!$wantsSeat) {
                $totalSample = $baseF1 * $numPassengers;
                $depSample = (float) round($totalSample * 0.3);
                $remSample = max(0, $totalSample - $depSample);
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
                    'passenger_count' => $numPassengers,
                    'price' => (int) $baseF1,
                    'price_formatted' => number_format($baseF1, 0, ',', '.') . 'đ',
                    'floor1_price' => (int) $baseF1,
                    'floor2_price' => (int) $baseF2,
                    'floor2_price_formatted' => number_format($baseF2, 0, ',', '.') . 'đ',
                    'total_price' => (int) $totalSample,
                    'total_price_formatted' => number_format($totalSample, 0, ',', '.') . 'đ',
                    'deposit_amount' => (int) $depSample,
                    'deposit_price_formatted' => number_format($depSample, 0, ',', '.') . 'đ',
                    'remaining_amount' => (int) $remSample,
                    'remaining_price_formatted' => number_format($remSample, 0, ',', '.') . 'đ',
                    'available_count' => $totalAvail,
                    'bus_type' => $t->bus->bus_type ?? 'Limousine VIP',
                    'license_plate' => $t->bus->license_plate ?? '43B-VIP',
                    'recommended_seats' => [],
                    'booked_seats' => array_values($occupied),
                    'vacant_seats' => array_slice(array_merge($availF1, $availF2), 0, 18),
                    'vacant_f1_seats' => $availF1,
                    'vacant_f2_seats' => $availF2,
                    'ai_seat_advice' => '',
                    'ai_score' => null,
                    'wants_seats' => false,
                    'show_seat_map' => false,
                    'book_url' => "/trips/{$t->id}",
                ];
            }

            $chosenSeats = [];
            $reasonTag = 'ai_match';
            $seatAdvice = '';
            $score = '98% Phù Hợp';

            // Cảnh báo nếu chuyến xe không đủ số ghế theo yêu cầu của đoàn
            $isLowSeatsWarning = ($totalAvail < $numPassengers);

            // -1. KHÁCH YÊU CẦU VÉ RẺ NHẤT / TIẾT KIỆM NHẤT -> ƯU TIÊN TẦNG 2 (DÃY B GIÁ THẤP HƠN)
            if ($isCheapest && !$isSayXe && !$isElderly && !$isBaby && !$isPregnant) {
                $reasonTag = 'gia_re';
                $score = '100% Giá Rẻ Nhất';
                if (!empty($availF2)) {
                    $chosenSeats = $this->selectPreferredSeatsFromPool($availF2, $availF1, ['B01', 'B02', 'B03', 'B04', 'B05', 'B06'], $f2Pairs, $numPassengers);
                    $seatsStr = implode(', ', $chosenSeats);
                    $seatAdvice = "Tầng 2 - Giá tiết kiệm nhất ({$seatsStr}): Rẻ hơn tầng 1, có rèm che riêng tư 100%, cửa sổ ngắm cảnh và cổng sạc USB.";
                } else {
                    $chosenSeats = $this->selectPreferredSeatsFromPool($availF1, [], ['A02', 'A05'], $f1Pairs, $numPassengers);
                    $seatsStr = implode(', ', $chosenSeats);
                    $seatAdvice = "Tầng 1 ({$seatsStr}): Tầng 2 giá rẻ hiện đã hết chỗ, em chọn giường Tầng 1 trống êm nhất cho mình.";
                }
            }
            // -1b. KHÁCH YÊU CẦU VÉ ĐẮT NHẤT / HẠNG CAO NHẤT hoặc CHỈ ĐỊNH TẦNG 1 -> ƯU TIÊN TẦNG 1 (DÃY A)
            elseif (($isMostExpensive || $explicitFloor1) && !$explicitFloor2 && !$isCheapest && !$isRiengTu) {
                $reasonTag = 'tang_1';
                $score = $isMostExpensive ? '100% Hạng Cao Cấp Tầng 1' : '99% Theo Tầng 1';
                if (!empty($availF1)) {
                    $chosenSeats = $this->selectPreferredSeatsFromPool($availF1, $availF2, ['A02', 'A05', 'A08', 'A01'], $f1Pairs, $numPassengers);
                    $seatsStr = implode(', ', $chosenSeats);
                    $seatAdvice = "Tầng 1 ({$seatsStr}): Khoang tầng dưới sàn thấp êm ái, giảm xóc 98%, sạc nhanh Type-C & USB.";
                } else {
                    $chosenSeats = $this->selectPreferredSeatsFromPool($availF2, [], ['B02', 'B05'], $f2Pairs, $numPassengers);
                    $seatsStr = implode(', ', $chosenSeats);
                    $seatAdvice = "Tầng 2 ({$seatsStr}): Tầng 1 hiện đã hết chỗ, em chọn giường Tầng 2 trống cho mình.";
                }
            }
            // 0. KHÁCH NHẤN MẠNH / NHẮC LẠI LẦN 2 MUỐN RIÊNG TƯ (HOẶC CHỈ CẦN RIÊNG TƯ / CHỈ ĐỊNH TẦNG 2 MÀ KHÔNG SAY XE)
            elseif ($isInsistingRiengTu || (($isRiengTu || $explicitFloor2) && !$isSayXe)) {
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
            // 1. SAY XE VÀ CẦN RÈM CHE / RIÊNG TƯ (MÂU THUẪN CẦN HỎI TẦNG 1 VS TẦNG 2 — KHÔNG TÍCH SẴN GHẾ)
            elseif ($hasSayXeAndCurtainDilemma) {
                $reasonTag = 'say_xe_vs_curtain';
                $score = '⚖️ Chọn Tầng 1 / Tầng 2';
                $chosenSeats = [];
                $seatAdvice = "Tầng 1 (sàn thấp êm 98%, không rèm) phù hợp chống say xe; Tầng 2 (có rèm 100%, rung lắc hơn). Hãy chọn tầng hoặc tự bấm chọn ghế trên sơ đồ.";
            }
            elseif ($isSayXe && $isRiengTu) {
                $reasonTag = 'say_xe';
                $score = '99% Y Khoa Khuyên';
                if (!empty($availF1)) {
                    $chosenSeats = $this->selectPreferredSeatsFromPool($availF1, $availF2, ['A02', 'A05', 'A08', 'A11'], $f1Pairs, $numPassengers);
                    $seatsStr = implode(', ', $chosenSeats);
                    $seatAdvice = "Ưu tiên Tầng 1 chống say xe ({$seatsStr}): Tầng 1 giảm 98% rung lắc êm ái nhất.";
                } else {
                    $chosenSeats = $this->selectPreferredSeatsFromPool($availF2, [], ['B02', 'B05', 'B08'], $f2Pairs, $numPassengers);
                    $seatsStr = implode(', ', $chosenSeats);
                    $seatAdvice = "⚠️ Tầng 1 đã kín chỗ: em chọn giường {$seatsStr} (giữa Tầng 2 - êm nhất tầng trên). Có rèm che riêng tư 100%, bạn nhớ dán miếng chống say trước 30p nhé!";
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
            // 10. ĐI CÔNG TÁC / LÀM VIỆC ĐÊM (hành lý/vali cất ở khoang hầm riêng dưới gầm xe nên không ép chọn Tầng 1)
            elseif ($isBusiness) {
                $reasonTag = 'ngu_say';
                $score = '97% Tiện Nghi Công Tác';
                $chosenSeats = $this->selectPreferredSeatsFromPool($availF2, $availF1, ['B04', 'B05'], $f2Pairs, $numPassengers);
                $seatsStr = implode(', ', $chosenSeats);
                $seatAdvice = "Tầng 2 làm việc riêng tư ({$seatsStr}): Kéo rèm bật đèn đọc sách, cổng sạc USB và Wifi 5G xuyên suốt.";
            }
            // 12. RIÊNG TƯ THUẦN TÚY
            elseif ($isRiengTu) {
                $reasonTag = 'ngu_say';
                $score = '99% Riêng Tư';
                $chosenSeats = $this->selectPreferredSeatsFromPool($availF2, $availF1, ['B04', 'B07', 'B02', 'B05'], $f2Pairs, $numPassengers);
                $seatsStr = implode(', ', $chosenSeats);
                $seatAdvice = "Tầng 2 rèm kín 100% ({$seatsStr}): Che chắn riêng tư chống nhìn trộm, cách biệt luồng người qua lại.";
            }
            // 13. KHÁCH MUỐN NGỒI XA NHAU / TÁCH BIỆT (>= 2 NGƯỜI)
            elseif ($wantsApart && $numPassengers >= 2) {
                $reasonTag = 'ngoi_xa';
                $score = '100% Ngồi Xa Nhau';
                $chosenSeats = $this->pickApartSeats($availF1, $availF2, $numPassengers, $isCheapest, $isRiengTu);
                $seatsStr = implode(', ', $chosenSeats);
                $seatAdvice = "Chọn {$numPassengers} giường tách xa nhau ({$seatsStr}): Sắp xếp ở các vị trí cách xa nhau theo đúng yêu cầu ngồi xa nhau của bạn.";
            }
            // 14. CẶP ĐÔI / ĐOÀN >= 2 NGƯỜI (CHỈ TỰ CHỌN KHI CÓ NHU CẦU HOẶC NHỜ AI CHỌN)
            elseif ($numPassengers >= 2 && $shouldAutoPickNormalSeat) {
                $reasonTag = 'cap_doi';
                $score = $numPassengers === 2 ? '100% Liền Kề' : '98% Cụm Gia Đình';
                $chosenSeats = $this->pickOptimalSeats($availF1, $availF2, $numPassengers, $isSayXe, $isBaby, $isElderly);
                $seatAdvice = "AI gom cụm {$numPassengers} giường (" . implode(', ', $chosenSeats) . ") liền kề cùng tầng thuận tiện chăm sóc và trò chuyện suốt chặng đường.";
            }
            // MẶC ĐỊNH: Nếu khách nhờ AI tự chọn thì gợi ý giường đẹp nhất; nếu đang xem/chọn/phân vân say xe vs rèm -> KHÔNG tích sẵn ghế
            elseif ($shouldAutoPickNormalSeat) {
                $chosenSeats = [($availF1[0] ?? ($availF2[0] ?? 'A02'))];
                $seatAdvice = "Vị trí giường êm ái, gần cửa gió điều hòa và cổng sạc Type-C & USB.";
            } else {
                $chosenSeats = [];
                $seatAdvice = '';
                $score = null;
            }

            if ($isLowSeatsWarning) {
                $seatAdvice = "⚠️ Chuyến này chỉ còn đúng {$totalAvail} chỗ trống (không đủ cho {$numPassengers} người). Bạn hãy bấm vào chuyến kế tiếp bên dưới để cả đoàn đi chung nhé!";
                $score = '⚠️ Chỉ còn ' . $totalAvail . ' chỗ';
            }

            $isF2 = !empty($chosenSeats) && str_starts_with($chosenSeats[0], 'B');
            $baseF1 = (float) ($t->floor1_price ?? $t->base_price ?? $t->price ?? 150000);
            $baseF2 = (float) ($t->floor2_price ?: max(50000, $baseF1 - 10000));
            $displayPrice = $isF2 ? $baseF2 : $baseF1;
            $totalGroupPrice = 0.0;
            foreach ($chosenSeats as $cs) {
                $totalGroupPrice += str_starts_with((string) $cs, 'B') ? $baseF2 : $baseF1;
            }
            if ($totalGroupPrice <= 0) {
                $totalGroupPrice = $displayPrice * $numPassengers;
            }
            $depositGroup = (float) round($totalGroupPrice * 0.3);
            $remainingGroup = max(0, $totalGroupPrice - $depositGroup);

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
                'passenger_count' => max(1, count($chosenSeats) ?: $numPassengers),
                'price' => (int) $displayPrice,
                'price_formatted' => number_format($displayPrice, 0, ',', '.') . 'đ',
                'floor1_price' => (int) $baseF1,
                'floor2_price' => (int) $baseF2,
                'floor2_price_formatted' => number_format($baseF2, 0, ',', '.') . 'đ',
                'total_price' => (int) $totalGroupPrice,
                'total_price_formatted' => number_format($totalGroupPrice, 0, ',', '.') . 'đ',
                'deposit_amount' => (int) $depositGroup,
                'deposit_price_formatted' => number_format($depositGroup, 0, ',', '.') . 'đ',
                'remaining_amount' => (int) $remainingGroup,
                'remaining_price_formatted' => number_format($remainingGroup, 0, ',', '.') . 'đ',
                'bus_type' => $t->bus->bus_type ?? 'Limousine VIP',
                'license_plate' => $t->bus->license_plate ?? '43B-VIP',
                'available_count' => $totalAvail,
                'wants_seats' => true,
                'show_seat_map' => $autoShowSeatMap,
                'no_preselect' => empty($chosenSeats) || !empty($hasSayXeAndCurtainDilemma) || !empty($explicitMapOrSelfPick),
                'motion_sickness_alert' => $isSayXe,
                'recommended_seats' => $chosenSeats,
                'booked_seats' => array_values($occupied),
                'vacant_seats' => array_slice(array_merge($availF1, $availF2), 0, 12),
                'vacant_f1_seats' => $availF1,
                'vacant_f2_seats' => $availF2,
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

        $odCtx = self::analyzeOriginDestinationContext($message);
        $origin = $odCtx['origin'] ?? null;
        $destination = $odCtx['destination'] ?? null;
        if (!$destination || empty($odCtx['origin_explicit'])) {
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
                $hotline = config('bus_knowledge.brand.hotline', '0906 123 931');
                $reply .= "Các chuyến tiếp theo hiện đang được cập nhật lịch chạy. Anh/chị vui lòng liên hệ tổng đài **{$hotline}** để nhân viên hỗ trợ giữ vé nhé!";
                return [
                    'reply' => $reply,
                    'suggestions' => ["Đà Nẵng đi Huế", "Đà Nẵng đi Quy Nhơn", "Hotline {$hotline}"],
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
    public function pickOptimalSeats(array $availF1, array $availF2, int $passengerCount, bool $isSayXe = false, bool $isBaby = false, bool $isElderly = false, bool $preferFloor2 = false): array
    {
        if ($passengerCount <= 1) {
            if ($preferFloor2 && !$isSayXe && !$isElderly && !$isBaby && !empty($availF2)) {
                foreach (['B03', 'B04', 'B01', 'B02', 'B05'] as $s) {
                    if (in_array($s, $availF2))
                        return [$s];
                }
                return [$availF2[0]];
            }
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
            $f1Pairs = $isElderly
                ? [
                    ['A01', 'A02'],
                    ['A02', 'A03'],
                    ['A04', 'A05'],
                    ['A07', 'A08'],
                    ['A05', 'A06'],
                    ['A08', 'A09'],
                ]
                : [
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
            $f2Pairs = [
                ['B03', 'B04'],
                ['B05', 'B06'],
                ['B01', 'B02'],
                ['B07', 'B08'],
                ['B09', 'B10'],
                ['B11', 'B12']
            ];
            if ($preferFloor2 && !$isSayXe && !$isElderly && !$isBaby) {
                foreach ($f2Pairs as $p) {
                    if (in_array($p[0], $availF2) && in_array($p[1], $availF2)) {
                        return $p;
                    }
                }
            }
            foreach ($f1Pairs as $p) {
                if (in_array($p[0], $availF1) && in_array($p[1], $availF1)) {
                    return $p;
                }
            }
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
            $f2Triplets = [
                ['B01', 'B02', 'B03'],
                ['B04', 'B05', 'B06'],
                ['B07', 'B08', 'B09']
            ];
            if ($preferFloor2 && !$isSayXe && !$isElderly && !$isBaby) {
                foreach ($f2Triplets as $tr) {
                    if (in_array($tr[0], $availF2) && in_array($tr[1], $availF2) && in_array($tr[2], $availF2)) {
                        return $tr;
                    }
                }
            }
            foreach ($f1Triplets as $tr) {
                if (in_array($tr[0], $availF1) && in_array($tr[1], $availF1) && in_array($tr[2], $availF1)) {
                    return $tr;
                }
            }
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
        $firstPool = ($preferFloor2 && !$isSayXe && !$isElderly && !$isBaby) ? $availF2 : $availF1;
        $secondPool = ($preferFloor2 && !$isSayXe && !$isElderly && !$isBaby) ? $availF1 : $availF2;
        $res = array_slice($firstPool, 0, $passengerCount);
        if (count($res) < $passengerCount) {
            $res = array_merge($res, array_slice($secondPool, 0, $passengerCount - count($res)));
        }
        return $res;
    }

    /**
     * Chọn các ghế cách xa nhau (dành cho nhóm >= 2 người yêu cầu ngồi xa nhau / tách biệt)
     */
    public function pickApartSeats(array $availF1, array $availF2, int $passengerCount, bool $preferFloor2 = false, bool $isRiengTu = false): array
    {
        if (($preferFloor2 || $isRiengTu) && count($availF2) >= $passengerCount) {
            $pool = array_values($availF2);
        } elseif (count($availF1) >= $passengerCount) {
            $pool = array_values($availF1);
        } else {
            $pool = array_values(array_merge($availF1, $availF2));
        }

        $n = count($pool);
        if ($n <= $passengerCount) {
            return $pool ?: ['A01', 'A18'];
        }

        if ($passengerCount === 2) {
            return [$pool[0], $pool[$n - 1]];
        }

        $picked = [];
        for ($i = 0; $i < $passengerCount; $i++) {
            $idx = (int) round($i * ($n - 1) / max(1, $passengerCount - 1));
            while (isset($picked[$idx]) && $idx < $n - 1) {
                $idx++;
            }
            $picked[$idx] = $pool[$idx];
        }
        return array_values($picked);
    }

    /**
     * Tạo lời khuyên khoa học về chỗ ngồi cho đoàn khách
     */
    public function buildSeatAdvice(array $seats, int $passengerCount, bool $isSayXe = false, bool $isBaby = false, bool $isElderly = false): string
    {
        $seatStr = implode(', ', $seats);
        $hasF2 = collect($seats)->contains(fn($s) => str_starts_with(strtoupper((string) $s), 'B'));
        $allF2 = !empty($seats) && collect($seats)->every(fn($s) => str_starts_with(strtoupper((string) $s), 'B'));

        if ($allF2) {
            return $passengerCount >= 2
                ? "Cụm {$passengerCount} giường Tầng 2 [{$seatStr}]: Yên tĩnh, có cửa sổ ngắm cảnh và cổng sạc USB, giá tiết kiệm hơn Tầng 1."
                : "Giường Tầng 2 ({$seatStr}): Không gian yên tĩnh, có cửa sổ ngắm cảnh và cổng sạc USB (giá tiết kiệm hơn Tầng 1).";
        }
        if ($hasF2 && $passengerCount >= 2) {
            return "Nhóm {$passengerCount} giường [{$seatStr}]: Kết hợp Tầng 1 và Tầng 2 theo lựa chọn của bạn.";
        }

        if ($passengerCount >= 2) {
            if ($isBaby) {
                return "Cụm {$passengerCount} giường liền kề tầng 1 [{$seatStr}]: Nằm sát nhau giúp bố mẹ dễ chăm sóc bé, tầng dưới thấp an toàn không sợ ngã và xe chạy cực êm.";
            } elseif ($isElderly) {
                return "Cụm {$passengerCount} giường Tầng 1 liền kề [{$seatStr}]: Sàn thấp không cần leo cầu thang, nằm sát trọng tâm xe êm ái, giảm rung chấn tối đa, đảm bảo an toàn và thoải mái nhất cho ông/bà khi di chuyển.";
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
    public function formatTripsForClient($trips, array $overrideSeats = [], string $overrideAdvice = '', int $passengerCount = 1, bool $includeSeats = true, bool $preferCheapest = false, bool $wantsApart = false): array
    {
        $f1Seats = ['A01', 'A02', 'A03', 'A04', 'A05', 'A06', 'A07', 'A08', 'A09', 'A10', 'A11', 'A12', 'A13', 'A14', 'A15', 'A16', 'A17', 'A18'];
        $f2Seats = ['B01', 'B02', 'B03', 'B04', 'B05', 'B06', 'B07', 'B08', 'B09', 'B10', 'B11', 'B12'];

        return $trips->map(function ($t) use ($f1Seats, $f2Seats, $overrideSeats, $overrideAdvice, $passengerCount, $includeSeats, $preferCheapest, $wantsApart) {
            $depTime = Carbon::parse($t->departure_time);
            $occupied = \App\Services\SeatSegmentService::getAllBookedSeatsForTrip($t->id);

            $availF1 = array_values(array_diff($f1Seats, $occupied));
            $availF2 = array_values(array_diff($f2Seats, $occupied));
            $totalAvail = count($availF1) + count($availF2);

            $baseF1 = (float) ($t->floor1_price ?? $t->base_price ?? $t->price ?? 160000);
            $baseF2 = (float) ($t->floor2_price ?: max(50000, $baseF1 - 10000));

            if (!$includeSeats) {
                $totalSample = ($preferCheapest ? $baseF2 : $baseF1) * $passengerCount;
                $depSample = (float) round($totalSample * 0.3);
                $remSample = max(0, $totalSample - $depSample);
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
                    'passenger_count' => $passengerCount,
                    'price' => (int) ($preferCheapest ? $baseF2 : $baseF1),
                    'price_formatted' => number_format($preferCheapest ? $baseF2 : $baseF1, 0, ',', '.') . 'đ',
                    'floor2_price_formatted' => number_format($baseF2, 0, ',', '.') . 'đ',
                    'total_price' => (int) $totalSample,
                    'total_price_formatted' => number_format($totalSample, 0, ',', '.') . 'đ',
                    'deposit_amount' => (int) $depSample,
                    'deposit_price_formatted' => number_format($depSample, 0, ',', '.') . 'đ',
                    'remaining_amount' => (int) $remSample,
                    'remaining_price_formatted' => number_format($remSample, 0, ',', '.') . 'đ',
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
            } elseif ($wantsApart && $passengerCount >= 2) {
                $chosenSeats = $this->pickApartSeats($availF1, $availF2, $passengerCount, $preferCheapest, false);
            } elseif ($preferCheapest && !empty($availF2)) {
                $chosenSeats = $this->selectPreferredSeatsFromPool(
                    $availF2,
                    $availF1,
                    ['B01', 'B02', 'B03', 'B04', 'B05', 'B06'],
                    [['B01', 'B02'], ['B03', 'B04'], ['B05', 'B06'], ['B07', 'B08'], ['B09', 'B10'], ['B11', 'B12']],
                    $passengerCount
                );
            } else {
                $chosenSeats = $this->pickOptimalSeats($availF1, $availF2, $passengerCount);
            }

            $isF2 = !empty($chosenSeats) && str_starts_with($chosenSeats[0], 'B');
            $displayPrice = $isF2 ? $baseF2 : $baseF1;
            $totalGroupPrice = 0.0;
            foreach ($chosenSeats as $cs) {
                $totalGroupPrice += str_starts_with((string) $cs, 'B') ? $baseF2 : $baseF1;
            }
            if ($totalGroupPrice <= 0) {
                $totalGroupPrice = $displayPrice * $passengerCount;
            }
            $depositGroup = (float) round($totalGroupPrice * 0.3);
            $remainingGroup = max(0, $totalGroupPrice - $depositGroup);

            $amenityHighlight = $isF2
                ? "🎁 Nước suối, khăn lạnh, rèm che riêng tư 100%, sạc USB, TV LED"
                : "🎁 Nước suối, khăn lạnh, sạc Type-C/USB 20W, TV LED, nệm bóng hơi 98% êm";

            $seatAdvice = !empty($overrideAdvice)
                ? $overrideAdvice
                : (($wantsApart && $passengerCount >= 2)
                    ? "Chọn {$passengerCount} giường tách xa nhau (" . implode(', ', $chosenSeats) . "): Sắp xếp ở các vị trí cách xa nhau theo đúng yêu cầu ngồi xa nhau của bạn."
                    : ($preferCheapest && $isF2
                        ? "Tầng 2 - Giá tiết kiệm nhất (" . implode(', ', $chosenSeats) . "): Rẻ hơn tầng 1, có rèm che riêng tư 100%, cửa sổ ngắm cảnh và cổng sạc USB."
                        : $this->buildSeatAdvice($chosenSeats, $passengerCount, false, false, false)));

            $scoreLabel = ($wantsApart && $passengerCount >= 2)
                ? '100% Ngồi Xa Nhau'
                : (($preferCheapest && $isF2)
                    ? '100% Giá Rẻ Nhất'
                    : (($passengerCount >= 2) ? "100% Cụm {$passengerCount} Ghế Liền Kề" : '99% Mở Bán'));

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
                'passenger_count' => max(1, count($chosenSeats) ?: $passengerCount),
                'price' => (int) $displayPrice,
                'price_formatted' => number_format($displayPrice, 0, ',', '.') . 'đ',
                'floor1_price' => (int) $baseF1,
                'floor2_price' => (int) $baseF2,
                'floor2_price_formatted' => number_format($baseF2, 0, ',', '.') . 'đ',
                'total_price' => (int) $totalGroupPrice,
                'total_price_formatted' => number_format($totalGroupPrice, 0, ',', '.') . 'đ',
                'deposit_amount' => (int) $depositGroup,
                'deposit_price_formatted' => number_format($depositGroup, 0, ',', '.') . 'đ',
                'remaining_amount' => (int) $remainingGroup,
                'remaining_price_formatted' => number_format($remainingGroup, 0, ',', '.') . 'đ',
                'available_count' => $totalAvail,
                'wants_seats' => true,
                'bus_type' => $t->bus->bus_type ?? 'Limousine VIP',
                'license_plate' => $t->bus->license_plate ?? '43B-VIP',
                'recommended_seats' => $chosenSeats,
                'booked_seats' => array_values($occupied),
                'vacant_seats' => array_slice(array_merge($availF1, $availF2), 0, 12),
                'vacant_f1_seats' => $availF1,
                'vacant_f2_seats' => $availF2,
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
            return "Dạ em chào quý khách ạ! Em là **Trợ Lý AI Nhà xe Kiến Trúc KTD**. Em có thể hỗ trợ gì cho hành trình của bạn hôm nay ạ? 😊";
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
    /**
     * Bóc tách ghi chú thể trạng & yêu cầu đặc biệt ngắn gọn (chỉ quét tin nhắn user từ ranh giới đặt vé mới nhất).
     */
    public function extractDriverCustomerNotes(string $message, array $history = []): ?string
    {
        $userTexts = [];
        foreach ($history as $h) {
            if (($h['role'] ?? 'user') === 'user' && !empty($h['content'])) {
                $userTexts[] = (string) $h['content'];
            }
        }
        $userTexts[] = $message;

        $startIdx = 0;
        for ($i = count($userTexts) - 1; $i >= 0; $i--) {
            $tUnacc = self::stripVN($userTexts[$i]);
            if (preg_match('/\b(dat them|mua them|chuyen khac|dat cho ban|cho ban cua toi|cho ban toi|dat ho|dat gium|ve moi|doan chat moi)\b/i', $tUnacc)) {
                $startIdx = $i;
                break;
            }
        }
        $allText = implode(' ', array_slice($userTexts, $startIdx));
        $lower = mb_strtolower($allText, 'UTF-8');

        $tags = [];
        if (preg_match('/(say xe|say tàu|say oto|chóng mặt|buồn nôn|nôn ói|tiền đình)/ui', $lower)) {
            $tags[] = 'Khách say xe';
        }
        if (preg_match('/(trẻ con|trẻ em|em bé|con nhỏ|sơ sinh|bé nhỏ)/ui', $lower)) {
            $tags[] = 'Có trẻ em';
        }
        if (preg_match('/(người già|người lớn tuổi|ông bà|bố mẹ già|ba mẹ già|chân yếu|khó đi lại)/ui', $lower)) {
            $tags[] = 'Có người lớn tuổi';
        }
        if (preg_match('/(mang thai|có thai|bà bầu|thai phụ)/ui', $lower)) {
            $tags[] = 'Phụ nữ mang thai';
        }

        if (!empty($tags)) {
            return implode(', ', $tags);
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

        [$origin, $destination] = self::detectOriginAndDestination($message);
        $origin = $origin ?: 'Đà Nẵng';

        $dtParsed = self::parseVietnameseDateAndTime($message);
        $date = $dtParsed['date'];
        $timePeriod = $dtParsed['time_period'];
        $specificTime = $dtParsed['specific_time'];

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

        $hasMotionSickness = (bool) preg_match('/\b(say xe|say tau|chong mat|non nao|buon non|oi mua|tien dinh|chong say|hay say|\bsay\b)/i', $unaccented);
        $hasBaby = (bool) preg_match('/\b(tre con|tre em|em be|con nho|so sinh|be nho|pha sua|mang theo con)\b/i', $unaccented);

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
     * Xử lý hỏi về vật lý/vị trí ghế, say xe, trẻ nhỏ, người già khi vào fallback engine.
     */
    public function handleSeatPhysicsInquiry(string $message, string $lower, $user, array $history = []): ?array
    {
        $unaccented = self::stripVN($message);
        $hotline = config('bus_knowledge.brand.hotline', '0906 123 931');
        $isSayXe = (bool) preg_match('/(\bsay xe\b|\bsay tau\b|\bchong mat\b|\bnon nao\b|\bbuon non\b|\boi mua\b|\btien dinh\b|\bchong say\b|\bit rung\b|\btriet tieu rung\b|\bhay say\b)/i', $unaccented)
            || (bool) preg_match('/(\bsay xe\b|\bsay tàu\b|\bchóng mặt\b|\bnôn nao\b|\bbuồn nôn\b|\bói mửa\b|\btiền đình\b|\bchống say\b|\bít rung\b|\btriệt tiêu rung\b|\bhay say\b)/ui', $lower);
        $isPairOrFamily = (bool) preg_match('/(\btre con\b|\btre em\b|\bem be\b|\bcon nho\b|\b2\s*nguoi\b|\bhai\s*nguoi\b|\b2\s*ve\b|\bhai\s*ve\b|\bcanh nhau\b|\bghe doi\b|\bghe lien\b|\bcap doi\b|\bba cua toi\b|\bdi cung ba\b|\bdi cung me\b)/i', $unaccented)
            || (bool) preg_match('/(\btrẻ con\b|\btrẻ em\b|\bem bé\b|\bcon nhỏ\b|\b2\s*người\b|\bhai\s*người\b|\b2\s*vé\b|\bhai\s*vé\b|\bcạnh nhau\b|\bghế đôi\b|\bghế liền\b|\bcặp đôi\b|\bbà của tôi\b|\bđi cùng bà\b|\bđi cùng mẹ\b)/ui', $lower);
        $isElderly = (bool) preg_match('/(\bnguoi gia\b|\blon tuoi\b|\bong ba\b|\bba me gia\b|\bchan yeu\b|\bkho di lai\b|\bba toi\b|\bong toi\b|\bong cua toi\b|\bcu ong\b|\bcu ba\b)/i', $unaccented)
            || (bool) preg_match('/(\bngười già\b|\blớn tuổi\b|\bông bà\b|\bba mẹ già\b|\bchân yếu\b|\bkhó đi lại\b|\bbà tôi\b|\bông tôi\b|\bông của tôi\b|\bcụ ông\b|\bcụ bà\b)/ui', $lower);
        $isSeatInquiry = (bool) preg_match('/(\bghe nao\b|\bchon ghe\b|\btu van ghe\b|\bghe trong\b|\bso do ghe\b|\bvi tri nao\b|\bchon giup ghe\b|\bchot ghe\b|\bghe em\b|\btang 1\b|\btang 2\b|\btang duoi\b|\btang tren\b)/i', $unaccented)
            || (bool) preg_match('/(\bghế nào\b|\bchọn ghế\b|\btư vấn ghế\b|\bghế trống\b|\bsơ đồ ghế\b|\bvị trí nào\b|\bchọn giúp ghế\b|\bchốt ghế\b|\bghế êm\b|\btầng 1\b|\btầng 2\b|\btầng dưới\b|\btầng trên\b)/ui', $lower);

        if (
            preg_match('/(xe may|gui xe|cho xe may|thue xe may|van chuyen xe)/i', $unaccented)
            || preg_match('/(xe máy|gửi xe|chở xe máy|thuê xe máy|vận chuyển xe)/ui', $lower)
        ) {
            return [
                'reply' => "Dạ rất tiếc Nhà xe Kiến Trúc **KHÔNG nhận gửi hoặc chở xe máy bằng xe bus / xe khách** (và không cho thuê xe máy) ạ! 🚫🏍️\n\nTheo quy định pháp luật hiện hành của **Bộ Công an (Nghị định 168/2024/NĐ-CP)**, xe máy có chứa xăng dầu thuộc nhóm chất dễ cháy nổ bị cấm mang/vận chuyển trái quy định trên xe chở khách (hành khách có thể bị phạt **1–2 triệu đồng** & tịch thu theo Khoản 2 Điều 33; tài xế/nhà xe bị phạt tới **3–5 triệu đồng** & trừ 2 điểm GPLX theo Điều 20).\n\nVề hành lý thông thường, anh/chị được **miễn phí tối đa 20kg**; nếu mang hành lý **cao hơn 20kg**, vui lòng liên hệ **Hotline {$hotline}** để được hỗ trợ nhé!",
                'suggestions' => ['Quy định hành lý 20kg', "Hotline {$hotline}", 'Đặt vé đi Huế', 'Đặt vé đi Quảng Trị'],
                'trips' => [],
                'source' => 'cargo-motorbike-inquiry'
            ];
        }

        $isBaby = (bool) preg_match('/(tre con|tre em|em be|con nho|so sinh|be nho|pha sua|mang theo con)/i', $unaccented)
            || (bool) preg_match('/(trẻ con|trẻ em|em bé|con nhỏ|sơ sinh|bé nhỏ|pha sữa|mang theo con)/ui', $lower);

        if (!$isSayXe && !$isPairOrFamily && !$isElderly && !$isSeatInquiry) {
            return null;
        }

        $memory = $this->extractConversationMemory($history, $message, $user);
        if (empty($memory['origin_explicit']) && !empty($memory['current_destination'])) {
            return null;
        }
        $destination = $memory['current_destination'] ?? null;
        $origin = (!empty($memory['origin_explicit']) && !empty($memory['current_origin']))
            ? $memory['current_origin']
            : null;
        if (!$origin && !$destination) {
            return null;
        }

        $curDt = self::parseVietnameseDateAndTime($message);
        $targetDateStr = $curDt['has_date']
            ? $curDt['date']
            : (!empty($memory['has_date']) && !empty($memory['travel_date']) ? $memory['travel_date'] : $curDt['date']);
        $timePeriod = $curDt['has_time']
            ? $curDt['time_period']
            : ((!empty($memory['travel_time_period']) && $memory['travel_time_period'] !== 'all_day') ? $memory['travel_time_period'] : $curDt['time_period']);
        $numPassengers = max(1, (int) ($memory['passenger_count'] ?? 1));
        $isSayXe = $isSayXe || !empty($memory['has_motion_sickness']);
        $isAskingCurtain = (bool) preg_match('/(rem che|rem kin|co rem|rieng tu|tang 2)/i', $unaccented);
        $intent = $this->parseIntentRuleBased($message);
        $isContradiction = !empty($intent['is_contradiction']);
        $contradictionPrefix = $isContradiction ? (($intent['contradiction_clarification'] ?? '') . " 😊\n\n") : "";
        $curtainNote = $isAskingCurtain
            ? ($isSayXe
                ? "• ⚖️ **Lưu ý về rèm che & say xe:** **Cả Tầng 1 và Tầng 2 đều có rèm che riêng tư 100%** kèm cổng sạc, TV LED, nước suối & khăn lạnh; tuy nhiên Tầng 1 dãy A sàn thấp nên **giảm xóc 98% êm nhất cho người say xe** (còn Tầng 2 giá tiết kiệm hơn nhưng nằm tầng trên nên rung hơn một chút). Em ưu tiên Tầng 1 trước; nếu vẫn muốn Tầng 2, bạn nhắn **'chọn tầng 2'** nhé!\n\n"
                : "• 🛏️ **Rèm che riêng tư:** **Cả Tầng 1 (dãy A) và Tầng 2 (dãy B) đều có rèm che riêng tư 100%** kèm TV LED, nước suối, khăn lạnh & cổng sạc (Tầng 2 có thêm cửa sổ cao thoáng và giá tiết kiệm hơn).\n\n")
            : '';

        if (!$destination) {
            if ($isSayXe) {
                return [
                    'reply' => "{$curtainNote}Dạ em rất hiểu cảm giác say xe ạ! 🚌 Để em chọn đúng vị trí giường tầng 1 ngay tâm giữa xe giảm rung lắc đèo dốc tối đa 98%, bạn cho em xin **điểm đến** (ví dụ Huế, Quảng Trị, Quy Nhơn...) và **ngày đi** để em chọn ngay chuyến xe phù hợp cho mình nhé! 😊",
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

        $allUserText = $message;
        foreach (array_slice($history, -12) as $h) {
            if (($h['role'] ?? '') === 'user') {
                $allUserText .= ' ' . ($h['content'] ?? '');
            }
        }
        $unaccentedContext = self::stripVN($allUserText);
        $hasExplicitDate = !empty($memory['has_date'])
            || (bool) preg_match('/(hom nay|ngay mai|sang mai|chieu mai|toi mai|\bmai\b|ngay mot|ngay kia|cuoi tuan|thu \d|chu nhat|ngay \d{1,2}|\d{1,2}\/\d{1,2})/i', $unaccentedContext);
        $hasExplicitPax = !empty($memory['has_passenger_count'])
            || (bool) preg_match('/(\d+\s*(nguoi|ve|khach|ban|ghe|cho)|hai nguoi|hai ve|cap doi|vo chong|di 1 minh|mot minh|1 minh)/i', $unaccentedContext);

        if (!$hasExplicitDate && !$hasExplicitPax && !$isSayXe && !$isBaby && !$isElderly) {
            return [
                'reply' => "Dạ tuyến **{$origin} ➔ {$destination}** bên em có xe Limousine chạy liên tục trong ngày ạ! 😊 Để em tìm đúng chuyến và chọn vị trí giường nằm êm nhất cho bạn, bạn cho em biết thêm:\n• Bạn dự định đi **ngày nào** (hôm nay, ngày mai hay ngày khác) và **buổi nào** (sáng/chiều/tối)?\n• Đoàn mình đi **mấy người** và có ai bị **say xe** hay đi cùng **trẻ nhỏ / người lớn tuổi** không để em xếp chỗ nhé! ✨",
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

        $tripsQuery = Trip::with(['route', 'bus', 'bookings.bookingSeats'])
            ->whereDate('departure_time', $targetDateStr)
            ->whereIn('status', ['OPEN_FOR_SALE', 'SCHEDULED', 'READY', 'BOARDING'])
            ->whereHas('route', function ($q) use ($destination, $origin) {
                $q->where('destination', 'like', "%{$destination}%");
                if ($origin) {
                    $q->where('origin', 'like', "%{$origin}%");
                }
            });

        if ($targetDateStr === Carbon::today('Asia/Ho_Chi_Minh')->format('Y-m-d')) {
            $tripsQuery->where('departure_time', '>', Carbon::now('Asia/Ho_Chi_Minh'));
        }

        if ($timePeriod === 'morning') {
            $tripsQuery->whereTime('departure_time', '>=', '05:00:00')->whereTime('departure_time', '<=', '11:59:59');
        } elseif ($timePeriod === 'afternoon') {
            $tripsQuery->whereTime('departure_time', '>=', '12:00:00')->whereTime('departure_time', '<=', '17:59:59');
        } elseif ($timePeriod === 'evening') {
            $tripsQuery->whereTime('departure_time', '>=', '18:00:00')->whereTime('departure_time', '<=', '23:59:59');
        }

        $trips = $tripsQuery->orderBy('departure_time', 'asc')->get();

        if ($trips->isEmpty()) {
            $timeLabel = match ($timePeriod) {
                'morning' => 'buổi sáng',
                'afternoon' => 'buổi chiều',
                'evening' => 'buổi tối',
                default => 'khung giờ này'
            };
            $depDate = Carbon::parse($targetDateStr);
            $dateLabel = $depDate->isToday() ? 'hôm nay' : ($depDate->isTomorrow() ? 'ngày mai (' . $depDate->format('d/m') . ')' : 'ngày ' . $depDate->format('d/m'));

            $otherTripsSameDay = Trip::with(['route', 'bus', 'bookings.bookingSeats'])
                ->whereDate('departure_time', $targetDateStr)
                ->whereIn('status', ['OPEN_FOR_SALE', 'SCHEDULED', 'READY', 'BOARDING'])
                ->whereHas('route', function ($q) use ($destination, $origin) {
                    $q->where('destination', 'like', "%{$destination}%");
                    if ($origin) {
                        $q->where('origin', 'like', "%{$origin}%");
                    }
                })
                ->when($depDate->isToday(), fn($q) => $q->where('departure_time', '>', Carbon::now('Asia/Ho_Chi_Minh')))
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

                $reply = "{$contradictionPrefix}Dạ tuyến **{$origin} ⇄ {$destination}** vào {$timeLabel} {$dateLabel} hiện chưa có chuyến ạ. Tuy nhiên, trong ngày hôm đó tuyến này vẫn còn các chuyến khởi hành lúc: **{$hoursList}**.\n\n"
                    . self::formatFallbackSeatRecommendation($seatStr, $depOtherTime, $numPassengers, $isBaby, $isSayXe);

                return [
                    'reply' => $reply,
                    'suggestions' => ["Chốt ghế {$seatStr} cho tôi", "Xem chuyến khác"],
                    'trips' => $this->formatTripsForClient(collect([$bestOther]), $chosenSeats, $advice, $numPassengers),
                    'source' => 'seat-physics-honest-other-hours'
                ];
            }

            $nextDate = $depDate->copy()->addDay();
            $nextTrips = Trip::with(['route', 'bus', 'bookings.bookingSeats'])
                ->whereDate('departure_time', $nextDate->format('Y-m-d'))
                ->whereIn('status', ['OPEN_FOR_SALE', 'SCHEDULED', 'READY', 'BOARDING'])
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

                $enrichedSeats = $this->getAvailableSeats($bestNext);
                $availF1 = array_keys(array_filter($enrichedSeats, fn($s) => $s['is_available'] && $s['floor'] === 1));
                $availF2 = array_keys(array_filter($enrichedSeats, fn($s) => $s['is_available'] && $s['floor'] === 2));

                $chosenSeats = $this->pickOptimalSeats($availF1, $availF2, $numPassengers, $isSayXe, $isBaby, $isElderly);
                $seatStr = implode(', ', $chosenSeats);
                $advice = $this->buildSeatAdvice($chosenSeats, $numPassengers, $isSayXe, $isBaby, $isElderly);

                $reply = "{$contradictionPrefix}Dạ ngày {$dateLabel} tuyến đi **{$destination}** đã hết chuyến rồi ạ. Hiện tại nhà xe có các chuyến khởi hành vào ngày tiếp theo (" . $nextDate->format('d/m') . ") lúc **{$nextHours}**.\n\n"
                    . self::formatFallbackSeatRecommendation($seatStr, $depBestTime, $numPassengers, $isBaby, $isSayXe);

                return [
                    'reply' => $reply,
                    'suggestions' => ["Chốt ghế {$seatStr} chuyến {$depBestTime}", "Đặt chuyến ngày " . $nextDate->format('d/m'), "Hotline {$hotline}"],
                    'trips' => $this->formatTripsForClient($nextTrips->take(2), $chosenSeats, $advice, $numPassengers),
                    'source' => 'seat-physics-honest-next-day'
                ];
            }

            return [
                'reply' => "{$contradictionPrefix}Dạ hiện tại Nhà xe Kiến Trúc chưa có chuyến xe chạy đến **{$destination}** ạ. Nhà xe hiện đang phục vụ các tuyến cố định 2 chiều từ Đà Nẵng đi: **Huế, Quảng Trị (Đông Hà), Quảng Bình (Đồng Hới), Quy Nhơn, Buôn Ma Thuột**. Bạn có muốn tìm chuyến đến các điểm này không ạ? 😊",
                'suggestions' => ['Đà Nẵng đi Huế', 'Đà Nẵng đi Quảng Trị', 'Đà Nẵng đi Quy Nhơn'],
                'trips' => [],
                'source' => 'seat-physics-unoperated-route'
            ];
        }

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
                $reply = "{$contradictionPrefix}Dạ em đã lưu ý đoàn mình có {$numPassengers} người đi cùng trẻ nhỏ{$destStr}{$dateLabel} ạ! 🚌 Em ưu tiên chọn ngay cụm ghế **{$seatStr}** liền kề ở tầng 1 để gia đình nằm sát nhau tiện chăm sóc bé, tầng dưới thấp an toàn không sợ ngã và xe chạy rất êm. Bạn bấm trực tiếp vào mã ghế [{$seatStr}] hoặc nút **⚡ Giữ Ghế Này (5 Phút)** để chọn thanh toán nhé! 😊";
            } elseif ($isSayXe) {
                $reply = "{$contradictionPrefix}Dạ em đã lưu ý đoàn mình có {$numPassengers} người và có bạn bị say xe{$destStr}{$dateLabel} ạ! 🚌 Em ưu tiên chọn ngay cụm {$numPassengers} ghế **{$seatStr}** liền kề ở tầng 1 ngay tâm giữa xe – giảm xóc 98% êm nhất. Bạn bấm trực tiếp vào mã ghế [{$seatStr}] hoặc nút **⚡ Giữ Ghế Này (5 Phút)** để chọn thanh toán nhé! 😊";
            } else {
                $reply = "{$contradictionPrefix}Dạ với đoàn {$numPassengers} người{$destStr}{$dateLabel}, chuyến {$depTimeFormatted} đang trống cụm ghế **{$seatStr}** nằm cạnh nhau ở tầng 1 rất êm ái. Bạn bấm trực tiếp vào mã ghế [{$seatStr}] hoặc nút **⚡ Giữ Ghế Này (5 Phút)** để chọn thanh toán nhé! 😊";
            }
        } else {
            if ($isSayXe) {
                $reply = "{$contradictionPrefix}Dạ em đã ghi nhận bạn bị say xe{$destStr}{$dateLabel} ạ! 🚌 Với người say xe, em ưu tiên chọn ngay ghế **{$seatStr}** ở tầng 1 ngay tâm giữa xe – giảm xóc 98% êm nhất. Bạn bấm trực tiếp vào mã ghế [{$seatStr}] hoặc nút **⚡ Giữ Ghế Này (5 Phút)** để chọn thanh toán nhé! 😊";
            } elseif ($isElderly) {
                $reply = "{$contradictionPrefix}Dạ với người lớn tuổi{$destStr}{$dateLabel}, em đã chọn sẵn ghế **{$seatStr}** ở tầng 1 gần cửa để lên xuống thuận tiện nhất ạ. Bạn bấm trực tiếp vào mã ghế [{$seatStr}] hoặc nút **⚡ Giữ Ghế Này (5 Phút)** để chọn thanh toán nhé! 😊";
            } else {
                $reply = "{$contradictionPrefix}Dạ chuyến {$depTimeFormatted}{$destStr}{$dateLabel} đang trống ghế **{$seatStr}** ở tầng 1 rất êm ái. Bạn bấm trực tiếp vào mã ghế [{$seatStr}] hoặc nút **⚡ Giữ Ghế Này (5 Phút)** để chọn thanh toán nhé! 😊";
            }
        }

        return [
            'reply' => $curtainNote . $reply,
            'suggestions' => $isAskingCurtain
                ? ["Chốt ghế {$seatStr} tầng 1", "Đổi sang tầng 2 có rèm", "Xem sơ đồ ghế"]
                : ["Chốt ghế {$seatStr} cho tôi", "Lấy ghế {$chosenSeats[0]}", "Xem sơ đồ ghế"],
            'trips' => $this->formatTripsForClient(collect([$targetTrip]), $chosenSeats, $advice, $numPassengers),
            'source' => 'seat-physics-reasoning-good'
        ];
    }

    /**
     * Format clean fallback seat recommendation text aligned with current checkout UI.
     */
    private static function formatFallbackSeatRecommendation(
        string $seatStr,
        string $timeStr,
        int $numPassengers,
        bool $isBaby,
        bool $isSayXe
    ): string {
        $actionHint = "Bạn bấm trực tiếp vào mã ghế [{$seatStr}] hoặc nút **⚡ Giữ Ghế Này (5 Phút)** trên thẻ để chọn thanh toán (Full 100% hoặc cọc 30%) nhé! 😊";
        if ($numPassengers >= 2 && $isBaby) {
            return "Vì đoàn mình có {$numPassengers} người đi cùng trẻ nhỏ, em ưu tiên chọn sẵn cụm ghế **{$seatStr}** liền kề ở tầng 1 trên chuyến lúc {$timeStr} để gia đình nằm sát nhau tiện chăm sóc bé, tầng dưới thấp an toàn. {$actionHint}";
        }
        if ($numPassengers >= 2 && $isSayXe) {
            return "Vì đoàn mình có {$numPassengers} người và có bạn bị say xe, em ưu tiên chọn sẵn cụm {$numPassengers} ghế **{$seatStr}** liền kề ở tầng 1 ngay tâm giữa xe (giảm xóc êm nhất) trên chuyến lúc {$timeStr}. {$actionHint}";
        }
        if ($numPassengers >= 2) {
            return "Với yêu cầu {$numPassengers} vé nằm cạnh nhau, em đã chọn sẵn cụm ghế **{$seatStr}** liền kề ở tầng 1 trên chuyến lúc {$timeStr} rất êm ái. {$actionHint}";
        }
        if ($isSayXe) {
            return "Em ưu tiên chọn sẵn ghế **{$seatStr}** tầng 1 ngay tâm giữa xe (giảm xóc êm nhất chống say xe) cho bạn trên chuyến lúc {$timeStr}. {$actionHint}";
        }
        return "Em đã chọn sẵn ghế **{$seatStr}** tầng 1 êm ái trên chuyến lúc {$timeStr}. {$actionHint}";
    }

    /**
     * Tách biệt rõ ràng: Tra cứu thông tin mã vé KT-... vs Hủy vé (chỉ hủy khi có từ khóa hủy rõ ràng).
     */
    public function handleCancellationInquiry(string $message, string $lower, $user): ?array
    {
        $hotline = config('bus_knowledge.brand.hotline', '0906 123 931');
        $hasTicketCode = (bool) preg_match('/KT-[A-Z0-9]{4,10}/i', $message, $mTicketLookup);
        $isCancelKeyword = (bool) preg_match('/(hủy vé|trả vé|hủy chuyến đã đặt|hoàn cọc|hủy cọc|hủy mã vé|hủy giúp anh vé|hủy giúp chị vé|hủy vé tối nay|muốn hủy vé|xin hủy vé)/ui', $lower);

        if ($hasTicketCode && !$isCancelKeyword) {
            $code = strtoupper($mTicketLookup[0]);
            $booking = Booking::with(['trip.route', 'trip.bus', 'bookingSeats'])
                ->where('booking_code', $code)
                ->first();

            if (!$booking) {
                return [
                    'reply' => "Dạ em đã tra cứu trên hệ thống nhưng chưa tìm thấy vé mã **#{$code}** ạ. Anh/chị kiểm tra lại giúp em đúng 6 ký tự mã vé hoặc gọi tổng đài **{$hotline}** để được kiểm tra ngay nhé!",
                    'suggestions' => ["Hotline {$hotline}", 'Đến mục Vé Của Tôi'],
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
                'suggestions' => ["Đến mục Vé Của Tôi", "Hotline {$hotline}", "Chính sách hủy vé"],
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

        return [
            'reply' => "Dạ em đã chuẩn bị sẵn thủ tục hủy cho vé **#{$code}** ({$routeName}, lúc {$depTimeHour}) rồi ạ. Anh/chị bấm vào nút bên dưới để xác nhận hủy vé và nhận tiền hoàn cọc theo quy định nhé!",
            'suggestions' => ["Xác nhận hủy vé #{$code}", "Đến mục Vé Của Tôi", "Hotline {$hotline}"],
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