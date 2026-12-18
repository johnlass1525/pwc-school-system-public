<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Models\Employee;
use App\Modules\Registrar\Services\DocumentService;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;

class EmployeeDocumentService
{
    public function __construct(private DocumentService $documents) {}

    public function employeeFileData(Employee $employee, bool $fullFile): array
    {
        $employee->loadMissing(['department', 'position', ...($fullFile ? ['previousEmployments', 'educationRecords'] : [])]);

        return [
            'employee' => $employee,
            'school' => $this->documents->school(),
            'photo' => $this->profilePhoto($employee->photo_path),
            'fullFile' => $fullFile,
        ];
    }

    public function employeeFilePdf(Employee $employee): DomPdf
    {
        return $this->pdf('hr::pdf.employee-file', $this->employeeFileData($employee, fullFile: true));
    }

    /** @param  Collection<int, Employee>  $employees */
    public function employeeFilesPdf(Collection $employees): DomPdf
    {
        $employees->loadMissing(['department', 'position', 'previousEmployments', 'educationRecords']);

        return $this->pdf('hr::pdf.employee-file', [
            'school' => $this->documents->school(),
            'files' => $employees->map(fn (Employee $employee): array => $this->employeeFileData($employee, fullFile: true)),
        ]);
    }

    private function pdf(string $view, array $data): DomPdf
    {
        $pdf = Pdf::loadView($view, $data)
            ->setOption('isFontSubsettingEnabled', true)
            ->setOption('isRemoteEnabled', false)
            ->setPaper(config('school.paper', 'letter'));

        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $canvas->page_text($canvas->get_width() - 89, $canvas->get_height() - 24, 'Page {PAGE_NUM} of {PAGE_COUNT}',
            $dompdf->getFontMetrics()->getFont('Helvetica'), 8, [0.36, 0.36, 0.36]);

        return $pdf;
    }

    /** @return array{src: string, width: int, height: int}|null */
    public function profilePhoto(?string $path): ?array
    {
        if (blank($path) || ! in_array(dirname($path), ['employee-photos', 'security-maintenance-photos'], true)) {
            return null;
        }

        $contents = Storage::disk('public')->get($path);
        $size = $contents ? @getimagesizefromstring($contents) : false;

        if (! $size || ! in_array($size['mime'], ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp', 'image/x-ms-bmp'], true)) {
            return null;
        }

        $scale = min(108 / $size[0], 112 / $size[1]);

        return [
            'src' => 'data:'.$size['mime'].';base64,'.base64_encode($contents),
            'width' => max(1, (int) round($size[0] * $scale)),
            'height' => max(1, (int) round($size[1] * $scale)),
        ];
    }
}
