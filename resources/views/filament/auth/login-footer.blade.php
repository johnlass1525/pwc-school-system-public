<p class="pwc-login-footer">
    <a href="{{ route('student-evaluation.login') }}" style="text-decoration: underline">Student evaluation sign-in</a>
</p>
<p class="pwc-login-footer">
    &copy; {{ now()->year }} {{ config('school.name') }} &middot; Est. 1953
    @if (config('school.address'))
        <br>{{ config('school.address') }}
    @endif
</p>
