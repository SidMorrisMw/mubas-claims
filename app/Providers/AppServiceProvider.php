<?php

namespace App\Providers;

use App\Services\NonTeachingPeriods;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Loaded once per request, so many session lookups cost one query.
        $this->app->scoped(NonTeachingPeriods::class);
    }

    public function boot(): void
    {
        ResetPassword::toMailUsing(function (object $notifiable, string $token) {
            $resetUrl = url(route('password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ], false));

            return (new MailMessage)
                ->subject('Reset your MUBAS Claims password')
                ->view(
                    ['html' => 'emails.password-reset', 'text' => 'emails.password-reset-text'],
                    [
                        'name' => $notifiable->name,
                        'resetUrl' => $resetUrl,
                        'expireMinutes' => config('auth.passwords.'.config('auth.defaults.passwords').'.expire'),
                    ],
                );
        });
    }
}
