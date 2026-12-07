<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Bus;
use App\Models\RouteStop;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuditFixesRegressionTest extends TestCase
{
    use DatabaseTransactions;

    private function makeUser(string $role, string $suffix): User
    {
        return User::create([
            'name' => "Audit Fix {$role} {$suffix}",
            'email' => "audit_{$role}_{$suffix}@gmail.com",
            'phone' => '09' . str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT),
            'password' => Hash::make('Password@123'),
            'role' => $role,
            'status' => 'ACTIVE',
        ]);
    }

    public function test_voucher_10_percent_does_not_double_discount(): void
    {
        $trip = Trip::with('route.stops')->whereNotIn('status', ['COMPLETED', 'CLOSED', 'CANCELLED'])->first();
        $this->assertNotNull($trip);
        $trip->base_price = 150000;
        $trip->floor1_price = 150000;
        $trip->floor2_price = 140000;
        $trip->save();

        $user = $this->makeUser('customer', Str::random(5));
        $stopIds = $trip->route?->stops?->pluck('id')->toArray() ?: [1, 2];

        $res = $this->actingAs($user)->post("/trips/{$trip->id}/book", [
            'customer_name' => $user->name,
            'customer_phone' => $user->phone,
            'customer_email' => $user->email,
            'pickup_stop_id' => $stopIds[0],
            'dropoff_stop_id' => $stopIds[count($stopIds) - 1],
            'pickup_stop_name' => 'Điểm đón',
            'dropoff_stop_name' => 'Điểm trả',
            'seat_numbers' => ['Z81'],
            'payment_choice' => 'FULL',
            'voucher_code' => 'CHAOBAOMOI',
        ]);

        $res->assertRedirect();
        $booking = Booking::where('user_id', $user->id)->orderByDesc('id')->first();
        $this->assertNotNull($booking);
        $this->assertSame(15000.0, (float) $booking->discount_amount, 'CHAOBAOMOI must discount exactly 10% (15,000đ), not double 19%');
        $this->assertSame(135000.0, (float) $booking->total_amount, 'Total must be 135,000đ');
    }

    public function test_fake_google_login_and_free_ultra_membership_are_blocked(): void
    {
        $gRes = $this->get('/auth/google-login?email=admin');
        $gRes->assertRedirect(route('login'));
        $this->assertGuest();

        $customer = $this->makeUser('customer', Str::random(5));
        $mRes = $this->actingAs($customer)->postJson('/api/membership/subscribe', [
            'plan' => 'ULTRA',
        ]);
        $mRes->assertStatus(402);
        $customer->refresh();
        $this->assertNotSame('ULTRA', strtoupper((string) $customer->membership_plan));
    }

    public function test_roadside_ticket_succeeds_and_scanner_blocks_cancelled_ticket(): void
    {
        $trip = Trip::with('route.stops')->whereNotIn('status', ['COMPLETED', 'CLOSED', 'CANCELLED'])->first();
        $this->assertNotNull($trip);
        $dropoff = $trip->route?->stops?->last() ?? RouteStop::first();
        $this->assertNotNull($dropoff);

        $conductor = $this->makeUser('conductor', Str::random(5));

        $res = $this->actingAs($conductor)->postJson("/conductor/trips/{$trip->id}/roadside-ticket", [
            'customer_name' => 'Khách Dọc Đường Test',
            'customer_phone' => '0905123789',
            'dropoff_stop_id' => $dropoff->id,
            'seat_number' => 'Z82',
            'price' => 150000,
            'payment_method' => 'CASH',
        ]);
        $res->assertStatus(200);

        $cancelledBooking = Booking::create([
            'booking_code' => 'CANC-' . strtoupper(Str::random(5)),
            'trip_id' => $trip->id,
            'pickup_stop_id' => $dropoff->id,
            'dropoff_stop_id' => $dropoff->id,
            'customer_name' => 'Khách Đã Hủy',
            'customer_phone' => '0905000111',
            'customer_email' => 'cancelled@gmail.com',
            'total_seats' => 1,
            'total_amount' => 150000,
            'paid_amount' => 0,
            'payment_status' => 'REFUNDED',
            'payment_method' => 'VIETQR',
            'checkin_status' => 'PENDING',
            'qr_token' => 'QR-CANC-' . Str::random(8),
        ]);

        $scanRes = $this->actingAs($conductor)->postJson('/scanner/checkin', [
            'booking_id' => $cancelledBooking->id,
        ]);
        $scanRes->assertStatus(422);
    }

    public function test_admin_bulk_price_fleet_crud_and_driver_forms_succeed(): void
    {
        $admin = $this->makeUser('admin', Str::random(5));
        $driver = $this->makeUser('driver', Str::random(5));
        $trip = Trip::whereNotIn('status', ['COMPLETED', 'CLOSED', 'CANCELLED'])->first();
        $bus = Bus::first();
        $this->assertNotNull($trip);
        $this->assertNotNull($bus);

        $this->actingAs($admin)->post('/admin/trips/bulk-adjust-prices', [
            'scope' => 'selected',
            'trip_ids' => [$trip->id],
            'type' => 'fixed_price',
            'amount' => 165000,
            'target_floor' => 'floor1',
            'reason' => 'Test điều chỉnh giá',
        ])->assertRedirect()->assertSessionHas('success');

        $this->actingAs($admin)->post('/admin/pricing/rules', [
            'title' => 'Phụ thu cuối tuần Test',
            'rule_type' => 'WEEKEND',
            'multiplier_percent' => 10,
        ])->assertRedirect()->assertSessionHas('success');

        $this->actingAs($admin)->post('/admin/fleet-inventory/maintenance', [
            'plate_number' => $bus->license_plate,
            'service_title' => 'Thay dầu định kỳ Test',
            'service_type' => 'PERIODIC',
            'cost' => 1200000,
            'garage_name' => 'Gara Đà Nẵng',
            'service_date' => now()->toDateString(),
            'odo_km' => 15000,
        ])->assertRedirect()->assertSessionHas('success');

        $this->actingAs($admin)->post('/admin/fleet-inventory/fuel', [
            'plate_number' => $bus->license_plate,
            'driver_name' => 'Bác Tài Test',
            'trip_code' => $trip->trip_code,
            'distance_km' => 120,
            'liters_filled' => 26,
            'log_date' => now()->toDateString(),
        ])->assertRedirect()->assertSessionHas('success');

        $this->actingAs($admin)->post('/admin/fleet-inventory/fixed-expense', [
            'plate_number' => $bus->license_plate,
            'expense_category' => 'INSURANCE',
            'title' => 'Bảo hiểm TNDS Test',
            'provider_name' => 'Bảo Việt',
            'amount' => 2500000,
            'billing_period' => 'ANNUAL',
            'expiry_date' => now()->addYear()->toDateString(),
        ])->assertRedirect()->assertSessionHas('success');

        // Driver form field compatibility (delay_reason + type)
        $this->actingAs($driver)->post("/driver/trips/{$trip->id}/report-delay", [
            'delay_minutes' => 15,
            'delay_reason' => 'Mưa lớn QL1A',
        ])->assertRedirect()->assertSessionHas('success');

        $this->actingAs($driver)->post("/driver/trips/{$trip->id}/report-incident", [
            'type' => 'BREAKDOWN',
            'severity' => 'MEDIUM',
            'description' => 'Kiểm tra lốp xe',
            'location' => 'Km 50 QL1A',
        ])->assertRedirect()->assertSessionHas('success');
    }
}
