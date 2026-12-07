{{-- SF10 remedial classes box: printed blank (remedial classes aren't recorded in the system yet). --}}
<table class="grid" style="margin-top: 4px;">
    <tr>
        <td colspan="5" class="sm">
            <span class="b">Remedial Classes</span> &nbsp; Conducted from (mm/dd/yyyy): ____________ to (mm/dd/yyyy): ____________
            @if ($shs) &nbsp; SCHOOL: ______________ SCHOOL ID: ________ @endif
        </td>
    </tr>
    <tr>
        <th style="width: 34%;">{{ $shs ? 'SUBJECTS' : 'Learning Areas' }}</th>
        <th>{{ $shs ? 'SEM FINAL GRADE' : 'Final Rating' }}</th>
        <th>{{ $shs ? 'REMEDIAL CLASS MARK' : 'Remedial Class Mark' }}</th>
        <th>{{ $shs ? 'RECOMPUTED FINAL GRADE' : 'Recomputed Final Grade' }}</th>
        <th>{{ $shs ? 'ACTION TAKEN' : 'Remarks' }}</th>
    </tr>
    <tr><td>&nbsp;</td><td></td><td></td><td></td><td></td></tr>
    <tr><td>&nbsp;</td><td></td><td></td><td></td><td></td></tr>
</table>
