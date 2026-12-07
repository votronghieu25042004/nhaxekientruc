<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class AccessControlSecurityTest extends TestCase
{
    use DatabaseTransactions;

    private function makeUser(string $role, string $suffix): User
    {
        return User::create([
            'name' => "Security Test {$role} {$suffix}",
            'email' => "sec_{$role}_{$suffix}@gmail.com",
            'phone' => '09' . str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT),
            'password' => Hash::make('Password@123'),
            'role' => $role,
            'status' => 'ACTIVE',
        ]);
    }

    public function test_guests_are_blocked_from_all_staff_portals_and_fast_login_backdoors(): void
    {
        foreach (['/admin', '/driver', '/conductor', '/staff', '/scanner', '/debug-check'] as $path) {
            $res = $this->get($path);
            $res->assertRedirect(route('login'));
            $this->assertGuest();
        }

        $fastGet = $this->get('/auth/fast-login/admin');
        $fastGet->assertRedirect(route('login'));
        $this->assertGuest();

        $fastPost = $this->post('/auth/fast-login', ['role' => 'driver']);
        $fastPost->assertRedirect(route('login'));
        $this->assertGuest();

        $fastJson = $this->postJson('/auth/fast-login', ['role' => 'conductor']);
        $fastJson->assertStatus(403);
        $this->assertGuest();
    }

    public function test_customer_cannot_access_admin_driver_conductor_or_scanner(): void
    {
        $customer = $this->makeUser('customer', Str::random(6));

        $this->actingAs($customer)->get('/admin')->assertStatus(403);
        $this->actingAs($customer)->get('/driver')->assertStatus(403);
        $this->actingAs($customer)->get('/conductor')->assertStatus(403);
        $this->actingAs($customer)->get('/staff')->assertStatus(403);
        $this->actingAs($customer)->get('/scanner')->assertStatus(403);

        $this->actingAs($customer)->postJson('/admin/trips/1/price', ['floor1_price' => 1000])->assertStatus(403);
        $this->actingAs($customer)->postJson('/conductor/scan-qr', ['qr_token' => 'TEST'])->assertStatus(403);
        $this->actingAs($customer)->postJson('/driver/trips/1/sos', ['message' => 'test'])->assertStatus(403);
        $this->actingAs($customer)->postJson('/api/scanner/verify', ['qr_token' => 'TEST'])->assertStatus(403);
        $this->actingAs($customer)->postJson('/api/ai/auto-notify', ['is_all' => true])->assertStatus(403);
    }

    public function test_guest_cannot_access_payment_ticket_detail_history_or_booking_endpoints(): void
    {
        $trip = Trip::with('route.stops')->where('status', '!=', 'CANCELLED')->first();
        $this->assertNotNull($trip);
        $stopIds = $trip->route?->stops?->pluck('id')->toArray() ?: [1, 2];

        $owner = $this->makeUser('customer', Str::random(6));
        $booking = Booking::create([
            'booking_code' => 'SEC-' . strtoupper(Str::random(5)),
            'trip_id' => $trip->id,
            'user_id' => $owner->id,
            'pickup_stop_id' => $stopIds[0],
            'dropoff_stop_id' => $stopIds[count($stopIds) - 1],
            'customer_name' => $owner->name,
            'customer_phone' => $owner->phone,
            'customer_email' => $owner->email,
            'total_seats' => 1,
            'total_amount' => 150000,
            'paid_amount' => 0,
            'payment_status' => 'UNPAID',
            'payment_method' => 'VIETQR',
            'checkin_status' => 'PENDING',
            'qr_token' => 'QR-SEC-' . Str::random(8),
        ]);

        $this->get("/booking/{$booking->booking_code}/payment")->assertRedirect(route('login'));
        $this->get("/booking/{$booking->booking_code}/detail")->assertRedirect(route('login'));
        $this->get("/booking/{$booking->booking_code}/review")->assertRedirect(route('login'));
        $this->get('/my-bookings')->assertRedirect(route('login'));

        $this->getJson('/api/my-bookings')->assertStatus(401);
        $this->getJson("/api/booking/{$booking->booking_code}/payment-status")->assertStatus(401);
        $this->postJson("/api/booking/{$booking->booking_code}/confirm-payment")->assertStatus(401);
        $this->getJson("/api/tickets/{$booking->booking_code}")->assertStatus(401);
        $this->postJson('/api/bookings/create', ['trip_id' => $trip->id])->assertStatus(401);
        $this->postJson('/api/ai/instant-book', [
            'trip_id' => $trip->id,
            'seats' => ['Z89'],
            'payment_mode' => 'full',
        ])->assertStatus(401);
        $this->postJson('/api/ai/confirm-payment', ['booking_code' => $booking->booking_code])->assertStatus(401);
        $this->postJson('/api/ai/cancel-hold', ['booking_code' => $booking->booking_code])->assertStatus(401);
        $this->postJson('/api/ai/submit-refund', [
            'booking_code' => $booking->booking_code,
            'bank_name' => 'MB',
            'account_number' => '123456',
            'account_name' => 'Test',
            'reason' => 'Test',
        ])->assertStatus(401);
    }

    public function test_customer_cannot_access_or_tamper_with_another_customers_booking(): void
    {
        $trip = Trip::with('route.stops')->where('status', '!=', 'CANCELLED')->first();
        $this->assertNotNull($trip);
        $stopIds = $trip->route?->stops?->pluck('id')->toArray() ?: [1, 2];

        $owner = $this->makeUser('customer', 'A_' . Str::random(4));
        $attacker = $this->makeUser('customer', 'B_' . Str::random(4));

        $booking = Booking::create([
            'booking_code' => 'OWN-' . strtoupper(Str::random(5)),
            'trip_id' => $trip->id,
            'user_id' => $owner->id,
            'pickup_stop_id' => $stopIds[0],
            'dropoff_stop_id' => $stopIds[count($stopIds) - 1],
            'customer_name' => $owner->name,
            'customer_phone' => $owner->phone,
            'customer_email' => $owner->email,
            'total_seats' => 1,
            'total_amount' => 150000,
            'paid_amount' => 0,
            'payment_status' => 'UNPAID',
            'payment_method' => 'VIETQR',
            'checkin_status' => 'PENDING',
            'qr_token' => 'QR-OWN-' . Str::random(8),
        ]);

        // Attacker bị chặn 403 trên mọi điểm truy cập vé của Owner
        $this->actingAs($attacker)->get("/booking/{$booking->booking_code}/payment")->assertStatus(403);
        $this->actingAs($attacker)->get("/booking/{$booking->booking_code}/detail")->assertStatus(403);
        $this->actingAs($attacker)->get("/booking/{$booking->booking_code}/review")->assertStatus(403);
        $this->actingAs($attacker)->getJson("/api/booking/{$booking->booking_code}/payment-status")->assertStatus(403);
        $this->actingAs($attacker)->postJson("/api/booking/{$booking->booking_code}/confirm-payment")->assertStatus(403);
        $this->actingAs($attacker)->postJson('/api/ai/cancel-hold', ['booking_code' => $booking->booking_code])->assertStatus(403);
        $this->actingAs($attacker)->postJson('/api/ai/confirm-payment', ['booking_code' => $booking->booking_code])->assertStatus(403);
        $this->actingAs($attacker)->postJson('/api/ai/submit-refund', [
            'booking_code' => $booking->booking_code,
            'bank_name' => 'MB',
            'account_number' => '123456',
            'account_name' => 'Attacker',
            'reason' => 'Steal refund',
        ])->assertStatus(403);
        $this->actingAs($attacker)->getJson("/api/tickets/{$booking->booking_code}")->assertStatus(403);

        // Attacker truyền SĐT của Owner vào api/my-bookings cũng không thể xem vé của Owner
        $myRes = $this->actingAs($attacker)->getJson('/api/my-bookings?phone=' . urlencode($owner->phone));
        $myRes->assertStatus(200);
        $codes = collect($myRes->json('bookings'))->pluck('booking_code')->all();
        $this->assertNotContains($booking->booking_code, $codes);

        // Chính chủ xem lại vé & trang thanh toán bình thường
        $this->actingAs($owner)->get("/booking/{$booking->booking_code}/payment")->assertStatus(200);
        $this->actingAs($owner)->get("/booking/{$booking->booking_code}/detail")->assertStatus(200);
    }

    public function test_authorized_roles_can_access_their_own_portals_and_webhooks_remain_open(): void
    {
        $admin = $this->makeUser('admin', Str::random(5));
        $driver = $this->makeUser('driver', Str::random(5));
        $conductor = $this->makeUser('conductor', Str::random(5));

        $this->actingAs($admin)->get('/admin')->assertStatus(200);
        $this->actingAs($driver)->get('/driver')->assertStatus(200);
        $this->actingAs($driver)->get('/admin')->assertStatus(403);
        $this->actingAs($conductor)->get('/conductor')->assertStatus(200);
        $this->actingAs($conductor)->get('/admin')->assertStatus(403);
        $this->actingAs($conductor)->get('/driver')->assertStatus(403);

        // External SePay webhook phải giữ được quyền nhận payload từ ngân hàng (không bị auth 401/302 chặn)
        $webhookRes = $this->postJson('/api/payment/webhook', [
            'content' => 'TEST_PING',
            'transferAmount' => 1000,
        ]);
        $this->assertNotContains($webhookRes->getStatusCode(), [302, 401, 403]);

        // Chat AI tư vấn ban đầu vẫn hoạt động cho khách
        $chatRes = $this->postJson('/api/ai/chat', ['message' => 'Xin chào']);
        $chatRes->assertStatus(200);
    }

    public function test_admin_login_accepts_admin_and_password_1_and_rejects_wrong_passwords(): void
    {
        // Sai mật khẩu phải bị từ chối tuyệt đối (kể cả mật khẩu cũ 123456 hay chuỗi bất kỳ)
        foreach (['123456', 'wrongpass', 'admin'] as $badPassword) {
            $failRes = $this->post('/login', [
                'email' => 'admin',
                'password' => $badPassword,
            ]);
            $failRes->assertSessionHasErrors('email');
            $this->assertGuest();
        }

        // Đúng Tk: admin, Mk: 1 phải đăng nhập thành công vào /admin
        $okRes = $this->post('/login', [
            'email' => 'admin',
            'password' => '1',
        ]);
        $okRes->assertRedirect('/admin');
        $this->assertAuthenticated();
        $this->assertSame('admin', strtolower((string) auth()->user()->role));
        $this->assertSame('admin', (string) auth()->user()->email);
    }
}
