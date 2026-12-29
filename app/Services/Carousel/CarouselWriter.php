<?php

namespace App\Services\Carousel;

use App\Models\Carousel;
use App\Services\AnthropicService;
use RuntimeException;

/** Claude menulis isi slide dan caption untuk satu carousel. */
class CarouselWriter
{
    public const AUDIENCE = 'Kamu perencana konten Instagram @bukudigi, toko ebook (PDF & EPUB) Indonesia di bukudigi.com. '
        .'Audiensnya pembaca yang ingin belajar mandiri, pelajar dan pekerja, serta orang yang ingin menulis dan menerbitkan buku sendiri. '
        .'Tujuannya follower bertambah lewat konten yang benar-benar berguna, sehingga disimpan dan dikirim ke teman. '
        .'Bukan iklan produk dan bukan sekadar kata motivasi.';

    public function __construct(private AnthropicService $claude) {}

    /** @return array{topic: string, slides: list<array>, caption: string} */
    public function write(Carousel $carousel): array
    {
        $done = Carousel::whereKeyNot($carousel->id)->whereNotNull('topic')->latest('id')->limit(60)->pluck('topic')
            ->map(fn ($t) => "- $t")->implode("\n");
        $inner = max(1, $carousel->slide_count - 2);
        $pillar = Carousel::PILLARS[$carousel->pillar] ?? Carousel::PILLARS['baca'];
        $topic = trim((string) $carousel->topic);

        $task = ($topic !== '' ? "Topik: $topic" : "Pilih sendiri satu topik untuk pilar \"$pillar\" yang belum pernah dibahas.\nSudah pernah:\n".($done ?: '- belum ada'))
            ."\nPilar: $pillar. Tanggal tayang: ".($carousel->scheduled_at ?? now())->translatedFormat('d F Y').'.';

        $rules = "Tulis carousel dengan TEPAT $inner slide isi (di luar cover dan penutup), lalu panggil simpan_carousel satu kali.\n"
            ."- judul_cover: hook maksimal 60 huruf. Angka di judul harus sama dengan jumlah butir yang dibahas. subjudul: maksimal 80 huruf.\n"
            ."- Tiap slide isi: judul maksimal 45 huruf, isi maksimal 220 huruf, konkret dan bisa langsung dipraktikkan.\n"
            .($carousel->pillar === 'prompt'
                ? "- Tiap slide isi WAJIB punya prompt siap salin (kolom prompt, 120-350 huruf, pakai [kurung siku] untuk bagian yang diganti), dan isi maksimal 100 huruf.\n"
                : "- Kolom prompt dikosongkan.\n")
            ."- penutup_judul maksimal 45 huruf, penutup_isi maksimal 100 huruf. Ajakan simpan/kirim/follow sudah dipasang sistem, jangan diulang.\n"
            ."- caption: 2-4 kalimat, baris pertama memancing, diakhiri satu pertanyaan supaya orang berkomentar. Tanpa tagar.\n"
            ."- tagar: 3-4 tagar tanpa tanda #.\n"
            .'- Bahasa Indonesia santai dan rapi. Tanpa emoji di dalam slide. Jangan mengarang angka statistik, jangan memberi klaim kesehatan, '
            .'jangan janji penghasilan, jangan mengutip ayat atau hadis, dan jangan mengutip kalimat dari buku orang lain.';

        $text = ['type' => 'string'];
        $content = $this->claude->run([
            'max_tokens' => 8000,
            'system' => self::AUDIENCE,
            'tools' => [[
                'name' => 'simpan_carousel',
                'description' => 'Simpan isi carousel.',
                'input_schema' => [
                    'type' => 'object', 'additionalProperties' => false,
                    'required' => ['topik', 'judul_cover', 'subjudul', 'slide', 'penutup_judul', 'penutup_isi', 'caption', 'tagar'],
                    'properties' => [
                        'topik' => $text, 'judul_cover' => $text, 'subjudul' => $text,
                        'slide' => ['type' => 'array', 'items' => [
                            'type' => 'object', 'additionalProperties' => false, 'required' => ['judul', 'isi', 'prompt'],
                            'properties' => ['judul' => $text, 'isi' => $text, 'prompt' => $text],
                        ]],
                        'penutup_judul' => $text, 'penutup_isi' => $text, 'caption' => $text,
                        'tagar' => ['type' => 'array', 'items' => $text],
                    ],
                ],
            ]],
            'messages' => [['role' => 'user', 'content' => "$task\n\n$rules"]],
        ]);

        $call = collect($content)->first(fn ($b) => ($b['type'] ?? '') === 'tool_use' && $b['name'] === 'simpan_carousel')
            ?? throw new RuntimeException('Claude tidak mengembalikan isi carousel.');
        $data = $call['input'];

        // Instagram membatasi 10 gambar: paling banyak 8 isi + cover + penutup.
        $inside = collect($data['slide'] ?? [])->take($inner)->map(fn ($s) => [
            'type' => 'content', 'title' => trim($s['judul'] ?? ''), 'body' => trim($s['isi'] ?? ''), 'prompt' => trim($s['prompt'] ?? ''),
        ])->values()->all();
        if (! $inside || trim($data['judul_cover'] ?? '') === '') {
            throw new RuntimeException('Isi carousel tidak lengkap.');
        }

        $tags = collect(['bukudigi', ...($data['tagar'] ?? [])])
            ->map(fn ($t) => mb_strtolower(preg_replace('/[^\pL\pN]+/u', '', (string) $t)))->filter()->unique()->take(5)
            ->map(fn ($t) => "#$t")->implode(' ');

        return [
            'topic' => mb_substr($topic !== '' ? $topic : trim($data['topik'] ?? $data['judul_cover']), 0, 200),
            'slides' => [
                ['type' => 'cover', 'title' => trim($data['judul_cover']), 'body' => trim($data['subjudul'] ?? '')],
                ...$inside,
                ['type' => 'closing', 'title' => trim($data['penutup_judul'] ?? ''), 'body' => trim($data['penutup_isi'] ?? '')],
            ],
            'caption' => mb_substr(trim($data['caption'] ?? '')."\n\nSimpan & follow @bukudigi untuk ide berikutnya. Ebook pilihan ada di bukudigi.com.\n\n$tags", 0, 2200),
        ];
    }
}
