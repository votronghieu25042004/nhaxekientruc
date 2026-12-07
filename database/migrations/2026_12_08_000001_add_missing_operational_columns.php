<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('trips')) {
            Schema::table('trips', function (Blueprint $table) {
                if (!Schema::hasColumn('trips', 'rest_started_at')) {
                    $table->timestamp('rest_started_at')->nullable()->after('departed_at');
                }
                if (!Schema::hasColumn('trips', 'rest_resumed_at')) {
                    $table->timestamp('rest_resumed_at')->nullable()->after('rest_started_at');
                }
            });
        }

        if (Schema::hasTable('trip_expenses')) {
            Schema::table('trip_expenses', function (Blueprint $table) {
                if (!Schema::hasColumn('trip_expenses', 'receipt_image')) {
                    $table->string('receipt_image')->nullable()->after('description');
                }
                if (!Schema::hasColumn('trip_expenses', 'notes')) {
                    $table->text('notes')->nullable()->after('receipt_image');
                }
                if (!Schema::hasColumn('trip_expenses', 'status')) {
                    $table->string('status', 30)->default('APPROVED')->after('notes');
                }
            });
        }

        if (Schema::hasTable('incidents')) {
            Schema::table('incidents', function (Blueprint $table) {
                if (!Schema::hasColumn('incidents', 'driver_id')) {
                    $table->unsignedBigInteger('driver_id')->nullable()->after('bus_id');
                }
                if (!Schema::hasColumn('incidents', 'estimated_delay_minutes')) {
                    $table->integer('estimated_delay_minutes')->nullable()->after('severity');
                }
            });
        }

        if (Schema::hasTable('lost_founds')) {
            Schema::table('lost_founds', function (Blueprint $table) {
                if (!Schema::hasColumn('lost_founds', 'found_location')) {
                    $table->string('found_location')->nullable()->after('seat_number');
                }
                if (!Schema::hasColumn('lost_founds', 'recorded_by')) {
                    $table->string('recorded_by')->nullable()->after('found_by');
                }
            });
        }

        if (Schema::hasTable('audit_logs')) {
            Schema::table('audit_logs', function (Blueprint $table) {
                if (!Schema::hasColumn('audit_logs', 'bus_plate')) {
                    $table->string('bus_plate', 50)->nullable()->after('trip_id');
                }
                if (!Schema::hasColumn('audit_logs', 'user_role')) {
                    $table->string('user_role', 40)->nullable()->after('user_name');
                }
                if (!Schema::hasColumn('audit_logs', 'role')) {
                    $table->string('role', 40)->nullable()->after('user_role');
                }
                if (!Schema::hasColumn('audit_logs', 'category')) {
                    $table->string('category', 60)->nullable()->after('action');
                }
                if (!Schema::hasColumn('audit_logs', 'severity')) {
                    $table->string('severity', 30)->nullable()->after('category');
                }
                if (!Schema::hasColumn('audit_logs', 'ip_address')) {
                    $table->string('ip_address', 64)->nullable()->after('performed_by');
                }
            });
        }

        if (Schema::hasTable('bookings')) {
            Schema::table('bookings', function (Blueprint $table) {
                if (!Schema::hasColumn('bookings', 'points_redeemed')) {
                    $table->integer('points_redeemed')->default(0)->after('points_earned');
                }
                if (!Schema::hasColumn('bookings', 'points_discount')) {
                    $table->decimal('points_discount', 12, 0)->default(0)->after('points_redeemed');
                }
            });
        }

        if (Schema::hasTable('pricing_rules')) {
            Schema::table('pricing_rules', function (Blueprint $table) {
                if (!Schema::hasColumn('pricing_rules', 'title')) {
                    $table->string('title')->nullable()->after('name');
                }
                if (!Schema::hasColumn('pricing_rules', 'rule_type')) {
                    $table->string('rule_type')->nullable()->after('type');
                }
                if (!Schema::hasColumn('pricing_rules', 'multiplier_percent')) {
                    $table->decimal('multiplier_percent', 6, 2)->nullable()->after('multiplier');
                }
                if (!Schema::hasColumn('pricing_rules', 'start_date')) {
                    $table->date('start_date')->nullable()->after('multiplier_percent');
                }
                if (!Schema::hasColumn('pricing_rules', 'end_date')) {
                    $table->date('end_date')->nullable()->after('start_date');
                }
                if (!Schema::hasColumn('pricing_rules', 'days_of_week')) {
                    $table->json('days_of_week')->nullable()->after('end_date');
                }
                if (!Schema::hasColumn('pricing_rules', 'description')) {
                    $table->text('description')->nullable()->after('days_of_week');
                }
            });
        }

        if (Schema::hasTable('fixed_fleet_expenses')) {
            Schema::table('fixed_fleet_expenses', function (Blueprint $table) {
                if (!Schema::hasColumn('fixed_fleet_expenses', 'status')) {
                    $table->string('status', 30)->default('ACTIVE')->after('expiry_date');
                }
            });
        }
    }

    public function down(): void
    {
        // Giữ an toàn dữ liệu đồ án, không xóa cột khi rollback
    }
};
