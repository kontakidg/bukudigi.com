<?php

namespace App\Services\Carousel;

use App\Models\Carousel;
use App\Services\AnthropicService;
use RuntimeException;

/** Saran topik carousel: daftar bawaan dari riset (tanpa API) atau saran baru dari Claude. */
class TopicIdeas
{
    /** pilar => topik. Dipakai sebagai saran awal di admin. */
    public const BUILT_IN = [
        'baca' => [
            '7 cara membangun kebiasaan membaca 15 menit sehari',
            'Cara mengingat isi buku setelah selesai dibaca',
            '5 kesalahan saat belajar mandiri yang bikin cepat lupa',
            'Checklist memilih ebook yang benar-benar kamu butuhkan',
        ],
        'tulis' => [
            '7 langkah menulis ebook pertama sampai selesai',
            'Cara menyusun daftar isi sebelum mulai menulis',
            '5 kesalahan penulis pemula saat menerbitkan sendiri',
            'Checklist naskah sebelum dijadikan ebook',
        ],
        'prompt' => [
            '5 prompt AI untuk mencari ide buku',
            '5 prompt AI untuk menyusun kerangka bab',
            '5 prompt AI untuk merangkum catatan bacaan',
            '5 prompt AI untuk menyunting tulisan tanpa kehilangan gaya sendiri',
        ],
    ];

    public function __construct(private AnthropicService $claude) {}

    /** @return array<string, list<string>> */
    public function suggest(): array
    {
        $done = Carousel::latest('id')->limit(60)->pluck('topic')->filter()->map(fn ($t) => "- $t")->implode("\n");

        $content = $this->claude->run([
            'max_tokens' => 4000,
            'system' => CarouselWriter::AUDIENCE,
            'tools' => [[
                'name' => 'simpan_saran',
                'description' => 'Simpan saran topik carousel.',
                'input_schema' => [
                    'type' => 'object', 'additionalProperties' => false, 'required' => ['saran'],
                    'properties' => ['saran' => ['type' => 'array', 'items' => [
                        'type' => 'object', 'additionalProperties' => false, 'required' => ['pilar', 'topik'],
                        'properties' => ['pilar' => ['type' => 'string', 'enum' => array_keys(Carousel::PILLARS)], 'topik' => ['type' => 'string']],
                    ]]],
                ],
            ]],
            'messages' => [['role' => 'user', 'content' => 'Hari ini '.now()->translatedFormat('d F Y').'. Panggil simpan_saran dengan 12 topik carousel baru '
                .'(4 per pilar) yang paling mungkin disimpan dan dikirim ke teman. Perhatikan musim dan hari besar terdekat. '
                ."Jangan mengulang topik ini:\n".($done ?: '- belum ada')]],
        ]);

        $call = collect($content)->first(fn ($b) => ($b['type'] ?? '') === 'tool_use' && $b['name'] === 'simpan_saran')
            ?? throw new RuntimeException('Claude tidak mengembalikan saran.');

        return collect($call['input']['saran'] ?? [])->filter(fn ($s) => isset(Carousel::PILLARS[$s['pilar'] ?? '']) && trim($s['topik'] ?? '') !== '')
            ->groupBy('pilar')->map(fn ($g) => $g->pluck('topik')->values()->all())->all()
            ?: throw new RuntimeException('Saran kosong, coba lagi.');
    }
}
