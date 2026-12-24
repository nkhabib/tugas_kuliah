<?php

namespace Database\Seeders;

use App\Enums\ArticleEditRequestStatus;
use App\Enums\ArticleRequestType;
use App\Enums\ArticleStatus;
use App\Enums\UserRole;
use App\Models\Article;
use App\Models\Category;
use App\Models\User;
use App\Services\Article\ArticleCounterContract;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Activitylog\Facades\Activity;

class ArticleSeeder extends Seeder
{
    public const TOTAL_ARTICLES = 1000;

    /**
     * Seed 1,000 realistic Indonesian articles (without images) covering every editorial workflow state.
     */
    public function run(): void
    {
        Activity::withoutLogging(function (): void {
            if (Category::query()->where('is_active', true)->doesntExist()) {
                $this->call(CategorySeeder::class);
            }

            $categoryIds = Category::query()
                ->where('is_active', true)
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            $creators = $this->resolveCreators();
            $reviewerId = $this->resolveReviewerId();

            $scenarios = $this->buildScenarioPool();
            shuffle($scenarios);

            $now = now();
            $articleRows = [];
            $existingMaxId = (int) (Article::withTrashed()->max('id') ?? 0);
            $batchTag = Str::lower(Str::random(4));

            for ($i = 0; $i < self::TOTAL_ARTICLES; $i++) {
                $scenario = $scenarios[$i];
                $creator = $creators[$i % count($creators)];
                $title = $this->generateIndonesianTitle($i);
                $slug = Str::limit(Str::slug($title), 180, '').'-'.$batchTag.'-'.($existingMaxId + $i + 1);
                $content = $this->generateIndonesianMarkdownContent($title, $i % 3);
                $readingTime = Article::estimateReadingTime($content);

                $createdAt = $now->copy()->subDays(random_int(1, 180))->subMinutes(random_int(0, 1439));
                $updatedAt = $createdAt->copy()->addMinutes(random_int(15, 2880));
                if ($updatedAt->greaterThan($now)) {
                    $updatedAt = $now->copy()->subMinutes(random_int(1, 60));
                }

                $status = ArticleStatus::Draft;
                $publishedAt = null;
                $deletedAt = null;
                $viewsCount = 0;
                $editRequestStatus = null;
                $editRequestType = null;
                $editRequestReason = null;
                $editRequestedBy = null;
                $editRequestedAt = null;
                $editRequestReviewedBy = null;
                $editRequestReviewedAt = null;
                $editRequestRejectionReason = null;

                switch ($scenario) {
                    case 'draft':
                        $status = ArticleStatus::Draft;
                        break;

                    case 'draft_edit_approved':
                        $status = ArticleStatus::Draft;
                        $editRequestStatus = ArticleEditRequestStatus::Approved->value;
                        $editRequestType = ArticleRequestType::Edit->value;
                        $editRequestReason = $this->randomReason(ArticleRequestType::Edit);
                        $editRequestedBy = $creator->id;
                        $editRequestedAt = $updatedAt->copy()->subHours(random_int(4, 36));
                        $editRequestReviewedBy = $reviewerId;
                        $editRequestReviewedAt = $updatedAt->copy()->subHours(random_int(1, 3));
                        break;

                    case 'draft_unpublish_approved':
                        $status = ArticleStatus::Draft;
                        $editRequestStatus = ArticleEditRequestStatus::Approved->value;
                        $editRequestType = ArticleRequestType::Unpublish->value;
                        $editRequestReason = $this->randomReason(ArticleRequestType::Unpublish);
                        $editRequestedBy = $creator->id;
                        $editRequestedAt = $updatedAt->copy()->subHours(random_int(4, 36));
                        $editRequestReviewedBy = $reviewerId;
                        $editRequestReviewedAt = $updatedAt->copy()->subHours(random_int(1, 3));
                        break;

                    case 'pending_review':
                        $status = ArticleStatus::PendingReview;
                        break;

                    case 'published':
                        $status = ArticleStatus::Published;
                        $publishedAt = $updatedAt->copy();
                        $viewsCount = random_int(50, 15000);
                        break;

                    case 'published_edit_pending':
                        $status = ArticleStatus::Published;
                        $publishedAt = $createdAt->copy()->addHours(random_int(2, 48));
                        $viewsCount = random_int(100, 12000);
                        $editRequestStatus = ArticleEditRequestStatus::Pending->value;
                        $editRequestType = ArticleRequestType::Edit->value;
                        $editRequestReason = $this->randomReason(ArticleRequestType::Edit);
                        $editRequestedBy = $creator->id;
                        $editRequestedAt = $now->copy()->subMinutes(random_int(10, 4320));
                        break;

                    case 'published_unpublish_pending':
                        $status = ArticleStatus::Published;
                        $publishedAt = $createdAt->copy()->addHours(random_int(2, 48));
                        $viewsCount = random_int(80, 9000);
                        $editRequestStatus = ArticleEditRequestStatus::Pending->value;
                        $editRequestType = ArticleRequestType::Unpublish->value;
                        $editRequestReason = $this->randomReason(ArticleRequestType::Unpublish);
                        $editRequestedBy = $creator->id;
                        $editRequestedAt = $now->copy()->subMinutes(random_int(10, 4320));
                        break;

                    case 'published_delete_pending':
                        $status = ArticleStatus::Published;
                        $publishedAt = $createdAt->copy()->addHours(random_int(2, 48));
                        $viewsCount = random_int(30, 6000);
                        $editRequestStatus = ArticleEditRequestStatus::Pending->value;
                        $editRequestType = ArticleRequestType::Delete->value;
                        $editRequestReason = $this->randomReason(ArticleRequestType::Delete);
                        $editRequestedBy = $creator->id;
                        $editRequestedAt = $now->copy()->subMinutes(random_int(10, 4320));
                        break;

                    case 'published_rejected':
                        $rejectedType = [
                            ArticleRequestType::Edit,
                            ArticleRequestType::Unpublish,
                            ArticleRequestType::Delete,
                        ][random_int(0, 2)];
                        $status = ArticleStatus::Published;
                        $publishedAt = $createdAt->copy()->addHours(random_int(2, 48));
                        $viewsCount = random_int(120, 14000);
                        $editRequestStatus = ArticleEditRequestStatus::Rejected->value;
                        $editRequestType = $rejectedType->value;
                        $editRequestReason = $this->randomReason($rejectedType);
                        $editRequestedBy = $creator->id;
                        $editRequestedAt = $updatedAt->copy()->subHours(random_int(6, 48));
                        $editRequestReviewedBy = $reviewerId;
                        $editRequestReviewedAt = $updatedAt->copy()->subHours(random_int(1, 5));
                        $editRequestRejectionReason = $this->randomRejectionReason();
                        break;

                    case 'archived':
                        $status = ArticleStatus::Archived;
                        $publishedAt = $createdAt->copy()->addDay();
                        $viewsCount = random_int(200, 8000);
                        break;

                    case 'scheduled':
                        $status = ArticleStatus::Scheduled;
                        $publishedAt = $now->copy()->addDays(random_int(1, 30));
                        break;

                    case 'trashed_draft':
                        $status = ArticleStatus::Draft;
                        $deletedAt = $now->copy()->subMinutes(random_int(15, 20000));
                        break;

                    case 'trashed_published':
                        $status = ArticleStatus::Published;
                        $publishedAt = $createdAt->copy()->addHours(6);
                        $viewsCount = random_int(100, 5000);
                        $deletedAt = $now->copy()->subMinutes(random_int(15, 20000));
                        break;
                }

                $hasCustomSeo = random_int(1, 100) <= 60;
                $isFeatured = $status === ArticleStatus::Published
                    ? random_int(1, 100) <= 20
                    : random_int(1, 100) <= 5;
                $tags = $this->randomTags();

                $articleRows[] = [
                    'author_id' => $creator->id,
                    'title' => $title,
                    'slug' => $slug,
                    'excerpt' => $this->generateIndonesianExcerpt($title),
                    'content' => $content,
                    'featured_image_path' => null,
                    'featured_image_alt' => null,
                    'featured_image_caption' => null,
                    'status' => $status->value,
                    'edit_request_status' => $editRequestStatus,
                    'edit_request_type' => $editRequestType,
                    'edit_request_reason' => $editRequestReason,
                    'edit_requested_by' => $editRequestedBy,
                    'edit_requested_at' => $editRequestedAt,
                    'edit_request_reviewed_by' => $editRequestReviewedBy,
                    'edit_request_reviewed_at' => $editRequestReviewedAt,
                    'edit_request_rejection_reason' => $editRequestRejectionReason,
                    'is_featured' => $isFeatured,
                    'allow_comments' => random_int(1, 100) <= 85,
                    'tags' => $tags !== [] ? json_encode($tags, JSON_UNESCAPED_UNICODE) : null,
                    'reading_time_minutes' => $readingTime,
                    'views_count' => $viewsCount,
                    'meta_title' => $hasCustomSeo ? Str::limit($title.' | Portal Berita', 155, '') : null,
                    'meta_description' => $hasCustomSeo ? Str::limit($this->generateIndonesianExcerpt($title), 160, '') : null,
                    'published_at' => $publishedAt,
                    'created_at' => $createdAt,
                    'updated_at' => $updatedAt,
                    'deleted_at' => $deletedAt,
                ];
            }

            DB::transaction(function () use ($articleRows, $categoryIds, $now): void {
                $slugs = [];

                foreach (array_chunk($articleRows, 100) as $chunk) {
                    DB::table('articles')->insert($chunk);
                    foreach ($chunk as $row) {
                        $slugs[] = $row['slug'];
                    }
                }

                if ($categoryIds === []) {
                    return;
                }

                $insertedIds = DB::table('articles')
                    ->whereIn('slug', $slugs)
                    ->pluck('id')
                    ->all();

                $pivotRows = [];
                $maxCats = min(3, count($categoryIds));

                foreach ($insertedIds as $articleId) {
                    $pickCount = random_int(1, $maxCats);
                    $picked = (array) array_rand(array_flip($categoryIds), $pickCount);

                    foreach ($picked as $categoryId) {
                        $pivotRows[] = [
                            'article_id' => $articleId,
                            'category_id' => $categoryId,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                }

                foreach (array_chunk($pivotRows, 250) as $pivotChunk) {
                    DB::table('article_category')->insert($pivotChunk);
                }
            });

            // Rebuild the summary table since chunk inserts bypass Eloquent observers.
            app(ArticleCounterContract::class)->recalculateAll();
        });
    }

    /**
     * Resolve or create the two requested creator accounts without overwriting existing roles.
     *
     * @return list<User>
     */
    private function resolveCreators(): array
    {
        $targets = [
            ['email' => 'nur.m.khabib@outlook.com', 'name' => 'Nur M Khabib'],
            ['email' => 'creator@example.com', 'name' => 'Creator'],
        ];

        $creators = [];

        foreach ($targets as $target) {
            $user = User::query()->where('email', $target['email'])->first();

            if ($user === null) {
                $user = User::query()->create([
                    'name' => $target['name'],
                    'email' => $target['email'],
                    'email_verified_at' => now(),
                    'password' => 'password',
                ]);
                $user->syncRoles([UserRole::Creator->value]);
            }

            $creators[] = $user;
        }

        return $creators;
    }

    /**
     * Resolve an admin/super-admin reviewer ID for approved/rejected edit requests.
     */
    private function resolveReviewerId(): ?int
    {
        $reviewer = User::query()
            ->where('email', 'admin@example.com')
            ->first()
            ?? User::query()
                ->whereHas('roles', static fn ($query) => $query->whereIn('name', [
                    UserRole::SuperAdmin->value,
                    UserRole::Admin->value,
                ]))
                ->first();

        return $reviewer?->id;
    }

    /**
     * Build a balanced 1,000-entry scenario distribution across every workflow state.
     *
     * @return list<string>
     */
    private function buildScenarioPool(): array
    {
        $counts = [
            'draft' => 220,
            'draft_edit_approved' => 40,
            'draft_unpublish_approved' => 30,
            'pending_review' => 120,
            'published' => 280,
            'published_edit_pending' => 70,
            'published_unpublish_pending' => 50,
            'published_delete_pending' => 40,
            'published_rejected' => 50,
            'archived' => 30,
            'scheduled' => 20,
            'trashed_draft' => 25,
            'trashed_published' => 25,
        ];

        $pool = [];

        foreach ($counts as $scenario => $count) {
            for ($i = 0; $i < $count; $i++) {
                $pool[] = $scenario;
            }
        }

        return $pool;
    }

    /**
     * Generate a varied, realistic Indonesian article headline.
     */
    private function generateIndonesianTitle(int $index): string
    {
        $prefixes = [
            'Strategi',
            'Perkembangan Terbaru',
            'Analisis Mendalam',
            'Panduan Lengkap',
            'Transformasi Digital',
            'Inovasi',
            'Tantangan dan Peluang',
            'Dampak',
            'Masa Depan',
            'Penerapan',
            'Evaluasi',
            'Tren',
            'Langkah Praktis',
            'Sorotan',
            'Kebijakan Baru',
            'Peran Penting',
        ];

        $topics = [
            'Kecerdasan Buatan di Lingkungan Kampus',
            'Pendidikan Vokasi dan Kesiapan Kerja',
            'Keamanan Siber untuk Aplikasi Web Modern',
            'Energi Terbarukan di Indonesia Timur',
            'Ekonomi Kreatif Berbasis Komunitas Lokal',
            'Sistem Informasi Akademik Terpadu',
            'Pengembangan Startup Teknologi di Daerah',
            'Literasi Digital bagi Generasi Muda',
            'Infrastruktur Cloud untuk Instansi Pendidikan',
            'Riset Kolaboratif Antar Perguruan Tinggi',
            'Pertanian Presisi Berbasis Internet of Things',
            'Transportasi Publik Ramah Lingkungan',
            'Kualitas Layanan Publik Berbasis Data',
            'Pengelolaan Sampah Mandiri di Perkotaan',
            'Pemrograman Web untuk Mahasiswa Pemula',
            'Arsitektur Microservices pada Skala Menengah',
            'Pembelajaran Jarak Jauh yang Efektif',
            'Perlindungan Data Pribadi di Era Digital',
            'Pemanfaatan Big Data dalam Pengambilan Keputusan',
            'Penguatan Ekosistem Riset Nasional',
        ];

        $suffixes = [
            'Tahun 2026',
            'di Era Transformasi Digital',
            'Menuju Kemandirian Teknologi',
            'untuk Daya Saing Global',
            'Berdasarkan Temuan Terbaru',
            'dan Implikasinya bagi Masyarakat',
            'dari Perspektif Praktisi',
            'yang Perlu Diketahui',
            'secara Berkelanjutan',
            'di Berbagai Daerah',
        ];

        return $prefixes[$index % count($prefixes)]
            .' '.$topics[random_int(0, count($topics) - 1)]
            .' '.$suffixes[random_int(0, count($suffixes) - 1)];
    }

    /**
     * Generate a concise Indonesian excerpt for the given headline.
     */
    private function generateIndonesianExcerpt(string $title): string
    {
        $templates = [
            "Pembahasan ringkas mengenai {$title} beserta langkah strategis yang dapat diterapkan oleh berbagai pihak terkait.",
            "Ulasan terkini seputar {$title} yang merangkum tantangan utama, peluang kolaborasi, dan rekomendasi kebijakan praktis.",
            "Artikel ini mengupas secara sistematis tentang {$title} berdasarkan observasi lapangan dan praktik terbaik industri.",
            "Rangkuman komprehensif terkait {$title} untuk membantu pembaca memahami arah perubahan dan prioritas ke depan.",
        ];

        return $templates[random_int(0, count($templates) - 1)];
    }

    /**
     * Generate clean Indonesian Markdown content (no images) with varying lengths.
     */
    private function generateIndonesianMarkdownContent(string $title, int $lengthVariant): string
    {
        $intro = [
            "Dalam beberapa tahun terakhir, topik mengenai **{$title}** semakin menjadi perhatian luas di kalangan akademisi, praktisi, maupun masyarakat umum. Perubahan kebutuhan zaman menuntut adaptasi yang cepat namun tetap terukur.",
            "Perbincangan seputar **{$title}** berkembang pesat seiring meningkatnya kebutuhan efisiensi dan transparansi. Berbagai institusi mulai meninjau ulang pendekatan lama agar tetap relevan menghadapi dinamika baru.",
            "Menghadapi tantangan global saat ini, **{$title}** hadir sebagai salah satu fokus utama yang patut dicermati bersama. Kolaborasi lintas sektor menjadi kunci agar hasil yang dicapai benar-benar berdampak nyata.",
        ];

        $bodyPool = [
            'Salah satu faktor penentu keberhasilan adalah kesiapan sumber daya manusia dalam memahami alur kerja modern. Pelatihan berkelanjutan dan pendampingan teknis membantu tim mengurangi kesalahan operasional sekaligus meningkatkan produktivitas.',
            'Selain aspek teknis, tata kelola yang rapi turut memainkan peran penting. Dokumentasi yang jelas, standar evaluasi yang terukur, serta komunikasi terbuka memastikan setiap perubahan dapat ditelusuri dengan baik.',
            'Dari sisi implementasi, pendekatan bertahap umumnya memberikan hasil yang lebih stabil dibandingkan perubahan besar sekaligus. Pengujian pada skala kecil memungkinkan perbaikan cepat sebelum diterapkan secara luas.',
            'Dukungan kebijakan dan ketersediaan infrastruktur yang memadai juga tidak kalah krusial. Tanpa ekosistem yang mendukung, berbagai inisiatif inovatif berisiko berhenti di tahap uji coba saja.',
            'Pemanfaatan data secara bertanggung jawab mampu mempercepat pengambilan keputusan. Dengan membaca pola dan tren yang muncul, pengelola dapat menyusun prioritas program yang lebih tepat sasaran.',
        ];

        $closing = [
            'Ke depan, sinergi antara pendidikan, industri, dan komunitas perlu terus diperkuat agar manfaat dari perkembangan ini dapat dirasakan secara merata.',
            'Dengan perencanaan yang matang dan evaluasi rutin, langkah kecil yang konsisten akan menghasilkan perubahan besar dalam jangka panjang.',
            'Harapannya, pembahasan ini dapat menjadi referensi awal bagi pembaca yang ingin mendalami topik terkait maupun menerapkannya di lingkungan masing-masing.',
        ];

        $sections = [];
        $sections[] = $intro[random_int(0, count($intro) - 1)];
        $sections[] = "## Latar Belakang\n\n".$bodyPool[random_int(0, count($bodyPool) - 1)];

        if ($lengthVariant >= 1) {
            $sections[] = "### Poin Penting\n\n- Penguatan kapasitas tim dan literasi digital secara berkelanjutan.\n- Evaluasi berkala berbasis data untuk menjaga kualitas layanan.\n- Kolaborasi lintas unit agar proses kerja lebih efisien dan terintegrasi.";
            $sections[] = ":::align-justify\n".$bodyPool[random_int(0, count($bodyPool) - 1)]."\n:::";
        }

        if ($lengthVariant >= 2) {
            $sections[] = '> "Inovasi yang baik bukan sekadar mengikuti tren, melainkan menjawab kebutuhan nyata dengan cara yang sederhana dan berkelanjutan."';
            $sections[] = "## Tantangan Implementasi\n\n".$bodyPool[random_int(0, count($bodyPool) - 1)]."\n\n".$bodyPool[random_int(0, count($bodyPool) - 1)];
            $sections[] = "### Rekomendasi Langkah\n\n1. Tetapkan tujuan utama dan indikator keberhasilan sejak awal.\n2. Lakukan uji coba terbatas sebelum peluncuran penuh.\n3. Kumpulkan umpan balik pengguna untuk penyempurnaan berkelanjutan.";
        }

        $sections[] = "## Kesimpulan\n\n".$closing[random_int(0, count($closing) - 1)];

        return implode("\n\n", $sections);
    }

    /**
     * Pick 0 to 5 random Indonesian tags.
     *
     * @return list<string>
     */
    private function randomTags(): array
    {
        $pool = [
            'teknologi',
            'pendidikan',
            'kampus',
            'inovasi',
            'digital',
            'riset',
            'kebijakan',
            'ekonomi',
            'startup',
            'keamanan',
            'data',
            'ai',
            'mahasiswa',
            'komunitas',
            'industri',
        ];

        $count = random_int(0, 5);
        if ($count === 0) {
            return [];
        }

        $keys = (array) array_rand($pool, $count);
        $tags = [];

        foreach ($keys as $key) {
            $tags[] = $pool[$key];
        }

        return $tags;
    }

    /**
     * Return a realistic Indonesian request reason by type.
     */
    private function randomReason(ArticleRequestType $type): string
    {
        $reasons = match ($type) {
            ArticleRequestType::Edit => [
                'Terdapat kesalahan ketik pada judul dan paragraf pembuka.',
                'Perlu memperbarui data statistik tahun terbaru agar lebih akurat.',
                'Menambahkan poin kesimpulan dan referensi sumber resmi.',
                'Penyesuaian format subjudul supaya lebih mudah dibaca.',
            ],
            ArticleRequestType::Unpublish => [
                'Informasi kegiatan pada artikel sudah melewati tenggat waktu.',
                'Sedang dilakukan verifikasi ulang terhadap kutipan narasumber.',
                'Artikel perlu ditahan sementara menunggu rilis data resmi.',
            ],
            ArticleRequestType::Delete => [
                'Artikel ini terduplikasi dengan versi revisi yang sudah terbit.',
                'Konten sudah tidak relevan lagi dan tidak dipakai sebagai arsip.',
                'Salah unggah draf awal yang seharusnya tidak dipublikasikan.',
            ],
        };

        return $reasons[random_int(0, count($reasons) - 1)];
    }

    /**
     * Return a realistic Indonesian admin rejection reason.
     */
    private function randomRejectionReason(): string
    {
        $reasons = [
            'Artikel sedang menjadi sorotan utama minggu ini, silakan ajukan kembali nanti.',
            'Perubahan yang diminta belum mendesak; hubungi redaksi jika ada koreksi fakta.',
            'Trafik artikel masih tinggi sehingga tetap dipertahankan tayang.',
            'Alasan pengajuan kurang spesifik, mohon lengkapi detail bagian yang ingin diubah.',
        ];

        return $reasons[random_int(0, count($reasons) - 1)];
    }
}
