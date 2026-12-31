<?php

namespace App\Support;

/**
 * Everything the Book Generator offers: content types, lengths, fonts, page
 * sizes, and the fixed words printed in a book (per language).
 */
class BookCatalog
{
    public const MODELS = [
        'claude-opus-5-6' => 'Claude Opus 5.6: tulisan terbaik (disarankan)',
        'claude-sonnet-5-6' => 'Claude Sonnet 5.6: kira-kira setengah harga',
    ];

    /** For the web check of copied text: it only searches and compares, and costs a fraction. */
    public const CHECK_MODEL = 'claude-haiku-5-5';

    /** Writing the chapters is a large part of the bill, so it has its own choice. The first is the default. */
    public const WRITE_MODELS = [
        'claude-haiku-5-5' => 'Claude Haiku 5.5: paling hemat, bahasa agak kaku (periksa sebelum terbit)',
        'claude-sonnet-5-6' => 'Claude Sonnet 5.6: bahasa lebih luwes, sekitar 20× lebih mahal per bab',
    ];

    public const IMAGE_MODELS = [
        'nano-banana-2' => 'Nano Banana 2, 2K: kualitas cetak (disarankan)',
        'google/nano-banana' => 'Nano Banana, 1K: lebih murah, kurang tajam',
    ];

    /** USD per million tokens: input, output, cache read, cache write. Only used for the on-screen estimate. */
    public const PRICES = [
        'claude-opus-5-6' => [4.0, 20.0, 0.20, 5.0],
        'claude-sonnet-5-6' => [2.0, 10.0, 0.10, 2.5],
        'claude-haiku-5-5' => [0.10, 0.50, 0.01, 0.125],
    ];

    public const MAIN = [
        'fiction' => ['label' => 'Fiksi', 'icon' => '✨'],
        'nonfiction' => ['label' => 'Non-Fiksi', 'icon' => '🧠'],
    ];

    public const LANGUAGES = ['id' => 'Bahasa Indonesia', 'en' => 'English'];

    /**
     * open/close: kinds of framing chapters. research: looks facts up on the web first.
     * glossary: gets a glossary. store: parent shop category to choose from.
     */
    public const TYPES = [
        'novel' => [
            'main' => 'fiction', 'label' => 'Novel', 'icon' => '📚', 'store' => 'fiction',
            'fonts' => ['classic', 'literary', 'storybook'], 'trim' => '6x9', 'illustrations' => 'none',
            'guide' => 'A novel: a main plot with rising stakes, at least one subplot where length allows, scenes with conflict and consequence, dialogue that sounds like different people, and an ending the story has earned.',
        ],
        'novella' => [
            'main' => 'fiction', 'label' => 'Novelet', 'icon' => '📖', 'store' => 'fiction',
            'fonts' => ['classic', 'literary', 'storybook'], 'trim' => '5.5x8.5', 'illustrations' => 'none',
            'guide' => 'A novella: one central conflict, a small cast, a tight time span, no subplot that does not serve the main line.',
        ],
        'kids_story' => [
            'main' => 'fiction', 'label' => 'Cerita Anak', 'icon' => '🧸', 'store' => 'children-young-adult',
            'fonts' => ['kids_reader', 'kids_playful'], 'trim' => '8x10', 'illustrations' => 'every',
            'guide' => 'A story for children aged 4 to 9: short sentences, concrete words, gentle humour, repetition used on purpose, a brave or kind choice by the child-level hero, nothing frightening or violent, a warm ending. Show the lesson, never preach it.',
        ],
        'retelling' => [
            'main' => 'fiction', 'label' => 'Cerita Rakyat (kisah ulang)', 'icon' => '🏰', 'store' => 'fiction',
            'fonts' => ['storybook', 'classic', 'literary'], 'trim' => '6x9', 'illustrations' => 'openers', 'research' => true,
            'guide' => 'A fresh retelling of a folk tale, fairy tale, myth or legend that is in the public domain. Use only the traditional version, never details that come from a modern film, novel or series. Every sentence must be new.',
        ],
        'self_help' => [
            'main' => 'nonfiction', 'label' => 'Pengembangan Diri', 'icon' => '🌱', 'store' => 'non-fiction',
            'fonts' => ['modern', 'editorial'], 'trim' => '6x9', 'illustrations' => 'none', 'research' => true, 'open' => true, 'close' => true,
            'guide' => 'A self-help book: one promise to the reader, one clear method built step by step, honest limits, short stories marked as examples, and an ```exercise``` box in every main chapter. No medical, legal or financial promises.',
        ],
        'tutorial' => [
            'main' => 'nonfiction', 'label' => 'Tutorial & Panduan', 'icon' => '🛠️', 'store' => 'non-fiction',
            'fonts' => ['modern', 'editorial'], 'trim' => '7x10', 'illustrations' => 'none', 'research' => true, 'open' => true, 'close' => true, 'glossary' => true,
            'guide' => 'A tutorial: starts from what the reader needs to have and know, moves from simple to advanced, numbered steps, expected results after each stage, ```tip``` and ```warning``` boxes for common mistakes.',
        ],
        'how_to' => [
            'main' => 'nonfiction', 'label' => 'Cara Praktis', 'icon' => '📋', 'store' => 'non-fiction',
            'fonts' => ['modern', 'editorial'], 'trim' => '6x9', 'illustrations' => 'none', 'research' => true, 'open' => true, 'close' => true,
            'guide' => 'A how-to book: each chapter solves one concrete task with materials, numbered steps, timing, and a troubleshooting part. The conclusion holds a checklist of the whole process.',
        ],
        'academic' => [
            'main' => 'nonfiction', 'label' => 'Akademik & Bisnis', 'icon' => '🎓', 'store' => 'non-fiction',
            'fonts' => ['editorial', 'modern'], 'trim' => '7x10', 'illustrations' => 'none', 'research' => true, 'open' => true, 'close' => true, 'glossary' => true,
            'guide' => 'An academic or business book: defined terms, claims backed by the numbered sources, opposing views treated fairly, cases, and a short summary closing each chapter.',
        ],
    ];

    /** words: what the AI aims for. min/max: what the quality check accepts. */
    public const LENGTHS = [
        'micro' => ['label' => 'Mikro / Artikel (~2.000 kata)', 'words' => 2100, 'min' => 1600, 'max' => 3200, 'chapters' => 4, 'kids' => 12],
        'mini' => ['label' => 'E-Book Mini (~5.000–10.000 kata)', 'words' => 7500, 'min' => 5000, 'max' => 10500, 'chapters' => 6, 'kids' => 10],
        'short' => ['label' => 'Buku Pendek (~10.000–25.000 kata)', 'words' => 17000, 'min' => 10000, 'max' => 26000, 'chapters' => 9, 'kids' => 12],
        'novella' => ['label' => 'Novelet (~20.000–40.000 kata)', 'words' => 30000, 'min' => 20000, 'max' => 42000, 'chapters' => 15, 'kids' => 15],
    ];

    /** body/heading: files in resources/fonts/books. size: body text in points at normal size. */
    public const FONTS = [
        'classic' => ['label' => 'Klasik: Crimson Text + DM Serif', 'body' => 'crimson', 'heading' => 'dmserif', 'size' => 12.6, 'css' => 'serif'],
        'literary' => ['label' => 'Sastra: PT Serif + DM Serif', 'body' => 'ptserif', 'heading' => 'dmserif', 'size' => 10.8, 'css' => 'serif'],
        'storybook' => ['label' => 'Dongeng: Crimson Text + Cinzel Decorative', 'body' => 'crimson', 'heading' => 'cinzel', 'size' => 12.8, 'css' => 'serif'],
        'modern' => ['label' => 'Modern: Lato + DM Serif', 'body' => 'lato', 'heading' => 'dmserif', 'size' => 10.6, 'css' => 'sans-serif'],
        'editorial' => ['label' => 'Editorial: PT Serif + Lato', 'body' => 'ptserif', 'heading' => 'lato-b', 'size' => 10.6, 'css' => 'serif'],
        'kids_reader' => ['label' => 'Pembaca pemula: Andika + Sniglet', 'body' => 'andika', 'heading' => 'sniglet', 'size' => 15.5, 'css' => 'sans-serif'],
        'kids_playful' => ['label' => 'Ceria: Comic Neue + Chewy', 'body' => 'comicneue', 'heading' => 'chewy', 'size' => 17, 'css' => 'sans-serif'],
    ];

    /** Sizes KDP prints. Width, height and side margin in millimetres; ratio is what the image service is asked for. */
    public const TRIMS = [
        '5.5x8.5' => ['label' => '5,5 × 8,5 inci: ringkas', 'w' => 139.7, 'h' => 215.9, 'margin' => 17.5, 'ratio' => '2:3'],
        '6x9' => ['label' => '6 × 9 inci: buku standar', 'w' => 152.4, 'h' => 228.6, 'margin' => 19.1, 'ratio' => '2:3'],
        '7x10' => ['label' => '7 × 10 inci: buku ajar, muat grafik', 'w' => 177.8, 'h' => 254.0, 'margin' => 21.0, 'ratio' => '2:3'],
        '8x10' => ['label' => '8 × 10 inci: buku bergambar', 'w' => 203.2, 'h' => 254.0, 'margin' => 19.1, 'ratio' => '4:5'],
    ];

    public const TEXT_SIZES = ['normal' => 'Normal', 'large' => 'Besar (enak di HP)'];

    public const ILLUSTRATIONS = [
        'none' => 'Tanpa ilustrasi',
        'some' => 'Sedikit (maks. 4 bab)',
        'openers' => 'Satu per bab utama',
        'every' => 'Satu per bab atau adegan',
    ];

    public const ILLUSTRATION_STYLES = [
        'auto' => 'Mengikuti gaya sampul',
        'watercolor' => 'Cat air lembut',
        'storybook3d' => 'Dongeng 3D membulat',
        'flat' => 'Vektor datar bersih',
        'ink' => 'Tinta dan sapuan kuas',
        'photo' => 'Foto realistis',
        'engraving' => 'Ukiran klasik',
    ];

    /** What the image service is told for each technique; "auto" follows the cover. */
    public const ILLUSTRATION_MEDIA = [
        'watercolor' => 'soft watercolor on textured paper',
        'storybook3d' => 'rounded, friendly 3D storybook render with soft light',
        'flat' => 'clean flat vector illustration with few shapes',
        'ink' => 'ink line drawing with muted washes',
        'photo' => 'realistic editorial photograph, natural light',
        'engraving' => 'fine vintage engraving with crosshatching',
    ];

    /**
     * Ways to design a front cover. medium and compose go to the image service, the
     * layout itself is drawn by BookCoverDesigner. for: the kinds of book "auto" uses it on.
     */
    public const COVER_STYLES = [
        'bigtype' => ['label' => 'Huruf besar', 'hint' => 'Judul raksasa di warna tegas', 'for' => ['nonfiction'], 'ratio' => '4:3',
            'medium' => 'bold contemporary editorial illustration, flat shapes, strong shadows, two or three saturated colours',
            'compose' => 'a wide scene with one oversized, surprising object, cropped daringly, filling the whole picture.'],
        'arch' => ['label' => 'Jendela lengkung', 'hint' => 'Pemandangan lewat jendela', 'for' => ['nonfiction', 'fiction', 'kids'], 'ratio' => '1:1',
            'medium' => 'dreamy gouache painting with visible brushwork and soft gradients',
            'compose' => 'a deep view with foreground, middle and distance; the main subject in the centre, nothing important in the corners.'],
        'collage' => ['label' => 'Kolase kertas sobek', 'hint' => 'Judul di atas sobekan kertas', 'for' => ['nonfiction', 'fiction'], 'ratio' => '2:3',
            'medium' => 'mixed-media collage of cut magazine paper, halftone dots, ink scribbles and painted texture',
            'compose' => 'the main subject large in the lower 60 percent, playful scale jumps; only loose paper texture in the top 40 percent.'],
        'circle' => ['label' => 'Lingkaran modern', 'hint' => 'Gambar bulat, ruang lega', 'for' => ['nonfiction'], 'ratio' => '1:1',
            'medium' => 'refined geometric illustration with grain shading and a limited palette',
            'compose' => 'the main subject in the centre, fully inside a circle; simple coloured background to the edges.'],
        'cinematic' => ['label' => 'Sinematik', 'hint' => 'Cahaya ala poster film', 'for' => ['fiction', 'nonfiction'], 'ratio' => '2:3',
            'medium' => 'cinematic matte painting, dramatic side light, atmospheric haze, rich contrast',
            'compose' => 'epic scale with a low or high viewpoint; the main subject in the upper half; the lower 45 percent dark and quiet.'],
        'papercut' => ['label' => 'Kertas berlapis', 'hint' => 'Bingkai potongan kertas', 'for' => ['fiction', 'kids', 'nonfiction'], 'ratio' => '2:3',
            'medium' => 'intricate layered paper-cut art with real shadows between many sheets',
            'compose' => 'the scene grows inward from all four edges, richest at the bottom and the corners; the middle is one plain, light sheet.'],
        'split' => ['label' => 'Belah diagonal', 'hint' => 'Gambar dipotong miring', 'for' => ['nonfiction', 'fiction'], 'ratio' => '1:1',
            'medium' => 'dynamic screen-print illustration with halftone shading and hard light',
            'compose' => 'seen from an unusual angle with strong diagonals and movement; the main subject in the upper two thirds.'],
        'poster' => ['label' => 'Poster retro', 'hint' => 'Poster wisata tempo dulu', 'for' => ['nonfiction', 'fiction'], 'ratio' => '1:1',
            'medium' => 'mid-century screen-printed poster, flat simplified shapes, slight misregistration, paper grain',
            'compose' => 'one witty visual idea, strong silhouette, plenty of flat colour around it.'],
        'night' => ['label' => 'Malam bercahaya', 'hint' => 'Judul menyala di gelap', 'for' => ['fiction', 'nonfiction'], 'ratio' => '2:3',
            'medium' => 'luminous digital painting, near-black surroundings, light coming from the subject itself',
            'compose' => 'a glowing main subject in the lower half; the upper half deep, dark and almost empty.'],
        'classic' => ['label' => 'Klasik berukir', 'hint' => 'Label berbingkai di motif ramai', 'for' => ['fiction'], 'ratio' => '2:3',
            'medium' => 'lavish hand-inked decorative illustration with fine lines, in the manner of cloth-bound gift editions',
            'compose' => 'a dense symmetrical pattern of motifs from the story covering the whole picture edge to edge.'],
        'playful' => ['label' => 'Huruf melompat', 'hint' => 'Huruf ceria untuk anak', 'for' => ['kids'], 'ratio' => '4:5',
            'medium' => 'joyful picture-book illustration, chunky shapes, expressive characters, sunny colours',
            'compose' => 'the hero big and full of action in the lower 60 percent; simple sky or plain colour in the upper 40 percent.'],
        // Modelled on what sells in shops such as Amazon: each follows the habits of a bestselling genre
        'thriller' => ['label' => 'Siluet tegang', 'hint' => 'Judul tinggi ala thriller laris', 'for' => ['fiction'], 'ratio' => '2:3',
            'medium' => 'moody near-monochrome photographic image, heavy fog, hard rim light',
            'compose' => 'one lone silhouette, doorway or lit window, small and low in the frame; the upper half dark, empty and uneasy.'],
        'romcom' => ['label' => 'Romcom ilustrasi', 'hint' => 'Warna cerah, tokoh kartun', 'for' => ['fiction'], 'ratio' => '4:5',
            'medium' => 'charming flat cartoon illustration, clean outlines, candy colours, expressive invented characters',
            'compose' => 'two characters full of chemistry, or one telling object, in the lower two thirds on a plain flat background.'],
        'gilded' => ['label' => 'Fantasi emas', 'hint' => 'Bingkai emas di latar gelap', 'for' => ['fiction'], 'ratio' => '2:3',
            'medium' => 'dark fantasy painting with rich jewel tones and glints of gold light',
            'compose' => 'one iconic object or creature in the exact centre, ornaments of the story around it; dark quiet top and bottom.'],
        'minimal' => ['label' => 'Minimal satu objek', 'hint' => 'Satu benda, ruang sangat lega', 'for' => ['nonfiction', 'fiction'], 'ratio' => '1:1',
            'medium' => 'crisp studio still life with one soft shadow',
            'compose' => 'one small symbolic object centred on a completely flat, seamless, single-colour background that reaches every edge.'],
        'marker' => ['label' => 'Stabilo berani', 'hint' => 'Judul disorot, gaya self-help', 'for' => ['nonfiction'], 'ratio' => '4:3',
            'medium' => 'punchy flat illustration with thick shapes and very bright colours',
            'compose' => 'one simple, witty object in the centre with a plain background.'],
        'band' => ['label' => 'Pita tengah', 'hint' => 'Judul di pita, gambar penuh', 'for' => ['nonfiction', 'fiction'], 'ratio' => '2:3',
            'medium' => 'richly textured editorial photograph with strong colour',
            'compose' => 'interest in the top third and the bottom third; the middle band calm, it will be covered.'],
        'portrait' => ['label' => 'Potret dekat', 'hint' => 'Wajah tokoh, judul besar', 'for' => ['fiction', 'nonfiction'], 'ratio' => '2:3',
            'medium' => 'expressive painterly portrait with visible brushstrokes and atmospheric light',
            'compose' => 'a close view of one invented person, or the face of the subject, filling the upper two thirds; the bottom third soft and dark.'],
        'cozy' => ['label' => 'Misteri santai', 'hint' => 'Papan judul di suasana ceria', 'for' => ['fiction'], 'ratio' => '2:3',
            'medium' => 'bright, detailed cosy illustration with warm light and a hint of mischief',
            'compose' => 'an inviting street, shop or room with one curious clue and perhaps an animal; plain sky or wall in the top quarter.'],
        'hero' => ['label' => 'Tokoh raksasa', 'hint' => 'Judul melengkung untuk anak', 'for' => ['kids'], 'ratio' => '4:5',
            'medium' => 'warm hand-painted picture-book art with soft texture',
            'compose' => 'one huge lovable character in the centre, looking at the reader; simple background, the top third quiet.'],
        'blocks' => ['label' => 'Blok warna', 'hint' => 'Kotak tegas buku bisnis', 'for' => ['nonfiction'], 'ratio' => '1:1',
            'medium' => 'graphic modernist illustration with geometric shapes and grain',
            'compose' => 'one bold symbol in the centre, large and simple.'],
    ];

    /** @return string[] cover styles that suit a kind of book */
    public static function coverStylesFor(string $type): array
    {
        $group = $type === 'kids_story' ? 'kids' : self::type($type)['main'];

        return array_keys(array_filter(self::COVER_STYLES, fn ($s) => in_array($group, $s['for'], true)));
    }

    private const LABELS = [
        'en' => [
            'chapter' => 'Chapter', 'contents' => 'Contents', 'introduction' => 'Introduction', 'conclusion' => 'Conclusion',
            'glossary' => 'Glossary', 'references' => 'References', 'about' => 'About the Author', 'copyright' => 'Copyright',
            'by' => 'by', 'source' => 'Source', 'example' => 'Example figures, for illustration only', 'belongs' => 'This book belongs to',
            'tip' => 'Tip', 'note' => 'Note', 'warning' => 'Watch out', 'exercise' => 'Try it yourself', 'summary' => 'In short',
            'accessed' => 'accessed', 'end' => 'The End', 'cover' => 'Cover', 'title_page' => 'Title Page', 'dedication' => 'Dedication',
            'rights' => 'All rights reserved. No part of this book may be reproduced, stored or shared in any form without written permission from the author, except for brief quotations in a review.',
            'fiction' => 'This is a work of fiction. Names, characters, places and events come from the imagination or are used fictitiously. Any resemblance to real people, living or dead, or to real events is coincidental.',
            'retelling' => 'This is an original retelling of a traditional story in the public domain. The wording and all new elements are the author\'s own.',
            'advice' => 'This book gives general information. It is not medical, legal, financial or other professional advice. Check important decisions with a qualified professional. Web sources were checked when the book was written and may have changed.',
            'ai' => 'Text and images were created with the help of AI tools.',
            'edition' => 'First digital edition',
        ],
        'id' => [
            'chapter' => 'Bab', 'contents' => 'Daftar Isi', 'introduction' => 'Pendahuluan', 'conclusion' => 'Penutup',
            'glossary' => 'Glosarium', 'references' => 'Daftar Pustaka', 'about' => 'Tentang Penulis', 'copyright' => 'Hak Cipta',
            'by' => 'oleh', 'source' => 'Sumber', 'example' => 'Angka contoh, hanya untuk ilustrasi', 'belongs' => 'Buku ini milik',
            'tip' => 'Tips', 'note' => 'Catatan', 'warning' => 'Perhatikan', 'exercise' => 'Coba sendiri', 'summary' => 'Ringkasnya',
            'accessed' => 'diakses', 'end' => 'Tamat', 'cover' => 'Sampul', 'title_page' => 'Halaman Judul', 'dedication' => 'Persembahan',
            'rights' => 'Hak cipta dilindungi undang-undang. Dilarang memperbanyak, menyimpan, atau menyebarkan isi buku ini dalam bentuk apa pun tanpa izin tertulis dari penulis, kecuali kutipan singkat untuk ulasan.',
            'fiction' => 'Buku ini adalah karya fiksi. Nama, tokoh, tempat, dan peristiwa merupakan hasil imajinasi atau digunakan secara fiktif. Kesamaan dengan orang atau kejadian nyata hanyalah kebetulan.',
            'retelling' => 'Buku ini adalah penceritaan ulang orisinal dari kisah tradisional yang berada di ranah publik. Seluruh kalimat dan unsur baru merupakan karya penulis.',
            'advice' => 'Buku ini berisi informasi umum dan bukan nasihat medis, hukum, keuangan, atau nasihat profesional lainnya. Konsultasikan keputusan penting dengan tenaga ahli. Sumber web diperiksa saat buku ditulis dan dapat berubah.',
            'ai' => 'Teks dan gambar dibuat dengan bantuan alat AI.',
            'edition' => 'Edisi digital pertama',
        ],
    ];

    public static function type(string $key): array
    {
        return (self::TYPES[$key] ?? self::TYPES['novel'])
            + ['research' => false, 'open' => false, 'close' => false, 'glossary' => false];
    }

    public static function typesFor(string $main): array
    {
        return array_filter(self::TYPES, fn ($t) => $t['main'] === $main);
    }

    public static function label(string $language, string $key): string
    {
        return self::LABELS[$language][$key] ?? self::LABELS['en'][$key] ?? $key;
    }

    public static function defaultDesign(string $type): array
    {
        $t = self::type($type);

        return [
            'font' => $t['fonts'][0],
            'trim' => $t['trim'],
            'text_size' => 'normal',
            'illustrations' => $t['illustrations'],
            'illustration_style' => 'auto',
            'cover_style' => 'auto',
        ];
    }

    /** @return array<string,string> */
    public static function options(array $list): array
    {
        return array_map(fn ($v) => is_array($v) ? $v['label'] : $v, $list);
    }

    public static function fontFile(string $name): string
    {
        return resource_path("fonts/books/{$name}.ttf");
    }
}
