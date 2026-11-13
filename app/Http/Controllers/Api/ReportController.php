<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\ReportRequest;
use App\Models\AuditLog;
use App\Services\ReportService;
use App\Support\ApiResponse;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController
{
    public function show(ReportRequest $request, string $report, ReportService $reports): JsonResponse
    {
        if (! in_array($report, $reports->reports(), true)) {
            return ApiResponse::error('Unknown report type.', 404);
        }

        $filters = $request->validated();
        $result = $reports->query($report, $filters)->paginate($filters['per_page'] ?? 25);
        $this->recordAudit($request, 'report.viewed', $report, 'json');

        return ApiResponse::paginated($result, 'Report retrieved.');
    }

    public function export(
        ReportRequest $request,
        string $report,
        ReportService $reports,
    ): Response|StreamedResponse|JsonResponse {
        if (! in_array($report, $reports->reports(), true)) {
            return ApiResponse::error('Unknown report type.', 404);
        }

        $format = $request->validate([
            'format' => ['required', 'string', 'in:csv,pdf'],
        ])['format'];
        $query = $reports->query($report, $request->validated());
        $this->recordAudit($request, 'report.exported', $report, $format);

        if ($format === 'csv') {
            return response()->streamDownload(function () use ($query): void {
                $output = fopen('php://output', 'w');
                if ($output === false) {
                    throw new \RuntimeException('Could not open the report output stream.');
                }

                $headerWritten = false;
                foreach ($query->cursor() as $row) {
                    $values = (array) $row;
                    if (! $headerWritten) {
                        fputcsv($output, array_keys($values));
                        $headerWritten = true;
                    }
                    fputcsv($output, array_map($this->csvValue(...), array_values($values)));
                }

                if (! $headerWritten) {
                    fputcsv($output, ['No data']);
                }

                fclose($output);
            }, "{$report}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $rows = $query->limit(1000)->get();

        return Pdf::loadView('reports.export', [
            'report' => str_replace('-', ' ', ucfirst($report)),
            'rows' => $rows,
            'limited' => $rows->count() === 1000,
        ])->setPaper('a4', 'landscape')->download("{$report}.pdf");
    }

    private function csvValue(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        if (preg_match('/^[=+\-@\t\r]/', $value) === 1 && ! is_numeric($value)) {
            return "'".$value;
        }

        return $value;
    }

    private function recordAudit(Request $request, string $action, string $report, string $format): void
    {
        AuditLog::query()->create([
            'user_id' => $request->user()->getKey(),
            'action' => $action,
            'target_table' => 'reports',
            'target_id' => $report,
            'details' => ['format' => $format],
            'created_at' => now(),
        ]);
    }
}
