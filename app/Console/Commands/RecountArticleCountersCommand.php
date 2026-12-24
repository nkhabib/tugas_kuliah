<?php

namespace App\Console\Commands;

use App\Services\Article\ArticleCounterContract;
use App\Support\ErrorLogger;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('articles:recount')]
#[Description('Hitung ulang tabel article_global_counters dan article_counters dari seluruh data tabel articles')]
class RecountArticleCountersCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(ArticleCounterContract $counters): int
    {
        return ErrorLogger::run(
            function () use ($counters): int {
                $authorCount = $counters->recalculateAll();
                $global = $counters->global();

                $this->info("Tabel article_global_counters dan article_counters berhasil dihitung ulang ({$authorCount} penulis).");
                $this->line("Aktif: {$global->total_count} | Draft: {$global->draft_count} | Terbit: {$global->published_count} | Menunggu Publish: {$global->pending_review_count} | Sampah: {$global->trashed_count}");
                $this->line("Pengajuan Terbit — Edit: {$global->pending_edit_count} | Unpublish: {$global->pending_unpublish_count} | Hapus: {$global->pending_delete_count}");

                return self::SUCCESS;
            },
            onError: function (): int {
                $this->error('Gagal menghitung ulang tabel counter artikel. Periksa log aplikasi untuk detail.');

                return self::FAILURE;
            },
            function: __METHOD__,
        );
    }
}
