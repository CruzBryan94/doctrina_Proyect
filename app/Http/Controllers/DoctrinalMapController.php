<?php

namespace App\Http\Controllers;

use App\Models\DoctrinalMap;
use App\Models\Manual;
use App\Services\DoctrinalMapReport;
use App\Services\DoctrinalMapPdfPages;
use App\Services\DoctrinalMapWorkbook;
use App\Services\ManualCoverStorage;
use Illuminate\Support\Facades\Gate;

class DoctrinalMapController extends Controller
{
    public function show(DoctrinalMap $map, DoctrinalMapReport $report, ManualCoverStorage $covers)
    {
        Gate::authorize('viewAny', Manual::class);

        return view('doctrinal-maps.show', ['report' => $covers->prepareReport($report->build($map))]);
    }

    public function pdf(DoctrinalMap $map, DoctrinalMapReport $report, DoctrinalMapPdfPages $pagination, ManualCoverStorage $covers)
    {
        Gate::authorize('viewAny', Manual::class);
        $data = $covers->prepareReport($report->build($map), true);
        $pdf = $pagination->render($data);
        $dompdf = $pdf->getDomPDF();
        $width = $dompdf->getCanvas()->get_width();
        $height = $dompdf->getCanvas()->get_height();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $dompdf->getCanvas()->page_text($width - 190, $height - 24, 'Página {PAGE_NUM} de {PAGE_COUNT}', $font, 10, [0, 0, 0]);
        $response = $pdf->download('ARTEMIS-mapa-'.$data['map']['code'].'-'.now()->format('Ymd').'.pdf');
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    public function xlsx(DoctrinalMap $map, DoctrinalMapReport $report, DoctrinalMapWorkbook $workbook)
    {
        Gate::authorize('viewAny', Manual::class);
        $data = $report->build($map);
        $file = tempnam(sys_get_temp_dir(), 'artemis-map-');
        if ($file === false) {
            throw new \RuntimeException('No se pudo crear el archivo temporal.');
        }
        try {
            $workbook->build($data, $file);
            $response = response()->download($file, 'ARTEMIS-mapa-'.$data['map']['code'].'-'.now()->format('Ymd').'.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
            $response->headers->set('Cache-Control', 'private, no-store');

            return $response->deleteFileAfterSend();
        } catch (\Throwable $error) {
            @unlink($file);
            throw $error;
        }
    }
}
