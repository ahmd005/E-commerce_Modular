<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Artisan;

class SetupProject extends Command
{
    protected $signature = 'app:setup 
                            {--fresh : إعادة بناء قاعدة البيانات من الصفر}
                            {--skip-npm : تخطي خطوات npm}';

    protected $description = 'إعداد المشروع بالكامل بعد استنساخه من Git';

    public function handle(): int
    {
        $this->info('🚀 بدء إعداد المشروع...');
        $this->newLine();

        // 1. التحقق من ملف .env
        if (!File::exists(base_path('.env'))) {
            $this->warn('⚠️  ملف .env غير موجود، سيتم نسخه من .env.example');
            File::copy(base_path('.env.example'), base_path('.env'));
        }

        // 2. توليد مفتاح التطبيق إذا لم يكن موجودًا
        if (empty(config('app.key'))) {
            $this->call('key:generate');
        }

        // 3. مسح جميع الكاشات
        $this->call('optimize:clear');

        // 4. إنشاء رابط التخزين
        if (!File::exists(public_path('storage'))) {
            $this->call('storage:link');
        }

        
        

        // 7. إنشاء مجلد التخزين إن لم يكن موجودًا
        foreach (['app', 'framework/cache', 'framework/sessions', 'framework/views', 'logs'] as $dir) {
            File::ensureDirectoryExists(storage_path($dir));
        }

        $this->newLine();
        $this->info('✅ تم إعداد المشروع بنجاح!');
        $this->info('▶️  شغّل الخادم بـ: php artisan serve');
        $this->info('▶️  شغّل الطابور بـ: php artisan queue:work');

        return Command::SUCCESS;
    }
}