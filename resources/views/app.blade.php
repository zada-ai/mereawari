<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

@php
    // The public landing pages need none of the admin panel libraries below, which block rendering.
    $isLandingPage = str_starts_with($page['component'] ?? '', 'pages/landingpage/');
@endphp
<head>
<meta http-equiv="Cache-Control" content="no-store, no-cache, must-revalidate, max-age=0">
<meta http-equiv="Pragma" content="no-cache">
<meta http-equiv="Expires" content="0">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title inertia>{{ $landingSeo['title'] ?? ($pageSeo['title'] ?? ((app_name() ?? 'Rebytes') . ' - Admin App')) }}</title>
    @if($isLandingPage)
    @php
        $themeSettings = app(\App\Services\Landing\LandingSectionCatalog::class)->forLocale(null)['theme']['settings'] ?? [];
        $themeColor = fn ($key, $fallback) => preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($themeSettings[$key] ?? '')) ? $themeSettings[$key] : $fallback;
    @endphp
    <style>
        :root {
            --lp-primary: {{ $themeColor('primary', '#0d9488') }};
            --lp-secondary: {{ $themeColor('secondary', '#f97316') }};
            --lp-accent: {{ $themeColor('accent', '#facc15') }};
            --lp-primary-dark: color-mix(in srgb, var(--lp-primary) 78%, black);
            --lp-primary-deep: color-mix(in srgb, var(--lp-primary) 48%, black);
            --lp-primary-soft: color-mix(in srgb, var(--lp-primary) 9%, white);
            --lp-primary-mid: color-mix(in srgb, var(--lp-primary) 20%, white);
            --lp-secondary-soft: color-mix(in srgb, var(--lp-secondary) 10%, white);
            --lp-secondary-mid: color-mix(in srgb, var(--lp-secondary) 24%, white);
            --lp-accent-soft: color-mix(in srgb, var(--lp-accent) 18%, white);
            --lp-ink: #0f172a;
            --lp-gradient: linear-gradient(135deg, color-mix(in srgb, var(--lp-primary) 86%, black) 0%, var(--lp-primary-dark) 100%);
            --lp-hero-bg:
                radial-gradient(46% 56% at 90% 4%, rgba(255, 255, 255, 0.18), transparent 70%),
                linear-gradient(120deg, color-mix(in srgb, var(--lp-primary) 66%, black) 0%, var(--lp-primary-dark) 38%, var(--lp-primary) 78%, color-mix(in srgb, var(--lp-primary) 88%, white) 100%);
            --lp-shadow: 0 10px 30px color-mix(in srgb, var(--lp-primary-deep) 14%, transparent);
            --lp-shadow-lift: 0 18px 40px color-mix(in srgb, var(--lp-primary-deep) 22%, transparent);
            --lp-gradient-warm: linear-gradient(135deg, var(--lp-secondary) 0%, color-mix(in srgb, var(--lp-secondary) 70%, var(--lp-accent)) 100%);
        }

        /* Section titles are h2 (the hero holds the page's only h1) but keep the same size. */
        .lp-title { font-size: clamp(1.75rem, 3vw, 2.35rem); font-weight: 800; line-height: 1.2; }

        /* A visible keyboard focus ring on every background: dark ring with a white halo. */
        .navbar-landing :is(a, button, input, select, textarea, [tabindex]):focus-visible,
        .landing-flow :is(a, button, input, select, textarea, summary, [tabindex]):focus-visible,
        .module-launcher__panel :is(a, button):focus-visible,
        .sticky-cta button:focus-visible,
        .custom-footer :is(a, button):focus-visible,
        #back-to-top:focus-visible {
            outline: 3px solid #0f172a !important;
            outline-offset: 2px;
            box-shadow: 0 0 0 6px rgba(255, 255, 255, 0.92) !important;
        }

        /* Anchor links stop below the fixed header instead of under it. */
        section[id] { scroll-margin-top: 84px; }
    </style>
    @endif
    @isset($pageSeo)
    {{-- Customer website pages (marketplace): first-response SEO for crawlers and link previews. --}}
    @include('partials.page-seo', ['pageSeo' => $pageSeo])
    @endisset
    @isset($landingSeo)
    <meta name="description" content="{{ $landingSeo['description'] }}">
    <link rel="canonical" href="{{ $landingSeo['url'] }}">
    @foreach($landingSeo['alternates'] as $code => $href)
    <link rel="alternate" hreflang="{{ $code }}" href="{{ $href }}">
    @endforeach
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $landingSeo['site_name'] }}">
    <meta property="og:title" content="{{ $landingSeo['title'] }}">
    <meta property="og:description" content="{{ $landingSeo['description'] }}">
    <meta property="og:url" content="{{ $landingSeo['url'] }}">
    <meta property="og:locale" content="{{ $landingSeo['locale'] }}">
    <meta name="twitter:card" content="{{ $landingSeo['image'] ? 'summary_large_image' : 'summary' }}">
    <meta name="twitter:title" content="{{ $landingSeo['title'] }}">
    <meta name="twitter:description" content="{{ $landingSeo['description'] }}">
    @if($landingSeo['image'])
    <meta property="og:image" content="{{ $landingSeo['image'] }}">
    <meta name="twitter:image" content="{{ $landingSeo['image'] }}">
    @endif
    @if($landingSeo['schema'])
    <script type="application/ld+json">{!! json_encode($landingSeo['schema'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
    @endif
    @endisset
    <script>
        (function() {
            // The public landing pages are designed for a light page; only the admin panel follows dark mode.
            var theme = {!! ($isLandingPage ?? false) ? "'light'" : 'null' !!} || localStorage.getItem('theme');
            if (!theme) theme = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
            document.documentElement.setAttribute('data-bs-theme', theme);
            document.documentElement.setAttribute('data-sidebar', theme === 'dark' ? 'dark' : 'light');
        })();
    </script>

    <!-- PWA manifest for Add to Home Screen -->
    <link rel="manifest" href="{{ asset('manifest.json') }}">

    <!-- App favicon -->
    <!-- <link rel="shortcut icon" href="{{ URL::asset('image/favicon.ico') }}"> -->
    <link rel="shortcut icon" id="dynamic-favicon" href="">

@unless($isLandingPage)
 <!-- Firebase SDK -->
<!-- Use the Firebase 8.x version for CommonJS support -->
<script src="https://www.gstatic.com/firebasejs/8.10.0/firebase-app.js"></script>
<script src="https://www.gstatic.com/firebasejs/8.10.0/firebase-auth.js"></script>
<script src="https://www.gstatic.com/firebasejs/8.10.0/firebase-database.js"></script>
<script>
    /*
     * Realtime Database access is authenticated. Before the app mounts, the signed-in panel user gets a Firebase
     * custom token from this server (claims: staff / role) and signs in. Pages then reuse this Firebase app.
     * Guests (login page) get no token and are signed out of Firebase.
     */
    window.firebaseAuthReady = (async function () {
        try {
            var cfg = @json(firebase_web_config());
            if (!window.firebase || !cfg || !cfg.apiKey || !cfg.databaseURL) { return false; }
            if (!firebase.apps.length) { firebase.initializeApp(cfg); }

            var res = await fetch('{{ url('/firebase/token') }}', {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            });
            if (!res.ok) {
                if (firebase.auth().currentUser) { await firebase.auth().signOut(); }
                return false;
            }
            var body = await res.json();
            await firebase.auth().signInWithCustomToken(body.token);
            return true;
        } catch (e) {
            console.warn('Firebase sign-in failed', e);
            return false;
        }
    })();
</script>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-beta.1/dist/css/select2.min.css" rel="stylesheet" />
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-beta.1/dist/js/select2.min.js"></script>

    <script src="https://cdn.jsdelivr.net/npm/driver.js@1.0.1/dist/driver.js.iife.js"></script>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/driver.js@1.0.1/dist/driver.css"/>

@endunless

    @unless($isLandingPage)
    <script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.13.0/gsap.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.13.0/ScrollTrigger.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.13.0/SplitText.min.js"></script>

    @endunless

    @php
        $default_language = default_language();
    @endphp
    <script>

        @if(! ($isLandingPage ?? false) && str_contains($page['component'] ?? '', 'user-web'))
        // Customer storefronts and taxi web booking are not the admin panel, so tab titles use the site name.
        window.customerSiteName = @json(app_name() ?: config('app.name'));
        @endif
        @isset($landingSeo)
        // Public landing pages keep their own title (site name, not "Admin-Panel") once the app mounts.
        window.landingSiteName = @json($landingSeo['site_name']);
        window.landingPageTitle = @json($landingSeo['title']);
        @endisset
        window.defaultLocale = "{{ $default_language->code }}";
        window.direction = "{{ $default_language->direction }}";

    </script>
    <!-- Scripts -->
    @routes
    @vite(['resources/js/app.js', "resources/js/Pages/{$page['component']}.vue"])
    @inertiaHead

</head>

<body>
    @inertia
    <script>
        window.headers = @json($headers);
        window.recaptchaKey = @json(config('services.recaptcha.site_key'));
        window.enablerecaptcha = @json(config('services.recaptcha.enable_recapcha'));
        window.logo =  @json($logo);
        window.favicon =  @json($favicon);
        window.footer_content1 = @json($footer_content1);
        window.supportTicket = @json($supportTicket);
        window.footer_content2 = @json($footer_content2);
        window.agent_addons = @json($agent_addons);
        window.admin_url = @json($admin_url);
        window.user_url = @json($user_url);
        window.owner_url = @json($owner_url);
        window.dispatch_url = @json($dispatch_url);
        window.agent_url = @json($agent_url);
        window.dispatch_pro_url = @json($dispatch_pro_url);
        window.franchise_url = @json($franchise_url);
        window.franchise_addons = @json($franchise_addons);
        window.enable_user_document_upload = @json($enable_user_document_upload);
        @php
            $mapType = get_map_settings('map_type');
            if (class_exists(\App\Services\Maps\MapConfigRepository::class)
                && in_array($mapType, ['open_street_map', 'mapbox'], true)) {
                $tiles = app(\App\Services\Maps\MapConfigRepository::class)->osmTileUrlTemplate();
                if ($mapType === 'mapbox') {
                    $tiles = app(\App\Services\Maps\MapConfigRepository::class)
                        ->clientConfig('mapbox');
                    $tileUrl = $tiles->tileUrlTemplate
                        ?: 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png';
                    $attribution = $tiles->tileAttribution
                        ?: '&copy; OpenStreetMap';
                } else {
                    $tileUrl = $tiles['tile_url_template'];
                    $attribution = $tiles['tile_attribution'];
                }
            } else {
                $enableMapbox = filter_var(get_map_settings('enable_mapbox') ?? false, FILTER_VALIDATE_BOOLEAN);
                $enableThunderforest = filter_var(get_map_settings('enable_thunderforest') ?? false, FILTER_VALIDATE_BOOLEAN);
                $enableStadia = filter_var(get_map_settings('enable_stadia') ?? false, FILTER_VALIDATE_BOOLEAN);
                $mapboxKey = get_map_settings('mapbox_public_key');
                $thunderforestKey = get_map_settings('thunderforest_api_key');
                $stadiaKey = get_map_settings('stadia_api_key');

                $tileUrl = 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png';
                $attribution = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors';

                if ($enableMapbox && !empty($mapboxKey)) {
                    $tileUrl = "https://api.mapbox.com/styles/v1/mapbox/streets-v12/tiles/{z}/{x}/{y}?access_token={$mapboxKey}";
                    $attribution = '© OpenStreetMap contributors © Mapbox';
                } elseif ($enableThunderforest && !empty($thunderforestKey)) {
                    $tileUrl = "https://tile.thunderforest.com/atlas/{z}/{x}/{y}.png?apikey={$thunderforestKey}";
                    $attribution = '© OpenStreetMap contributors © Thunderforest';
                } elseif ($enableStadia && !empty($stadiaKey)) {
                    $tileUrl = "https://tiles.stadiamaps.com/tiles/alidade_smooth/{z}/{x}/{y}.png?api_key={$stadiaKey}";
                    $attribution = '© OpenStreetMap contributors © Stadia Maps';
                }
            }
            $mapClientConfig = class_exists(\App\Services\Maps\MapConfigRepository::class)
                ? app(\App\Services\Maps\MapConfigRepository::class)->clientConfig()->toArray()
                : ['provider' => $mapType ?? 'google_map'];
        @endphp
        window.osmTileUrlTemplate = @json($tileUrl);
        window.osmTileAttribution = @json($attribution);
        window.mapConfig = @json($mapClientConfig);

    </script>
</body>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        // Check if window.favicon is available and set it dynamically
        if (window.favicon) {
            document.getElementById('dynamic-favicon').setAttribute('href', window.favicon);
        } else {
            // Fallback if the favicon is not set
            document.getElementById('dynamic-favicon').setAttribute('href', '{{ URL::asset("image/favicon.ico") }}');
        }
        // Register service worker for PWA (offline fallback)
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.register('{{ asset("sw.js") }}', { scope: '/' }).catch(function () {});
        }
    });
</script>
<style>
:root{
    --top_nav: {{ $navs }};
    --side_menu: {{ $side }};
    --side_menu_txt: {{ $side_txt }};
    --loginbg: url('{{ $loginbg }}');
    --owner_loginbg: url('{{ $owner_loginbg }}');
    --landing_header_bg: {{ $landing_header_bg_color }};
    --landing_header_text: {{ $landing_header_text_color }};
    --landing_header_act_text: {{ $landing_header_active_text_color }};
    --landing_footer_bg: {{ $landing_footer_bg_color }};
    --landing_footer_text: {{ $landing_footer_text_color }};
    --dispatcher_sidebar_color: {{ $dispatcher_sidebar_color }};
    --dispatcher_sidebar_txt_color: {{ $dispatcher_sidebar_txt_color }};
    --single_landing_header_bg: {{ $single_landing_header_bg_color }};
    --single_landing_header_text: {{ $single_landing_header_text_color }};
    --single_landing_header_act_text: {{ $single_landing_header_active_text_color }};
    --single_landing_footer_bg_color: {{ $single_landing_footer_bg_color }};
    --single_landing_footer_text: {{ $single_landing_footer_text_color }};
    --banner_bg_color: {{$banner_bg_color}};
    --banner_title_color: {{$banner_title_color}};
    --banner_description_color: {{$banner_description_color}};
    --banner_button_color: {{$banner_button_color}};
    

}
</style>

</html>
