<meta name="robots" content="{{ $pageSeo['robots'] }}">
@if($pageSeo['description'])
<meta name="description" content="{{ $pageSeo['description'] }}">
<meta property="og:description" content="{{ $pageSeo['description'] }}">
@endif
<link rel="canonical" href="{{ $pageSeo['url'] }}">
<meta property="og:type" content="{{ $pageSeo['type'] }}">
<meta property="og:site_name" content="{{ $pageSeo['site_name'] }}">
<meta property="og:title" content="{{ $pageSeo['title'] }}">
<meta property="og:url" content="{{ $pageSeo['url'] }}">
<meta name="twitter:card" content="{{ $pageSeo['image'] ? 'summary_large_image' : 'summary' }}">
<meta name="twitter:title" content="{{ $pageSeo['title'] }}">
@if($pageSeo['image'])
<meta property="og:image" content="{{ $pageSeo['image'] }}">
<meta name="twitter:image" content="{{ $pageSeo['image'] }}">
@endif
@if($pageSeo['schema'])
<script type="application/ld+json">{!! json_encode($pageSeo['schema'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@endif
