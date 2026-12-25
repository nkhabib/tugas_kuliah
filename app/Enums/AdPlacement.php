<?php

namespace App\Enums;

enum AdPlacement: string
{
    case Topbar = 'topbar';
    case Banner = 'banner';
    case LeftRail = 'left_rail';
    case RightRailTop = 'right_rail_top';
    case RightRailBottom = 'right_rail_bottom';

    /**
     * Full human-readable Indonesian placement label.
     */
    public function label(): string
    {
        return match ($this) {
            self::Topbar => 'Header Atas (Desktop & Mobile)',
            self::Banner => 'Banner Utama (Bawah Kategori)',
            self::LeftRail => 'Sidebar Kiri (Vertikal)',
            self::RightRailTop => 'Sidebar Kanan Atas',
            self::RightRailBottom => 'Sidebar Kanan Bawah',
        };
    }

    /**
     * Short label suitable for table cells and compact cards.
     */
    public function shortLabel(): string
    {
        return match ($this) {
            self::Topbar => 'Header Atas',
            self::Banner => 'Banner Utama',
            self::LeftRail => 'Sidebar Kiri',
            self::RightRailTop => 'Kanan Atas',
            self::RightRailBottom => 'Kanan Bawah',
        };
    }

    /**
     * Visual variant used by the public <x-ad-slot> component.
     */
    public function variant(): string
    {
        return match ($this) {
            self::Topbar => 'topbar',
            self::Banner => 'banner',
            self::LeftRail => 'sidebar-vertical',
            self::RightRailTop, self::RightRailBottom => 'sidebar-box',
        };
    }

    /**
     * Recommended banner pixel dimensions for admin guidance and placeholders.
     */
    public function defaultSizeHint(): string
    {
        return match ($this) {
            self::Topbar => '468 × 60 px',
            self::Banner => '1200 × 120 px',
            self::LeftRail => '160 × 600 px',
            self::RightRailTop => '260 × 250 px',
            self::RightRailBottom => '300 × 250 px',
        };
    }

    /**
     * Default title used when seeding initial placeholder slots.
     */
    public function defaultTitle(): string
    {
        return match ($this) {
            self::Topbar => 'Ruang Iklan',
            self::Banner => 'Banner Iklan Utama',
            self::LeftRail => 'Iklan Kiri',
            self::RightRailTop => 'Iklan / Gambar',
            self::RightRailBottom => 'Ruang Promosi',
        };
    }

    /**
     * Default description used when seeding initial placeholder slots.
     */
    public function defaultDescription(): string
    {
        return match ($this) {
            self::Topbar => 'Slot iklan ringkas di area header halaman utama.',
            self::Banner => 'Area banner promosi atau sponsor portal.',
            self::LeftRail => 'Slot iklan vertikal sisi luar kiri.',
            self::RightRailTop => 'Slot iklan, poster, atau gambar sisi luar kanan.',
            self::RightRailBottom => 'Slot tambahan untuk banner partner atau galeri.',
        };
    }

    /**
     * Return all placement string values in display order.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
