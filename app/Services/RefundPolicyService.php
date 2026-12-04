<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\CancellationPolicy;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;

class RefundPolicyService
{
    /**
     * Map bank display names to standard VietQR BIN/short codes.
     */
    private const BANK_QR_CODES = [
        'vietcombank' => 'VCB',
        'vcb' => 'VCB',
        'mbbank' => 'MB',
        'mb bank' => 'MB',
        'mb' => 'MB',
        'techcombank' => 'TCB',
        'tcb' => 'TCB',
        'vpbank' => 'VPB',
        'vpb' => 'VPB',
        'acb' => 'ACB',
        'bidv' => 'BIDV',
        'agribank' => 'VBA',
        'vba' => 'VBA',
        'tpbank' => 'TPB',
        'tpb' => 'TPB',
        'vib' => 'VIB',
        'sacombank' => 'STB',
        'stb' => 'STB',
        'vietinbank' => 'ICB',
        'icb' => 'ICB',
        'hdbank' => 'HDB',
        'shb' => 'SHB',
        'ocb' => 'OCB',
        'msb' => 'MSB',
        'seabank' => 'SEAB',
        'eximbank' => 'EIB',
    ];

    /**
     * Check whether a booking has already checked in / boarded the bus.
     */
    public static function isCheckedIn(Booking $booking): bool
    {
        return strtoupper((string) ($booking->checkin_status ?? '')) === 'CHECKED_IN'
            || strtoupper((string) ($booking->boarding_status ?? '')) === 'BOARDED'
            || (bool) ($booking->is_boarded ?? false);
    }

    /**
     * Calculate unified refund eligibility, tier percentage, and refund amount
     * for both DEPOSIT_PAID and PAID tickets (always strictly on actual paid_amount).
     */
    public static function evaluate(Booking $booking, ?Carbon $referenceTime = null): array
    {
        $booking->loadMissing(['trip']);
        $now = ($referenceTime ?: Carbon::now('Asia/Ho_Chi_Minh'))->copy()->timezone('Asia/Ho_Chi_Minh');

        $depTime = $booking->trip && $booking->trip->departure_time
            ? Carbon::parse($booking->trip->departure_time)->timezone('Asia/Ho_Chi_Minh')
            : null;

        $hoursUntilDep = $depTime ? round(($depTime->timestamp - $now->timestamp) / 3600, 1) : 0.0;
        if ($depTime && $now->gt($depTime)) {
            $hoursUntilDep = -1.0;
        }

        $isCheckedIn = self::isCheckedIn($booking);
        $isTripCompleted = in_array($booking->trip?->status, ['COMPLETED', 'CLOSED']);
        $createdAt = $booking->created_at ? Carbon::parse($booking->created_at)->timezone('Asia/Ho_Chi_Minh') : null;
        $minutesSinceBooking = $createdAt ? max(0, (int) floor(($now->timestamp - $createdAt->timestamp) / 60)) : 9999;
        $isGracePeriod = ($minutesSinceBooking <= 120 && !$isTripCompleted && !$isCheckedIn && $hoursUntilDep > 0);

        $paidAmount = self::resolveActualPaidAmount($booking);
        $totalAmount = (float) ($booking->total_amount ?? 0);
        $discountAmount = (float) ($booking->discount_amount ?? 0);
        $isUnpaid = ($booking->payment_status === 'UNPAID');
        $isFreeTicket = (!$isUnpaid && $paidAmount <= 0);

        if ($isCheckedIn) {
            return [
                'is_unpaid' => $isUnpaid,
                'is_free_ticket' => $isFreeTicket,
                'is_checked_in' => true,
                'is_trip_completed' => $isTripCompleted,
                'is_grace_period' => false,
                'minutes_since_booking' => $minutesSinceBooking,
                'hours_until_dep' => $hoursUntilDep,
                'policy_code' => 'ALREADY_CHECKED_IN',
                'policy_label' => 'Đã check-in lên xe (Không hỗ trợ hủy vé / hoàn tiền)',
                'refund_percent' => 0,
                'fee_percent' => 100,
                'paid_amount' => $paidAmount,
                'total_amount' => $totalAmount,
                'discount_amount' => $discountAmount,
                'refund_amount' => 0.0,
                'fee_amount' => $paidAmount,
                'is_eligible' => false,
            ];
        }

        if ($isUnpaid) {
            return [
                'is_unpaid' => true,
                'is_free_ticket' => false,
                'is_checked_in' => false,
                'is_trip_completed' => $isTripCompleted,
                'is_grace_period' => $isGracePeriod,
                'minutes_since_booking' => $minutesSinceBooking,
                'hours_until_dep' => $hoursUntilDep,
                'policy_code' => 'UNPAID_HOLD',
                'policy_label' => 'Chưa thanh toán / Giữ chỗ tạm',
                'refund_percent' => 0,
                'fee_percent' => 0,
                'paid_amount' => 0.0,
                'total_amount' => $totalAmount,
                'discount_amount' => $discountAmount,
                'refund_amount' => 0.0,
                'fee_amount' => 0.0,
                'is_eligible' => true,
            ];
        }

        if ($isFreeTicket) {
            return [
                'is_unpaid' => false,
                'is_free_ticket' => true,
                'is_checked_in' => false,
                'is_trip_completed' => $isTripCompleted,
                'is_grace_period' => $isGracePeriod,
                'minutes_since_booking' => $minutesSinceBooking,
                'hours_until_dep' => $hoursUntilDep,
                'policy_code' => 'FREE_TICKET',
                'policy_label' => 'Vé ưu đãi 0đ (Hủy giải phóng ghế, không phát sinh hoàn tiền)',
                'refund_percent' => 100,
                'fee_percent' => 0,
                'paid_amount' => 0.0,
                'total_amount' => $totalAmount,
                'discount_amount' => $discountAmount,
                'refund_amount' => 0.0,
                'fee_amount' => 0.0,
                'is_eligible' => (!$isTripCompleted && $hoursUntilDep >= 0),
            ];
        }

        if ($isGracePeriod) {
            $refundPercent = 100;
            $policyCode = 'GRACE_2H';
            $policyLabel = 'Ân hạn hủy nhanh trong 2h đầu (Hoàn 100%)';
            $isEligible = true;
        } elseif ($isTripCompleted || $hoursUntilDep < 0) {
            $refundPercent = 0;
            $policyCode = 'EXPIRED_DEPARTED';
            $policyLabel = 'Xe đã khởi hành / hoàn thành (Quá hạn - 0% tự động)';
            $isEligible = false;
        } else {
            $policies = CancellationPolicy::where('is_active', true)->orderBy('hours_before', 'desc')->get();
            if ($policies->isNotEmpty()) {
                $matched = $policies->first(fn($p) => $hoursUntilDep >= (float) $p->hours_before) ?: $policies->last();
                $refundPercent = (int) $matched->refund_percent;
            } else {
                $refundPercent = $hoursUntilDep >= 24 ? 100 : ($hoursUntilDep >= 12 ? 50 : 0);
            }

            if ($refundPercent >= 100) {
                $policyCode = 'BEFORE_24H';
                $policyLabel = 'Hủy trước giờ chạy > 24h (Hoàn 100%)';
            } elseif ($refundPercent > 0) {
                $policyCode = 'BEFORE_12_24H';
                $policyLabel = "Hủy trước giờ chạy 12h–24h (Hoàn {$refundPercent}%)";
            } else {
                $policyCode = 'UNDER_12H';
                $policyLabel = 'Hủy sát giờ < 12h (Quá hạn - Phí 100%)';
            }
            $isEligible = ($refundPercent > 0);
        }

        $refundAmount = (float) round($paidAmount * ($refundPercent / 100));
        $feeAmount = max(0.0, $paidAmount - $refundAmount);

        return [
            'is_unpaid' => false,
            'is_free_ticket' => false,
            'is_checked_in' => false,
            'is_trip_completed' => $isTripCompleted,
            'is_grace_period' => $isGracePeriod,
            'minutes_since_booking' => $minutesSinceBooking,
            'hours_until_dep' => $hoursUntilDep,
            'policy_code' => $policyCode,
            'policy_label' => $policyLabel,
            'refund_percent' => $refundPercent,
            'fee_percent' => max(0, 100 - $refundPercent),
            'paid_amount' => $paidAmount,
            'total_amount' => $totalAmount,
            'discount_amount' => $discountAmount,
            'refund_amount' => $refundAmount,
            'fee_amount' => $feeAmount,
            'is_eligible' => $isEligible,
        ];
    }

    /**
     * Resolve actual cash paid by customer (never refunding voucher discount).
     */
    public static function resolveActualPaidAmount(Booking $booking): float
    {
        if ($booking->payment_status === 'UNPAID') {
            return 0.0;
        }
        return max(0.0, (float) ($booking->paid_amount ?: 0));
    }

    /**
     * Build standard VietQR image link for bank refund, or null for MoMo/unsupported.
     */
    public static function buildRefundQrUrl(?string $bankName, ?string $accountNumber, ?string $accountName, float $amount, string $bookingCode): ?string
    {
        $cleanBankKey = strtolower(trim((string) $bankName));
        $cleanAcc = preg_replace('/[^0-9A-Za-z]/', '', (string) $accountNumber);
        if ($cleanBankKey === '' || $cleanAcc === '' || str_contains($cleanBankKey, 'momo')) {
            return null;
        }

        $qrBankCode = self::BANK_QR_CODES[$cleanBankKey] ?? null;
        if (!$qrBankCode) {
            foreach (self::BANK_QR_CODES as $needle => $code) {
                if (str_contains($cleanBankKey, $needle)) {
                    $qrBankCode = $code;
                    break;
                }
            }
        }
        if (!$qrBankCode) {
            return null;
        }

        $query = http_build_query(array_filter([
            'amount' => max(0, (int) round($amount)),
            'addInfo' => 'HOAN VE ' . $bookingCode,
            'accountName' => trim((string) $accountName) !== '' ? mb_strtoupper(trim((string) $accountName), 'UTF-8') : null,
        ], fn($v) => $v !== null && $v !== ''));

        return "https://img.vietqr.io/image/{$qrBankCode}-{$cleanAcc}-compact2.png?{$query}";
    }

    /**
     * Cancel unpaid hold or 0đ voucher ticket immediately without bank refund details.
     */
    public static function cancelWithoutBankRefund(Booking $booking, string $reason, ?string $actor = null): array
    {
        if (self::isCheckedIn($booking)) {
            return ['success' => false, 'error' => 'Vé đã được check-in lên xe nên không thể hủy vé hoặc hoàn tiền nữa.'];
        }

        $booking->loadMissing(['bookingSeats']);
        $oldSeats = $booking->bookingSeats->pluck('seat_number')->filter()->values()->all();

        $booking->payment_status = 'CANCELLED';
        $booking->checkin_status = 'CANCELLED';
        $booking->cancelled_at = $booking->cancelled_at ?: now();
        $booking->cancel_reason = $reason;
        $booking->bookingSeats()->delete();
        $booking->save();

        AuditLog::create([
            'trip_id' => $booking->trip_id,
            'action' => 'TICKET_CANCELLED_NO_REFUND',
            'description' => "Hủy vé #{$booking->booking_code} (0đ/chưa thanh toán) và giải phóng ghế " . implode(', ', $oldSeats) . ". Lý do: {$reason}",
            'performed_by' => $actor ?: ($booking->customer_name ?: 'Khách hàng'),
        ]);

        return ['success' => true, 'old_seats' => $oldSeats];
    }

    /**
     * Persist a customer's refund request consistently (shared by Web and AI Chat).
     */
    public static function submitRefundRequest(
        Booking $booking,
        string $bankName,
        string $accountNumber,
        string $accountName,
        string $reason,
        ?UploadedFile $qrFile = null,
        ?string $qrUrl = null,
        ?string $exceptionNote = null
    ): array {
        $eval = self::evaluate($booking);
        if (!empty($eval['is_checked_in'])) {
            return ['success' => false, 'error' => 'Vé đã được check-in lên xe thành công nên không thể hủy vé hoặc yêu cầu hoàn tiền nữa.', 'eval' => $eval];
        }
        if ($eval['is_unpaid'] || $eval['is_free_ticket']) {
            return ['success' => false, 'error' => 'Vé chưa phát sinh thanh toán tiền nên không tạo đơn hoàn tiền ngân hàng.', 'eval' => $eval];
        }

        $refundAmount = (float) $eval['refund_amount'];
        $qrPath = null;
        if ($qrFile) {
            $fileName = 'refund_qr_' . $booking->booking_code . '_' . time() . '.' . $qrFile->getClientOriginalExtension();
            $destDir = public_path('uploads/refund_qrs');
            if (!file_exists($destDir)) {
                mkdir($destDir, 0777, true);
            }
            $qrFile->move($destDir, $fileName);
            $qrPath = '/uploads/refund_qrs/' . $fileName;
        } elseif (!empty($qrUrl)) {
            $qrPath = $qrUrl;
        } else {
            $qrPath = self::buildRefundQrUrl($bankName, $accountNumber, $accountName, $refundAmount, $booking->booking_code);
        }

        $fullReason = trim($reason);
        if ($eval['is_grace_period']) {
            $fullReason .= ' [ÂN HẠN TRONG 2 GIỜ ĐẦU: HOÀN 100%]';
        } elseif (!$eval['is_eligible']) {
            $fullReason .= ' [NGOẠI LỆ QUÁ HẠN (<12H HOẶC ĐÃ CHẠY): ' . ($exceptionNote ?: 'Khách gửi yêu cầu xem xét hoàn tiền') . ']';
        }

        $booking->refund_bank_name = $bankName;
        $booking->refund_account_number = $accountNumber;
        $booking->refund_account_name = mb_strtoupper(trim($accountName), 'UTF-8');
        $booking->refund_qr_code = $qrPath;
        $booking->refund_amount = $refundAmount;
        $booking->refund_status = 'PENDING';
        $booking->refund_reason = $fullReason;
        $booking->refund_requested_at = now();

        $policyTag = " [{$eval['policy_label']}]";
        $actionNote = "Khách gửi đơn hủy vé & hoàn tiền (Chờ Admin duyệt) lúc " . now()->format('d/m/Y H:i')
            . ". STK: {$accountNumber} ({$bankName}) - Chủ TK: " . mb_strtoupper(trim($accountName), 'UTF-8')
            . " - Thực đóng: " . number_format($eval['paid_amount'], 0, ',', '.') . "đ"
            . " - Dự kiến hoàn: " . number_format($refundAmount, 0, ',', '.') . "đ ({$eval['refund_percent']}%)." . $policyTag;
        $booking->notes = $booking->notes ? ($booking->notes . ' | ' . $actionNote) : $actionNote;
        $booking->save();

        AuditLog::create([
            'trip_id' => $booking->trip_id,
            'action' => 'REFUND_REQUESTED',
            'description' => "Khách {$booking->customer_name} gửi yêu cầu hủy vé #{$booking->booking_code}, dự kiến hoàn " . number_format($refundAmount, 0, ',', '.') . "đ ({$eval['refund_percent']}%) qua {$accountNumber} ({$bankName}).",
            'performed_by' => $booking->customer_name ?: 'Khách hàng',
        ]);

        return ['success' => true, 'booking' => $booking, 'eval' => $eval, 'qr_path' => $qrPath];
    }
}
