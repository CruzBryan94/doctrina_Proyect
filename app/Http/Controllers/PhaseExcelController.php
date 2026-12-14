<?php

namespace App\Http\Controllers;

use App\Models\ManualPhase;
use App\Services\PhaseWorkbook;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PhaseExcelController extends Controller
{
    public function __invoke(Request $request, ManualPhase $phase, PhaseWorkbook $export): BinaryFileResponse
    {
        abort_unless($request->user()->canExportPhase($phase), 403);

        $file = tempnam(sys_get_temp_dir(), 'artemis-');
        try {
            DB::transaction(fn () => $export->build($phase, $file));
            $name = 'ARTEMIS-'.Str::slug($phase->phase_name).'-'.now()->format('Ymd-Hi').'.xlsx';

            $response = response()->download($file, $name, [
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
