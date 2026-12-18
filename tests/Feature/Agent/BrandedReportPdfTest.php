<?php

use App\Ai\Agents\GaragemAssistant;
use App\Ai\Tools\CreateBrandedReportPdf;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Ai\Tools\Request as ToolRequest;

it('creates a private branded PDF from the content requested by the agent', function () {
    $user = User::factory()->create();
    Storage::fake('local');
    $this->actingAs($user);
    $tool = new CreateBrandedReportPdf;

    $result = json_decode($tool->handle(new ToolRequest([
        'title'    => 'Últimas vendas por cliente',
        'period'   => 'Últimos 7 dias',
        'summary'  => 'Resumo solicitado pelo usuário.',
        'metrics'  => [['label' => 'Pedidos pagos', 'value' => '3']],
        'sections' => [[
            'title'   => 'Vendas recentes',
            'headers' => ['Data', 'Cliente', 'Valor'],
            'rows'    => [['16/12/2026', 'Cliente de teste', 'R$ 120,00']],
        ]],
    ])), true, flags: JSON_THROW_ON_ERROR);

    expect($result['created'])->toBeTrue()
        ->and($result['title'])->toBe('Últimas vendas por cliente')
        ->and($result['download_url'])->toMatch('/^\/agent\/reports\/[0-9a-f-]{36}$/');

    $reportId = Str::afterLast($result['download_url'], '/');
    $path = "agent-reports/{$user->id}/{$reportId}.pdf";
    Storage::disk('local')->assertExists($path);
    expect(substr(Storage::disk('local')->get($path), 0, 5))->toBe('%PDF-');

    $this->get($result['download_url'])
        ->assertOk()
        ->assertDownload('garagem-relatorio.pdf');
});

it('keeps PDF creation available to the web assistant and out of the mobile agent', function () {
    $webAgent = GaragemAssistant::make(allowPdfReports: true);
    $mobileAgent = GaragemAssistant::make();
    $webTools = collect($webAgent->tools());
    $mobileTools = collect($mobileAgent->tools());

    expect($webAgent::class)->toBe($mobileAgent::class)
        ->and($webTools->contains(fn (object $tool): bool => $tool instanceof CreateBrandedReportPdf))->toBeTrue()
        ->and($mobileTools->contains(fn (object $tool): bool => $tool instanceof CreateBrandedReportPdf))->toBeFalse();
});

it('requires authentication and restricts generated PDF downloads to their owner', function () {
    Storage::fake('local');
    $owner = User::factory()->create();
    $otherUser = User::factory()->create();
    $reportId = (string) Str::uuid();
    $path = "agent-reports/{$owner->id}/{$reportId}.pdf";
    Storage::disk('local')->put($path, '%PDF-test');

    $this->get(route('agent.reports.download', ['reportId' => $reportId]))
        ->assertRedirect(route('login'));

    $this->actingAs($otherUser)
        ->get(route('agent.reports.download', ['reportId' => $reportId]))
        ->assertNotFound();

    $this->actingAs($owner)
        ->get(route('agent.reports.download', ['reportId' => $reportId]))
        ->assertOk()
        ->assertDownload('garagem-relatorio.pdf');
});

it('expires and deletes generated PDFs after seven days', function () {
    Storage::fake('local');
    $user = User::factory()->create();
    $reportId = (string) Str::uuid();
    $path = "agent-reports/{$user->id}/{$reportId}.pdf";
    Storage::disk('local')->put($path, '%PDF-test');
    touch(Storage::disk('local')->path($path), now()->subDays(8)->getTimestamp());

    $this->actingAs($user)
        ->get(route('agent.reports.download', ['reportId' => $reportId]))
        ->assertNotFound();

    Storage::disk('local')->assertMissing($path);
});

it('rejects mismatched table data without creating a PDF', function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());

    $result = json_decode((new CreateBrandedReportPdf)->handle(new ToolRequest([
        'title'    => 'Relatório inválido',
        'sections' => [[
            'title'   => 'Vendas',
            'headers' => ['Data', 'Valor'],
            'rows'    => [['16/12/2026']],
        ]],
    ])), true, flags: JSON_THROW_ON_ERROR);

    expect($result['error'])->toBe('Every table row must match its section headers.');
    Storage::disk('local')->assertDirectoryEmpty('agent-reports');
});

it('escapes requested content before rendering the PDF', function () {
    $html = view('pdf.agent-report', [
        'brand'       => 'Garagem',
        'generatedAt' => '17/12/2026 10:00',
        'report'      => [
            'title'    => '<script>alert(1)</script>',
            'summary'  => null,
            'metrics'  => [],
            'sections' => [[
                'title'   => 'Vendas',
                'headers' => ['Cliente'],
                'rows'    => [['<img src=x onerror=alert(1)>']],
            ]],
        ],
    ])->render();

    expect($html)
        ->toContain('&lt;script&gt;')
        ->toContain('&lt;img src=x onerror=alert(1)&gt;')
        ->not->toContain('<script>alert(1)</script>')
        ->not->toContain('<img src=x onerror=alert(1)>');
});
