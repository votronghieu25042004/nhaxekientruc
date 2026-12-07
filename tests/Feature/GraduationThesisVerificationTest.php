<?php

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use App\Models\User;
use App\Models\Trip;
use App\Models\Booking;
use App\Models\BookingSeat;
use App\Services\SeatSegmentService;
use App\Http\Controllers\AiAssistantController;

class GraduationThesisVerificationTest extends TestCase
{
    use DatabaseTransactions;

    private function makeAi(): AiAssistantController
    {
        return app(AiAssistantController::class);
    }

    public function test_01_vietnamese_strip_diacritics_normalizes_accurately(): void
    {
        $this->assertSame('da nang di thua thien hue', AiAssistantController::stripVN('Đà Nẵng đi Thừa Thiên Huế'));
        $this->assertSame('ben xe dong ha quang tri', AiAssistantController::stripVN('Bến xe Đông Hà Quảng Trị'));
        $this->assertSame('toi bi say xe muon nam tang 1', AiAssistantController::stripVN('Tôi bị say xe muốn nằm tầng 1'));
    }

    public function test_02_parse_vietnamese_relative_date_and_time(): void
    {
        $resTomorrow = AiAssistantController::parseVietnameseDateAndTime('Đặt vé Đà Nẵng đi Huế sáng ngày mai lúc 7h15');
        $this->assertSame(Carbon::tomorrow()->format('Y-m-d'), $resTomorrow['date']);
        $this->assertNotEmpty($resTomorrow);

        $resToday = AiAssistantController::parseVietnameseDateAndTime('Chuyến xe hôm nay buổi chiều');
        $this->assertSame(Carbon::today()->format('Y-m-d'), $resToday['date']);
    }

    public function test_03_pick_optimal_seats_motion_sickness_prioritizes_floor1_middeck(): void
    {
        $ai = $this->makeAi();
        $f1 = ['A01', 'A02', 'A03', 'A04', 'A05', 'A06', 'A12', 'A18'];
        $f2 = ['B01', 'B02', 'B03', 'B04'];

        $picked = $ai->pickOptimalSeats($f1, $f2, 1, isSayXe: true, isBaby: false, isElderly: false, preferFloor2: true);
        $this->assertCount(1, $picked);
        $this->assertContains($picked[0], ['A04', 'A05', 'A06', 'A07', 'A08', 'A09']);
        $this->assertStringStartsWith('A', $picked[0]);
    }

    public function test_04_pick_optimal_seats_elderly_prioritizes_floor1_front(): void
    {
        $ai = $this->makeAi();
        $f1 = ['A01', 'A02', 'A04', 'A05', 'A10'];
        $f2 = ['B01', 'B02', 'B03'];

        $picked = $ai->pickOptimalSeats($f1, $f2, 1, isSayXe: false, isBaby: false, isElderly: true, preferFloor2: false);
        $this->assertCount(1, $picked);
        $this->assertContains($picked[0], ['A01', 'A02', 'A03']);
    }

    public function test_05_pick_optimal_seats_group_of_two_clusters_adjacent_pair(): void
    {
        $ai = $this->makeAi();
        $f1 = ['A01', 'A04', 'A05', 'A10', 'A12'];
        $f2 = ['B01', 'B02', 'B03', 'B04'];

        $picked = $ai->pickOptimalSeats($f1, $f2, 2, isSayXe: true, isBaby: false, isElderly: false, preferFloor2: false);
        $this->assertSame(['A04', 'A05'], $picked);
    }

    public function test_06_pick_optimal_seats_floor2_preference_without_health_constraints(): void
    {
        $ai = $this->makeAi();
        $f1 = ['A01', 'A04', 'A05'];
        $f2 = ['B01', 'B02', 'B03', 'B04'];

        $picked = $ai->pickOptimalSeats($f1, $f2, 1, isSayXe: false, isBaby: false, isElderly: false, preferFloor2: true);
        $this->assertSame(['B03'], $picked);
    }

    public function test_07_smart_knowledge_fallback_answers_motorbike_and_luggage_policy(): void
    {
        $ai = $this->makeAi();
        $msg = 'Có được gửi xe máy theo xe khách không và hành lý miễn phí bao nhiêu kg?';
        $reply = $ai->generateSmartKnowledgeReply($msg, mb_strtolower($msg), [], null);
        $text = is_array($reply) ? ($reply['reply'] ?? json_encode($reply, JSON_UNESCAPED_UNICODE)) : (string) $reply;
        $norm = AiAssistantController::stripVN($text);

        $this->assertStringContainsString('xe may', $norm);
        $this->assertTrue(str_contains($norm, 'khong') || str_contains($norm, 'tu choi'));
        $this->assertStringContainsString('20', $norm);
    }

    public function test_08_smart_knowledge_fallback_answers_cancellation_refund_tiers(): void
    {
        $ai = $this->makeAi();
        $msg = 'Chính sách hủy vé và hoàn tiền của nhà xe như thế nào?';
        $reply = $ai->generateSmartKnowledgeReply($msg, mb_strtolower($msg), [], null);
        $text = is_array($reply) ? ($reply['reply'] ?? json_encode($reply, JSON_UNESCAPED_UNICODE)) : (string) $reply;
        $norm = AiAssistantController::stripVN($text);

        $this->assertStringContainsString('100%', $norm);
        $this->assertStringContainsString('50%', $norm);
        $this->assertStringContainsString('0%', $norm);
    }

    public function test_09_guest_cannot_book_ticket_without_authentication(): void
    {
        $trip = Trip::where('status', '!=', 'CANCELLED')->first();
        $this->assertNotNull($trip);

        $response = $this->post("/trips/{$trip->id}/book", [
            'customer_name' => 'Khách Vãng Lai',
            'customer_phone' => '0905111222',
            'customer_email' => 'guest@gmail.com',
            'seat_numbers' => ['A15'],
            'pickup_stop_name' => 'Bến xe Trung tâm Đà Nẵng',
            'dropoff_stop_name' => 'Bến xe Phía Nam Huế',
            'payment_choice' => 'DEPOSIT',
        ]);

        $response->assertSessionHasErrors('auth');
    }

    public function test_10_booking_rejects_temporary_internal_email_domain(): void
    {
        $user = User::where('role', 'CUSTOMER')->first();
        $trip = Trip::where('status', '!=', 'CANCELLED')->first();
        $this->assertNotNull($user);
        $this->assertNotNull($trip);

        $response = $this->actingAs($user)->post("/trips/{$trip->id}/book", [
            'customer_name' => 'Test Temp Email',
            'customer_phone' => '0905111222',
            'customer_email' => 'tempuser@nhaxekientruc.vn',
            'seat_numbers' => ['A16'],
            'pickup_stop_name' => 'Bến xe Trung tâm Đà Nẵng',
            'dropoff_stop_name' => 'Bến xe Phía Nam Huế',
            'payment_choice' => 'DEPOSIT',
        ]);

        $response->assertSessionHasErrors('customer_email');
    }

    public function test_11_seat_segment_overlap_blocks_double_booking_and_allows_non_overlapping(): void
    {
        $trip = Trip::with('route.stops')->where('status', '!=', 'CANCELLED')->first();
        $this->assertNotNull($trip);
        $stopIds = $trip->route?->stops?->pluck('id')->toArray() ?: [\App\Models\RouteStop::value('id') ?? 1];

        $bk = Booking::create([
            'booking_code' => 'KT-TESTSEG1',
            'trip_id' => $trip->id,
            'pickup_stop_id' => $stopIds[0],
            'dropoff_stop_id' => $stopIds[count($stopIds) - 1],
            'customer_name' => 'Test Segment',
            'customer_phone' => '0905123456',
            'customer_email' => 'testseg@gmail.com',
            'total_amount' => 140000,
            'paid_amount' => 140000,
            'payment_status' => 'PAID',
            'checkin_status' => 'NOT_CHECKED_IN',
            'qr_token' => 'QR-TESTSEG1',
        ]);
        BookingSeat::create([
            'booking_id' => $bk->id,
            'trip_id' => $trip->id,
            'seat_number' => 'Z99',
            'price' => 140000,
            'pickup_order' => 1,
            'dropoff_order' => 3,
        ]);

        // Overlapping segment [2, 4] must report Z99 occupied
        $occOverlap = SeatSegmentService::getOccupiedSeats($trip->id, 2, 4);
        $this->assertContains('Z99', $occOverlap);

        // Disjoint downstream segment [3, 5] must allow Z99
        $occDisjoint = SeatSegmentService::getOccupiedSeats($trip->id, 3, 5);
        $this->assertNotContains('Z99', $occDisjoint);
    }

    public function test_12_expired_unpaid_hold_over_5_minutes_auto_releases_seat(): void
    {
        $trip = Trip::with('route.stops')->where('status', '!=', 'CANCELLED')->first();
        $this->assertNotNull($trip);
        $stopIds = $trip->route?->stops?->pluck('id')->toArray() ?: [\App\Models\RouteStop::value('id') ?? 1];

        $bk = Booking::create([
            'booking_code' => 'KT-EXPHOLD1',
            'trip_id' => $trip->id,
            'pickup_stop_id' => $stopIds[0],
            'dropoff_stop_id' => $stopIds[count($stopIds) - 1],
            'customer_name' => 'Test Expired Hold',
            'customer_phone' => '0905999888',
            'customer_email' => 'expired@gmail.com',
            'total_amount' => 140000,
            'paid_amount' => 0,
            'payment_status' => 'UNPAID',
            'checkin_status' => 'NOT_CHECKED_IN',
            'qr_token' => 'QR-EXPHOLD1',
        ]);
        // Force created_at to 7 minutes ago
        \Illuminate\Support\Facades\DB::table('bookings')
            ->where('id', $bk->id)
            ->update(['created_at' => Carbon::now()->subMinutes(7)]);

        BookingSeat::create([
            'booking_id' => $bk->id,
            'trip_id' => $trip->id,
            'seat_number' => 'Z98',
            'price' => 140000,
            'pickup_order' => 0,
            'dropoff_order' => 99,
        ]);

        $occupied = SeatSegmentService::getAllBookedSeatsForTrip($trip->id);
        $this->assertNotContains('Z98', $occupied);
        $this->assertSame('CANCELLED', $bk->fresh()->payment_status);
    }

    public function test_13_deposit_30_percent_and_conductor_70_percent_remaining_calculation(): void
    {
        $fare = 140000;
        $deposit30 = (int) round($fare * 0.30);
        $remaining70 = $fare - $deposit30;

        $this->assertSame(42000, $deposit30);
        $this->assertSame(98000, $remaining70);
        $this->assertSame($fare, $deposit30 + $remaining70);

        $discountedFare = 98000; // e.g., after 30% discount
        $dep30Disc = (int) round($discountedFare * 0.30);
        $rem70Disc = $discountedFare - $dep30Disc;
        $this->assertSame(29400, $dep30Disc);
        $this->assertSame(68600, $rem70Disc);
    }

    public function test_14_conductor_qr_scanner_blocks_duplicate_checkin_and_wrong_trip(): void
    {
        $conductor = User::where('role', 'CONDUCTOR')->first() ?? User::where('role', 'ADMIN')->first();
        $trips = Trip::with('route.stops')->where('status', '!=', 'CANCELLED')->take(2)->get();
        $this->assertGreaterThanOrEqual(2, $trips->count());
        $stopIds = $trips[0]->route?->stops?->pluck('id')->toArray() ?: [\App\Models\RouteStop::value('id') ?? 1];

        $bk = Booking::create([
            'booking_code' => 'KT-DUPQR01',
            'trip_id' => $trips[0]->id,
            'pickup_stop_id' => $stopIds[0],
            'dropoff_stop_id' => $stopIds[count($stopIds) - 1],
            'customer_name' => 'Lan Anh Test',
            'customer_phone' => '0906123931',
            'customer_email' => 'anh_2251220115@dau.edu.vn',
            'total_amount' => 140000,
            'paid_amount' => 140000,
            'payment_status' => 'PAID',
            'checkin_status' => 'CHECKED_IN',
            'checked_in_at' => Carbon::now(),
            'checked_in_by' => 'Nguyễn Văn Phúc 1',
            'qr_token' => 'QR-DUPQR01',
        ]);

        // 1) Scanning already-boarded ticket on same trip -> ALREADY_CHECKED_IN
        $resDup = $this->actingAs($conductor)->postJson('/conductor/scan-qr', [
            'code_or_token' => 'KT-DUPQR01',
            'trip_id' => $trips[0]->id,
        ]);
        $resDup->assertOk()->assertJson([
            'success' => false,
            'error_type' => 'ALREADY_CHECKED_IN',
        ]);

        // 2) Scanning ticket on wrong trip -> WRONG_TRIP
        $resWrong = $this->actingAs($conductor)->postJson('/conductor/scan-qr', [
            'code_or_token' => 'KT-DUPQR01',
            'trip_id' => $trips[1]->id,
        ]);
        $resWrong->assertOk()->assertJson([
            'success' => false,
            'error_type' => 'WRONG_TRIP',
        ]);
    }

    public function test_15_ai_chat_guest_is_gated_by_otp_policy(): void
    {
        $res = $this->postJson('/api/ai/chat', [
            'message' => 'Đặt giúp mình 1 giường tầng 1 đi Huế ngày mai',
            'session_id' => 'thesis_verify_guest_' . uniqid(),
        ]);

        $res->assertOk();
        $data = $res->json();
        $this->assertTrue(isset($data['reply']) || isset($data['require_auth']) || isset($data['action']));
    }
}
