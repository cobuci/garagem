<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AgentReportController extends Controller
{
    public function __invoke(Request $request, string $reportId): StreamedResponse|Response
    {
        $user = $request->user();
        $path = "agent-reports/{$user->id}/{$reportId}.pdf";
        $disk = Storage::disk('local');

        abort_unless($disk->exists($path), 404);

        if ($disk->lastModified($path) < now()->subDays(7)->getTimestamp()) {
            $disk->delete($path);

            abort(404);
        }

        return $disk->download($path, 'garagem-relatorio.pdf', ['Content-Type' => 'application/pdf']);
    }
}
