<?php

namespace App\Support;

use Illuminate\Support\Facades\Mail;

/**
 * Applies admin (or env) mail settings to Laravel's runtime config so Mail:: works everywhere.
 */
class ConfigureMail
{
    public static function apply(): void
    {
        try {
            $c = MailSettings::resolved();
        } catch (\Throwable) {
            // Settings table may be missing during early install / migrate.
            return;
        }

        config([
            'mail.default' => $c['mailer'],
            'mail.mailers.smtp.transport' => 'smtp',
            'mail.mailers.smtp.host' => $c['host'],
            'mail.mailers.smtp.port' => $c['port'],
            'mail.mailers.smtp.username' => $c['username'],
            'mail.mailers.smtp.password' => $c['password'],
            'mail.mailers.smtp.scheme' => $c['scheme'],
            'mail.from.address' => $c['fromAddress'],
            'mail.from.name' => $c['fromName'],
        ]);

        // Drop cached mailers so the next send uses the new host/password.
        try {
            Mail::purge('smtp');
            Mail::purge('log');
        } catch (\Throwable) {
            //
        }
    }
}
