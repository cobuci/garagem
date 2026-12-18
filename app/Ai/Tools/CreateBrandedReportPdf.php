<?php

namespace App\Ai\Tools;

use App\Actions\Agent\CreateBrandedReportPdf as CreateBrandedReportPdfAction;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CreateBrandedReportPdf implements Tool
{
    public function description(): Stringable|string
    {
        return 'Create a branded Garagem PDF using the exact information and structure requested by the user. First query relevant business data tools, then pass only the requested, verified content. The report can contain custom metrics, explanatory text, and tables.';
    }

    public function handle(Request $request): Stringable|string
    {
        $validator = Validator::make($request->all(), [
            'title'                   => 'required|string|max:120',
            'period'                  => 'sometimes|string|max:120',
            'summary'                 => 'sometimes|string|max:1200',
            'metrics'                 => 'sometimes|array|max:8',
            'metrics.*.label'         => 'required|string|max:60',
            'metrics.*.value'         => 'required|string|max:120',
            'sections'                => 'required|array|min:1|max:8',
            'sections.*.title'        => 'required|string|max:120',
            'sections.*.description'  => 'sometimes|string|max:500',
            'sections.*.paragraphs'   => 'sometimes|array|max:8',
            'sections.*.paragraphs.*' => 'string|max:1000',
            'sections.*.headers'      => 'sometimes|array|min:1|max:8',
            'sections.*.headers.*'    => 'string|max:60',
            'sections.*.rows'         => 'sometimes|array|max:100',
            'sections.*.rows.*'       => 'array|min:1|max:8',
            'sections.*.rows.*.*'     => 'string|max:300',
        ]);

        if ($validator->fails()) {
            return json_encode([
                'error'   => 'The report content is invalid.',
                'details' => $validator->errors()->toArray(),
            ], JSON_THROW_ON_ERROR);
        }

        $data = $validator->validated();

        foreach ($data['sections'] as $section) {
            if (isset($section['rows']) && (! isset($section['headers']) || collect($section['rows'])->contains(fn (array $row): bool => count($row) !== count($section['headers'])))) {
                return json_encode(['error' => 'Every table row must match its section headers.'], JSON_THROW_ON_ERROR);
            }

            if (! isset($section['rows']) && empty($section['paragraphs']) && empty($section['description'])) {
                return json_encode(['error' => 'Every section must contain text or a table.'], JSON_THROW_ON_ERROR);
            }
        }

        if (collect($data['sections'])->sum(fn (array $section): int => count($section['rows'] ?? [])) > 100) {
            return json_encode(['error' => 'A report may contain at most 100 table rows.'], JSON_THROW_ON_ERROR);
        }

        $user = Auth::user();

        if (! $user instanceof User) {
            return json_encode(['error' => 'An authenticated user is required to create a report.'], JSON_THROW_ON_ERROR);
        }

        $report = app(CreateBrandedReportPdfAction::class)->execute($user, $data);

        return json_encode([
            'created'      => true,
            'title'        => $data['title'],
            'download_url' => $report['download_url'],
            'expires_at'   => $report['expires_at'],
        ], JSON_THROW_ON_ERROR);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'title'   => $schema->string()->required(),
            'period'  => $schema->string(),
            'summary' => $schema->string(),
            'metrics' => $schema->array()->max(8)->items($schema->object(fn (JsonSchema $schema): array => [
                'label' => $schema->string()->required(),
                'value' => $schema->string()->required(),
            ])),
            'sections' => $schema->array()->min(1)->max(8)->items($schema->object(fn (JsonSchema $schema): array => [
                'title'       => $schema->string()->required(),
                'description' => $schema->string(),
                'paragraphs'  => $schema->array()->max(8)->items($schema->string()),
                'headers'     => $schema->array()->min(1)->max(8)->items($schema->string()),
                'rows'        => $schema->array()->max(100)->items($schema->array()->min(1)->max(8)->items($schema->string())),
            ]))->required(),
        ];
    }
}
