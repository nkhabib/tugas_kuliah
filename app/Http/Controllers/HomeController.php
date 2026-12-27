<?php

namespace App\Http\Controllers;

use App\Http\Requests\HomeRequest;
use App\Http\Requests\PublicArticleShowRequest;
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

    /**
     * Display the public detail page for a published article by its slug.
     */
    public function show(PublicArticleShowRequest $request): View
    {
        return ErrorLogger::run(
            callback: function () use ($request): View {
                $slug = (string) $request->validated('slug');
                $data = $this->homeService->getArticleDetailData($slug);

                abort_if($data === null, 404);

                return view('articles.show', $data);
            },
            onError: static fn () => abort(500, 'Gagal memuat detail artikel.'),
            function: __METHOD__,
        );
    }
}
