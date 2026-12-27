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
     * Allowed pixel dimension bounds and orientation for uploaded banner images.
     *
     * @return array{
     *     min_width: int,
     *     max_width: int,
     *     min_height: int,
     *     max_height: int,
     *     orientation: 'landscape'|'portrait'|'box',
     * }
     */
    public function dimensionRules(): array
    {
        return match ($this) {
            self::Topbar => [
                'min_width' => 320,
                'max_width' => 728,
                'min_height' => 40,
                'max_height' => 120,
                'orientation' => 'landscape',
            ],
            self::Banner => [
                'min_width' => 728,
                'max_width' => 1600,
                'min_height' => 90,
                'max_height' => 300,
                'orientation' => 'landscape',
            ],
            self::LeftRail => [
                'min_width' => 120,
                'max_width' => 300,
                'min_height' => 400,
                'max_height' => 900,
                'orientation' => 'portrait',
            ],
            self::RightRailTop, self::RightRailBottom => [
                'min_width' => 200,
                'max_width' => 450,
                'min_height' => 180,
                'max_height' => 450,
                'orientation' => 'box',
            ],
        };
    }

    /**
     * Human-readable allowed dimension range label for validation messages and admin UI hints.
     */
    public function dimensionRangeLabel(): string
    {
        $rules = $this->dimensionRules();

        $orientationLabel = match ($rules['orientation']) {
            'landscape' => 'mendatar (lebar > tinggi)',
            'portrait' => 'vertikal (tinggi > lebar)',
            default => 'kotak/proporsional',
        };

        return "Lebar {$rules['min_width']}–{$rules['max_width']} px, tinggi {$rules['min_height']}–{$rules['max_height']} px, {$orientationLabel}";
    }

    /**
     * Validate pixel width & height against this placement's rules. Returns an Indonesian error message or null when valid.
     */
    public function validateBannerDimensions(int $width, int $height): ?string
    {
        $rules = $this->dimensionRules();

        if (
            $width < $rules['min_width']
            || $width > $rules['max_width']
            || $height < $rules['min_height']
            || $height > $rules['max_height']
        ) {
            return "Ukuran banner untuk posisi {$this->shortLabel()} harus {$this->dimensionRangeLabel()}. Ukuran gambar Anda: {$width} × {$height} px.";
        }

        if ($rules['orientation'] === 'landscape' && $width <= $height) {
            return "Banner untuk posisi {$this->shortLabel()} harus berorientasi mendatar (lebar lebih besar dari tinggi). Ukuran gambar Anda: {$width} × {$height} px.";
        }

        if ($rules['orientation'] === 'portrait' && $height <= $width) {
            return "Banner untuk posisi {$this->shortLabel()} harus berorientasi vertikal (tinggi lebih besar dari lebar). Ukuran gambar Anda: {$width} × {$height} px.";
        }

        return null;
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
