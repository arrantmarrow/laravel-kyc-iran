# laravel-kyc-iran

ماژول احراز هویت (KYC) برای Laravel، مناسب سایت‌های ایرانی. همان طرح [wp-kyc-iran](https://github.com/arrantmarrow/wp-kyc-iran) (نسخه‌ی وردپرس) برای Laravel.

کاربر در چند **سطح** احراز می‌شود:

| گام | چه چیزی گرفته می‌شود |
|---|---|
| `mobile_national` | موبایل (با کد پیامکی OTP) و کد ملی |
| `profile` | نام پدر و تاریخ تولد شمسی |
| `card` | شماره کارت بانکی |
| `id_card_photo` | عکس کارت ملی |
| `selfie_photo` | عکس سلفی همراه کارت ملی |
| `selfie_video` | ویدیوی سلفی |

سطح‌ها، ترتیب گام‌ها و محتوای هر سطح در `config/kyc.php` تعریف می‌شود (مثلاً سطح ۱ = موبایل و کد ملی، سطح ۲ = + پروفایل و کارت، سطح ۳ = + مدارک و ویدیو).

> **وضعیت: نسخه‌ی اولیه.** ۱۸ تست خودکار (۸۵ بررسی) روی Laravel 12 با SQLite پاس است. با MySQL و Laravel 11 امتحان نشده. سرویس‌دهنده‌ی استعلام واقعی (شاهکار، جیبیت، …) و پنل گرافیکی ادمین ندارد؛ API آماده است و پنل را خودتان روی آن می‌سازید.

## نصب

در `composer.json` پروژه:

```json
{ "repositories": [{ "type": "vcs", "url": "https://github.com/arrantmarrow/laravel-kyc-iran" }] }
```

```bash
composer require arrantmarrow/laravel-kyc-iran:dev-main
php artisan vendor:publish --tag=kyc-config
php artisan migrate
```

۱. تریت را به مدل کاربر اضافه کنید:

```php
use KycIran\Traits\HasKyc;
class User extends Authenticatable { use HasKyc; }

$user->kycLevel();    // 0..N
$user->kycStatus();   // وضعیت همه‌ی گام‌ها برای نمایش در صفحه
```

۲. دسترسی ادمین را با یک Gate تعریف کنید (بدون آن هیچ‌کس به مسیرهای ادمین دسترسی ندارد):

```php
Gate::define('manage-kyc', fn ($user) => $user->is_admin);
```

۳. درگاه پیامک را وصل کنید: یک کلاس با رابط `KycIran\Contracts\SmsSender` بنویسید و در `config/kyc.php` در کلید `sms` بگذارید. پیش‌فرض فقط در لاگ می‌نویسد. نمونه با بسته‌ی [iran-pay](https://github.com/arrantmarrow/iran-pay):

```php
class KavenegarSms implements \KycIran\Contracts\SmsSender {
    public function send(string $mobile, string $message): void {
        (new \IranPay\Sms\KavenegarProvider(config('services.kavenegar.key'), new \IranPay\Http\CurlClient()))->send($mobile, $message);
    }
}
```

۴. پاک‌سازی خودکار مدارک (در `routes/console.php`):

```php
Schedule::command('kyc:purge')->daily();
```

## API آماده

همه زیر `api/kyc` (قابل تغییر) و با ورود کاربر:

| مسیر | کار |
|---|---|
| `GET status` | سطح فعلی، وضعیت هر گام، قفل بودن، دلیل رد. شماره کارت ماسک می‌شود |
| `POST otp` `{mobile}` | ارسال کد پیامکی |
| `POST steps/{step}` | ثبت یک گام. فرم: فیلدها؛ مدرک: فایل در فیلد `file` |

مسیرهای ادمین (زیر `admin/`، با Gate بالا):

| مسیر | کار |
|---|---|
| `GET requests?status=&step=&user_id=` | فهرست درخواست‌ها (پیش‌فرض: در انتظار بررسی) |
| `GET users/{id}` | همه‌ی اطلاعات یک کاربر (ثبت در گزارش دسترسی) |
| `GET files/{id}` | باز کردن مدرک (رمزگشایی و ثبت در گزارش دسترسی) |
| `POST steps/{id}/approve` | تأیید |
| `POST steps/{id}/reject` `{reason}` | رد با دلیل (اجباری) |
| `DELETE users/{id}` | حذف همه‌ی اطلاعات کاربر |
| `GET audit` | گزارش دسترسی |

برای محدود کردن مسیرهای سایت: `Route::middleware('kyc.level:2')`.

## سرویس‌دهنده‌ی تأیید

هر گام پس از ثبت به `Provider` داده می‌شود: تأیید، رد یا «نیازمند بررسی ادمین».

- `ManualProvider` (پیش‌فرض): همه چیز به ادمین می‌رود.
- `MockProvider`: گام‌های فرم را خودکار تأیید می‌کند (برای آزمایش).
- برای استعلام واقعی (مثلاً تطابق موبایل و کد ملی) رابط `KycIran\Contracts\Provider` را پیاده کنید و در `config('kyc.provider')` بگذارید.

## رویدادها

`StepSubmitted`، `StepApproved`، `StepRejected`، `LevelChanged` (با `from` و `to`) را در برنامه‌ی خود گوش کنید، مثلاً برای باز کردن سقف برداشت پس از رسیدن به سطح ۲.

## پیامک‌ها

کد OTP، اعلان ارتقای سطح و رد شدن گام برای کاربر، و اعلان «درخواست منتظر بررسی» برای ادمین‌ها (حداکثر یکی در ۱۰ دقیقه برای هر کاربر). متن‌ها در `kyc.notify.messages` قابل ویرایش‌اند و متن خالی یعنی ارسال نشود.

## امنیت و حریم خصوصی

- اطلاعات فرم (کد ملی، کارت، …) در پایگاه داده با `APP_KEY` رمزنگاری می‌شود. **کلید برنامه را گم یا عوض نکنید**؛ بدون آن اطلاعات قابل خواندن نیست.
- مدارک رمزنگاری‌شده روی دیسک **خصوصی** با نام تصادفی ذخیره می‌شوند. نوع فایل از محتوا تشخیص داده می‌شود (jpg/png و mp4/webm)، نه از پسوند.
- شماره کارت فقط به‌صورت ۶ رقم اول و ۴ رقم آخر نشان داده می‌شود.
- یک کد ملی نمی‌تواند برای دو حساب فعال باشد.
- کد OTP فقط به‌صورت هش ذخیره می‌شود، یک‌بار مصرف است، ۵ دقیقه اعتبار دارد و بعد از ۵ بار اشتباه باطل می‌شود.
- محدودیت تعداد ثبت و تعداد پیامک OTP در ساعت برای هر کاربر (تا از سرویس برای ارسال پیامک به شماره‌ی دیگران سوءاستفاده نشود).
- هر بار ادمین اطلاعات یا مدرکی را باز کند، ثبت می‌شود.
- مدارک پس از `retention_days` (پیش‌فرض ۹۰ روز بعد از تأیید) حذف می‌شوند؛ حذف کامل اطلاعات یک کاربر هم با یک فراخوانی ممکن است.
- مدارک هنگام رمزنگاری به‌طور کامل در حافظه می‌آیند. با سقف پیش‌فرض (۸ مگابایت عکس و ۲۵ مگابایت ویدیو) مشکلی نیست؛ سقف را بالاتر نبرید مگر `memory_limit` را هم بالا ببرید.

## تست

```bash
composer install
vendor/bin/phpunit
```

## مجوز

MIT
