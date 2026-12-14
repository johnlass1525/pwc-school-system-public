<div class="fees-muted" style="font-size: .85rem;">
    @if ($members->isEmpty())
        No employee has a PERAA no. yet, so no PERAA premiums are computed. Enter it on the employee's record (HR &gt; Employees, Government IDs).
    @else
        <strong>{{ $members->count() }} {{ Str::plural('member', $members->count()) }}</strong> (employees with a PERAA no.):
        {{ $members->map(fn ($e) => $e->full_name.' ('.$e->peraa_no.')')->join('; ') }}.
    @endif
</div>
