<?php

namespace App\Enums;

enum ArticleEditRequestStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    /**
     * Get the Indonesian display label for the edit request status.
     */
    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu Izin Edit',
            self::Approved => 'Izin Edit Disetujui',
            self::Rejected => 'Izin Edit Ditolak',
        };
    }

    /**
     * Get the reusable badge component variant for the edit request status.
     */
    public function badgeVariant(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Approved => 'success',
            self::Rejected => 'danger',
        };
    }

    /**
     * Get all edit request status values.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
