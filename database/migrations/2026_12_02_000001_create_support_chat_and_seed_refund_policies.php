<?php

use App\Models\CancellationPolicy;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('support_conversations')) {
            Schema::create('support_conversations', function (Blueprint $table) {
                $table->id();
                $table->string('session_key', 100)->unique();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->string('customer_name', 120)->nullable();
                $table->string('customer_phone', 30)->nullable();
                $table->string('customer_email', 150)->nullable();
                $table->string('mode', 20)->default('AI')->index(); // AI | ADMIN
                $table->unsignedInteger('unread_admin_count')->default(0);
                $table->unsignedInteger('unread_user_count')->default(0);
                $table->text('last_message_preview')->nullable();
                $table->string('last_sender_role', 20)->nullable(); // user | ai | admin
                $table->timestamp('last_message_at')->nullable()->index();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('support_messages')) {
            Schema::create('support_messages', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('conversation_id')->index();
                $table->string('sender_role', 20); // user | ai | admin
                $table->string('sender_name', 120)->nullable();
                $table->unsignedBigInteger('sender_user_id')->nullable();
                $table->longText('content');
                $table->json('metadata')->nullable();
                $table->timestamps();
            });
        }

        // Seed 3 mốc hoàn tiền chuẩn thống nhất cho cả Cọc 30% và Full 100%
        $tiers = [
            ['name' => 'Hủy trước giờ khởi hành > 24 giờ', 'hours_before' => 24, 'refund_percent' => 100],
            ['name' => 'Hủy trước giờ khởi hành từ 12 - 24 giờ', 'hours_before' => 12, 'refund_percent' => 50],
            ['name' => 'Hủy sát giờ < 12 giờ / Đã qua giờ chạy', 'hours_before' => 0, 'refund_percent' => 0],
        ];
        foreach ($tiers as $tier) {
            CancellationPolicy::updateOrCreate(
                ['hours_before' => $tier['hours_before']],
                [
                    'name' => $tier['name'],
                    'refund_percent' => $tier['refund_percent'],
                    'is_active' => true,
                ]
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('support_messages');
        Schema::dropIfExists('support_conversations');
    }
};
