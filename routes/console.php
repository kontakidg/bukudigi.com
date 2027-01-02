<?php

use App\Services\AffiliateService;
use App\Services\ArticleService;
use App\Services\AuthorService;
use App\Services\Carousel\CarouselGenerator;
use App\Services\Carousel\CarouselPublisher;
use App\Services\ThreadsService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Services\BookGeneratorService;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Pindahkan affiliate earnings pending → available kalau cooling 7 hari sudah lewat.
Artisan::command('affiliate:mature-earnings', function (AffiliateService $svc) {
    $n = $svc->maturePendingEarnings();
    $this->info("Matured {$n} earnings.");
})->purpose('Move affiliate earnings from pending to available after cooling period');

Schedule::command('affiliate:mature-earnings')->dailyAt('02:30');

// Pindahkan author earnings pending → available kalau cooling 7 hari sudah lewat.
Artisan::command('author:mature-earnings', function (AuthorService $svc) {
    $n = $svc->maturePendingEarnings();
    $this->info("Matured {$n} author earnings.");
})->purpose('Move author earnings from pending to available after cooling period');

Schedule::command('author:mature-earnings')->dailyAt('02:35');

// Publish artikel blog terjadwal yang published_at-nya sudah lewat + auto-post FB.
Artisan::command('articles:publish-scheduled', function (ArticleService $svc) {
    $n = $svc->publishDue();
    $this->info("Published {$n} scheduled articles.");
})->purpose('Publish scheduled blog articles whose time has arrived');

Schedule::command('articles:publish-scheduled')->everyFiveMinutes();

// Buku draft berjadwal (Book Generator atau form Buku).
Artisan::command('books:publish-scheduled', function (BookGeneratorService $svc) {
    $n = $svc->publishDue();
    $this->info("Published {$n} scheduled books.");
})->purpose('Publish draft books whose scheduled time has arrived');

Schedule::command('books:publish-scheduled')->everyFiveMinutes();

// Karusel: tulis & gambar satu yang antre, lalu kirim satu yang jatuh tempo.
Artisan::command('carousel:generate', function (CarouselGenerator $generator) {
    set_time_limit(0);
    $this->info($generator->step() ?? 'Tidak ada antrean.');
})->purpose('Write and draw queued carousels');

Artisan::command('carousel:publish', function (CarouselPublisher $publisher) {
    set_time_limit(0);
    $this->info($publisher->publishDue().' carousel terkirim.');
})->purpose('Publish due carousels to Instagram and Facebook');

Schedule::command('carousel:generate')->everyMinute()->withoutOverlapping(20)->runInBackground();
Schedule::command('carousel:publish')->everyFiveMinutes()->withoutOverlapping(30)->runInBackground();

// Token Threads berumur 60 hari: perpanjang tiap minggu.
Artisan::command('threads:refresh-token', function (ThreadsService $threads) {
    $this->info($threads->refreshToken() ? 'Token Threads aman.' : 'Perpanjang token Threads gagal, cek log.');
})->purpose('Extend the Threads access token');

Schedule::command('threads:refresh-token')->weeklyOn(1, '03:00');
