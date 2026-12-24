@php
    $activeRequestType = \App\Enums\ArticleRequestType::tryFrom($editRequestType) ?? \App\Enums\ArticleRequestType::Edit;
    $activeReviewType = \App\Enums\ArticleRequestType::tryFrom($reviewEditRequestType) ?? \App\Enums\ArticleRequestType::Edit;
@endphp

@if ($editRequestArticleId !== null)
    <x-modal
        id="article-edit-request-modal"
        :title="$activeRequestType->actionLabel()"
        :subtitle="$editRequestArticleTitle"
        closeAction="closeEditRequestModals"
    >
        <div class="flex flex-col gap-4">
            <x-alert
                type="info"
                :message="$activeRequestType->creatorModalHint()"
            />

            <div>
                <label for="edit-request-reason" class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-200">
                    Alasan Pengajuan {{ $activeRequestType->label() }} <span class="text-xs font-normal text-slate-500 dark:text-slate-400">(opsional)</span>
                </label>
                <x-textarea
                    id="edit-request-reason"
                    name="editRequestReason"
                    rows="4"
                    maxlength="500"
                    wire:model="editRequestReason"
                    placeholder="Tuliskan alasan singkat agar admin dapat meninjau pengajuan dengan cepat."
                />
                @error('editRequestReason')
                    <p class="mt-1.5 text-xs text-red-600 dark:text-red-400" role="alert">{{ $message }}</p>
                @enderror
                <p class="mt-1 text-right text-xs ui-muted text-slate-500 dark:text-slate-400">
                    {{ mb_strlen($editRequestReason) }}/500 karakter
                </p>
            </div>
        </div>

        <x-slot:footer>
            <x-button type="button" variant="secondary" wire:click="closeEditRequestModals">
                Batal
            </x-button>
            <x-button type="button" :variant="$activeRequestType === \App\Enums\ArticleRequestType::Delete ? 'danger' : 'primary'" loadingTarget="submitEditRequest" wire:click="submitEditRequest">
                <x-admin.icon name="check" class="w-4 h-4" />
                Kirim Pengajuan
            </x-button>
        </x-slot:footer>
    </x-modal>
@endif

@if ($reviewEditArticleId !== null)
    <x-modal
        id="article-review-edit-request-modal"
        :title="$activeReviewType->reviewLabel()"
        :subtitle="$reviewEditArticleTitle"
        closeAction="closeEditRequestModals"
    >
        <div class="flex flex-col gap-4">
            <div class="rounded-lg border border-slate-300/80 dark:border-slate-700 bg-slate-200/50 dark:bg-slate-900/60 p-4 text-xs">
                <dl class="space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <dt class="ui-muted text-slate-500 dark:text-slate-400">Jenis pengajuan</dt>
                        <dd>
                            <x-badge :variant="$activeReviewType === \App\Enums\ArticleRequestType::Delete ? 'danger' : 'warning'">
                                {{ $activeReviewType->label() }}
                            </x-badge>
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <dt class="ui-muted text-slate-500 dark:text-slate-400">Diajukan oleh</dt>
                        <dd class="font-semibold ui-text-main text-slate-900 dark:text-slate-100">{{ $reviewEditRequesterName }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <dt class="ui-muted text-slate-500 dark:text-slate-400">Waktu pengajuan</dt>
                        <dd class="ui-text-main text-slate-800 dark:text-slate-200">{{ $reviewEditRequestedAt }}</dd>
                    </div>
                    <div class="border-t border-slate-300/70 dark:border-slate-700 pt-2">
                        <dt class="mb-1 ui-muted text-slate-500 dark:text-slate-400">Alasan</dt>
                        <dd class="ui-text-main text-slate-800 dark:text-slate-200 leading-relaxed">
                            {{ $reviewEditReason !== '' ? $reviewEditReason : 'Tidak ada catatan alasan dari creator.' }}
                        </dd>
                    </div>
                </dl>
            </div>

            <div>
                <label for="review-rejection-reason" class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-200">
                    Catatan Penolakan <span class="text-xs font-normal text-slate-500 dark:text-slate-400">(opsional, jika ditolak)</span>
                </label>
                <x-textarea
                    id="review-rejection-reason"
                    name="reviewRejectionReason"
                    rows="3"
                    maxlength="500"
                    wire:model="reviewRejectionReason"
                    placeholder="Contoh: Artikel sedang dipromosikan, silakan ajukan kembali minggu depan."
                />
                @error('reviewRejectionReason')
                    <p class="mt-1.5 text-xs text-red-600 dark:text-red-400" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <p class="text-xs ui-muted text-slate-600 dark:text-slate-400">
                Jika <strong>{{ $activeReviewType->approveLabel() }}</strong> dipilih, artikel {{ $activeReviewType->adminApprovalHint() }}
            </p>
        </div>

        <x-slot:footer>
            <x-button type="button" variant="secondary" wire:click="closeEditRequestModals">
                Tutup
            </x-button>
            <x-button type="button" variant="danger" loadingTarget="rejectEditRequest" wire:click="rejectEditRequest">
                <x-admin.icon name="ban" class="w-4 h-4" />
                {{ $activeReviewType->rejectLabel() }}
            </x-button>
            <x-button type="button" variant="primary" loadingTarget="approveEditRequest" wire:click="approveEditRequest">
                <x-admin.icon name="check" class="w-4 h-4" />
                {{ $activeReviewType->approveLabel() }}
            </x-button>
        </x-slot:footer>
    </x-modal>
@endif
