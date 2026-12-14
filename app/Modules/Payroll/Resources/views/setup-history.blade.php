@include('accounting::partials.styles')
<div class="fees-box">
    <p class="fees-muted">
        @if ($current)
            In effect today: from {{ $current->effective_from->format('M j, Y') }}@if ($current->remarks) ({{ $current->remarks }})@endif.
        @else
            No saved rates yet; using the defaults in config/payroll.php.
        @endif
        The form below starts from today's rates.
    </p>
    @if ($versions->isNotEmpty())
        <table class="fees-table">
            <thead>
                <tr><th>Effective from</th><th>Remarks</th><th>Saved by</th><th>Saved on</th><th></th></tr>
            </thead>
            <tbody>
                @foreach ($versions as $version)
                    <tr>
                        <td>{{ $version->effective_from->format('M j, Y') }}@if ($current?->is($version)) <strong>(current)</strong>@elseif ($version->effective_from->isFuture()) <strong>(upcoming)</strong>@endif</td>
                        <td>{{ $version->remarks }}</td>
                        <td>{{ $version->creator?->name ?? 'System' }}</td>
                        <td>{{ $version->updated_at?->format('M j, Y g:i A') }}</td>
                        <td>
                            @if ($canChange && $versions->count() > 1)
                                <button type="button" class="fees-muted" style="text-decoration: underline"
                                    wire:click="removeVersion({{ $version->id }})"
                                    wire:confirm="Remove the rates effective {{ $version->effective_from->format('M j, Y') }}? Payroll of those periods will use the version before it.">Remove</button>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
