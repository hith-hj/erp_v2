<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="{{ __('platform.description') }}">
    <meta name="theme-color" content="#173f35">
    <title>{{ __('platform.title') }} · RQT</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Instrument+Serif:ital@0;1&display=swap" rel="stylesheet">
    @include('partials.assets')
</head>
@php
    $contact = config('support.url') ?: (config('support.email') ? 'mailto:'.config('support.email').'?subject='.rawurlencode('RQT platform demo') : null);
@endphp
<body class="platform-site">
<a class="platform-skip" href="#main">{{ __('Skip to content') }}</a>
<header class="platform-header">
    <div class="platform-container platform-header-inner">
        <a href="{{ route('platform.home') }}" class="platform-brand" aria-label="Run Quick Tech"><img src="{{ asset('images/logo/colord-sm.png') }}" alt="" width="3470" height="3470"><span>RQT<span class="platform-brand-detail">RUN QUICK TECH</span></span></a>
        <nav class="platform-nav" aria-label="{{ __('Primary navigation') }}">
            <a href="#platform">{{ __('platform.nav_platform') }}</a><a href="#workflow">{{ __('platform.nav_workflow') }}</a><a href="#questions">{{ __('platform.nav_questions') }}</a>
        </nav>
        <div class="platform-header-actions"><x-ui.language-switcher /><a href="#workspaces" class="platform-signin">{{ __('Sign in') }}</a><a href="#contact" class="platform-button platform-button-small">{{ __('platform.demo') }} <span aria-hidden="true">↗</span></a></div>
    </div>
</header>
<main id="main">
    <section class="platform-hero platform-container">
        <div class="platform-hero-copy">
            <p class="platform-eyebrow"><span></span>{{ __('platform.eyebrow') }}</p>
            <h1>{{ __('platform.hero_start') }} <em>{{ __('platform.hero_emphasis') }}</em></h1>
            <p class="platform-lead">{{ __('platform.description') }}</p>
            <div class="platform-hero-actions"><a href="#contact" class="platform-button">{{ __('platform.demo') }} <span aria-hidden="true">↗</span></a><a href="#platform" class="platform-text-link">{{ __('platform.explore') }} <span aria-hidden="true">↓</span></a></div>
            <div class="platform-hero-note"><i class="bi bi-check2-circle" aria-hidden="true"></i>{{ __('platform.hero_note') }}</div>
        </div>
        <div class="platform-preview-wrap">
            <div class="platform-preview" aria-label="{{ __('platform.preview') }}">
                <div class="platform-preview-top"><span class="platform-preview-brand">RQT <span>{{ __('platform.workspace') }}</span></span><span class="platform-preview-avatar">R</span></div>
                <div class="platform-preview-content">
                    <div class="platform-preview-heading"><div><span>{{ __('platform.preview_greeting') }}</span><h2>{{ __('platform.preview_heading') }}</h2></div><span class="platform-preview-date">{{ __('platform.today') }}</span></div>
                    <div class="platform-preview-stats"><div><span>{{ __('platform.preview_sales') }}</span><strong>24,850<span>USD</span></strong><small>{{ __('platform.preview_posted') }}</small></div><div><span>{{ __('platform.preview_stock') }}</span><strong>128<span>{{ __('platform.items') }}</span></strong><small>{{ __('platform.preview_catalogue') }}</small></div></div>
                    <div class="platform-preview-chart"><div class="platform-preview-chart-heading"><strong>{{ __('platform.preview_activity') }}</strong><span>{{ __('platform.preview_week') }}</span></div><div class="platform-bars" aria-hidden="true">@foreach([35,53,43,72,57,86,68] as $height)<div><span style="height:{{ $height }}%"></span></div>@endforeach</div><div class="platform-chart-days" aria-hidden="true">@foreach(__('platform.days') as $day)<span>{{ $day }}</span>@endforeach</div></div>
                    <div class="platform-preview-orders"><div><strong>{{ __('platform.preview_recent') }}</strong><i class="bi bi-three-dots" aria-hidden="true"></i></div><table><thead><tr><th>{{ __('platform.preview_document') }}</th><th>{{ __('platform.preview_status') }}</th><th>{{ __('platform.preview_total') }}</th></tr></thead><tbody><tr><td>INV-1042</td><td><span>{{ __('platform.preview_posted') }}</span></td><td>1,240.00</td></tr><tr><td>INV-1041</td><td><span>{{ __('platform.preview_posted') }}</span></td><td>860.00</td></tr></tbody></table></div>
                </div>
            </div>
            <div class="platform-preview-caption"><span class="platform-live-dot"></span>{{ __('platform.preview_caption') }}</div>
        </div>
    </section>
    <div class="platform-capabilities"><div class="platform-container">@foreach(['sales','inventory','cash','reporting','teams'] as $feature)<span>{{ __('platform.pillar_'.$feature) }}</span>@endforeach</div></div>
    <section id="platform" class="platform-section platform-container">
        <div class="platform-section-heading"><div><p class="platform-eyebrow">{{ __('platform.features_eyebrow') }}</p><h2>{{ __('platform.features_title') }}</h2></div><p>{{ __('platform.features_intro') }}</p></div>
        <div class="platform-feature-grid">
            @foreach(['sales' => 'receipt', 'inventory' => 'boxes', 'cash' => 'journal-text', 'reporting' => 'bar-chart', 'teams' => 'people', 'records' => 'clock-history'] as $feature => $icon)
                <article class="platform-feature"><span class="platform-feature-icon"><i class="bi bi-{{ $icon }}" aria-hidden="true"></i></span><h3>{{ __('platform.feature_'.$feature.'_title') }}</h3><p>{{ __('platform.feature_'.$feature.'_body') }}</p></article>
            @endforeach
        </div>
    </section>
    <section id="workflow" class="platform-workflow"><div class="platform-container platform-workflow-grid">
        <div><p class="platform-eyebrow">{{ __('platform.workflow_eyebrow') }}</p><h2>{{ __('platform.workflow_title') }}</h2><p class="platform-workflow-intro">{{ __('platform.workflow_intro') }}</p><a href="#contact" class="platform-text-link">{{ __('platform.discuss') }} <span aria-hidden="true">↗</span></a></div>
        <ol class="platform-steps">@foreach(['setup','connect','operate'] as $step)<li><span class="platform-step-mark"><i class="bi bi-{{ ['setup'=>'building','connect'=>'person-check','operate'=>'arrow-repeat'][$step] }}" aria-hidden="true"></i></span><div><h3>{{ __('platform.step_'.$step.'_title') }}</h3><p>{{ __('platform.step_'.$step.'_body') }}</p></div></li>@endforeach</ol>
    </div></section>
    <section class="platform-section platform-container platform-control"><div class="platform-control-visual" aria-label="{{ __('platform.access_preview') }}"><div class="platform-control-brand"><img src="{{ asset('images/logo/colord-sm.png') }}" alt="" width="3470" height="3470"><strong>{{ __('platform.your_business') }}</strong></div><div class="platform-access-list">@foreach(['sales','inventory','cash'] as $area)<div><i class="bi bi-check-circle-fill" aria-hidden="true"></i><span>{{ __('platform.pillar_'.$area) }}</span><span class="platform-access-tag">{{ __('platform.role_based') }}</span></div>@endforeach</div></div><div><p class="platform-eyebrow">{{ __('platform.control_eyebrow') }}</p><h2>{{ __('platform.control_title') }}</h2><p>{{ __('platform.control_body') }}</p><ul class="platform-checks"><li><i class="bi bi-check2" aria-hidden="true"></i>{{ __('platform.control_one') }}</li><li><i class="bi bi-check2" aria-hidden="true"></i>{{ __('platform.control_two') }}</li><li><i class="bi bi-check2" aria-hidden="true"></i>{{ __('platform.control_three') }}</li></ul></div></section>
    <section id="questions" class="platform-faq platform-container"><div><p class="platform-eyebrow">{{ __('platform.faq_eyebrow') }}</p><h2>{{ __('platform.faq_title') }}</h2></div><div>@foreach(['business','start','access','manufacturing'] as $question)<details><summary>{{ __('platform.faq_'.$question.'_q') }}<i class="bi bi-plus-lg" aria-hidden="true"></i></summary><p>{{ __('platform.faq_'.$question.'_a') }}</p></details>@endforeach</div></section>
    <section id="contact" class="platform-contact platform-container"><div class="platform-contact-inner"><div><p class="platform-eyebrow">{{ __('platform.contact_eyebrow') }}</p><h2>{{ __('platform.contact_title') }}</h2><p>{{ __('platform.contact_body') }}</p></div><div class="platform-contact-action">@if($contact)<a class="platform-button platform-button-light" href="{{ $contact }}">{{ __('platform.demo') }} <span aria-hidden="true">↗</span></a>@else<p>{{ __('platform.contact_pending') }}</p>@endif<span>{{ __('platform.contact_note') }}</span></div></div></section>
    <section id="workspaces" class="platform-workspace platform-container"><i class="bi bi-door-open" aria-hidden="true"></i><div><h2>{{ __('platform.existing_title') }}</h2><p>{{ __('platform.existing_body') }}</p></div></section>
</main>
<footer class="platform-footer platform-container"><a class="platform-brand" href="{{ route('platform.home') }}"><img src="{{ asset('images/logo/colord-sm.png') }}" alt="Run Quick Tech" width="3470" height="3470"><span>RQT</span></a><p>© {{ date('Y') }} Run Quick Tech</p><a href="#main">{{ __('platform.back_top') }} ↑</a></footer>
</body>
</html>
