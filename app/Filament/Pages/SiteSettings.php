<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use App\Support\BookCatalog;
use App\Services\BookCuration;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;

class SiteSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-cog-6-tooth';
    protected static ?string $navigationGroup = 'Sistem';
    protected static ?string $navigationLabel = 'Site Settings';
    protected static ?string $title = 'Pengaturan Site';
    protected static ?int $navigationSort = 99;

    protected static string $view = 'filament.pages.site-settings';

    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill([
            'book_ai_model' => Setting::get('book_ai_model', array_key_first(BookCatalog::MODELS)),
            'book_write_model' => Setting::get('book_write_model', array_key_first(BookCatalog::WRITE_MODELS)),
            'book_image_model' => Setting::get('book_image_model', array_key_first(BookCatalog::IMAGE_MODELS)),
            'hero_tagline_1' => Setting::get('hero_tagline_1'),
            'hero_tagline_2' => Setting::get('hero_tagline_2'),
            'hero_subtagline' => Setting::get('hero_subtagline'),
            'site_tagline_meta' => Setting::get('site_tagline_meta'),
            'marketplace_enabled' => (bool) Setting::get('marketplace_enabled'),
            'resend_enabled' => (bool) Setting::get('resend_enabled'),
            'instagram_autopost_enabled' => (bool) Setting::get('instagram_autopost_enabled'),
            'threads_autopost_enabled' => (bool) Setting::get('threads_autopost_enabled'),
            'mail_from_address' => Setting::get('mail_from_address') ?: 'noreply@bukudigi.com',
            'author_verification_level' => Setting::get('author_verification_level', '1'),
            'curation_min_score' => BookCuration::minScore(),
            'maintenance_enabled' => (bool) Setting::get('maintenance_enabled'),
            'maintenance_title' => Setting::get('maintenance_title', 'Lagi rapi-rapi rak buku 📚'),
            'maintenance_message' => Setting::get('maintenance_message', 'Halo! bukudigi.com sedang upgrade biar makin nyaman dibaca. Tenang, semua buku kamu di Perpustakaan aman tersimpan. Sebentar ya, kami segera kembali!'),
            'maintenance_estimated_end' => Setting::get('maintenance_estimated_end'),
            'maintenance_show_contact' => (bool) Setting::get('maintenance_show_contact', true),
        ]);
    }

    public function form(Form $form): Form
    {
        return $form->statePath('data')->schema([
            Forms\Components\Section::make('Hero Homepage')
                ->description('Teks yang tampil di banner hero bagian atas bukudigi.com.')
                ->schema([
                    Forms\Components\TextInput::make('hero_tagline_1')
                        ->label('Tagline baris 1')
                        ->maxLength(255)
                        ->placeholder('Ebook PDF dari Penulis Indonesia'),
                    Forms\Components\TextInput::make('hero_tagline_2')
                        ->label('Tagline baris 2 (highlight)')
                        ->maxLength(255)
                        ->placeholder('Bayar QRIS, Baca Sekarang'),
                    Forms\Components\Textarea::make('hero_subtagline')
                        ->label('Sub-tagline (paragraf di bawah)')
                        ->rows(3)
                        ->maxLength(500),
                ]),

            Forms\Components\Section::make('SEO')
                ->description('Deskripsi yang muncul di hasil pencarian Google + preview share social media.')
                ->schema([
                    Forms\Components\Textarea::make('site_tagline_meta')
                        ->label('Meta description default')
                        ->rows(2)
                        ->maxLength(160)
                        ->helperText('Max 160 karakter (rekomendasi Google).'),
                ]),

            Forms\Components\Section::make('API Key AI (Artikel & Book Generator)')
                ->description('Disimpan terenkripsi di database dan menggantikan nilai di .env. Kosongkan field kalau tidak ingin mengubah key yang sekarang.')
                ->schema([
                    $this->secretInput('anthropic_api_key', 'Anthropic API key', 'services.anthropic.api_key'),
                    $this->secretInput('kie_api_key', 'KIE API key', 'services.kie.api_key'),
                    Forms\Components\Select::make('book_ai_model')
                        ->label('Model perencana & pemeriksa buku')
                        ->options(BookCatalog::MODELS)->required()->selectablePlaceholder(false),
                    Forms\Components\Select::make('book_write_model')
                        ->label('Model penulis bab')
                        ->options(BookCatalog::WRITE_MODELS)->required()->selectablePlaceholder(false),
                    Forms\Components\Select::make('book_image_model')
                        ->label('Model gambar buku')
                        ->options(BookCatalog::IMAGE_MODELS)->required()->selectablePlaceholder(false),
                ]),

            Forms\Components\Section::make('Auto-post Facebook')
                ->description('Page Access Token untuk posting artikel & buku ke Facebook Page. Disimpan terenkripsi dan menggantikan nilai di .env. Ganti kalau token kedaluwarsa atau password Facebook berubah.')
                ->schema([
                    $this->secretInput('facebook_page_access_token', 'Facebook Page Access Token', 'services.facebook.page_access_token'),
                    $this->secretInput('instagram_access_token', 'Instagram Access Token', 'services.instagram.access_token'),
                    Forms\Components\Toggle::make('instagram_autopost_enabled')
                        ->label('Posting juga ke Instagram')
                        ->helperText('Nyalakan setelah token Instagram diisi. Berlaku untuk buku & artikel yang terbit sesudahnya.'),
                    $this->secretInput('threads_access_token', 'Threads Access Token', 'services.threads.access_token'),
                    Forms\Components\Toggle::make('threads_autopost_enabled')
                        ->label('Posting juga ke Threads')
                        ->helperText('Nyalakan setelah token Threads diisi. Token diperpanjang otomatis tiap minggu.'),
                ]),

            Forms\Components\Section::make('Email (Resend)')
                ->description('Nyalakan setelah domain pengirim berstatus Verified di resend.com. Kalau OFF, email dikirim lewat pengaturan lama (.env).')
                ->schema([
                    $this->secretInput('resend_api_key', 'Resend API key', 'services.resend.key'),
                    Forms\Components\TextInput::make('mail_from_address')
                        ->label('Alamat pengirim')
                        ->email()
                        ->maxLength(255)
                        ->helperText('Harus di domain yang sudah diverifikasi di Resend.'),
                    Forms\Components\Toggle::make('resend_enabled')
                        ->label('Kirim email lewat Resend')
                        ->helperText('Simpan dulu, lalu klik "Kirim email tes" di kanan atas.'),
                ]),

            Forms\Components\Section::make('Mode Marketplace (Penulis & Affiliate)')
                ->description('OFF = bukudigi.com tampil sebagai toko buku perorangan. Menu, CTA, halaman /jual, /affiliate, info komisi & pendaftaran penulis/affiliate baru disembunyikan.')
                ->schema([
                    Forms\Components\Toggle::make('marketplace_enabled')
                        ->label('Aktifkan mode marketplace')
                        ->helperText('Penulis & affiliate yang sudah terdaftar tetap bisa akses dashboard mereka walau mode ini OFF.'),
                ]),

            Forms\Components\Section::make('Verifikasi Penulis')
                ->description('Berapa ketat data wajib saat penulis baru daftar di /jual / /author/register.')
                ->schema([
                    Forms\Components\Select::make('author_verification_level')
                        ->label('Level verifikasi pendaftaran penulis')
                        ->required()
                        ->options([
                            '1' => 'Level 1 — Nama saja (paling longgar)',
                            '2' => 'Level 2 — Nama + No. WhatsApp wajib',
                            '3' => 'Level 3 — Lengkap: NIK + KTP + Selfie wajib',
                        ])
                        ->default('1')
                        ->helperText('Level lebih tinggi = lebih aman tapi friction onboarding lebih besar. Bisa diubah kapan saja; hanya berlaku untuk pendaftaran baru.'),
                ]),

            Forms\Components\Section::make('Kurasi Buku')
                ->description('Skor otomatis 0–100 di daftar Buku dan dialog Approve. Hanya panduan: buku di bawah batas tetap bisa di-approve.')
                ->schema([
                    Forms\Components\TextInput::make('curation_min_score')
                        ->label('Skor minimal layak')
                        ->numeric()->integer()->required()
                        ->minValue(1)->maxValue(100)
                        ->helperText('Saran: 70. Makin kecil makin longgar.'),
                ]),

            Forms\Components\Section::make('🚧 Maintenance Mode')
                ->description('Aktifkan untuk menutup site dari publik (admin tetap bisa akses /admin). Cocok untuk deployment, update DB, atau tweak besar.')
                ->schema([
                    Forms\Components\Toggle::make('maintenance_enabled')
                        ->label('Aktifkan Maintenance Mode')
                        ->helperText('Saat ON, semua user non-admin akan lihat halaman maintenance dengan response 503. Admin yang sudah login + path /admin tetap bisa diakses.')
                        ->live()
                        ->columnSpanFull(),

                    Forms\Components\TextInput::make('maintenance_title')
                        ->label('Judul halaman maintenance')
                        ->maxLength(120)
                        ->placeholder('Lagi rapi-rapi rak buku 📚')
                        ->helperText('Boleh pakai emoji. Tampil sebagai heading utama.')
                        ->columnSpanFull(),

                    Forms\Components\Textarea::make('maintenance_message')
                        ->label('Pesan ke user')
                        ->rows(4)
                        ->maxLength(500)
                        ->placeholder('Halo! bukudigi.com sedang upgrade biar makin nyaman dibaca...')
                        ->helperText('Tone friendly. Jelasin singkat kenapa down + janji kapan balik.')
                        ->columnSpanFull(),

                    Forms\Components\DateTimePicker::make('maintenance_estimated_end')
                        ->label('Perkiraan selesai (opsional)')
                        ->helperText('Kalau diisi, akan tampil countdown ke waktu ini di halaman maintenance.')
                        ->seconds(false),

                    Forms\Components\Toggle::make('maintenance_show_contact')
                        ->label('Tampilkan tombol "Hubungi Support"')
                        ->helperText('Default ON. Link ke mailto:support@bukudigi.com.')
                        ->default(true),
                ])->columns(2)
                ->collapsed(fn (callable $get) => ! $get('maintenance_enabled')),
        ]);
    }

    /** Field write-only: key tersimpan tidak pernah dikirim balik ke browser. */
    private function secretInput(string $key, string $label, string $envConfig): Forms\Components\TextInput
    {
        return Forms\Components\TextInput::make($key)
            ->label($label)
            ->password()
            ->revealable()
            ->autocomplete('new-password')
            ->maxLength(500)
            ->placeholder('Isi untuk mengganti key')
            ->helperText(function () use ($key, $envConfig): string {
                if ($saved = Setting::getSecret($key)) {
                    return 'Aktif: key dari Site Settings, berakhiran ' . substr($saved, -4);
                }

                if ($env = config($envConfig)) {
                    return 'Aktif: key dari .env, berakhiran ' . substr($env, -4);
                }

                return 'Belum ada key.';
            })
            ->hintAction(
                Forms\Components\Actions\Action::make("clear_{$key}")
                    ->label('Hapus key tersimpan')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (): bool => Setting::getSecret($key) !== null)
                    ->action(function () use ($key): void {
                        Setting::setSecret($key, null);
                        Notification::make()->title('Key dihapus, kembali ke .env')->success()->send();
                    })
            );
    }

    public function save(): void
    {
        $data = $this->form->getState();

        $groupMap = [
            'book_ai_model' => 'ai',
            'book_write_model' => 'ai',
            'book_image_model' => 'ai',
            'hero_tagline_1' => 'homepage',
            'hero_tagline_2' => 'homepage',
            'hero_subtagline' => 'homepage',
            'site_tagline_meta' => 'seo',
            'marketplace_enabled' => 'marketplace',
            'resend_enabled' => 'mail',
            'instagram_autopost_enabled' => 'social',
            'threads_autopost_enabled' => 'social',
            'mail_from_address' => 'mail',
            'author_verification_level' => 'author',
            'curation_min_score' => 'curation',
            'maintenance_enabled' => 'maintenance',
            'maintenance_title' => 'maintenance',
            'maintenance_message' => 'maintenance',
            'maintenance_estimated_end' => 'maintenance',
            'maintenance_show_contact' => 'maintenance',
        ];

        foreach (['anthropic_api_key', 'kie_api_key', 'facebook_page_access_token', 'instagram_access_token', 'threads_access_token', 'resend_api_key'] as $key) {
            if (filled($secret = trim((string) ($data[$key] ?? '')))) {
                Setting::setSecret($key, $secret);
            }
            unset($data[$key]);
            $this->data[$key] = null;
        }

        foreach ($data as $key => $value) {
            Setting::set($key, $value, $groupMap[$key] ?? 'general');
        }

        // Worker antrean memuat ulang pengaturan email
        Artisan::call('queue:restart');

        Notification::make()->title('Settings tersimpan')->success()->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            \Filament\Actions\Action::make('test_mail')
                ->label('Kirim email tes')
                ->icon('heroicon-o-envelope')
                ->color('gray')
                ->action(function (): void {
                    $to = auth()->user()->email;
                    try {
                        Mail::raw('Ini email tes dari bukudigi.com.', fn ($m) => $m->to($to)->subject('Tes email bukudigi.com'));
                    } catch (\Throwable $e) {
                        Notification::make()->title('Email gagal terkirim')->body($e->getMessage())->danger()->persistent()->send();
                        return;
                    }
                    Notification::make()->title("Email tes dikirim ke {$to}")
                        ->body('Lewat: '.(config('mail.default') === 'resend_smtp' ? 'Resend' : 'pengaturan .env'))
                        ->success()->send();
                }),
        ];
    }

    protected function getFormActions(): array
    {
        return [
            \Filament\Actions\Action::make('save')
                ->label('Simpan')
                ->action('save'),
        ];
    }
}
