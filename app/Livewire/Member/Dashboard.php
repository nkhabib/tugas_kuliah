<?php

namespace App\Livewire\Member;

use App\Enums\SocialProvider;
use App\Livewire\Concerns\HandlesActionErrors;
use App\Models\Member;
use App\Services\MemberAuth\MemberAuthContract;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.member')]
#[Title('Dashboard Member')]
class Dashboard extends Component
{
    use HandlesActionErrors;

    public string $activeTab = 'overview';

    /** @var array<int, string> */
    public array $selectedTopics = ['teknologi', 'ai', 'pemrograman', 'produktivitas'];

    /** @var array<int, int> */
    public array $savedIds = [101, 102, 103, 104, 105, 106];

    public string $savedCategoryFilter = 'all';

    private MemberAuthContract $memberAuthService;

    public function boot(MemberAuthContract $memberAuthService): void
    {
        $this->memberAuthService = $memberAuthService;
    }

    public function setTab(string $tab): void
    {
        if (in_array($tab, ['overview', 'saved', 'history'], true)) {
            $this->activeTab = $tab;
        }
    }

    public function toggleTopic(string $slug): void
    {
        $validSlugs = array_column($this->dummyTopics(), 'slug');

        if (! in_array($slug, $validSlugs, true)) {
            return;
        }

        if (in_array($slug, $this->selectedTopics, true)) {
            $this->selectedTopics = array_values(array_filter(
                $this->selectedTopics,
                static fn (string $selected): bool => $selected !== $slug,
            ));

            return;
        }

        $this->selectedTopics[] = $slug;
    }

    public function toggleSave(int $articleId): void
    {
        $validIds = array_column($this->dummyArticles(), 'id');

        if (! in_array($articleId, $validIds, true)) {
            return;
        }

        if (in_array($articleId, $this->savedIds, true)) {
            $this->savedIds = array_values(array_filter(
                $this->savedIds,
                static fn (int $savedId): bool => $savedId !== $articleId,
            ));

            return;
        }

        $this->savedIds[] = $articleId;
    }

    public function setSavedCategoryFilter(string $slug): void
    {
        $validSlugs = ['all', ...array_column($this->dummyTopics(), 'slug')];

        if (in_array($slug, $validSlugs, true)) {
            $this->savedCategoryFilter = $slug;
        }
    }

    public function logout(): void
    {
        $this->executeSafely(
            callback: function (): void {
                $this->memberAuthService->logout();

                $this->redirect(route('member.login'), navigate: false);
            },
            source: __METHOD__,
        );
    }

    public function render(): View
    {
        /** @var Member $member */
        $member = Auth::guard('member')->user();
        $member->loadMissing('socialAccounts');

        $linkedProviders = $member->socialAccounts->keyBy('provider');

        $visibleProviders = array_values(array_filter(
            SocialProvider::cases(),
            static fn (SocialProvider $provider): bool => $provider->isEnabled() || $linkedProviders->has($provider->value),
        ));

        $topics = $this->dummyTopics();
        $articles = $this->dummyArticles();

        $continueReading = array_values(array_filter(
            $articles,
            static fn (array $article): bool => $article['progress'] > 0 && $article['progress'] < 100,
        ));

        $savedArticles = array_values(array_filter(
            $articles,
            fn (array $article): bool => in_array($article['id'], $this->savedIds, true),
        ));

        $filteredSavedArticles = $this->savedCategoryFilter === 'all'
            ? $savedArticles
            : array_values(array_filter(
                $savedArticles,
                fn (array $article): bool => $article['category_slug'] === $this->savedCategoryFilter,
            ));

        $recommendedArticles = $this->buildRecommendedArticles($articles);
        $readingHistory = $this->dummyReadingHistory($articles);
        $weeklyActivity = $this->dummyWeeklyActivity();
        $collections = $this->dummyCollections();

        $savedCategories = [];
        foreach ($savedArticles as $saved) {
            $savedCategories[$saved['category_slug']] = $saved['category'];
        }

        $monthlyReadCount = 28;
        $monthlyGoal = 30;
        $goalPercent = (int) min(100, round(($monthlyReadCount / $monthlyGoal) * 100));

        return view('livewire.member.dashboard', [
            'member' => $member,
            'profilePayload' => $this->memberAuthService->formatProfilePayload($member),
            'providers' => $visibleProviders,
            'linkedProviders' => $linkedProviders,
            'topics' => $topics,
            'continueReading' => array_slice($continueReading, 0, 2),
            'recommendedArticles' => $recommendedArticles,
            'savedArticles' => $savedArticles,
            'filteredSavedArticles' => $filteredSavedArticles,
            'savedCategories' => $savedCategories,
            'readingHistory' => $readingHistory,
            'weeklyActivity' => $weeklyActivity,
            'weeklyTotalMinutes' => array_sum(array_column($weeklyActivity, 'minutes')),
            'weeklyPeakMinutes' => max(array_column($weeklyActivity, 'minutes')),
            'collections' => $collections,
            'stats' => [
                'saved_count' => count($this->savedIds),
                'read_count' => $monthlyReadCount,
                'monthly_goal' => $monthlyGoal,
                'goal_percent' => $goalPercent,
                'reading_time' => '6j 40m',
                'streak_days' => 7,
            ],
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $articles
     * @return array<int, array<string, mixed>>
     */
    private function buildRecommendedArticles(array $articles): array
    {
        if ($this->selectedTopics === []) {
            return array_slice($articles, 0, 4);
        }

        $matched = array_values(array_filter(
            $articles,
            fn (array $article): bool => in_array($article['category_slug'], $this->selectedTopics, true),
        ));

        return $matched !== [] ? array_slice($matched, 0, 4) : array_slice($articles, 0, 4);
    }

    /**
     * @return array<int, array{slug: string, label: string, count: int}>
     */
    private function dummyTopics(): array
    {
        return [
            ['slug' => 'teknologi', 'label' => 'Teknologi', 'count' => 42],
            ['slug' => 'ai', 'label' => 'Kecerdasan Buatan', 'count' => 29],
            ['slug' => 'pemrograman', 'label' => 'Pemrograman', 'count' => 36],
            ['slug' => 'keamanan-siber', 'label' => 'Keamanan Siber', 'count' => 18],
            ['slug' => 'produktivitas', 'label' => 'Produktivitas', 'count' => 24],
            ['slug' => 'desain', 'label' => 'Desain UI/UX', 'count' => 15],
            ['slug' => 'bisnis', 'label' => 'Bisnis & Karier', 'count' => 21],
            ['slug' => 'sains', 'label' => 'Sains', 'count' => 14],
            ['slug' => 'pendidikan', 'label' => 'Pendidikan', 'count' => 19],
            ['slug' => 'ekonomi-digital', 'label' => 'Ekonomi Digital', 'count' => 16],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function dummyArticles(): array
    {
        return [
            [
                'id' => 101,
                'title' => 'Panduan Praktis Membangun Arsitektur Web Modular untuk Tim Kecil',
                'summary' => 'Pelajari cara memisahkan logika bisnis, antarmuka, dan integrasi API agar aplikasi mudah dirawat tanpa membebani ritme kerja tim.',
                'category' => 'Pemrograman',
                'category_slug' => 'pemrograman',
                'author' => 'Raka Pratama',
                'read_time' => '8 mnt baca',
                'published_label' => '2 hari lalu',
                'saved_label' => 'Disimpan kemarin',
                'progress' => 68,
                'gradient' => 'from-indigo-600 via-indigo-500 to-sky-500',
            ],
            [
                'id' => 102,
                'title' => 'Bagaimana Asisten AI Mengubah Alur Riset dan Penulisan Artikel Modern',
                'summary' => 'Menimbang peluang efisiensi, kurasi fakta, dan etika editorial saat memanfaatkan AI dalam pekerjaan sehari-hari.',
                'category' => 'Kecerdasan Buatan',
                'category_slug' => 'ai',
                'author' => 'Nadia Kusuma',
                'read_time' => '6 mnt baca',
                'published_label' => '3 hari lalu',
                'saved_label' => 'Disimpan 2 hari lalu',
                'progress' => 35,
                'gradient' => 'from-violet-600 via-purple-500 to-fuchsia-500',
            ],
            [
                'id' => 103,
                'title' => 'Checklist Keamanan Dasar Akun Digital agar Aman dari Serangan Phishing',
                'summary' => 'Langkah sederhana mulai dari autentikasi dua faktor, manajemen sesi, hingga mengenali tautan palsu di email.',
                'category' => 'Keamanan Siber',
                'category_slug' => 'keamanan-siber',
                'author' => 'Dimas Wijaya',
                'read_time' => '5 mnt baca',
                'published_label' => '4 hari lalu',
                'saved_label' => 'Disimpan 3 hari lalu',
                'progress' => 100,
                'gradient' => 'from-emerald-600 via-teal-500 to-cyan-500',
            ],
            [
                'id' => 104,
                'title' => 'Menata Rutinitas Membaca 20 Menit Sehari Tanpa Distraksi Notifikasi',
                'summary' => 'Teknik membangun kebiasaan membaca mendalam di tengah padatnya arus informasi dan jadwal kerja.',
                'category' => 'Produktivitas',
                'category_slug' => 'produktivitas',
                'author' => 'Siti Rahma',
                'read_time' => '4 mnt baca',
                'published_label' => '5 hari lalu',
                'saved_label' => 'Disimpan 4 hari lalu',
                'progress' => 100,
                'gradient' => 'from-amber-500 via-orange-500 to-rose-500',
            ],
            [
                'id' => 105,
                'title' => 'Tren Perangkat Produktivitas dan Cloud Ringan di Tahun Mendatang',
                'summary' => 'Ringkasan perkembangan komputasi awan, kolaborasi waktu nyata, dan perangkat kerja hemat daya untuk kreator digital.',
                'category' => 'Teknologi',
                'category_slug' => 'teknologi',
                'author' => 'Bagas Saputra',
                'read_time' => '7 mnt baca',
                'published_label' => '1 minggu lalu',
                'saved_label' => 'Disimpan 5 hari lalu',
                'progress' => 0,
                'gradient' => 'from-sky-600 via-blue-500 to-indigo-500',
            ],
            [
                'id' => 106,
                'title' => 'Prinsip Kontras Warna & Tipografi Nyaman untuk Mode Gelap',
                'summary' => 'Cara memilih palet slate, hierarki teks, dan spasi agar pembaca betah membaca artikel panjang di malam hari.',
                'category' => 'Desain UI/UX',
                'category_slug' => 'desain',
                'author' => 'Ayu Pertiwi',
                'read_time' => '6 mnt baca',
                'published_label' => '1 minggu lalu',
                'saved_label' => 'Disimpan 6 hari lalu',
                'progress' => 100,
                'gradient' => 'from-rose-500 via-pink-500 to-indigo-500',
            ],
            [
                'id' => 107,
                'title' => 'Membangun Portofolio Karier Teknologi yang Relevan bagi Rekruter',
                'summary' => 'Tips menyajikan studi kasus nyata, metrik dampak, dan dokumentasi singkat yang mudah dipindai.',
                'category' => 'Bisnis & Karier',
                'category_slug' => 'bisnis',
                'author' => 'Hendra Gunawan',
                'read_time' => '5 mnt baca',
                'published_label' => '1 minggu lalu',
                'saved_label' => 'Baru disimpan',
                'progress' => 0,
                'gradient' => 'from-cyan-600 via-sky-500 to-emerald-500',
            ],
            [
                'id' => 108,
                'title' => 'Metode Belajar Aktif Berbasis Catatan Ringkas untuk Mahasiswa',
                'summary' => 'Mengubah artikel bacaan panjang menjadi poin-poin inti yang siap ditinjau ulang sebelum ujian.',
                'category' => 'Pendidikan',
                'category_slug' => 'pendidikan',
                'author' => 'Laras Putri',
                'read_time' => '6 mnt baca',
                'published_label' => '2 minggu lalu',
                'saved_label' => 'Baru disimpan',
                'progress' => 0,
                'gradient' => 'from-teal-600 via-emerald-500 to-lime-500',
            ],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $articles
     * @return array<int, array<string, mixed>>
     */
    private function dummyReadingHistory(array $articles): array
    {
        $timestamps = [
            101 => 'Hari ini, 10:15',
            102 => 'Hari ini, 08:40',
            103 => 'Kemarin, 21:05',
            104 => '2 hari lalu',
            106 => '4 hari lalu',
        ];

        $history = [];
        foreach ($articles as $article) {
            if (! isset($timestamps[$article['id']])) {
                continue;
            }

            $history[] = [
                ...$article,
                'read_at' => $timestamps[$article['id']],
            ];
        }

        return $history;
    }

    /**
     * @return array<int, array{day: string, minutes: int, articles: int}>
     */
    private function dummyWeeklyActivity(): array
    {
        return [
            ['day' => 'Sen', 'minutes' => 24, 'articles' => 2],
            ['day' => 'Sel', 'minutes' => 38, 'articles' => 3],
            ['day' => 'Rab', 'minutes' => 18, 'articles' => 1],
            ['day' => 'Kam', 'minutes' => 52, 'articles' => 4],
            ['day' => 'Jum', 'minutes' => 32, 'articles' => 2],
            ['day' => 'Sab', 'minutes' => 64, 'articles' => 5],
            ['day' => 'Min', 'minutes' => 42, 'articles' => 3],
        ];
    }

    /**
     * @return array<int, array{name: string, count: int, description: string}>
     */
    private function dummyCollections(): array
    {
        return [
            [
                'name' => 'Referensi Kuliah',
                'count' => 3,
                'description' => 'Arsitektur web, AI, dan metode belajar aktif.',
            ],
            [
                'name' => 'Bacaan Akhir Pekan',
                'count' => 2,
                'description' => 'Artikel santai seputar produktivitas dan desain.',
            ],
            [
                'name' => 'Riset Keamanan',
                'count' => 1,
                'description' => 'Daftar periksa privasi dan keamanan akun.',
            ],
        ];
    }
}
