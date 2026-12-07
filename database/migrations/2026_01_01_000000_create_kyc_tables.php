<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('kyc_steps', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->index();
            $t->string('step', 40);
            $t->string('status', 20)->index();        // needs_review | approved | rejected
            $t->longText('data')->nullable();          // encrypted JSON
            $t->string('reject_reason', 500)->nullable();
            $t->string('provider_ref', 100)->nullable();
            $t->string('unique_hash', 64)->nullable()->index();
            $t->unsignedBigInteger('reviewed_by')->nullable();
            $t->timestamp('reviewed_at')->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'step']);
        });
        Schema::create('kyc_files', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->index();
            $t->string('step', 40);
            $t->string('path');
            $t->string('mime', 60);
            $t->unsignedBigInteger('size');
            $t->string('sha256', 64);
            $t->timestamps();
            $t->unique(['user_id', 'step']);
        });
        Schema::create('kyc_audits', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('actor_id')->nullable()->index();
            $t->string('action', 40)->index();
            $t->unsignedBigInteger('user_id')->nullable()->index();
            $t->string('step', 40)->nullable();
            $t->string('ip', 45)->nullable();
            $t->json('meta')->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
        Schema::create('kyc_otps', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->index();
            $t->string('mobile', 11);
            $t->string('code_hash', 64);
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->timestamp('expires_at');
            $t->timestamp('verified_at')->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        foreach (['kyc_otps', 'kyc_audits', 'kyc_files', 'kyc_steps'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
