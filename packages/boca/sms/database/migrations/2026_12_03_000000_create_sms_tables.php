<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * All SMS tables start with "sms_" so they never clash with the PMP's own tables.
 * sms_patients / sms_prescriptions mirror what the PMP knows; the PMP keeps them
 * up to date through Sms::prescriptionStatusChanged() or the /sms/api/rx-status endpoint.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_patients', function (Blueprint $t) {
            $t->id();
            $t->string('pmp_id', 40)->nullable()->index();
            $t->string('first_name', 60);
            $t->string('last_name', 60);
            $t->string('phone', 20)->unique(); // E.164: +13475550142
            $t->date('dob')->nullable();
            $t->string('language', 2)->default('en');
            $t->boolean('sms_consent')->default(true);
            $t->boolean('whatsapp_consent')->default(false);
            $t->boolean('marketing_consent')->default(false);
            $t->timestamp('opted_out_at')->nullable();
            $t->boolean('is_landline')->default(false);
            $t->timestamps();
        });

        Schema::create('sms_prescriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('patient_id')->constrained('sms_patients')->cascadeOnDelete();
            $t->string('rx_number', 30)->unique();
            $t->string('status', 20)->default('in_process')->index();
            $t->timestamp('status_changed_at')->nullable();
            $t->string('facility', 80)->default('Bronx · 1070 Southern Blvd');
            $t->timestamp('notified_ready_at')->nullable();
            $t->unsignedTinyInteger('reminder_count')->default(0);
            $t->timestamps();
        });

        Schema::create('sms_templates', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80);
            $t->string('group', 20)->default('General');
            $t->string('kind', 10)->default('rx');       // rx | marketing
            $t->string('status', 10)->default('draft');  // active | draft | archived
            $t->text('body_en');
            $t->text('body_es')->nullable();
            $t->string('archived_reason', 255)->nullable();
            $t->timestamps();
        });

        Schema::create('sms_conversations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('patient_id')->nullable()->constrained('sms_patients')->nullOnDelete();
            $t->string('phone', 20);
            $t->string('channel', 10)->default('sms');   // sms | whatsapp
            $t->unsignedBigInteger('assigned_to')->nullable()->index();
            $t->boolean('is_open')->default(true);
            $t->boolean('awaiting_reply')->default(false);
            $t->unsignedInteger('unread')->default(0);
            $t->timestamp('last_inbound_at')->nullable();
            $t->timestamp('activity_at')->nullable()->index();
            $t->timestamps();
            $t->unique(['phone', 'channel']);
        });

        Schema::create('sms_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('conversation_id')->constrained('sms_conversations')->cascadeOnDelete();
            $t->string('direction', 6);                  // in | out | note | system
            $t->text('body');
            $t->string('status', 10)->nullable()->index();
            $t->string('error', 255)->nullable();
            $t->string('provider_sid', 64)->nullable()->index();
            $t->unsignedBigInteger('sent_by')->nullable();
            $t->string('source', 10)->nullable();        // manual | automation | bulk | keyword
            $t->foreignId('template_id')->nullable()->constrained('sms_templates')->nullOnDelete();
            $t->string('kind', 80)->nullable()->index();
            $t->unsignedSmallInteger('rx_count')->default(0);
            $t->unsignedSmallInteger('segments')->default(0);
            $t->string('encoding', 10)->nullable();
            $t->timestamp('scheduled_for')->nullable();
            $t->timestamps();
            $t->index(['conversation_id', 'created_at']);
        });

        Schema::create('sms_automations', function (Blueprint $t) {
            $t->id();
            $t->string('key', 40)->unique();
            $t->string('name', 60);
            $t->string('description', 255);
            $t->string('trigger', 160);
            $t->boolean('enabled')->default(true);
            $t->boolean('locked')->default(false);
            $t->foreignId('template_id')->nullable()->constrained('sms_templates')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('sms_settings', function (Blueprint $t) {
            $t->id();
            $t->string('quiet_start', 5)->default('21:00');
            $t->string('quiet_end', 5)->default('08:00');
            $t->string('open_time', 5)->default('09:00');
            $t->string('close_time', 5)->default('20:00');
            $t->string('store_hours', 120)->default('Mon-Fri 9 AM-8 PM, Sat 10 AM-5 PM');
            $t->unsignedSmallInteger('merge_window_minutes')->default(10);
            $t->string('help_reply', 300)->default('BOCA Pharmacy: for help call 718-618-7878. Reply STOP to opt out.');
            $t->unsignedSmallInteger('confirm_bulk_over')->default(5);
            $t->boolean('mask_phone_numbers')->default(true);
            $t->boolean('warn_on_drug_names')->default(true);
            $t->timestamps();
        });

        Schema::create('sms_user_roles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->unique();
            $t->string('role', 12); // technician | pharmacist | manager
            $t->timestamps();
        });

        Schema::create('sms_audit_events', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('action', 60);
            $t->string('detail', 255)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['sms_audit_events', 'sms_user_roles', 'sms_settings', 'sms_automations', 'sms_messages',
                  'sms_conversations', 'sms_templates', 'sms_prescriptions', 'sms_patients'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
