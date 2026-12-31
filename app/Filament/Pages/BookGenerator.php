<?php

namespace App\Filament\Pages;

use App\Jobs\SuggestBookTopicsJob;
use App\Models\Author;
use App\Models\BookCoverStyle;
use App\Models\BookIdea;
use App\Models\BookProject;
use App\Models\PenName;
use App\Services\BookGeneratorService;
use App\Services\BookHistoryService;
use App\Support\ApiKeys;
use App\Support\BookCatalog;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;

class BookGenerator extends Page
{
    /** Zona waktu pemilik toko. */
    public const TIMEZONE = 'Asia/Jakarta';

    private const LIBRARY_PAGE = 9;

    protected static ?string $navigationIcon = 'heroicon-o-book-open';

    protected static ?string $navigationGroup = 'Katalog';

    protected static ?string $navigationLabel = 'Book Generator';

    protected static ?string $title = 'Book Generator';

    protected static ?int $navigationSort = 2;

    protected static string $view = 'filament.pages.book-generator';

    public string $main = '';

    public string $type = '';

    public string $topic = '';

    public string $title_text = '';

    public string $dedication = '';

    public string $pen_name_id = '';

    public string $new_pen_name = '';

    public string $language = 'id';

    public string $word_target = 'micro';

    public string $font = '';

    public string $trim = '';

    public string $text_size = 'normal';

    public string $illustrations = 'none';

    public string $illustration_style = 'auto';

    public string $cover_style = 'auto';

    public string $price = '49000';

    public string $publish_mode = 'draft';

    public string $publish_at = '';

    public array $ideas = [];

    #[Locked]
    public ?string $ideasKey = null;

    #[Locked]
    public int $ideasSince = 0;

    /** The library idea this book is based on. */
    #[Locked]
    public ?int $ideaId = null;

    public bool $libraryOpen = false;

    public string $libraryType = '';

    public string $librarySearch = '';

    #[Locked]
    public int $libraryLimit = self::LIBRARY_PAGE;

    public function mount(): void
    {
        Author::house(); // buku buatan generator selalu dijual akun admin
    }

    /** Ideas on a page that was opened before the library existed are saved with its next click. */
    public function hydrate(): void
    {
        if ($this->type && $this->ideas && ! isset($this->ideas[0]['id'])) {
            $this->ideas = BookIdea::remember($this->ideas, $this->type, $this->language);
        }
    }

    public function getSubheading(): ?string
    {
        return 'Buat buku lengkap (PDF & EPUB) dengan bantuan AI';
    }

    protected function getViewData(): array
    {
        return [
            'types' => $this->main ? BookCatalog::typesFor($this->main) : [],
            'fonts' => $this->type ? array_intersect_key(BookCatalog::FONTS, array_flip(BookCatalog::type($this->type)['fonts'])) : [],
            'seller' => $seller = Author::house(),
            'penNames' => PenName::where('author_id', $seller->id)->orderByDesc('is_default')->orderBy('name')->pluck('name', 'id'),
            'missing' => array_filter(['anthropic' => ! ApiKeys::get('anthropic'), 'kie' => ! ApiKeys::get('kie')]),
            'ideaTypes' => BookIdea::selectRaw('content_type, count(*) as n')->groupBy('content_type')->pluck('n', 'content_type'),
            'library' => $this->libraryOpen ? $this->libraryIdeas() : collect(),
            'savedCovers' => BookCoverStyle::latest('id')->get(),
            'projects' => BookProject::with('chapters')->latest('id')->limit(12)->get(),
        ];
    }

    public function chooseMain(string $main): void
    {
        abort_unless(isset(BookCatalog::MAIN[$main]), 422);
        if ($this->main !== $main) {
            $this->main = $main;
            $this->type = '';
            $this->ideas = [];
        }
    }

    public function chooseType(string $type): void
    {
        abort_unless(isset(BookCatalog::typesFor($this->main)[$type]), 422);
        if ($this->type === $type) {
            return;
        }
        $this->type = $type;
        $this->ideas = [];
        $this->libraryType = $type;
        // Fonts, page size and pictures that suit this kind of book
        $design = BookCatalog::defaultDesign($type);
        $this->font = $design['font'];
        $this->trim = $design['trim'];
        $this->illustrations = $design['illustrations'];
        $this->illustration_style = $design['illustration_style'];
    }

    /** Simpan nama sampul supaya bisa dipilih lagi, tanpa harus membuat buku dulu. */
    public function savePenName(): void
    {
        $this->new_pen_name = trim($this->new_pen_name);
        $this->validate(['new_pen_name' => 'required|string|max:100'], ['new_pen_name.required' => 'Ketik nama pena baru.']);
        $pen = PenName::firstOrCreate(['author_id' => Author::house()->id, 'name' => $this->new_pen_name]);
        $this->pen_name_id = (string) $pen->id;
        $this->new_pen_name = '';
        Notification::make()->title("Nama sampul \"{$pen->name}\" tersimpan")->success()->send();
    }

    public function deleteCoverStyle(int $id): void
    {
        if ($style = BookCoverStyle::find($id)) {
            Storage::disk('public')->delete($style->preview());
            if ($this->cover_style === $style->key()) {
                $this->cover_style = 'auto';
            }
            $style->delete();
        }
    }

    // ── Topic ideas ─────────────────────────────────────────────────────

    public function suggestTopics(): void
    {
        if ($this->ideasKey) {
            return; // one paid search at a time
        }
        $this->validate(['type' => ['required', Rule::in(array_keys(BookCatalog::TYPES))]], ['type.required' => 'Pilih kategori dan jenis konten dulu.']);
        if (! ApiKeys::get('anthropic')) {
            Notification::make()->title('API key Anthropic belum diisi')->body('Isi di Site Settings.')->danger()->send();

            return;
        }

        $this->ideas = [];
        $this->ideasKey = 'book-ideas:'.Str::uuid();
        $this->ideasSince = time();
        SuggestBookTopicsJob::dispatch($this->ideasKey, $this->type, $this->language, Str::limit(trim($this->topic), 1000, ''));
    }

    public function pollIdeas(): void
    {
        if (! $this->ideasKey) {
            return;
        }
        $result = Cache::pull($this->ideasKey);
        if (! $result && time() - $this->ideasSince > 660) {
            $result = ['error' => 'Tidak ada jawaban. Pastikan queue worker berjalan, lalu coba lagi.'];
        }
        if (! $result) {
            return;
        }
        $this->ideasKey = null;
        $this->ideas = $result['ideas'] ?? [];
        if (isset($result['error']) || ! $this->ideas) {
            Notification::make()->title('Belum ada ide topik')->body($result['error'] ?? 'Coba lagi.')->danger()->persistent()->send();
        }
    }

    public function useIdea(int $i): void
    {
        if ($idea = $this->ideas[$i] ?? null) {
            $this->topic = Str::limit($idea['idea'], 5000, '');
            $this->title_text = Str::limit($idea['title'], 200, '');
            $this->ideaId = $idea['id'] ?? null;
            $this->resetErrorBag('topic');
        }
    }

    // ── Ideas Library: saved ideas cost nothing to use again ────────────

    /** One more than shown, so the page knows whether there are others. */
    private function libraryIdeas()
    {
        $search = '%'.addcslashes(Str::limit(trim($this->librarySearch), 100, ''), '%_\\').'%';

        return BookIdea::query()
            ->when($this->libraryType !== '', fn ($q) => $q->where('content_type', $this->libraryType))
            ->when($search !== '%%', fn ($q) => $q->whereAny(['title', 'idea', 'audience', 'why'], 'like', $search))
            ->latest('id')->limit($this->libraryLimit + 1)->get();
    }

    public function updatedLibraryType(): void
    {
        $this->libraryLimit = self::LIBRARY_PAGE;
    }

    public function updatedLibrarySearch(): void
    {
        $this->libraryLimit = self::LIBRARY_PAGE;
    }

    public function moreIdeas(): void
    {
        $this->libraryLimit += self::LIBRARY_PAGE;
    }

    public function useSavedIdea(int $id): void
    {
        $idea = BookIdea::find($id);
        if (! $idea || ! isset(BookCatalog::TYPES[$idea->content_type])) {
            return;
        }
        // Keeps the design choices when the content type stays the same
        $this->chooseMain($idea->type()['main']);
        $this->chooseType($idea->content_type);
        $this->language = $idea->language;
        $this->topic = Str::limit($idea->idea, 5000, '');
        $this->title_text = Str::limit($idea->title, 200, '');
        $this->ideaId = $idea->id;
        $this->resetErrorBag();
        Notification::make()->title('Ide sudah diisikan')->body('Kategori, topik, judul, dan bahasa sudah terisi. Silakan ubah sesuka Anda.')->success()->send();
        $this->js("document.getElementById('s3').scrollIntoView({behavior:'smooth'})");
    }

    public function deleteIdea(int $id): void
    {
        BookIdea::whereKey($id)->delete();
    }

    // ── Start ───────────────────────────────────────────────────────────

    public function clearAll(): void
    {
        $this->reset();
        $this->resetErrorBag();
        $this->mount();
    }

    public function generate(BookGeneratorService $books): void
    {
        $seller = Author::house();
        $data = $this->validate([
            'main' => ['required', Rule::in(array_keys(BookCatalog::MAIN))],
            'type' => ['required', Rule::in(array_keys($this->main ? BookCatalog::typesFor($this->main) : []))],
            'topic' => 'required|string|min:15|max:5000',
            'title_text' => 'nullable|string|max:200',
            'dedication' => 'nullable|string|max:300',
            'pen_name_id' => ['nullable', Rule::when($this->pen_name_id !== 'new', [Rule::exists('pen_names', 'id')->where('author_id', $seller->id)])],
            'new_pen_name' => ['nullable', 'string', 'max:100', Rule::requiredIf($this->pen_name_id === 'new')],
            'language' => Rule::in(array_keys(BookCatalog::LANGUAGES)),
            'word_target' => Rule::in(array_keys(BookCatalog::LENGTHS)),
            'font' => ['required', Rule::in(BookCatalog::type($this->type)['fonts'])],
            'trim' => ['required', Rule::in(array_keys(BookCatalog::TRIMS))],
            'text_size' => Rule::in(array_keys(BookCatalog::TEXT_SIZES)),
            'illustrations' => Rule::in(array_keys(BookCatalog::ILLUSTRATIONS)),
            'illustration_style' => Rule::in(array_keys(BookCatalog::ILLUSTRATION_STYLES)),
            'cover_style' => Rule::in(['auto', ...array_keys(BookCatalog::COVER_STYLES), ...array_keys(BookCoverStyle::options())]),
            'price' => 'required|integer|min:15000|max:500000',
            'publish_mode' => 'in:draft,publish,schedule',
            'publish_at' => ['nullable', 'date', Rule::requiredIf($this->publish_mode === 'schedule')],
        ], [
            'main.required' => 'Pilih Fiksi atau Non-Fiksi.',
            'type.required' => 'Pilih jenis konten.',
            'topic.required' => 'Tulis topiknya, atau pilih salah satu ide AI.',
            'topic.min' => 'Ceritakan topiknya sedikit lebih panjang.',
            'new_pen_name.required' => 'Ketik nama pena baru.',
            'publish_at.required' => 'Pilih kapan buku terbit.',
        ]);

        $at = null;
        if ($data['publish_mode'] === 'schedule') {
            $at = Carbon::parse($data['publish_at'], self::TIMEZONE)->setTimezone(config('app.timezone'));
            if ($at->isPast()) {
                $this->addError('publish_at', 'Waktu itu sudah lewat.');

                return;
            }
            if ($at->gt(now()->addYears(2))) {
                $this->addError('publish_at', 'Pilih waktu dalam dua tahun ke depan.');

                return;
            }
        }
        if (! ApiKeys::get('anthropic')) {
            Notification::make()->title('API key Anthropic belum diisi')->body('Isi di Site Settings.')->danger()->send();

            return;
        }

        $pen = $data['pen_name_id'] ?: null;
        if ($pen === 'new') {
            $pen = PenName::firstOrCreate(['author_id' => $seller->id, 'name' => trim($data['new_pen_name'])])->id;
        }

        $project = BookProject::create([
            'user_id' => auth()->id(),
            'author_id' => $seller->id,
            'pen_name_id' => $pen,
            'main_category' => $data['main'],
            'content_type' => $data['type'],
            'topic' => trim($data['topic']),
            'word_target' => $data['word_target'],
            'language' => $data['language'],
            'title' => trim($data['title_text']) ?: null,
            'dedication' => trim($data['dedication']) ?: null,
            'design' => [
                'font' => $data['font'], 'trim' => $data['trim'], 'text_size' => $data['text_size'],
                'illustrations' => $data['illustrations'], 'illustration_style' => $data['illustration_style'],
                'cover_style' => $data['cover_style'],
            ],
            'price' => (int) $data['price'],
            'publish_mode' => $data['publish_mode'],
            'publish_at' => $at,
        ]);
        if ($project->title && $old = app(BookHistoryService::class)->titleTaken($project->title, $project)) {
            Notification::make()->title('Judul ini sudah dipakai')->body("\"{$old}\" sudah ada, jadi AI memberi judul baru.")->info()->persistent()->send();
        }
        $books->start($project);
        BookIdea::whereKey($this->ideaId)->update(['used_at' => now()]);

        $this->redirect(BookProjectView::getUrl(['record' => $project->id]));
    }
}
