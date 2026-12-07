<?php
declare(strict_types=1);

namespace KycIran\Tests;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use KycIran\Events\LevelChanged;
use KycIran\Models\KycAudit;
use KycIran\Models\KycFile;
use KycIran\Models\KycStep;
use KycIran\Services\Kyc;
use KycIran\Support\KycException;
use KycIran\Support\Validators;
use KycIran\Tests\Stubs\RecordingSms;

final class KycTest extends TestCase
{
    private const NATIONAL = '0499370899';

    private function kyc(): Kyc
    {
        return $this->app->make(Kyc::class);
    }

    private function verifyMobile($user, string $mobile = '09123456789'): void
    {
        $this->kyc()->submit($user->id, 'mobile_national', ['mobile' => $mobile, 'national_code' => self::NATIONAL, 'code' => $this->otpFor($user, $mobile)]);
    }

    private function otpFor($user, string $mobile): string
    {
        $this->app->make(\KycIran\Services\OtpService::class)->send($user->id, $mobile);
        return RecordingSms::lastCode();
    }

    private function upload(string $name, string $bytes, string $mime = 'image/png'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'kyc');
        file_put_contents($path, $bytes);
        return new UploadedFile($path, $name, $mime, null, true);
    }

    public function test_validators(): void
    {
        $this->assertTrue(Validators::nationalCode('۰۴۹۹۳۷۰۸۹۹'));
        $this->assertFalse(Validators::nationalCode('0499370898'));
        $this->assertSame('09123456789', Validators::mobile('+98 912 345 6789'));
        $this->assertTrue(Validators::cardNumber('4111 1111 1111 1111'));
        $this->assertSame('1370/05/21', Validators::jalaliDate('۱۳۷۰-۵-۲۱'));
        $this->assertNull(Validators::jalaliDate('1370/13/01'));
        $this->assertSame('411111******1111', Validators::maskCard('4111111111111111'));
    }

    public function test_full_flow_reaches_level_three_and_fires_events(): void
    {
        Event::fake([LevelChanged::class]);
        $u = $this->user();
        $this->assertSame(0, $u->kycLevel());

        $this->verifyMobile($u);
        $this->assertSame(1, $u->kycLevel());

        $this->kyc()->submit($u->id, 'profile', ['father_name' => 'علی', 'birth_date' => '1370/05/21']);
        $this->assertSame(1, $u->kycLevel(), 'card still missing');
        $this->kyc()->submit($u->id, 'card', ['card_number' => '4111 1111 1111 1111']);
        $this->assertSame(2, $u->kycLevel());

        $png = $this->png();
        foreach (['id_card_photo', 'selfie_photo'] as $s) {
            $row = $this->kyc()->submit($u->id, $s, [], $this->upload("$s.png", $png));
            $this->assertSame('needs_review', $row->status, 'documents always wait for an admin');
            $this->kyc()->approve($row, 1);
        }
        $this->assertSame(2, $u->kycLevel());
        // video: use a fake mp4 header (ftyp) so finfo detects video/mp4
        $mp4 = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom" . str_repeat("\0", 64);
        $row = $this->kyc()->submit($u->id, 'selfie_video', [], $this->upload('v.mp4', $mp4, 'video/mp4'));
        $this->kyc()->approve($row, 1);
        $this->assertSame(3, $u->kycLevel());

        Event::assertDispatched(LevelChanged::class, fn ($e) => $e->from === 2 && $e->to === 3);
        $this->assertSame(3, $this->kyc()->status($u->id)['level']);
    }

    public function test_steps_are_locked_in_order(): void
    {
        $u = $this->user();
        $this->expectException(KycException::class);
        $this->kyc()->submit($u->id, 'card', ['card_number' => '4111111111111111']);
    }

    public function test_input_validation_messages(): void
    {
        $u = $this->user();
        try {
            $this->kyc()->submit($u->id, 'mobile_national', ['mobile' => '123', 'national_code' => '1111111111']);
            $this->fail('should throw');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('mobile', $e->errors());
            $this->assertArrayHasKey('national_code', $e->errors());
        }
        $this->assertSame(0, KycStep::count(), 'nothing saved on invalid input');
    }

    public function test_otp_rules(): void
    {
        $u = $this->user();
        $otp = $this->app->make(\KycIran\Services\OtpService::class);
        $otp->send($u->id, '09123456789');
        $this->assertStringContainsString(RecordingSms::lastCode(), RecordingSms::$sent[0][1]);
        try {
            $otp->send($u->id, '09123456789');
            $this->fail('resend too soon');
        } catch (KycException $e) {
            $this->assertSame(429, $e->getCode());
        }
        // wrong code does not verify
        try {
            $this->kyc()->submit($u->id, 'mobile_national', ['mobile' => '09123456789', 'national_code' => self::NATIONAL, 'code' => '000000']);
            $this->fail('wrong code');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('code', $e->errors());
        }
        // code for another number is useless
        $code = RecordingSms::lastCode();
        try {
            $this->kyc()->submit($u->id, 'mobile_national', ['mobile' => '09129999999', 'national_code' => self::NATIONAL, 'code' => $code]);
            $this->fail('other mobile');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('code', $e->errors());
        }
        // the real code works once
        $this->kyc()->submit($u->id, 'mobile_national', ['mobile' => '09123456789', 'national_code' => self::NATIONAL, 'code' => $code]);
        $this->assertSame(1, $u->kycLevel());
    }

    public function test_otp_sms_per_hour_is_capped(): void
    {
        config(['kyc.otp.resend_after' => 0, 'kyc.otp.sends_per_hour' => 3]);
        $u = $this->user();
        $otp = $this->app->make(\KycIran\Services\OtpService::class);
        for ($i = 0; $i < 3; $i++) {
            $otp->send($u->id, '0912000000' . $i);
        }
        $this->assertCount(3, RecordingSms::$sent);
        $this->expectException(KycException::class);
        $otp->send($u->id, '09120000009');
    }

    public function test_otp_attempts_are_limited(): void
    {
        $u = $this->user();
        $this->app->make(\KycIran\Services\OtpService::class)->send($u->id, '09123456789');
        $code = RecordingSms::lastCode();
        for ($i = 0; $i < 5; $i++) {
            try {
                $this->kyc()->submit($u->id, 'mobile_national', ['mobile' => '09123456789', 'national_code' => self::NATIONAL, 'code' => '111111']);
            } catch (ValidationException) {
            }
        }
        $this->expectException(ValidationException::class);   // even the right code is refused after 5 failures
        $this->kyc()->submit($u->id, 'mobile_national', ['mobile' => '09123456789', 'national_code' => self::NATIONAL, 'code' => $code]);
    }

    public function test_national_code_cannot_be_used_by_two_accounts(): void
    {
        $a = $this->user(); $b = $this->user();
        $this->verifyMobile($a);
        $this->expectException(ValidationException::class);
        $this->verifyMobile($b, '09121111111');
    }

    public function test_sensitive_data_is_encrypted_at_rest(): void
    {
        $u = $this->user();
        $this->verifyMobile($u);
        $this->kyc()->submit($u->id, 'profile', ['father_name' => 'علی', 'birth_date' => '1370/05/21']);
        $this->kyc()->submit($u->id, 'card', ['card_number' => '4111111111111111']);
        $raw = DB::table('kyc_steps')->pluck('data')->implode(' ');
        $this->assertStringNotContainsString(self::NATIONAL, $raw);
        $this->assertStringNotContainsString('4111111111111111', $raw);
        $status = $this->kyc()->status($u->id);
        $this->assertSame('411111******1111', $status['steps']['card']['data']['card_number']);
    }

    public function test_documents_are_encrypted_validated_and_replaced(): void
    {
        Storage::fake('local');
        $u = $this->user();
        $this->verifyMobile($u);
        $this->kyc()->submit($u->id, 'profile', ['father_name' => 'علی', 'birth_date' => '1370/05/21']);
        $this->kyc()->submit($u->id, 'card', ['card_number' => '4111111111111111']);

        // a text file pretending to be a PNG is refused
        try {
            $this->kyc()->submit($u->id, 'id_card_photo', [], $this->upload('x.png', 'not an image at all'));
            $this->fail('spoofed mime');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('file', $e->errors());
        }
        $row = $this->kyc()->submit($u->id, 'id_card_photo', [], $this->upload('x.png', $this->png()));
        $file = KycFile::where('user_id', $u->id)->first();
        $stored = Storage::disk('local')->get($file->path);
        $this->assertNotSame($this->png(), $stored, 'stored bytes are not the plain image');
        $this->assertSame($this->png(), $this->app->make(\KycIran\Services\FileVault::class)->read($file));

        // reject then resubmit replaces the old file
        $this->kyc()->reject($row, 'blurry', 1);
        $old = $file->path;
        $this->kyc()->submit($u->id, 'id_card_photo', [], $this->upload('y.png', $this->png()));
        Storage::disk('local')->assertMissing($old);
        $this->assertSame(1, KycFile::where('user_id', $u->id)->count());
    }

    public function test_oversized_file_is_refused(): void
    {
        config(['kyc.storage.max_image_kb' => 1]);
        $u = $this->user();
        $this->verifyMobile($u);
        $this->kyc()->submit($u->id, 'profile', ['father_name' => 'علی', 'birth_date' => '1370/05/21']);
        $this->kyc()->submit($u->id, 'card', ['card_number' => '4111111111111111']);
        $this->expectException(ValidationException::class);
        $this->kyc()->submit($u->id, 'id_card_photo', [], $this->upload('big.png', $this->png() . str_repeat('0', 5000)));
    }

    public function test_reject_needs_reason_and_unlocks_resubmission(): void
    {
        $u = $this->user();
        $this->verifyMobile($u);
        $step = KycStep::first();
        try {
            $this->kyc()->reject($step, '  ', 1);
            $this->fail('reason required');
        } catch (ValidationException) {
        }
        $this->kyc()->reject($step, 'mismatch', 1);
        $this->assertSame(0, $u->kycLevel());
        $this->assertSame('mismatch', $this->kyc()->status($u->id)['steps']['mobile_national']['reject_reason']);
        $this->verifyMobile($u);   // can try again
        $this->assertSame(1, $u->kycLevel());
    }

    public function test_cannot_resubmit_approved_or_pending(): void
    {
        $u = $this->user();
        $this->verifyMobile($u);
        $this->expectException(KycException::class);
        $this->verifyMobile($u);
    }

    public function test_http_api_and_admin_gate(): void
    {
        $u = $this->user(); $admin = $this->admin();
        $this->getJson('/api/kyc/status')->assertUnauthorized();
        $this->actingAs($u)->getJson('/api/kyc/status')->assertOk()->assertJsonPath('level', 0);
        $this->actingAs($u)->getJson('/api/kyc/admin/requests')->assertForbidden();

        $this->actingAs($u)->postJson('/api/kyc/otp', ['mobile' => '09123456789'])->assertOk();
        $this->actingAs($u)->postJson('/api/kyc/steps/mobile_national', [
            'mobile' => '09123456789', 'national_code' => self::NATIONAL, 'code' => RecordingSms::lastCode(),
        ])->assertCreated()->assertJsonPath('level', 1);
        $this->actingAs($u)->postJson('/api/kyc/steps/mobile_national', [])->assertStatus(409);
        $this->actingAs($u)->postJson('/api/kyc/steps/nope', [])->assertNotFound();
        $this->actingAs($u)->postJson('/api/kyc/steps/profile', ['father_name' => '1', 'birth_date' => 'x'])->assertStatus(422)->assertJsonValidationErrors(['father_name', 'birth_date']);
        $this->actingAs($u)->postJson('/api/kyc/steps/card', ['card_number' => '4111111111111111'])->assertStatus(403);

        // admin flow: upload goes to review, admin approves, opens the file (audited)
        $this->actingAs($u)->postJson('/api/kyc/steps/profile', ['father_name' => 'علی', 'birth_date' => '1370/05/21'])->assertCreated();
        $this->actingAs($u)->postJson('/api/kyc/steps/card', ['card_number' => '4111111111111111'])->assertCreated();
        $this->actingAs($u)->post('/api/kyc/steps/id_card_photo', ['file' => $this->upload('a.png', $this->png())], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('status', 'needs_review');

        $list = $this->actingAs($admin)->getJson('/api/kyc/admin/requests')->assertOk()->json('data');
        $this->assertCount(1, $list);
        $detail = $this->actingAs($admin)->getJson('/api/kyc/admin/users/' . $u->id)->assertOk()->json();
        $this->assertSame('411111******1111', collect($detail['steps'])->firstWhere('step', 'card')['data']['card_number']);
        $fileId = $detail['files'][0]['id'];
        $resp = $this->actingAs($admin)->get('/api/kyc/admin/files/' . $fileId);
        $resp->assertOk();
        $this->assertSame($this->png(), $resp->streamedContent());
        $this->assertTrue(KycAudit::where('action', 'view_file')->where('actor_id', $admin->id)->exists());

        $this->actingAs($admin)->postJson('/api/kyc/admin/steps/' . $list[0]['id'] . '/reject', [])->assertStatus(422);
        $this->actingAs($admin)->postJson('/api/kyc/admin/steps/' . $list[0]['id'] . '/approve')->assertOk()->assertJsonPath('status', 'approved');
    }

    public function test_level_middleware(): void
    {
        \Route::middleware(['api', 'auth', 'kyc.level:2'])->get('/secret', fn () => 'ok');
        $u = $this->user();
        $this->actingAs($u)->getJson('/secret')->assertForbidden()->assertJsonPath('required_level', 2);
        $this->verifyMobile($u);
        $this->kyc()->submit($u->id, 'profile', ['father_name' => 'علی', 'birth_date' => '1370/05/21']);
        $this->kyc()->submit($u->id, 'card', ['card_number' => '4111111111111111']);
        $this->actingAs($u)->getJson('/secret')->assertOk();
    }

    public function test_sms_notifications(): void
    {
        config(['kyc.notify.admin_mobiles' => ['09120000000'], 'kyc.provider' => \KycIran\Providers\ManualProvider::class]);
        $u = $this->user();
        $this->verifyMobile($u);   // manual provider: waits for review -> admin SMS
        $this->assertTrue(collect(RecordingSms::$sent)->contains(fn ($s) => $s[0] === '09120000000'));
        RecordingSms::$sent = [];
        $this->kyc()->approve(KycStep::first(), 1);   // level 1 reached -> user SMS
        $this->assertTrue(collect(RecordingSms::$sent)->contains(fn ($s) => $s[0] === '09123456789' && str_contains($s[1], 'سطح ۱')));
        RecordingSms::$sent = [];
        $this->kyc()->reject(KycStep::first(), 'bad scan', 1);
        $this->assertTrue(collect(RecordingSms::$sent)->contains(fn ($s) => str_contains($s[1], 'bad scan')));
    }

    public function test_purge_and_erasure(): void
    {
        Storage::fake('local');
        config(['kyc.retention_days' => 90]);
        $u = $this->user();
        $this->verifyMobile($u);
        $this->kyc()->submit($u->id, 'profile', ['father_name' => 'علی', 'birth_date' => '1370/05/21']);
        $this->kyc()->submit($u->id, 'card', ['card_number' => '4111111111111111']);
        $row = $this->kyc()->submit($u->id, 'id_card_photo', [], $this->upload('a.png', $this->png()));
        $this->kyc()->approve($row, 1);

        $this->assertSame(0, $this->kyc()->purgeExpired(), 'too recent');
        $row->update(['approved_at' => now()->subDays(91)]);
        $this->assertSame(1, $this->kyc()->purgeExpired());
        $this->assertSame(0, KycFile::count());
        $this->assertTrue($row->fresh()->data['file_purged']);
        $this->assertSame(0, $this->artisan('kyc:purge')->run());

        $this->kyc()->deleteUserData($u->id, 1);
        $this->assertSame(0, KycStep::where('user_id', $u->id)->count());
        $this->assertTrue(KycAudit::where('action', 'delete_user_data')->exists());
    }

    public function test_submission_rate_limit(): void
    {
        config(['kyc.rate_limit.submissions_per_hour' => 3]);
        $u = $this->user();
        for ($i = 0; $i < 3; $i++) {
            try {
                $this->kyc()->submit($u->id, 'mobile_national', ['mobile' => 'x', 'national_code' => 'y']);
            } catch (ValidationException) {
            }
        }
        $this->expectException(KycException::class);
        $this->kyc()->submit($u->id, 'mobile_national', ['mobile' => 'x', 'national_code' => 'y']);
    }
}
