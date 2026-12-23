@props([
    'seo' => [],
    'siteSettings',
])

@php
    $siteName = $seo['siteName'] ?? ($siteSettings->site_name ?? 'Portal Editorial');
    $title = $seo['title'] ?? ($siteSettings->meta_title ?: $siteName);
    $description = $seo['description'] ?? ($siteSettings->meta_description ?: ($siteSettings->description ?: 'Portal berita dan artikel terbaru.'));
    $keywords = $seo['keywords'] ?? ($siteSettings->meta_keywords ?: null);
    $canonical = $seo['canonical'] ?? url()->current();
    $robots = $seo['robots'] ?? \App\Support\SeoMeta::DEFAULT_ROBOTS;
    $ogType = $seo['ogType'] ?? 'website';
    $ogImage = $seo['ogImage'] ?? $siteSettings->logoUrl();
    $locale = $seo['locale'] ?? 'id_ID';
    $prevUrl = $seo['prevUrl'] ?? null;
    $nextUrl = $seo['nextUrl'] ?? null;
    $jsonLd = $seo['jsonLd'] ?? null;
    $iconUrl = $siteSettings->iconUrl();
@endphp

<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="description" content="{{ $description }}">
@if ($keywords)
    <meta name="keywords" content="{{ $keywords }}">
@endif
<meta name="robots" content="{{ $robots }}">
<meta name="author" content="{{ $siteName }}">
<meta name="theme-color" content="#4f46e5">

<link rel="canonical" href="{{ $canonical }}">
@if ($prevUrl)
    <link rel="prev" href="{{ $prevUrl }}">
@endif
@if ($nextUrl)
    <link rel="next" href="{{ $nextUrl }}">
@endif

@if ($iconUrl)
    <link rel="icon" href="{{ $iconUrl }}">
@endif

{{-- Open Graph --}}
<meta property="og:type" content="{{ $ogType }}">
<meta property="og:site_name" content="{{ $siteName }}">
<meta property="og:locale" content="{{ $locale }}">
<meta property="og:title" content="{{ $title }}">
<meta property="og:description" content="{{ $description }}">
<meta property="og:url" content="{{ $canonical }}">
@if ($ogImage)
    <meta property="og:image" content="{{ $ogImage }}">
    <meta property="og:image:alt" content="{{ $title }}">
@endif

{{-- Twitter / X Card --}}
<meta name="twitter:card" content="{{ $ogImage ? 'summary_large_image' : 'summary' }}">
<meta name="twitter:title" content="{{ $title }}">
<meta name="twitter:description" content="{{ $description }}">
@if ($ogImage)
    <meta name="twitter:image" content="{{ $ogImage }}">
@endif

<title>{{ $title }}</title>

@if (is_array($jsonLd) && $jsonLd !== [])
    <script type="application/ld+json">{!! \App\Support\SeoMeta::encodeJsonLd($jsonLd) !!}</script>
@endif
