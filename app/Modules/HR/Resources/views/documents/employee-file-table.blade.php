<h3 class="efile-record-title">{{ $heading }}</h3>
<table class="efile-records" aria-label="{{ $heading }}">
    <thead>
        <tr>
            @foreach ($columns as $label => $width)
                <th scope="col" style="width: {{ $width }}%">{{ $label }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @forelse ($rows as $values)
            <tr>
                @foreach ($values as $value)
                    <td>{{ filled($value) ? $value : '-' }}</td>
                @endforeach
            </tr>
        @empty
            <tr><td colspan="{{ count($columns) }}">{{ $empty }}</td></tr>
        @endforelse
    </tbody>
</table>
