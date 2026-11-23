<?php

namespace App\Console\Commands;

use App\Google\GoogleCalendar;
use App\Google\GoogleError;
use App\Models\GoogleConnection;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/** First run against real Google (GOOGLE_DRIVER=google): reads one connection's busy times and lists what to check by hand. */
class GoogleSmoke extends Command
{
    protected $signature = 'bukla:google-smoke {tenant : slug of a tenant with a connected Google calendar}';

    protected $description = 'Google Takvim bağlantısını gerçek API ile dener';

    public function handle(GoogleCalendar $calendar, CurrentTenant $current): int
    {
        $tenant = Tenant::query()->where('slug', $this->argument('tenant'))->firstOrFail();
        $connection = $current->run($tenant, fn () => GoogleConnection::query()->where('status', 'connected')->first());
        if ($connection === null) {
            $this->error('Bu işletmede bağlı Google takvimi yok.');

            return self::FAILURE;
        }

        try {
            $busy = $calendar->busy($connection->refresh_token, CarbonImmutable::now(), CarbonImmutable::now()->addDays(7));
            $this->info('Önümüzdeki 7 günde dolu aralık: '.count($busy));
        } catch (GoogleError $e) {
            $this->error('Google hata verdi: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->line('Elle doğrula: id_token içinde e-posta geliyor mu; online randevuda Meet linki (hangoutLink) dönüyor mu;');
        $this->line('erişim geri alınınca token ucu "invalid_grant" mı dönüyor; etkinlik silinince 404/410 mu geliyor.');

        return self::SUCCESS;
    }
}
