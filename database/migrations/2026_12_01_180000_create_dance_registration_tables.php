<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('dance_program_schedules')) {
            Schema::create('dance_program_schedules', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->string('program_id', 64);
                $table->date('start_date')->nullable();
                $table->date('registration_deadline')->nullable();
            });
        }

        if (! Schema::hasTable('dance_registrations')) {
            Schema::create('dance_registrations', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('family_id');
                $table->unsignedBigInteger('marketing_profile_id')->nullable();
                $table->string('program_id', 64);
                $table->string('session_id', 40)->default('');
                $table->date('camp_start_date')->nullable();
                $table->longText('family_details');
                $table->string('status', 20);
                $table->string('active_key', 64)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('dance_families')) {
            Schema::create('dance_families', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->string('email', 254);
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('dance_family_links')) {
            Schema::create('dance_family_links', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->string('email', 254);
                $table->char('token_hash', 64);
                $table->timestamp('expires_at');
                $table->timestamp('consumed_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasIndex('dance_program_schedules', 'dance_program_scope')) {
            Schema::table('dance_program_schedules', fn (Blueprint $t) => $t->unique(['tenant_id', 'program_id'], 'dance_program_scope'));
        }
        if (! Schema::hasIndex('dance_registrations', 'dance_active_signup')) {
            Schema::table('dance_registrations', fn (Blueprint $t) => $t->unique(['tenant_id', 'active_key'], 'dance_active_signup'));
        }
        if (! Schema::hasIndex('dance_registrations', 'dance_family_scope')) {
            Schema::table('dance_registrations', fn (Blueprint $t) => $t->index(['tenant_id', 'family_id', 'created_at'], 'dance_family_scope'));
        }
        if (! Schema::hasIndex('dance_registrations', 'dance_session_scope')) {
            Schema::table('dance_registrations', fn (Blueprint $t) => $t->index(['tenant_id', 'program_id', 'session_id', 'status'], 'dance_session_scope'));
        }
        if (! Schema::hasIndex('dance_families', 'dance_family_email')) {
            Schema::table('dance_families', fn (Blueprint $t) => $t->unique(['tenant_id', 'email'], 'dance_family_email'));
        }
        if (! Schema::hasIndex('dance_family_links', 'dance_link_token')) {
            Schema::table('dance_family_links', fn (Blueprint $t) => $t->unique(['tenant_id', 'token_hash'], 'dance_link_token'));
        }
        if (! Schema::hasIndex('dance_family_links', 'dance_link_email')) {
            Schema::table('dance_family_links', fn (Blueprint $t) => $t->index(['tenant_id', 'email', 'created_at'], 'dance_link_email'));
        }
    }

    public function down(): void
    {
        // Keep families’ registration history during an application rollback.
    }
};
