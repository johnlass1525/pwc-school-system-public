<p class="pwc-login-footer">
    &copy; {{ now()->year }} {{ config('school.name') }} &middot; Est. 1953
    @if (config('school.address'))
        <br>{{ config('school.address') }}
    @endif
</p>
