<div class="flex flex-col gap-6">
    {{-- Status & Error Banners --}}
    @if ($statusMessage !== '')
        <x-alert type="success" :message="$statusMessage" />
    @endif

    @if ($errorMessage !== '')
        <x-alert type="error" :message="$errorMessage" />
    @endif

    @if (! $canEdit)
        <x-alert
            type="info"
            message="Anda memiliki akses lihat saja (settings.view). Hubungi administrator untuk mengubah konfigurasi website."
        />
    @endif

    {{-- Top Overview Stat Cards --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <x-stat-card
            label="Identitas Website"
            :value="$site_name !== '' ? $site_name : 'Belum Diatur'"
            hint="Ditampilkan pada judul, header, dan halaman publik"
            badge="Publik"
        />

        <x-stat-card
            label="Aset Visual Terpasang"
            :value="(string) collect([$currentLogoUrl, $currentLogoDarkUrl, $currentIconUrl])->filter()->count().' / 3'"
            hint="Logo utama, logo mode gelap, dan icon/favicon"
        />

        <x-stat-card
            label="Media Sosial Aktif"
            :value="(string) $activeSocialCount.' / 6'"
            :hint="$lastUpdatedAt ? 'Terakhir diperbarui '.$lastUpdatedAt->diffForHumans() : 'Menggunakan nilai bawaan sistem'"
        />
    </div>

    {{-- Tab Navigation --}}
    <div class="flex flex-wrap items-center gap-2" role="tablist" aria-label="Bagian konfigurasi website">
        <x-button
            type="button"
            role="tab"
            :aria-selected="$activeTab === 'branding' ? 'true' : 'false'"
            :variant="$activeTab === 'branding' ? 'primary' : 'secondary'"
            wire:click="switchTab('branding')"
        >
            <x-admin.icon name="image" class="w-4 h-4" />
            <span>Identitas & Logo</span>
            @if ($this->hasTabError('branding'))
                <span class="inline-block h-2 w-2 rounded-full bg-red-400" aria-label="Ada kesalahan validasi"></span>
            @endif
        </x-button>

        <x-button
            type="button"
            role="tab"
            :aria-selected="$activeTab === 'contact' ? 'true' : 'false'"
            :variant="$activeTab === 'contact' ? 'primary' : 'secondary'"
            wire:click="switchTab('contact')"
        >
            <x-admin.icon name="map-pin" class="w-4 h-4" />
            <span>Kontak & Alamat</span>
            @if ($this->hasTabError('contact'))
                <span class="inline-block h-2 w-2 rounded-full bg-red-400" aria-label="Ada kesalahan validasi"></span>
            @endif
        </x-button>

        <x-button
            type="button"
            role="tab"
            :aria-selected="$activeTab === 'footer' ? 'true' : 'false'"
            :variant="$activeTab === 'footer' ? 'primary' : 'secondary'"
            wire:click="switchTab('footer')"
        >
            <x-admin.icon name="globe" class="w-4 h-4" />
            <span>Footer & Sosial Media</span>
            @if ($this->hasTabError('footer'))
                <span class="inline-block h-2 w-2 rounded-full bg-red-400" aria-label="Ada kesalahan validasi"></span>
            @endif
        </x-button>

        <x-button
            type="button"
            role="tab"
            :aria-selected="$activeTab === 'seo' ? 'true' : 'false'"
            :variant="$activeTab === 'seo' ? 'primary' : 'secondary'"
            wire:click="switchTab('seo')"
        >
            <x-admin.icon name="document" class="w-4 h-4" />
            <span>SEO Dasar</span>
            @if ($this->hasTabError('seo'))
                <span class="inline-block h-2 w-2 rounded-full bg-red-400" aria-label="Ada kesalahan validasi"></span>
            @endif
        </x-button>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
        {{-- Main Form Column --}}
        <form wire:submit="save" class="lg:col-span-2 flex flex-col gap-6" novalidate>
            {{-- Tab 1: Identitas & Logo --}}
            <div @class(['hidden' => $activeTab !== 'branding'])>
                <x-card
                    title="Identitas & Branding"
                    subtitle="Atur nama website, tagline, deskripsi singkat, logo, serta icon/favicon yang tampil pada frontend publik."
                >
                    <div class="flex flex-col gap-5">
                        <x-input
                            label="Nama Website"
                            name="site_name"
                            type="text"
                            wire:model.live.debounce.300ms="site_name"
                            placeholder="Contoh: Portal Editorial"
                            hint="Tampil di header, judul tab browser, dan copyright default."
                            :disabled="! $canEdit"
                            required
                        />

                        <x-input
                            label="Tagline / Slogan"
                            name="tagline"
                            type="text"
                            wire:model.live.debounce.300ms="tagline"
                            placeholder="Contoh: Berita, Artikel & Informasi Terpercaya"
                            :disabled="! $canEdit"
                        />

                        <x-textarea
                            label="Deskripsi Website"
                            name="description"
                            rows="3"
                            wire:model.live.debounce.300ms="description"
                            placeholder="Ringkasan singkat mengenai website Anda..."
                            hint="Digunakan sebagai informasi pengantar di frontend publik dan fallback meta description."
                            :disabled="! $canEdit"
                        />

                        <div class="border-t border-slate-300/80 dark:border-slate-800 pt-5 grid grid-cols-1 md:grid-cols-2 gap-5">
                            {{-- Logo Utama --}}
                            <div class="rounded-xl border border-slate-300/80 dark:border-slate-700/80 bg-[#e9eef5]/70 dark:bg-slate-950/60 p-4 flex flex-col gap-3">
                                <div class="flex items-start justify-between gap-2">
                                    <div>
                                        <p class="text-sm font-semibold text-slate-900 dark:text-slate-100">Logo Utama</p>
                                        <p class="text-xs ui-muted text-slate-600 dark:text-slate-400">PNG, JPG, WEBP &bull; Maks 2 MB</p>
                                    </div>
                                    @if ($canEdit && $currentLogoUrl && ! $logoFile)
                                        <x-action-button
                                            icon="trash"
                                            variant="danger"
                                            label="Hapus logo utama"
                                            wire:key="settings-delete-logo"
                                            data-confirm-title="Hapus Logo Utama?"
                                            data-confirm-text="Logo utama yang tersimpan akan dihapus dari server."
                                            data-confirm-button="Ya, Hapus"
                                            x-on:click="if (window.confirmLivewireDelete) { window.confirmLivewireDelete($wire, 'removeAsset', 'logo', { title: $el.dataset.confirmTitle, text: $el.dataset.confirmText, confirmText: $el.dataset.confirmButton }); } else if (window.confirm($el.dataset.confirmText)) { $wire.removeAsset('logo'); }"
                                            wire:loading.attr="disabled"
                                            wire:target="removeAsset('logo')"
                                        />
                                    @endif
                                </div>

                                <div class="flex h-24 items-center justify-center rounded-lg border border-dashed border-slate-300 dark:border-slate-700 bg-[#f8fafc] p-3">
                                    @if ($logoPreview)
                                        <img src="{{ $logoPreview }}" alt="Pratinjau logo utama" class="max-h-16 max-w-full object-contain">
                                    @else
                                        <span class="text-xs text-slate-500">Belum ada logo</span>
                                    @endif
                                </div>

                                @if ($canEdit)
                                    <div class="flex flex-col gap-2">
                                        <input
                                            id="logoFile"
                                            type="file"
                                            accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp"
                                            wire:model="logoFile"
                                            class="block w-full text-xs text-slate-700 dark:text-slate-300 file:mr-3 file:rounded-lg file:border-0 file:bg-indigo-600 file:px-3 file:py-1.5 file:text-xs file:font-medium file:text-slate-50 hover:file:bg-indigo-700 file:cursor-pointer cursor-pointer"
                                        >
                                        <div wire:loading wire:target="logoFile" class="text-xs text-indigo-600 dark:text-indigo-400">
                                            Mengunggah pratinjau logo...
                                        </div>
                                        @if ($logoFile)
                                            <div class="flex items-center justify-between gap-2 text-xs">
                                                <span class="text-emerald-700 dark:text-emerald-400">Siap disimpan (klik Simpan Konfigurasi)</span>
                                                <button type="button" wire:click="clearUpload('logoFile')" class="text-red-600 dark:text-red-400 hover:underline cursor-pointer">
                                                    Batal
                                                </button>
                                            </div>
                                        @endif
                                        @error('logoFile')
                                            <p class="ui-error-text text-xs text-red-600 dark:text-red-400" role="alert">{{ $message }}</p>
                                        @enderror
                                    </div>
                                @endif
                            </div>

                            {{-- Logo Mode Gelap --}}
                            <div class="rounded-xl border border-slate-300/80 dark:border-slate-700/80 bg-[#e9eef5]/70 dark:bg-slate-950/60 p-4 flex flex-col gap-3">
                                <div class="flex items-start justify-between gap-2">
                                    <div>
                                        <p class="text-sm font-semibold text-slate-900 dark:text-slate-100">Logo Mode Gelap</p>
                                        <p class="text-xs ui-muted text-slate-600 dark:text-slate-400">Opsional &bull; PNG, JPG, WEBP &bull; Maks 2 MB</p>
                                    </div>
                                    @if ($canEdit && $currentLogoDarkUrl && ! $logoDarkFile)
                                        <x-action-button
                                            icon="trash"
                                            variant="danger"
                                            label="Hapus logo mode gelap"
                                            wire:key="settings-delete-logo-dark"
                                            data-confirm-title="Hapus Logo Mode Gelap?"
                                            data-confirm-text="Logo mode gelap yang tersimpan akan dihapus dari server."
                                            data-confirm-button="Ya, Hapus"
                                            x-on:click="if (window.confirmLivewireDelete) { window.confirmLivewireDelete($wire, 'removeAsset', 'logo_dark', { title: $el.dataset.confirmTitle, text: $el.dataset.confirmText, confirmText: $el.dataset.confirmButton }); } else if (window.confirm($el.dataset.confirmText)) { $wire.removeAsset('logo_dark'); }"
                                            wire:loading.attr="disabled"
                                            wire:target="removeAsset('logo_dark')"
                                        />
                                    @endif
                                </div>

                                <div class="flex h-24 items-center justify-center rounded-lg border border-dashed border-slate-600 bg-slate-900 p-3">
                                    @if ($logoDarkPreview)
                                        <img src="{{ $logoDarkPreview }}" alt="Pratinjau logo mode gelap" class="max-h-16 max-w-full object-contain">
                                    @else
                                        <span class="text-xs text-slate-400">Mengikuti logo utama jika kosong</span>
                                    @endif
                                </div>

                                @if ($canEdit)
                                    <div class="flex flex-col gap-2">
                                        <input
                                            id="logoDarkFile"
                                            type="file"
                                            accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp"
                                            wire:model="logoDarkFile"
                                            class="block w-full text-xs text-slate-700 dark:text-slate-300 file:mr-3 file:rounded-lg file:border-0 file:bg-indigo-600 file:px-3 file:py-1.5 file:text-xs file:font-medium file:text-slate-50 hover:file:bg-indigo-700 file:cursor-pointer cursor-pointer"
                                        >
                                        <div wire:loading wire:target="logoDarkFile" class="text-xs text-indigo-600 dark:text-indigo-400">
                                            Mengunggah pratinjau logo gelap...
                                        </div>
                                        @if ($logoDarkFile)
                                            <div class="flex items-center justify-between gap-2 text-xs">
                                                <span class="text-emerald-700 dark:text-emerald-400">Siap disimpan (klik Simpan Konfigurasi)</span>
                                                <button type="button" wire:click="clearUpload('logoDarkFile')" class="text-red-600 dark:text-red-400 hover:underline cursor-pointer">
                                                    Batal
                                                </button>
                                            </div>
                                        @endif
                                        @error('logoDarkFile')
                                            <p class="ui-error-text text-xs text-red-600 dark:text-red-400" role="alert">{{ $message }}</p>
                                        @enderror
                                    </div>
                                @endif
                            </div>

                            {{-- Icon / Favicon --}}
                            <div class="md:col-span-2 rounded-xl border border-slate-300/80 dark:border-slate-700/80 bg-[#e9eef5]/70 dark:bg-slate-950/60 p-4 flex flex-col gap-3">
                                <div class="flex items-start justify-between gap-2">
                                    <div>
                                        <p class="text-sm font-semibold text-slate-900 dark:text-slate-100">Icon / Favicon</p>
                                        <p class="text-xs ui-muted text-slate-600 dark:text-slate-400">Tampil pada tab browser &bull; Disarankan rasio 1:1 (PNG, ICO, WEBP, JPG) &bull; Maks 1 MB</p>
                                    </div>
                                    @if ($canEdit && $currentIconUrl && ! $iconFile)
                                        <x-action-button
                                            icon="trash"
                                            variant="danger"
                                            label="Hapus icon"
                                            wire:key="settings-delete-icon"
                                            data-confirm-title="Hapus Icon / Favicon?"
                                            data-confirm-text="Icon website yang tersimpan akan dihapus dari server."
                                            data-confirm-button="Ya, Hapus"
                                            x-on:click="if (window.confirmLivewireDelete) { window.confirmLivewireDelete($wire, 'removeAsset', 'icon', { title: $el.dataset.confirmTitle, text: $el.dataset.confirmText, confirmText: $el.dataset.confirmButton }); } else if (window.confirm($el.dataset.confirmText)) { $wire.removeAsset('icon'); }"
                                            wire:loading.attr="disabled"
                                            wire:target="removeAsset('icon')"
                                        />
                                    @endif
                                </div>

                                <div class="flex flex-wrap items-center gap-4">
                                    <div class="flex h-16 w-16 shrink-0 items-center justify-center rounded-lg border border-dashed border-slate-300 dark:border-slate-700 bg-[#f8fafc] dark:bg-slate-800 p-2">
                                        @if ($iconPreview)
                                            <img src="{{ $iconPreview }}" alt="Pratinjau icon website" class="h-10 w-10 object-contain">
                                        @elseif ($iconFile)
                                            <x-badge variant="accent">ICO</x-badge>
                                        @else
                                            <x-admin.icon name="globe" class="w-6 h-6 text-slate-400" />
                                        @endif
                                    </div>

                                    <div class="flex-1 min-w-0">
                                        @if ($canEdit)
                                            <input
                                                id="iconFile"
                                                type="file"
                                                accept=".png,.ico,.webp,.jpg,.jpeg,image/png,image/x-icon,image/vnd.microsoft.icon,image/webp,image/jpeg"
                                                wire:model="iconFile"
                                                class="block w-full text-xs text-slate-700 dark:text-slate-300 file:mr-3 file:rounded-lg file:border-0 file:bg-indigo-600 file:px-3 file:py-1.5 file:text-xs file:font-medium file:text-slate-50 hover:file:bg-indigo-700 file:cursor-pointer cursor-pointer"
                                            >
                                            <div wire:loading wire:target="iconFile" class="mt-1.5 text-xs text-indigo-600 dark:text-indigo-400">
                                                Mengunggah pratinjau icon...
                                            </div>
                                            @if ($iconFile)
                                                <div class="mt-1.5 flex items-center justify-between gap-2 text-xs">
                                                    <span class="text-emerald-700 dark:text-emerald-400">Icon baru siap disimpan.</span>
                                                    <button type="button" wire:click="clearUpload('iconFile')" class="text-red-600 dark:text-red-400 hover:underline cursor-pointer">
                                                        Batal
                                                    </button>
                                                </div>
                                            @endif
                                            @error('iconFile')
                                                <p class="ui-error-text mt-1.5 text-xs text-red-600 dark:text-red-400" role="alert">{{ $message }}</p>
                                            @enderror
                                        @else
                                            <p class="text-xs ui-muted text-slate-500 dark:text-slate-400">
                                                {{ $currentIconUrl ? 'Icon website telah terpasang.' : 'Belum ada icon khusus yang diunggah.' }}
                                            </p>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </x-card>
            </div>

            {{-- Tab 2: Kontak & Alamat --}}
            <div @class(['hidden' => $activeTab !== 'contact'])>
                <x-card
                    title="Kontak & Alamat"
                    subtitle="Informasi kontak resmi yang dapat dihubungi pengunjung dari halaman publik."
                >
                    <div class="flex flex-col gap-4">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <x-input
                                label="Email Kontak"
                                name="contact_email"
                                type="email"
                                wire:model.live.debounce.300ms="contact_email"
                                placeholder="redaksi@domainanda.com"
                                :disabled="! $canEdit"
                            />

                            <x-input
                                label="Nomor Telepon"
                                name="contact_phone"
                                type="text"
                                wire:model.live.debounce.300ms="contact_phone"
                                placeholder="Contoh: (021) 555-0199"
                                :disabled="! $canEdit"
                            />

                            <x-input
                                label="Nomor WhatsApp"
                                name="whatsapp_number"
                                type="text"
                                wire:model.live.debounce.300ms="whatsapp_number"
                                placeholder="Contoh: 081234567890"
                                hint="Otomatis dikonversi menjadi tautan WhatsApp di frontend publik."
                                :disabled="! $canEdit"
                            />

                            <x-input
                                label="Jam Operasional"
                                name="operational_hours"
                                type="text"
                                wire:model.live.debounce.300ms="operational_hours"
                                placeholder="Contoh: Senin - Jumat, 08:00 - 17:00 WIB"
                                :disabled="! $canEdit"
                            />
                        </div>

                        <x-textarea
                            label="Alamat Lengkap"
                            name="address"
                            rows="3"
                            wire:model.live.debounce.300ms="address"
                            placeholder="Jl. Contoh No. 123, Kecamatan, Kota, Kode Pos"
                            :disabled="! $canEdit"
                        />

                        <x-input
                            label="Tautan Google Maps"
                            name="maps_url"
                            type="url"
                            wire:model.live.debounce.300ms="maps_url"
                            placeholder="https://maps.google.com/..."
                            hint="Harus diawali dengan http:// atau https://."
                            :disabled="! $canEdit"
                        />
                    </div>
                </x-card>
            </div>

            {{-- Tab 3: Footer & Sosial Media --}}
            <div @class(['hidden' => $activeTab !== 'footer'])>
                <x-card
                    title="Footer & Sosial Media"
                    subtitle="Kelola teks bagian bawah halaman publik serta tautan kanal media sosial resmi."
                >
                    <div class="flex flex-col gap-5">
                        <x-textarea
                            label="Teks Footer"
                            name="footer_text"
                            rows="3"
                            wire:model.live.debounce.300ms="footer_text"
                            placeholder="Deskripsi singkat atau catatan resmi di bagian footer website."
                            :disabled="! $canEdit"
                        />

                        <x-input
                            label="Teks Hak Cipta (Copyright)"
                            name="copyright_text"
                            type="text"
                            wire:model.live.debounce.300ms="copyright_text"
                            placeholder="Contoh: © {year} Portal Editorial. Hak cipta dilindungi."
                            hint="Gunakan placeholder {year} agar tahun otomatis mengikuti tahun berjalan."
                            :disabled="! $canEdit"
                        />

                        <div class="border-t border-slate-300/80 dark:border-slate-800 pt-5 grid grid-cols-1 md:grid-cols-2 gap-4">
                            <x-input
                                label="Facebook"
                                name="social_facebook"
                                type="url"
                                wire:model.live.debounce.300ms="social_facebook"
                                placeholder="https://facebook.com/..."
                                :disabled="! $canEdit"
                            />

                            <x-input
                                label="Instagram"
                                name="social_instagram"
                                type="url"
                                wire:model.live.debounce.300ms="social_instagram"
                                placeholder="https://instagram.com/..."
                                :disabled="! $canEdit"
                            />

                            <x-input
                                label="X (Twitter)"
                                name="social_x"
                                type="url"
                                wire:model.live.debounce.300ms="social_x"
                                placeholder="https://x.com/..."
                                :disabled="! $canEdit"
                            />

                            <x-input
                                label="YouTube"
                                name="social_youtube"
                                type="url"
                                wire:model.live.debounce.300ms="social_youtube"
                                placeholder="https://youtube.com/@..."
                                :disabled="! $canEdit"
                            />

                            <x-input
                                label="TikTok"
                                name="social_tiktok"
                                type="url"
                                wire:model.live.debounce.300ms="social_tiktok"
                                placeholder="https://tiktok.com/@..."
                                :disabled="! $canEdit"
                            />

                            <x-input
                                label="LinkedIn"
                                name="social_linkedin"
                                type="url"
                                wire:model.live.debounce.300ms="social_linkedin"
                                placeholder="https://linkedin.com/company/..."
                                :disabled="! $canEdit"
                            />
                        </div>
                    </div>
                </x-card>
            </div>

            {{-- Tab 4: SEO Dasar --}}
            <div @class(['hidden' => $activeTab !== 'seo'])>
                <x-card
                    title="SEO Dasar"
                    subtitle="Metadata default untuk mesin pencari pada halaman utama publik."
                >
                    <div class="flex flex-col gap-4">
                        <x-input
                            label="Meta Title"
                            name="meta_title"
                            type="text"
                            wire:model.live.debounce.300ms="meta_title"
                            placeholder="Judul default di hasil pencarian"
                            hint="Idealnya 50-60 karakter. Jika kosong, menggunakan Nama Website."
                            :disabled="! $canEdit"
                        />

                        <x-textarea
                            label="Meta Description"
                            name="meta_description"
                            rows="3"
                            wire:model.live.debounce.300ms="meta_description"
                            placeholder="Ringkasan singkat isi website untuk mesin pencari..."
                            hint="Idealnya 120-160 karakter. Jika kosong, menggunakan Deskripsi Website."
                            :disabled="! $canEdit"
                        />

                        <x-input
                            label="Meta Keywords"
                            name="meta_keywords"
                            type="text"
                            wire:model.live.debounce.300ms="meta_keywords"
                            placeholder="berita, artikel, edukasi, informasi"
                            hint="Pisahkan setiap kata kunci dengan tanda koma."
                            :disabled="! $canEdit"
                        />

                        {{-- Search Snippet Preview --}}
                        <div class="mt-2 rounded-xl border border-slate-300/80 dark:border-slate-700 bg-[#f8fafc] dark:bg-slate-950 p-4">
                            <p class="text-[11px] font-semibold uppercase tracking-wider ui-muted text-slate-500 dark:text-slate-400 mb-2">
                                Pratinjau Hasil Pencarian
                            </p>
                            <p class="text-xs text-emerald-700 dark:text-emerald-400 truncate">{{ url('/') }}</p>
                            <p class="mt-0.5 text-base font-medium text-indigo-700 dark:text-indigo-400 leading-snug">
                                {{ trim($meta_title) !== '' ? $meta_title : ($site_name !== '' ? $site_name : 'Portal Editorial') }}
                            </p>
                            <p class="mt-1 text-xs text-slate-600 dark:text-slate-400 leading-relaxed">
                                {{ trim($meta_description) !== '' ? $meta_description : (trim($description) !== '' ? $description : 'Deskripsi website akan tampil di sini.') }}
                            </p>
                        </div>
                    </div>
                </x-card>
            </div>

            {{-- Save Action Bar --}}
            @if ($canEdit)
                <div class="ui-surface flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-300/80 dark:border-slate-800 bg-[#f5f7fb] dark:bg-slate-900 px-6 py-4 shadow-sm">
                    <p class="text-xs ui-muted text-slate-600 dark:text-slate-400">
                        Perubahan pada semua tab akan disimpan sekaligus dan langsung diterapkan ke frontend publik.
                    </p>
                    <x-button type="submit" variant="primary" loading-target="save">
                        Simpan Konfigurasi
                    </x-button>
                </div>
            @endif
        </form>

        {{-- Live Public Preview Sidebar --}}
        <div class="flex flex-col gap-6">
            <x-card title="Pratinjau Frontend Publik" subtitle="Gambaran singkat identitas website yang dilihat pengunjung.">
                <div class="flex flex-col gap-4">
                    {{-- Header Mockup --}}
                    <div class="rounded-xl border border-slate-300/80 dark:border-slate-700 bg-[#f8fafc] dark:bg-slate-950 p-4">
                        <p class="text-[11px] font-semibold uppercase tracking-wider ui-muted text-slate-500 dark:text-slate-400 mb-3">
                            Header & Identitas
                        </p>
                        <div class="flex items-center gap-3">
                            @if ($logoPreview)
                                <img src="{{ $logoPreview }}" alt="Logo" class="h-10 max-w-[140px] object-contain dark:hidden">
                                <img src="{{ $logoDarkPreview ?: $logoPreview }}" alt="Logo" class="h-10 max-w-[140px] object-contain hidden dark:block">
                            @else
                                <span class="ui-btn-primary inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-indigo-600 dark:bg-indigo-500 text-xs font-bold text-slate-50">
                                    {{ $previewInitials }}
                                </span>
                            @endif

                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-slate-900 dark:text-slate-100 truncate">
                                    {{ trim($site_name) !== '' ? $site_name : 'Portal Editorial' }}
                                </p>
                                @if (trim($tagline) !== '')
                                    <p class="text-xs ui-muted text-slate-600 dark:text-slate-400 truncate">{{ $tagline }}</p>
                                @endif
                            </div>
                        </div>
                    </div>

                    {{-- Contact Mockup --}}
                    <div class="rounded-xl border border-slate-300/80 dark:border-slate-700 bg-[#f8fafc] dark:bg-slate-950 p-4">
                        <p class="text-[11px] font-semibold uppercase tracking-wider ui-muted text-slate-500 dark:text-slate-400 mb-3">
                            Ringkasan Kontak
                        </p>
                        <dl class="flex flex-col gap-2 text-xs">
                            <div class="flex items-start gap-2 text-slate-700 dark:text-slate-300">
                                <x-admin.icon name="mail" class="w-4 h-4 mt-0.5 text-indigo-600 dark:text-indigo-400" />
                                <span class="break-all">{{ trim($contact_email) !== '' ? $contact_email : 'Belum diisi' }}</span>
                            </div>
                            <div class="flex items-start gap-2 text-slate-700 dark:text-slate-300">
                                <x-admin.icon name="phone" class="w-4 h-4 mt-0.5 text-indigo-600 dark:text-indigo-400" />
                                <span>{{ trim($contact_phone) !== '' ? $contact_phone : (trim($whatsapp_number) !== '' ? $whatsapp_number : 'Belum diisi') }}</span>
                            </div>
                            <div class="flex items-start gap-2 text-slate-700 dark:text-slate-300">
                                <x-admin.icon name="map-pin" class="w-4 h-4 mt-0.5 text-indigo-600 dark:text-indigo-400" />
                                <span>{{ trim($address) !== '' ? $address : 'Belum diisi' }}</span>
                            </div>
                        </dl>
                    </div>

                    {{-- Footer Mockup --}}
                    <div class="rounded-xl border border-slate-700 bg-slate-900 p-4 text-slate-200">
                        <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-2">
                            Footer Publik
                        </p>
                        <p class="text-xs text-slate-300 leading-relaxed">
                            {{ trim($footer_text) !== '' ? $footer_text : 'Teks footer publik akan tampil di sini.' }}
                        </p>
                        <p class="mt-3 pt-2.5 border-t border-slate-700 text-[11px] text-slate-400">
                            {{ $resolvedCopyright }}
                        </p>
                    </div>
                </div>
            </x-card>

            <x-card title="Tips Pengelolaan">
                <ul class="flex flex-col gap-2 text-xs ui-muted text-slate-600 dark:text-slate-400 leading-relaxed">
                    <li>&bull; Gunakan logo transparan (PNG atau WEBP) agar terlihat rapi di berbagai latar belakang.</li>
                    <li>&bull; Unggah icon/favicon rasio 1:1 (misalnya 64&times;64 atau 128&times;128 px).</li>
                    <li>&bull; Berkas logo &amp; icon disimpan aman di storage privat dan disajikan lewat route aplikasi (tanpa perlu <code class="font-mono">storage:link</code>).</li>
                    <li>&bull; Setiap perubahan otomatis tersimpan ke cache dan tercatat di Log Aktivitas.</li>
                    <li>&bull; Tautan publik hanya menerima format <code class="font-mono">http://</code> atau <code class="font-mono">https://</code>.</li>
                </ul>
            </x-card>
        </div>
    </div>
</div>
