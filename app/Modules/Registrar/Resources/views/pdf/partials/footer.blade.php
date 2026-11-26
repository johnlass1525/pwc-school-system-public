<div class="footer">
    <table>
        <tr>
            <td>
                @isset($issuance)
                    Control no. <strong>{{ $issuance->control_no }}</strong>
                    &middot; Issued {{ $issuance->issued_at->format('F j, Y') }}
                @endisset
            </td>
            <td class="r">Not valid without the school seal and authorized signature.</td>
        </tr>
    </table>
</div>
