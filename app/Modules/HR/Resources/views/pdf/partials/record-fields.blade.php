<table class="record-fields">
    <thead><tr><th colspan="3" class="section-heading">{{ $heading }}</th></tr></thead>
    <tbody>
        @foreach (array_chunk($fields, 3, preserve_keys: true) as $row)
            <tr>
                @foreach ($row as $label => $value)
                    <td>
                        <div class="field-label">{{ $label }}</div>
                        <div class="field-value">{{ filled($value) ? $value : '-' }}</div>
                    </td>
                @endforeach
                @for ($column = count($row); $column < 3; $column++)
                    <td></td>
                @endfor
            </tr>
        @endforeach
    </tbody>
</table>
