<?php

namespace App\Enums;

enum ArticleRequestType: string
{
    case Edit = 'edit';
    case Unpublish = 'unpublish';
    case Delete = 'delete';

    /**
     * Get the short Indonesian noun label for this request type.
     */
    public function label(): string
    {
        return match ($this) {
            self::Edit => 'Izin Edit',
            self::Unpublish => 'Unpublish',
            self::Delete => 'Hapus',
        };
    }

    /**
     * Get the Indonesian button label for submitting this request.
     */
    public function actionLabel(): string
    {
        return match ($this) {
            self::Edit => 'Ajukan Edit ke Admin',
            self::Unpublish => 'Ajukan Unpublish ke Admin',
            self::Delete => 'Ajukan Hapus ke Admin',
        };
    }

    /**
     * Get the Indonesian short header button label.
     */
    public function shortActionLabel(): string
    {
        return match ($this) {
            self::Edit => 'Ajukan Edit',
            self::Unpublish => 'Ajukan Unpublish',
            self::Delete => 'Ajukan Hapus',
        };
    }

    /**
     * Get the Indonesian cancel button label.
     */
    public function cancelLabel(): string
    {
        return match ($this) {
            self::Edit => 'Batal Ajukan Edit',
            self::Unpublish => 'Batal Ajukan Unpublish',
            self::Delete => 'Batal Ajukan Hapus',
        };
    }

    /**
     * Get the Indonesian review button label for admins.
     */
    public function reviewLabel(): string
    {
        return match ($this) {
            self::Edit => 'Tinjau Pengajuan Edit',
            self::Unpublish => 'Tinjau Pengajuan Unpublish',
            self::Delete => 'Tinjau Pengajuan Hapus',
        };
    }

    /**
     * Get the Indonesian approve button label for admins.
     */
    public function approveLabel(): string
    {
        return match ($this) {
            self::Edit => 'Setujui Edit',
            self::Unpublish => 'Setujui Unpublish',
            self::Delete => 'Setujui Hapus',
        };
    }

    /**
     * Get the Indonesian reject button label for admins.
     */
    public function rejectLabel(): string
    {
        return match ($this) {
            self::Edit => 'Tolak Edit',
            self::Unpublish => 'Tolak Unpublish',
            self::Delete => 'Tolak Hapus',
        };
    }

    /**
     * Get the status badge text for a pending request.
     */
    public function pendingBadge(): string
    {
        return match ($this) {
            self::Edit => 'Menunggu Izin Edit',
            self::Unpublish => 'Menunggu Unpublish',
            self::Delete => 'Menunggu Hapus',
        };
    }

    /**
     * Get the status badge text for an approved request.
     */
    public function approvedBadge(): string
    {
        return match ($this) {
            self::Edit => 'Izin Edit Disetujui',
            self::Unpublish => 'Unpublish Disetujui',
            self::Delete => 'Hapus Disetujui',
        };
    }

    /**
     * Get the status badge text for a rejected request.
     */
    public function rejectedBadge(): string
    {
        return match ($this) {
            self::Edit => 'Izin Edit Ditolak',
            self::Unpublish => 'Unpublish Ditolak',
            self::Delete => 'Hapus Ditolak',
        };
    }

    /**
     * Explain the effect of submitting this request in the creator modal.
     */
    public function creatorModalHint(): string
    {
        return match ($this) {
            self::Edit => 'Artikel ini sudah berstatus Terbit sehingga tidak dapat diedit langsung. Jika admin menyetujui, artikel akan dikembalikan ke Draft agar Anda dapat mengedit lalu mengajukan publish kembali.',
            self::Unpublish => 'Artikel ini sudah berstatus Terbit sehingga hanya admin yang dapat menariknya dari publikasi. Jika disetujui, artikel akan dikembalikan ke Draft.',
            self::Delete => 'Artikel ini sudah berstatus Terbit sehingga hanya admin yang dapat menghapusnya. Jika disetujui, artikel akan dipindahkan ke Tempat Sampah.',
        };
    }

    /**
     * Explain the effect of approving this request in the admin modal.
     */
    public function adminApprovalHint(): string
    {
        return match ($this) {
            self::Edit => 'akan otomatis dikembalikan ke status Draft sehingga creator dapat mengedit lalu mengajukan publish kembali.',
            self::Unpublish => 'akan otomatis dikembalikan ke status Draft (ditarik dari publikasi).',
            self::Delete => 'akan otomatis dipindahkan ke Tempat Sampah (soft delete).',
        };
    }

    /**
     * Get the Spatie permission required to submit or cancel this request type.
     */
    public function permission(): UserPermission
    {
        return match ($this) {
            self::Edit => UserPermission::RequestEditArticles,
            self::Unpublish => UserPermission::RequestUnpublishArticles,
            self::Delete => UserPermission::RequestDeleteArticles,
        };
    }

    /**
     * Get the activity log event key prefix for this request type.
     */
    public function eventPrefix(): string
    {
        return $this->value.'_request';
    }

    /**
     * Get all request type values.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
