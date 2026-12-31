<?php

namespace App\Services;

use App\Models\BookProject;
use App\Support\BookCatalog;
use App\Support\BookDocument;
use App\Support\BookMarkup;
use RuntimeException;
use ZipArchive;

/**
 * The same book as reflowable EPUB 3: text follows the reader's screen and font
 * size, pictures never exceed the screen, wide tables become cards.
 */
class BookEpubBuilder
{
    /** Marks an entry that is copied from disk instead of written from a string. */
    private const FILE = "\0file:";

    private BookProject $p;

    private BookDocument $doc;

    /** @var array<string,array{0:string,1:string}> name => [media type, content or FILE.path] */
    private array $files = [];

    /** @var array<int,array{0:string,1:string}> [file, title] in the navigation */
    private array $nav = [];

    /** @var string[] reading order */
    private array $spine = [];

    public function __construct(private BookArtService $art) {}

    public function build(BookDocument $doc, string $file): void
    {
        $this->doc = $doc;
        $this->p = $p = $doc->project;
        $this->files = $this->nav = $this->spine = [];
        $l = fn ($k) => $p->label($k);
        $e = fn ($s) => $this->e($s);

        $this->files['images/cover.jpg'] = ['image/jpeg', self::FILE.$p->path('cover.jpg')];
        $this->files['style.css'] = ['text/css', $this->css()];

        $this->add('cover', $l('cover'), '<section class="cover" epub:type="cover"><img src="images/cover.jpg" alt="'.$e($p->displayTitle()).'"/></section>');
        $subtitle = $p->subtitle();
        $this->add('title', $l('title_page'), '<section class="title" epub:type="titlepage"><h1>'.$e($p->displayTitle()).'</h1>'
            .$this->ornament().($subtitle !== '' ? '<p class="subtitle">'.$e($subtitle).'</p>' : '').'<p class="author">'.$e($p->authorName()).'</p></section>');
        $this->add('copyright', $l('copyright'), '<section class="copyright" epub:type="copyright-page"><p>'.implode('</p><p>', array_map($e, $doc->copyright())).'</p></section>', false);
        if (trim((string) $p->dedication) !== '') {
            $this->add('dedication', $l('dedication'), '<section class="dedication" epub:type="dedication"><p>'.$e($p->dedication).'</p></section>', false);
        }
        $this->spine[] = 'nav.xhtml';

        foreach ($doc->sections as $s) {
            $this->section($s);
        }
        $this->backMatter();

        $this->files['nav.xhtml'] = ['application/xhtml+xml', $this->navigation()];
        $this->files['toc.ncx'] = ['application/x-dtbncx+xml', $this->ncx()];
        $this->write($file);
    }

    private function section(array $s): void
    {
        $body = '';
        if ($s['art']) {
            $name = "images/art-{$s['position']}.jpg";
            $this->files[$name] = ['image/jpeg', $this->smaller($s['art'])];
            $body .= '<figure class="art"><img src="'.$name.'" alt="'.$this->e($s['title']).'"/></figure>';
        }
        if ($s['label'] !== '' && mb_strtolower($s['label']) !== mb_strtolower($s['title'])) {
            $body .= '<p class="label">'.$this->e($s['label']).'</p>';
        }
        $body .= '<h1>'.$this->e($s['title']).'</h1>'.$this->ornament().$this->blocks($s['blocks']);
        if ($this->p->isFiction() && $s === end($this->doc->sections)) {
            $body .= '<p class="end">'.$this->e($this->p->label('end')).'</p>';
        }
        $type = $s['kind'] === 'chapter' ? 'chapter' : $s['kind'];
        $this->add($s['id'], $this->doc->entry($s), "<section class=\"chapter\" epub:type=\"{$type}\">{$body}</section>");
    }

    private function backMatter(): void
    {
        $l = fn ($k) => $this->p->label($k);
        if ($terms = $this->doc->glossary()) {
            $items = '';
            foreach ($terms as $t) {
                $items .= '<dt>'.$this->e(BookMarkup::strip($t['term'])).'</dt><dd>'.$this->inline(BookMarkup::typography($t['meaning'])).'</dd>';
            }
            $this->add('glossary', $l('glossary'), '<section class="chapter" epub:type="glossary"><h1>'.$this->e($l('glossary'))."</h1><dl>{$items}</dl></section>");
        }
        if ($this->doc->references) {
            $items = '';
            foreach ($this->doc->references as $n => $r) {
                $items .= "<li id=\"ref-{$n}\">".$this->e($r['text']).'. <a href="'.$this->e($r['url']).'">'.$this->e($r['url']).'</a></li>';
            }
            $this->add('references', $l('references'), '<section class="chapter" epub:type="bibliography"><h1>'.$this->e($l('references'))."</h1><ol class=\"refs\">{$items}</ol></section>");
        }
        if ($this->doc->bio() !== '') {
            $paras = implode('', array_map(fn ($t) => '<p>'.$this->e(BookMarkup::typography(trim($t))).'</p>', preg_split('/\n\s*\n/', $this->doc->bio())));
            $this->add('about', $l('about'), '<section class="chapter"><h1>'.$this->e($l('about')).'</h1><p><b>'.$this->e($this->p->authorName())."</b></p>{$paras}</section>");
        }
    }

    // ── Blocks ──────────────────────────────────────────────────────────

    private function blocks(array $blocks): string
    {
        $out = '';
        $first = true;
        foreach ($blocks as $b) {
            $out .= match ($b['type']) {
                'p' => ($first ? '<p class="first">' : '<p>').$this->inline($b['text']).'</p>',
                'h' => $b['level'] === 2 ? '<h2>'.$this->inline($b['text']).'</h2>' : '<h3>'.$this->inline($b['text']).'</h3>',
                'list' => ($b['ordered'] ? '<ol>' : '<ul>').implode('', array_map(fn ($i) => '<li>'.$this->inline($i).'</li>', $b['items'])).($b['ordered'] ? '</ol>' : '</ul>'),
                'quote' => '<blockquote><p>'.$this->inline($b['text']).'</p></blockquote>',
                'break' => $this->ornament(),
                'box' => '<aside class="box"><p class="boxhead">'.$this->e($this->p->label($b['kind'])).'</p>'.$this->blocks($b['blocks']).'</aside>',
                'table' => $this->table($b),
                'chart' => $this->chart($b),
                default => '',
            };
            $first = $b['type'] !== 'p';
        }

        return $out."\n";
    }

    private function table(array $b): string
    {
        $title = $b['title'] !== '' ? '<p class="caption">'.$this->inline($b['title']).'</p>' : '';
        $out = '';
        // On a phone more than three columns are too narrow to read
        if ($b['cards'] || count($b['columns']) > 3) {
            foreach ($b['rows'] as $r) {
                $out .= '<div class="card"><p class="cardhead">'.$this->inline($r[0]).'</p>';
                foreach (array_slice($r, 1, null, true) as $c => $t) {
                    $out .= $t === '' ? '' : '<p><b>'.$this->inline($b['columns'][$c]).':</b> '.$this->inline($t).'</p>';
                }
                $out .= '</div>';
            }
        } else {
            $cells = fn ($row, $tag) => '<tr>'.implode('', array_map(fn ($t) => "<{$tag}>".$this->inline($t)."</{$tag}>", $row)).'</tr>';
            $out = '<table><thead>'.$cells($b['columns'], 'th').'</thead><tbody>'.implode('', array_map(fn ($r) => $cells($r, 'td'), $b['rows'])).'</tbody></table>';
        }

        return '<div class="figure">'.$title.$out.$this->source($b).'</div>';
    }

    private function chart(array $b): string
    {
        $key = md5(json_encode($b));
        $name = "images/chart-{$key}.png";
        [$path] = $this->art->chart($this->p, $b, $this->p->path("chart-{$key}.png"));
        $this->files[$name] = ['image/png', self::FILE.$path];
        // Screen readers get the figures in words
        $alt = $b['title'].': '.implode('; ', array_map(fn ($i) => $i['label'].' '.$i['value'].($b['unit'] !== '' ? ' '.$b['unit'] : ''), $b['items']));

        return '<figure class="figure">'.($b['title'] !== '' ? '<p class="caption">'.$this->inline($b['title']).'</p>' : '')
            .'<img src="'.$name.'" alt="'.$this->e($alt).'"/>'.$this->source($b).'</figure>';
    }

    private function source(array $b): string
    {
        return '<p class="source">'.$this->inline($this->doc->sourceLine($b['source'])).'</p>';
    }

    private function inline(string $text): string
    {
        return preg_replace_callback('/\[(\d+)\]/', fn ($m) => isset($this->doc->references[(int) $m[1]])
            ? "<a class=\"ref\" href=\"references.xhtml#ref-{$m[1]}\">[{$m[1]}]</a>" : $m[0], BookMarkup::html($text));
    }

    private function ornament(): string
    {
        return '<p class="ornament">◆</p>';
    }

    // ── Package ─────────────────────────────────────────────────────────

    private function add(string $id, string $title, string $body, bool $inNav = true): void
    {
        $this->files["{$id}.xhtml"] = ['application/xhtml+xml', $this->page($title, $body)];
        $this->spine[] = "{$id}.xhtml";
        if ($inNav) {
            $this->nav[] = ["{$id}.xhtml", $title];
        }
    }

    private function page(string $title, string $body): string
    {
        $lang = $this->p->language;

        return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<!DOCTYPE html>\n<html xmlns=\"http://www.w3.org/1999/xhtml\" xmlns:epub=\"http://www.idpf.org/2007/ops\" lang=\"{$lang}\" xml:lang=\"{$lang}\">\n"
            .'<head><meta charset="UTF-8"/><title>'.$this->e($title)."</title><link rel=\"stylesheet\" type=\"text/css\" href=\"style.css\"/></head>\n<body>{$body}</body>\n</html>";
    }

    private function navigation(): string
    {
        $title = $this->p->label('contents');
        $items = implode('', array_map(fn ($n) => "<li><a href=\"{$n[0]}\">".$this->e($n[1]).'</a></li>', $this->nav));
        $start = 'part-'.$this->doc->sections[0]['position'].'.xhtml';

        return $this->page($title, '<nav epub:type="toc" id="toc" class="toc"><h1>'.$this->e($title)."</h1><ol>{$items}</ol></nav>"
            ."<nav epub:type=\"landmarks\" hidden=\"hidden\"><ol><li><a epub:type=\"cover\" href=\"cover.xhtml\">".$this->e($this->p->label('cover')).'</a></li>'
            .'<li><a epub:type="toc" href="nav.xhtml">'.$this->e($title)."</a></li><li><a epub:type=\"bodymatter\" href=\"{$start}\">".$this->e($this->doc->sections[0]['title']).'</a></li></ol></nav>');
    }

    private function ncx(): string
    {
        $points = '';
        foreach ($this->nav as $i => [$file, $title]) {
            $n = $i + 1;
            $points .= "<navPoint id=\"n{$n}\" playOrder=\"{$n}\"><navLabel><text>".$this->e($title)."</text></navLabel><content src=\"{$file}\"/></navPoint>";
        }

        return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<ncx xmlns=\"http://www.daisy.org/z3986/2005/ncx/\" version=\"2005-1\"><head><meta name=\"dtb:uid\" content=\"{$this->uid()}\"/></head>"
            .'<docTitle><text>'.$this->e($this->p->displayTitle())."</text></docTitle><navMap>{$points}</navMap></ncx>";
    }

    private function opf(): string
    {
        $p = $this->p;
        $manifest = '';
        foreach ($this->files as $name => [$type]) {
            $extra = match ($name) {
                'nav.xhtml' => ' properties="nav"', 'images/cover.jpg' => ' properties="cover-image"', default => ''
            };
            $manifest .= '<item id="'.$this->id($name)."\" href=\"{$name}\" media-type=\"{$type}\"{$extra}/>\n";
        }
        $spine = implode('', array_map(fn ($f) => '<itemref idref="'.$this->id($f).'"/>', $this->spine));
        $subjects = implode('', array_map(fn ($t) => '<dc:subject>'.$this->e($t).'</dc:subject>', $p->metadata['tags'] ?? []));

        return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<package xmlns=\"http://www.idpf.org/2007/opf\" version=\"3.0\" unique-identifier=\"uid\" xml:lang=\"{$p->language}\">\n"
            ."<metadata xmlns:dc=\"http://purl.org/dc/elements/1.1/\"><dc:identifier id=\"uid\">{$this->uid()}</dc:identifier><dc:title>".$this->e($p->fullTitle()).'</dc:title>'
            .'<dc:creator>'.$this->e($p->authorName())."</dc:creator><dc:language>{$p->language}</dc:language><dc:date>".date('Y-m-d').'</dc:date>'
            .'<dc:description>'.$this->e($p->metadata['description'] ?? '')."</dc:description>{$subjects}"
            .'<meta property="dcterms:modified">'.gmdate('Y-m-d\TH:i:s\Z').'</meta><meta name="cover" content="'.$this->id('images/cover.jpg')."\"/></metadata>\n"
            ."<manifest>\n{$manifest}</manifest>\n<spine toc=\"".$this->id('toc.ncx')."\">{$spine}</spine>\n</package>";
    }

    private function uid(): string
    {
        // Stable per project, so a rebuilt file counts as the same book
        $h = md5('bukudigi-project-'.$this->p->id.'-'.$this->p->created_at);

        return sprintf('urn:uuid:%s-%s-4%s-a%s-%s', substr($h, 0, 8), substr($h, 8, 4), substr($h, 13, 3), substr($h, 17, 3), substr($h, 20, 12));
    }

    private function id(string $name): string
    {
        return 'f-'.preg_replace('/[^a-z0-9]+/i', '-', $name);
    }

    private function css(): string
    {
        $font = BookCatalog::FONTS[$this->p->design['font']];
        $primary = BookArtService::deep($this->p->plan['palette']['primary']);
        $accent = $this->p->plan['palette']['accent'];
        $faces = '';
        $face = function (string $family, string $name, string $weight, string $style) use (&$faces) {
            $path = BookCatalog::fontFile($name);
            if (is_file($path)) {
                $this->files["fonts/{$name}.ttf"] = ['font/ttf', self::FILE.$path];
                $faces .= "@font-face{font-family:\"{$family}\";font-weight:{$weight};font-style:{$style};src:url(fonts/{$name}.ttf)}\n";
            }
        };
        $face('Body', $font['body'], 'normal', 'normal');
        $face('Body', $font['body'].'-b', 'bold', 'normal');
        $face('Body', $font['body'].'-i', 'normal', 'italic');
        $face('Head', $font['heading'], 'normal', 'normal');

        $fiction = $this->p->isFiction() && ! $this->p->isKids();
        $size = $this->p->isKids() ? '1.2em' : ($this->p->design['text_size'] === 'large' ? '1.12em' : '1em');
        $para = $fiction
            ? "p{margin:0;text-indent:1.3em;text-align:justify;-webkit-hyphens:auto;hyphens:auto}\np.first{text-indent:0}"
            : 'p{margin:0 0 .8em;text-indent:0;text-align:left}';

        // No fixed text colours or page background on body text: night mode must keep working
        return $faces.<<<CSS
        body{font-family:"Body",{$font['css']};font-size:{$size};line-height:1.55;margin:0 4%;widows:2;orphans:2}
        {$para}
        h1,h2,h3{font-family:"Head",{$font['css']};font-weight:normal;line-height:1.25;text-align:left;text-indent:0;page-break-after:avoid;break-after:avoid;-webkit-hyphens:none;hyphens:none}
        h1{font-size:1.8em;text-align:center;margin:.4em 0 .5em}
        h2{font-size:1.35em;margin:1.5em 0 .5em}
        h3{font-size:1.12em;margin:1.2em 0 .4em}
        img{max-width:100%;height:auto}
        section.cover{margin:0 -4%;text-align:center}
        section.cover img{max-height:98vh}
        section.title{text-align:center;padding-top:18%}
        section.title p,p.label,p.end,p.ornament,section.dedication p{text-align:center;text-indent:0}
        p.subtitle{font-style:italic;margin:.8em 0 3em}
        p.author{font-weight:bold;font-size:1.15em}
        p.label{font-weight:bold;font-size:.8em;letter-spacing:.14em;text-transform:uppercase;margin:2.2em 0 0}
        p.ornament{color:{$accent};margin:.7em 0 1.2em}
        p.end{font-family:"Head",{$font['css']};font-size:1.2em;margin:2em 0}
        section.copyright p{font-size:.85em;text-align:left;text-indent:0;margin:0 0 .9em}
        section.dedication{padding-top:30%;font-style:italic}
        figure{margin:1.2em 0;text-align:center}
        figure.art img{border-radius:.5em}
        ul,ol{margin:.4em 0 1em;padding-left:1.4em}
        li{margin:0 0 .4em}
        blockquote{margin:1em 0 1em .4em;padding-left:.9em;border-left:.2em solid {$accent};font-style:italic}
        aside.box,div.card{border:1px solid {$accent};border-left:.35em solid {$accent};border-radius:.3em;padding:.8em 1em .2em;margin:1.2em 0;page-break-inside:avoid;break-inside:avoid}
        aside.box p,div.card p,p.caption,p.source{text-indent:0;text-align:left;margin:0 0 .6em}
        p.boxhead{font-weight:bold;font-size:.85em;letter-spacing:.06em;text-transform:uppercase}
        p.cardhead,p.caption{font-weight:bold}
        p.source{font-size:.78em;font-style:italic;margin-top:.5em}
        div.figure,figure.figure{margin:1.4em 0}
        figure.figure img{background:#fff;padding:.4em;box-sizing:border-box}
        table{width:100%;border-collapse:collapse;font-size:.9em}
        th{background:{$primary};color:#fff;text-align:left}
        th,td{padding:.45em .5em;border-bottom:1px solid #bbb;vertical-align:top;overflow-wrap:break-word}
        dt{font-weight:bold;margin-top:.8em}
        dd{margin:0}
        a.ref{text-decoration:none;font-size:.85em}
        ol.refs li{overflow-wrap:anywhere;font-size:.92em}
        nav.toc ol{list-style:none;padding:0}
        nav.toc li{margin:0 0 .7em}
        CSS;
    }

    /** Screens do not need print resolution; this keeps the download small. */
    private function smaller(string $path): string
    {
        $im = imagescale(imagecreatefromjpeg($path), 1400);
        ob_start();
        imagejpeg($im, null, 84);

        return ob_get_clean();
    }

    private function write(string $file): void
    {
        @unlink($file);
        $zip = new ZipArchive;
        if ($zip->open($file, ZipArchive::CREATE) !== true) {
            throw new RuntimeException('The EPUB file could not be created.');
        }
        // Readers recognise an EPUB by this entry: first in the file and not compressed
        $zip->addFromString('mimetype', 'application/epub+zip');
        $zip->setCompressionName('mimetype', ZipArchive::CM_STORE);
        $zip->addFromString('META-INF/container.xml', '<?xml version="1.0" encoding="UTF-8"?><container version="1.0" xmlns="urn:oasis:names:tc:opendocument:xmlns:container"><rootfiles><rootfile full-path="OEBPS/content.opf" media-type="application/oebps-package+xml"/></rootfiles></container>');
        $zip->addFromString('OEBPS/content.opf', $this->opf());
        foreach ($this->files as $name => [, $content]) {
            str_starts_with($content, self::FILE)
                ? $zip->addFile(substr($content, strlen(self::FILE)), "OEBPS/{$name}")
                : $zip->addFromString("OEBPS/{$name}", $content);
        }
        if (! $zip->close()) {
            throw new RuntimeException('The EPUB file could not be written.');
        }
    }

    private function e(?string $s): string
    {
        return htmlspecialchars((string) $s, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
