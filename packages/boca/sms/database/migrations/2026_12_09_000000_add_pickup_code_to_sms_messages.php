<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sms_messages', function (Blueprint $t) {
            $t->string('pickup_code', 12)->nullable()->index()->after('rx_count');
            $t->boolean('pickup_code_manual')->default(false)->after('pickup_code');   // true = typed by staff, not made automatically
        });
        Schema::table('sms_settings', function (Blueprint $t) {
            // Empty = use config/sms.php (SMS_PICKUP_CODE_ORDER). The time is always 12-hour.
            $t->string('pickup_code_order', 12)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sms_messages', function (Blueprint $t) {
            $t->dropIndex(['pickup_code']);
            $t->dropColumn(['pickup_code', 'pickup_code_manual']);
        });
        Schema::table('sms_settings', function (Blueprint $t) {
            $t->dropColumn(['pickup_code_order']);
        });
    }
};
