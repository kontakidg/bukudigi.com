<?php

namespace App\Services;

use App\Models\BookProject;
use App\Support\BookCatalog;
use App\Support\BookDocument;
use App\Support\BookMarkup;
use DOMDocument;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use setasign\Fpdi\Tcpdf\Fpdi;
use Symfony\Component\Process\Process;
use Throwable;
use ZipArchive;

/**
 * The last look before a book reaches the shop. Reads the finished PDF and EPUB
 * themselves, not the data they were made from.
 *
 * Levels: fail stops publishing, warn needs a human eye, info is good to know.
 */
class BookQualityService
{
    private const PLACEHOLDERS = '/lorem ipsum|\bas an ai (?:language )?(?:model|assistant)\b|\bsebagai (?:model|asisten) (?:bahasa )?ai\b|\bTODO\b|\bTBD\b|<\/?(?:draft|chapter)\b/iu';

    /** Only a fault in fiction: a guide has blanks for the reader to fill in, such as [NAMA MENU] in a sample prompt. */
    private const BLANKS = '/\[(?:insert|your|nama|isi|masukkan)\b[^\]]*\]/iu';

    private const SHINGLE = 10;

    private array $checks;

    /** What the Fix button of a check does. Checks that are not listed need a person. */
    public const FIXES = [
        'toc' => 'Buat ulang file', 'margins' => 'Buat ulang file', 'pdf' => 'Buat ulang file', 'epub' => 'Buat ulang file',
        'consistency' => 'Koreksi dan baca ulang', 'originality' => 'Tulis ulang dengan AI', 'different' => 'Buat berbeda',
        'repetition' => 'Tulis ulang bagian berulang', 'leftovers' => 'Rapikan teks', 'length' => 'Sesuaikan panjang',
        'sources' => 'Perbaiki sumber', 'pictures' => 'Gambar ulang',
    ];

    /** The button for one check, or null when there is nothing a fix could do. */
    public static function fixLabel(array $check): ?string
    {
        if (! in_array($check['level'], ['fail', 'warn'], true)) {
            return null;
        }
        // Without details there is nothing to work on, except where the check itself says it all
        if (! $check['items'] && ! in_array($check['key'], ['length', 'pdf'], true)) {
            return null;
        }
        if ($check['key'] === 'originality' && $check['level'] === 'warn') {
            return 'Cari judul lain';
        }

        return self::FIXES[$check['key']] ?? null;
    }

    /** @return string[] keys of failed checks a fix exists for */
    public static function fixable(?array $checks): array
    {
        return array_column(array_filter($checks ?? [], fn ($c) => $c['level'] === 'fail' && self::fixLabel($c)), 'key');
    }

    public function __construct(private PdfToImageService $ghostscript, private BookHistoryService $history) {}

    /** @return array<int,array{key:string,label:string,level:string,detail:string,items:array}> */
    public function check(BookProject $p, BookDocument $doc): array
    {
        $this->checks = [];
        $layout = $p->output['layout'];
        $pdf = $p->filePath('pdf');
        $epub = $p->filePath('epub');
        if (! $pdf || ! $epub) {
            throw new RuntimeException('File buku tidak ada. Susun ulang bukunya.');
        }

        $this->pageNumbers($doc, $layout, $pdf);
        $this->margins($p, $layout, $pdf);
        $this->consistency($p);
        $this->originality($p);
        $this->different($p);
        $this->repetition($p);
        $this->leftovers($p);
        $this->length($p);
        $this->sources($p, $doc);
        $this->pictures($p);
        $this->pdfFile($pdf, $layout);
        $this->epubFile($epub);
        $this->print($layout);

        return $this->checks;
    }

    public static function blocked(?array $checks): bool
    {
        return in_array('fail', array_column($checks ?? [], 'level'), true);
    }

    private function add(string $key, string $label, string $level, string $detail, array $items = []): void
    {
        $this->checks[] = compact('key', 'label', 'level', 'detail') + ['items' => array_slice(array_values($items), 0, 12)];
    }

    // ── Contents page against real pages ────────────────────────────────

    private function pageNumbers(BookDocument $doc, array $layout, string $pdf): void
    {
        $label = 'Daftar isi cocok dengan halaman';
        $pages = $this->pageTexts($pdf);
        if ($pages === null) {
            $this->add('toc', $label, 'warn', 'Ghostscript tidak tersedia, jadi PDF jadi tidak bisa dibaca. Nomor hanya dicocokkan dengan data tata letak.');

            return;
        }

        $wrong = [];
        $contents = '';
        foreach ($layout['toc_pages'] as $n) {
            $contents .= $this->marked($pages[$n] ?? '');
        }
        $previous = 0;
        foreach ($layout['toc'] as $e) {
            $text = $pages[$e['physical']] ?? '';
            if (! str_contains($this->marked($text), $this->marked($e['heading']))) {
                $wrong[] = "\"{$e['heading']}\" tidak ada di halaman {$e['page']}";
            }
            // The number printed at the foot of that page
            preg_match_all('/(?<=\s|^)(\d+)(?=\s|$)/u', $text, $m);
            if ((int) end($m[1]) !== $e['page']) {
                $wrong[] = "Halaman \"{$e['heading']}\" tidak bernomor {$e['page']}";
            }
            if ($e['page'] < $previous) {
                $wrong[] = "\"{$e['title']}\" urutannya salah";
            }
            $previous = $e['page'];
            if ($doc->hasContents() && ! str_contains($contents, $this->marked("{$e['title']} {$e['page']}"))) {
                $wrong[] = "Daftar isi tidak mencantumkan \"{$e['title']}\" di halaman {$e['page']}";
            }
        }

        $n = count($layout['toc']);
        if ($wrong) {
            $this->add('toc', $label, 'fail', count($wrong).' perbedaan antara daftar isi dan PDF jadi.', $wrong);
        } else {
            $this->add('toc', $label, 'pass', $doc->hasContents()
                ? "Semua {$n} entri dibaca dari PDF jadi: judul dan nomor cocok."
                : "Buku bergambar tanpa daftar isi. Semua {$n} adegan ada di halaman dan nomor yang benar.");
        }
    }

    /** Letters and digits only, with stand-alone numbers in brackets so 1 never matches 13. */
    private function marked(string $text): string
    {
        $text = preg_replace('/(?<=\s|^)(\d+)(?=\s|$)/u', '⟨$1⟩', $text);

        return preg_replace('/[^\p{L}\p{N}⟨⟩]+/u', '', mb_strtolower($text));
    }

    /** @return array<int,string>|null text by physical page */
    private function pageTexts(string $pdf): ?array
    {
        $dir = dirname($pdf).'/check-'.bin2hex(random_bytes(4));
        mkdir($dir, 0775, true);
        try {
            $out = $this->gs(['-sDEVICE=txtwrite', "-sOutputFile={$dir}/p-%d.txt", $pdf]);
            if ($out === null) {
                return null;
            }
            $pages = [];
            foreach (glob("{$dir}/p-*.txt") as $f) {
                $pages[(int) substr(basename($f), 2)] = mb_scrub((string) file_get_contents($f), 'UTF-8');
            }

            return $pages ?: null;
        } finally {
            array_map('unlink', glob("{$dir}/p-*.txt"));
            rmdir($dir);
        }
    }

    private function gs(array $args): ?string
    {
        $binary = $this->ghostscript->binary();
        if ($binary === '') {
            return null;
        }
        $process = new Process([$binary, '-dNOPAUSE', '-dBATCH', '-dSAFER', '-q', ...$args]);
        $process->setTimeout(300)->run();
        if (! $process->isSuccessful()) {
            Log::warning('[BookQuality] Ghostscript failed', ['error' => mb_substr($process->getErrorOutput(), 0, 500)]);

            return null;
        }

        return $process->getOutput().$process->getErrorOutput();
    }

    // ── Margins ─────────────────────────────────────────────────────────

    /** Measures the ink on every inside page against KDP's minimum margins. */
    private function margins(BookProject $p, array $layout, string $pdf): void
    {
        $label = 'Tidak ada yang melewati margin';
        $out = $this->gs(['-sDEVICE=bbox', $pdf]);
        if ($out === null || ! preg_match_all('/%%HiResBoundingBox: ([\d.-]+) ([\d.-]+) ([\d.-]+) ([\d.-]+)/', $out, $m, PREG_SET_ORDER)) {
            $this->add('margins', $label, 'warn', 'Margin halaman tidak bisa diukur di server ini.');

            return;
        }

        $pages = $layout['pages'];
        // KDP: the inside margin grows with the number of pages, the others are at least 0.25 in
        $inside = match (true) {
            $pages <= 150 => 0.375, $pages <= 300 => 0.5, $pages <= 500 => 0.625, default => 0.75
        };
        $trim = BookCatalog::TRIMS[$p->design['trim']];
        [$w, $h] = [$trim['w'] / 25.4 * 72, $trim['h'] / 25.4 * 72];
        $side = $inside * 72 - 0.5;
        $bad = [];
        foreach ($m as $i => [, $x1, $y1, $x2, $y2]) {
            $page = $i + 1;
            // Cover, the picture book's name page and back cover run to the edge on purpose; blank pages have no ink
            if ($page <= ($p->isKids() ? 2 : 1) || $page === $pages || (float) $x2 <= 0) {
                continue;
            }
            if ($x1 < $side || $x2 > $w - $side || $y1 < 17.5 || $y2 > $h - 17.5) {
                $bad[] = 'Halaman PDF '.$page;
            }
        }
        $bad
            ? $this->add('margins', $label, 'fail', 'Teks, tabel, atau gambar terlalu dekat ke tepi.', $bad)
            : $this->add('margins', $label, 'pass', "Semua halaman diukur: minimal {$inside} inci di kedua sisi, sesuai syarat KDP untuk {$pages} halaman.");
    }

    // ── Words ───────────────────────────────────────────────────────────

    private function consistency(BookProject $p): void
    {
        $label = 'Topik, tokoh, latar, dan suasana konsisten';
        $issues = collect($p->audit['issues'] ?? []);
        $line = fn ($i) => "Bab {$i['chapter']} ({$i['type']}): {$i['problem']}";
        $open = $issues->where('fixed', false);
        $critical = $open->where('severity', 'critical');
        $fixed = $issues->where('fixed', true)->count();
        $rounds = $p->audit['rounds'] ?? 0;

        if (! $rounds) {
            $this->add('consistency', $label, 'fail', 'Naskah belum dibaca untuk konsistensi.');
        } elseif (! ($p->audit['settled'] ?? false)) {
            $this->add('consistency', $label, 'fail', "Masalah serius masih ditemukan setelah {$rounds} kali baca. Periksa bagian ini sendiri.",
                $issues->where('round', $rounds)->where('severity', 'critical')->map($line)->all());
        } elseif ($critical->isNotEmpty()) {
            $this->add('consistency', $label, 'fail', $critical->count().' masalah serius tidak bisa dikoreksi otomatis.', $critical->map($line)->all());
        } elseif ($open->isNotEmpty()) {
            $this->add('consistency', $label, 'warn', "{$fixed} dikoreksi, {$open->count()} catatan kecil untuk Anda.", $open->map($line)->all());
        } else {
            $this->add('consistency', $label, 'pass', "Seluruh buku dibaca {$rounds}× terhadap rencananya. ".($fixed ? "{$fixed} masalah ditemukan dan dikoreksi." : 'Tidak ada masalah.'));
        }
    }

    private function originality(BookProject $p): void
    {
        $label = 'Teks dan judul orisinal';
        $o = $p->originality;
        $note = 'Ini pemeriksaan sampel, bukan jaminan hukum.';
        if (! $o || ! $o['searches']) {
            $this->add('originality', $label, 'warn', 'Tidak ada pencarian web untuk teks salinan. Cek beberapa kalimat sendiri.');

            return;
        }
        if ($o['matches']) {
            $this->add('originality', $label, 'fail', count($o['matches']).' kutipan juga muncul di web. Tulis ulang.',
                array_map(fn ($m) => '"'.$o['passages'][$m['passage'] - 1].'" → '.$m['url'], $o['matches']));
        } elseif ($o['titles']) {
            $this->add('originality', $label, 'warn', 'Teks tampak orisinal, tetapi ada buku berjudul sama atau mirip. '.$note,
                array_map(fn ($t) => "{$t['title']} ({$t['author']}) → {$t['url']}", $o['titles']));
        } else {
            $this->add('originality', $label, 'pass', count($o['passages'])." kalimat khas dan judul dicari di web ({$o['searches']} pencarian), tidak ada yang sama. {$note}");
        }
    }

    /** Title, text and cover against every book made before. */
    private function different(BookProject $p): void
    {
        $label = 'Berbeda dari buku Anda yang lain';
        $wrong = [];
        if ($old = $this->history->titleTaken($p->displayTitle(), $p)) {
            $wrong[] = "Judul terlalu mirip dengan \"{$old}\"";
        }
        if ($twin = $this->history->coverTwin($p)) {
            $wrong[] = "Sampul mirip dengan \"{$twin->displayTitle()}\". Pakai Gambar ulang.";
        }
        $same = $this->history->overlap($p, $p->chapters->pluck('content')->implode("\n\n"));
        $share = round(100 * $same['share'], 1);
        $names = BookProject::findMany(array_column($same['passages'], 'project'))->keyBy('id');
        $lines = array_map(fn ($s) => "\"{$s['text']}\" juga ada di \"".($names[$s['project']]?->displayTitle() ?? 'buku lain').'"', $same['passages']);
        $tooMuch = $same['share'] >= BookHistoryService::MAX_SHARED;

        $n = $this->history->count($p);
        if ($wrong || $tooMuch) {
            $this->add('different', $label, 'fail', $tooMuch ? "{$share}% teks juga ada di buku sebelumnya. Tulis ulang bagian ini." : 'Buku ini mirip buku sebelumnya.', [...$wrong, ...($tooMuch ? $lines : [])]);
        } else {
            $this->add('different', $label, 'pass', $n ? "Judul, teks, dan sampul dibandingkan dengan {$n} buku buatan lainnya."
                .($lines ? " Hanya {$share}% kata yang sama, berupa frasa umum." : ' Tidak ada bagian yang sama.') : 'Ini buku buatan pertama, belum ada pembanding.');
        }
    }

    /** The same ten words in a row in two places. */
    private function repetition(BookProject $p): void
    {
        [$found, $passages] = $this->repeats($p);
        // A refrain is part of a children's story
        $level = ! $found ? 'pass' : ($p->isKids() ? 'info' : ($found > 25 ? 'fail' : 'warn'));
        $this->add('repetition', 'Tidak ada bagian berulang', $level, $found ? "{$found} bagian berisi sepuluh kata atau lebih muncul dua kali." : 'Tidak ada bagian sepuluh kata atau lebih yang muncul dua kali.', $passages);
    }

    /** @return array{int,string[]} how many times ten words come again, and each passage in full with its chapters */
    public function repeats(BookProject $p): array
    {
        $seen = $passages = [];
        $found = 0;
        foreach ($p->chapters as $c) {
            preg_match_all("/[\p{L}\p{N}][\p{L}\p{N}'’\-]*/u", mb_strtolower(BookMarkup::plain((string) $c->content)), $m);
            $words = $m[0];
            for ($i = 0, $n = count($words) - self::SHINGLE; $i <= $n; $i++) {
                $s = implode(' ', array_slice($words, $i, self::SHINGLE));
                if (! isset($seen[$s])) {
                    $seen[$s] = $c->position;

                    continue;
                }
                $found++;
                $from = $seen[$s];
                $end = $i + self::SHINGLE;
                // As far as the two places go on alike
                while ($end < count($words) && ($seen[implode(' ', array_slice($words, $end - self::SHINGLE + 1, self::SHINGLE))] ?? null) === $from) {
                    $end++;
                }
                $found += intdiv($end - $i, self::SHINGLE) - 1;
                $passages[] = ($from === $c->position ? "Bab {$from}, dua kali" : "Bab {$from} dan {$c->position}").': "'.implode(' ', array_slice($words, $i, $end - $i)).'"';
                $i = $end - 1;
            }
        }

        return [$found, $passages];
    }

    private function leftovers(BookProject $p): void
    {
        $bad = $warn = [];
        foreach ($p->chapters as $c) {
            $text = trim((string) $c->content);
            if ($text === '') {
                $bad[] = "Bab {$c->position} kosong";

                continue;
            }
            if (preg_match(self::PLACEHOLDERS, $text, $m) || ($p->isFiction() && preg_match(self::BLANKS, $text, $m))) {
                $bad[] = "Bab {$c->position}: \"{$m[0]}\"";
            }
            if (! preg_match('/[.!?…"”\'’)\]*`:]$/u', $text)) {
                $warn[] = "Bab {$c->position} tampak terpotong di tengah kalimat";
            }
            $written = preg_match_all('/^```\s*(?:chart|table)\s*$/m', $text);
            $drawn = count(array_filter(BookMarkup::parse($text), fn ($b) => in_array($b['type'], ['chart', 'table'], true)));
            if ($written > $drawn) {
                $warn[] = "Bab {$c->position}: ".($written - $drawn).' grafik atau tabel tidak terbaca dan dilewati';
            }
        }
        $this->add('leftovers', 'Tidak ada teks pengisi atau bagian rusak', $bad ? 'fail' : ($warn ? 'warn' : 'pass'),
            $bad || $warn ? 'Bagian ini perlu dicek.' : 'Tidak ada teks pengisi, komentar AI, bab terpotong, atau grafik rusak.', [...$bad, ...$warn]);
    }

    private function length(BookProject $p): void
    {
        $l = BookCatalog::LENGTHS[$p->word_target];
        $n = $p->wordCount();
        $level = $n < $l['min'] * 0.7 ? 'fail' : ($n < $l['min'] || $n > $l['max'] ? 'warn' : 'pass');
        $this->add('length', 'Jumlah kata', $level, number_format($n).' kata. Target: '.$l['label'].'.');
    }

    private function sources(BookProject $p, BookDocument $doc): void
    {
        if ($p->isFiction()) {
            return;
        }
        $label = 'Fakta punya sumber';
        if ($doc->unknownSources) {
            $this->add('sources', $label, 'warn', 'Teks merujuk sumber yang tidak ada. Nomornya dihapus.', array_unique($doc->unknownSources));
        } elseif (! $doc->references) {
            $this->add('sources', $label, 'warn', 'Buku tidak menyebut sumber. Cek faktanya sendiri.');
        } else {
            $this->add('sources', $label, 'pass', count($doc->references).' sumber, semuanya ditemukan di web saat riset dan tercantum di Daftar Pustaka.');
        }
    }

    private function pictures(BookProject $p): void
    {
        $missing = array_keys(array_filter($p->images['art'] ?? [], fn ($s) => $s !== 'kie'));
        $items = array_map(fn ($n) => "Ilustrasi bagian {$n}".(is_file($p->path("art-{$n}.jpg")) ? ': gambar sebelumnya tetap dipakai' : ''), $missing);
        if (($p->images['cover'] ?? '') !== 'kie') {
            array_unshift($items, 'Sampul: memakai sampul polos');
        }
        $made = count($p->images['art'] ?? []) - count($missing);
        $items
            ? $this->add('pictures', 'Sampul dan ilustrasi', 'warn', 'KIE tidak mengirim gambar ini. Pakai Gambar ulang untuk mencoba lagi.', $items)
            : $this->add('pictures', 'Sampul dan ilustrasi', 'pass', 'Sampul'.($made ? " dan {$made} ilustrasi" : '').' jadi. Lihat sekali: gambar AI bisa ada kesalahan kecil.');
    }

    // ── Files ───────────────────────────────────────────────────────────

    private function pdfFile(string $file, array $layout): void
    {
        $label = 'PDF terbuka dan bisa diberi watermark pembeli';
        try {
            $n = (new Fpdi)->setSourceFile($file);
        } catch (Throwable $e) {
            $this->add('pdf', $label, 'fail', $e->getMessage());

            return;
        }
        $n === $layout['pages']
            ? $this->add('pdf', $label, 'pass', "{$n} halaman, ".$this->size($file).'.')
            : $this->add('pdf', $label, 'fail', "Seharusnya {$layout['pages']} halaman, ditemukan {$n}.");
    }

    private function epubFile(string $file): void
    {
        $errors = $this->epubErrors($file);
        $errors
            ? $this->add('epub', 'EPUB valid', 'fail', 'Aplikasi baca mungkin menolak file ini.', $errors)
            : $this->add('epub', 'EPUB valid', 'pass', 'Semua halaman, tautan, font, dan gambar sudah diperiksa. '.$this->size($file).'.');
    }

    /** @return string[] */
    private function epubErrors(string $file): array
    {
        $zip = new ZipArchive;
        if ($zip->open($file) !== true) {
            return ['File tidak bisa dibuka.'];
        }
        $errors = $names = $ids = $links = [];
        $first = $zip->statIndex(0);
        if ($first['name'] !== 'mimetype' || $first['comp_method'] !== ZipArchive::CM_STORE || $zip->getFromIndex(0) !== 'application/epub+zip') {
            $errors[] = 'Entri mimetype salah.';
        }
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[$zip->getNameIndex($i)] = true;
        }
        $before = libxml_use_internal_errors(true);
        foreach (array_keys($names) as $name) {
            if (! preg_match('/\.(xhtml|opf|ncx|xml)$/', $name)) {
                continue;
            }
            $dom = new DOMDocument;
            if (! $dom->loadXML((string) $zip->getFromName($name), LIBXML_NONET)) {
                $errors[] = "{$name} tidak valid: ".trim(libxml_get_last_error()->message ?? '');
                libxml_clear_errors();

                continue;
            }
            foreach ($dom->getElementsByTagName('*') as $el) {
                if ($id = $el->getAttribute('id')) {
                    if (isset($ids["{$name}#{$id}"])) {
                        $errors[] = "{$name} memakai id {$id} dua kali";
                    }
                    $ids["{$name}#{$id}"] = true;
                }
                foreach (['href', 'src'] as $a) {
                    $to = $el->getAttribute($a);
                    if ($to !== '' && ! preg_match('/^[a-z]+:/i', $to)) {
                        $links[] = [$name, $to];
                    }
                }
            }
        }
        libxml_use_internal_errors($before);
        $zip->close();

        foreach ($links as [$from, $to]) {
            [$path, $anchor] = array_pad(explode('#', $to, 2), 2, '');
            $target = $path === '' ? $from : 'OEBPS/'.$path;
            if (! isset($names[$target]) || ($anchor !== '' && ! isset($ids["{$target}#{$anchor}"]))) {
                $errors[] = "{$from} menunjuk ke {$to} yang tidak ada";
            }
        }

        return $errors;
    }

    private function print(array $layout): void
    {
        $inside = $layout['pages'] - 2; // KDP takes the covers as a separate file
        $this->add('print', 'Kalau mau dicetak lewat KDP', 'info', ($inside < 24
            ? "Isi {$inside} halaman. KDP mencetak paperback mulai 24 halaman, jadi ini untuk layar saja."
            : "Isi {$inside} halaman, cukup untuk paperback KDP.")
            .' KDP minta isi dan sampul terpisah; PDF ini menggabungkan keduanya untuk dibaca di layar. Untuk Kindle, unggah EPUB.');
    }

    private function size(string $file): string
    {
        return round(filesize($file) / 1048576, 1).' MB';
    }
}
