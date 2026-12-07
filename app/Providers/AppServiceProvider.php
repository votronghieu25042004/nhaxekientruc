<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Artisan;
use App\Models\Trip;
use Carbon\Carbon;

use Illuminate\Support\Facades\Mail;
use App\Mail\Transport\WebhookTransport;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Đăng ký custom Mail driver 'webhook' để gửi email qua HTTPS port 443 trên Cloud (bỏ qua tường lửa Render)
        Mail::extend('webhook', function (array $config = []) {
            $url = $config['url'] ?? env('EMAIL_WEBHOOK_URL', '');
            return new WebhookTransport($url);
        });
        // KHÔNG tự động chạy db:seed trong console vì DatabaseSeeder có lệnh truncate xóa sạch dữ liệu thật.
        // Việc đồng bộ trạng thái chuyến nên chạy qua lịch trình chủ động (Trip::syncRealTimeStatuses).
    }
}
