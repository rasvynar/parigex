@php($socialite = \App\Facades\LibrenmsConfig::get('auth.socialite.configs', []))
<div class="px-login">
    <aside class="px-brand">
        <div class="px-top">
            <x-logo class="px-logo" />
            <p class="px-tagline">Network Monitoring System</p>
        </div>
        <div class="px-hero">
            <p class="px-headline">See Beyond the <span>Network</span>.</p>
            <p class="px-sub">Monitor. Analyze. Stay Ahead.</p>
        </div>
        <svg class="px-net" viewBox="0 0 400 300" fill="none" aria-hidden="true">
            <g stroke="#E53935" stroke-opacity=".35" stroke-width="1">
                <path d="M40 220 L120 150 L210 190 L300 90 L370 130"/>
                <path d="M120 150 L150 60 L300 90"/>
                <path d="M210 190 L250 270 L370 240 L370 130"/>
            </g>
            <g fill="#0D111B" stroke="#FF9D24" stroke-opacity=".7">
                <circle cx="40" cy="220" r="4"/>
                <circle cx="120" cy="150" r="4"/>
                <circle cx="210" cy="190" r="4"/>
                <circle cx="300" cy="90" r="4"/>
                <circle cx="370" cy="130" r="4"/>
                <circle cx="150" cy="60" r="4"/>
                <circle cx="250" cy="270" r="4"/>
                <circle cx="370" cy="240" r="4"/>
            </g>
        </svg>
    </aside>

    <div class="px-side">
        <div class="px-card">
            <h1 class="px-title">{{ __('Welcome Back') }}</h1>
            <p class="px-lead">{{ __('Sign in to your Parigex instance') }}</p>

            <form role="form" action="{{ url('login') }}" method="post" name="logonform">
                {{ csrf_field() }}
                <div class="px-field{{ $errors->has('username') ? ' px-has-error' : '' }}">
                    <label class="px-sr" for="username">{{ __('Username') }}</label>
                    <i class="fas fa-user px-ico" aria-hidden="true"></i>
                    <input type="text" name="username" id="username" value="{{ old('username') }}" class="px-input" placeholder="{{ __('Username') }}" required autofocus />
                    @if ($errors->has('username'))
                        <span class="px-err">{{ $errors->first('username') }}</span>
                    @endif
                </div>
                <div class="px-field{{ $errors->has('password') ? ' px-has-error' : '' }}">
                    <label class="px-sr" for="password">{{ __('Password') }}</label>
                    <i class="fas fa-lock px-ico" aria-hidden="true"></i>
                    <input type="password" name="password" id="password" autocomplete="off" class="px-input" placeholder="{{ __('Password') }}" />
                    <button type="button" class="px-eye" id="px-toggle-pass" aria-label="{{ __('Show password') }}"><i class="fas fa-eye" aria-hidden="true"></i></button>
                    @if ($errors->has('password'))
                        <span class="px-err">{{ $errors->first('password') }}</span>
                    @endif
                </div>
                <div class="px-row">
                    <label class="px-check">
                        <input type="checkbox" name="remember" id="remember" /> {{ __('Remember Me') }}
                    </label>
                </div>
                <button type="submit" id="login" class="px-btn" name="submit">
                    <i class="fas fa-sign-in-alt" aria-hidden="true"></i> {{ __('Login') }}
                </button>
            </form>

            @if (!empty($socialite))
                <div class="px-or">{{ __('or') }}</div>
            @endif
            @foreach ($socialite as $provider => $config)
                <form role="form" action="{{ route('socialite.redirect', $provider) }}" method="post" class="px-social">
                    {{ csrf_field() }}
                    <button type="submit" id="login" class="px-btn px-btn-alt">
                        <i class="fab fa-btn fa-{{ $provider }}"></i> {{ __('Login with') }} {{ ucfirst($provider) }}
                    </button>
                </form>
            @endforeach

            @config('login_message')
                <p class="px-legal">{{ \App\Facades\LibrenmsConfig::get('login_message') }}</p>
            @endconfig
        </div>
    </div>
</div>
<script>
(function () {
    var btn = document.getElementById('px-toggle-pass'), inp = document.getElementById('password');
    if (!btn || !inp) { return; }
    btn.addEventListener('click', function () {
        var show = inp.type === 'password';
        inp.type = show ? 'text' : 'password';
        btn.firstElementChild.className = show ? 'fas fa-eye-slash' : 'fas fa-eye';
    });
})();
</script>
