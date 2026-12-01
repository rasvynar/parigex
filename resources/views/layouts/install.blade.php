<!DOCTYPE HTML>
<html lang="en">
<head>
    <title>{{ __('install.title') }}</title>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="{{ asset('css/bootstrap4.min.css') }}" rel="stylesheet" type="text/css"/>
    <link href="{{ asset('css/fontawesome.min.css') }}" rel="stylesheet">
    <script src="{{ asset('js/jquery.min.js') }}"></script>
    <script src="{{ asset('js/bootstrap4.min.js') }}"></script>
    <script src="{{ asset('js/clipboard.min.js') }}"></script>
    @yield('style')
    <link href="{{ asset('images/parigex-theme.css') }}?v=3" rel="stylesheet">
    <link href="{{ asset('images/parigex-install.css') }}?v=1" rel="stylesheet">
</head>
<body class="px-install">
@php
    $labels = ['checks' => 'Checks', 'database' => 'Database', 'user' => 'Account', 'finish' => 'Finish'];
@endphp
<div class="px-shell">
    <aside class="px-brand">
        <div class="px-brand-inner">
            <img class="px-logo" src="{{ asset(\App\Facades\LibrenmsConfig::get('title_image', 'images/parigex1.png')) }}" alt="Parigex">
            <div class="px-tagline">Network Monitoring System</div>
            <h1 class="px-brand-title">@yield('brand_title', 'Get Started')</h1>
            <p class="px-brand-text">@yield('brand_text', 'Complete the setup to start using Parigex.')</p>
        </div>
        <svg class="px-net" viewBox="0 0 400 200" aria-hidden="true" focusable="false">
            <g stroke="currentColor" stroke-width="1" fill="none">
                <path d="M10 170 L110 110 L200 140 L290 60 L390 90"/>
                <path d="M110 110 L160 30 L290 60"/>
                <path d="M200 140 L255 192"/>
            </g>
            <g fill="#FF9D24">
                <circle cx="10" cy="170" r="3"/>
                <circle cx="110" cy="110" r="3.5"/>
                <circle cx="200" cy="140" r="3"/>
                <circle cx="290" cy="60" r="3.5"/>
                <circle cx="390" cy="90" r="3"/>
                <circle cx="160" cy="30" r="2.5"/>
                <circle cx="255" cy="192" r="2.5"/>
            </g>
        </svg>
    </aside>
    <main class="px-main">
        <div class="px-card">
            <div class="px-steps">
                <div class="install-progress complete"></div>
                @foreach($steps as $name => $controller)
                    <div class="px-step">
                        <a href="{{ route('install.' . $name) }}"
                           id="install-step-{{ $name }}"
                           class="install-step btn btn-circle
                           @if($step === $name)
                               @if($primary_step === $name) btn-outline-primary @else btn-outline-info @endif
                           @else
                               @if($primary_step === $name) btn-primary step-next @else btn-info @endif
                           @endif
                           @if(!$controller->enabled()) disabled @endif"
                           title="{{ __("install.$name.title") }}"
                        >
                            <i class="{{ $controller->icon() }}"></i>
                        </a>
                        <span class="px-step-label">{{ $labels[$name] ?? __("install.$name.title") }}</span>
                    </div>
                    <div id="progress-{{ $name }}-bar" class="install-progress loop @if($controller->complete() || $step == 'finish') complete @endif"></div>
                @endforeach
            </div>
            <h2 id="step-title">@hasSection('card_title')@yield('card_title')@else{{ __("install.$step.title") }}@endif</h2>
            <div id="error-box">
                @if(!empty($messages))
                    @foreach($messages as $message)
                        <div class="alert alert-danger">{{ $message }}</div>
                    @endforeach
                @endif
            </div>
            @yield('content')
        </div>
    </main>
</div>
<script>
    var step = '{{ $step }}';
    function checkStepStatus(callback) {
        $.ajax('{{ route('install.action.steps') }}')
            .done(function (data) {
                var primary;
                Object.keys(data).forEach(function (key) {
                    var classes = 'install-step btn btn-circle';
                    classes += (key === step ? ' btn-outline-info' : ' btn-info');

                    // mark buttons enabled
                    if (!data[key].enabled) {
                        classes += ' disabled';
                    } else if (!data[key].complete && !primary) {
                        // if this step is the first enabled, but not complete, mark it as primary
                        primary = key
                    }

                    $('#install-step-' + key).attr('class', classes);
                });

                if (primary) {
                    $('#install-step-' + primary)
                        .removeClass('btn-info')
                        .removeClass('btn-outline-info')
                        .addClass(primary === step ? 'btn-outline-primary' : 'btn-primary step-next');
                }

                if (callback && typeof callback === "function") {
                    callback(data);
                }
            })
    }

    checkStepStatus();
</script>
@yield('scripts')
<div class="parigex-powered">Powered by <a href="https://www.librenms.org" target="_blank" rel="noopener">LibreNMS</a></div>
</body>
</html>
