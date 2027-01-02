<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** Satu carousel terjadwal untuk Instagram (dan album foto Facebook). */
class Carousel extends Model
{
    public const PILLARS = [
        'baca' => 'Tips membaca & belajar',
        'tulis' => 'Menulis & menerbitkan buku',
        'prompt' => 'Prompt AI',
    ];

    public const PLATFORMS = ['instagram' => 'Instagram', 'facebook' => 'Facebook', 'threads' => 'Threads'];

    public const STATUSES = [
        'waiting' => 'Menunggu dibuat',
        'writing' => 'Sedang dibuat',
        'draft' => 'Perlu disetujui',
        'scheduled' => 'Terjadwal',
        'posting' => 'Sedang dikirim',
        'posted' => 'Terkirim',
        'failed' => 'Gagal',
    ];

    protected $guarded = ['id'];

    protected $casts = [
        'slides' => 'array', 'images' => 'array', 'platforms' => 'array', 'results' => 'array',
        'review' => 'boolean', 'scheduled_at' => 'datetime', 'posted_at' => 'datetime',
        'slide_count' => 'integer', 'seed' => 'integer', 'attempts' => 'integer',
    ];

    protected static function booted(): void
    {
        static::deleted(fn (Carousel $c) => Storage::disk('public')->deleteDirectory($c->directory()));
    }

    public function directory(): string
    {
        return "social/carousel/$this->id";
    }
}
