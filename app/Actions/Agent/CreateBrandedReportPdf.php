<?php

namespace App\Actions\Agent;

use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class CreateBrandedReportPdf
{
    /**
     * @param array{
     *     title: string,
     *     period?: string,
     *     summary?: string,
     *     metrics?: list<array{label: string, value: string}>,
     *     sections: list<array{
     *         title: string,
     *         description?: string,
     *         paragraphs?: list<string>,
     *         headers?: list<string>,
     *         rows?: list<list<string>>
     *     }>
     * } $data
     * @return array{id: string, download_url: string, expires_at: string}
     */
    public function execute(User $user, array $data): array
    {
        $id = (string) Str::uuid();
        $expiresAt = now()->addDays(7);
        $path = "agent-reports/{$user->id}/{$id}.pdf";
        $pdf = Pdf::loadView('pdf.agent-report', [
            'report'      => $data,
            'brand'       => config('app.name', 'Garagem'),
            'generatedAt' => now()->locale('pt_BR')->translatedFormat('d \d\e F \d\e Y, H:i'),
        ])->setPaper('a4', 'landscape');

        if (! Storage::disk('local')->put($path, $pdf->output())) {
            throw new RuntimeException('The report PDF could not be saved.');
        }

        $this->pruneUserReports($user);

        return [
            'id'           => $id,
            'download_url' => route('agent.reports.download', ['reportId' => $id], absolute: false),
            'expires_at'   => $expiresAt->toIso8601String(),
        ];
    }

    private function pruneUserReports(User $user): void
    {
        $disk = Storage::disk('local');
        $directory = "agent-reports/{$user->id}";
        $files = $disk->files($directory);
        $oldestAllowed = now()->subDays(7)->getTimestamp();

        foreach ($files as $file) {
            if ($disk->lastModified($file) < $oldestAllowed) {
                $disk->delete($file);
            }
        }

        $files = $disk->files($directory);
        usort($files, fn (string $left, string $right): int => $disk->lastModified($right) <=> $disk->lastModified($left));
        $disk->delete(array_slice($files, 10));
    }
}
