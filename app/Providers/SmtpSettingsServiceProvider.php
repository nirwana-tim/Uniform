<?php

namespace App\Providers;

use App\Models\SmtpSetting;
use App\Services\MailSettingsService;
use Illuminate\Support\ServiceProvider;
use Throwable;

class SmtpSettingsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        try {
            $config = SmtpSetting::getActiveConfigArray();

            if (! $config) {
                return;
            }

            MailSettingsService::apply($config);
        } catch (Throwable) {
            // Silently fallback to .env config — never crash
        }
    }
}
