@php
    $links = config('terra.links');
    $contact = config('terra.contact');
    $nav = [
        ['label' => 'Marketplace', 'href' => $links['marketplace']],
        ['label' => 'Manage Rentals', 'href' => $links['rent']],
        ['label' => 'Brokerage', 'href' => $links['brokerage']],
        ['label' => 'About', 'href' => route('about'), 'active' => request()->routeIs('about')],
        ['label' => 'News', 'href' => route('news.index'), 'active' => request()->routeIs('news.*', 'videos')],
        ['label' => 'FAQ', 'href' => route('faq'), 'active' => request()->routeIs('faq')],
        ['label' => 'Contact', 'href' => route('contact'), 'active' => request()->routeIs('contact')],
    ];
@endphp
<header class="site-header" data-site-header>
    <div class="site-topbar d-none d-md-block">
        <div class="site-topbar-inner">
            <div>
                <a href="tel:{{ $contact['phone_raw'] }}"><i class="bi bi-telephone" aria-hidden="true"></i>{{ $contact['phone'] }}</a>
                <a href="mailto:{{ $contact['email'] }}"><i class="bi bi-envelope" aria-hidden="true"></i>{{ $contact['email'] }}</a>
            </div>
            <div>
                <span><i class="bi bi-clock" aria-hidden="true"></i>{{ $contact['hours'] }}</span>
                <span class="site-topbar-socials">
                    <a href="{{ $contact['whatsapp'] }}" target="_blank" rel="noopener" title="WhatsApp" aria-label="WhatsApp"><i class="bi bi-whatsapp" aria-hidden="true"></i></a>
                    @foreach (config('terra.socials') as $social)
                        <a href="{{ $social['url'] }}" target="_blank" rel="noopener" title="{{ $social['label'] }}" aria-label="{{ $social['label'] }}"><i class="bi {{ $social['icon'] }}" aria-hidden="true"></i></a>
                    @endforeach
                </span>
            </div>
        </div>
    </div>
    <div class="site-header-inner">
        <a class="site-logo" href="{{ route('home') }}" aria-label="Terra home">
            <x-application-logo />
        </a>

        <nav class="site-menu offcanvas-xl offcanvas-end" id="siteMenu" tabindex="-1" aria-label="Main">
            <div class="site-menu-top d-xl-none">
                <a class="site-logo" href="{{ route('home') }}" aria-label="Terra home"><x-application-logo /></a>
                <button type="button" class="site-menu-close" data-bs-dismiss="offcanvas" data-bs-target="#siteMenu" aria-label="Close menu">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>

            <ul class="site-nav">
                @foreach ($nav as $item)
                    <li>
                        <a href="{{ $item['href'] }}" class="{{ ($item['active'] ?? false) ? 'active' : '' }}"
                           @if ($item['active'] ?? false) aria-current="page" @endif>{{ $item['label'] }}</a>
                    </li>
                @endforeach
            </ul>

            <div class="site-menu-foot d-xl-none">
                <a href="tel:{{ $contact['phone_raw'] }}" class="site-menu-contact"><span>Call us</span>{{ $contact['phone'] }}</a>
                <a href="mailto:{{ $contact['email'] }}" class="site-menu-contact"><span>Email</span>{{ $contact['email'] }}</a>
                <a href="{{ $links['marketplace'] }}" class="btn btn-primary w-100 mt-3">View all properties</a>
            </div>
        </nav>

        <div class="site-header-actions">
            @if (config('terra.ai.enabled'))
            <button type="button" class="header-ai" data-ai-open aria-haspopup="dialog" title="Ask Terra AI" aria-label="Ask Terra AI">
                <i class="bi bi-stars" aria-hidden="true"></i><span>Terra AI</span>
            </button>
            @endif
            @auth
                <a href="{{ Auth::user()->is_admin ? route('admin.dashboard') : route('dashboard') }}" class="header-icon" title="My account" aria-label="My account"><i class="bi bi-person"></i></a>
            @else
                <a href="{{ route('login') }}" class="header-icon" title="Log in" aria-label="Log in"><i class="bi bi-person"></i></a>
            @endauth
            <a href="{{ $links['marketplace'] }}" class="btn btn-primary header-cta d-none d-md-inline-flex">View all properties</a>
            <button class="header-icon menu-toggle d-xl-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#siteMenu" aria-controls="siteMenu" aria-label="Open menu">
                <i class="bi bi-list"></i>
            </button>
        </div>
    </div>
</header>
