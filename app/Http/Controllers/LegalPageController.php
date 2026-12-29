<?php

namespace App\Http\Controllers;

use App\Http\Requests\LegalPageRequest;
use App\Services\SiteSetting\SiteSettingContract;
use App\Support\ErrorLogger;
use Illuminate\Contracts\View\View;

class LegalPageController extends Controller
{
    public function __construct(
        private readonly SiteSettingContract $siteSettingService,
    ) {}

    /**
     * Display the public Privacy Policy page required for OAuth providers and transparency.
     */
    public function privacyPolicy(LegalPageRequest $request): View
    {
        $request->validated();

        return ErrorLogger::run(
            callback: function (): View {
                $siteSettings = $this->siteSettingService->get();
                $siteName = $siteSettings->site_name ?? 'Portal Editorial';

                return view('legal.privacy-policy', [
                    'siteSettings' => $siteSettings,
                    'seo' => [
                        'title' => 'Kebijakan Privasi - '.$siteName,
                        'description' => 'Kebijakan privasi mengenai pengumpulan, penggunaan, perlindungan, dan hak data pengguna di '.$siteName.'.',
                        'canonical' => route('legal.privacy'),
                    ],
                ]);
            },
            onError: static fn () => abort(500, 'Gagal memuat halaman kebijakan privasi.'),
            function: __METHOD__,
        );
    }

    /**
     * Display the public User Data Deletion instructions page required for Meta/OAuth compliance.
     */
    public function dataDeletion(LegalPageRequest $request): View
    {
        $request->validated();

        return ErrorLogger::run(
            callback: function (): View {
                $siteSettings = $this->siteSettingService->get();
                $siteName = $siteSettings->site_name ?? 'Portal Editorial';

                return view('legal.data-deletion', [
                    'siteSettings' => $siteSettings,
                    'seo' => [
                        'title' => 'Petunjuk Penghapusan Data - '.$siteName,
                        'description' => 'Panduan resmi cara mengajukan penghapusan akun dan data pribadi Anda di '.$siteName.'.',
                        'canonical' => route('legal.data-deletion'),
                    ],
                ]);
            },
            onError: static fn () => abort(500, 'Gagal memuat halaman petunjuk penghapusan data.'),
            function: __METHOD__,
        );
    }
}
