<?php

namespace App\Support;

use App\Enums\ArticleStatus;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

class ActivityLogPresenter
{
    /**
     * Format a log category name into a readable Indonesian label.
     */
    public static function logNameLabel(?string $logName): string
    {
        return match ($logName) {
            'auth' => 'Autentikasi',
            'profile' => 'Profil',
            'roles' => 'Role',
            'permissions' => 'Izin',
            'users' => 'User',
            'categories' => 'Kategori Artikel',
            'advertisements' => 'Iklan',
            'settings' => 'Konfigurasi Website',
            'articles' => 'Artikel',
            null, '' => 'Umum',
            default => Str::headline($logName),
        };
    }

    /**
     * Format an activity event key into a readable Indonesian label.
     */
    public static function eventLabel(?string $event): string
    {
        return match ($event) {
            'login' => 'Login',
            'login_failed' => 'Login Gagal',
            'logout' => 'Logout',
            'password_reset_requested' => 'Minta Reset Password',
            'password_reset' => 'Reset Password',
            'password_updated' => 'Ubah Password',
            'created' => 'Dibuat',
            'updated' => 'Diperbarui',
            'content_updated' => 'Edit Konten',
            'deleted' => 'Dihapus',
            'permissions_synced' => 'Sinkronisasi Izin',
            'access_updated' => 'Ubah Hak Akses',
            'categories_assigned' => 'Pilih Kategori',
            'published' => 'Diterbitkan',
            'unpublished' => 'Batal Terbit',
            'publish_requested' => 'Ajukan Publish',
            'publish_request_cancelled' => 'Batal Ajukan Publish',
            'publish_rejected' => 'Pengajuan Publish Ditolak',
            'edit_requested' => 'Ajukan Edit',
            'edit_request_cancelled' => 'Batal Ajukan Edit',
            'edit_request_approved' => 'Izin Edit Disetujui',
            'edit_request_rejected' => 'Izin Edit Ditolak',
            'unpublish_requested' => 'Ajukan Unpublish',
            'unpublish_request_cancelled' => 'Batal Ajukan Unpublish',
            'unpublish_request_approved' => 'Unpublish Disetujui',
            'unpublish_request_rejected' => 'Unpublish Ditolak',
            'delete_requested' => 'Ajukan Hapus',
            'delete_request_cancelled' => 'Batal Ajukan Hapus',
            'delete_request_approved' => 'Hapus Disetujui',
            'delete_request_rejected' => 'Hapus Ditolak',
            'restored' => 'Dipulihkan',
            'force_deleted' => 'Hapus Permanen',
            null, '' => 'Aktivitas',
            default => Str::headline($event),
        };
    }

    /**
     * Choose a badge visual variant for an activity event.
     */
    public static function eventBadgeVariant(?string $event): string
    {
        return match ($event) {
            'login', 'created', 'published', 'restored', 'edit_request_approved', 'unpublish_request_approved', 'delete_request_approved' => 'success',
            'login_failed', 'deleted', 'force_deleted', 'publish_rejected', 'edit_request_rejected', 'unpublish_request_rejected', 'delete_request_rejected' => 'danger',
            'edit_requested', 'unpublish_requested', 'delete_requested', 'publish_requested' => 'warning',
            'logout', 'password_reset_requested', 'password_reset', 'password_updated', 'permissions_synced', 'access_updated', 'content_updated', 'categories_assigned' => 'accent',
            default => 'neutral',
        };
    }

    /**
     * Translate an article attribute name into a concise Indonesian label.
     */
    public static function articleFieldLabel(string $field): string
    {
        return match ($field) {
            'author_id' => 'penulis',
            'title' => 'judul',
            'slug' => 'slug URL',
            'excerpt' => 'ringkasan',
            'content' => 'isi konten',
            'status' => 'status',
            'is_featured' => 'status unggulan',
            'allow_comments' => 'pengaturan komentar',
            'tags' => 'tag',
            'reading_time_minutes' => 'estimasi waktu baca',
            'featured_image_path' => 'gambar sampul',
            'featured_image_alt' => 'alt teks gambar',
            'featured_image_caption' => 'caption gambar',
            'meta_title' => 'meta title',
            'meta_description' => 'meta description',
            'published_at' => 'tanggal terbit',
            'categories' => 'kategori',
            default => str_replace('_', ' ', $field),
        };
    }

    /**
     * Produce a concise, human-readable Indonesian summary for an article timeline entry.
     * Never exposes raw JSON, IP addresses, or user agents.
     */
    public static function summarizeForArticle(Activity $activity): string
    {
        $changes = $activity->attribute_changes?->toArray() ?? [];
        $old = is_array($changes['old'] ?? null) ? $changes['old'] : [];
        $new = is_array($changes['attributes'] ?? null) ? $changes['attributes'] : [];
        $properties = $activity->properties?->toArray() ?? [];

        return match ($activity->event) {
            'created' => 'Membuat artikel baru sebagai Draft.',
            'content_updated' => self::summarizeContentUpdated($old, $new),
            'deleted' => 'Memindahkan artikel ke Tempat Sampah.',
            'restored' => 'Memulihkan artikel dari Tempat Sampah.',
            'force_deleted' => 'Menghapus artikel beserta berkas terkait secara permanen.',
            'published' => self::summarizeStatusChange($old['status'] ?? null, ArticleStatus::Published->value, 'Menerbitkan artikel.'),
            'unpublished' => 'Menarik artikel dari publikasi kembali ke Draft.',
            'publish_requested' => 'Mengajukan artikel untuk review admin.',
            'publish_request_cancelled' => 'Membatalkan pengajuan publish.',
            'publish_rejected' => self::withOptionalNote('Mengembalikan pengajuan publish ke Draft.', $new['reason'] ?? null),
            'edit_requested' => self::withOptionalNote('Mengajukan izin edit artikel terbit.', $new['edit_request_reason'] ?? null),
            'unpublish_requested' => self::withOptionalNote('Mengajukan penarikan artikel terbit ke Draft.', $new['edit_request_reason'] ?? null),
            'delete_requested' => self::withOptionalNote('Mengajukan penghapusan artikel terbit.', $new['edit_request_reason'] ?? null),
            'edit_request_cancelled' => 'Membatalkan pengajuan izin edit.',
            'unpublish_request_cancelled' => 'Membatalkan pengajuan unpublish.',
            'delete_request_cancelled' => 'Membatalkan pengajuan hapus.',
            'edit_request_approved' => 'Menyetujui izin edit dan mengembalikan artikel ke Draft.',
            'unpublish_request_approved' => 'Menyetujui unpublish dan mengembalikan artikel ke Draft.',
            'delete_request_approved' => 'Menyetujui penghapusan dan memindahkan artikel ke Tempat Sampah.',
            'edit_request_rejected' => self::withOptionalNote('Menolak pengajuan izin edit (artikel tetap Terbit).', $new['edit_request_rejection_reason'] ?? null),
            'unpublish_request_rejected' => self::withOptionalNote('Menolak pengajuan unpublish (artikel tetap Terbit).', $new['edit_request_rejection_reason'] ?? null),
            'delete_request_rejected' => self::withOptionalNote('Menolak pengajuan hapus (artikel tetap Terbit).', $new['edit_request_rejection_reason'] ?? null),
            'categories_assigned' => self::summarizeCategories($old['categories'] ?? null, $new['categories'] ?? ($properties['categories'] ?? null)),
            'updated' => self::summarizeUpdatedFields($old, $new),
            default => self::eventLabel($activity->event),
        };
    }

    /**
     * Format a status transition cleanly into Indonesian.
     */
    private static function summarizeStatusChange(mixed $oldStatus, string $newStatus, string $fallback): string
    {
        $oldEnum = is_string($oldStatus) ? ArticleStatus::tryFrom($oldStatus) : null;
        $newEnum = ArticleStatus::tryFrom($newStatus);

        if ($oldEnum !== null && $newEnum !== null && $oldEnum !== $newEnum) {
            return "Mengubah status dari {$oldEnum->label()} ke {$newEnum->label()}.";
        }

        return $fallback;
    }

    /**
     * Format a category assignment diff cleanly.
     */
    private static function summarizeCategories(mixed $oldCategories, mixed $newCategories): string
    {
        $newList = is_array($newCategories) ? implode(', ', $newCategories) : '';
        $oldList = is_array($oldCategories) ? implode(', ', $oldCategories) : '';

        if ($oldList !== '' && $newList !== '') {
            return "Kategori: {$oldList} → {$newList}.";
        }

        if ($newList !== '') {
            return "Menetapkan kategori: {$newList}.";
        }

        return 'Memperbarui kategori artikel.';
    }

    /**
     * Format a concise summary for body-only content updates.
     *
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    private static function summarizeContentUpdated(array $old, array $new): string
    {
        $oldWords = $old['content_words'] ?? null;
        $newWords = $new['content_words'] ?? null;

        if (is_numeric($oldWords) && is_numeric($newWords) && (int) $oldWords !== (int) $newWords) {
            return "Memperbarui isi konten ({$oldWords} → {$newWords} kata).";
        }

        return 'Memperbarui isi konten artikel.';
    }

    /**
     * Summarize changed article fields with concise before/after details.
     *
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $attributes
     */
    private static function summarizeUpdatedFields(array $old, array $attributes): string
    {
        $ignored = [
            'updated_at',
            'edit_request_status',
            'edit_request_type',
            'edit_request_reason',
            'edit_requested_by',
            'edit_requested_at',
            'edit_request_reviewed_by',
            'edit_request_reviewed_at',
            'edit_request_rejection_reason',
        ];

        $fields = array_values(array_filter(
            array_keys($attributes),
            static fn (string $key): bool => ! in_array($key, $ignored, true),
        ));

        if ($fields === []) {
            return 'Memperbarui data artikel.';
        }

        $parts = [];

        foreach ($fields as $field) {
            $oldValue = $old[$field] ?? null;
            $newValue = $attributes[$field] ?? null;

            $parts[] = match ($field) {
                'content_words' => is_numeric($oldValue) && is_numeric($newValue) && (int) $oldValue !== (int) $newValue
                    ? "Isi konten ({$oldValue} → {$newValue} kata)"
                    : 'Isi konten diperbarui',
                'title' => 'Judul ("'.Str::limit((string) ($oldValue ?? ''), 40).'" → "'.Str::limit((string) ($newValue ?? ''), 40).'")',
                'slug' => 'Slug URL ('.($oldValue ?: '—').' → '.($newValue ?: '—').')',
                'reading_time_minutes' => "Estimasi waktu baca ({$oldValue} → {$newValue} mnt)",
                'is_featured' => 'Unggulan ('.self::formatBool($oldValue).' → '.self::formatBool($newValue).')',
                'allow_comments' => 'Komentar ('.($oldValue ? 'Aktif' : 'Nonaktif').' → '.($newValue ? 'Aktif' : 'Nonaktif').')',
                'tags' => 'Tag ('.self::formatTags($oldValue).' → '.self::formatTags($newValue).')',
                'featured_image_path' => match (true) {
                    empty($oldValue) && ! empty($newValue) => 'Gambar sampul ditambahkan',
                    ! empty($oldValue) && empty($newValue) => 'Gambar sampul dihapus',
                    default => 'Gambar sampul diganti',
                },
                'excerpt' => 'Ringkasan diperbarui',
                'meta_title' => 'Meta title diperbarui',
                'meta_description' => 'Meta description diperbarui',
                'featured_image_alt' => 'Alt teks gambar diperbarui',
                'featured_image_caption' => 'Caption gambar diperbarui',
                default => ucfirst(self::articleFieldLabel($field)).' diperbarui',
            };
        }

        return implode(' • ', $parts).'.';
    }

    /**
     * Format boolean values cleanly for history summaries.
     */
    private static function formatBool(mixed $value): string
    {
        return (bool) $value ? 'Ya' : 'Tidak';
    }

    /**
     * Format tag arrays into concise comma-separated strings.
     */
    private static function formatTags(mixed $value): string
    {
        if (! is_array($value) || $value === []) {
            return 'kosong';
        }

        return implode(', ', array_map(static fn (mixed $tag): string => '#'.(string) $tag, $value));
    }

    /**
     * Append a clean reason/note suffix when present.
     */
    private static function withOptionalNote(string $base, mixed $note): string
    {
        $trimmed = trim((string) ($note ?? ''));

        if ($trimmed === '') {
            return $base;
        }

        return $base.' Catatan: "'.Str::limit($trimmed, 180).'"';
    }
}
