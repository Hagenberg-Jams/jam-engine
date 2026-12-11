{{-- Render the dynamic page meta tags, without the canonical link and the Open Graph and Twitter tags, which head.blade.php sets for each page --}}
@php
    echo preg_replace('/<link[^>]*\brel="canonical"[^>]*>\s*|<meta[^>]*\b(?:property|name)="(?:og|twitter):[^"]*"[^>]*>\s*/i', '', $page->metadata()->toHtml());
@endphp

{{-- Render the global and config defined meta tags (excluding invalid rel="sitemap" link) --}}
@php
    $globalMeta = \Hyde\Facades\Site::metadata()->toHtml();
    $globalMeta = preg_replace('/<link[^>]*\brel=["\']sitemap["\'][^>]*\/?>\s*/i', '', $globalMeta);
    echo $globalMeta;
@endphp

{{-- Add any extra tags to include in the <head> section --}}
@stack('meta')
