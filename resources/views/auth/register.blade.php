<x-marketplace-layout title="Create account — DiginMarket">
    <div class="mx-auto max-w-md px-6 py-20">
        <div class="rounded-xl border border-outline-variant bg-surface-container-lowest p-8">
            <h1 class="font-display text-3xl font-semibold tracking-tight">Join DiginMarket</h1>
            <p class="mt-2 text-sm text-on-surface-variant">One account for buying and selling.</p>
            <form method="POST" action="{{ route('register.store') }}" class="mt-8 space-y-5">
                @csrf
                <input type="hidden" name="{{ \App\Support\RegistrationGuard::TOKEN_FIELD }}" value="{{ \App\Support\RegistrationGuard::formToken() }}">
                {{-- Honeypot: hidden from people and screen readers; bots that fill every field are refused. --}}
                <div style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden" aria-hidden="true">
                    <label for="{{ \App\Support\RegistrationGuard::HONEYPOT_FIELD }}">Leave this field empty</label>
                    <input id="{{ \App\Support\RegistrationGuard::HONEYPOT_FIELD }}" name="{{ \App\Support\RegistrationGuard::HONEYPOT_FIELD }}" type="text" value="" tabindex="-1" autocomplete="off">
                </div>
                @error('registration')<div class="rounded-lg border border-error/30 bg-error-container/40 px-4 py-3 text-sm font-medium text-on-error-container">{{ $message }}</div>@enderror
                @foreach (['name' => 'Name', 'email' => 'Email Address'] as $field => $label)
                    <div class="flex flex-col gap-1.5">
                        <label for="{{ $field }}" class="font-mono text-[11px] font-medium uppercase tracking-wider text-on-surface-variant">{{ $label }}</label>
                        <input id="{{ $field }}" name="{{ $field }}" type="{{ $field === 'email' ? 'email' : 'text' }}" value="{{ old($field) }}" required
                            class="w-full rounded-lg border border-outline-variant bg-surface p-3 text-sm focus:outline-none focus:ring-2 focus:ring-primary/20">
                        @error($field)<p class="text-sm text-error">{{ $message }}</p>@enderror
                    </div>
                @endforeach
                <div class="flex flex-col gap-1.5">
                    <label for="password" class="font-mono text-[11px] font-medium uppercase tracking-wider text-on-surface-variant">Password</label>
                    <input id="password" name="password" type="password" required
                        class="w-full rounded-lg border border-outline-variant bg-surface p-3 text-sm focus:outline-none focus:ring-2 focus:ring-primary/20">
                    <p class="text-xs text-on-surface-variant">At least 8 characters with uppercase, lowercase and a number.</p>
                    @error('password')<p class="text-sm text-error">{{ $message }}</p>@enderror
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="password_confirmation" class="font-mono text-[11px] font-medium uppercase tracking-wider text-on-surface-variant">Confirm Password</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" required
                        class="w-full rounded-lg border border-outline-variant bg-surface p-3 text-sm focus:outline-none focus:ring-2 focus:ring-primary/20">
                    @error('password_confirmation')<p class="text-sm text-error">{{ $message }}</p>@enderror
                </div>
                @if ($turnstileSiteKey = \App\Support\RegistrationGuard::turnstileSiteKey())
                    <div class="flex flex-col gap-1.5">
                        <div class="cf-turnstile" data-sitekey="{{ $turnstileSiteKey }}" data-theme="auto"></div>
                        @error(\App\Support\RegistrationGuard::TURNSTILE_FIELD)<p class="text-sm text-error">{{ $message }}</p>@enderror
                    </div>
                    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
                @endif
                <button class="w-full rounded-xl bg-primary p-3.5 font-semibold text-on-primary shadow-lg shadow-primary/20 transition-all hover:opacity-90 active:scale-95">Create account</button>
            </form>
            <p class="mt-6 text-center text-sm text-on-surface-variant">
                Already have an account? <a href="{{ route('login') }}" class="font-semibold text-primary hover:underline">Sign in</a>
            </p>
        </div>
    </div>
</x-marketplace-layout>
