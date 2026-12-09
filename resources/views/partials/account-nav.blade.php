@php
    $user = auth()->user();
    $variant = $variant ?? 'desktop';
    $isCoordinator = $user->isCoordinator();
    $areaLabel = $isCoordinator ? 'Área do coordenador' : 'Área do participante';
    $areaShort = $isCoordinator ? 'Coordenador' : 'Participante';
    $showReviews = $user->canAccessReviewerArea();
    $showCertificates = $isCoordinator ? $user->hasIssuedCertificates() : true;
    $desktopLink = 'site-nav-link block px-3 py-2 text-sm transition-colors';
    $mobileLink = 'site-nav-link flex items-center gap-3 px-4 py-3 font-medium transition-colors';
@endphp

@if($variant === 'desktop')
    <details class="site-nav-menu relative">
        <summary class="site-nav-link list-none whitespace-nowrap px-2.5 xl:px-4 py-2 text-sm font-medium transition-colors cursor-pointer inline-flex items-center gap-1.5">
            <span class="xl:hidden">{{ $areaShort }}</span>
            <span class="hidden xl:inline">{{ $areaLabel }}</span>
            <ion-icon name="chevron-down-outline" class="text-base shrink-0"></ion-icon>
        </summary>
        <div class="site-menu absolute right-0 mt-2 w-60 max-w-[calc(100vw-2rem)] rounded-xl p-1 z-50">
            <p class="site-menu-label">Conta</p>
            <a href="/dashboard" class="{{ $desktopLink }}">{{ $isCoordinator ? 'Painel' : 'Minha área' }}</a>
            @unless($isCoordinator)
                <a href="{{ route('works.my-presentation') }}" class="{{ $desktopLink }}">Minha apresentação</a>
            @endunless
            <a href="{{ route('profile.show') }}" class="{{ $desktopLink }}">Minha conta</a>
            @if($showReviews || $showCertificates)
                <p class="site-menu-label site-menu-split">Atuações</p>
                @if($showReviews)
                    <a href="{{ route('reviews.assigned') }}" class="{{ $desktopLink }}">Avaliações</a>
                @endif
                @if($showCertificates)
                    <a href="{{ route('certificates.my') }}" class="{{ $desktopLink }}">{{ $isCoordinator ? 'Meus certificados' : 'Certificados' }}</a>
                @endif
            @endif
        </div>
    </details>
@else
    <p class="site-drawer-label text-xs font-semibold uppercase tracking-wide px-4 pt-3 pb-1 m-0">{{ $areaLabel }}</p>
    <a href="/dashboard" class="{{ $mobileLink }}">
        <ion-icon name="{{ $isCoordinator ? 'grid-outline' : 'person-outline' }}" class="site-nav-icon text-xl"></ion-icon>
        {{ $isCoordinator ? 'Painel' : 'Minha área' }}
    </a>
    @unless($isCoordinator)
        <a href="{{ route('works.my-presentation') }}" class="{{ $mobileLink }}">
            <ion-icon name="mic-outline" class="site-nav-icon text-xl"></ion-icon>
            Minha apresentação
        </a>
    @endunless
    <a href="{{ route('profile.show') }}" class="{{ $mobileLink }}">
        <ion-icon name="person-circle-outline" class="site-nav-icon text-xl"></ion-icon>
        Minha conta
    </a>
    @if($showReviews || $showCertificates)
        <p class="site-drawer-label text-xs font-semibold uppercase tracking-wide px-4 pt-3 pb-1 m-0">Atuações</p>
        @if($showReviews)
            <a href="{{ route('reviews.assigned') }}" class="{{ $mobileLink }}">
                <ion-icon name="clipboard-outline" class="site-nav-icon text-xl"></ion-icon>
                Avaliações
            </a>
        @endif
        @if($showCertificates)
            <a href="{{ route('certificates.my') }}" class="{{ $mobileLink }}">
                <ion-icon name="ribbon-outline" class="site-nav-icon text-xl"></ion-icon>
                {{ $isCoordinator ? 'Meus certificados' : 'Certificados' }}
            </a>
        @endif
    @endif
@endif
