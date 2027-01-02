<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Bukti persetujuan Syarat Penulis: siapa, kapan, dari mana, dan teks persis yang disetujui. */
class AuthorAgreement extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['signed_at' => 'datetime'];
    }
}
