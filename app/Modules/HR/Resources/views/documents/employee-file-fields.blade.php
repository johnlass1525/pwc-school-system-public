<table class="efile-fields">
    <colgroup>
        @for ($column = 0; $column < 12; $column++)
            <col style="width: 8.333%">
        @endfor
    </colgroup>
    <tbody>
        @foreach ($rows as $fields)
            <tr>
                @foreach ($fields as $label => $value)
                    <td colspan="{{ intdiv(12, count($fields)) }}">
                        <span class="efile-field-label">{{ $label }}</span>
                        <span class="efile-field-value">{{ filled($value) ? $value : '-' }}</span>
                    </td>
                @endforeach
            </tr>
        @endforeach
    </tbody>
</table>
