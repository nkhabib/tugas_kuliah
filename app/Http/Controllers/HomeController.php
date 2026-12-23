<?php

namespace App\Http\Controllers;

use App\Http\Requests\HomeRequest;
use App\Services\Home\HomeContract;
use App\Support\ErrorLogger;
use Illuminate\Contracts\View\View;

class HomeController extends Controller
{
    public function __construct(
        private readonly HomeContract $homeService,
    ) {}

    /**
     * Display the public editorial portal homepage with optional search and category filters.
     */
    public function index(HomeRequest $request): View
    {
        return ErrorLogger::run(
            callback: function () use ($request): View {
                $data = $this->homeService->getHomepageData($request->validated());

                return view('welcome', $data);
            },
            onError: static fn () => abort(500, 'Gagal memuat halaman beranda.'),
            function: __METHOD__,
        );
    }
}
