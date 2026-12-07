<?php

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use App\Models\User;
use App\Models\Trip;
use App\Models\Booking;
use App\Services\VietQrService;

class BookingQrAmountConsistencyTest extends TestCase
{
    use DatabaseTransactions;

    public function test_web_booking_voucher_uses_floor_price_not_mismatched_base_price(): void
    {
        // Tìm hoặc dựng tạm 1 trip có base_price != floor1_price (ví dụ base=120k, floor1=150k, floor2=140k)
        $trip = Trip::with('route.stops')
            ->whereColumn('base_price', '!=', 'floor1_price')
            ->whereNotIn('status', ['COMPLETED', 'CLOSED', 'CANCELLED'])
            ->first() ?? Trip::with('route.stops')->whereNotIn('status', ['COMPLETED', 'CLOSED', 'CANCELLED'])->first();

        $this->assertNotNull($trip);
        $trip->base_price = 120000;
        $trip->floor1_price = 150000;
        $trip->floor2_price = 140000;
        $trip->save();

        $student = User::where('email', 'LIKE', '%.edu.vn')->first() ?? User::where('role', 'CUSTOMER')->first();
        $this->assertNotNull($student);
        if (!str_ends_with(strtolower($student->email), '.edu.vn')) {
            $student->email = 'sv_qr_test@dau.edu.vn';
            $student->is_student = true;
            $student->save();
        }
        $student->membership_plan = 'PRO';
        $student->membership_discount_percent = 30;
        $student->student_discount_expires_at = now()->addYear();
        $student->membership_expires_at = now()->addYear();
        $student->save();

        $stopIds = $trip->route?->stops?->pluck('id')->toArray() ?: [1, 2];

        // Đặt 1 ghế Tầng 1 (Z91) = 150.000đ + áp mã SINHVIEN30 (-30% = -45.000đ) => PHẢI LÀ 105.000đ
        $res = $this->actingAs($student)->post("/trips/{$trip->id}/book", [
            'customer_name' => $student->name,
            'customer_phone' => $student->phone ?: '0906123931',
            'customer_email' => $student->email,
            'pickup_stop_id' => $stopIds[0],
            'dropoff_stop_id' => $stopIds[count($stopIds) - 1],
            'pickup_stop_name' => 'Điểm đón Test',
            'dropoff_stop_name' => 'Điểm trả Test',
            'seat_numbers' => ['Z91'],
            'payment_choice' => 'DEPOSIT', // Cố tình gửi DEPOSIT khi có voucher -> hệ thống phải ép FULL 100%
            'voucher_code' => 'SINHVIEN30',
        ]);

        $res->assertRedirect();
        $booking = Booking::where('trip_id', $trip->id)->orderByDesc('id')->first();
        $this->assertNotNull($booking);
        $this->assertSame(45000.0, (float) $booking->discount_amount, 'Discount must be 30% of floor1_price (150k), not base_price (120k)');
        $this->assertSame(105000.0, (float) $booking->total_amount, 'Total amount must equal 150k - 45k = 105k');
        $this->assertNotSame('DEPOSIT_30', $booking->payment_method, 'Voucher booking must require 100% payment');

        // Kiểm tra dữ liệu trang paymentScreen & QR payload
        $qr = VietQrService::generatePaymentData($booking, (float) $booking->total_amount);
        $this->assertSame(105000, $qr['amount']);
        $this->assertStringContainsString('amount=105000', $qr['mbbank_qr_url']);
        $this->assertStringContainsString('5406105000', $qr['mbbank_payload']);
    }

    public function test_deposit_30_and_partial_remaining_70_qr_amounts_match(): void
    {
        $trip = Trip::with('route.stops')->whereNotIn('status', ['COMPLETED', 'CLOSED', 'CANCELLED'])->first();
        $this->assertNotNull($trip);
        $trip->floor1_price = 150000;
        $trip->floor2_price = 140000;
        $trip->save();

        $user = User::where('role', 'CUSTOMER')->first();
        $this->assertNotNull($user);
        $stopIds = $trip->route?->stops?->pluck('id')->toArray() ?: [1, 2];

        // Đặt 2 ghế: Z92 (150k -> F1) và B99 (140k -> F2) => Tổng 290.000đ, cọc 30% = 87.000đ
        // (lưu ý Z92 không bắt đầu bằng B nên tính floor1=150k, B99 bắt đầu bằng B nên tính floor2=140k)
        $res = $this->actingAs($user)->post("/trips/{$trip->id}/book", [
            'customer_name' => $user->name,
            'customer_phone' => $user->phone ?: '0906123931',
            'customer_email' => filter_var($user->email, FILTER_VALIDATE_EMAIL) && !str_ends_with($user->email, '@nhaxekientruc.vn')
                ? $user->email : 'khach_test_qr@gmail.com',
            'pickup_stop_id' => $stopIds[0],
            'dropoff_stop_id' => $stopIds[count($stopIds) - 1],
            'pickup_stop_name' => 'Điểm đón Test',
            'dropoff_stop_name' => 'Điểm trả Test',
            'seat_numbers' => ['Z92', 'B99'],
            'payment_choice' => 'DEPOSIT',
        ]);

        $res->assertRedirect();
        $booking = Booking::where('trip_id', $trip->id)->orderByDesc('id')->first();
        $this->assertNotNull($booking);
        $this->assertSame(290000.0, (float) $booking->total_amount);
        $this->assertSame('DEPOSIT_30', $booking->payment_method);

        // Chưa trả tiền -> QR phải ra đúng 30% = 87.000đ
        $qr30 = VietQrService::generatePaymentData($booking);
        $this->assertSame(87000, $qr30['amount']);
        $this->assertStringContainsString('540587000', $qr30['mbbank_payload']);

        // Sau khi cọc xong 30% -> QR thu tiếp phần còn lại phải ra đúng 70% = 203.000đ
        $booking->payment_status = 'DEPOSIT_PAID';
        $booking->paid_amount = 87000;
        $booking->save();

        $qr70 = VietQrService::generatePaymentData($booking);
        $this->assertSame(203000, $qr70['amount']);
        $this->assertStringContainsString('5406203000', $qr70['mbbank_payload']);
    }
}
